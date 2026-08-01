<?php
/**
 * TWIZA Solidarity — asks the same question twice and compares the answers.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ADMINISTRATION AND DIAGNOSTICS ONLY. NEVER THE FRONT OFFICE.          │
 * │                                                                         │
 * │  This is a self-check, not a feature. It exposes internal reasons,      │
 * │  policy versions and the shape of the ledger; a customer has no use     │
 * │  for any of it and should never be shown it (ADR-094).                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The parity contract, stated plainly:
 *
 *   For any product, at any one instant, the detailed answer and the summary
 *   MUST report the same physical total, the same sellable total, the same
 *   excluded total, and the same quantity under each exclusion reason.
 *
 * The summary may report LESS — it drops batch codes, locations and offers —
 * but it may never report DIFFERENTLY. Dropping detail is summarising;
 * reaching a different verdict is a second policy, and P7A had three of them
 * (ADR-098, ADR-099).
 *
 * Note what this class does NOT do: it does not decide anything, and it does
 * not reconcile disagreements. It runs both paths and reports what it saw. A
 * probe that could paper over a difference would be worthless as a probe.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Availability;

use Twiza\Solidarity\Domain\Availability\AvailabilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;

final class AvailabilityParityProbe
{
    /** @var AvailabilityService */
    private $service;

    public function __construct(?AvailabilityService $service = null)
    {
        $this->service = $service ?: new AvailabilityService();
    }

    /**
     * Compare the detailed answer with the summary, for one product.
     *
     * Both are computed from the SAME service, and therefore the same clock,
     * so a difference can only come from the code — which is the entire point.
     * Were each path allowed its own clock, a report run at midnight could
     * fail this check while both paths were behaving correctly, and the check
     * would be teaching people to ignore it.
     *
     * @return array<string, mixed>
     */
    public function compareProduct(int $idProduct, int $idProductAttribute = 0): array
    {
        $query = new AvailabilityQuery($idProduct, $idProductAttribute);

        $detailed = $this->service->answer($query);
        $summaries = $this->service->summariseProducts([$idProduct]);
        $summary = $summaries[$idProduct] ?? null;

        /* The summary is product-wide; the detailed answer honours combination
           specificity. Comparing a 250ml-bottle answer against a whole-product
           summary would report a difference that is CORRECT behaviour, so the
           parity claim is only made where the two are answering the same
           question (ADR-096). */
        $comparable = $idProductAttribute === 0;

        /* Read from the BREAKDOWN, not from the headline figures.
           `AvailabilityResult` clamps its published totals at zero, because a
           customer-facing "-3 in stock" is nonsense. The ledger, however, can
           genuinely net negative, and that is a defect the diagnostics exist
           to surface. Comparing a clamped total against an unclamped one
           would report a difference where both paths agreed — a probe that
           cries wolf gets ignored, and then it is worth nothing on the day it
           is right. */
        $breakdown = $detailed->breakdown();
        $detailedPhysical = $breakdown->totalByLocationType();
        $detailedExcluded = $breakdown->totalExcluded();

        $detailedTotals = [
            'physical' => $detailedPhysical,
            'sellable' => $detailedPhysical - $detailedExcluded,
            'excluded' => $detailedExcluded,
            'excluded_by_reason' => $breakdown->excludedByReason(),
        ];

        $summaryTotals = $summary === null
            ? ['physical' => 0, 'sellable' => 0, 'excluded' => 0, 'excluded_by_reason' => []]
            : [
                'physical' => (int) $summary['physical'],
                'sellable' => (int) $summary['sellable'],
                'excluded' => (int) $summary['excluded'],
                'excluded_by_reason' => $summary['excluded_by_reason'],
            ];

        $differences = $comparable
            ? self::differences($detailedTotals, $summaryTotals)
            : [];

        return [
            /* The input, echoed back. A parity report nobody can tie to a
               question is not evidence of anything. */
            'input' => [
                'id_product' => $idProduct,
                'id_product_attribute' => $idProductAttribute,
            ],
            'comparable' => $comparable,
            'detailed' => $detailedTotals,
            'summary' => $summaryTotals,
            'differences' => $differences,
            'in_parity' => $differences === [],
            'policy_version' => AvailabilityPolicy::VERSION,
            'evaluated_at' => $detailed->computedAt(),
            'evaluation_date' => $detailed->evaluationDate(),
            'audience' => 'admin_diagnostic_only',
        ];
    }

    /**
     * Every way the two answers differ, named.
     *
     * "They disagree" is not a useful finding. "The summary counts 7 sellable
     * that the detail excludes under invalid_product_snapshot" is one that can
     * be acted on, so the reason axis is compared key by key rather than as a
     * whole.
     *
     * @param array<string, mixed> $detailed
     * @param array<string, mixed> $summary
     *
     * @return array<int, array<string, mixed>>
     */
    private static function differences(array $detailed, array $summary): array
    {
        $differences = [];

        foreach (['physical', 'sellable', 'excluded'] as $axis) {
            if ((int) $detailed[$axis] !== (int) $summary[$axis]) {
                $differences[] = [
                    'axis' => $axis,
                    'detailed' => (int) $detailed[$axis],
                    'summary' => (int) $summary[$axis],
                ];
            }
        }

        /* Union of the keys, so a reason present on ONE side is reported.
           Comparing only the detailed side's keys would let the summary
           invent a reason unnoticed. */
        $reasons = array_unique(array_merge(
            array_keys($detailed['excluded_by_reason']),
            array_keys($summary['excluded_by_reason'])
        ));
        sort($reasons);

        foreach ($reasons as $reason) {
            $left = (int) ($detailed['excluded_by_reason'][$reason] ?? 0);
            $right = (int) ($summary['excluded_by_reason'][$reason] ?? 0);

            if ($left !== $right) {
                $differences[] = [
                    'axis' => 'reason:' . $reason,
                    'detailed' => $left,
                    'summary' => $right,
                ];
            }
        }

        return $differences;
    }
}
