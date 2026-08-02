<?php
/**
 * TWIZA Solidarity — carrying out an approved cancellation, before goods left.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS THE ONLY WAY A CONFIRMED RESERVATION IS EVER RELEASED.         │
 * │                                                                         │
 * │  P9 refuses it flatly, and says why in ADR-124: a confirmed reservation │
 * │  belongs to a real order, and releasing it takes back stock a customer  │
 * │  has been told is theirs. That refusal is untouched. What P13 adds is a │
 * │  route THROUGH an approved cancellation case, with an employee's name   │
 * │  on it (ADR-173).                                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AFTER `sale_out` this service refuses outright. Goods that have left are not
 * released by changing a status; they come back physically or they do not come
 * back at all, and either way the answer is a return record or an explicit
 * loss decision — never a quiet status change (ADR-177).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reversal;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\Reservation\ReleaseReason;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Domain\Reversal\CancellationType;
use Twiza\Solidarity\Domain\Reversal\CaseStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\FulfillmentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReservationRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalRepository;

final class CancellationExecutionService
{
    /** @var ReversalRepository */
    private $repository;

    /** @var ReservationRepository */
    private $reservations;

    /** @var FulfillmentRepository */
    private $fulfillments;

    /** @var CancellationCaseService */
    private $cases;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReversalRepository $repository = null,
        ?ReservationRepository $reservations = null,
        ?FulfillmentRepository $fulfillments = null,
        ?CancellationCaseService $cases = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReversalRepository();
        $this->reservations = $reservations ?: new ReservationRepository();
        $this->fulfillments = $fulfillments ?: new FulfillmentRepository();
        $this->cases = $cases ?: new CancellationCaseService();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Execute an approved pre-consumption cancellation.
     *
     * Cancels the fulfillment if nothing has been consumed, releases the
     * reservation with the typed P13 reason, and KEEPS the allocations — they
     * are the record of what was held for whom, and deleting them would answer
     * no future question (ADR-125).
     *
     * NO STOCK MOVEMENT. Nothing left, so nothing comes back.
     *
     * @return array<string, mixed>
     */
    public function executePreConsumption(int $idCase, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'An execution must name the employee who ran it.');
        }

        $now = $this->clock->now();
        $movementsBefore = $this->movementCount();

        $this->db->execute('START TRANSACTION');

        try {
            $case = $this->repository->findCaseForUpdate($idCase);

            if ($case === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('case_missing', 'No such cancellation case.');
            }

            if (!CaseStatus::acceptsExecution((string) $case['case_status'])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('case_not_approved',
                    'A ' . (string) $case['case_status'] . ' case cannot be executed.', $idCase);
            }

            $type = (string) $case['cancellation_type'];

            if (CancellationType::isPostConsumption($type)) {
                $this->db->execute('ROLLBACK');

                /* The important refusal in this file. */
                return self::refuse('post_consumption_needs_return',
                    'Goods have already left on a ' . $type . ' case. They come back through a '
                    . 'customer return, or they do not come back — a status change is neither.',
                    $idCase);
            }

            $idFulfillment = (int) $case['id_ts_order_fulfillment'];
            $idReservation = (int) $case['id_ts_stock_reservation'];
            $cancelledFulfillment = false;
            $releasedReservation = false;

            if ($idFulfillment > 0) {
                $fulfillment = $this->fulfillments->findForUpdate($idFulfillment);

                if ($fulfillment === null) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('fulfillment_missing', 'That case names a fulfillment that is gone.', $idCase);
                }

                $consumed = $this->consumedQuantity($idFulfillment);

                if ($consumed > 0) {
                    $this->db->execute('ROLLBACK');

                    /* The case says pre-consumption; the ledger says otherwise.
                       The ledger wins — it is the record of what physically
                       happened. */
                    return array_merge(
                        self::refuse('already_consumed', sprintf(
                            '%d unit(s) have already left on that fulfillment. This is not a '
                            . 'pre-consumption cancellation.', $consumed), $idCase),
                        ['consumed_quantity' => $consumed]
                    );
                }

                $status = (string) $fulfillment['fulfillment_status'];

                if ($status !== FulfillmentStatus::CANCELLED) {
                    if (!$this->fulfillments->transition($idFulfillment, $status,
                        FulfillmentStatus::CANCELLED, [
                            'failure_code' => 'cancellation_approved',
                            'updated_at' => $now,
                        ])) {
                        $this->db->execute('ROLLBACK');

                        return self::refuse('fulfillment_not_cancellable',
                            'A ' . $status . ' fulfillment cannot be cancelled.', $idCase);
                    }

                    $cancelledFulfillment = true;
                }

                if ($idReservation <= 0) {
                    $idReservation = (int) $fulfillment['id_ts_stock_reservation'];
                }
            }

            if ($idReservation > 0) {
                $reservation = $this->reservations->findForUpdate($idReservation);

                if ($reservation === null) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('reservation_missing', 'That case names a reservation that is gone.', $idCase);
                }

                $status = (string) $reservation['reservation_status'];

                if ($status === ReservationStatus::CONSUMED) {
                    $this->db->execute('ROLLBACK');

                    /* A consumed reservation is NEVER moved back to confirmed
                       or released. It stays consumed, and the return records
                       describe what happened afterwards (ADR-172). */
                    return self::refuse('reservation_consumed',
                        'That reservation was consumed. It stays consumed; a return describes what came back.',
                        $idCase);
                }

                if ($status !== ReservationStatus::RELEASED && $status !== ReservationStatus::EXPIRED) {
                    if (!$this->reservations->transition($idReservation, $status,
                        ReservationStatus::RELEASED, [
                            'released_at' => $now,
                            /* The typed P13 reason. This is the only place it
                               is used, and the only route past ADR-124. */
                            'release_reason' => ReleaseReason::CANCELLATION_APPROVED,
                            'updated_at' => $now,
                        ])) {
                        $this->db->execute('ROLLBACK');

                        return self::refuse('reservation_not_releasable',
                            'A ' . $status . ' reservation cannot be released.', $idCase);
                    }

                    $releasedReservation = true;
                }
            }

            $this->db->execute('COMMIT');

            $this->cases->resolve($idCase, 'released_without_movement');

            $movementsAfter = $this->movementCount();

            return array_merge(
                self::accept('executed', 'Cancellation executed. No stock moved.', $idCase),
                [
                    'fulfillment_cancelled' => $cancelledFulfillment,
                    'reservation_released' => $releasedReservation,
                    'release_reason' => ReleaseReason::CANCELLATION_APPROVED,
                    /* Proof rather than assertion. */
                    'movements_before' => $movementsBefore,
                    'movements_after' => $movementsAfter,
                    'allocations_kept' => true,
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');
            $this->cases->fail($idCase, 'execution_exception');

            return self::refuse('execution_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160), $idCase);
        }
    }

    /**
     * Units already consumed on a fulfillment, read from the LEDGER.
     *
     * Not from `consumed_quantity`, which is a derived column somebody could
     * have got wrong. The movements are the record.
     */
    private function consumedQuantity(int $idFulfillment): int
    {
        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(ABS(m.`quantity_delta`)), 0)
             FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
             JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
                 ON fa.`id_ts_fulfillment_allocation` = m.`reference_line_id`
             JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
                 ON fi.`id_ts_fulfillment_item` = fa.`id_ts_fulfillment_item`
             WHERE m.`movement_type` = "sale_out"
               AND m.`reference_type` = "fulfillment"
               AND fi.`id_ts_order_fulfillment` = ' . (int) $idFulfillment
        );
    }

    private function movementCount(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_movement`');
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_cancellation_case' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            'ledger_changed' => false, 'stock_created' => 0,
            'money_moved' => false, 'refund_executed' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_cancellation_case' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            'ledger_changed' => false, 'stock_created' => 0,
            'money_moved' => false, 'refund_executed' => false,
        ];
    }
}
