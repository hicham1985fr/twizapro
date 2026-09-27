<?php
/**
 * TWIZA Solidarity — validation for a cooperative product offer.
 *
 * Pure: no database, no PrestaShop. Everything it needs about the outside
 * world — does the product exist, does the combination belong to it, is the
 * cooperative approved — arrives in `$context`, gathered by the caller under
 * the same lock that will write the row.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;

final class OfferValidator
{
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9_-]{1,31}$/';

    /** V1 is Morocco only. Stored explicitly so a later currency cannot be assumed. */
    public const CURRENCY = 'MAD';

    /**
     * A product-level offer stores 0, never NULL (ADR-043).
     *
     * MariaDB treats NULLs as distinct inside a UNIQUE index, so NULL would
     * allow unlimited duplicate "general" offers for the same cooperative and
     * product. 0 is PrestaShop's own sentinel for "no combination".
     */
    public const NO_COMBINATION = 0;

    /**
     * Keys that must never reach an offer. P4 models a supply *arrangement*;
     * quantity, batches, sales points and storage locations belong to P5 and
     * would each be a second source of truth if they appeared here.
     *
     * @return string[]
     */
    public static function forbiddenFields(): array
    {
        return [
            'quantity', 'qty', 'stock', 'stock_level', 'physical_quantity',
            'quantity_on_hand', 'qty_on_hand', 'qty_reserved', 'available',
            'id_ts_stock_batch', 'batch', 'batch_ref', 'lot',
            'id_ts_sales_point', 'id_ts_storage_location',
            'selling_price', 'price_ttc', 'retail_price', 'customer_price',
            'id_order', 'id_order_detail', 'reservation',
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return string[] the offending keys
     */
    public static function detectForbiddenFields(array $data): array
    {
        $found = [];

        foreach (self::forbiddenFields() as $key) {
            if (array_key_exists($key, $data)) {
                $found[] = $key;
            }
        }

        return $found;
    }

    /**
     * Validate an offer payload.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context id (int), code_taken_by (int),
     *                                      pair_taken_by (int),
     *                                      product_exists (bool),
     *                                      product_has_combinations (bool),
     *                                      combination_product_id (int),
     *                                      cooperative_exists (bool),
     *                                      cooperative_status (string),
     *                                      cooperative_verification (string),
     *                                      cooperative_active (bool)
     *
     * @return string[]
     */
    public static function validate(array $data, array $context): array
    {
        $errors = [];

        /* ── code ── */
        $code = isset($data['code']) ? trim((string) $data['code']) : '';
        if ($code === '') {
            $errors[] = 'An offer code is required.';
        } elseif (preg_match(self::CODE_PATTERN, $code) !== 1) {
            $errors[] = 'The code must be 2 to 32 characters: A-Z, 0-9, dash or underscore, starting with a letter or digit.';
        } else {
            $takenBy = (int) ($context['code_taken_by'] ?? 0);
            $currentId = (int) ($context['id'] ?? 0);
            if ($takenBy > 0 && $takenBy !== $currentId) {
                $errors[] = 'This code is already used by another offer.';
            }
        }

        /* ── cooperative ── */
        $idCooperative = (int) ($data['id_ts_cooperative'] ?? 0);
        if ($idCooperative <= 0) {
            $errors[] = 'A cooperative is required.';
        } elseif (empty($context['cooperative_exists'])) {
            $errors[] = 'The selected cooperative does not exist.';
        }

        /* ── product ── */
        $idProduct = (int) ($data['id_product'] ?? 0);
        if ($idProduct <= 0) {
            $errors[] = 'A product is required.';
        } elseif (empty($context['product_exists'])) {
            $errors[] = 'The selected product does not exist in the catalogue.';
        }

        /* ── combination ── */
        $idAttribute = (int) ($data['id_product_attribute'] ?? self::NO_COMBINATION);
        if ($idAttribute < 0) {
            $errors[] = 'The combination reference is not valid.';
        } elseif ($idAttribute > 0) {
            $combinationProduct = (int) ($context['combination_product_id'] ?? 0);

            if ($combinationProduct <= 0) {
                $errors[] = 'The selected combination does not exist.';
            } elseif ($idProduct > 0 && $combinationProduct !== $idProduct) {
                $errors[] = 'The selected combination belongs to a different product.';
            }
        } elseif (!empty($context['product_has_combinations']) && !empty($data['require_combination'])) {
            $errors[] = 'This product has combinations, so a combination must be chosen.';
        }

        /* A product with no combinations can only carry a product-level offer. */
        if ($idAttribute > 0 && isset($context['product_has_combinations']) && empty($context['product_has_combinations'])) {
            $errors[] = 'This product has no combinations, so the combination must be left empty.';
        }

        /* ── the (cooperative, product, combination) triple is unique ── */
        $pairTakenBy = (int) ($context['pair_taken_by'] ?? 0);
        $currentId = (int) ($context['id'] ?? 0);
        if ($pairTakenBy > 0 && $pairTakenBy !== $currentId) {
            $errors[] = 'This cooperative already has an offer for this product and combination.';
        }

        /* ── price ── */
        /* `Profils Twiza.xlsx` — « une tarification par volume peut être prévue
           sans descendre sous le prix minimum accepté par l'unité ». Compared
           with bcmath, because `85.09 < 85.10` must answer the way an invoice
           does; see `ProducerPriceFloor`. */
        foreach (ProducerPriceFloor::validateFloor($data['minimum_accepted_price'] ?? null) as $error) {
            $errors[] = $error;
        }

        $belowFloor = ProducerPriceFloor::refuse(
            $data['purchase_price'] ?? null, $data['minimum_accepted_price'] ?? null);

        if ($belowFloor !== '') {
            $errors[] = $belowFloor;
        }
        foreach (self::validatePrice($data['purchase_price'] ?? null) as $error) {
            $errors[] = $error;
        }

        $currency = isset($data['currency_iso']) ? strtoupper(trim((string) $data['currency_iso'])) : '';
        if ($currency === '') {
            $errors[] = 'A currency is required.';
        } elseif ($currency !== self::CURRENCY) {
            $errors[] = 'Only ' . self::CURRENCY . ' is supported in this version.';
        }

        /* ── quantities: an order limit, not an inventory ── */
        foreach (self::validateQuantities($data) as $error) {
            $errors[] = $error;
        }

        /* ── capacity: planning information only ── */
        foreach (self::validateCapacity($data) as $error) {
            $errors[] = $error;
        }

        /* ── preparation ── */
        foreach (self::validatePreparation($data) as $error) {
            $errors[] = $error;
        }

        /* ── supply mode ── */
        $supplyMode = isset($data['default_supply_mode']) ? (string) $data['default_supply_mode'] : '';
        if (!SupplyMode::isValid($supplyMode)) {
            $errors[] = 'Unknown supply mode.';
        }

        /* ── fulfilment execution mode ──────────────────────────────────
           A DIFFERENT QUESTION FROM THE SUPPLY MODE, AND WITH NO DEFAULT.

           The supply mode says how TWIZA obtains the goods; this says who
           ships them to the customer. `FulfilmentExecutionMode::hasDefault()`
           is false on purpose: a blank must stay blank rather than enrol a
           cooperative in an operational obligation nobody discussed.

           So an absent or empty value is accepted here — it records that
           nothing was declared — and only a value that is present and wrong
           is an error. What refuses an undeclared offer is the allocator,
           at the moment it would act on it, and it says so by name. */
        if (array_key_exists('fulfilment_execution_mode', $data)) {
            $executionMode = $data['fulfilment_execution_mode'];

            if ($executionMode !== null && $executionMode !== ''
                && !FulfilmentExecutionMode::isCoherentWithSupplyMode(
                    (string) $executionMode, $supplyMode)
            ) {
                $errors[] = 'Unknown fulfilment execution mode.';
            }
        }

        /* ── status and eligibility ── */
        $status = isset($data['status']) ? (string) $data['status'] : '';
        if (!OfferStatus::isValid($status)) {
            $errors[] = 'Unknown offer status.';
        }

        $eligibility = isset($data['eligibility_status']) ? (string) $data['eligibility_status'] : '';
        if (!OfferEligibility::isValid($eligibility)) {
            $errors[] = 'Unknown eligibility status.';
        }

        /* ── the activation invariant ── */
        if (!empty($data['active'])) {
            foreach (self::activationBlockers($data, $context) as $error) {
                $errors[] = $error;
            }
        }

        return $errors;
    }

    /**
     * Everything that stands between this offer and `active = 1`.
     *
     * Separated from validate() because the Back Office needs to show an
     * operator *why* an offer cannot go live while still letting them save it
     * as a draft.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context
     *
     * @return string[]
     */
    public static function activationBlockers(array $data, array $context): array
    {
        $errors = [];

        $status = isset($data['status']) ? (string) $data['status'] : '';
        if (OfferStatus::isValid($status) && !OfferStatus::canBeActive($status)) {
            $errors[] = 'Only an approved offer may be active.';
        }

        $eligibility = isset($data['eligibility_status']) ? (string) $data['eligibility_status'] : '';
        if (OfferEligibility::isValid($eligibility) && !OfferEligibility::permitsActivation($eligibility)) {
            $errors[] = 'Only an offer marked eligible may be active.';
        }

        /* The cooperative must itself be fit to supply. */
        if (empty($context['cooperative_exists'])) {
            $errors[] = 'The cooperative does not exist.';
        } else {
            if ((string) ($context['cooperative_status'] ?? '') !== CooperativeStatus::APPROVED) {
                $errors[] = 'The cooperative is not approved.';
            }
            if ((string) ($context['cooperative_verification'] ?? '') !== VerificationStatus::VERIFIED) {
                $errors[] = 'The cooperative is not verified.';
            }
            if (empty($context['cooperative_active'])) {
                $errors[] = 'The cooperative is not active.';
            }
        }

        /* The catalogue side must resolve. A product deleted in PrestaShop
           cannot carry a live offer, and no repair is attempted. */
        if (empty($context['product_exists'])) {
            $errors[] = 'The product no longer exists in the catalogue.';
        }

        $idAttribute = (int) ($data['id_product_attribute'] ?? self::NO_COMBINATION);
        if ($idAttribute > 0) {
            $combinationProduct = (int) ($context['combination_product_id'] ?? 0);
            if ($combinationProduct <= 0 || $combinationProduct !== (int) ($data['id_product'] ?? 0)) {
                $errors[] = 'The combination is not valid for this product.';
            }
        }

        /* A live offer must be priced. */
        if (self::normalisePrice($data['purchase_price'] ?? null) <= 0) {
            $errors[] = 'An active offer needs a purchase price greater than zero.';
        }

        foreach (self::validateQuantities($data) as $error) {
            $errors[] = $error;
        }
        foreach (self::validatePreparation($data) as $error) {
            $errors[] = $error;
        }

        return $errors;
    }

    /**
     * @param mixed $value
     *
     * @return string[]
     */
    public static function validatePrice($value): array
    {
        if ($value === null || $value === '') {
            return ['A purchase price is required.'];
        }

        if (!is_numeric($value)) {
            return ['The purchase price must be a number.'];
        }

        $price = self::normalisePrice($value);

        if ($price < 0) {
            return ['The purchase price cannot be negative.'];
        }

        /* DECIMAL(20,6): fourteen digits before the point, six after. */
        if ($price >= 100000000000000.0) {
            return ['The purchase price is too large.'];
        }

        return [];
    }

    /**
     * Normalise to the column's scale.
     *
     * The stored type is DECIMAL(20,6), never a float: a binary float cannot
     * represent 0.1 exactly, and an acquisition price that later becomes a
     * settlement figure must not drift.
     *
     * @param mixed $value
     */
    public static function normalisePrice($value): float
    {
        if (!is_numeric($value)) {
            return 0.0;
        }

        return round((float) $value, 6);
    }

    /** Format for storage, so the value written matches the column exactly. */
    public static function formatPrice($value): string
    {
        return number_format(self::normalisePrice($value), 6, '.', '');
    }

    /**
     * Order limits — how much may be asked of this offer at once.
     *
     * NOT stock, and not capacity.
     *
     * @param array<string, mixed> $data
     *
     * @return string[]
     */
    public static function validateQuantities(array $data): array
    {
        $errors = [];

        $min = (int) ($data['minimum_quantity'] ?? 0);
        if ($min < 1) {
            $errors[] = 'The minimum quantity must be at least 1.';
        }

        $max = $data['maximum_quantity'] ?? null;
        if ($max !== null && $max !== '') {
            $max = (int) $max;

            if ($max < 1) {
                $errors[] = 'The maximum quantity must be at least 1.';
            } elseif ($min >= 1 && $max < $min) {
                $errors[] = 'The maximum quantity cannot be lower than the minimum quantity.';
            }
        }

        return $errors;
    }

    /**
     * Planning information. Never decremented, never reserved (ADR-047).
     *
     * @param array<string, mixed> $data
     *
     * @return string[]
     */
    public static function validateCapacity(array $data): array
    {
        $errors = [];

        $quantity = $data['production_capacity_quantity'] ?? null;
        $period = $data['production_capacity_period'] ?? null;

        $hasQuantity = $quantity !== null && $quantity !== '';
        $hasPeriod = $period !== null && $period !== '';

        if ($hasQuantity && (int) $quantity < 1) {
            $errors[] = 'The production capacity must be at least 1 when it is given.';
        }

        if ($hasPeriod && !CapacityPeriod::isValid((string) $period)) {
            $errors[] = 'Unknown production capacity period.';
        }

        /* A number without a period is meaningless, and a period without a
           number says nothing. Either both or neither. */
        if ($hasQuantity && !$hasPeriod) {
            $errors[] = 'A production capacity needs a period (day, week or month).';
        }
        if ($hasPeriod && !$hasQuantity) {
            $errors[] = 'A capacity period needs a quantity.';
        }

        return $errors;
    }

    /**
     * How long the cooperative needs to prepare goods.
     *
     * NOT a delivery promise (ADR-048): it excludes transport, handling and
     * any customer-facing date, and it counts calendar days, not working days.
     *
     * @param array<string, mixed> $data
     *
     * @return string[]
     */
    public static function validatePreparation(array $data): array
    {
        $errors = [];

        /* P17-D2.1 — read BEFORE casting. `?? 0` and `(int) ''` both turned a
           blank field into a same-day promise, which is the defect this rule
           now exists to prevent rather than to commit. */
        $min = OfferLeadTime::readDays($data['preparation_days_min'] ?? null);
        $max = OfferLeadTime::readDays($data['preparation_days_max'] ?? null);

        if ($min === false) {
            $errors[] = 'The minimum preparation delay must be a whole number of days.';
        }

        if ($max === false) {
            $errors[] = 'The maximum preparation delay must be a whole number of days.';
        }

        if ($min === false || $max === false) {
            /* Nothing further can be said about a pair that does not parse,
               and guessing what the operator meant is how a blank became a
               zero in the first place. */
            return $errors;
        }

        /* The pair rules — both blank, or both coherent — live in the domain
           so the validator and the write path cannot drift apart. */
        return array_merge($errors,
            OfferLeadTime::validate($min, $max, $data['default_supply_mode'] ?? null));
    }
}
