<?php
/**
 * TWIZA Solidarity — presenting seller facts to an employee.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE SCREEN INSPECTS. IT DOES NOT JUDGE.                               │
 * │                                                                        │
 * │  There is no "best", no "reliability", no percentage of anything, and  │
 * │  no traffic-light colour standing for seller quality. A green tick     │
 * │  beside a cooperative is a verdict whatever the caption says, and a    │
 * │  red one is an accusation the evidence here cannot support.            │
 * │                                                                        │
 * │  What the screen DOES say plainly is which numbers are missing and     │
 * │  why — because "seller-attributable failures: not measurable" is the   │
 * │  single most important thing an operator can learn from this page.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY EVERY ROW CARRIES ITS DENOMINATOR AND ITS STATE
 *
 * A table of bare numbers is read as a comparison whether or not one was
 * intended. Putting "2 of 12 measured" and "no evidence path exists" in the
 * same column as the value makes the reading impossible to skip.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Facts;

use Twiza\Solidarity\Domain\Facts\FactWindow;
use Twiza\Solidarity\Domain\Facts\MeasuredValue;
use Twiza\Solidarity\Domain\Facts\MeasurementState;
use Twiza\Solidarity\Domain\Facts\SellerFactCatalogue;

final class SellerFactPanel
{
    /** @var SellerFactService */
    private $facts;

    public function __construct(?SellerFactService $facts = null)
    {
        $this->facts = $facts ?? new SellerFactService();
    }

    /**
     * Everything the cooperatives screen needs to show one cooperative's facts.
     *
     * @return array<string,mixed>
     */
    public function forCooperative(int $idCooperative, string $window = FactWindow::LIFETIME): array
    {
        if ($idCooperative <= 0) {
            return ['available' => false, 'rows' => [], 'id_ts_cooperative' => 0];
        }

        if (!FactWindow::isValid($window)) {
            $window = FactWindow::LIFETIME;
        }

        $facts = $this->facts->factsForCooperative($idCooperative, $window);
        $coverage = $this->facts->measurementCoverage();

        $rows = [];
        $measured = 0;

        foreach ($facts as $code => $value) {
            $entry = SellerFactCatalogue::entry($code);

            if ($entry === null) {
                continue;
            }

            if ($value->isMeasured()) {
                ++$measured;
            }

            $rows[] = $this->row($code, $value, $entry);
        }

        return [
            'available' => true,
            'id_ts_cooperative' => $idCooperative,
            'rows' => $rows,
            'window' => $window,
            'windows' => FactWindow::all(),
            'catalogue_version' => SellerFactCatalogue::VERSION,
            'facts_total' => count($rows),
            'facts_measured' => $measured,
            /* Stated once, at the top, in the plainest words available. */
            'seller_responsibility_producible' => $coverage['seller_responsibility_producible'],
            'coverage' => $coverage,
        ];
    }

    /**
     * One fact, as a row that cannot be misread as a judgement.
     *
     * @param array<string,mixed> $entry
     *
     * @return array<string,mixed>
     */
    private function row(string $code, MeasuredValue $value, array $entry): array
    {
        return [
            'code' => $code,
            'definition' => $entry['definition'],
            'grain' => $entry['grain'],
            'evidence' => $value->evidence(),
            'measured' => $value->isMeasured(),

            /* The displayed value is a STRING, and when nothing was measured
               it is a sentence rather than a blank — an empty cell in a column
               of numbers reads as zero to everybody who scans it. */
            'display' => $this->display($value),
            'denominator' => $value->denominator(),
            'context' => $this->context($value),
            'state_label' => MeasurementState::label($value->state()),
            'may_resolve_with_use' => $value->mayResolveWithUse(),
            'refusal' => (string) $entry['refusal'],
            'absence_means' => $entry['absence_means'],
        ];
    }

    private function display(MeasuredValue $value): string
    {
        if (!$value->isMeasured()) {
            return MeasurementState::label($value->state());
        }

        $raw = $value->value();

        return is_float($raw) ? rtrim(rtrim(number_format($raw, 2, '.', ' '), '0'), '.')
            : (string) $raw;
    }

    /**
     * "of 12 measured", or the reason there is nothing to be out of.
     */
    private function context(MeasuredValue $value): string
    {
        if (!$value->isMeasured()) {
            return $value->mayResolveWithUse()
                ? 'this will become a number once the store records one'
                : 'this will not become a number without new governed evidence';
        }

        $denominator = $value->denominator();

        return $denominator === null ? '' : 'of ' . $denominator . ' measured';
    }
}
