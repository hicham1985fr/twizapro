<?php
/**
 * TWIZA Solidarity — weekly opening hours.
 *
 * A deliberately small model: **one interval per weekday**, no holidays, no
 * exceptions, no Ramadan schedule, no timezone arithmetic and no delivery-promise
 * calculation (ADR-037).
 *
 * The limitation is recorded rather than worked around: a split-shift day
 * (09:00–12:00, 15:00–19:00 — very common in Morocco) cannot be expressed yet.
 * The unique index on (sales point, weekday) enforces the single interval, and
 * lifting it later is an additive migration, not a rewrite.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\SalesPoint;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class OpeningHours
{
    /** ISO-8601 weekday numbering: 1 = Monday … 7 = Sunday. */
    public const MONDAY = 1;
    public const SUNDAY = 7;

    /** @return int[] */
    public static function weekdays(): array
    {
        return range(self::MONDAY, self::SUNDAY);
    }

    public static function isValidWeekday($weekday): bool
    {
        if (!is_numeric($weekday)) {
            return false;
        }

        $value = (int) $weekday;

        return $value >= self::MONDAY && $value <= self::SUNDAY;
    }

    /**
     * Untranslated weekday labels, keyed by the stored number.
     *
     * @return array<int, string>
     */
    public static function labels(): array
    {
        return [
            1 => 'Monday',
            2 => 'Tuesday',
            3 => 'Wednesday',
            4 => 'Thursday',
            5 => 'Friday',
            6 => 'Saturday',
            7 => 'Sunday',
        ];
    }

    /**
     * Is this a well-formed `HH:MM` or `HH:MM:SS` time?
     */
    public static function isValidTime(?string $time): bool
    {
        if ($time === null || trim($time) === '') {
            return false;
        }

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', trim($time)) === 1;
    }

    /** Normalise to `HH:MM:SS` for storage, or null. */
    public static function normaliseTime(?string $time): ?string
    {
        if (!self::isValidTime($time)) {
            return null;
        }

        $time = trim((string) $time);

        return strlen($time) === 5 ? $time . ':00' : $time;
    }

    /**
     * Validate one weekday row.
     *
     * Rules:
     *   - weekday must be 1–7;
     *   - `is_closed = 1` → both times must be absent;
     *   - otherwise both times are required and well-formed;
     *   - the close time must be strictly later than the open time. Overnight
     *     hours (22:00 → 02:00) are NOT supported: expressing them needs a
     *     day-spanning model, and no TWIZA sales point trades overnight.
     *
     * @return string[]
     */
    public static function validateRow($weekday, ?string $opensAt, ?string $closesAt, bool $isClosed): array
    {
        $errors = [];

        if (!self::isValidWeekday($weekday)) {
            $errors[] = 'Weekday must be between 1 (Monday) and 7 (Sunday).';

            return $errors;
        }

        $hasOpen = $opensAt !== null && trim($opensAt) !== '';
        $hasClose = $closesAt !== null && trim($closesAt) !== '';

        if ($isClosed) {
            if ($hasOpen || $hasClose) {
                $errors[] = 'A day marked closed must not carry opening or closing times.';
            }

            return $errors;
        }

        if (!$hasOpen || !$hasClose) {
            $errors[] = 'An open day requires both an opening and a closing time.';

            return $errors;
        }

        if (!self::isValidTime($opensAt) || !self::isValidTime($closesAt)) {
            $errors[] = 'Opening and closing times must be valid times (HH:MM).';

            return $errors;
        }

        if (strcmp((string) self::normaliseTime($closesAt), (string) self::normaliseTime($opensAt)) <= 0) {
            $errors[] = 'The closing time must be later than the opening time on the same day.';
        }

        return $errors;
    }

    /**
     * Validate a whole week.
     *
     * @param array<int, array{weekday:mixed, opens_at:?string, closes_at:?string, is_closed:bool}> $rows
     *
     * @return string[]
     */
    public static function validateWeek(array $rows): array
    {
        $errors = [];
        $seen = [];

        foreach ($rows as $row) {
            $weekday = $row['weekday'] ?? null;

            foreach (self::validateRow(
                $weekday,
                $row['opens_at'] ?? null,
                $row['closes_at'] ?? null,
                !empty($row['is_closed'])
            ) as $error) {
                $errors[] = sprintf('%s: %s', self::labels()[(int) $weekday] ?? 'Day', $error);
            }

            if (self::isValidWeekday($weekday)) {
                $key = (int) $weekday;
                if (isset($seen[$key])) {
                    $errors[] = sprintf(
                        '%s appears more than once. Only one interval per weekday is supported.',
                        self::labels()[$key]
                    );
                }
                $seen[$key] = true;
            }
        }

        return $errors;
    }
}
