<?php
/**
 * TWIZA Solidarity — how precisely can this cooperative be compared to a customer?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  INCOMPLETE GEOGRAPHY REDUCES PRECISION. IT NEVER REDUCES ELIGIBILITY. │
 * │                                                                        │
 * │  Owner decision E-D says an unknown customer location must never mean  │
 * │  "remote" or "ineligible". The same rule applies to the SELLER side,   │
 * │  and for a stronger reason: a cooperative that has not finished its    │
 * │  profile has not done anything wrong, and turning a blank form field   │
 * │  into lost orders would be a penalty nobody voted for.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS IS NOT A VALIDATION RULE
 *
 * The obvious reading of "require cooperatives to declare province and city"
 * is to make the columns NOT NULL and reject a save without them. Measured
 * first, that turns out to be both unnecessary and harmful:
 *
 *   · `CooperativeValidator` ALREADY enforces the full hierarchy when the
 *     fields are supplied — province must belong to the region, city to both.
 *     Nothing is unguarded; the values are simply absent.
 *   · `LocalityLadder` already abstains per LEVEL, so a cooperative with only
 *     a region is compared at region and the finer questions never arise.
 *     Nothing is broken today; it is only coarser than it could be.
 *   · Making the fields mandatory would block the next save of every existing
 *     cooperative, including saves that have nothing to do with geography.
 *
 * So this class measures and reports. It does not coerce. Filling the fields
 * is a business action, and the module's job is to make the cost of leaving
 * them blank visible rather than to punish it.
 *
 * WHO MAY FILL THEM
 *
 * `ProfileFieldPolicy::reviewedFields()` already governs all three: the
 * cooperative PROPOSES and an employee APPLIES. That is the right shape and
 * this class does not change it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Geography;

final class SellerLocalityCompleteness
{
    public const VERSION = 'geo2b-seller-locality-completeness-1.0.0';

    /* ── the precision a profile can support, coarsest first ──────────── */

    /** Nothing declared. The locality stage abstains entirely for this seller. */
    public const NONE = 'none';

    /** Region only — comparable at region, and at "nearest region" once sourced. */
    public const REGION = 'region';

    /** Region and province. */
    public const PROVINCE = 'province';

    /** Region, province and city: every rung of the ladder is reachable. */
    public const CITY = 'city';

    /** @return string[] coarsest to finest */
    public static function levels(): array
    {
        return [self::NONE, self::REGION, self::PROVINCE, self::CITY];
    }

    /**
     * What a profile actually supports.
     *
     * Deliberately strict about ORDER: a city without a province does not
     * count as city precision, because the ladder walks city → province →
     * region and a gap in the middle means the province rung silently
     * abstains while the city rung answers. A profile like that is a data
     * defect, not a finer measurement, and `gaps()` reports it as one.
     */
    public static function precision(?int $region, ?int $province, ?int $city): string
    {
        if (!self::isSet($region)) {
            return self::NONE;
        }

        if (!self::isSet($province)) {
            return self::REGION;
        }

        return self::isSet($city) ? self::CITY : self::PROVINCE;
    }

    /**
     * Which fields are still blank, in the order they should be filled.
     *
     * @return string[]
     */
    public static function missing(?int $region, ?int $province, ?int $city): array
    {
        $out = [];

        if (!self::isSet($region)) { $out[] = 'id_ts_geo_region'; }
        if (!self::isSet($province)) { $out[] = 'id_ts_geo_province'; }
        if (!self::isSet($city)) { $out[] = 'id_ts_geo_city'; }

        return $out;
    }

    /**
     * A hole in the middle of the hierarchy.
     *
     * A city with no province, or either with no region. The validator refuses
     * to CREATE one of these, so any that exist arrived before the rule or by
     * a path that bypassed it — which is exactly what a diagnostic is for.
     *
     * @return string[]
     */
    public static function gaps(?int $region, ?int $province, ?int $city): array
    {
        $bad = [];

        if (self::isSet($city) && !self::isSet($province)) {
            $bad[] = 'a city is declared without a province';
        }

        if (self::isSet($city) && !self::isSet($region)) {
            $bad[] = 'a city is declared without a region';
        }

        if (self::isSet($province) && !self::isSet($region)) {
            $bad[] = 'a province is declared without a region';
        }

        return $bad;
    }

    /**
     * The finest ladder rung this profile can ever reach.
     *
     * Named for the LocalityLadder constants a reader will recognise, without
     * importing the simulation namespace — a domain class must not depend on
     * the laboratory (the P17-C firewall).
     */
    public static function finestComparison(?int $region, ?int $province, ?int $city): string
    {
        switch (self::precision($region, $province, $city)) {
            case self::CITY: return 'LOCALITY_SAME_CITY';
            case self::PROVINCE: return 'LOCALITY_SAME_PROVINCE';
            case self::REGION: return 'LOCALITY_SAME_REGION';
            default: return 'LOCALITY_ABSTAINED_UNKNOWN';
        }
    }

    /* ── the questions that must keep answering "no" ──────────────────── */

    /**
     * Does an incomplete profile make a cooperative ineligible?
     *
     * NEVER. This is the seller-side statement of owner decision E-D, and it
     * is a method rather than a comment so that a future caller reaching for
     * "skip sellers without a city" finds the answer already written down.
     */
    public static function blocksEligibility(): bool
    {
        return false;
    }

    /** Does it lower a fairness deficit, or cost a turn? Never. */
    public static function affectsFairness(): bool
    {
        return false;
    }

    /**
     * Should the missing values be guessed from the postal address?
     *
     * No. `CustomerLocalityResolver` refuses to parse a street for the same
     * reason, and `latitude`/`longitude` are governance-owned precisely
     * because "no resolver exists and none is fabricated here". A guessed
     * province is indistinguishable downstream from a declared one.
     */
    public static function mayInferFromAddress(): bool
    {
        return false;
    }

    /** Is this a validation rule that can refuse a save? No — it measures. */
    public static function isEnforcedAtSave(): bool
    {
        return false;
    }

    private static function isSet(?int $v): bool
    {
        return $v !== null && $v > 0;
    }
}
