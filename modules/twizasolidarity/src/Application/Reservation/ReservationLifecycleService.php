<?php
/**
 * TWIZA Solidarity — confirming, releasing and expiring a reservation.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CONFIRMED IS NOT CONSUMED.                                             │
 * │                                                                         │
 * │  Confirming says: an order exists and owns this claim. The stock is     │
 * │  still on the shelf, still counted by the ledger, and still held back   │
 * │  from everybody else. It leaves when a `sale_out` movement is posted,   │
 * │  and that is P10 (ADR-118, ADR-124).                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NOTHING HERE WRITES A MOVEMENT. Releasing does not put stock back, because
 * nothing took it out; it stops a claim counting. Expiring is the same, done
 * by the clock instead of by a caller.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reservation;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Reservation\ReleaseReason;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Domain\Reservation\ReservationTtlPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\OrderContextRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReservationRepository;

final class ReservationLifecycleService
{
    /** @var ReservationRepository */
    private $reservations;

    /** @var OrderContextRepository */
    private $orderContexts;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?OrderContextRepository $orderContexts = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->reservations = $reservations ?: new ReservationRepository();
        $this->orderContexts = $orderContexts ?: new OrderContextRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * An order now owns this reservation.
     *
     * Called after `OrderContext` has been attached, so there is a real order
     * to point at. Never before: confirming against an order that does not
     * exist yet would leave a confirmed claim with nothing behind it if
     * creation then failed (ADR-121).
     *
     * @return array<string, mixed>
     */
    public function confirm(int $idCartContext, int $idOrderContext): array
    {
        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $reservation = $this->reservations->findHoldingForContext($idCartContext, $now, true);

            if ($reservation === null) {
                $this->db->execute('ROLLBACK');

                /* No live reservation. On a contract-required path that is a
                   real finding; on legacy traffic it is simply normal, and
                   the caller decides which it is looking at. */
                return self::outcome(false, 'no_reservation', 'No live reservation for that context.');
            }

            $id = (int) $reservation['id_ts_stock_reservation'];
            $status = (string) $reservation['reservation_status'];

            /* Replay: the same order confirming the same reservation again. */
            if ($status === ReservationStatus::CONFIRMED) {
                $bound = (int) ($reservation['id_ts_order_context'] ?? 0);
                $this->db->execute('ROLLBACK');

                if ($bound === $idOrderContext) {
                    return self::outcome(true, 'already_confirmed', 'Already confirmed.', $id);
                }

                /* A DIFFERENT order. Refused: one reservation, one order, or
                   the same stock is promised twice. */
                return self::outcome(false, 'order_context_conflict',
                    'That reservation is already confirmed against order context ' . $bound . '.', $id);
            }

            if ($status !== ReservationStatus::ACTIVE) {
                $this->db->execute('ROLLBACK');

                return self::outcome(false, 'not_active',
                    'The reservation is ' . $status . ' and cannot be confirmed.', $id);
            }

            /* Expiry is checked HERE too, not only by the query that found it:
               a reservation that lapsed between the two would otherwise be
               confirmed after it had stopped holding anything. */
            if (ReservationTtlPolicy::hasExpired((string) $reservation['expires_at'], $now)) {
                $this->db->execute('ROLLBACK');

                return self::outcome(false, 'expired',
                    'The reservation expired at ' . (string) $reservation['expires_at'] . '.', $id);
            }

            $ok = $this->reservations->transition($id, ReservationStatus::ACTIVE, ReservationStatus::CONFIRMED, [
                'id_ts_order_context' => $idOrderContext,
                'confirmed_at' => $now,
                'updated_at' => $now,
            ]);

            if (!$ok) {
                $this->db->execute('ROLLBACK');

                return self::outcome(false, 'transition_refused', 'The reservation could not be confirmed.', $id);
            }

            $this->db->execute('COMMIT');

            return self::outcome(true, 'confirmed', 'Confirmed.', $id);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            /* An order exists by now. Nothing here may endanger it (ADR-106). */
            return self::outcome(false, 'unexpected_error',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Give the stock back — that is, stop this claim counting.
     *
     * Idempotent: releasing an already-released reservation reports
     * `already_released` and does not rewrite the first reason. The first
     * reason is what actually happened; a second call is a repeat, and
     * letting it overwrite would lose the only record of why (ADR-124).
     *
     * @return array<string, mixed>
     */
    public function release(int $idReservation, string $reason): array
    {
        if (!ReleaseReason::isValid($reason)) {
            return self::outcome(false, 'invalid_reason', 'That release reason is not declared.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $reservation = $this->reservations->findForUpdate($idReservation);

            if ($reservation === null) {
                $this->db->execute('ROLLBACK');

                return self::outcome(false, 'not_found', 'No such reservation.');
            }

            $status = (string) $reservation['reservation_status'];

            if ($status === ReservationStatus::RELEASED || $status === ReservationStatus::EXPIRED) {
                $this->db->execute('ROLLBACK');

                return self::outcome(true, 'already_released',
                    'Already released as ' . (string) $reservation['release_reason'] . '.', $idReservation);
            }

            /* A CONFIRMED reservation belongs to a real order. Releasing it
               would take back stock the customer has been told is theirs, and
               that is an order-cancellation workflow — which P9 does not have
               and must not improvise (ADR-124). */
            if ($status === ReservationStatus::CONFIRMED) {
                $this->db->execute('ROLLBACK');

                return self::outcome(false, 'confirmed_release_blocked',
                    'A confirmed reservation belongs to an order; releasing it needs an order cancellation workflow.',
                    $idReservation);
            }

            $ok = $this->reservations->transition($idReservation, $status, ReservationStatus::RELEASED, [
                'released_at' => $now,
                'release_reason' => $reason,
                'updated_at' => $now,
            ]);

            if (!$ok) {
                $this->db->execute('ROLLBACK');

                return self::outcome(false, 'transition_refused',
                    'A ' . $status . ' reservation cannot be released.', $idReservation);
            }

            $this->db->execute('COMMIT');

            /* The allocations are KEPT. They are the record of what was held
               for whom, and deleting them would answer no future question
               (ADR-125). The status is what stops them counting. */
            return self::outcome(true, 'released', 'Released as ' . $reason . '.', $idReservation);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::outcome(false, 'unexpected_error',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Release whatever this context is holding, because the order failed.
     *
     * The point of P9.12: when a failure is KNOWN, the stock goes back now
     * rather than in ten minutes. Waiting for the TTL means the last jar is
     * sterilised for a failure we already knew about (ADR-121).
     *
     * @return array<string, mixed>
     */
    public function releaseForContext(int $idCartContext, string $reason): array
    {
        $reservation = $this->reservations->findHoldingForContext($idCartContext, $this->clock->now());

        if ($reservation === null) {
            return self::outcome(true, 'nothing_to_release', 'That context holds no reservation.');
        }

        return $this->release((int) $reservation['id_ts_stock_reservation'], $reason);
    }

    /**
     * Mark past-due reservations expired.
     *
     * REPORTING ONLY. Correctness never depended on it: every query already
     * treats a past-due holding reservation as holding nothing (ADR-123).
     * What this buys is a status column that agrees with the arithmetic, so
     * the Back Office and the diagnostics do not tell two stories.
     *
     * Idempotent, and creates no movement.
     *
     * @return array<string, mixed>
     */
    public function expireOverdue(int $limit = 500): array
    {
        $now = $this->clock->now();
        $updated = $this->reservations->expireOverdue($now, $limit);

        return [
            'expired' => $updated,
            'evaluated_at' => $now,
            'movement_created' => false,
            'ledger_changed' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function outcome(bool $ok, string $code, string $message, int $idReservation = 0): array
    {
        return [
            'ok' => $ok,
            'code' => $code,
            'message' => $message,
            'id_ts_stock_reservation' => $idReservation,
            'movement_created' => false,
            'ledger_changed' => false,
        ];
    }
}
