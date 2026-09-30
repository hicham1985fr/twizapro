<?php
/**
 * TWIZA Solidarity — is this a proposal TWIZA could actually decide on?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT REUSES `OfferValidator` FOR THE SUPPLY TERMS.                      │
 * │                                                                         │
 * │  A proposal carries the same commercial terms an offer does, because   │
 * │  the whole point is that an approved one seeds a draft offer. Two      │
 * │  copies of the price and capacity rules would drift exactly as five    │
 * │  copies of the eligibility rule did before SSP-3A (ADR-212).           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT A PROPOSAL IS NOT
 *
 * A second product catalogue. It carries enough for TWIZA to decide *whether
 * it wants this product* — a name, a description, a suggested category, a
 * cooperative reference — and the supply terms the cooperative is asking for.
 * Canonical catalogue truth stays in PrestaShop, after materialisation, and
 * this class deliberately validates nothing about tax, selling price, EAN,
 * shop association or activation, because none of those is the cooperative's
 * to state (D4, ADR-207).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Proposal;

use Twiza\Solidarity\Domain\Offer\OfferValidator;
use Twiza\Solidarity\Domain\Offer\SupplyMode;

final class ProductProposalValidator
{
    public const NAME_MAX = 128;
    public const DESCRIPTION_MAX = 4000;
    public const CATEGORY_HINT_MAX = 128;
    public const REFERENCE_MAX = 64;
    public const MAKER_MAX = 160;
    public const REASON_MAX = 255;

    /**
     * What the cooperative describes: the product it wants TWIZA to carry.
     *
     * @return string[]
     */
    public static function descriptiveFields(): array
    {
        return ['proposed_name', 'proposed_description', 'proposed_category_hint',
            'cooperative_reference', 'proposed_maker_name'];
    }

    /**
     * What the cooperative asks for: the terms that will seed a draft offer.
     *
     * Deliberately the same eight `OfferTermsFingerprint` covers, minus the
     * two order limits, which an offer defaults sensibly and which nobody has
     * asked a proposal to carry. Adding them later is additive.
     *
     * @return string[]
     */
    public static function termFields(): array
    {
        return ['requested_purchase_price', 'currency_iso',
            'preparation_days_min', 'preparation_days_max',
            'production_capacity_quantity', 'production_capacity_period',
            'default_supply_mode'];
    }

    /** @return string[] */
    public static function editableFields(): array
    {
        return array_merge(self::descriptiveFields(), self::termFields());
    }

    /**
     * Fields a cooperative must never send, whatever the form contains.
     *
     * The catalogue ones are the point: a proposal that could carry
     * `id_product`, a selling price or a tax group would be a cooperative
     * writing the catalogue by proxy.
     *
     * @return string[]
     */
    public static function forbiddenFields(): array
    {
        return [
            'id_ts_product_proposal', 'id_ts_cooperative', 'code', 'status',
            'resulting_id_product', 'resulting_id_ts_cooperative_product_offer',
            'reviewed_by_employee', 'reviewed_at', 'review_reason',
            'materialized_by_employee', 'materialized_at',
            'submitted_at', 'withdrawn_at',
            /* Catalogue truth. None of this is the cooperative's to state. */
            'id_product', 'price', 'wholesale_price', 'id_tax_rules_group',
            'active', 'id_category_default', 'id_shop', 'ean13', 'quantity',
            'eligibility_status',
        ];
    }

    /**
     * Which forbidden fields a payload actually carried.
     *
     * Reported rather than silently dropped: a request carrying
     * `id_tax_rules_group` is not a typo.
     *
     * @param array<string, mixed> $data
     *
     * @return string[]
     */
    public static function detectForbiddenFields(array $data): array
    {
        return array_values(array_intersect(array_keys($data), self::forbiddenFields()));
    }

    /**
     * The editable fields, extracted from anything.
     *
     * Everything else is dropped here, before validation and long before SQL —
     * the first of three narrowings, as SSP-3B established (ADR-215).
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function fields(array $data): array
    {
        $out = [];

        foreach (self::editableFields() as $field) {
            $out[$field] = array_key_exists($field, $data) ? $data[$field] : null;
        }

        return $out;
    }

    /**
     * Every reason this proposal cannot be stored.
     *
     * @param array<string, mixed> $data
     *
     * @return string[] empty when valid
     */
    public static function validate(array $data): array
    {
        $f = self::fields($data);
        $errors = [];

        /* ── What it is ── */

        $name = trim((string) ($f['proposed_name'] ?? ''));

        if ($name === '') {
            $errors[] = 'A product name is required.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors[] = 'The product name is too long.';
        }

        $description = trim((string) ($f['proposed_description'] ?? ''));

        if ($description === '') {
            /* TWIZA is being asked to carry a product it has never seen. A
               name alone is not something a reviewer can decide on. */
            $errors[] = 'A description is required — TWIZA reviews this to decide whether to carry the product.';
        } elseif (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors[] = 'The description is too long.';
        }

        if (mb_strlen(trim((string) ($f['proposed_category_hint'] ?? ''))) > self::CATEGORY_HINT_MAX) {
            $errors[] = 'The suggested category is too long.';
        }

        if (mb_strlen(trim((string) ($f['cooperative_reference'] ?? ''))) > self::REFERENCE_MAX) {
            $errors[] = 'Your internal reference is too long.';
        }

        if (mb_strlen(trim((string) ($f['proposed_maker_name'] ?? ''))) > self::MAKER_MAX) {
            $errors[] = 'The maker\'s name is too long.';
        }

        /* ── What it would cost: the offer's own rules, not a second copy ── */

        foreach (OfferValidator::validatePrice($f['requested_purchase_price']) as $error) {
            $errors[] = $error;
        }

        if (OfferValidator::normalisePrice($f['requested_purchase_price']) <= 0) {
            $errors[] = 'A requested purchase price must be greater than zero.';
        }

        $currency = strtoupper(trim((string) ($f['currency_iso'] ?? '')));

        if ($currency === '') {
            $errors[] = 'A currency is required.';
        } elseif ($currency !== OfferValidator::CURRENCY) {
            $errors[] = 'Only ' . OfferValidator::CURRENCY . ' is supported in this version.';
        }

        /* `validatePreparation()` also enforces the made-to-order window, which
           is why the supply mode is passed through to it. */
        foreach (OfferValidator::validatePreparation([
            'preparation_days_min' => $f['preparation_days_min'],
            'preparation_days_max' => $f['preparation_days_max'],
            'default_supply_mode' => $f['default_supply_mode'],
        ]) as $error) {
            $errors[] = $error;
        }

        foreach (OfferValidator::validateCapacity([
            'production_capacity_quantity' => $f['production_capacity_quantity'],
            'production_capacity_period' => $f['production_capacity_period'],
        ]) as $error) {
            $errors[] = $error;
        }

        if (!SupplyMode::isValid((string) ($f['default_supply_mode'] ?? ''))) {
            $errors[] = 'Unknown supply mode.';
        }

        /* Capacity zero is a request not to supply, which is not a thing a
           proposal can mean — the same rule SSP-3B applied to revisions (D12). */
        $capacity = $f['production_capacity_quantity'];

        if ($capacity !== null && $capacity !== '' && (int) $capacity === 0) {
            $errors[] = 'A production capacity of zero says you cannot make it. '
                . 'Leave it empty if it is not stated yet.';
        }

        return $errors;
    }

    /**
     * Is this proposal complete enough to be handed to TWIZA?
     *
     * The same rules as `validate()`, asked as one question at the moment the
     * cooperative stops being able to change it. A submitted proposal with a
     * missing description would be a reviewer's dead end.
     *
     * @param array<string, mixed> $proposal
     *
     * @return string[]
     */
    public static function describeIncomplete(array $proposal): array
    {
        return self::validate($proposal);
    }

    /**
     * A revendeur or an agrégateur must say who MAKES what it proposes
     * before TWIZA is asked to decide (schema 48). Asked at submission, not
     * on a draft: a draft is where that name is still being found.
     *
     * @param array<string, mixed> $proposal
     *
     * @return string[]
     */
    public static function describeMissingMaker(array $proposal, bool $suppliesWhatOthersMake): array
    {
        if (!$suppliesWhatOthersMake || trim((string) ($proposal['proposed_maker_name'] ?? '')) !== '') {
            return [];
        }

        return ['Say who makes this product: the workshop, the artisan or the producer. Customers are told the maker, never the seller.'];
    }

    /** A review reason that actually says something. */
    public static function validateReason(string $reason): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            return ['A reason is required — the cooperative reads it.'];
        }

        if (mb_strlen($reason) > self::REASON_MAX) {
            return ['The reason is too long.'];
        }

        return [];
    }
}
