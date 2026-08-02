<?php
/**
 * TWIZA Solidarity — why a reservation stopped holding stock.
 *
 * A closed list, because a free-text reason is a reason nobody can count.
 * Each one answers a question somebody will eventually ask about a specific
 * order: why did this stock come back?
 *
 * THE FIRST REASON WINS. A second release does not rewrite the first, because
 * the first is what actually happened and the second is a repeat (ADR-124).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reservation;

final class ReleaseReason
{
    /* ── Known failures during order creation (P9.12) ────────────────────── */

    /** quickorder refused the submission before building anything. */
    public const VALIDATION_FAILED = 'validation_failed';

    public const CUSTOMER_CREATION_FAILED = 'customer_creation_failed';
    public const ADDRESS_CREATION_FAILED = 'address_creation_failed';
    public const CART_CREATION_FAILED = 'cart_creation_failed';
    public const CARRIER_FAILED = 'carrier_failed';

    /** `validateOrder()` threw. No order exists. */
    public const VALIDATE_ORDER_FAILED = 'validate_order_failed';

    /** The request went away — detected, not assumed. */
    public const REQUEST_ABORTED = 'request_aborted';

    /* ── Ordinary life ───────────────────────────────────────────────────── */

    public const ORDER_CREATION_FAILED = 'order_creation_failed';
    public const CONTEXT_CANCELLED = 'context_cancelled';
    public const QUOTE_REPLACED = 'quote_replaced';
    public const CUSTOMER_CANCELLED_BEFORE_ORDER = 'customer_cancelled_before_order';
    public const EXPIRED = 'expired';
    public const ADMIN_RELEASE = 'admin_release';
    public const FIXTURE_CLEANUP = 'fixture_cleanup';

    /**
     * P13: an employee approved a cancellation and the stock goes back.
     *
     * This is the ONLY reason that may release a CONFIRMED reservation, and
     * it may only be used by the P13 cancellation path, which checks that an
     * approved case exists first. P9 refuses every other route on purpose
     * (ADR-124, ADR-173).
     */
    public const CANCELLATION_APPROVED = 'cancellation_approved';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::VALIDATION_FAILED, self::CUSTOMER_CREATION_FAILED,
            self::ADDRESS_CREATION_FAILED, self::CART_CREATION_FAILED,
            self::CARRIER_FAILED, self::VALIDATE_ORDER_FAILED, self::REQUEST_ABORTED,
            self::ORDER_CREATION_FAILED, self::CONTEXT_CANCELLED, self::QUOTE_REPLACED,
            self::CUSTOMER_CANCELLED_BEFORE_ORDER, self::EXPIRED,
            self::ADMIN_RELEASE, self::FIXTURE_CLEANUP, self::CANCELLATION_APPROVED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Reasons that describe a KNOWN failure during order creation.
     *
     * Separated because they carry an obligation the others do not: when one
     * of these happens the reservation must be released THEN, not left to its
     * TTL. Waiting means stock sits sterilised for ten minutes because of a
     * failure we already knew about (ADR-121).
     *
     * @return string[]
     */
    public static function knownOrderFailures(): array
    {
        return [
            self::VALIDATION_FAILED, self::CUSTOMER_CREATION_FAILED,
            self::ADDRESS_CREATION_FAILED, self::CART_CREATION_FAILED,
            self::CARRIER_FAILED, self::VALIDATE_ORDER_FAILED,
            self::ORDER_CREATION_FAILED,
        ];
    }

    public static function isKnownOrderFailure(?string $value): bool
    {
        return $value !== null && in_array($value, self::knownOrderFailures(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::VALIDATION_FAILED => 'Submission failed validation',
            self::CUSTOMER_CREATION_FAILED => 'The customer could not be created',
            self::ADDRESS_CREATION_FAILED => 'The address could not be created',
            self::CART_CREATION_FAILED => 'The cart could not be created',
            self::CARRIER_FAILED => 'The carrier step failed',
            self::VALIDATE_ORDER_FAILED => 'Order creation threw',
            self::REQUEST_ABORTED => 'The request was abandoned',
            self::ORDER_CREATION_FAILED => 'The order was not created',
            self::CONTEXT_CANCELLED => 'The cart context was cancelled',
            self::QUOTE_REPLACED => 'A newer quote replaced this one',
            self::CUSTOMER_CANCELLED_BEFORE_ORDER => 'The customer changed their mind',
            self::EXPIRED => 'The reservation expired',
            self::ADMIN_RELEASE => 'Released by an administrator',
            self::FIXTURE_CLEANUP => 'Test fixture cleanup',
            self::CANCELLATION_APPROVED => 'Cancellation approved by an employee',
        ];
    }
}
