<?php
/**
 * TWIZA Solidarity — the time windows facts may be counted over.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A WINDOW IS A FILTER. IT IS NOT A WEIGHT.                             │
 * │                                                                        │
 * │  There is no decay function here, no half-life, no "recent counts      │
 * │  double". 30 days is not better than 90 days; they are two different   │
 * │  questions, and both answers are facts.                                │
 * │                                                                        │
 * │  Whether recency should influence allocation is a POLICY decision that │
 * │  a later governed phase will take. Encoding a preference here would    │
 * │  take that decision quietly, in a measurement layer, where nobody      │
 * │  would think to look for it.                                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE TIME BASIS
 *
 * Every window in this class filters on when the cooperative RECEIVED the
 * work — `ts_order_line_assignment`.`created_at` — and not on when the order
 * was placed, paid or delivered. Those are different clocks, and an exposure
 * fact is about the moment work arrived.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Facts;

final class FactWindow
{
    /** Everything ever recorded. */
    public const LIFETIME = 'lifetime';

    public const LAST_7_DAYS = 'last_7_days';
    public const LAST_30_DAYS = 'last_30_days';
    public const LAST_90_DAYS = 'last_90_days';

    /** @return string[] */
    public static function all(): array
    {
        return [self::LIFETIME, self::LAST_7_DAYS, self::LAST_30_DAYS, self::LAST_90_DAYS];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * How many days back, or null for "no lower bound".
     *
     * Null is not zero. A window of zero days would select nothing; LIFETIME
     * selects everything, and the two must not share a representation.
     */
    public static function days(?string $window): ?int
    {
        switch ($window) {
            case self::LAST_7_DAYS:
                return 7;
            case self::LAST_30_DAYS:
                return 30;
            case self::LAST_90_DAYS:
                return 90;
            default:
                return null;
        }
    }

    /**
     * The inclusive lower bound of the window, as a datetime string.
     *
     * The caller supplies "now" rather than this class reading the clock, so
     * that a boundary test can place an assignment exactly on the edge and
     * get a deterministic answer.
     */
    public static function since(?string $window, string $now): ?string
    {
        $days = self::days($window);

        if ($days === null) {
            return null;
        }

        $at = strtotime($now);

        if ($at === false) {
            return null;
        }

        return date('Y-m-d H:i:s', $at - ($days * 86400));
    }

    /**
     * Is this moment inside the window?
     *
     * The lower bound is INCLUSIVE: an assignment recorded exactly 30 days
     * ago is inside the 30-day window. Stated here rather than left to
     * whichever comparison operator a query happened to use, because the two
     * readings differ by one row and nobody would ever notice which was meant.
     */
    public static function contains(?string $window, string $moment, string $now): bool
    {
        $since = self::since($window, $now);

        if ($since === null) {
            return true;
        }

        $at = strtotime($moment);

        return $at !== false && $at >= strtotime($since);
    }
}
