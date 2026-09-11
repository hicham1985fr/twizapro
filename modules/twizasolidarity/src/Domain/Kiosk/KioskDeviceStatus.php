<?php
/**
 * TWIZA Solidarity — what a kiosk machine is allowed to do.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FOUR STATES, AND `retired` IS NOT `deleted`.                          │
 * │                                                                        │
 * │  A cart context stores the device KEY, not its id, precisely so that a │
 * │  historical context still names the machine that served it after that  │
 * │  machine is gone. Retiring a device keeps the key resolvable; deleting │
 * │  the row makes every context it ever served unexplainable.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `suspended` and `retired` are deliberately distinct, the same way
 * `SalesPointStatus` separates a closure from a sanction: a suspended machine
 * is coming back and somebody is meant to fix it; a retired one is not.
 * Collapsing them would lose the only part an operator acts on.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Kiosk;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class KioskDeviceStatus
{
    /** Registered, not yet let out onto the floor. */
    public const DRAFT = 'draft';

    /** Standing in the showroom, taking orders. */
    public const ACTIVE = 'active';

    /** Out of service and expected back — a fault, a sanction, a repair. */
    public const SUSPENDED = 'suspended';

    /** Gone for good. The key stays resolvable; nothing new may quote on it. */
    public const RETIRED = 'retired';

    /** @return string[] */
    public static function all(): array
    {
        return [self::DRAFT, self::ACTIVE, self::SUSPENDED, self::RETIRED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::DRAFT;
    }

    /**
     * The invariant: **only status `active` may carry `active = 1`.**
     *
     * The same rule `SalesPointStatus` enforces, and for the same reason — a
     * row that is `suspended` and `active` at once is two answers to one
     * question, and every reader picks a different one.
     */
    public static function canBeActive(?string $status): bool
    {
        return $status === self::ACTIVE;
    }

    /**
     * May a quote be taken on this machine right now?
     *
     * Deliberately narrower than « the row exists ». A draft device has been
     * registered but not commissioned; a suspended one is broken; a retired
     * one is not in the building. Only one of the four sells.
     */
    public static function maySell(?string $status, bool $active): bool
    {
        return $status === self::ACTIVE && $active;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Registered, not yet in service',
            self::ACTIVE => 'In service',
            self::SUSPENDED => 'Out of service',
            self::RETIRED => 'Retired',
        ];
    }
}
