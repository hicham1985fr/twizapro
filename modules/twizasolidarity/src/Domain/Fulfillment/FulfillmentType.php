<?php
/**
 * TWIZA Solidarity — the shape of the work, not the shape of the delivery.
 *
 * Three types in P10, and all three end inside TWIZA custody or at the moment
 * goods leave it. NONE of them is a carrier shipment: no label, no tracking,
 * no route. `home_delivery_preparation` is named for what it actually is —
 * preparing goods for a delivery somebody else performs — because calling it
 * `home_delivery` would promise a workflow that does not exist and would make
 * "completed" read as "the customer has it" (ADR-135).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Fulfillment;

use Twiza\Solidarity\Domain\Cart\FulfillmentMode;

final class FulfillmentType
{
    /** Served across the counter, there and then. */
    public const IMMEDIATE_STORE = 'immediate_store';

    /** Prepared and held at a sales point until the customer comes for it. */
    public const STORE_PICKUP = 'store_pickup';

    /** Prepared for a delivery TWIZA does not itself perform in P10. */
    public const HOME_DELIVERY_PREPARATION = 'home_delivery_preparation';

    /** @return string[] */
    public static function all(): array
    {
        return [self::IMMEDIATE_STORE, self::STORE_PICKUP, self::HOME_DELIVERY_PREPARATION];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * The one type that serves a given delivery mode.
     *
     * The mapping is total and one-to-one on purpose. A fulfillment type is
     * not an operator's choice: the customer already chose how they would
     * receive the goods, and the plan follows that choice rather than
     * re-deciding it (ADR-129).
     */
    public static function forDeliveryMode(?string $mode): ?string
    {
        $map = [
            FulfillmentMode::IMMEDIATE_IN_STORE => self::IMMEDIATE_STORE,
            FulfillmentMode::STORE_PICKUP => self::STORE_PICKUP,
            FulfillmentMode::HOME_DELIVERY => self::HOME_DELIVERY_PREPARATION,
        ];

        return $mode === null ? null : ($map[$mode] ?? null);
    }

    /** Do this type and this delivery mode describe the same arrangement? */
    public static function matchesDeliveryMode(?string $type, ?string $mode): bool
    {
        $expected = self::forDeliveryMode($mode);

        return $expected !== null && $expected === $type;
    }

    /**
     * The transition that ends this type — the moment goods leave custody.
     *
     * This is the only place the three answers are written down together, so
     * that nothing has to guess whether a pickup ends in a handover or a
     * dispatch.
     */
    public static function completingTransition(?string $type): ?string
    {
        $map = [
            self::IMMEDIATE_STORE => ConsumptionTransition::HANDOVER,
            self::STORE_PICKUP => ConsumptionTransition::PICKUP,
            self::HOME_DELIVERY_PREPARATION => ConsumptionTransition::DISPATCH,
        ];

        return $type === null ? null : ($map[$type] ?? null);
    }

    /**
     * May this type go straight from planned to completed?
     *
     * Only the immediate one. A pickup that skipped `preparing` and `ready`
     * would mean stock left the shelf without anybody having assembled the
     * order, and a delivery that skipped them would mean the same.
     */
    public static function allowsDirectCompletion(?string $type): bool
    {
        return $type === self::IMMEDIATE_STORE;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::IMMEDIATE_STORE => 'Immediate in store',
            self::STORE_PICKUP => 'Store pickup',
            self::HOME_DELIVERY_PREPARATION => 'Home delivery preparation',
        ];
    }
}
