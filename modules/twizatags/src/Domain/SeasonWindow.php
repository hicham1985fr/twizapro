<?php
/**
 * TWIZA Tags — a seasonal collection's window (ADR-328 §5).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  « Ramadan », « Fête des mères »: a collection shown from a day to a   │
 * │  day. Outside its window it is switched off — doors, menus, filters    │
 * │  and its own page all read a category's `active` — and its products    │
 * │  are kept. When the window opens it comes back by itself.              │
 * │                                                                        │
 * │  THE MODULE ONLY UNDOES WHAT IT DID. It switches a collection back on  │
 * │  only when IT switched it off for the season; a collection an employee │
 * │  switched off by hand stays off whatever its dates say.                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Both days are INCLUSIVE, in the shop's time zone. Either may be empty: no
 * start is « already », no end is « until further notice ». Pure: the caller
 * passes today.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SeasonWindow
{
    /** No window: the collection is not seasonal. */
    public const ALWAYS = 'always';

    /** The start is still to come. */
    public const UPCOMING = 'upcoming';

    /** Today lies inside the window. */
    public const OPEN = 'open';

    /** The end has passed. */
    public const ENDED = 'ended';

    /** Switch it on, switch it off, or leave it. */
    public const TURN_ON = 'on';
    public const TURN_OFF = 'off';
    public const LEAVE = 'leave';

    /** @param string $today `Y-m-d` */
    public static function state(?string $startsOn, ?string $endsOn, string $today): string
    {
        $start = self::day($startsOn);
        $end = self::day($endsOn);

        if ($start === null && $end === null) {
            return self::ALWAYS;
        }

        if ($start !== null && $today < $start) {
            return self::UPCOMING;
        }

        if ($end !== null && $today > $end) {
            return self::ENDED;
        }

        return self::OPEN;
    }

    public static function shows(string $state): bool
    {
        return $state === self::ALWAYS || $state === self::OPEN;
    }

    /**
     * What to do to the category now.
     *
     * @param bool $active        the category's `active` today
     * @param bool $hiddenBySeason this module switched it off for the season
     */
    public static function decide(string $state, bool $active, bool $hiddenBySeason): string
    {
        if (self::shows($state)) {
            return !$active && $hiddenBySeason ? self::TURN_ON : self::LEAVE;
        }

        return $active ? self::TURN_OFF : self::LEAVE;
    }

    /** Why a window cannot be saved, or '' when it can. */
    public static function refusal(?string $startsOn, ?string $endsOn): string
    {
        foreach ([$startsOn, $endsOn] as $value) {
            if ($value !== null && $value !== '' && self::day($value) === null) {
                return 'A date must be written as YYYY-MM-DD.';
            }
        }

        $start = self::day($startsOn);
        $end = self::day($endsOn);

        if ($start !== null && $end !== null && $end < $start) {
            return 'The end cannot come before the start.';
        }

        return '';
    }

    /** A real `Y-m-d` day, or null. */
    public static function day(?string $value): ?string
    {
        $value = trim((string) $value);

        if (!preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $value;
    }
}
