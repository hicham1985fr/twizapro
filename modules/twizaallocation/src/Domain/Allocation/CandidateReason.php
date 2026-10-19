<?php
/**
 * TWIZA Solidarity — why a cooperative is, or is not, a candidate.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STABLE CODES, NOT SENTENCES.                                          │
 * │                                                                        │
 * │  These end up in audit output that P17-E3 and P17-E4 will read back    │
 * │  months later. A translated human sentence cannot be matched, counted  │
 * │  or diffed, and changes meaning the day somebody improves the wording. │
 * │  Human text is DERIVED from these; it is never the identifier.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Four namespaces, because they answer four different questions:
 *
 *   ELIGIBILITY.*  may this cooperative be considered at all? (hard, pass/fail)
 *   FACT.*         a value was loaded and can take part in a comparison
 *   ABSTAIN.*      the value is UNKNOWN — comparable to nothing
 *   REFUSED.*      no governed evidence path exists (P17-E0)
 *
 * The distinction between the last three is the one this module has spent
 * several phases protecting, and collapsing it here would undo that work.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Allocation;

final class CandidateReason
{
    public const VERSION = 'p17e2-candidate-reasons-1.0.0';

    /* ── ELIGIBILITY: hard, and every exclusion names one ─────────────── */

    /** Passed every hard rule. */
    public const ELIGIBLE = 'ELIGIBILITY.PASSED';

    /**
     * Refused by the canonical offer/cooperative/product rule.
     *
     * The specific cause is carried through from `OfferSupplyEligibility`
     * verbatim rather than re-derived, so there is exactly one place in the
     * module that decides what "eligible offer" means.
     */
    public const EXCLUDED_OFFER_RULE = 'ELIGIBILITY.OFFER_RULE';

    /** Sellable quantity cannot cover the demanded quantity. */
    public const EXCLUDED_INSUFFICIENT_SELLABLE = 'ELIGIBILITY.INSUFFICIENT_SELLABLE';

    /**
     * Sellable quantity could not be established at all.
     *
     * FAIL CLOSED. Everywhere else in this module an unknown abstains
     * harmlessly; here it cannot, because the customer is the one who would
     * find out that nobody had the goods.
     */
    public const EXCLUDED_SELLABLE_UNKNOWN = 'ELIGIBILITY.SELLABLE_UNKNOWN';

    /** The opportunity names no product this cooperative offers. */
    public const EXCLUDED_NO_MATCHING_OFFER = 'ELIGIBILITY.NO_MATCHING_OFFER';

    /* ── FACT: loaded and comparable ──────────────────────────────────── */

    public const FACT_ALLOCATIONS = 'FACT.ALLOCATIONS_LIFETIME';
    public const FACT_EXPOSURE = 'FACT.ELIGIBLE_EXPOSURE_LIFETIME';
    public const FACT_LAST_ALLOCATED = 'FACT.LAST_ALLOCATED_AT';
    public const FACT_REGION = 'FACT.SELLER_REGION';
    public const FACT_PROVINCE = 'FACT.SELLER_PROVINCE';
    public const FACT_CITY = 'FACT.SELLER_CITY';
    public const FACT_SELLABLE = 'FACT.SELLABLE_QUANTITY';
    /** ADR-327 §4 — holds, valid, a badge that prefers it for this product. */
    public const FACT_BADGE_PREFERENCE = 'FACT.BADGE_PREFERENCE';

    /* ── ABSTAIN: unknown, and never silently a zero ──────────────────── */

    public const ABSTAIN_NEVER_ALLOCATED = 'ABSTAIN.NO_ALLOCATION_HISTORY';
    public const ABSTAIN_REGION_UNKNOWN = 'ABSTAIN.SELLER_REGION_UNKNOWN';
    public const ABSTAIN_PROVINCE_UNKNOWN = 'ABSTAIN.SELLER_PROVINCE_UNKNOWN';
    public const ABSTAIN_CITY_UNKNOWN = 'ABSTAIN.SELLER_CITY_UNKNOWN';
    public const ABSTAIN_CUSTOMER_LOCALITY_UNKNOWN = 'ABSTAIN.CUSTOMER_LOCALITY_UNKNOWN';

    /* ── REFUSED: no evidence path anywhere (P17-E0) ──────────────────── */

    public const REFUSED_PERFORMANCE = 'REFUSED.NO_EVIDENCE_PATH';

    /* ── SOURCE: where a loaded value came from ───────────────────────── */

    public const SOURCE_NATURAL = 'SOURCE.NATURAL_PRODUCTION';
    public const SOURCE_SYNTHETIC = 'SOURCE.SYNTHETIC_TEST';

    /** @return string[] */
    public static function all(): array
    {
        $out = [];

        foreach ((new \ReflectionClass(self::class))->getConstants() as $name => $value) {
            if ($name !== 'VERSION') {
                $out[] = $value;
            }
        }

        return $out;
    }

    /**
     * Is this a well-formed reason code?
     *
     * Namespace-and-name, uppercase, no spaces — so a code can never quietly
     * become a sentence somebody translated.
     */
    public static function isWellFormed(string $code): bool
    {
        return preg_match('/^(ELIGIBILITY|FACT|ABSTAIN|REFUSED|SOURCE)\.[A-Z0-9_]+$/', $code) === 1;
    }

    /** Does this code exclude a candidate? */
    public static function isExclusion(string $code): bool
    {
        return strpos($code, 'ELIGIBILITY.') === 0 && $code !== self::ELIGIBLE;
    }
}
