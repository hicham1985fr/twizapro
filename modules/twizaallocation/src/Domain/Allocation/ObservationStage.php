<?php
/**
 * TWIZA Solidarity — where in the real order's life this was seen.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `demand_seen` AND `demand_confirmed` ARE NOT THE SAME EVENT, AND THE  │
 * │  DIFFERENCE IS THE WHOLE OF OWNER QUESTION Q2.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The architecture review measured it: of 602 real orders, 246 reached
 * *Confirmée* and 144 reached *Livré*. Allocating at placement would spend
 * roughly three in five opportunities on orders that never happen.
 *
 * P17-B therefore records BOTH and collapses neither. The owner can then read
 * the fairness question at either grain and answer Q2 with numbers instead of
 * an intuition.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Allocation;

final class ObservationStage
{
    /** A real order line exists. The customer has asked. Nobody has agreed yet. */
    public const DEMAND_SEEN = 'demand_seen';

    /** A human confirmed it — on this shop, by telephone. */
    public const DEMAND_CONFIRMED = 'demand_confirmed';

    /** It ended without being served. */
    public const DEMAND_CANCELLED = 'demand_cancelled';

    /** It reached the customer. */
    public const DEMAND_DELIVERED = 'demand_delivered';

    /** @return string[] */
    public static function all(): array
    {
        return [self::DEMAND_SEEN, self::DEMAND_CONFIRMED, self::DEMAND_CANCELLED, self::DEMAND_DELIVERED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** The only stage at which an opportunity is CREATED. The rest are outcomes. */
    public static function opening(): string
    {
        return self::DEMAND_SEEN;
    }

    /** @return string[] */
    public static function outcomes(): array
    {
        return [self::DEMAND_CONFIRMED, self::DEMAND_CANCELLED, self::DEMAND_DELIVERED];
    }

    /** Terminal outcomes — nothing follows them. */
    public static function terminal(): array
    {
        return [self::DEMAND_CANCELLED, self::DEMAND_DELIVERED];
    }

    /**
     * Is this a stage sequence the real lifecycle can actually produce?
     *
     * Used by a diagnostic, because an impossible sequence means the observer
     * misread the lifecycle rather than that the shop behaved strangely.
     */
    public static function canFollow(string $from, string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        if (in_array($from, self::terminal(), true)) {
            return false;
        }

        if ($from === self::DEMAND_SEEN) {
            return in_array($to, self::outcomes(), true);
        }

        /* From confirmed: delivered or cancelled. A confirmed order can still
           fail — 43 of this shop's cancellations happened after confirmation. */
        return $to === self::DEMAND_DELIVERED || $to === self::DEMAND_CANCELLED;
    }
}
