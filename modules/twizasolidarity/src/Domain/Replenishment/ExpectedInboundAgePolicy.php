<?php
/**
 * TWIZA Solidarity — how old is a promise, and does it still count?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `updated_at` IS NOT A SUPPLY PROMISE.                                  │
 * │                                                                         │
 * │  It says when somebody last touched the ROW. Adding an internal note    │
 * │  touches the row. Fixing a typo in an external reference touches the    │
 * │  row. Neither of those is a cooperative saying the goods are still      │
 * │  coming — and P11 shipped measuring age by exactly that, so a note      │
 * │  edit turned seven stale units back into supply (ADR-151).              │
 * │                                                                         │
 * │  Age is measured from an OPERATIONAL date: when the goods were          │
 * │  expected, shipped, or arrived. Those change when something physical    │
 * │  changes, which is the only thing that should refresh a promise.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PURE. No database, no clock of its own, no mutation. The evaluation date is
 * injected, so the same shipment on the same date always classifies the same
 * way — in the service, in the Back Office, and in the diagnostics. Three
 * places computing staleness three ways is how a screen and a calculation
 * come to disagree about the same shelf (ADR-153).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Replenishment;

use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;

final class ExpectedInboundAgePolicy
{
    public const VERSION = 'EXPECTED_INBOUND_POLICY_V1';

    /**
     * Days after which an unexplained promise stops counting as supply.
     *
     * Inclusive: an age of EXACTLY the threshold is still fresh. One documented
     * rule, stated here rather than implied by a comparison operator somebody
     * has to go and read.
     */
    public const STALE_DAYS = 30;

    /* ── where the reference date came from ── */
    public const SOURCE_EXPECTED_AT = 'expected_at';
    public const SOURCE_SHIPPED_AT = 'shipped_at';
    public const SOURCE_ARRIVED_AT = 'arrived_at';
    public const SOURCE_FALLBACK_CREATED_AT = 'fallback_created_at';

    /* ── the answer ── */
    public const FRESH = 'fresh';
    public const STALE = 'stale';
    public const FUTURE = 'future';
    public const CLOSED = 'closed';
    public const RESOLVED = 'resolved';

    /** @return string[] */
    public static function sources(): array
    {
        return [
            self::SOURCE_EXPECTED_AT, self::SOURCE_SHIPPED_AT,
            self::SOURCE_ARRIVED_AT, self::SOURCE_FALLBACK_CREATED_AT,
        ];
    }

    /** @return string[] */
    public static function statuses(): array
    {
        return [self::FRESH, self::STALE, self::FUTURE, self::CLOSED, self::RESOLVED];
    }

    public static function isValidSource(?string $value): bool
    {
        return $value !== null && in_array($value, self::sources(), true);
    }

    public static function isValidStatus(?string $value): bool
    {
        return $value !== null && in_array($value, self::statuses(), true);
    }

    /**
     * Which date is authoritative for this status, in order of preference.
     *
     * `updated_at` appears in NEITHER list, and there is no branch that could
     * reach it. It is displayed for audit and never used for arithmetic.
     *
     * @return string[]
     */
    public static function precedenceFor(?string $status): array
    {
        /* Once goods have physically arrived, when they arrived is what the
           clock runs from. An expected date from six weeks ago says nothing
           about a shipment that turned up on Tuesday. */
        if (in_array($status, [
            ShipmentStatus::ARRIVED, ShipmentStatus::RECEIVING, ShipmentStatus::PARTIALLY_RECEIVED,
        ], true)) {
            return [
                self::SOURCE_ARRIVED_AT, self::SOURCE_EXPECTED_AT,
                self::SOURCE_SHIPPED_AT, self::SOURCE_FALLBACK_CREATED_AT,
            ];
        }

        /* Still on its way. The promised date is the promise; the dispatch
           date is the next best evidence. */
        return [
            self::SOURCE_EXPECTED_AT, self::SOURCE_SHIPPED_AT, self::SOURCE_FALLBACK_CREATED_AT,
        ];
    }

    /**
     * Classify one outstanding shipment line.
     *
     * @param array<string, mixed> $row status, expected_at, shipped_at,
     *                                  arrived_at, created_at, remaining,
     *                                  closed_quantity
     * @param string               $evaluatedAt injected; never read from a clock here
     *
     * @return array<string, mixed>
     */
    public static function classify(array $row, string $evaluatedAt): array
    {
        $status = (string) ($row['status'] ?? '');
        $remaining = (int) ($row['remaining'] ?? 0);
        $closed = (int) ($row['closed_quantity'] ?? 0);

        /* An explicit closure wins over every date. A person said the rest is
           not coming, and no arithmetic overrides a person saying that
           (ADR-146). */
        if ($closed > 0 && $remaining <= 0) {
            return self::answer(null, self::SOURCE_FALLBACK_CREATED_AT, null, self::CLOSED, false,
                'A person closed the remainder explicitly.', $remaining, true);
        }

        /* Nothing outstanding: received in full, or closed to zero. */
        if ($remaining <= 0) {
            return self::answer(null, self::SOURCE_FALLBACK_CREATED_AT, null, self::RESOLVED, false,
                'Nothing is outstanding on this line.', $remaining, false);
        }

        [$reference, $source] = self::reference($row, $status);

        if ($reference === null) {
            /* Should be unreachable: `created_at` is NOT NULL. Handled rather
               than assumed, because "cannot happen" is how a NULL reaches a
               date function and the whole calculation becomes 1970. */
            return self::answer(null, self::SOURCE_FALLBACK_CREATED_AT, null, self::STALE, false,
                'No usable date at all; treated as stale rather than assumed fresh.', $remaining, false);
        }

        $days = self::daysBetween($reference, $evaluatedAt);

        /* A date in the FUTURE is not an old promise — it is a promise that has
           not come due. Clamping it to zero would lose the one number an
           operator wants: how long until it is meant to arrive (ADR-152). */
        if ($days < 0) {
            return self::answer($reference, $source, $days, self::FUTURE, true,
                sprintf('Expected in %d day(s); not yet due.', abs($days)), $remaining, false);
        }

        /* INCLUSIVE at the threshold: exactly thirty days is still fresh. */
        if ($days <= self::STALE_DAYS) {
            return self::answer($reference, $source, $days, self::FRESH, true,
                sprintf('Promised %d day(s) ago, within the %d-day window.', $days, self::STALE_DAYS),
                $remaining, false);
        }

        return self::answer($reference, $source, $days, self::STALE, false,
            sprintf('Promised %d day(s) ago, beyond the %d-day window; '
            . 'not counted as supply until somebody confirms it is still coming.', $days, self::STALE_DAYS),
            $remaining, false);
    }

    /**
     * The authoritative date and where it came from.
     *
     * @param array<string, mixed> $row
     *
     * @return array{0: string|null, 1: string}
     */
    public static function reference(array $row, string $status): array
    {
        foreach (self::precedenceFor($status) as $source) {
            if ($source === self::SOURCE_FALLBACK_CREATED_AT) {
                $value = self::dateOrNull($row['created_at'] ?? null);

                return $value === null ? [null, $source] : [$value, $source];
            }

            $value = self::dateOrNull($row[$source] ?? null);

            if ($value !== null) {
                return [$value, $source];
            }
        }

        return [null, self::SOURCE_FALLBACK_CREATED_AT];
    }

    /**
     * Whole days from a reference date to an evaluation date.
     *
     * Compared at DAY granularity on purpose. A shipment expected this morning
     * is not "stale by a few hours" tonight, and a threshold measured in days
     * that flipped at an arbitrary time of day would classify the same
     * shipment differently depending on when the screen was opened.
     */
    public static function daysBetween(string $reference, string $evaluatedAt): int
    {
        $a = strtotime(substr($reference, 0, 10) . ' 00:00:00');
        $b = strtotime(substr($evaluatedAt, 0, 10) . ' 00:00:00');

        if ($a === false || $b === false) {
            return 0;
        }

        return (int) round(($b - $a) / 86400);
    }

    /**
     * Does a classification count towards projected supply?
     *
     * Read from the classification rather than recomputed, so no caller can
     * reach a different conclusion than the policy did.
     *
     * @param array<string, mixed> $classification
     */
    public static function countsAsSupply(array $classification): bool
    {
        return (bool) ($classification['counts_as_projected_supply'] ?? false);
    }

    /**
     * A real date, or null — never the `0000-00-00` sentinel, and never an
     * empty string coerced into 1970 (the P4.5 audit).
     */
    private static function dateOrNull($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '' || strpos($value, '0000-00-00') === 0) {
            return null;
        }

        return $value;
    }

    /** @return array<string, mixed> */
    private static function answer(
        ?string $reference,
        string $source,
        ?int $days,
        string $status,
        bool $counts,
        string $reason,
        int $remaining,
        bool $closed
    ): array {
        return [
            'reference_date' => $reference,
            'reference_source' => $source,
            'age_days' => $days,
            'days_until_expected' => $days !== null && $days < 0 ? abs($days) : null,
            'freshness_status' => $status,
            'counts_as_projected_supply' => $counts,
            'remaining' => $remaining,
            'is_closed' => $closed,
            /* True when nothing but `created_at` was available. The row is
               still classified, but a diagnostic says so: a shipment with no
               operational date at all is a record nobody finished. */
            'uses_created_at_fallback' => $source === self::SOURCE_FALLBACK_CREATED_AT
                && $status !== self::CLOSED && $status !== self::RESOLVED,
            'reason' => $reason,
            'policy_version' => self::VERSION,
        ];
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'threshold' => self::STALE_DAYS . ' days, INCLUSIVE — exactly thirty days is still fresh',
            'never_used' => 'updated_at — it records when a row was touched, not when goods were promised',
            'precedence_in_transit' => 'expected_at, then shipped_at, then created_at',
            'precedence_arrived' => 'arrived_at, then expected_at, then shipped_at, then created_at',
            'future' => 'a date not yet due is fresh and reports days_until_expected, never clamped to zero',
            'closure' => 'an explicit remainder closure excludes the quantity whatever its age',
            'purity' => 'no database, no clock of its own; the evaluation date is injected',
        ];
    }
}
