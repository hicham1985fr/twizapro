<?php
/**
 * TWIZA Solidarity — the arithmetic of « what to collect ».
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS POLICY MULTIPLIES AND ADDS. IT DOES NOT PRICE.                   │
 * │                                                                        │
 * │  Every unit figure it is given came out of PrestaShop's own pricing —  │
 * │  `Product::getPriceStatic()`, called by `CounterQuote` — already        │
 * │  carrying whatever tax, group reduction and specific price apply. This │
 * │  file derives none of those and must never learn how.                  │
 * │                                                                        │
 * │  It exists so that the summation obeys P12: decimal strings at scale   │
 * │  6, bcmath, no float, no round(). An application service that summed    │
 * │  with `+` would undo at the last step the exactness the rest of the    │
 * │  module pays for everywhere else.                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A QUOTE IS NOT A TILL FIGURE
 *
 * `TillPolicy` answers « what is in the drawer ». This answers « what should
 * the customer hand over ». They meet at exactly one point — `tenderCovers()`
 * compares a tender against a due — and keeping them apart means a change to
 * how a drawer reconciles cannot silently change what a cashier is told to
 * collect.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Pos;

final class CounterQuotePolicy
{
    public const VERSION = 'pos-cash-2-quote-policy-1.0.0';

    /** The same scale as every other money figure in this module. */
    public const SCALE = 6;

    /**
     * One line: a unit price taken as many times as it was rung.
     *
     * The quantity is an int because a counter sells whole articles. A
     * fractional quantity here would be a weighing scale, which this module
     * has no vocabulary for and must not pretend to.
     */
    public static function lineTotal(string $unit, int $quantity): string
    {
        if ($quantity < 1) {
            return self::normalise('0');
        }

        return bcmul(self::normalise($unit), (string) $quantity, self::SCALE);
    }

    /**
     * The running total.
     *
     * @param array<int, string> $lineTotals
     */
    public static function sum(array $lineTotals): string
    {
        $total = self::normalise('0');

        foreach ($lineTotals as $line) {
            $total = bcadd($total, self::normalise($line), self::SCALE);
        }

        return $total;
    }

    /**
     * One amount less another.
     *
     * Added for the receipt, which needs the TAX on a line — the
     * difference between what it cost with tax and without. That
     * subtraction belongs here for the same reason every other one does:
     * an application service doing it with `-` would undo at the last
     * step the exactness the rest of the module pays for.
     *
     * Never negative: on a receipt a negative tax is not a fact, it is a
     * pair of figures somebody wrote down the wrong way round.
     */
    public static function less(string $amount, string $subtract): string
    {
        $left = bcsub(self::normalise($amount), self::normalise($subtract), self::SCALE);

        return bccomp($left, '0', self::SCALE) < 0 ? self::normalise('0') : $left;
    }

    /**
     * Did the order charge what the screen said it would?
     *
     * The screen shows this quote and then takes a tender against it. If the
     * order that follows charges something else, the cashier collected the
     * wrong money — so this comparison is what the integrity check
     * `pos_quote_disagrees_with_order` is built on, and it is exact: a
     * marketplace that tolerated « close enough » here would be one where
     * nobody could say which of the two figures was the sale.
     */
    public static function matches(string $quoted, string $charged): bool
    {
        return bccomp(self::normalise($quoted), self::normalise($charged), self::SCALE) === 0;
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
