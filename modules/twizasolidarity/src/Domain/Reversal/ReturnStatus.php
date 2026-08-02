<?php
/**
 * TWIZA Solidarity — the life of a physical customer return.
 *
 * `received` is not `committed`. Goods arriving is a fact; goods becoming
 * stock is a decision that comes after an inspection (ADR-175).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reversal;

final class ReturnStatus
{
    public const EXPECTED = 'expected';
    public const RECEIVED = 'received';
    public const INSPECTION = 'inspection';
    public const READY_TO_COMMIT = 'ready_to_commit';
    public const COMMITTED = 'committed';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';
    public const FAILED = 'failed';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::EXPECTED, self::RECEIVED, self::INSPECTION, self::READY_TO_COMMIT,
            self::COMMITTED, self::REJECTED, self::CANCELLED, self::FAILED,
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
            self::EXPECTED => [self::RECEIVED, self::CANCELLED],
            self::RECEIVED => [self::INSPECTION, self::REJECTED, self::CANCELLED],
            self::INSPECTION => [self::READY_TO_COMMIT, self::REJECTED, self::FAILED],
            self::READY_TO_COMMIT => [self::COMMITTED, self::FAILED],
            /* A failed commit may be retried: the inspection still stands. */
            self::FAILED => [self::READY_TO_COMMIT, self::CANCELLED],
            self::COMMITTED => [],
            self::REJECTED => [],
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

    /** May the dispositions still be edited? */
    public static function isMutable(?string $value): bool
    {
        return in_array($value, [self::EXPECTED, self::RECEIVED, self::INSPECTION], true);
    }

    /** May stock be committed from this return? */
    public static function acceptsCommit(?string $value): bool
    {
        return $value === self::READY_TO_COMMIT || $value === self::FAILED;
    }

    public static function isCommitted(?string $value): bool
    {
        return $value === self::COMMITTED;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::EXPECTED => 'Expected',
            self::RECEIVED => 'Received',
            self::INSPECTION => 'Under inspection',
            self::READY_TO_COMMIT => 'Ready to commit',
            self::COMMITTED => 'Committed to stock',
            self::REJECTED => 'Rejected',
            self::CANCELLED => 'Cancelled',
            self::FAILED => 'Failed',
        ];
    }
}
