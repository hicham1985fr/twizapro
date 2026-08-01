<?php
/**
 * TWIZA Solidarity — where a settlement period is in its life.
 *
 * `locked` is terminal and means the arithmetic is final. A period that could
 * be recalculated after somebody was paid against it would let a figure change
 * under a payment that had already gone out (ADR-160).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Settlement;

final class PeriodStatus
{
    public const DRAFT = 'draft';
    public const OPEN = 'open';
    public const CALCULATING = 'calculating';
    public const READY_FOR_REVIEW = 'ready_for_review';
    public const APPROVED = 'approved';
    public const LOCKED = 'locked';
    public const CANCELLED = 'cancelled';
    public const ARCHIVED = 'archived';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::OPEN, self::CALCULATING, self::READY_FOR_REVIEW,
            self::APPROVED, self::LOCKED, self::CANCELLED, self::ARCHIVED,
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
            self::DRAFT => [self::OPEN, self::CANCELLED],
            self::OPEN => [self::CALCULATING, self::CANCELLED],
            self::CALCULATING => [self::READY_FOR_REVIEW, self::OPEN],
            self::READY_FOR_REVIEW => [self::APPROVED, self::CALCULATING, self::CANCELLED],
            self::APPROVED => [self::LOCKED],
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

    /** May a calculation add lines to this period? */
    public static function acceptsCalculation(?string $value): bool
    {
        return $value === self::OPEN || $value === self::CALCULATING;
    }

    /** Is the arithmetic final? */
    public static function isFinal(?string $value): bool
    {
        return in_array($value, [self::APPROVED, self::LOCKED, self::ARCHIVED], true);
    }

    /**
     * May the period be cancelled?
     *
     * Only while it holds nothing. A period with statements behind it is a
     * financial record, and cancelling it would orphan them.
     */
    public static function cancellableWhenEmpty(?string $value): bool
    {
        return in_array($value, [self::DRAFT, self::OPEN, self::READY_FOR_REVIEW], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::OPEN => 'Open',
            self::CALCULATING => 'Calculating',
            self::READY_FOR_REVIEW => 'Ready for review',
            self::APPROVED => 'Approved',
            self::LOCKED => 'Locked',
            self::CANCELLED => 'Cancelled',
            self::ARCHIVED => 'Archived',
        ];
    }
}
