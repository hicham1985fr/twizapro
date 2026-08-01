<?php
/**
 * TWIZA Solidarity — the lifecycle of one quality inspection.
 *
 * An inspection belongs to a receiving line, not to a shipment: quality is
 * decided per product per arrival, and one line failing must not condemn the
 * rest of the load.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

final class InspectionStatus
{
    /** Recorded as needed, not started. */
    public const PENDING = 'pending';

    /** Being carried out. */
    public const IN_PROGRESS = 'in_progress';

    /** Decided. Required before the receipt may be committed. */
    public const COMPLETED = 'completed';

    /** Abandoned. The line cannot be committed on this inspection. */
    public const CANCELLED = 'cancelled';

    /** @return string[] */
    public static function all(): array
    {
        return [self::PENDING, self::IN_PROGRESS, self::COMPLETED, self::CANCELLED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::PENDING;
    }

    /** @return array<string, string[]> */
    public static function transitions(): array
    {
        return [
            self::PENDING => [self::IN_PROGRESS, self::CANCELLED],
            self::IN_PROGRESS => [self::COMPLETED, self::CANCELLED],
            self::COMPLETED => [],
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

    public static function isComplete(?string $status): bool
    {
        return $status === self::COMPLETED;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::PENDING => 'Pending',
            self::IN_PROGRESS => 'In progress',
            self::COMPLETED => 'Completed',
            self::CANCELLED => 'Cancelled',
        ];
    }
}
