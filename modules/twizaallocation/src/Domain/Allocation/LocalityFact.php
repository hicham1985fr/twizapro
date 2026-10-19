<?php
/**
 * TWIZA Solidarity — what is actually known about where the customer is.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ONLY HONEST ANSWER TODAY IS USUALLY "UNKNOWN", AND THAT IS A      │
 * │  VALUE RATHER THAN A GAP.                                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The architecture review measured the ground truth: `ts_geo_province` and
 * `ts_geo_city` are empty, cooperative province/city/coordinates are NULL, and
 * 580 of 788 customer addresses carry `city = "-"`. There is no path from a
 * PrestaShop address to a TWIZA region.
 *
 * So the observer records what it can see and says `unresolved` when it cannot
 * see anything — never a region inferred from a malformed city string. A
 * fabricated locality would poison every future fairness measurement in a way
 * that is undetectable afterwards.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Allocation;

final class LocalityFact
{
    /** Both sides resolved, and they agree. */
    public const SAME_REGION = 'same_region';

    /** Both sides resolved, and they differ. */
    public const DIFFERENT_REGION = 'different_region';

    /** The seller's region is known; the customer's is not. */
    public const CUSTOMER_UNRESOLVED = 'customer_unresolved';

    /** The customer's region is known; the seller's is not. */
    public const SELLER_UNRESOLVED = 'seller_unresolved';

    /** Neither side is resolvable. Today, the usual answer. */
    public const UNRESOLVED = 'unresolved';

    /** @return string[] */
    public static function all(): array
    {
        return [self::SAME_REGION, self::DIFFERENT_REGION, self::CUSTOMER_UNRESOLVED,
            self::SELLER_UNRESOLVED, self::UNRESOLVED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** Only these two support a locality comparison at all. */
    public static function comparable(): array
    {
        return [self::SAME_REGION, self::DIFFERENT_REGION];
    }

    public static function isComparable(?string $value): bool
    {
        return $value !== null && in_array($value, self::comparable(), true);
    }

    /**
     * Compare two region ids, where 0 or null means "not known".
     *
     * NOTHING is inferred. A city string, a postcode or a country is never
     * turned into a region here, because no resolver exists and inventing one
     * inside an observer is how fake data enters a research record.
     */
    public static function compare(?int $customerRegion, ?int $sellerRegion): string
    {
        $customerKnown = $customerRegion !== null && $customerRegion > 0;
        $sellerKnown = $sellerRegion !== null && $sellerRegion > 0;

        if (!$customerKnown && !$sellerKnown) {
            return self::UNRESOLVED;
        }

        if (!$customerKnown) {
            return self::CUSTOMER_UNRESOLVED;
        }

        if (!$sellerKnown) {
            return self::SELLER_UNRESOLVED;
        }

        return $customerRegion === $sellerRegion ? self::SAME_REGION : self::DIFFERENT_REGION;
    }
}
