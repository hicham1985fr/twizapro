<?php
/**
 * TWIZA Solidarity — how one tender was paid.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  « MIXED » IS NOT IN THIS LIST, AND THAT IS THE WHOLE POINT.           │
 * │                                                                        │
 * │  A method is what ONE tender is. A sale paid two ways has two tenders, │
 * │  not a third kind of method. Putting « mixed » here would put a word   │
 * │  in the column that no single payment could ever be, and every report  │
 * │  reading that column would have to special-case it forever.            │
 * │                                                                        │
 * │  Owner decision D-4, 2026-09-14: cash, card, and sales paid with both. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHICH OF THESE REACHES THE DRAWER
 *
 * Only CASH. `entersTheDrawer()` is what `TillPolicy` asks, and a method that
 * answered wrongly would make a till short by the value of every card sale
 * with nothing on the report to explain it.
 *
 * WHY A CARD CARRIES A REFERENCE AND CASH DOES NOT
 *
 * The reference is typed by hand off the terminal's own slip. It is
 * UNVERIFIABLE by this module — nothing here talks to a gateway — and it is
 * recorded anyway, because it is the only string that lets a person match a
 * counter sale against a terminal's end-of-day list. It is evidence for a
 * human, not a check for a machine, and nothing in this module may ever treat
 * it as proof that money arrived.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Till;

final class PaymentMethod
{
    public const CASH = 'cash';
    public const CARD = 'card';

    /** @return string[] */
    public static function all(): array
    {
        return [self::CASH, self::CARD];
    }

    public static function isValid(?string $method): bool
    {
        return $method !== null && in_array($method, self::all(), true);
    }

    /**
     * Does money paid this way physically enter the till?
     *
     * The one question the drawer asks. Cash does; a card settles into a bank
     * account days later and never touches the counter.
     */
    public static function entersTheDrawer(?string $method): bool
    {
        return $method === self::CASH;
    }

    /**
     * May this method be handed more than the amount due?
     *
     * Cash can: the customer gives 50 for a 35 sale and takes 15 back. A CARD
     * CANNOT — the terminal did not hand over more money than the sale, and a
     * drawer that believed it had would be short by the difference with no row
     * explaining it.
     */
    public static function mayOverpay(?string $method): bool
    {
        return $method === self::CASH;
    }

    /** Does a tender of this kind carry a reference typed off a slip? */
    public static function carriesReference(?string $method): bool
    {
        return $method === self::CARD;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::CASH => 'Cash',
            self::CARD => 'Card',
        ];
    }
}
