<?php
/**
 * TWIZA Solidarity — where one order line is in its life.
 *
 * Deliberately a SEPARATE vocabulary from the fulfillment's own status, even
 * though P10's one-line contract keeps them in step. The day a fulfillment
 * has three lines and one of them cannot be served, "the fulfillment is
 * ready" and "this line is ready" stop being the same sentence, and a shared
 * enum would have to be split under pressure (ADR-134).
 *
 * `partially_consumed` is declared and NEVER written by P10, for the same
 * reason as `partially_completed`: all-or-nothing consumption cannot produce
 * it, and a status the code cannot reach is safer than one it reaches by
 * accident.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Fulfillment;

final class FulfillmentItemStatus
{
    public const PLANNED = 'planned';
    public const PREPARING = 'preparing';
    public const READY = 'ready';

    /** Reserved for a later multi-part workflow. Never written by P10. */
    public const PARTIALLY_CONSUMED = 'partially_consumed';

    /** Every allocated unit has a `sale_out` behind it. Terminal. */
    public const CONSUMED = 'consumed';

    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::PLANNED, self::PREPARING, self::READY,
            self::PARTIALLY_CONSUMED, self::CONSUMED, self::FAILED, self::CANCELLED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return string[] */
    public static function writableInP10(): array
    {
        return [self::PLANNED, self::PREPARING, self::READY, self::CONSUMED, self::FAILED, self::CANCELLED];
    }

    /** @return array<string, string[]> */
    public static function transitions(): array
    {
        return [
            self::PLANNED => [self::PREPARING, self::READY, self::CONSUMED, self::FAILED, self::CANCELLED],
            self::PREPARING => [self::READY, self::CONSUMED, self::FAILED, self::CANCELLED],
            self::READY => [self::CONSUMED, self::FAILED],
            self::PARTIALLY_CONSUMED => [self::CONSUMED, self::FAILED],
            self::CONSUMED => [],
            self::FAILED => [self::PLANNED, self::PREPARING, self::READY, self::CONSUMED, self::CANCELLED],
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

    public static function isTerminal(?string $value): bool
    {
        return self::isValid($value) && (self::transitions()[$value] ?? []) === [];
    }

    /** The item status that corresponds to a fulfillment status, one line at a time. */
    public static function forFulfillmentStatus(?string $status): ?string
    {
        $map = [
            FulfillmentStatus::PLANNED => self::PLANNED,
            FulfillmentStatus::PREPARING => self::PREPARING,
            FulfillmentStatus::READY => self::READY,
            FulfillmentStatus::COMPLETED => self::CONSUMED,
            FulfillmentStatus::FAILED => self::FAILED,
            FulfillmentStatus::CANCELLED => self::CANCELLED,
        ];

        return $status === null ? null : ($map[$status] ?? null);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::PLANNED => 'Planned',
            self::PREPARING => 'Preparing',
            self::READY => 'Ready',
            self::PARTIALLY_CONSUMED => 'Partially consumed',
            self::CONSUMED => 'Consumed',
            self::FAILED => 'Failed',
            self::CANCELLED => 'Cancelled',
        ];
    }
}
