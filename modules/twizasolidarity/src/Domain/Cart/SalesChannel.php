<?php
/**
 * TWIZA Solidarity — where an order came in from.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DECLARED IS NOT SUPPORTED.                                             │
 * │                                                                         │
 * │  Every channel this business will eventually have is named here, so     │
 * │  the vocabulary does not churn. Only the ones P8 can actually honour    │
 * │  are ACTIVE; the rest are refused at the door rather than accepted and  │
 * │  quietly mishandled. A stored value nobody implemented is a promise     │
 * │  the code has not made.                                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cart;

final class SalesChannel
{
    /** The web storefront — today, that means the quick-order form. */
    public const ONLINE_WEB = 'online_web';

    /** A customer operating a kiosk themselves. */
    public const KIOSK = 'kiosk';

    /** A kiosk operated on the customer's behalf by staff. */
    public const ASSISTED_KIOSK = 'assisted_kiosk';

    /** Operational since PosSaleService gave it a submission path. */
    public const POS_COUNTER = 'pos_counter';
    public const PHONE_ORDER = 'phone_order';

    /** @return string[] every declared channel */
    public static function all(): array
    {
        return [
            self::ONLINE_WEB,
            self::KIOSK,
            self::ASSISTED_KIOSK,
            self::POS_COUNTER,
            self::PHONE_ORDER,
        ];
    }

    /**
     * The channels P8 will actually accept a plan for.
     *
     * The rule has never been « which channels do we like ». It is: does a
     * plan made for this channel have a path that CONSUMES it? Accepting one
     * without that path produces a context nothing can finish — an orphan by
     * construction.
     *
     * `pos_counter` was excluded for exactly that reason and is now included
     * for exactly that reason: `PosSaleService` is the submission path, and it
     * runs the context through reservation, planning and handover to a
     * `sale_out` in the same call. Nothing it creates is left unconsumed.
     *
     * `phone_order` stays out. It still has no path, and naming it here
     * because it sits beside one that now works is how a vocabulary starts
     * promising things nobody built.
     *
     * @return string[]
     */
    public static function supported(): array
    {
        return [self::ONLINE_WEB, self::KIOSK, self::ASSISTED_KIOSK, self::POS_COUNTER];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function isSupported(?string $value): bool
    {
        return $value !== null && in_array($value, self::supported(), true);
    }

    /** Does this channel run on a physical device that should identify itself? */
    public static function requiresDevice(?string $value): bool
    {
        return $value === self::KIOSK || $value === self::ASSISTED_KIOSK;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::ONLINE_WEB => 'Online storefront',
            self::KIOSK => 'Kiosk (self-service)',
            self::ASSISTED_KIOSK => 'Kiosk (assisted)',
            self::POS_COUNTER => 'Point-of-sale counter',
            self::PHONE_ORDER => 'Telephone order (reserved)',
        ];
    }
}
