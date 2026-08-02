<?php
/**
 * TWIZA Solidarity — the eight ways an order can be undone.
 *
 * They are not eight names for one thing. Each names a DIFFERENT point in the
 * order's life, and the point decides what is allowed: whether stock moves,
 * whether money moves, and whether an employee has to approve it first.
 *
 * The line that matters is `sale_out`. Before it, nothing physical has
 * happened and nothing is owed; after it, goods are with a customer and a
 * cooperative is owed for them. Undoing something on the wrong side of that
 * line is how stock appears from nowhere (ADR-173).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reversal;

final class CancellationType
{
    /** Nothing was reserved. The plan is discarded. */
    public const PRE_ORDER = 'pre_order_cancellation';

    /** Stock is reserved but no fulfillment exists yet. */
    public const PRE_FULFILLMENT = 'pre_fulfillment_cancellation';

    /** A fulfillment exists but nothing has been consumed. */
    public const PRE_CONSUMPTION = 'pre_consumption_cancellation';

    /** `sale_out` happened. Goods are out. */
    public const POST_CONSUMPTION = 'post_consumption_cancellation';

    /** Goods went out and came back without reaching the customer. */
    public const DELIVERY_FAILURE = 'delivery_failure';

    /** The customer would not take them at handover. */
    public const CUSTOMER_REFUSAL = 'customer_refusal';

    /** The customer had them and is sending them back. */
    public const CUSTOMER_RETURN = 'customer_return';

    /** An operator is correcting a record, not an event. */
    public const ADMINISTRATIVE = 'administrative_correction';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::PRE_ORDER, self::PRE_FULFILLMENT, self::PRE_CONSUMPTION,
            self::POST_CONSUMPTION, self::DELIVERY_FAILURE, self::CUSTOMER_REFUSAL,
            self::CUSTOMER_RETURN, self::ADMINISTRATIVE,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Types that describe something happening AFTER goods left custody.
     *
     * These are the ones that can touch the ledger and the money, and they are
     * therefore the ones that need an approval before anything happens.
     *
     * @return string[]
     */
    public static function postConsumption(): array
    {
        return [
            self::POST_CONSUMPTION, self::DELIVERY_FAILURE,
            self::CUSTOMER_REFUSAL, self::CUSTOMER_RETURN,
        ];
    }

    public static function isPostConsumption(?string $type): bool
    {
        return $type !== null && in_array($type, self::postConsumption(), true);
    }

    /**
     * Does this type expect goods to physically come back?
     *
     * A refusal at the counter and a return by post both mean goods travel
     * back to TWIZA. A plain post-consumption cancellation does not: the
     * goods may be lost, and inventing a return for them would create stock
     * that does not exist (ADR-177).
     *
     * @return string[]
     */
    public static function expectsPhysicalReturn(): array
    {
        return [self::CUSTOMER_RETURN, self::DELIVERY_FAILURE, self::CUSTOMER_REFUSAL];
    }

    public static function requiresPhysicalReturn(?string $type): bool
    {
        return $type !== null && in_array($type, self::expectsPhysicalReturn(), true);
    }

    /**
     * Must an employee approve before anything is executed?
     *
     * Everything after `sale_out`, always. Before it, a pre-consumption
     * cancellation still needs approval because it RELEASES A CONFIRMED
     * RESERVATION, and a confirmed reservation is stock somebody is counting
     * on (ADR-173).
     */
    public static function requiresApproval(?string $type): bool
    {
        return self::isPostConsumption($type)
            || $type === self::PRE_CONSUMPTION
            || $type === self::ADMINISTRATIVE;
    }

    /**
     * May this type ever produce a stock movement?
     *
     * Only when goods physically come back. Nothing else in P13 puts units
     * into the ledger.
     */
    public static function mayCreateMovement(?string $type): bool
    {
        return self::requiresPhysicalReturn($type);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::PRE_ORDER => 'Before any reservation',
            self::PRE_FULFILLMENT => 'Reserved, not yet being prepared',
            self::PRE_CONSUMPTION => 'Being prepared, nothing handed over',
            self::POST_CONSUMPTION => 'Goods already left',
            self::DELIVERY_FAILURE => 'Delivery failed, goods came back',
            self::CUSTOMER_REFUSAL => 'Customer refused at handover',
            self::CUSTOMER_RETURN => 'Customer is returning goods',
            self::ADMINISTRATIVE => 'Administrative correction',
        ];
    }
}
