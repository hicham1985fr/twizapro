<?php
/**
 * TWIZA Solidarity — the moment stock actually leaves.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ALL OF IT, OR NONE OF IT.                                              │
 * │                                                                         │
 * │  An order allocated across three batches posts three `sale_out`         │
 * │  movements inside ONE transaction. If the third fails, the first two    │
 * │  are rolled back and the ledger is exactly as it was. There is no path  │
 * │  that leaves an order half-consumed, because half-consumed is a state   │
 * │  nobody can act on: the customer has nothing, the shelf is short, and   │
 * │  no record says which (ADR-133).                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The reservation becomes `consumed` in the SAME transaction as the last
 * movement. Splitting them would mean a window in which the stock has gone
 * from the ledger and the reservation still holds it back — the double
 * subtraction P10.11 exists to prevent (ADR-134).
 *
 * MySQL has no nested transactions: this method owns the transaction and the
 * locks, and writes movements through `postSaleWithinTransaction`, which
 * opens neither. That is why the generic `post()` refuses `sale_out` outright.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Fulfillment;

use Twiza\Solidarity\Application\Stock\StockLedgerService;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Fulfillment\ConsumptionTransition;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentFailure;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentItemStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentType;
use Twiza\Solidarity\Domain\Fulfillment\SaleOutPolicy;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Domain\Stock\BatchStatus;
use Twiza\Solidarity\Infrastructure\Persistence\FulfillmentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReservationRepository;
use Twiza\Solidarity\Infrastructure\Persistence\StockRepository;

final class FulfillmentConsumptionService
{
    /** @var FulfillmentRepository */
    private $fulfillments;

    /** @var ReservationRepository */
    private $reservations;

    /** @var StockRepository */
    private $stock;

    /** @var StockLedgerService */
    private $ledger;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?FulfillmentRepository $fulfillments = null,
        ?ReservationRepository $reservations = null,
        ?StockRepository $stock = null,
        ?StockLedgerService $ledger = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->fulfillments = $fulfillments ?: new FulfillmentRepository();
        $this->reservations = $reservations ?: new ReservationRepository();
        $this->stock = $stock ?: new StockRepository();
        $this->ledger = $ledger ?: new StockLedgerService();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Consume a fulfillment: post its `sale_out` movements and close it.
     *
     * @param string $transition handover, pickup or dispatch
     *
     * @return array<string, mixed>
     */
    public function consume(
        int $idFulfillment,
        string $transition,
        string $actorType,
        ?int $actorId,
        ?string $note = null
    ): array {
        if (!ConsumptionTransition::isValid($transition)) {
            return self::refuse(FulfillmentFailure::OPERATION_CONFLICT, 'That transition is not declared.');
        }

        /* An actor is REQUIRED and may not be `system`. Every one of these
           transitions is a person asserting a physical fact — that goods left
           the building — and no unattended process is in a position to
           assert it (the P5.5 opening-balance rule, ADR-131). */
        if ($actorType !== 'employee' || $actorId === null || $actorId <= 0) {
            return self::refuse(FulfillmentFailure::OPERATION_CONFLICT,
                'A consumption must be recorded by an employee actor.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            /* 1. The fulfillment. */
            $fulfillment = $this->fulfillments->findForUpdate($idFulfillment);

            if ($fulfillment === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::ALLOCATION_MISSING, 'No such fulfillment.');
            }

            $status = (string) $fulfillment['fulfillment_status'];

            /* Replay of a completed operation. Reported as success and does
               NOT post again: the movements already exist and the unique
               index would refuse them anyway, but refusing loudly here means
               a retry loop does not read a conflict as a new failure. */
            if ($status === FulfillmentStatus::COMPLETED) {
                $this->db->execute('ROLLBACK');

                return self::accept('already_completed', 'Already completed.', $idFulfillment, 0, 0);
            }

            if (!FulfillmentStatus::acceptsConsumption($status)) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::OPERATION_CONFLICT,
                    'A ' . $status . ' fulfillment cannot be consumed.');
            }

            /* The transition must be the one this type ends with. A pickup
               confirmed against a home-delivery plan would record that a
               customer collected goods that were prepared to be sent. */
            $expected = FulfillmentType::completingTransition((string) $fulfillment['fulfillment_type']);

            if ($expected !== $transition) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::OPERATION_CONFLICT, sprintf(
                    'A %s fulfillment is completed by %s, not by %s.',
                    (string) $fulfillment['fulfillment_type'], (string) $expected, $transition
                ));
            }

            /* 2. The reservation, and it must still be confirmed. */
            $idReservation = (int) $fulfillment['id_ts_stock_reservation'];
            $reservation = $this->reservations->findForUpdate($idReservation);

            if ($reservation === null) {
                $this->db->execute('ROLLBACK');

                return $this->fail($idFulfillment, FulfillmentFailure::RESERVATION_MISSING,
                    'The reservation has disappeared.', $now, $status);
            }

            $reservationStatus = (string) $reservation['reservation_status'];

            if ($reservationStatus === ReservationStatus::CONSUMED) {
                $this->db->execute('ROLLBACK');

                return $this->fail($idFulfillment, FulfillmentFailure::RESERVATION_ALREADY_CONSUMED,
                    'That reservation was already consumed.', $now, $status);
            }

            if ($reservationStatus !== ReservationStatus::CONFIRMED) {
                $this->db->execute('ROLLBACK');

                return $this->fail($idFulfillment, FulfillmentFailure::RESERVATION_NOT_CONFIRMED,
                    'The reservation is ' . $reservationStatus . '.', $now, $status);
            }

            /* 3. Items and allocations, locked ascending. */
            $items = $this->fulfillments->itemsFor($idFulfillment, true);
            $allocations = $this->fulfillments->allocationsFor($idFulfillment, true);

            if ($items === [] || $allocations === []) {
                $this->db->execute('ROLLBACK');

                return $this->fail($idFulfillment, FulfillmentFailure::ALLOCATION_MISSING,
                    'The fulfillment has no allocations to consume.', $now, $status);
            }

            /* 4. Batches then locations, ascending. Same order as everywhere. */
            $this->fulfillments->lockRows(
                array_column($allocations, 'id_ts_stock_batch'),
                array_column($allocations, 'id_ts_storage_location')
            );

            /* 5. Every allocation must still be servable, and every one is
                  checked BEFORE any movement is posted. Checking as we go
                  would post the first two movements and then discover the
                  third batch is blocked — and the rollback that follows is
                  correct but avoidable noise. */
            $plannedTotal = 0;

            foreach ($allocations as $allocation) {
                $check = $this->checkAllocation($allocation, $now);

                if ($check !== null) {
                    $this->db->execute('ROLLBACK');

                    return $this->fail($idFulfillment, $check[0], $check[1], $now, $status);
                }

                $plannedTotal += (int) $allocation['allocated_quantity'];
            }

            /* Sum check against the items, in case a plan was tampered with. */
            $itemPlanned = array_sum(array_map(
                static function (array $i): int { return (int) $i['planned_quantity']; },
                $items
            ));

            if ($itemPlanned !== $plannedTotal) {
                $this->db->execute('ROLLBACK');

                return $this->fail($idFulfillment, FulfillmentFailure::ALLOCATION_SUM_MISMATCH, sprintf(
                    'The items plan %d units and the allocations plan %d.', $itemPlanned, $plannedTotal
                ), $now, $status);
            }

            /* 6. Post every movement. */
            $posted = [];

            foreach ($allocations as $allocation) {
                $idAllocation = (int) $allocation['id_ts_fulfillment_allocation'];

                /* An existing movement for this allocation means somebody got
                   here first. Not an error to swallow: the whole operation
                   stops so nothing is posted twice. */
                if ($this->fulfillments->movementCountForAllocation($idAllocation) > 0) {
                    $this->db->execute('ROLLBACK');

                    return $this->fail($idFulfillment, FulfillmentFailure::MOVEMENT_CONFLICT, sprintf(
                        'Allocation %d already has a sale movement.', $idAllocation
                    ), $now, $status);
                }

                $batch = $this->stock->findBatch((int) $allocation['id_ts_stock_batch']);

                if ($batch === null) {
                    $this->db->execute('ROLLBACK');

                    return $this->fail($idFulfillment, FulfillmentFailure::BATCH_MISSING,
                        'A batch disappeared between the check and the write.', $now, $status);
                }

                $movement = SaleOutPolicy::movement(
                    $idFulfillment,
                    $idAllocation,
                    (int) $allocation['id_ts_stock_batch'],
                    (int) $allocation['id_ts_storage_location'],
                    (int) $allocation['allocated_quantity'],
                    $transition,
                    $actorType,
                    $actorId,
                    $now,
                    $note
                );

                $result = $this->ledger->postSaleWithinTransaction($movement, $batch);

                if ($result['status'] !== StockLedgerService::OK) {
                    $this->db->execute('ROLLBACK');

                    $failure = $result['status'] === StockLedgerService::INSUFFICIENT_STOCK
                        ? FulfillmentFailure::INSUFFICIENT_PHYSICAL_STOCK
                        : FulfillmentFailure::PARTIAL_WRITE_ROLLED_BACK;

                    /* Everything already posted in this loop is gone with the
                       rollback. That is the guarantee, and it is why the
                       failure code says so out loud. */
                    return $this->fail($idFulfillment, $failure, sprintf(
                        'Allocation %d could not be posted (%s): %s',
                        $idAllocation, $result['status'], implode('; ', $result['errors'])
                    ), $now, $status);
                }

                $posted[] = (int) $result['id'];
            }

            /* 7. Derive the consumed totals from what was actually written. */
            $this->fulfillments->recomputeConsumed($idFulfillment);

            $fresh = $this->fulfillments->itemsFor($idFulfillment);
            $consumedTotal = array_sum(array_map(
                static function (array $i): int { return (int) $i['consumed_quantity']; },
                $fresh
            ));

            /* The plan and the ledger must agree exactly. They are computed
               from different places on purpose: if they disagree, the write
               did something other than what was intended and the whole
               operation is abandoned rather than reported as a success. */
            if ($consumedTotal !== $plannedTotal) {
                $this->db->execute('ROLLBACK');

                return $this->fail($idFulfillment, FulfillmentFailure::PARTIAL_WRITE_ROLLED_BACK, sprintf(
                    'Planned %d units but the movements account for %d.', $plannedTotal, $consumedTotal
                ), $now, $status);
            }

            $this->fulfillments->transitionItems($idFulfillment, FulfillmentItemStatus::CONSUMED, [
                'completed_at' => $now,
                'updated_at' => $now,
            ]);

            if (!$this->fulfillments->transition($idFulfillment, $status, FulfillmentStatus::COMPLETED, [
                'completed_at' => $now,
                'updated_at' => $now,
            ])) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::OPERATION_CONFLICT,
                    'The fulfillment could not be completed from ' . $status . '.');
            }

            /* 8. And the reservation, in the SAME transaction. Only now, and
                  only because every planned unit has a movement behind it. */
            if (!$this->reservations->transition($idReservation, ReservationStatus::CONFIRMED, ReservationStatus::CONSUMED, [
                'updated_at' => $now,
            ])) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::RESERVATION_NOT_CONFIRMED,
                    'The reservation could not be marked consumed.');
            }

            $this->db->execute('COMMIT');

            return self::accept('consumed', 'Consumed ' . $consumedTotal . ' units.',
                $idFulfillment, count($posted), $consumedTotal, $posted, $transition);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return $this->fail($idFulfillment, FulfillmentFailure::PARTIAL_WRITE_ROLLED_BACK,
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160), $this->clock->now(), null);
        }
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /**
     * Is this allocation still servable?
     *
     * @param array<string, mixed> $allocation a row from `allocationsFor()`
     *
     * @return array{0: string, 1: string}|null failure code and message, or null
     */
    private function checkAllocation(array $allocation, string $now): ?array
    {
        if ((int) ($allocation['batch_found'] ?? 0) <= 0) {
            return [FulfillmentFailure::BATCH_MISSING, 'Batch ' . (int) $allocation['id_ts_stock_batch'] . ' no longer exists.'];
        }

        if ((int) ($allocation['location_found'] ?? 0) <= 0) {
            return [FulfillmentFailure::LOCATION_MISSING, 'Location ' . (int) $allocation['id_ts_storage_location'] . ' no longer exists.'];
        }

        $batchStatus = (string) ($allocation['batch_status'] ?? '');

        if ($batchStatus === BatchStatus::BLOCKED) {
            /* NO REALLOCATION. The obvious thing to do here is find another
               batch — and the obvious thing is wrong: the customer was told
               they had THESE units, and moving the promise silently is how a
               cooperative loses a sale it was told it had made (ADR-137). */
            return [FulfillmentFailure::BATCH_BLOCKED, 'Batch ' . (string) $allocation['batch_code'] . ' is blocked.'];
        }

        if (!BatchStatus::accepts($batchStatus, \Twiza\Solidarity\Domain\Stock\MovementType::SALE_OUT)) {
            return [FulfillmentFailure::BATCH_BLOCKED,
                'Batch ' . (string) $allocation['batch_code'] . ' is ' . $batchStatus . ' and accepts no sale.'];
        }

        $expiry = (string) ($allocation['expiry_date'] ?? '');

        if ($expiry !== '' && strpos($expiry, '0000-00-00') !== 0 && substr($expiry, 0, 10) < substr($now, 0, 10)) {
            return [FulfillmentFailure::BATCH_EXPIRED,
                'Batch ' . (string) $allocation['batch_code'] . ' expired on ' . substr($expiry, 0, 10) . '.'];
        }

        if ((int) ($allocation['location_active'] ?? 0) !== 1) {
            return [FulfillmentFailure::LOCATION_INACTIVE,
                'Location ' . (string) $allocation['location_code'] . ' is inactive.'];
        }

        /* The physical check, against the ledger, under the lock. The
           reservation held these units, but a correction may have been posted
           since — an authorised one, by somebody who counted. The ledger wins. */
        $balance = $this->stock->batchLocationBalance(
            (int) $allocation['id_ts_stock_batch'],
            (int) $allocation['id_ts_storage_location']
        );

        if ($balance < (int) $allocation['allocated_quantity']) {
            return [FulfillmentFailure::INSUFFICIENT_PHYSICAL_STOCK, sprintf(
                'Batch %s holds %d in %s but %d were allocated.',
                (string) $allocation['batch_code'], $balance,
                (string) $allocation['location_code'], (int) $allocation['allocated_quantity']
            )];
        }

        return null;
    }

    /**
     * Record a typed failure OUTSIDE the rolled-back transaction.
     *
     * The rollback undid everything, including any status write — so the
     * failure is recorded in its own statement afterwards. Otherwise the one
     * row explaining why nothing happened would vanish along with the nothing
     * that happened.
     *
     * @return array<string, mixed>
     */
    private function fail(int $idFulfillment, string $code, string $message, string $now, ?string $from): array
    {
        $this->fulfillments->recordFailure($idFulfillment, $code, substr($message, 0, 250), $now);

        if ($from !== null && FulfillmentStatus::canTransition($from, FulfillmentStatus::FAILED)) {
            $this->fulfillments->transition($idFulfillment, $from, FulfillmentStatus::FAILED, ['updated_at' => $now]);
        }

        return self::refuse($code, $message, $idFulfillment);
    }

    /**
     * @param int[] $movements
     *
     * @return array<string, mixed>
     */
    private static function accept(
        string $code,
        string $message,
        int $idFulfillment,
        int $movementCount,
        int $consumed,
        array $movements = [],
        ?string $transition = null
    ): array {
        return [
            'ok' => true,
            'code' => $code,
            'message' => $message,
            'id_ts_order_fulfillment' => $idFulfillment,
            'movements_posted' => $movementCount,
            'movement_ids' => $movements,
            'consumed_quantity' => $consumed,
            'transition' => $transition,
            'ledger_changed' => $movementCount > 0,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $idFulfillment = 0): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'id_ts_order_fulfillment' => $idFulfillment,
            'movements_posted' => 0,
            'movement_ids' => [],
            'consumed_quantity' => 0,
            /* A refusal never changes the ledger. Said in the payload so a
               caller can assert it instead of assuming it. */
            'ledger_changed' => false,
        ];
    }
}
