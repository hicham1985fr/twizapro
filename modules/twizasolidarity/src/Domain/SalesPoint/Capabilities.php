<?php
/**
 * TWIZA Solidarity — sales point operational capabilities.
 *
 * These are **stable business flags**, not UI conveniences (ADR-034). Every
 * later phase asks these questions — never `point_type`:
 *
 *   P5  "may this point hold a stock batch?"     → can_store_stock
 *   P6  "may goods be received here?"            → can_receive_stock
 *   P7  "does this point contribute availability?" → can_store_stock
 *   P10 "may an order be fulfilled from here?"   → can_fulfill_orders
 *   P14 "may a customer collect here?"           → can_handle_pickup
 *
 * A capability granted here is a *precondition*, never a bypass: it says the
 * place is equipped for something, not that any particular actor is authorised
 * to do it. Employee permissions and inventory rules still apply on top.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\SalesPoint;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class Capabilities
{
    public const CAN_SELL_IN_STORE = 'can_sell_in_store';
    public const CAN_STORE_STOCK = 'can_store_stock';
    public const CAN_FULFILL_ORDERS = 'can_fulfill_orders';
    public const CAN_RECEIVE_STOCK = 'can_receive_stock';
    public const CAN_HANDLE_PICKUP = 'can_handle_pickup';
    public const CAN_HANDLE_RETURNS = 'can_handle_returns';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::CAN_SELL_IN_STORE,
            self::CAN_STORE_STOCK,
            self::CAN_FULFILL_ORDERS,
            self::CAN_RECEIVE_STOCK,
            self::CAN_HANDLE_PICKUP,
            self::CAN_HANDLE_RETURNS,
        ];
    }

    public static function isValid(?string $capability): bool
    {
        return $capability !== null && in_array($capability, self::all(), true);
    }

    /**
     * Capabilities that require another capability to be meaningful.
     *
     * Both dependants need somewhere to put the goods. Allowing "fulfil orders"
     * on a point that cannot hold stock would create a fulfilment node with no
     * inventory — an inconsistency P10 would have to discover at runtime.
     *
     * @return array<string, string> dependant => prerequisite
     */
    public static function dependencies(): array
    {
        return [
            self::CAN_FULFILL_ORDERS => self::CAN_STORE_STOCK,
            self::CAN_RECEIVE_STOCK => self::CAN_STORE_STOCK,
        ];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::CAN_SELL_IN_STORE => 'Can sell in store',
            self::CAN_STORE_STOCK => 'Can store stock',
            self::CAN_FULFILL_ORDERS => 'Can fulfil orders',
            self::CAN_RECEIVE_STOCK => 'Can receive stock',
            self::CAN_HANDLE_PICKUP => 'Can handle pickup',
            self::CAN_HANDLE_RETURNS => 'Can handle returns',
        ];
    }

    /**
     * Normalise a submitted capability set to a complete boolean map.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, bool>
     */
    public static function fromArray(array $data): array
    {
        $out = [];

        foreach (self::all() as $capability) {
            $out[$capability] = !empty($data[$capability]);
        }

        return $out;
    }

    /**
     * Validate a capability set.
     *
     * @param array<string, bool> $capabilities
     *
     * @return string[] error messages
     */
    public static function validate(array $capabilities): array
    {
        $errors = [];
        $set = self::fromArray($capabilities);

        /* A sales point that can do nothing is a record with no purpose. */
        $enabled = array_filter($set);
        if ($enabled === []) {
            $errors[] = 'A sales point must have at least one capability enabled.';
        }

        foreach (self::dependencies() as $dependant => $prerequisite) {
            if ($set[$dependant] && !$set[$prerequisite]) {
                $errors[] = sprintf(
                    'Capability "%s" requires "%s".',
                    self::labels()[$dependant],
                    self::labels()[$prerequisite]
                );
            }
        }

        return $errors;
    }

    /**
     * Which capabilities would break if this one were switched off?
     *
     * Used to explain a refusal rather than silently cascading the change.
     *
     * @param array<string, bool> $capabilities the set as it would be AFTER the change
     *
     * @return string[] dependants that would be left dangling
     */
    public static function dependantsLeftDangling(array $capabilities): array
    {
        $set = self::fromArray($capabilities);
        $dangling = [];

        foreach (self::dependencies() as $dependant => $prerequisite) {
            if ($set[$dependant] && !$set[$prerequisite]) {
                $dangling[] = $dependant;
            }
        }

        return $dangling;
    }
}
