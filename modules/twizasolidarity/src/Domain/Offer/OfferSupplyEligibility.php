<?php
/**
 * TWIZA Solidarity — is this offer a supply candidate RIGHT NOW?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE RULE, FIVE CALL SITES. PURE — NO DATABASE, NO CLOCK, NO SESSION.  │
 * │                                                                         │
 * │  Availability, replenishment selection, replenishment revalidation,    │
 * │  the back office and the cooperative space each used to answer this    │
 * │  question in their own SQL. Four of the five never looked at           │
 * │  `product.active`, and the fifth looked at it privately. They are one  │
 * │  function now.                                                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * STORED GOVERNANCE STATE + CURRENT CATALOGUE FACTS = EFFECTIVE ELIGIBILITY
 *
 * `OfferStatus` and `eligibility_status` are decisions TWIZA took and wrote
 * down. `product.active` is a fact about the catalogue that changes without
 * anybody touching the offer. This class combines them and stores nothing:
 *
 *   - a deactivated product makes the offer ineffective **immediately**;
 *   - it does not change `OfferStatus`, `eligibility_status` or `active`;
 *   - reactivating the product restores effectiveness **by itself**, provided
 *     every other condition still holds.
 *
 * That is ADR-208, and it is why this is a function rather than a column. A
 * deactivation is usually temporary, happens in PrestaShop outside this
 * module's transaction, and mutating the offer would destroy a commercial
 * state nothing then restores.
 *
 * WHY THE REASON IS RETURNED, NOT JUST A BOOLEAN
 *
 * "Not eligible" is useless to the person who has to act on it. The
 * cooperative needs to know TWIZA withdrew the product; the operator needs to
 * know the cooperative's verification lapsed. The named reason is the whole
 * difference between a diagnostic and a shrug.
 *
 * WHAT IT DOES NOT DECIDE
 *
 * Whether stock exists. That is `AvailabilityEligibilityPolicy`, which
 * classifies units from thirteen factual columns and is untouched by this. An
 * offer can be a perfectly eligible supply candidate with no stock at all —
 * that is what `made_to_order` means (ADR-091).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;

final class OfferSupplyEligibility
{
    public const VERSION = 'OFFER_SUPPLY_ELIGIBILITY_V1';

    /* ── Reasons. Ordered as they are evaluated, most fundamental first. ── */

    /** A required fact was not supplied. Fails closed, and says which. */
    public const REASON_INCOMPLETE_ROW = 'eligibility_row_incomplete';

    public const REASON_COOPERATIVE_INACTIVE = 'cooperative_inactive';
    public const REASON_COOPERATIVE_NOT_APPROVED = 'cooperative_not_approved';
    public const REASON_COOPERATIVE_NOT_VERIFIED = 'cooperative_not_verified';

    public const REASON_OFFER_INACTIVE = 'offer_inactive';
    public const REASON_OFFER_NOT_APPROVED = 'offer_not_approved';
    public const REASON_OFFER_NOT_ELIGIBLE = 'offer_not_eligible';

    /** The catalogue product is gone. */
    public const REASON_PRODUCT_MISSING = 'product_missing';

    /**
     * The catalogue product exists and TWIZA has switched it off.
     *
     * The one reason this class was written for. Everything above it was
     * already enforced somewhere; this was enforced nowhere except the SSP-2
     * read model (ADR-208).
     */
    public const REASON_PRODUCT_INACTIVE = 'product_inactive';

    /**
     * The facts every reader must supply.
     *
     * The contract that stops the consumers drifting apart again: a query
     * that fetches fewer columns than this cannot answer the question, and
     * `describeMissing()` names what it forgot rather than guessing a default.
     *
     * @return string[]
     */
    public static function requiredFields(): array
    {
        return [
            'offer_active',
            'offer_status',
            'offer_eligibility_status',
            'cooperative_active',
            'cooperative_status',
            'cooperative_verification_status',
            'product_found',
            'product_active',
        ];
    }

    /**
     * Fields the row is missing, if any.
     *
     * `null` counts as missing for `product_found` and `product_active`,
     * because a LEFT JOIN that matched nothing returns null and "the product
     * is gone" must not be mistaken for "nobody asked".
     *
     * @param array<string, mixed> $row
     *
     * @return string[]
     */
    public static function describeMissing(array $row): array
    {
        $missing = [];

        foreach (self::requiredFields() as $field) {
            if (!array_key_exists($field, $row)) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    /**
     * The decision, with its reason.
     *
     * @param array<string, mixed> $row
     *
     * @return array{eligible: bool, reason: string}
     */
    public static function decide(array $row): array
    {
        $missing = self::describeMissing($row);

        if ($missing !== []) {
            /* A reader that forgot a fact gets a refusal, not a guess. */
            return self::no(self::REASON_INCOMPLETE_ROW);
        }

        /* The cooperative first: an offer under an ineligible cooperative is
           not a candidate however good the offer looks (P7A §3). */
        if ((int) $row['cooperative_active'] !== 1) {
            return self::no(self::REASON_COOPERATIVE_INACTIVE);
        }

        if ((string) $row['cooperative_status'] !== CooperativeStatus::APPROVED) {
            return self::no(self::REASON_COOPERATIVE_NOT_APPROVED);
        }

        if ((string) $row['cooperative_verification_status'] !== VerificationStatus::VERIFIED) {
            return self::no(self::REASON_COOPERATIVE_NOT_VERIFIED);
        }

        /* Then the offer's own recorded state. */
        if ((int) $row['offer_active'] !== 1) {
            return self::no(self::REASON_OFFER_INACTIVE);
        }

        if ((string) $row['offer_status'] !== OfferStatus::APPROVED) {
            return self::no(self::REASON_OFFER_NOT_APPROVED);
        }

        if ((string) $row['offer_eligibility_status'] !== OfferEligibility::ELIGIBLE) {
            return self::no(self::REASON_OFFER_NOT_ELIGIBLE);
        }

        /* And finally the catalogue, which nobody owns but PrestaShop. */
        if ($row['product_found'] === null || (int) $row['product_found'] < 1) {
            return self::no(self::REASON_PRODUCT_MISSING);
        }

        if ($row['product_active'] === null || (int) $row['product_active'] !== 1) {
            return self::no(self::REASON_PRODUCT_INACTIVE);
        }

        return ['eligible' => true, 'reason' => ''];
    }

    /** @param array<string, mixed> $row */
    public static function isEligible(array $row): bool
    {
        return self::decide($row)['eligible'];
    }

    /**
     * Filter a list of factual rows down to the eligible ones.
     *
     * The shape every consumer actually needs, so none of them writes its own
     * loop and quietly gets the condition wrong.
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array<int, array<string, mixed>>
     */
    public static function filter(array $rows): array
    {
        $out = [];

        foreach ($rows as $row) {
            if (self::isEligible($row)) {
                $out[] = $row;
            }
        }

        return array_values($out);
    }

    /**
     * The reasons that are the catalogue's doing rather than the module's.
     *
     * Useful to a caller that wants to say "TWIZA withdrew this" differently
     * from "your verification lapsed".
     *
     * @return string[]
     */
    public static function catalogueReasons(): array
    {
        return [self::REASON_PRODUCT_MISSING, self::REASON_PRODUCT_INACTIVE];
    }

    /** @return string[] */
    public static function allReasons(): array
    {
        return [
            self::REASON_INCOMPLETE_ROW,
            self::REASON_COOPERATIVE_INACTIVE,
            self::REASON_COOPERATIVE_NOT_APPROVED,
            self::REASON_COOPERATIVE_NOT_VERIFIED,
            self::REASON_OFFER_INACTIVE,
            self::REASON_OFFER_NOT_APPROVED,
            self::REASON_OFFER_NOT_ELIGIBLE,
            self::REASON_PRODUCT_MISSING,
            self::REASON_PRODUCT_INACTIVE,
        ];
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'answers' => 'Is this cooperative offer an operational supply candidate right now?',
            'combines' => 'Stored governance state (cooperative and offer) with current catalogue facts (product existence and activity).',
            'stores' => 'Nothing. It is derived on every read (ADR-208).',
            'never' => 'Mutates OfferStatus, eligibility_status or active. A deactivated product changes no record.',
            'reversible' => 'Reactivating the product restores effectiveness by itself, if every other condition still holds.',
            'not_stock' => 'It says nothing about whether units exist — that is AvailabilityEligibilityPolicy.',
        ];
    }

    /** @return array{eligible: bool, reason: string} */
    private static function no(string $reason): array
    {
        return ['eligible' => false, 'reason' => $reason];
    }
}
