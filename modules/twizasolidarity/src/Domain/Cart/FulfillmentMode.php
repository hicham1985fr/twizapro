<?php
/**
 * TWIZA Solidarity — how the customer expects to receive the goods.
 *
 * A declaration of INTENT, recorded at quote time. P8 creates no fulfilment,
 * picks no location and moves no stock; this value exists so that the phase
 * which does can be told what was agreed, rather than having to guess it back
 * out of an address six weeks later (ADR-108).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cart;

final class FulfillmentMode
{
    /** Collected by the customer from a sales point. */
    public const STORE_PICKUP = 'store_pickup';

    /** Delivered to the customer's address. */
    public const HOME_DELIVERY = 'home_delivery';

    /** Handed over there and then — the kiosk and counter case. */
    public const IMMEDIATE_IN_STORE = 'immediate_in_store';

    /** @return string[] */
    public static function all(): array
    {
        return [self::STORE_PICKUP, self::HOME_DELIVERY, self::IMMEDIATE_IN_STORE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** Does this mode name a place the customer will come to? */
    public static function requiresPickupPoint(?string $value): bool
    {
        return $value === self::STORE_PICKUP || $value === self::IMMEDIATE_IN_STORE;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::STORE_PICKUP => 'Collection from a sales point',
            self::HOME_DELIVERY => 'Delivery to the customer',
            self::IMMEDIATE_IN_STORE => 'Handed over in store',
        ];
    }
}
