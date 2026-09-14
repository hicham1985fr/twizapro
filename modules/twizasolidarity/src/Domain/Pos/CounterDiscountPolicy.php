<?php
/**
 * TWIZA Solidarity — what makes a counter discount legal.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  OWNER DECISION D-5, 2026-09-14: BY AUTHORIZATION, NO CEILING.         │
 * │                                                                        │
 * │  « The responsibility is a name in the ledger rather than a number in  │
 * │  a policy. » So this file contains no maximum percentage and no floor  │
 * │  price — deliberately. What it contains is the set of things without   │
 * │  which a discount is not a decision anybody took.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE THREE THINGS, AND WHAT EACH ONE IS FOR
 *
 *   · AN AMOUNT that is positive and does not exceed the sale. A discount of
 *     zero is not a discount and would put a row in the ledger describing an
 *     event that did not happen. One larger than the sale is a refund wearing
 *     a discount's clothes, and would make the counter owe the customer money
 *     through a door that has no way to pay it.
 *   · A REASON, always. « No ceiling » only works if every discount can be
 *     read afterwards, and a column of amounts with no sentences beside them
 *     is not something anybody reviews.
 *   · AN AUTHORIZER, who must hold a live grant at that sales point. This is
 *     the whole of D-5: the discount is attributable to a person.
 *
 * WHY THERE IS NO FLOOR, AND WHY THAT IS SAFE HERE
 *
 * §4 of POS-CASH-1 worried that a discount changes the money claim and so
 * threatens settlement's independence from the sale price. IT DOES NOT, and
 * the reason is structural rather than lucky: `SettlementCalculationService`
 * reads `unit_purchase_price` off the batch snapshot — what TWIZA agreed to
 * pay the cooperative — and no settlement code path reads an order total, a
 * catalogue price or a cart rule. A counter may therefore sell at a loss
 * without the cooperative being paid one dirham less, which is exactly the
 * relationship a marketplace of this kind has to have.
 *
 * A DISCOUNT DOES REACH THE DRAWER, and that is correct: the customer hands
 * over less, so less cash arrives.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Pos;

final class CounterDiscountPolicy
{
    public const VERSION = 'pos-cash-6-discount-policy-1.0.0';

    /** The same scale as every other money figure in this module. */
    public const SCALE = 6;

    /**
     * Is there a ceiling on what may be taken off?
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  NO — OWNER DECISION D-5, AND IT IS REVERSIBLE BY EDITING THIS │
     * │  ONE METHOD.                                                   │
     * │                                                                │
     * │  A ceiling is a number that has to be right for every article  │
     * │  in the catalogue at once, and nobody can pick one. A name is  │
     * │  a person who can be asked. When a ceiling is wanted it goes   │
     * │  here, returns a percentage, and `refuse()` below is the one   │
     * │  place that has to learn about it.                             │
     * └────────────────────────────────────────────────────────────────┘
     */
    public static function ceiling(): ?string
    {
        return null;
    }

    /**
     * Why this discount may not be taken — or '' when it may.
     *
     * The authorizer is checked by the SERVICE, against a live grant. This
     * file cannot ask a database and must not pretend to: it checks that a
     * name was given at all, and the service checks that the name means
     * something.
     *
     * @return string '' when it is sound, otherwise why not
     */
    public static function refuse(string $amount, string $due, string $reason, int $authorizer): string
    {
        if (trim($amount) === '' || !is_numeric($amount)) {
            return 'A discount has to be an amount.';
        }

        $off = self::normalise($amount);

        if (bccomp($off, '0', self::SCALE) <= 0) {
            return 'A discount of nothing is not a discount.';
        }

        if (bccomp($off, self::normalise($due), self::SCALE) > 0) {
            return 'More was taken off than the sale comes to.';
        }

        if (trim($reason) === '') {
            return 'Say why this discount was given.';
        }

        if ($authorizer < 1) {
            return 'A discount needs somebody to have authorized it.';
        }

        $ceiling = self::ceiling();

        /* Dead today by decision D-5, and left in place ON PURPOSE: when a
           ceiling is wanted, `ceiling()` returns a percentage and this becomes
           live without anybody having to find the place it belongs. */
        if ($ceiling !== null
            && bccomp($off, bcdiv(bcmul(self::normalise($due), $ceiling, self::SCALE),
                '100', self::SCALE), self::SCALE) > 0) {
            return 'More was taken off than a discount at this counter may be.';
        }

        return '';
    }

    /** What the customer pays after it. Never negative, by the guard above. */
    public static function after(string $due, string $amount): string
    {
        $left = bcsub(self::normalise($due), self::normalise($amount), self::SCALE);

        return bccomp($left, '0', self::SCALE) < 0 ? self::normalise('0') : $left;
    }

    /** P12's one-spelling-per-amount rule, as everywhere else. */
    public static function normalise(?string $amount): string
    {
        if ($amount === null || trim($amount) === '' || !is_numeric($amount)) {
            return bcadd('0', '0', self::SCALE);
        }

        return bcadd(trim($amount), '0', self::SCALE);
    }
}
