<?php
/**
 * TWIZA Solidarity — validation for stock batches and ledger movements.
 *
 * Pure: no database, no PrestaShop. Everything about the outside world arrives
 * in `$context`, gathered by the caller under the same lock that will write.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Stock;

use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;

final class StockValidator
{
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9_-]{1,31}$/';
    public const CURRENCY = 'MAD';

    /** A batch carries the whole product when this is its attribute snapshot. */
    public const NO_COMBINATION = 0;

    /**
     * Keys that must never reach a batch or a movement.
     *
     * The first group would create a second source of truth for the balance —
     * the whole point of an append-only ledger is that the quantity is derived
     * (ADR-053). The rest belong to phases that do not exist yet.
     *
     * @return string[]
     */
    public static function forbiddenFields(): array
    {
        return [
            'quantity', 'qty', 'current_quantity', 'quantity_on_hand', 'qty_on_hand',
            'balance', 'stock_level', 'available_quantity', 'qty_reserved', 'reserved',
            'id_order', 'id_order_detail', 'id_cart', 'reservation',
            'id_ts_shipment', 'id_ts_receipt', 'id_ts_quality_inspection',
            'selling_price', 'retail_price', 'customer_price',
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return string[]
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

    /* ═══════════════════════════ Batch ═══════════════════════════ */

    /**
     * Validate a batch payload at creation.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context id, code_taken_by, offer_exists,
     *                                      offer_cooperative_id, offer_product_id,
     *                                      offer_attribute_id, offer_price,
     *                                      offer_currency, offer_supply_mode,
     *                                      product_exists, combination_product_id
     *
     * @return string[]
     */
    public static function validateBatch(array $data, array $context): array
    {
        $errors = [];

        /* ── code ── */
        $code = isset($data['code']) ? trim((string) $data['code']) : '';
        if ($code === '') {
            $errors[] = 'A batch code is required.';
        } elseif (preg_match(self::CODE_PATTERN, $code) !== 1) {
            $errors[] = 'The code must be 2 to 32 characters: A-Z, 0-9, dash or underscore, starting with a letter or digit.';
        } else {
            $takenBy = (int) ($context['code_taken_by'] ?? 0);
            $currentId = (int) ($context['id'] ?? 0);
            if ($takenBy > 0 && $takenBy !== $currentId) {
                $errors[] = 'This code is already used by another batch.';
            }
        }

        /* ── the offer this batch came from ── */
        $idOffer = (int) ($data['id_ts_cooperative_product_offer'] ?? 0);
        if ($idOffer <= 0) {
            $errors[] = 'An offer is required.';
        } elseif (empty($context['offer_exists'])) {
            $errors[] = 'The selected offer does not exist.';
        }

        /* ── the frozen economics ──
           Each snapshot must match what the offer says AT CREATION. After that
           the batch is independent and the offer may change freely (ADR-054). */
        if (!empty($context['offer_exists'])) {
            foreach ([
                'id_ts_cooperative_snapshot' => ['offer_cooperative_id', 'The cooperative snapshot does not match the offer.'],
                'id_product_snapshot' => ['offer_product_id', 'The product snapshot does not match the offer.'],
                'id_product_attribute_snapshot' => ['offer_attribute_id', 'The combination snapshot does not match the offer.'],
            ] as $field => [$contextKey, $message]) {
                if ((int) ($data[$field] ?? -1) !== (int) ($context[$contextKey] ?? -2)) {
                    $errors[] = $message;
                }
            }

            if (self::normalisePrice($data['purchase_price_snapshot'] ?? null)
                !== self::normalisePrice($context['offer_price'] ?? null)) {
                $errors[] = 'The purchase price snapshot does not match the offer.';
            }

            if ((string) ($data['supply_mode_snapshot'] ?? '') !== (string) ($context['offer_supply_mode'] ?? '')) {
                $errors[] = 'The supply mode snapshot does not match the offer.';
            }
        }

        /* A batch must be worth something, or a settlement cannot be computed. */
        if (self::normalisePrice($data['purchase_price_snapshot'] ?? null) <= 0) {
            $errors[] = 'The purchase price snapshot must be greater than zero.';
        }

        $currency = strtoupper(trim((string) ($data['currency_iso_snapshot'] ?? '')));
        if ($currency !== self::CURRENCY) {
            $errors[] = 'Only ' . self::CURRENCY . ' is supported in this version.';
        }

        if (!SupplyMode::isValid($data['supply_mode_snapshot'] ?? null)) {
            $errors[] = 'Unknown supply mode.';
        }

        /* ── the catalogue side must resolve at creation ── */
        if (empty($context['product_exists'])) {
            $errors[] = 'The product does not exist in the catalogue.';
        }

        $attribute = (int) ($data['id_product_attribute_snapshot'] ?? self::NO_COMBINATION);
        if ($attribute < 0) {
            $errors[] = 'The combination reference is not valid.';
        } elseif ($attribute > 0) {
            $owner = (int) ($context['combination_product_id'] ?? 0);
            if ($owner <= 0) {
                $errors[] = 'The combination does not exist.';
            } elseif ($owner !== (int) ($data['id_product_snapshot'] ?? 0)) {
                $errors[] = 'The combination belongs to a different product.';
            }
        }

        /* ── status ── */
        if (!BatchStatus::isValid($data['status'] ?? null)) {
            $errors[] = 'Unknown batch status.';
        }

        /* ── dates ── */
        foreach (self::validateDates($data) as $error) {
            $errors[] = $error;
        }

        return $errors;
    }

    /**
     * Production and expiry dates.
     *
     * Both optional and stored as real SQL NULL when absent — never
     * `0000-00-00`, which reads as a date rather than an absence.
     *
     * P5 does NOT act on these: no FEFO, no automatic unavailability. They are
     * recorded so P6 and P7 can, and diagnostics report inconsistency.
     *
     * @param array<string, mixed> $data
     *
     * @return string[]
     */
    public static function validateDates(array $data): array
    {
        $errors = [];

        $production = self::normaliseDate($data['production_date'] ?? null);
        $expiry = self::normaliseDate($data['expiry_date'] ?? null);

        if (($data['production_date'] ?? null) !== null && $data['production_date'] !== '' && $production === null) {
            $errors[] = 'The production date is not a valid date.';
        }

        if (($data['expiry_date'] ?? null) !== null && $data['expiry_date'] !== '' && $expiry === null) {
            $errors[] = 'The expiry date is not a valid date.';
        }

        if ($production !== null && $expiry !== null && $expiry < $production) {
            $errors[] = 'The expiry date cannot be earlier than the production date.';
        }

        return $errors;
    }

    /** `YYYY-MM-DD`, or null when absent or unparseable. */
    public static function normaliseDate($value): ?string
    {
        if ($value === null || $value === '' || $value === '0000-00-00') {
            return null;
        }

        $value = trim((string) $value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        [$y, $m, $d] = array_map('intval', explode('-', $value));

        return checkdate($m, $d, $y) ? $value : null;
    }

    /** DECIMAL(20,6) semantics, never a float comparison. */
    public static function normalisePrice($value): float
    {
        if (!is_numeric($value)) {
            return 0.0;
        }

        return round((float) $value, 6);
    }

    public static function formatPrice($value): string
    {
        return number_format(self::normalisePrice($value), 6, '.', '');
    }

    /* ═══════════════════════════ Movement ═══════════════════════════ */

    /**
     * Validate a movement payload.
     *
     * The balance check is NOT here: it must happen inside the transaction that
     * writes, under a row lock, because a check made beforehand can be
     * overtaken by a concurrent insert (ADR-058). This validates everything
     * that does not depend on the current balance.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context batch_status, batch_exists,
     *                                      location_exists, location_active,
     *                                      location_type, point_can_store_stock,
     *                                      point_archived, point_id
     *
     * @return string[]
     */
    public static function validateMovement(array $data, array $context): array
    {
        $errors = [];

        /* ── type and sign ── */
        $type = isset($data['movement_type']) ? (string) $data['movement_type'] : '';
        $delta = (int) ($data['quantity_delta'] ?? 0);

        if (MovementType::isReserved($type)) {
            $errors[] = 'This movement type is reserved for a later phase and cannot be used yet.';
        } elseif (!MovementType::isValid($type)) {
            $errors[] = 'Unknown movement type.';
        }

        if ($delta === 0) {
            $errors[] = 'A movement must change the quantity: a delta of zero is not a movement.';
        } elseif (MovementType::isValid($type) && !MovementType::signMatches($type, $delta)) {
            $errors[] = MovementType::signOf($type) > 0
                ? 'This movement type requires a positive quantity.'
                : 'This movement type requires a negative quantity.';
        }

        /* Quantities are whole numbers in V1 — PrestaShop's are. */
        if (isset($data['quantity_delta']) && !is_int($data['quantity_delta'])
            && (string) (int) $data['quantity_delta'] !== (string) $data['quantity_delta']) {
            $errors[] = 'The quantity must be a whole number.';
        }

        /* ── batch ── */
        if (empty($context['batch_exists'])) {
            $errors[] = 'The batch does not exist.';
        } elseif (MovementType::isValid($type)
            && !BatchStatus::accepts((string) ($context['batch_status'] ?? ''), $type)) {
            $errors[] = self::batchRefusalMessage((string) ($context['batch_status'] ?? ''), $type);
        }

        /* ── storage location ── */
        foreach (self::validateLocation($type, $data, $context) as $error) {
            $errors[] = $error;
        }

        /* ── idempotency ── */
        $key = isset($data['idempotency_key']) ? (string) $data['idempotency_key'] : '';
        if (!IdempotencyKey::isValid($key)) {
            $errors[] = 'A stable idempotency key of at least 8 characters is required.';
        }

        /* ── actor ── */
        $actorType = isset($data['actor_type']) ? (string) $data['actor_type'] : '';
        if (!ActorType::isValid($actorType)) {
            $errors[] = 'Unknown actor type.';
        } elseif (ActorType::requiresActorId($actorType) && (int) ($data['actor_id'] ?? 0) <= 0) {
            $errors[] = 'An employee movement must record which employee posted it.';
        }

        /* ── reference vocabulary ── */
        $referenceType = $data['reference_type'] ?? null;
        if ($referenceType !== null && $referenceType !== '' && !ReferenceType::isValid((string) $referenceType)) {
            $errors[] = 'Unknown reference type.';
        }

        /* ── reason ── */
        if (MovementType::requiresReason($type)
            && trim((string) ($data['reason_note'] ?? '')) === ''
            && trim((string) ($data['reason_code'] ?? '')) === '') {
            $errors[] = 'A manual adjustment or correction must record a reason.';
        }

        return $errors;
    }

    /**
     * Where a movement is allowed to land.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context
     *
     * @return string[]
     */
    private static function validateLocation(string $type, array $data, array $context): array
    {
        $errors = [];

        if (empty($context['location_exists'])) {
            return ['The storage location does not exist.'];
        }

        if (empty($context['location_active'])) {
            $errors[] = 'The storage location is not active.';
        }

        if (empty($context['point_can_store_stock'])) {
            $errors[] = 'The storage location belongs to a sales point that cannot store stock.';
        }

        if (!empty($context['point_archived'])) {
            $errors[] = 'The storage location belongs to an archived sales point.';
        }

        $locationType = (string) ($context['location_type'] ?? '');

        /* A manual inflow into damaged or returns stock needs saying so
           explicitly — it is a claim about the goods, not a filing choice. */
        if (in_array($type, [MovementType::MANUAL_ADJUSTMENT_IN, MovementType::OPENING_IN], true)
            && in_array($locationType, [LocationType::DAMAGED, LocationType::RETURNS], true)
            && trim((string) ($data['reason_note'] ?? '')) === '') {
            $errors[] = 'Adding stock to a damaged or returns location requires an explicit reason.';
        }

        /* An opening balance describes ordinary stock on hand. */
        if ($type === MovementType::OPENING_IN
            && !in_array($locationType, [LocationType::SELLABLE, LocationType::GENERAL], true)) {
            $errors[] = 'An opening balance must target a sellable or general storage location.';
        }

        return $errors;
    }

    private static function batchRefusalMessage(string $status, string $type): string
    {
        switch ($status) {
            case BatchStatus::DRAFT:
                return 'A draft batch accepts only its opening movement.';
            case BatchStatus::BLOCKED:
                return 'A blocked batch cannot release stock.';
            case BatchStatus::CLOSED:
                return 'A closed batch accepts no further movements.';
            case BatchStatus::ARCHIVED:
                return 'An archived batch accepts no further movements.';
            default:
                return 'This batch cannot accept this movement.';
        }
    }
}
