<?php
/**
 * TWIZA Solidarity — why an execution did not happen.
 *
 * Every one of these is a REFUSAL, and a refusal in P10 means the ledger was
 * not touched. There is no code here for "half of it worked", because there
 * is no path that leaves half of it worked: a consumption operation posts
 * every `sale_out` or none (ADR-133).
 *
 * The first failure is KEPT. A retry that fails differently does not overwrite
 * the original reason — the first one is what actually happened first, and
 * losing it means losing the only account of how the operation got here
 * (the P9 release-reason discipline, ADR-124).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Fulfillment;

final class FulfillmentFailure
{
    /* ── the reservation is not in a state that may be served ── */
    public const RESERVATION_MISSING = 'reservation_missing';
    public const RESERVATION_NOT_CONFIRMED = 'reservation_not_confirmed';
    public const RESERVATION_ALREADY_CONSUMED = 'reservation_already_consumed';

    /* ── the plan no longer describes the order ── */
    public const ORDER_LINE_MISMATCH = 'order_line_mismatch';
    public const ALLOCATION_MISSING = 'allocation_missing';
    public const ALLOCATION_SUM_MISMATCH = 'allocation_sum_mismatch';

    /* ── the allocated units are no longer servable ── */
    public const BATCH_MISSING = 'batch_missing';
    public const LOCATION_MISSING = 'location_missing';
    public const BATCH_BLOCKED = 'batch_blocked';
    public const BATCH_EXPIRED = 'batch_expired';
    public const LOCATION_INACTIVE = 'location_inactive';
    public const INSUFFICIENT_PHYSICAL_STOCK = 'insufficient_physical_stock';

    /* ── the write itself ── */
    public const MOVEMENT_CONFLICT = 'movement_conflict';
    public const PARTIAL_WRITE_ROLLED_BACK = 'partial_write_rolled_back';

    /* ── two callers disagreeing ── */
    public const PLANNING_CONFLICT = 'planning_conflict';
    public const OPERATION_CONFLICT = 'operation_conflict';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::RESERVATION_MISSING, self::RESERVATION_NOT_CONFIRMED,
            self::RESERVATION_ALREADY_CONSUMED, self::ORDER_LINE_MISMATCH,
            self::ALLOCATION_MISSING, self::ALLOCATION_SUM_MISMATCH,
            self::BATCH_MISSING, self::LOCATION_MISSING, self::BATCH_BLOCKED,
            self::BATCH_EXPIRED, self::LOCATION_INACTIVE,
            self::INSUFFICIENT_PHYSICAL_STOCK, self::MOVEMENT_CONFLICT,
            self::PARTIAL_WRITE_ROLLED_BACK, self::PLANNING_CONFLICT,
            self::OPERATION_CONFLICT,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Failures a retry can plausibly clear on its own.
     *
     * A blocked batch may be unblocked and a movement conflict may be a lost
     * race; an order-line mismatch will still be a mismatch tomorrow, and
     * retrying it forever is how a queue fills with work nobody looks at.
     *
     * @return string[]
     */
    public static function retryable(): array
    {
        return [
            self::BATCH_BLOCKED, self::LOCATION_INACTIVE,
            self::INSUFFICIENT_PHYSICAL_STOCK, self::MOVEMENT_CONFLICT,
            self::PARTIAL_WRITE_ROLLED_BACK,
        ];
    }

    public static function isRetryable(?string $value): bool
    {
        return $value !== null && in_array($value, self::retryable(), true);
    }

    /**
     * Failures that mean an operator must look, not that a job should retry.
     *
     * @return string[]
     */
    public static function needsOperator(): array
    {
        return array_values(array_diff(self::all(), self::retryable()));
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::RESERVATION_MISSING => 'No reservation for this order',
            self::RESERVATION_NOT_CONFIRMED => 'The reservation is not confirmed',
            self::RESERVATION_ALREADY_CONSUMED => 'The reservation was already consumed',
            self::ORDER_LINE_MISMATCH => 'The order line no longer matches the plan',
            self::ALLOCATION_MISSING => 'An allocation is missing',
            self::ALLOCATION_SUM_MISMATCH => 'The allocations do not sum to the planned quantity',
            self::BATCH_MISSING => 'The allocated batch no longer exists',
            self::LOCATION_MISSING => 'The allocated location no longer exists',
            self::BATCH_BLOCKED => 'The allocated batch is blocked',
            self::BATCH_EXPIRED => 'The allocated batch has expired',
            self::LOCATION_INACTIVE => 'The allocated location is inactive',
            self::INSUFFICIENT_PHYSICAL_STOCK => 'The allocated units are no longer physically there',
            self::MOVEMENT_CONFLICT => 'A conflicting movement already exists',
            self::PARTIAL_WRITE_ROLLED_BACK => 'The operation was rolled back and consumed nothing',
            self::PLANNING_CONFLICT => 'A different plan already exists for this order',
            self::OPERATION_CONFLICT => 'That operation key was used for a different operation',
        ];
    }
}
