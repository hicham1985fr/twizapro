<?php
/**
 * TWIZA Universe — which region or city has a page, and how it is found
 * (ADR-331 step 4). Pure.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REGION always has a page: twelve, each holding sixty to a hundred   │
 * │  products (measured 2026-10-05). « Non renseignée » is not a region.  │
 * │                                                                        │
 * │  A CITY has a page only when there is something on it: products of    │
 * │  the place, or a page an editor has published. 1 800 empty city      │
 * │  pages would be 1 800 doors to nothing — and to search engines, thin  │
 * │  content. A page switched off by its editor is no page at all.        │
 * │                                                                        │
 * │  A page is INDEXED when it holds products or words an editor wrote;   │
 * │  otherwise it is shown but kept out of search engines.               │
 * │                                                                        │
 * │  ITS ADDRESS: /region/{id}-{name} and /ville/{id}-{name} — the id      │
 * │  because Morocco has more than one city of a name; the name for       │
 * │  people. A wrong name answers 301 to the right one.                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PlacePageRules
{
    public const REGION = 'region';
    public const CITY = 'city';

    /** The region code that is not a region. */
    public const UNPLACED_REGION = 'NON-RENSEIGNEE';

    public static function isLevel(string $level): bool
    {
        return $level === self::REGION || $level === self::CITY;
    }

    /**
     * @param bool|null $pageActive null when no editor has made a page
     */
    public static function exists(string $level, string $regionCode, int $products, ?bool $pageActive): bool
    {
        if ($pageActive === false) {
            return false;
        }

        if ($level === self::REGION) {
            return $regionCode !== self::UNPLACED_REGION;
        }

        return $level === self::CITY && ($products > 0 || $pageActive === true);
    }

    public static function indexable(int $products, bool $hasEditorialText): bool
    {
        return $products > 0 || $hasEditorialText;
    }

    /** The route segment of a level, in the address. */
    public static function segment(string $level): string
    {
        return $level === self::REGION ? 'region' : 'ville';
    }
}
