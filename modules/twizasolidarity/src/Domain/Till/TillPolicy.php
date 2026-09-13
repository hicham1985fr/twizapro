<?php
/**
 * TWIZA Solidarity — the arithmetic of a drawer.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY FIGURE HERE IS A DECIMAL STRING AT SCALE 6, COMPUTED WITH       │
 * │  bcmath. NO FLOAT. NO round(). P12_FINANCIAL_ARITHMETIC.md is not      │
 * │  advice and this file does not get an exemption for being a till.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHERE THE FLOAT IS, AND WHY IT IS NOT HERE
 *
 * A counter sale reaches PrestaShop through `validateOrder()`, whose
 * `$amount_paid` is declared as a float by PrestaShop's own API. That cast is
 * forced at the boundary and cannot be avoided.
 *
 * What CAN be avoided — and is, by rule — is ever reading that float back out
 * of `orders` to compute a till figure. Every amount this policy touches is a
 * string that came from `normalise()`, and `expectedAmount()` sums the till's
 * OWN movement rows, never the order totals. The two can therefore disagree,
 * and if they ever do, that disagreement is a finding rather than a rounding
 * artefact nobody can explain.
 *
 * WHY THE SIGN IS NOT IN THE AMOUNT
 *
 * `TillMovementType::isInward()` decides direction; an amount is always
 * positive. A negative amount on a sale would silently behave as a refund and
 * the row would be indistinguishable from one somebody meant.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Till;

final class TillPolicy
{
    public const VERSION = 'pos-cash-1-till-policy-1.0.0';

    /** The same scale as every other money figure in this module. */
    public const SCALE = 6;

    /**
     * Is the till session mandatory before a counter sale may be rung?
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  ADVISORY FIRST — OWNER DECISION D-2, AND IT IS REVERSIBLE      │
     * │  BY EDITING THIS ONE LINE.                                     │
     * │                                                                │
     * │  Mandatory means a counter with no open session cannot sell:   │
     * │  clean books, and a shop that stops the first morning somebody  │
     * │  forgets. Advisory means a sale attaches to a session when one  │
     * │  is open, and the report says plainly how many did not.        │
     * │                                                                │
     * │  Advisory until one showroom has run a month with no           │
     * │  unattached sales. Turning it on is this line and a test.      │
     * └────────────────────────────────────────────────────────────────┘
     */
    public static function sessionIsMandatory(): bool
    {
        return false;
    }

    /**
     * What the drawer should hold, from the till's own rows.
     *
     * opening float + everything inward − everything outward.
     *
     * The movements are summed, not the orders: an order total is a float
     * that PrestaShop computed, and a till that reconciled against it would
     * be reconciling against the same number twice.
     *
     * @param string                                             $openingFloat
     * @param array<int, array{type: string, amount: string}>    $movements
     */
    public static function expectedAmount(string $openingFloat, array $movements): string
    {
        $total = self::normalise($openingFloat);

        foreach ($movements as $movement) {
            $type = (string) ($movement['type'] ?? '');
            $amount = self::normalise((string) ($movement['amount'] ?? '0'));

            if (TillMovementType::isInward($type)) {
                $total = bcadd($total, $amount, self::SCALE);

                continue;
            }

            if (TillMovementType::isOutward($type)) {
                $total = bcsub($total, $amount, self::SCALE);

                continue;
            }

            /* A type that is neither is not silently ignored: it is a type
               somebody added to the vocabulary without saying which way the
               money goes, and a drawer that guessed would be wrong in a way
               no report could show. */
            throw new \DomainException('A till movement type with no direction: ' . $type);
        }

        return $total;
    }

    /**
     * The total of one kind of movement, as a positive figure.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  DIRECTION IS DELIBERATELY IGNORED HERE.                       │
     * │                                                                │
     * │  `expectedAmount()` applies it, because it is answering « what │
     * │  is in the drawer ». This answers « how much went out as       │
     * │  refunds today », and a report that printed pay-outs as a      │
     * │  negative number would be inviting its reader to add up a      │
     * │  column where some rows must be subtracted.                    │
     * │                                                                │
     * │  The sign stays where it belongs: in the type, and in the      │
     * │  heading above the column.                                     │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @param array<int, array{type: string, amount: string}> $movements
     */
    public static function totalOf(array $movements, string $type): string
    {
        $total = self::normalise('0');

        foreach ($movements as $movement) {
            if ((string) ($movement['type'] ?? '') !== $type) {
                continue;
            }

            $total = bcadd($total, self::normalise((string) ($movement['amount'] ?? '0')), self::SCALE);
        }

        return $total;
    }

    /**
     * Counted minus expected.
     *
     * POSITIVE means the drawer holds more than it should — an over.
     * NEGATIVE means it holds less — a short.
     *
     * This is the one figure in the module that is allowed to be negative,
     * because here the sign is the fact: « 20 short » and « 20 over » are
     * different events, and a type cannot carry that the way it carries the
     * direction of a movement.
     */
    public static function difference(string $counted, string $expected): string
    {
        return bcsub(self::normalise($counted), self::normalise($expected), self::SCALE);
    }

    /** Did the drawer balance exactly? */
    public static function balances(string $counted, string $expected): bool
    {
        return bccomp(self::normalise($counted), self::normalise($expected), self::SCALE) === 0;
    }

    /**
     * Must this closing carry a written reason?
     *
     * Any difference at all, in either direction. An over is not good news —
     * it means something was rung wrong, and a till that only asked about
     * shorts would teach cashiers that overs do not matter.
     */
    public static function requiresReason(string $counted, string $expected): bool
    {
        return !self::balances($counted, $expected);
    }

    /**
     * Is this a figure a person could have counted?
     *
     * Not negative, and numeric. A negative count is not a short drawer — a
     * short drawer is a small count against a larger expectation — it is
     * somebody typing a minus sign, and accepting it would produce a
     * difference of the wrong magnitude and the wrong sign at once.
     */
    public static function isCountable(?string $amount): bool
    {
        if ($amount === null || trim($amount) === '' || !is_numeric($amount)) {
            return false;
        }

        return bccomp(self::normalise($amount), '0', self::SCALE) >= 0;
    }

    /**
     * Is this an amount a customer could have handed over for this sale?
     *
     * At least the price. Less than the price is not a tender, it is a part
     * payment, and this module has no word for one — accepting it would put
     * a drawer figure in the ledger that no sale explains.
     */
    public static function tenderCovers(string $tender, string $due): bool
    {
        if (!self::isCountable($tender) || !self::isCountable($due)) {
            return false;
        }

        return bccomp(self::normalise($tender), self::normalise($due), self::SCALE) >= 0;
    }

    /** What goes back across the counter. Never negative, by the guard above. */
    public static function changeDue(string $tender, string $due): string
    {
        return bcsub(self::normalise($tender), self::normalise($due), self::SCALE);
    }

    /**
     * One spelling per amount.
     *
     * P12's rule: amounts are compared by IDENTITY as well as by value, so a
     * figure that entered as `500` and one that entered as `500.0` must leave
     * here as the same string or a later comparison will find two amounts
     * where there is one.
     */
    public static function normalise(?string $amount): string
    {
        if ($amount === null || trim($amount) === '' || !is_numeric($amount)) {
            return bcadd('0', '0', self::SCALE);
        }

        return bcadd(trim($amount), '0', self::SCALE);
    }
}
