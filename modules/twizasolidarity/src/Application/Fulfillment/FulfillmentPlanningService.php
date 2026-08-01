<?php
/**
 * TWIZA Solidarity — writing down how an order will be served.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PLANNING MOVES NO STOCK.                                               │
 * │                                                                         │
 * │  Not one movement, not one `stock_available` row, not one product       │
 * │  quantity, not one reservation status change. Planning copies a         │
 * │  decision that was already made under a lock when the customer was      │
 * │  told they had the goods. If it also consumed, an order that failed to  │
 * │  be prepared would have taken stock off the shelf that nobody ever      │
 * │  handed to anyone (ADR-129).                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It also chooses NOTHING. The batches come from the confirmed reservation,
 * frozen as they were. A planner that re-ran the allocation would be entitled
 * to a different answer than the one the customer was given, and the customer
 * would never know their jar had been swapped (ADR-130).
 *
 * Called after `actionValidateOrder` has attached the order context and
 * confirmed the reservation. A failure here MUST NOT break the order: the
 * order exists, the customer has paid or committed, and a fulfillment that
 * could not be planned is a reconciliation task, not a fatal error (ADR-106).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Fulfillment;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentFailure;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentItemStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentType;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Infrastructure\Persistence\FulfillmentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OrderContextRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReservationRepository;

final class FulfillmentPlanningService
{
    /** @var FulfillmentRepository */
    private $fulfillments;

    /** @var ReservationRepository */
    private $reservations;

    /** @var OrderContextRepository */
    private $orderContexts;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?FulfillmentRepository $fulfillments = null,
        ?ReservationRepository $reservations = null,
        ?OrderContextRepository $orderContexts = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->fulfillments = $fulfillments ?: new FulfillmentRepository();
        $this->reservations = $reservations ?: new ReservationRepository();
        $this->orderContexts = $orderContexts ?: new OrderContextRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The operation key of a plan.
     *
     * Derived from the order context and the plan payload the customer
     * actually agreed to. NO CLOCK: two hook invocations racing on the same
     * order compute the same key, and the unique index lets one through
     * (the P5 idempotency discipline).
     */
    public static function derivedKey(int $idOrderContext, string $payloadHash): string
    {
        return 'ts_plan_' . $idOrderContext . '_' . substr($payloadHash, 0, 24);
    }

    /**
     * Plan the fulfillment of one order context.
     *
     * @return array<string, mixed>
     */
    public function plan(int $idOrderContext, string $actorType = 'system', ?int $actorId = null): array
    {
        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            /* 1. The order context, locked. Everything downstream is decided
                  from this row, so nothing may change it underneath us. */
            $context = $this->lockOrderContext($idOrderContext);

            if ($context === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::RESERVATION_MISSING, 'No such order context.');
            }

            $payloadHash = (string) $context['plan_payload_hash'];
            $key = self::derivedKey($idOrderContext, $payloadHash);

            /* 2. Replay. A hook that fired twice, or a reconciliation retry,
                  finds its own earlier plan rather than making a second one. */
            $existing = $this->fulfillments->findByOrderContext($idOrderContext, true);

            if ($existing !== null) {
                $this->db->execute('ROLLBACK');

                if ((string) $existing['payload_hash'] === $payloadHash) {
                    return self::accept('already_planned', 'The plan already exists.', $existing);
                }

                /* SAME CONTEXT, DIFFERENT PAYLOAD. Not a retry — something
                   changed under a plan the customer already agreed to, and
                   silently replacing it would serve them a different order
                   than the one they placed. */
                return self::refuse(FulfillmentFailure::PLANNING_CONFLICT,
                    'A plan already exists for this order context with a different payload.', $existing);
            }

            /* 3. The reservation, locked, and it must be confirmed. */
            $reservation = $this->lockReservationOfContext($idOrderContext);

            if ($reservation === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::RESERVATION_MISSING,
                    'No reservation is bound to that order context.');
            }

            $status = (string) $reservation['reservation_status'];

            if ($status === ReservationStatus::CONSUMED) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::RESERVATION_ALREADY_CONSUMED,
                    'That reservation has already been consumed.');
            }

            if ($status !== ReservationStatus::CONFIRMED) {
                $this->db->execute('ROLLBACK');

                /* Deliberately not "wait and retry". An active reservation has
                   not been bound to an order yet, and planning against it would
                   claim an order owns stock it has not been given. */
                return self::refuse(FulfillmentFailure::RESERVATION_NOT_CONFIRMED,
                    'The reservation is ' . $status . ', not confirmed.');
            }

            $idReservation = (int) $reservation['id_ts_stock_reservation'];

            /* 4. The order lines, and the reservation items, must match
                  EXACTLY — same product, same combination, same quantity. */
            $items = $this->reservations->itemsFor($idReservation);
            $lines = $this->orderContexts->orderLines((int) $context['id_order']);
            $matched = self::matchLines($items, $lines);

            if ($matched === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::ORDER_LINE_MISMATCH,
                    'The order lines do not match the reservation items.');
            }

            /* 5. The allocations, exactly as the reservation froze them. */
            $allocations = $this->reservations->allocationsFor($idReservation);

            if ($allocations === []) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::ALLOCATION_MISSING,
                    'The confirmed reservation has no allocations.');
            }

            $byItem = [];

            foreach ($allocations as $allocation) {
                $byItem[(int) $allocation['id_ts_stock_reservation_item']][] = $allocation;
            }

            /* Every item's allocations must sum to what was reserved for it.
               If they do not, the reservation itself is inconsistent and this
               is not the place to paper over it. */
            foreach ($matched as $pair) {
                $itemId = (int) $pair['item']['id_ts_stock_reservation_item'];
                $sum = array_sum(array_map(
                    static function (array $a): int { return (int) $a['allocated_quantity']; },
                    $byItem[$itemId] ?? []
                ));

                if ($sum !== (int) $pair['item']['reserved_quantity']) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse(FulfillmentFailure::ALLOCATION_SUM_MISMATCH, sprintf(
                        'Item %d is reserved for %d but allocated %d.',
                        $itemId, (int) $pair['item']['reserved_quantity'], $sum
                    ));
                }
            }

            /* 6. One sales point. P10 has no cross-point shipment workflow, so
                  a plan whose units sit in two points is not a plan it can
                  execute — and inventing a transfer here would move stock
                  nobody authorised. */
            $point = $this->salesPointOf($allocations);

            if ($point <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::LOCATION_MISSING,
                    'The allocations do not resolve to a single sales point.');
            }

            /* 7. Write. Fulfillment, items, then the allocation snapshot. */
            $mode = (string) $context['fulfillment_mode'];
            $type = FulfillmentType::forDeliveryMode($mode);

            if ($type === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::PLANNING_CONFLICT,
                    'The order context carries an unknown fulfillment mode "' . $mode . '".');
            }

            $idFulfillment = $this->fulfillments->create([
                'code' => $this->fulfillments->nextCode($now),
                'id_order' => (int) $context['id_order'],
                'id_ts_order_context' => $idOrderContext,
                'id_ts_stock_reservation' => $idReservation,
                'id_ts_sales_point' => $point,
                'fulfillment_type' => $type,
                'fulfillment_status' => FulfillmentStatus::PLANNED,
                'delivery_mode' => $mode,
                'operation_key' => $key,
                'payload_hash' => $payloadHash,
                'created_by_actor_type' => $actorType,
                'created_by_actor_id' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($idFulfillment <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse(FulfillmentFailure::PLANNING_CONFLICT, 'The fulfillment could not be written.');
            }

            $copied = 0;

            foreach ($matched as $pair) {
                $item = $pair['item'];
                $line = $pair['line'];
                $itemId = (int) $item['id_ts_stock_reservation_item'];

                $idItem = $this->fulfillments->createItem([
                    'id_ts_order_fulfillment' => $idFulfillment,
                    'id_order_detail' => (int) $line['id_order_detail'],
                    'id_ts_stock_reservation_item' => $itemId,
                    'id_product_snapshot' => (int) $item['id_product'],
                    'id_product_attribute_snapshot' => (int) $item['id_product_attribute'],
                    'requested_quantity' => (int) $line['product_quantity'],
                    'planned_quantity' => (int) $item['reserved_quantity'],
                    /* Not passed at all where it is derived. */
                    'consumed_quantity' => 0,
                    'item_status' => FulfillmentItemStatus::PLANNED,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                if ($idItem <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse(FulfillmentFailure::PLANNING_CONFLICT, 'A fulfillment item could not be written.');
                }

                foreach ($byItem[$itemId] ?? [] as $allocation) {
                    $ok = $this->fulfillments->createAllocation([
                        'id_ts_fulfillment_item' => $idItem,
                        'id_ts_batch_allocation' => (int) $allocation['id_ts_batch_allocation'],
                        'id_ts_stock_batch' => (int) $allocation['id_ts_stock_batch'],
                        'id_ts_storage_location' => (int) $allocation['id_ts_storage_location'],
                        'allocated_quantity' => (int) $allocation['allocated_quantity'],
                        'consumed_quantity' => 0,
                        'allocation_rank' => (int) $allocation['allocation_rank'],
                        'allocation_reason' => (string) $allocation['allocation_reason'],
                        'created_at' => $now,
                    ]);

                    if ($ok <= 0) {
                        $this->db->execute('ROLLBACK');

                        return self::refuse(FulfillmentFailure::ALLOCATION_MISSING,
                            'An allocation snapshot could not be written.');
                    }

                    ++$copied;
                }
            }

            $this->db->execute('COMMIT');

            return [
                'ok' => true,
                'code' => 'planned',
                'message' => 'Planned.',
                'id_ts_order_fulfillment' => $idFulfillment,
                'items' => count($matched),
                'allocations_copied' => $copied,
                'fulfillment_type' => $type,
                /* Said out loud in the result, because it is the property the
                   whole design turns on and a caller should be able to assert
                   it rather than trust it. */
                'movement_created' => false,
                'ledger_changed' => false,
            ];
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            /* The ORDER already exists. Nothing here may endanger it. */
            return self::refuse(FulfillmentFailure::PLANNING_CONFLICT,
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /** @return array<string, mixed>|null */
    private function lockOrderContext(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT . '`
             WHERE `id_ts_order_context` = ' . (int) $id . '
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    private function lockReservationOfContext(int $idOrderContext): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . ReservationRepository::TABLE_RESERVATION . '`
             WHERE `id_ts_order_context` = ' . (int) $idOrderContext . '
             ORDER BY `id_ts_stock_reservation` ASC
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Pair every reservation item with its order line, or fail.
     *
     * The match is on product, combination AND quantity, and it is total: if
     * any item cannot be paired, or any line is left over, the whole thing is
     * a mismatch. A partial match would produce a plan that serves some lines
     * and silently ignores others.
     *
     * @param array<int, array<string, mixed>> $items
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array<int, array{item: array<string, mixed>, line: array<string, mixed>}>|null
     */
    public static function matchLines(array $items, array $lines): ?array
    {
        if ($items === [] || count($items) !== count($lines)) {
            return null;
        }

        $used = [];
        $matched = [];

        foreach ($items as $item) {
            $found = null;

            foreach ($lines as $index => $line) {
                if (isset($used[$index])) {
                    continue;
                }

                if ((int) $line['product_id'] !== (int) $item['id_product']
                    || (int) $line['product_attribute_id'] !== (int) $item['id_product_attribute']
                    || (int) $line['product_quantity'] !== (int) $item['requested_quantity']) {
                    continue;
                }

                $found = $index;
                break;
            }

            if ($found === null) {
                return null;
            }

            $used[$found] = true;
            $matched[] = ['item' => $item, 'line' => $lines[$found]];
        }

        return $matched;
    }

    /**
     * The one sales point every allocated location belongs to, or 0.
     *
     * @param array<int, array<string, mixed>> $allocations
     */
    private function salesPointOf(array $allocations): int
    {
        $ids = array_values(array_unique(array_map(
            static function (array $a): int { return (int) $a['id_ts_storage_location']; },
            $allocations
        )));

        if ($ids === []) {
            return 0;
        }

        sort($ids);

        $points = $this->db->executeS(
            'SELECT DISTINCT `id_ts_sales_point` FROM `' . _DB_PREFIX_ . 'ts_storage_location`
             WHERE `id_ts_storage_location` IN (' . implode(',', $ids) . ')'
        );

        if (!is_array($points) || count($points) !== 1) {
            return 0;
        }

        return (int) $points[0]['id_ts_sales_point'];
    }

    /** @param array<string, mixed>|null $fulfillment */
    private static function accept(string $code, string $message, ?array $fulfillment): array
    {
        return [
            'ok' => true,
            'code' => $code,
            'message' => $message,
            'id_ts_order_fulfillment' => (int) ($fulfillment['id_ts_order_fulfillment'] ?? 0),
            'movement_created' => false,
            'ledger_changed' => false,
        ];
    }

    /** @param array<string, mixed>|null $fulfillment */
    private static function refuse(string $failure, string $message, ?array $fulfillment = null): array
    {
        return [
            'ok' => false,
            'code' => $failure,
            'message' => $message,
            'id_ts_order_fulfillment' => (int) ($fulfillment['id_ts_order_fulfillment'] ?? 0),
            'movement_created' => false,
            'ledger_changed' => false,
        ];
    }
}
