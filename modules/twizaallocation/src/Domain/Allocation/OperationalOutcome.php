<?php
/**
 * TWIZA Solidarity — what happened when the allocator tried to make a
 * recommendation authoritative.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY OUTCOME IS NAMED. THERE IS NO FALLBACK.                         │
 * │                                                                        │
 * │  P17-E3 answered "what would the policy choose?". P17-E4 answers a     │
 * │  different question: "can that choice still be safely committed now?"  │
 * │  A allocator that cannot answer returns a name, never a guess and      │
 * │  never an arbitrary cooperative.                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The distinction that matters most here is COMMITTED versus everything else.
 * Only a committed outcome may feed fairness history (§23), and only two of
 * these are committed. A retried attempt, a failed revalidation and a lost
 * race all produce rows in nobody's history.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Allocation;

final class OperationalOutcome
{
    public const VERSION = 'p17e4-operational-outcome-1.0.0';

    /* ── the gate refused before any fact was read ───────────────────── */

    /** The operational kill switch is off. The default, and deliberately so. */
    public const OPERATIONAL_DISABLED = 'operational_disabled';

    /** Enabled, but this opportunity is outside the declared pilot scope. */
    public const PILOT_SCOPE_REJECTED = 'pilot_scope_rejected';

    /* ── the opportunity could not be worked at all ──────────────────── */

    public const OPPORTUNITY_MISSING = 'opportunity_missing';

    /** The order line is gone, cancelled, or no longer operationally valid. */
    public const LINE_NOT_ALLOCATABLE = 'line_not_allocatable';

    /** The offer declares no fulfilment execution mode. NULL is never inferred. */
    public const INVALID_EXECUTION_MODE = 'invalid_execution_mode';

    /* ── the policy ran and nobody could be chosen ───────────────────── */

    /**
     * Nobody was eligible. This assigns nobody: no cheapest seller, no first
     * seller, no random seller, no arbitrary cooperative (§19).
     */
    public const NO_ELIGIBLE_CANDIDATE = 'no_eligible_candidate';

    /* ── a decision was reached ──────────────────────────────────────── */

    /**
     * Exactly one eligible cooperative existed and now holds the line.
     * COMMITTED, but NOT competitive: nobody was passed over, so this is not
     * evidence about fairness (§20).
     */
    public const SINGLE_ELIGIBLE = 'single_eligible';

    /** Two or more were eligible; the frozen policy chose. COMMITTED. */
    public const SELECTED = 'selected';

    /* ── the decision could not be made authoritative ────────────────── */

    /** The line already has an active assignment — manual or automatic. */
    public const ALREADY_ASSIGNED = 'already_assigned';

    /** The proposed winner stopped being eligible between snapshot and commit. */
    public const REVALIDATION_FAILED = 'revalidation_failed';

    /** Another process took the line first. The DB said so, not a pre-check. */
    public const CONCURRENT_CONFLICT = 'concurrent_conflict';

    /** The required stock claim could not be established. */
    public const RESERVATION_FAILED = 'reservation_failed';

    /** Fresh snapshots kept failing revalidation until the bound was reached. */
    public const RETRY_EXHAUSTED = 'retry_exhausted';

    /** Everything was computed and deliberately nothing was written. */
    public const DRY_RUN = 'dry_run';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::OPERATIONAL_DISABLED, self::PILOT_SCOPE_REJECTED,
            self::OPPORTUNITY_MISSING, self::LINE_NOT_ALLOCATABLE,
            self::INVALID_EXECUTION_MODE, self::NO_ELIGIBLE_CANDIDATE,
            self::SINGLE_ELIGIBLE, self::SELECTED, self::ALREADY_ASSIGNED,
            self::REVALIDATION_FAILED, self::CONCURRENT_CONFLICT,
            self::RESERVATION_FAILED, self::RETRY_EXHAUSTED, self::DRY_RUN,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Did this outcome create an authoritative assignment?
     *
     * The one question fairness history is allowed to ask (§23). Note what is
     * absent: a retry that eventually succeeded reports SELECTED once, and the
     * attempts that failed on the way report their own failures — so no amount
     * of retrying can inflate a cooperative's count.
     */
    public static function isCommitted(?string $value): bool
    {
        return $value === self::SELECTED || $value === self::SINGLE_ELIGIBLE;
    }

    /**
     * Was a seller chosen from a field of two or more?
     *
     * SINGLE_ELIGIBLE is committed but not competitive: a sole candidate is a
     * foregone conclusion, and counting it as fairness evidence would inflate
     * the apparent basis for calibration. Same rule as the E3 shadow reporter.
     */
    public static function isCompetitive(?string $value): bool
    {
        return $value === self::SELECTED;
    }

    /**
     * May a fresh snapshot legitimately change this answer?
     *
     * Only the outcomes caused by the world moving underneath us. A disabled
     * gate, a rejected pilot, an already-assigned line and a malformed
     * execution mode will all say exactly the same thing on the next attempt,
     * so retrying them is a loop, not a recovery (§22).
     */
    public static function mayRetry(?string $value): bool
    {
        return $value === self::REVALIDATION_FAILED
            || $value === self::CONCURRENT_CONFLICT
            || $value === self::RESERVATION_FAILED;
    }

    /** Did anything at all get written? Used to assert dry-run innocence. */
    public static function wroteAnything(?string $value): bool
    {
        return self::isCommitted($value);
    }
}
