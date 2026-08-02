<?php
/**
 * TWIZA Solidarity — the life of one stock reservation.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `consumed` IS NOT P9's TO SET.                                         │
 * │                                                                         │
 * │  It is declared here so the vocabulary is stable, and P9 never writes   │
 * │  it. A reservation becomes consumed when stock actually LEAVES the      │
 * │  ledger — a `sale_out` movement — and that is P10. Setting it earlier   │
 * │  would say goods had left when they are still on the shelf (ADR-118).   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `confirmed` is the furthest P9 goes: an order exists and this reservation
 * belongs to it. That is a claim about bookkeeping, not about stock.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reservation;

final class ReservationStatus
{
    /** Created, nothing allocated yet. */
    public const PENDING = 'pending';

    /** Allocated and holding quantity back from anyone else. */
    public const ACTIVE = 'active';

    /** An order exists and owns this reservation. Still holding. */
    public const CONFIRMED = 'confirmed';

    /** Stock has left the ledger. P10 ONLY — P9 never writes this. */
    public const CONSUMED = 'consumed';

    /** Its moment passed. Holds nothing. */
    public const EXPIRED = 'expired';

    /** Given back deliberately. Holds nothing. */
    public const RELEASED = 'released';

    /** Abandoned before it could be used. */
    public const CANCELLED = 'cancelled';

    /** Something went wrong and the reservation records it. */
    public const FAILED = 'failed';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::PENDING, self::ACTIVE, self::CONFIRMED, self::CONSUMED,
            self::EXPIRED, self::RELEASED, self::CANCELLED, self::FAILED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * The statuses that HOLD STOCK BACK from everybody else.
     *
     * This list is the single most consequential thing in the file: anything
     * on it reduces what another customer may reserve, and anything missing
     * from it silently frees stock somebody is still counting on (ADR-119).
     *
     * `pending` is NOT here. A reservation with no allocations holds nothing,
     * and treating it as a hold would sterilise stock on the strength of an
     * unfinished write.
     *
     * @return string[]
     */
    public static function holding(): array
    {
        return [self::ACTIVE, self::CONFIRMED];
    }

    public static function isHolding(?string $value): bool
    {
        return $value !== null && in_array($value, self::holding(), true);
    }

    /** Nothing further may happen. @return string[] */
    public static function terminal(): array
    {
        return [self::CONSUMED, self::EXPIRED, self::RELEASED, self::CANCELLED, self::FAILED];
    }

    public static function isTerminal(?string $value): bool
    {
        return $value !== null && in_array($value, self::terminal(), true);
    }

    /**
     * May this status become that one?
     *
     * Written as a map, because what is ABSENT is the point: nothing returns
     * to `active`, and `confirmed` cannot be released without an order
     * cancellation workflow P9 does not have (ADR-124).
     *
     * @return string[]
     */
    public static function allowedFrom(string $status): array
    {
        $map = [
            self::PENDING => [self::ACTIVE, self::FAILED, self::CANCELLED, self::EXPIRED],
            self::ACTIVE => [self::CONFIRMED, self::EXPIRED, self::RELEASED, self::CANCELLED, self::FAILED],
            /* RELEASED was absent here through P9-P12, with the note that
               releasing a confirmed reservation means cancelling a customer's
               order, and that is a workflow rather than a status change.

               P13 IS that workflow, so the edge exists now — and the two
               guards that made the absence meaningful are both still in place:

               `ReservationLifecycleService::release()` refuses a confirmed
               reservation outright and always will (ADR-124). The only code
               that takes this edge is `CancellationExecutionService`, which
               checks an APPROVED cancellation case first and releases with the
               typed reason `cancellation_approved` — a reason nothing else in
               the module uses (ADR-173).

               A state machine that forbade it would have forced P13 to write
               the UPDATE by hand, which is worse: the locking and the
               `AND status = from` guard live in the repository transition. */
            self::CONFIRMED => [self::CONSUMED, self::FAILED, self::RELEASED],
            /* All terminal, all deliberately empty. */
            self::CONSUMED => [],
            self::EXPIRED => [],
            self::RELEASED => [],
            self::CANCELLED => [],
            self::FAILED => [],
        ];

        return $map[$status] ?? [];
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::allowedFrom($from), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::PENDING => 'Pending',
            self::ACTIVE => 'Active (holding stock)',
            self::CONFIRMED => 'Confirmed (order placed, still holding)',
            self::CONSUMED => 'Consumed (stock has left — P10)',
            self::EXPIRED => 'Expired',
            self::RELEASED => 'Released',
            self::CANCELLED => 'Cancelled',
            self::FAILED => 'Failed',
        ];
    }
}
