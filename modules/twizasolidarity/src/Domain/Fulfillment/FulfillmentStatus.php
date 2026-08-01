<?php
/**
 * TWIZA Solidarity — where a fulfillment is in its life.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `completed` IS TERMINAL AND MEANS THE STOCK IS GONE.                   │
 * │                                                                         │
 * │  There is no way back to `preparing`. A completed fulfillment has       │
 * │  `sale_out` movements behind it, and a status that could walk backwards │
 * │  would let a screen say "still preparing" about goods that are already  │
 * │  in a customer's bag (ADR-132).                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `partially_completed` is DECLARED BUT NEVER WRITTEN by P10. The one-line
 * quickorder contract consumes all or nothing, and a status the code cannot
 * produce is safer than one it produces by accident. It is named here so a
 * later multi-part workflow inherits the vocabulary instead of inventing a
 * colliding string (ADR-134).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Fulfillment;

final class FulfillmentStatus
{
    /** Created but not yet bound to its allocations. */
    public const DRAFT = 'draft';

    /** Bound to a confirmed reservation and its allocations. No movement. */
    public const PLANNED = 'planned';

    /** Somebody is assembling it. Still no movement. */
    public const PREPARING = 'preparing';

    /** Assembled and waiting. STILL NO MOVEMENT — ready is not consumed. */
    public const READY = 'ready';

    /** Reserved for a later approved multi-part workflow. Never written by P10. */
    public const PARTIALLY_COMPLETED = 'partially_completed';

    /** The goods left custody and the ledger says so. Terminal. */
    public const COMPLETED = 'completed';

    /** An attempt was refused or rolled back. Nothing was consumed. */
    public const FAILED = 'failed';

    /** Abandoned before any movement. Terminal, and destroys nothing. */
    public const CANCELLED = 'cancelled';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::PLANNED, self::PREPARING, self::READY,
            self::PARTIALLY_COMPLETED, self::COMPLETED, self::FAILED, self::CANCELLED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Statuses P10 is allowed to write.
     *
     * The difference between this and `all()` is the whole point of declaring
     * `partially_completed` — the vocabulary is wider than the behaviour, and
     * a test asserts the gap stays deliberate.
     *
     * @return string[]
     */
    public static function writableInP10(): array
    {
        return [
            self::DRAFT, self::PLANNED, self::PREPARING, self::READY,
            self::COMPLETED, self::FAILED, self::CANCELLED,
        ];
    }

    /**
     * Allowed transitions.
     *
     * Terminal states have EMPTY successor lists rather than being omitted:
     * an absent key and an empty list read the same to the code, but only one
     * of them says out loud that the end is the end.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::PLANNED, self::CANCELLED, self::FAILED],
            /* `planned -> completed` exists for the immediate counter sale
               only, and the service checks the type before taking it. */
            self::PLANNED => [self::PREPARING, self::READY, self::COMPLETED, self::FAILED, self::CANCELLED],
            self::PREPARING => [self::READY, self::COMPLETED, self::FAILED, self::CANCELLED],
            /* `ready -> cancelled` is absent deliberately: goods assembled for
               a customer are cancelled through the order, not the shelf. */
            self::READY => [self::COMPLETED, self::FAILED],
            self::PARTIALLY_COMPLETED => [self::COMPLETED, self::FAILED],
            self::COMPLETED => [],
            self::FAILED => [self::PLANNED, self::PREPARING, self::READY, self::COMPLETED, self::CANCELLED],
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

    /** Terminal: nothing follows it. */
    public static function isTerminal(?string $value): bool
    {
        return self::isValid($value) && (self::transitions()[$value] ?? []) === [];
    }

    /** Has stock left the shelf under this status? */
    public static function hasConsumed(?string $value): bool
    {
        return $value === self::COMPLETED || $value === self::PARTIALLY_COMPLETED;
    }

    /**
     * May a consumption operation be attempted from here?
     *
     * `failed` is included on purpose: a failed attempt consumed nothing, so
     * retrying is safe and is the whole point of typing the failure rather
     * than throwing the plan away (ADR-133).
     */
    public static function acceptsConsumption(?string $value): bool
    {
        return in_array($value, [self::PLANNED, self::PREPARING, self::READY, self::FAILED], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::PLANNED => 'Planned',
            self::PREPARING => 'Preparing',
            self::READY => 'Ready',
            self::PARTIALLY_COMPLETED => 'Partially completed',
            self::COMPLETED => 'Completed',
            self::FAILED => 'Failed',
            self::CANCELLED => 'Cancelled',
        ];
    }
}
