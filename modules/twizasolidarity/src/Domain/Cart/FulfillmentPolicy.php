<?php
/**
 * TWIZA Solidarity — what to do when the whole order cannot be met at once.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONLY `immediate_only` IS OPERATIONALLY SUPPORTED IN P8.                │
 * │                                                                         │
 * │  The other three describe real intentions this business will need, and  │
 * │  every one of them requires machinery P8 does not have: backorders      │
 * │  need reservation, waiting needs a promise date, splitting needs        │
 * │  allocation across shipments. Storing the value is honest; claiming it  │
 * │  works would not be (ADR-108).                                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cart;

final class FulfillmentPolicy
{
    /** Only what can be met now. Nothing is owed afterwards. */
    public const IMMEDIATE_ONLY = 'immediate_only';

    /** Meet what you can now; the remainder is a backorder. */
    public const IMMEDIATE_AND_BACKORDER = 'immediate_and_backorder';

    /** Send nothing until all of it is ready. */
    public const WAIT_FOR_COMPLETE = 'wait_for_complete';

    /** Send in as many parts as it takes. */
    public const SPLIT_DELIVERY = 'split_delivery';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::IMMEDIATE_ONLY,
            self::IMMEDIATE_AND_BACKORDER,
            self::WAIT_FOR_COMPLETE,
            self::SPLIT_DELIVERY,
        ];
    }

    /**
     * The policies P8 can actually carry out.
     *
     * A quote may only be created under one of these. The rest are refused,
     * because every one of them would have the customer waiting on behalf of
     * machinery that does not exist yet.
     *
     * @return string[]
     */
    public static function supported(): array
    {
        return [self::IMMEDIATE_ONLY];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function isSupported(?string $value): bool
    {
        return $value !== null && in_array($value, self::supported(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::IMMEDIATE_ONLY => 'Only what is available now',
            self::IMMEDIATE_AND_BACKORDER => 'Now, and backorder the rest (not implemented)',
            self::WAIT_FOR_COMPLETE => 'Wait until complete (not implemented)',
            self::SPLIT_DELIVERY => 'Split across deliveries (not implemented)',
        ];
    }
}
