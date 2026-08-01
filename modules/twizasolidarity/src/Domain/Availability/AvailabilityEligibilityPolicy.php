<?php
/**
 * TWIZA Solidarity — the one place sellability is decided.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE IMPLEMENTATION. THERE MUST NEVER BE A SECOND.                      │
 * │                                                                         │
 * │  P7A shipped three: an ordered `if` chain in the detailed service, a    │
 * │  reduced boolean in the multi-product summary, and a SQL `CASE WHEN`    │
 * │  in the sales-point summary. They diverged, and it was provable:        │
 * │                                                                         │
 * │    · the summary counted stock whose product snapshot no longer         │
 * │      resolved — 7 sellable where the detail said 0;                     │
 * │    · the SQL used CURDATE(), so a frozen clock changed the detail and   │
 * │      not the summary — 13 sellable against 0.                           │
 * │                                                                         │
 * │  Both paths now call this class, over the same factual row (ADR-098).   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * This class does nothing but decide. It performs no query, holds no state,
 * mutates nothing, reads no clock — the evaluation date is passed in, so one
 * instant covers a whole request (ADR-100) — and knows nothing about
 * reservations, cooperatives, `stock_available` or delivery.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;

final class AvailabilityEligibilityPolicy
{
    /**
     * The columns a factual row must carry to be classifiable.
     *
     * Both repository queries return exactly these, which is what makes one
     * policy possible. A row missing any of them is a programming error, and
     * `describeMissing()` names which.
     *
     * @return string[]
     */
    public static function requiredFields(): array
    {
        return [
            'balance',
            'batch_status',
            'expiry_date',
            'location_type',
            'location_active',
            'point_status',
            'point_active',
            'can_store_stock',
            'id_product_snapshot',
            'id_product_attribute_snapshot',
            'product_found',
            'combination_found',
            'combination_product',
        ];
    }

    /**
     * Fields the row is missing, if any.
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
     * Classify one grouped ledger row.
     *
     * The order of the checks is the order a person would use, and it decides
     * which reason a doubly-excluded quantity is reported under: is there
     * anything there; is it somewhere it could be sold from; is that place
     * open; is the batch in a state to sell; has it expired; does the
     * catalogue still know what it is.
     *
     * A quarantined blocked batch is therefore reported as `location_quarantine`
     * rather than `batch_blocked` — the place is the more useful answer, and
     * reporting one reason per quantity is what keeps the totals reconciling.
     *
     * @param array<string, mixed> $row            a factual grouped row
     * @param string               $evaluationDate Y-m-d, supplied by the caller
     */
    public static function classify(array $row, string $evaluationDate): AvailabilityClassification
    {
        $quantity = (int) ($row['balance'] ?? 0);
        $locationType = (string) ($row['location_type'] ?? '');
        $bucket = self::bucketFor($locationType);
        $warnings = [];

        /* Nothing there. Counted physically — a negative balance is a defect
           the report must be able to show — but never sellable. */
        if ($quantity <= 0) {
            return new AvailabilityClassification(
                $quantity,
                true,
                false,
                $bucket,
                AvailabilityReason::NEGATIVE_OR_ZERO_BALANCE
            );
        }

        /* 1. Somewhere it could be sold from at all. */
        if (!AvailabilityPolicy::isSellableLocationType($locationType)) {
            return new AvailabilityClassification(
                $quantity,
                true,
                false,
                $bucket,
                AvailabilityPolicy::reasonForLocationType($locationType)
            );
        }

        /* From here the location IS sellable, so anything that excludes the
           quantity puts it in `excluded_other` rather than a place bucket. */

        /* 2. Is that place open? */
        if ((int) ($row['location_active'] ?? 0) !== 1) {
            return self::excludedOther($quantity, AvailabilityReason::LOCATION_INACTIVE);
        }

        if ((string) ($row['point_status'] ?? '') !== SalesPointStatus::ACTIVE
            || (int) ($row['point_active'] ?? 0) !== 1) {
            return self::excludedOther($quantity, AvailabilityReason::SALES_POINT_INACTIVE);
        }

        if ((int) ($row['can_store_stock'] ?? 0) !== 1) {
            return self::excludedOther($quantity, AvailabilityReason::SALES_POINT_WITHOUT_STORAGE_CAPABILITY);
        }

        /* 3. Is the batch in a state to sell? */
        $batchReason = AvailabilityPolicy::reasonForBatchStatus((string) ($row['batch_status'] ?? ''));

        if ($batchReason !== null) {
            return self::excludedOther($quantity, $batchReason);
        }

        /* 4. Expiry, against the instant the CALLER chose. */
        if (self::hasExpired($row['expiry_date'] ?? null, $evaluationDate)) {
            return self::excludedOther($quantity, AvailabilityReason::BATCH_EXPIRED);
        }

        if (self::isNearExpiry($row['expiry_date'] ?? null, $evaluationDate)) {
            /* A warning, never a refusal. */
            $warnings[] = AvailabilityReason::BATCH_EXPIRED . ':near';
        }

        /* 5. Does the catalogue still know what this is? */
        if ((int) ($row['product_found'] ?? 0) <= 0) {
            return self::excludedOther($quantity, AvailabilityReason::INVALID_PRODUCT_SNAPSHOT, $warnings);
        }

        $attribute = (int) ($row['id_product_attribute_snapshot'] ?? 0);

        if ($attribute > 0
            && ((int) ($row['combination_found'] ?? 0) <= 0
                || (int) ($row['combination_product'] ?? 0) !== (int) ($row['id_product_snapshot'] ?? 0))) {
            return self::excludedOther($quantity, AvailabilityReason::INVALID_COMBINATION_SNAPSHOT, $warnings);
        }

        return new AvailabilityClassification(
            $quantity,
            true,
            true,
            AvailabilityClassification::BUCKET_SELLABLE,
            AvailabilityReason::INCLUDED_SELLABLE,
            $warnings
        );
    }

    /**
     * The named bucket a location type belongs to.
     *
     * Every physical unit lands in exactly one, which is what lets the
     * breakdown reconcile to the physical total.
     */
    public static function bucketFor(string $locationType): string
    {
        switch ($locationType) {
            case LocationType::SELLABLE:
                return AvailabilityClassification::BUCKET_SELLABLE;

            case LocationType::QUARANTINE:
                return AvailabilityClassification::BUCKET_QUARANTINE;

            case LocationType::RECEIVING:
                return AvailabilityClassification::BUCKET_RECEIVING;

            case LocationType::DISPLAY:
                return AvailabilityClassification::BUCKET_DISPLAY;

            case LocationType::DAMAGED:
                return AvailabilityClassification::BUCKET_DAMAGED;

            case LocationType::RETURNS:
                return AvailabilityClassification::BUCKET_RETURNS;

            case LocationType::GENERAL:
                return AvailabilityClassification::BUCKET_GENERAL;

            default:
                return AvailabilityClassification::BUCKET_EXCLUDED_OTHER;
        }
    }

    /**
     * Has this expiry date passed, as of the given evaluation date?
     *
     * A batch with no expiry never expires: absence of a date is not an
     * expired date, and treating it as one would make every undated batch
     * unsellable.
     */
    public static function hasExpired($expiryDate, string $evaluationDate): bool
    {
        $date = self::dateOrNull($expiryDate);

        return $date !== null && $date < substr($evaluationDate, 0, 10);
    }

    /** Within `$days` of expiring, but not yet expired. Metadata only. */
    public static function isNearExpiry($expiryDate, string $evaluationDate, int $days = 30): bool
    {
        $date = self::dateOrNull($expiryDate);

        if ($date === null || self::hasExpired($expiryDate, $evaluationDate)) {
            return false;
        }

        $limit = date('Y-m-d', strtotime(substr($evaluationDate, 0, 10) . ' +' . max(0, $days) . ' days'));

        return $date <= $limit;
    }

    /** @param string[] $warnings */
    private static function excludedOther(int $quantity, string $reason, array $warnings = []): AvailabilityClassification
    {
        return new AvailabilityClassification(
            $quantity,
            true,
            false,
            AvailabilityClassification::BUCKET_EXCLUDED_OTHER,
            $reason,
            $warnings
        );
    }

    /** A real date, or null — never the '0000-00-00' sentinel (P4.5 audit). */
    private static function dateOrNull($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = substr(trim((string) $value), 0, 10);

        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return null;
        }

        return $value;
    }
}
