<?php
/**
 * TWIZA Solidarity — storage location type.
 *
 * The type declares **intent**, never current stock state (ADR-035). A
 * `quarantine` location is somewhere goods are *meant* to be held pending
 * inspection; whether anything is in it right now is a question for the P5
 * ledger, not for this classification.
 *
 * The `sellable` distinction is the one that matters later: P7's availability
 * service counts only locations whose type is sellable. Getting that wrong would
 * silently publish damaged or quarantined goods as buyable, so it is decided
 * here, once, rather than inferred per query.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\SalesPoint;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class LocationType
{
    public const SELLABLE = 'sellable';
    public const RECEIVING = 'receiving';
    public const QUARANTINE = 'quarantine';
    public const DAMAGED = 'damaged';
    public const DISPLAY = 'display';
    public const RETURNS = 'returns';
    public const GENERAL = 'general';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::SELLABLE,
            self::RECEIVING,
            self::QUARANTINE,
            self::DAMAGED,
            self::DISPLAY,
            self::RETURNS,
            self::GENERAL,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::GENERAL;
    }

    /**
     * Types whose contents may be sold.
     *
     * **Only `sellable`.** In particular:
     *   - `display` is NOT sellable — a showroom piece is not stock a customer
     *     can be promised, and treating it as such is how you oversell the one
     *     item in the window;
     *   - `quarantine`, `damaged` and `returns` are NEVER sellable, by rule;
     *   - `receiving` holds goods that have not passed inspection yet (P6);
     *   - `general` is a neutral bucket and is deliberately not sellable, so
     *     that the default type cannot accidentally publish stock.
     *
     * @return string[]
     */
    public static function sellableTypes(): array
    {
        return [self::SELLABLE];
    }

    public static function isSellable(?string $type): bool
    {
        return $type !== null && in_array($type, self::sellableTypes(), true);
    }

    /**
     * Types that must never be sellable, whatever else changes.
     * Asserted by the test suite so a future edit cannot quietly widen the set.
     *
     * @return string[]
     */
    public static function neverSellableTypes(): array
    {
        return [self::QUARANTINE, self::DAMAGED, self::RETURNS];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::SELLABLE => 'Sellable stock',
            self::RECEIVING => 'Receiving area',
            self::QUARANTINE => 'Quarantine',
            self::DAMAGED => 'Damaged goods',
            self::DISPLAY => 'Display / showroom',
            self::RETURNS => 'Returns',
            self::GENERAL => 'General storage',
        ];
    }
}
