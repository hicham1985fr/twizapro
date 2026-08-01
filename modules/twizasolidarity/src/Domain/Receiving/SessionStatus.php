<?php
/**
 * TWIZA Solidarity — the lifecycle of a receiving session.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A COUNT IS NOT STOCK EITHER.                                           │
 * │                                                                         │
 * │  Everything before `committed` is a statement about what someone saw on  │
 * │  the dock. The ledger learns nothing until the commit, and then it       │
 * │  learns it all at once (ADR-074).                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

final class SessionStatus
{
    /** Opened, nothing counted yet. */
    public const DRAFT = 'draft';

    /** Quantities are being recorded. */
    public const COUNTING = 'counting';

    /** Counting is done; quality is being assessed. */
    public const INSPECTION = 'inspection';

    /** Inspected and consistent. Awaiting the commit decision. */
    public const READY_TO_COMMIT = 'ready_to_commit';

    /** Posted to the ledger. Immutable from here on. */
    public const COMMITTED = 'committed';

    /** Abandoned before commit. Nothing was posted. */
    public const CANCELLED = 'cancelled';

    /** A commit was attempted and did not complete. Nothing was posted. */
    public const FAILED = 'failed';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::COUNTING, self::INSPECTION, self::READY_TO_COMMIT,
            self::COMMITTED, self::CANCELLED, self::FAILED,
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
     * `failed` returns to `ready_to_commit`, not to `draft`: the count and the
     * inspection are still valid, and re-doing them would invite someone to
     * change the numbers to make the commit succeed.
     *
     * `committed` leads nowhere. That is the point of it.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::COUNTING, self::CANCELLED],
            self::COUNTING => [self::INSPECTION, self::CANCELLED],
            self::INSPECTION => [self::COUNTING, self::READY_TO_COMMIT, self::CANCELLED],
            self::READY_TO_COMMIT => [self::COMMITTED, self::INSPECTION, self::FAILED, self::CANCELLED],
            self::FAILED => [self::READY_TO_COMMIT, self::CANCELLED],
            self::COMMITTED => [],
            self::CANCELLED => [],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /** Is this session still occupying its shipment? */
    public static function isActive(?string $status): bool
    {
        return in_array($status, [
            self::DRAFT, self::COUNTING, self::INSPECTION, self::READY_TO_COMMIT, self::FAILED,
        ], true);
    }

    /** May its lines, inspections and findings still be written? */
    public static function isEditable(?string $status): bool
    {
        return in_array($status, [self::DRAFT, self::COUNTING, self::INSPECTION, self::FAILED], true);
    }

    public static function isCommitted(?string $status): bool
    {
        return $status === self::COMMITTED;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::COUNTING => 'Counting',
            self::INSPECTION => 'Inspection',
            self::READY_TO_COMMIT => 'Ready to commit',
            self::COMMITTED => 'Committed',
            self::CANCELLED => 'Cancelled',
            self::FAILED => 'Failed',
        ];
    }
}
