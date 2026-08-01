<?php
/**
 * TWIZA Solidarity — where one cooperative's statement is in its life.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  APPROVAL FREEZES IT.                                                   │
 * │                                                                         │
 * │  After approval no line may be added, no adjustment recorded, and no    │
 * │  total recalculated. A statement is what a person agreed a cooperative  │
 * │  is owed; a figure that could still move afterwards is not an agreement │
 * │  (ADR-160).                                                             │
 * │                                                                         │
 * │  A late `sale_out` in an approved period does NOT get appended. It      │
 * │  waits for the next period, and a diagnostic reports it.                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Settlement;

final class StatementStatus
{
    public const DRAFT = 'draft';
    public const CALCULATED = 'calculated';
    public const UNDER_REVIEW = 'under_review';
    public const APPROVED = 'approved';
    public const DISPUTED = 'disputed';
    public const LOCKED = 'locked';
    public const CANCELLED = 'cancelled';
    public const ARCHIVED = 'archived';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::CALCULATED, self::UNDER_REVIEW, self::APPROVED,
            self::DISPUTED, self::LOCKED, self::CANCELLED, self::ARCHIVED,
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
            self::DRAFT => [self::CALCULATED, self::CANCELLED],
            self::CALCULATED => [self::UNDER_REVIEW, self::APPROVED, self::DISPUTED, self::CANCELLED],
            self::UNDER_REVIEW => [self::APPROVED, self::DISPUTED, self::CALCULATED, self::CANCELLED],
            /* A disputed statement goes back for recalculation, or is agreed
               after the disagreement is settled outside this module. */
            self::DISPUTED => [self::CALCULATED, self::UNDER_REVIEW, self::APPROVED, self::CANCELLED],
            self::APPROVED => [self::LOCKED, self::DISPUTED],
            self::LOCKED => [self::ARCHIVED],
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

    /** Has a person agreed this is what is owed? */
    public static function isApproved(?string $value): bool
    {
        return in_array($value, [self::APPROVED, self::LOCKED, self::ARCHIVED], true);
    }

    /**
     * May the financial content still change?
     *
     * The single question every write path asks. Lines, adjustments and
     * recalculation all check it, so there is one answer rather than three.
     */
    public static function isMutable(?string $value): bool
    {
        return in_array($value, [self::DRAFT, self::CALCULATED, self::UNDER_REVIEW, self::DISPUTED], true);
    }

    /** May a payment be recorded against it? */
    public static function acceptsPayment(?string $value): bool
    {
        return in_array($value, [self::APPROVED, self::LOCKED], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::CALCULATED => 'Calculated',
            self::UNDER_REVIEW => 'Under review',
            self::APPROVED => 'Approved',
            self::DISPUTED => 'Disputed',
            self::LOCKED => 'Locked',
            self::CANCELLED => 'Cancelled',
            self::ARCHIVED => 'Archived',
        ];
    }
}
