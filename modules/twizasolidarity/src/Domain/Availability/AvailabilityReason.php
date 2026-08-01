<?php
/**
 * TWIZA Solidarity — why a quantity is, or is not, sellable.
 *
 * Every unit the service looks at leaves with a reason. That is what turns a
 * bare number into an answer: "seventeen on hand, seven sellable — two
 * quarantined, three on display, one damaged, four in general storage"
 * (ADR-089).
 *
 * A closed list. An unknown reason is a defect, and a diagnostic looks for it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

final class AvailabilityReason
{
    /** The only reason a quantity IS counted. */
    public const INCLUDED_SELLABLE = 'included_sellable';

    /* ── the batch ── */
    public const BATCH_BLOCKED = 'batch_blocked';
    public const BATCH_CLOSED = 'batch_closed';
    public const BATCH_ARCHIVED = 'batch_archived';
    public const BATCH_DRAFT = 'batch_draft';
    public const BATCH_EXPIRED = 'batch_expired';

    /* ── the snapshots ── */
    public const INVALID_PRODUCT_SNAPSHOT = 'invalid_product_snapshot';
    public const INVALID_COMBINATION_SNAPSHOT = 'invalid_combination_snapshot';

    /* ── the place ── */
    public const LOCATION_INACTIVE = 'location_inactive';
    public const SALES_POINT_INACTIVE = 'sales_point_inactive';
    public const SALES_POINT_WITHOUT_STORAGE_CAPABILITY = 'sales_point_without_storage_capability';
    public const LOCATION_QUARANTINE = 'location_quarantine';
    public const LOCATION_RECEIVING = 'location_receiving';
    public const LOCATION_DAMAGED = 'location_damaged';
    public const LOCATION_RETURNS = 'location_returns';
    public const LOCATION_DISPLAY = 'location_display';
    public const LOCATION_GENERAL_NON_SELLABLE = 'location_general_non_sellable';

    /* ── the arithmetic ── */
    public const NEGATIVE_OR_ZERO_BALANCE = 'negative_or_zero_balance';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::INCLUDED_SELLABLE,
            self::BATCH_BLOCKED, self::BATCH_CLOSED, self::BATCH_ARCHIVED,
            self::BATCH_DRAFT, self::BATCH_EXPIRED,
            self::INVALID_PRODUCT_SNAPSHOT, self::INVALID_COMBINATION_SNAPSHOT,
            self::LOCATION_INACTIVE, self::SALES_POINT_INACTIVE,
            self::SALES_POINT_WITHOUT_STORAGE_CAPABILITY,
            self::LOCATION_QUARANTINE, self::LOCATION_RECEIVING,
            self::LOCATION_DAMAGED, self::LOCATION_RETURNS,
            self::LOCATION_DISPLAY, self::LOCATION_GENERAL_NON_SELLABLE,
            self::NEGATIVE_OR_ZERO_BALANCE,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function isIncluded(?string $value): bool
    {
        return $value === self::INCLUDED_SELLABLE;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::INCLUDED_SELLABLE => 'Counted as sellable',
            self::BATCH_BLOCKED => 'The batch is blocked',
            self::BATCH_CLOSED => 'The batch is closed',
            self::BATCH_ARCHIVED => 'The batch is archived',
            self::BATCH_DRAFT => 'The batch is still a draft',
            self::BATCH_EXPIRED => 'The batch has passed its expiry date',
            self::INVALID_PRODUCT_SNAPSHOT => 'The product this batch was created for no longer exists',
            self::INVALID_COMBINATION_SNAPSHOT => 'The combination this batch was created for no longer exists',
            self::LOCATION_INACTIVE => 'The storage location is not active',
            self::SALES_POINT_INACTIVE => 'The sales point is not active',
            self::SALES_POINT_WITHOUT_STORAGE_CAPABILITY => 'The sales point cannot store stock',
            self::LOCATION_QUARANTINE => 'Held in quarantine',
            self::LOCATION_RECEIVING => 'Still in the receiving area',
            self::LOCATION_DAMAGED => 'Set aside as damaged',
            self::LOCATION_RETURNS => 'Held in returns',
            self::LOCATION_DISPLAY => 'On display, not in saleable stock',
            self::LOCATION_GENERAL_NON_SELLABLE => 'In general storage, which policy V1 does not publish',
            self::NEGATIVE_OR_ZERO_BALANCE => 'Nothing on hand at this location',
        ];
    }
}
