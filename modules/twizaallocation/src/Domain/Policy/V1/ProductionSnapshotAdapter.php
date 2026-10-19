<?php
/**
 * TWIZA Solidarity — the E2 snapshot, translated for the pure policy.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ADAPTER LIVES IN THE LABORATORY, NOT IN PRODUCTION.               │
 * │                                                                        │
 * │  ADR-278: production code may not name `Simulation\`, because          │
 * │  `SimulationGuard` refuses to run outside the CLI and a request-path   │
 * │  class importing it would throw. The dependency therefore points ONE   │
 * │  way — the laboratory may read production's governed types, never the │
 * │  reverse — and this class is where that translation happens.          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE TRANSLATION THAT MATTERS
 *
 * `MeasuredValue` (production) and `FeatureValue` (policy) describe absence
 * differently, and mapping them carelessly would undo three phases of work:
 *
 *   measured                      → measured
 *   no_observations, absence=ZERO → GOVERNED ZERO  (a real zero, small not missing)
 *   no_observations, absence=?    → ABSTAIN        (comparable to nothing)
 *   no_evidence_path              → REFUSED
 *
 * Which of the two middle rows applies is NOT decided here. It is read from
 * `SellerFactCatalogue`, the phase that measured what this installation can
 * know. A hard-coded list in this file would be a second opinion competing
 * with the catalogue's, and the first inconvenient fact would get the
 * convenient answer.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\V1;

use Twiza\Allocation\Application\Allocation\CandidateMaterialiser;
use Twiza\Allocation\Domain\Allocation\CandidateSnapshot;
use Twiza\Allocation\Domain\Allocation\OpportunityInput;
use Twiza\Solidarity\Domain\Facts\MeasuredValue;
use Twiza\Solidarity\Domain\Facts\MeasurementState;
use Twiza\Solidarity\Domain\Facts\SellerFactCatalogue;

final class ProductionSnapshotAdapter
{
    public const VERSION = 'p17e3-snapshot-adapter-1.0.0';

    /**
     * Which governed fact each E2 key corresponds to.
     *
     * The catalogue entry decides what absence means; this only says which
     * entry to ask.
     */
    private const CATALOGUE = [
        CandidateMaterialiser::F_ALLOCATIONS => 'assignments_recorded',
        CandidateMaterialiser::F_EXPOSURE => 'eligible_opportunities',
        CandidateMaterialiser::F_LAST_ALLOCATED => 'last_assignment_at',
        CandidateMaterialiser::F_REGION => 'seller_region_known',
    ];

    public static function opportunity(OpportunityInput $input): AllocationOpportunity
    {
        return new AllocationOpportunity(
            /* The immutable identity the tie-break hashes. The operation key is
               the observer's own idempotency key, so the same real opportunity
               always draws the same ticket — never a row id that could be
               renumbered, and never the clock. */
            $input->operationKey() !== '' ? $input->operationKey()
                : 'opportunity-' . $input->opportunityId(),
            (string) $input->productId(),
            max(1, $input->requestedQuantity()),
            self::asString($input->customerCity()),
            self::asString($input->customerProvince()),
            self::asString($input->customerRegion()),
            0,
            0.0
        );
    }

    /**
     * Only the ELIGIBLE candidates reach the policy.
     *
     * Stage 0 already ran in E2 against the canonical rule, and handing the
     * policy candidates it would only refuse again would run hard eligibility
     * twice against two different sources of truth.
     *
     * @return AllocationCandidate[]
     */
    public static function candidates(OpportunityInput $input): array
    {
        $out = [];

        foreach ($input->eligible() as $candidate) {
            $out[] = self::candidate($candidate);
        }

        return $out;
    }

    private static function candidate(CandidateSnapshot $c): AllocationCandidate
    {
        $M = CandidateMaterialiser::class;

        return new AllocationCandidate(
            (string) $c->cooperativeId(),
            /* One offer id, chosen deterministically, purely so the object has
               a supply reference. Fairness already collapsed to the
               cooperative in E2 and nothing downstream reads this. */
            $c->offerIds() === [] ? (string) $c->cooperativeId() . '-offer'
                : (string) $c->offerIds()[0],
            self::translate($c->fact($M::F_ALLOCATIONS), $M::F_ALLOCATIONS),
            self::translate($c->fact($M::F_EXPOSURE), $M::F_EXPOSURE),
            self::translate($c->fact($M::F_LAST_ALLOCATED), $M::F_LAST_ALLOCATED),
            self::translate($c->fact($M::F_CITY), $M::F_CITY),
            self::translate($c->fact($M::F_PROVINCE), $M::F_PROVINCE),
            self::translate($c->fact($M::F_REGION), $M::F_REGION),
            /* Owner decisions E4 and E5: lead time and capacity margin are
               excluded from V1 ordering. They are not loaded, and abstaining
               is how the policy is told there is nothing to compare — not a
               zero, which would be a measurement nobody made. */
            FeatureValue::abstain(),
            self::translate($c->fact($M::F_SELLABLE), $M::F_SELLABLE),
            /* ADR-327 §4. */
            self::translate($c->fact($M::F_BADGE_PREFERENCE), $M::F_BADGE_PREFERENCE)
        );
    }

    /**
     * `MeasuredValue` → `FeatureValue`, with the catalogue deciding absence.
     */
    public static function translate(?MeasuredValue $value, string $key): FeatureValue
    {
        if ($value === null) {
            return FeatureValue::abstain();
        }

        if ($value->state() === MeasurementState::MEASURED) {
            return FeatureValue::measured($value->value());
        }

        if ($value->state() === MeasurementState::NO_EVIDENCE_PATH) {
            return FeatureValue::refused();
        }

        /* NO_OBSERVATIONS — and what that MEANS is the catalogue's decision. */
        return self::absenceMeansZero($key) ? FeatureValue::governedZero() : FeatureValue::abstain();
    }

    /**
     * Does this fact's catalogue entry govern absence as a real zero?
     *
     * A cooperative with no allocations genuinely HAS zero allocations — the
     * number is small, not missing. A cooperative with no recorded region has
     * a region nobody wrote down, and calling that zero would invent one.
     */
    public static function absenceMeansZero(string $key): bool
    {
        $code = self::CATALOGUE[$key] ?? null;

        if ($code === null || !SellerFactCatalogue::has($code)) {
            /* Not a catalogued fact — sellable quantity, province, city. None
               of these has a meaningful zero: unknown stock is not "no stock",
               and an unrecorded city is not a city. Abstain. */
            return false;
        }

        $entry = SellerFactCatalogue::entry($code);

        return ($entry['absence_means'] ?? null) === SellerFactCatalogue::ABSENCE_ZERO;
    }

    private static function asString(?int $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
