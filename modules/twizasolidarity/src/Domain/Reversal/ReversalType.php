<?php
/**
 * TWIZA Solidarity — why a cooperative is being credited.
 *
 * Every type names a REASON, and every reason has a different evidential
 * requirement behind it. A credit whose type is `customer_return_credit` must
 * point at a committed return movement; one whose type is
 * `pre_consumption_cancellation` must not, because in that case nothing
 * physically moved at all (ADR-176).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reversal;

final class ReversalType
{
    /** Goods came back and are in the ledger. */
    public const CUSTOMER_RETURN_CREDIT = 'customer_return_credit';

    /** Nothing ever left; a line exists that should not. */
    public const PRE_CONSUMPTION_CANCELLATION = 'pre_consumption_cancellation';

    /** Goods left, failed to reach the customer, and came back. */
    public const DELIVERY_FAILURE_CREDIT = 'delivery_failure_credit';

    /** An operator correcting a figure, with a reason and their name on it. */
    public const ADMINISTRATIVE = 'administrative_financial_correction';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::CUSTOMER_RETURN_CREDIT, self::PRE_CONSUMPTION_CANCELLATION,
            self::DELIVERY_FAILURE_CREDIT, self::ADMINISTRATIVE,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Types that must point at a committed return movement.
     *
     * @return string[]
     */
    public static function requiringReturnMovement(): array
    {
        return [self::CUSTOMER_RETURN_CREDIT, self::DELIVERY_FAILURE_CREDIT];
    }

    public static function requiresReturnMovement(?string $type): bool
    {
        return $type !== null && in_array($type, self::requiringReturnMovement(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::CUSTOMER_RETURN_CREDIT => 'Credit for goods returned by a customer',
            self::PRE_CONSUMPTION_CANCELLATION => 'Cancelled before the goods left',
            self::DELIVERY_FAILURE_CREDIT => 'Credit for a failed delivery',
            self::ADMINISTRATIVE => 'Administrative financial correction',
        ];
    }
}
