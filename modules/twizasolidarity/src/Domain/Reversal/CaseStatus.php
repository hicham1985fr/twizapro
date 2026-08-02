<?php
/**
 * TWIZA Solidarity — where a cancellation case has got to.
 *
 * `approved` is the hinge. Before it the case is a proposal and can be edited;
 * after it the case is a decision, its payload is frozen, and only the
 * execution may move it further (ADR-172).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reversal;

final class CaseStatus
{
    public const DRAFT = 'draft';
    public const PENDING_REVIEW = 'pending_review';
    public const APPROVED = 'approved';
    public const EXECUTING = 'executing';
    public const RESOLVED = 'resolved';
    public const REJECTED = 'rejected';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    public const ARCHIVED = 'archived';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::PENDING_REVIEW, self::APPROVED, self::EXECUTING,
            self::RESOLVED, self::REJECTED, self::FAILED, self::CANCELLED, self::ARCHIVED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return array<string, string[]> */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::PENDING_REVIEW, self::CANCELLED],
            self::PENDING_REVIEW => [self::APPROVED, self::REJECTED, self::CANCELLED],
            /* `failed` is reachable from approved as well as from executing:
               an execution can be refused before it starts writing. */
            self::APPROVED => [self::EXECUTING, self::FAILED],
            self::EXECUTING => [self::RESOLVED, self::FAILED],
            /* A failed execution may be retried; the case was still approved. */
            self::FAILED => [self::EXECUTING, self::CANCELLED],
            self::RESOLVED => [self::ARCHIVED],
            self::REJECTED => [self::ARCHIVED],
            self::CANCELLED => [self::ARCHIVED],
            self::ARCHIVED => [],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /** May the case still be edited? */
    public static function isMutable(?string $value): bool
    {
        return $value === self::DRAFT || $value === self::PENDING_REVIEW;
    }

    public static function isApproved(?string $value): bool
    {
        return in_array($value, [self::APPROVED, self::EXECUTING, self::RESOLVED, self::ARCHIVED], true);
    }

    /** May work be executed against this case? */
    public static function acceptsExecution(?string $value): bool
    {
        return $value === self::APPROVED || $value === self::FAILED;
    }

    /** Is this case finished, one way or another? */
    public static function isFinal(?string $value): bool
    {
        return in_array($value, [self::RESOLVED, self::REJECTED, self::CANCELLED, self::ARCHIVED], true);
    }

    /**
     * Is this case still live for the purpose of "one active case per scope"?
     *
     * A rejected or resolved case does not stop a new one being opened — an
     * order can be returned twice.
     */
    public static function isActive(?string $value): bool
    {
        return in_array($value, [self::DRAFT, self::PENDING_REVIEW, self::APPROVED,
            self::EXECUTING, self::FAILED], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::PENDING_REVIEW => 'Pending review',
            self::APPROVED => 'Approved',
            self::EXECUTING => 'Executing',
            self::RESOLVED => 'Resolved',
            self::REJECTED => 'Rejected',
            self::FAILED => 'Failed',
            self::CANCELLED => 'Cancelled',
            self::ARCHIVED => 'Archived',
        ];
    }
}
