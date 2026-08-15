<?php
/**
 * TWIZA Solidarity — what may be assigned, and how much.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS CLASS DOES NOT DECIDE *WHO*. IT ONLY EVER SAYS WHETHER A CHOICE  │
 * │  SOMEBODY ELSE MADE IS PERMISSIBLE.                                    │
 * │                                                                        │
 * │  There is no `chooseSeller()` here and there must never be one. P17-D0 │
 * │  builds the record of a decision, not the making of it.                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ELIGIBILITY IS NOT RE-IMPLEMENTED HERE
 *
 * `OfferSupplyEligibility` is the canonical rule and stays canonical: this
 * class takes the row that policy judges and asks IT. Restating the conditions
 * — approved cooperative, eligible offer, active product — would create a
 * second opinion that drifts, and the drift would only ever be discovered by
 * an assignment somebody should not have been given.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Assignment;

use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;

final class AssignmentPolicy
{
    public const VERSION = 'p17d0-assignment-policy-1.0.0';

    /* Refusal reasons. Returned rather than thrown, because a refusal is an
       answer an operator needs to read, not an exception to be swallowed. */
    public const REASON_OK = 'ok';
    public const REASON_ELIGIBILITY = 'not_eligible';
    public const REASON_OFFER_NOT_OWNED = 'offer_belongs_to_another_cooperative';
    public const REASON_OFFER_WRONG_PRODUCT = 'offer_is_for_another_product';
    public const REASON_QUANTITY_INVALID = 'quantity_must_be_positive';
    public const REASON_QUANTITY_EXCEEDS_LINE = 'quantity_exceeds_the_order_line';
    public const REASON_QUANTITY_EXCEEDS_REMAINING = 'quantity_exceeds_what_is_unassigned';
    public const REASON_ALREADY_ASSIGNED = 'this_line_already_has_an_active_assignment';

    /**
     * May this cooperative, through this offer, take this quantity of this line?
     *
     * Every argument is a FACT the caller has already read from the database.
     * Nothing here queries, so the whole rule is testable without a database
     * and cannot be accidentally satisfied by a convenient join.
     *
     * @param array<string,mixed> $eligibilityRow the row OfferSupplyEligibility judges
     *
     * @return array{allowed:bool,reason:string}
     */
    public static function mayAssign(
        array $eligibilityRow,
        int $idCooperative,
        int $offerCooperative,
        int $offerProduct,
        int $offerAttribute,
        int $lineProduct,
        int $lineAttribute,
        int $lineQuantity,
        int $alreadyAssigned,
        int $requestedQuantity,
        bool $lineHasActiveAssignment
    ): array {
        /* 1. The canonical rule, asked rather than restated. */
        if (!OfferSupplyEligibility::isEligible($eligibilityRow)) {
            return self::refuse(self::REASON_ELIGIBILITY);
        }

        /* 2. The offer must belong to the cooperative being assigned. Without
              this an employee could assign cooperative A while citing B's
              offer, and every downstream fact would name the wrong seller. */
        if ($offerCooperative !== $idCooperative || $idCooperative <= 0) {
            return self::refuse(self::REASON_OFFER_NOT_OWNED);
        }

        /* 3. The offer must be for what the customer actually ordered. */
        if ($offerProduct !== $lineProduct || $offerAttribute !== $lineAttribute) {
            return self::refuse(self::REASON_OFFER_WRONG_PRODUCT);
        }

        /* 4. Quantity. Zero and negative first, because they are the ones a
              form can produce by accident. */
        if ($requestedQuantity <= 0) {
            return self::refuse(self::REASON_QUANTITY_INVALID);
        }

        if ($requestedQuantity > $lineQuantity) {
            return self::refuse(self::REASON_QUANTITY_EXCEEDS_LINE);
        }

        if ($alreadyAssigned + $requestedQuantity > $lineQuantity) {
            return self::refuse(self::REASON_QUANTITY_EXCEEDS_REMAINING);
        }

        /* 5. One active assignment per line. P17-D0 does not support splitting
              a line across cooperatives: nothing in the roadmap requires it,
              and inventing it would mean inventing partial-fulfilment
              semantics nobody has asked for. The database enforces this too;
              the check here exists so the operator gets a sentence rather than
              a duplicate-key error. */
        if ($lineHasActiveAssignment) {
            return self::refuse(self::REASON_ALREADY_ASSIGNED);
        }

        return ['allowed' => true, 'reason' => self::REASON_OK];
    }

    /**
     * How much of a line is still unassigned.
     *
     * Never negative: an over-assigned line is a defect to be reported, and
     * returning a negative remainder would let a caller "fix" it by assigning
     * a negative quantity.
     */
    public static function remainingQuantity(int $lineQuantity, int $alreadyAssigned): int
    {
        return max(0, $lineQuantity - $alreadyAssigned);
    }

    /**
     * The eligibility policy version this decision was taken under.
     *
     * Stored with every assignment. When the canonical rule changes, an old
     * assignment must still say which rule permitted it.
     */
    public static function eligibilityVersion(): string
    {
        return OfferSupplyEligibility::VERSION;
    }

    /** @return array{allowed:bool,reason:string} */
    private static function refuse(string $reason): array
    {
        return ['allowed' => false, 'reason' => $reason];
    }
}
