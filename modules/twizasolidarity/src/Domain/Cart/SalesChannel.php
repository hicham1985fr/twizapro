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

    /** Reserved. Named so the vocabulary is stable, not because it works. */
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
     * `pos_counter` and `phone_order` have no submission path that reaches
     * this contract, so accepting a plan for one would produce a context that
     * could never be consumed — an orphan by construction.
     *
     * @return string[]
     */
    public static function supported(): array
    {
        return [self::ONLINE_WEB, self::KIOSK, self::ASSISTED_KIOSK];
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
            self::POS_COUNTER => 'Point-of-sale counter (reserved)',
            self::PHONE_ORDER => 'Telephone order (reserved)',
        ];
    }
}
