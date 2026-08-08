<?php
/**
 * TWIZA Solidarity — the vocabulary of the SSP audit trail.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A CLOSED VOCABULARY. AN UNKNOWN ACTION IS STORED AS `unknown` RATHER  │
 * │  THAN REJECTED, BECAUSE AN AUDIT THAT REFUSES TO RECORD SOMETHING IS   │
 * │  WORSE THAN ONE THAT RECORDS IT IMPRECISELY.                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * SSP-1 records exactly two families: what happened to a membership, and what
 * happened when somebody tried to resolve a context. Nothing else exists to
 * record yet, and inventing action names for screens that do not exist would
 * produce a vocabulary nobody could validate.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Access;

final class SspAuditAction
{
    /* ── Membership administration. Employee acts, in the back office. ── */

    public const MEMBERSHIP_GRANTED = 'membership.granted';
    public const MEMBERSHIP_ROLE_CHANGED = 'membership.role_changed';
    public const MEMBERSHIP_REVOKED = 'membership.revoked';
    public const MEMBERSHIP_RESTORED = 'membership.restored';

    /* ── Context resolution. The security-relevant half. ──────────────── */

    /** A context was resolved successfully. */
    public const CONTEXT_RESOLVED = 'context.resolved';

    /**
     * A context was refused.
     *
     * Recorded with the refusal reason, because the interesting question after
     * an incident is never "did anything fail" but "what failed, for whom, how
     * often, and starting when".
     */
    public const CONTEXT_DENIED = 'context.denied';

    /** An authorization decision refused access to a specific row. */
    public const ACCESS_DENIED = 'access.denied';

    public const UNKNOWN = 'unknown';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::MEMBERSHIP_GRANTED,
            self::MEMBERSHIP_ROLE_CHANGED,
            self::MEMBERSHIP_REVOKED,
            self::MEMBERSHIP_RESTORED,
            self::CONTEXT_RESOLVED,
            self::CONTEXT_DENIED,
            self::ACCESS_DENIED,
            self::UNKNOWN,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** Unknown input becomes `unknown`; the event is never lost. */
    public static function normalise(?string $value): string
    {
        return self::isValid($value) ? (string) $value : self::UNKNOWN;
    }

    /**
     * Actions an employee performs, as opposed to ones a visitor triggers.
     *
     * Used by the diagnostics to assert that a membership was never granted by
     * anything other than an employee.
     *
     * @return string[]
     */
    public static function employeeActions(): array
    {
        return [
            self::MEMBERSHIP_GRANTED,
            self::MEMBERSHIP_ROLE_CHANGED,
            self::MEMBERSHIP_REVOKED,
            self::MEMBERSHIP_RESTORED,
        ];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::MEMBERSHIP_GRANTED => 'Membership granted',
            self::MEMBERSHIP_ROLE_CHANGED => 'Role changed',
            self::MEMBERSHIP_REVOKED => 'Membership revoked',
            self::MEMBERSHIP_RESTORED => 'Membership restored',
            self::CONTEXT_RESOLVED => 'Context resolved',
            self::CONTEXT_DENIED => 'Context denied',
            self::ACCESS_DENIED => 'Access denied',
            self::UNKNOWN => 'Unknown',
        ];
    }
}
