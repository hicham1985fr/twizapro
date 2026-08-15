<?php
/**
 * TWIZA Solidarity — when a bad outcome may be counted against a cooperative.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  AN ASSIGNMENT PROVES THE COOPERATIVE WAS INVOLVED.                    │
 * │  IT PROVES NOTHING ABOUT WHOSE FAULT ANYTHING WAS.                     │
 * │                                                                        │
 * │  This is the P17-B.1R invariant, restated at the measurement layer     │
 * │  because this is where it would be lost. A fact layer that counts      │
 * │  "orders this cooperative was involved in that ended badly" and calls  │
 * │  the result a seller failure has invented a blame metric out of a      │
 * │  participation record — and every number in it will look reasonable.   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY PRODUCIBILITY IS COMPUTED AND NOT DECLARED
 *
 * `sellerResponsibilityIsProducible()` asks the two governed sources whether
 * either can name SELLER, rather than carrying a constant saying "no". On
 * this installation both answer no — the activated order-state map names only
 * PLATFORM (state 15) and CUSTOMER (state 21), and the reason/party whitelist
 * names only CUSTOMER and NOT_APPLICABLE. So `seller_attributable_failures`
 * is unmeasurable for a structural reason, and says so.
 *
 * If a later governed phase adds evidence that CAN name SELLER, this method
 * starts returning true on its own. A hardcoded `false` would have to be
 * remembered, and would silently keep suppressing a fact that had become
 * measurable.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Facts;

use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Outcome\AttributionEvidence;
use Twiza\Solidarity\Domain\Outcome\AttributionParty;
use Twiza\Solidarity\Domain\Outcome\OrderStateOutcomeMap;
use Twiza\Solidarity\Domain\Reason\CancellationReason;
use Twiza\Solidarity\Domain\Reason\ReasonEvidenceKind;
use Twiza\Solidarity\Domain\Reason\ReasonPartyPolicy;

final class SellerResponsibilityPolicy
{
    public const VERSION = 'p17d1-seller-responsibility-1.0.0';

    /**
     * May a NEGATIVE fact be counted against this cooperative?
     *
     * Three conditions, each independently necessary:
     *
     *   1. the assignment status proves the cooperative was involved at all;
     *   2. the governed attribution explicitly NAMES the seller — not
     *      "undetermined", not "nobody", not "the party is unrecorded";
     *   3. the evidence behind that attribution is strong enough to name a
     *      party in the first place.
     *
     * Condition 2 is where the temptation lives. UNDETERMINED means the
     * system does not know, and "does not know" is not a weak form of
     * "the seller" (P17-B.1A). The absence of evidence is not evidence.
     */
    public static function mayCountAgainstSeller(
        ?string $assignmentStatus,
        ?string $attributedParty,
        ?string $attributionEvidence
    ): bool {
        if (!AssignmentStatus::provesInvolvement($assignmentStatus)) {
            return false;
        }

        if ($attributedParty !== AttributionParty::SELLER) {
            return false;
        }

        return AttributionEvidence::mayNameAParty($attributionEvidence);
    }

    /**
     * Involvement, and only involvement.
     *
     * Kept as its own named method so that a caller has to choose between
     * this and `mayCountAgainstSeller()` deliberately. The two questions look
     * alike at a call site and mean opposite things.
     */
    public static function provesInvolvementOnly(?string $assignmentStatus): bool
    {
        return AssignmentStatus::provesInvolvement($assignmentStatus);
    }

    /**
     * Can ANY governed evidence in this installation ever name the seller?
     *
     * Asked of the two sources that exist: the activated order-state mapping,
     * and the operator reason/evidence whitelist. Neither is consulted for
     * its opinion — both are asked what they are structurally capable of
     * emitting.
     */
    public static function sellerResponsibilityIsProducible(): bool
    {
        return self::orderStateMapCanName(AttributionParty::SELLER)
            || self::reasonTaxonomyCanName(AttributionParty::SELLER);
    }

    /**
     * The same question for any party, so that carrier, platform and customer
     * facts are decided by measurement rather than by three more constants.
     */
    public static function partyIsProducible(string $party): bool
    {
        return self::orderStateMapCanName($party) || self::reasonTaxonomyCanName($party);
    }

    /**
     * Which order states could ever carry this party, with evidence strong
     * enough to name one.
     *
     * @return int[]
     */
    public static function statesNaming(string $party): array
    {
        $states = [];

        foreach (OrderStateOutcomeMap::mappedStates() as $idState) {
            $entry = OrderStateOutcomeMap::entry($idState);

            if ($entry === null || $entry['attribution'] !== $party) {
                continue;
            }

            /* A mapping may propose a party while its evidence forbids naming
               one. Only the states that pass BOTH gates can produce a fact. */
            if (AttributionEvidence::mayNameAParty($entry['attribution_evidence'])) {
                $states[] = $idState;
            }
        }

        return $states;
    }

    private static function orderStateMapCanName(string $party): bool
    {
        return AttributionParty::namesAParty($party) && self::statesNaming($party) !== [];
    }

    /**
     * Can the operator reason/evidence whitelist ever propose this party?
     *
     * Every reason is crossed with every evidence kind, because the whitelist
     * is keyed on the PAIR: a reason that names a party under one kind of
     * evidence names nobody under another.
     */
    private static function reasonTaxonomyCanName(string $party): bool
    {
        if (!AttributionParty::namesAParty($party)) {
            return false;
        }

        foreach (CancellationReason::all() as $reason) {
            foreach (ReasonEvidenceKind::all() as $kind) {
                if (ReasonPartyPolicy::proposedParty($reason, $kind) !== $party) {
                    continue;
                }

                if (AttributionEvidence::mayNameAParty(
                    ReasonPartyPolicy::evidenceLevel($reason, $kind))) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The measurement state a party-attributable failure fact should carry
     * when no such failure was found.
     *
     * This is the whole zero-versus-unknown decision in one place. Zero is
     * only an honest answer when the store COULD have produced a non-zero
     * one; otherwise the correct answer is that nothing was measured.
     */
    public static function absenceMeansFor(string $party, int $measuredDenominator): string
    {
        if (!self::partyIsProducible($party)) {
            return MeasurementState::NO_EVIDENCE_PATH;
        }

        return $measuredDenominator > 0
            ? MeasurementState::MEASURED
            : MeasurementState::NO_OBSERVATIONS;
    }
}
