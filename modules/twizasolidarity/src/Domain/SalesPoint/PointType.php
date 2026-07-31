<?php
/**
 * TWIZA Solidarity — sales point classification.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `point_type` is DESCRIPTIVE ONLY (ADR-034).                            │
 * │                                                                        │
 * │  It tells a human what kind of place this is. It never decides what     │
 * │  the place is allowed to do — that is what the explicit capability      │
 * │  flags are for. A `shop` does not automatically sell in store, and a    │
 * │  `depot` is not automatically forbidden from doing so.                  │
 * │                                                                        │
 * │  Nothing in this module may branch on point_type to grant a permission. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\SalesPoint;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PointType
{
    public const SHOP = 'shop';
    public const DEPOT = 'depot';
    public const PICKUP_POINT = 'pickup_point';
    public const HYBRID = 'hybrid';

    /** @return string[] */
    public static function all(): array
    {
        return [self::SHOP, self::DEPOT, self::PICKUP_POINT, self::HYBRID];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::SHOP;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::SHOP => 'Shop',
            self::DEPOT => 'Depot',
            self::PICKUP_POINT => 'Pickup point',
            self::HYBRID => 'Hybrid',
        ];
    }

    /**
     * Capabilities a human would *typically* expect for this type.
     *
     * This is a **form pre-fill convenience only**. It is never consulted when
     * deciding what a sales point may do, and saving with a completely different
     * set is entirely legal.
     *
     * @return array<string, bool>
     */
    public static function suggestedCapabilities(string $type): array
    {
        $none = array_fill_keys(Capabilities::all(), false);

        switch ($type) {
            case self::SHOP:
                return array_merge($none, [
                    Capabilities::CAN_SELL_IN_STORE => true,
                    Capabilities::CAN_STORE_STOCK => true,
                    Capabilities::CAN_HANDLE_PICKUP => true,
                    Capabilities::CAN_HANDLE_RETURNS => true,
                ]);

            case self::DEPOT:
                return array_merge($none, [
                    Capabilities::CAN_STORE_STOCK => true,
                    Capabilities::CAN_RECEIVE_STOCK => true,
                    Capabilities::CAN_FULFILL_ORDERS => true,
                ]);

            case self::PICKUP_POINT:
                return array_merge($none, [
                    Capabilities::CAN_HANDLE_PICKUP => true,
                ]);

            case self::HYBRID:
                return array_fill_keys(Capabilities::all(), true);

            default:
                return $none;
        }
    }
}
