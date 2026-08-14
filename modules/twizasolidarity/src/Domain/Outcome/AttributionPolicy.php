<?php
/**
 * TWIZA Solidarity — the rules that stop attribution from being invented.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NEVER ATTRIBUTE AN OUTCOME TO A SELLER THAT WAS NEVER INVOLVED.       │
 * │                                                                        │
 * │  This is the whole reason the class exists. At the time of writing,    │
 * │  production holds 602 orders and ZERO seller involvement of any kind:  │
 * │  no reservation, no fulfilment, no shipment, no allocation, no         │
 * │  settlement. Every one of those orders predates seller operations.     │
 * │                                                                        │
 * │  A mapping that assigned SELLER on the strength of an order status     │
 * │  alone would therefore manufacture 602 seller records out of nothing,  │
 * │  and the first reliability figure ever computed would be computed from │
 * │  them. The guard lives here, in a pure class a test can reach, and NOT │
 * │  in whatever service happens to call it — GEO-DATA-1B taught that a    │
 * │  decision buried in a caller is a decision no test can see.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Outcome;

final class AttributionPolicy
{
    /**
     * May this outcome be attributed to a seller at all?
     *
     * Three conditions, ALL required:
     *
     *   1. a seller is actually identified;
     *   2. that seller was genuinely involved — an operational record exists,
     *      not merely a candidacy or a shadow observation;
     *   3. the outcome happened at or after collection, because nothing
     *      before collection is in a seller's hands.
     *
     * Each is checked separately and none is implied by another, so that a
     * single mutation cannot quietly remove the protection.
     */
    public static function mayAttributeToSeller(
        ?int $idSeller,
        bool $sellerWasInvolved,
        ?string $outcome
    ): bool {
        if ($idSeller === null || $idSeller <= 0) {
            return false;
        }

        if ($sellerWasInvolved !== true) {
            return false;
        }

        return OutcomeFact::isAfterCollection($outcome);
    }

    /**
     * The party that may actually be stored, given everything known.
     *
     * Returns UNDETERMINED rather than throwing, because refusing to answer
     * is a legitimate and recordable result, whereas an exception here would
     * push callers towards catching and defaulting — which is guessing.
     */
    public static function settle(
        ?string $proposed,
        ?string $confidence,
        ?int $idSeller,
        bool $sellerWasInvolved,
        ?string $outcome
    ): string {
        if (!AttributionParty::isValid($proposed)) {
            return AttributionParty::UNDETERMINED;
        }

        /* A party may only be named by an entry entitled to name one. */
        if (AttributionParty::namesAParty($proposed)
            && !MappingConfidence::mayNameAParty($confidence)) {
            return AttributionParty::UNDETERMINED;
        }

        if ($proposed === AttributionParty::SELLER
            && !self::mayAttributeToSeller($idSeller, $sellerWasInvolved, $outcome)) {
            return AttributionParty::UNDETERMINED;
        }

        return $proposed;
    }

    /**
     * Does this outcome raise a question of responsibility at all?
     *
     * A delivered order does not. A cancelled, returned or refunded one does,
     * whether or not the answer is available.
     */
    public static function raisesAttributionQuestion(?string $outcome): bool
    {
        return in_array($outcome, [OutcomeFact::CANCELLED, OutcomeFact::RETURNED,
            OutcomeFact::REFUNDED], true);
    }

    /**
     * The attribution a non-question deserves.
     *
     * Kept explicit so that "nothing to attribute" is written down as
     * NOT_APPLICABLE and never confused with "we could not tell".
     */
    public static function defaultFor(?string $outcome): string
    {
        return self::raisesAttributionQuestion($outcome)
            ? AttributionParty::UNDETERMINED
            : AttributionParty::NOT_APPLICABLE;
    }
}
