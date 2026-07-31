<?php
/**
 * TWIZA Solidarity — the period a production capacity figure refers to.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CAPACITY IS NOT STOCK (ADR-047).                                       │
 * │                                                                         │
 * │  "This cooperative can make about 200 jars a month" is a planning note. │
 * │  It is never decremented, never reserved against, never consulted to    │
 * │  decide whether something can be sold, and never summed into an         │
 * │  availability figure. It exists so a buyer can have a conversation.     │
 * │                                                                         │
 * │  Four different things are easy to confuse here:                        │
 * │                                                                         │
 * │    capacity      what the cooperative could make in a period  (planning)│
 * │    stock         what physically exists                       (P5)      │
 * │    availability  what may be sold right now                   (P7)      │
 * │    order limit   min/max acceptable on one order from this offer (P4)   │
 * │                                                                         │
 * │  Only the last of those is enforced in P4, and it constrains an order   │
 * │  line, not an inventory.                                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

final class CapacityPeriod
{
    public const DAY = 'day';
    public const WEEK = 'week';
    public const MONTH = 'month';

    /** @return string[] */
    public static function all(): array
    {
        return [self::DAY, self::WEEK, self::MONTH];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DAY => 'Per day',
            self::WEEK => 'Per week',
            self::MONTH => 'Per month',
        ];
    }
}
