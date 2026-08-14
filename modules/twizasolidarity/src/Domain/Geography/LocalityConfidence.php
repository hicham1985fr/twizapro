<?php
/**
 * TWIZA Solidarity — how a locality was established, as a word rather than a number.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOT A SCORE. A SCORE OF 0.7 CANNOT BE ARGUED WITH; `exact_alias` CAN. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * §15 asks the resolver to answer "why did this address become Region X?".
 * A single float cannot: 0.7 from a postcode and 0.7 from a fuzzy name are the
 * same number and completely different claims, and the difference is exactly
 * what a later governance decision needs to see.
 *
 * The classes are ordered, and `strongerThan()` states the order, but the
 * order is only ever used to REFUSE a weaker overwrite — never to average, and
 * never to convert to a weight. A weight would be an allocation policy, and
 * this phase has none (§37).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Geography;

final class LocalityConfidence
{
    /** An informative postcode mapped to exactly one canonical entry. */
    public const EXACT_POSTCODE = 'exact_postcode';

    /** The city name matched a canonical city outright. */
    public const EXACT_CITY = 'exact_city';

    /** The city name matched an alias somebody accepted. */
    public const EXACT_ALIAS = 'exact_alias';

    /** The name identified a province but no city within it. */
    public const PROVINCE_ONLY = 'province_only';

    /** A region is known and nothing narrower is. */
    public const REGION_ONLY = 'region_only';

    /** Evidence existed and pointed two ways. Deliberately NOT a resolution. */
    public const AMBIGUOUS = 'ambiguous';

    /** Morocco, but nothing usable. Today the overwhelming majority. */
    public const UNRESOLVED = 'unresolved';

    /** Not a Moroccan address. Never forced into a Moroccan region (§11). */
    public const UNSUPPORTED_COUNTRY = 'unsupported_country';

    /**
     * Strongest first. The list IS the precedence in §12, so a reader checking
     * the algorithm against the brief has one place to look.
     *
     * @return string[]
     */
    public static function ordered(): array
    {
        return [
            self::EXACT_POSTCODE,
            self::EXACT_CITY,
            self::EXACT_ALIAS,
            self::PROVINCE_ONLY,
            self::REGION_ONLY,
            self::AMBIGUOUS,
            self::UNRESOLVED,
            self::UNSUPPORTED_COUNTRY,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::ordered(), true);
    }

    /**
     * The classes that put a region on the record.
     *
     * `AMBIGUOUS` is absent by design. Ambiguity is evidence that two answers
     * were available, which is a reason to record none — the brief's "prefer
     * false-negative locality over false geographic attribution" (§13).
     *
     * @return string[]
     */
    public static function resolving(): array
    {
        return [
            self::EXACT_POSTCODE,
            self::EXACT_CITY,
            self::EXACT_ALIAS,
            self::PROVINCE_ONLY,
            self::REGION_ONLY,
        ];
    }

    public static function resolvesRegion(?string $value): bool
    {
        return $value !== null && in_array($value, self::resolving(), true);
    }

    /**
     * Is `$candidate` strictly stronger evidence than `$incumbent`?
     *
     * Used for one purpose only: refusing to let a later, weaker match
     * overwrite an earlier, stronger one. That is the §12 invariant — "strong
     * evidence must not be overridden by weaker fuzzy evidence" — and stating
     * it as a comparison keeps it out of the resolver's control flow, where a
     * reordered `if` would silently break it.
     */
    public static function strongerThan(?string $candidate, ?string $incumbent): bool
    {
        if (!self::isValid($candidate)) {
            return false;
        }

        if (!self::isValid($incumbent)) {
            return true;
        }

        $order = array_flip(self::ordered());

        return $order[$candidate] < $order[$incumbent];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::EXACT_POSTCODE => 'Postcode mapped to exactly one place',
            self::EXACT_CITY => 'City name matched a canonical city',
            self::EXACT_ALIAS => 'City name matched an accepted alias',
            self::PROVINCE_ONLY => 'Province identified, city unknown',
            self::REGION_ONLY => 'Region identified, nothing narrower',
            self::AMBIGUOUS => 'Evidence pointed at more than one place',
            self::UNRESOLVED => 'Nothing usable in the address',
            self::UNSUPPORTED_COUNTRY => 'Address is outside Morocco',
        ];
    }
}
