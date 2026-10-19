<?php
/**
 * TWIZA Solidarity — the boundary between simulated facts and the REAL rule.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS CLASS CONTAINS NO ELIGIBILITY LOGIC AND MUST NEVER CONTAIN ANY.  │
 * │                                                                        │
 * │  It translates a synthetic seller and offer into the eight facts        │
 * │  `OfferSupplyEligibility::requiredFields()` names, and then asks the    │
 * │  PRODUCTION class for the answer (ADR-212).                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY AN ADAPTER RATHER THAN A COPY
 *
 * SSP-3A made eligibility one rule with five call sites, precisely so that a
 * sixth reader could not quietly disagree with it. A simulator that reimplements
 * the conjunction would be a sixth answer, and the day production changed the
 * rule the experiment would silently be measuring the old one.
 *
 * `decide()` is a pure function over an array, so reuse costs nothing: the
 * adapter builds the row, the real class judges it, and a test asserts that
 * the field list here is EXACTLY `requiredFields()` — so adding a fact to
 * production breaks this file rather than being ignored by it.
 *
 * The allocation-only constraints — quantity, capacity, stock, workload,
 * lead time — sit AFTER this, in `SimulationEngine`, because SSP-3A answers
 * "may this seller supply this product at all", not "can it serve this demand
 * now" (architecture review §5.1).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Simulation\Domain;

use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;

final class SimEligibility
{
    /**
     * The eight facts, in the production vocabulary.
     *
     * @return array<string, mixed>
     */
    public static function factsFor(SimSeller $seller, SimOffer $offer, bool $productActive = true): array
    {
        return [
            'offer_active' => $offer->active,
            'offer_status' => $offer->status,
            'offer_eligibility_status' => $offer->eligibilityStatus,
            'cooperative_active' => $seller->active,
            'cooperative_status' => $seller->status,
            'cooperative_verification_status' => $seller->verificationStatus,
            'product_found' => $productActive === null ? null : 1,
            'product_active' => $productActive ? 1 : 0,
        ];
    }

    /**
     * The decision — made by production code, not by this file.
     *
     * @return array{eligible: bool, reason: string}
     */
    public static function decide(SimSeller $seller, SimOffer $offer, bool $productActive = true): array
    {
        return OfferSupplyEligibility::decide(self::factsFor($seller, $offer, $productActive));
    }

    /** The contract this adapter must satisfy, so a test can hold the two together. */
    public static function describe(): array
    {
        return [
            'delegates_to' => OfferSupplyEligibility::class,
            'policy_version' => OfferSupplyEligibility::VERSION,
            'fields' => OfferSupplyEligibility::requiredFields(),
        ];
    }
}
