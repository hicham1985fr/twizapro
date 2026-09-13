<?php
/**
 * TWIZA Solidarity — what can put money into a drawer or take it out.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FOUR KINDS, AND THE SIGN IS CARRIED BY THE TYPE, NEVER BY THE AMOUNT. │
 * │                                                                        │
 * │  This is P12's rule, restated here because it is the one that decides  │
 * │  whether a Z report can ever be wrong in a way nobody notices: an      │
 * │  amount is ALWAYS POSITIVE and the type says which direction it went.  │
 * │  A negative amount on a sale would silently become a refund, and the   │
 * │  row would be indistinguishable from one somebody meant.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY `PAY_IN` AND `PAY_OUT` EXIST BEFORE ANYTHING USES THEM
 *
 * A drawer in a real shop is opened for things that are not sales: a float
 * topped up mid-shift, a delivery paid in cash, money taken to the bank. If
 * the vocabulary has no word for those, the first time one happens somebody
 * either records it as a sale — which corrupts the day's takings — or records
 * nothing, and the count is short with no explanation.
 *
 * They are declared and unreachable today: no screen writes one. The seam
 * before the door, as `OwnedResource` and `SpaceSection` both do it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Till;

final class TillMovementType
{
    /** A counter sale. Money in. */
    public const SALE = 'sale';

    /** Money handed back across the counter. Out. Declared, not yet built. */
    public const REFUND = 'refund';

    /** Cash put into the drawer that is not a sale. In. Declared. */
    public const PAY_IN = 'pay_in';

    /** Cash taken out that is not a refund — a bank run, a supplier. Out. */
    public const PAY_OUT = 'pay_out';

    /** @return string[] */
    public static function all(): array
    {
        return [self::SALE, self::REFUND, self::PAY_IN, self::PAY_OUT];
    }

    /**
     * The ones a screen may write today.
     *
     * Sales only. Everything else is vocabulary waiting for the phase that
     * needs it, and `isRecordable()` is what stops it being written early by
     * a caller that happened to know the constant's name.
     *
     * @return string[]
     */
    public static function recordable(): array
    {
        return [self::SALE];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::SALE => 'Counter sale',
            self::REFUND => 'Refund at the counter',
            self::PAY_IN => 'Cash put in',
            self::PAY_OUT => 'Cash taken out',
        ];
    }

    public static function isValid(?string $type): bool
    {
        return $type !== null && in_array($type, self::all(), true);
    }

    public static function isRecordable(?string $type): bool
    {
        return $type !== null && in_array($type, self::recordable(), true);
    }

    /**
     * Does this type add to the drawer, or take from it?
     *
     * The only place the sign lives. `TillPolicy::expectedAmount()` asks this
     * and nothing else decides it, so a fifth type cannot be added without
     * somebody saying which way it goes.
     */
    public static function isInward(?string $type): bool
    {
        return $type === self::SALE || $type === self::PAY_IN;
    }

    public static function isOutward(?string $type): bool
    {
        return $type === self::REFUND || $type === self::PAY_OUT;
    }
}
