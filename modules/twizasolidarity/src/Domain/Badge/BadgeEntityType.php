<?php
/**
 * TWIZA Solidarity — the three kinds of thing a badge can be put on.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE, AND THE LIST IS CLOSED.                                        │
 * │                                                                        │
 * │  A fourth is a decision about what TWIZA is willing to say a badge      │
 * │  MEANS, not a value somebody adds to an array. An offer, for instance, │
 * │  looks like an obvious fourth and is not: an offer is a commercial     │
 * │  agreement between TWIZA and one cooperative, and a customer who saw a │
 * │  badge on it would be reading a private term as a public property.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Badge;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeEntityType
{
    /** A catalogue product, by its PrestaShop id. */
    public const PRODUCT = 'product';

    /** A cooperative, by its `ts_cooperative` id. */
    public const COOPERATIVE = 'cooperative';

    /** A catalogue category, by its PrestaShop id. */
    public const CATEGORY = 'category';

    /** @return string[] */
    public static function all(): array
    {
        return [self::PRODUCT, self::COOPERATIVE, self::CATEGORY];
    }

    public static function isValid(?string $type): bool
    {
        return $type !== null && in_array($type, self::all(), true);
    }

    /**
     * Which table holds the thing, so an assignment can be checked to point
     * at something that exists.
     *
     * Returned WITHOUT the prefix, because two of these are PrestaShop's
     * tables and one is this module's, and the caller adds what it needs.
     */
    public static function tableFor(string $type): string
    {
        $map = [
            self::PRODUCT => 'product',
            self::COOPERATIVE => 'ts_cooperative',
            self::CATEGORY => 'category',
        ];

        return $map[$type] ?? '';
    }

    /** The primary key column of that table. */
    public static function keyFor(string $type): string
    {
        $map = [
            self::PRODUCT => 'id_product',
            self::COOPERATIVE => 'id_ts_cooperative',
            self::CATEGORY => 'id_category',
        ];

        return $map[$type] ?? '';
    }

    /**
     * Does a badge on this kind of thing describe THAT THING to a customer?
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  A COOPERATIVE BADGE IS NOT A PRODUCT PROPERTY, AND THIS IS THE  │
     * │  ONE RULE MOST LIKELY TO BE BROKEN BY ACCIDENT.                  │
     * │                                                                  │
     * │  TWIZA is the seller; the cooperative is a visible, fairly paid  │
     * │  supplier. « تعاونية موثقة » beside a price reads as « this      │
     * │  product is verified », which is a different claim and one       │
     * │  nobody made. It is worse than untrue when a product has TWO     │
     * │  cooperatives, which this catalogue already has — one badge      │
     * │  would have to pick one of them and would be wrong either way.   │
     * │                                                                  │
     * │  So a cooperative badge renders where the COOPERATIVE is, and    │
     * │  anywhere else it must be introduced by its source in words.     │
     * └──────────────────────────────────────────────────────────────────┘
     */
    public static function describesItsOwnSubject(string $type): bool
    {
        return $type !== self::COOPERATIVE;
    }
}
