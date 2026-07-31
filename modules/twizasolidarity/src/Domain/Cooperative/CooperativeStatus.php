<?php
/**
 * TWIZA Solidarity — cooperative administrative status.
 *
 * P2 models the states and the legal transitions between them. It deliberately
 * implements NO workflow engine, NO approval queue and NO evidence documents —
 * a back-office user sets the status directly. Automation arrives later, once
 * there is a real process to automate.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\Cooperative;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CooperativeStatus
{
    public const DRAFT = 'draft';
    public const PENDING_REVIEW = 'pending_review';
    public const APPROVED = 'approved';
    public const SUSPENDED = 'suspended';
    public const ARCHIVED = 'archived';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::PENDING_REVIEW,
            self::APPROVED,
            self::SUSPENDED,
            self::ARCHIVED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::DRAFT;
    }

    /**
     * Statuses in which a cooperative may be `active = 1`.
     *
     * A draft, suspended or archived cooperative must never be active — that
     * invariant is what stops half-entered data from being treated as usable.
     *
     * @return string[]
     */
    public static function activatable(): array
    {
        return [self::APPROVED];
    }

    public static function canBeActive(?string $status): bool
    {
        return $status !== null && in_array($status, self::activatable(), true);
    }

    /**
     * Archiving is this project's replacement for deletion (ADR-027).
     */
    public static function isArchived(?string $status): bool
    {
        return $status === self::ARCHIVED;
    }

    /**
     * Allowed transitions. Anything absent is refused.
     *
     * Archived is intentionally reversible to draft: an archive is a filing
     * decision, not a tombstone, and mis-archiving a real cooperative must be
     * correctable without touching the database by hand.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::PENDING_REVIEW, self::APPROVED, self::ARCHIVED],
            self::PENDING_REVIEW => [self::DRAFT, self::APPROVED, self::ARCHIVED],
            self::APPROVED => [self::SUSPENDED, self::ARCHIVED, self::PENDING_REVIEW],
            self::SUSPENDED => [self::APPROVED, self::ARCHIVED],
            self::ARCHIVED => [self::DRAFT],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        if ($from === $to) {
            return true;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::PENDING_REVIEW => 'Pending review',
            self::APPROVED => 'Approved',
            self::SUSPENDED => 'Suspended',
            self::ARCHIVED => 'Archived',
        ];
    }
}
