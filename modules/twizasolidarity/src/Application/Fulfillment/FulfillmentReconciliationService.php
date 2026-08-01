<?php
/**
 * TWIZA Solidarity — finding what went wrong, and repairing only what is safe.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT NEVER GUESSES.                                                      │
 * │                                                                         │
 * │  It will create a plan when an exact confirmed reservation exists and   │
 * │  the order lines still match, because that is a computation with one    │
 * │  answer. It will NOT choose allocations, will not post `sale_out`, will │
 * │  not reallocate, will not edit an order line, and will not touch a      │
 * │  product quantity. Everything it declines to do is something a person   │
 * │  has to decide, and a repair that decides for them is how a shop ends   │
 * │  up with stock movements nobody can account for (ADR-139).              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `detect()` is READ-ONLY and always safe to run. `repair()` does exactly two
 * things, both idempotent: plan a missing fulfillment, and complete a status
 * that the movements have already unambiguously earned.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Fulfillment;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentItemStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Infrastructure\Persistence\FulfillmentRepository;

final class FulfillmentReconciliationService
{
    /* What the detector can report. Named so a caller can branch on them
       rather than on a message a translator might one day change. */
    public const CONFIRMED_WITHOUT_FULFILLMENT = 'confirmed_reservation_without_fulfillment';
    public const FULFILLMENT_WITHOUT_CONTEXT = 'fulfillment_without_order_context';
    public const FULFILLMENT_WRONG_RESERVATION = 'fulfillment_reservation_mismatch';
    public const ITEM_WITHOUT_ORDER_DETAIL = 'item_without_order_detail';
    public const ITEM_PRODUCT_MISMATCH = 'item_product_mismatch';
    public const ALLOCATION_SUM_MISMATCH = 'allocation_sum_mismatch';
    public const SNAPSHOT_DIVERGED = 'snapshot_diverged_from_reservation';
    public const COMPLETED_WITHOUT_MOVEMENTS = 'completed_without_movements';
    public const MOVEMENT_WITHOUT_FULFILLMENT = 'sale_without_fulfillment';
    public const DUPLICATE_MOVEMENT = 'duplicate_sale_for_allocation';
    public const CONSUMED_TOO_EARLY = 'reservation_consumed_without_movements';
    public const CONFIRMED_DESPITE_MOVEMENTS = 'reservation_confirmed_despite_full_consumption';
    public const CONSUMED_QUANTITY_INVALID = 'consumed_quantity_invalid';
    public const READY_BUT_INELIGIBLE = 'ready_with_ineligible_allocation';
    public const FAILED_WITH_MOVEMENTS = 'failed_fulfillment_with_movements';
    public const LEGACY_ORDER_FULFILLED = 'legacy_order_with_fulfillment';

    /** @var FulfillmentRepository */
    private $fulfillments;

    /** @var FulfillmentPlanningService */
    private $planning;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?FulfillmentRepository $fulfillments = null,
        ?FulfillmentPlanningService $planning = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->fulfillments = $fulfillments ?: new FulfillmentRepository();
        $this->planning = $planning ?: new FulfillmentPlanningService();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Everything that looks wrong, with no side effect whatsoever.
     *
     * @return array<int, array{code: string, id: int, detail: string}>
     */
    public function detect(int $limit = 200): array
    {
        $p = _DB_PREFIX_;
        $F = FulfillmentRepository::TABLE_FULFILLMENT;
        $I = FulfillmentRepository::TABLE_ITEM;
        $A = FulfillmentRepository::TABLE_ALLOCATION;
        $limit = max(1, min(1000, $limit));
        $findings = [];

        /* Every query below is a SELECT. That is not a convention, it is the
           contract: `detect()` is run by a diagnostics screen and by an
           operator who is already worried, and neither should risk a write. */
        $queries = [
            self::CONFIRMED_WITHOUT_FULFILLMENT =>
                'SELECT r.`id_ts_stock_reservation` AS id, r.`code` AS detail
                 FROM `' . $p . 'ts_stock_reservation` r
                 LEFT JOIN `' . $p . $F . '` f ON f.`id_ts_stock_reservation` = r.`id_ts_stock_reservation`
                 WHERE r.`reservation_status` = "' . ReservationStatus::CONFIRMED . '"
                   AND f.`id_ts_order_fulfillment` IS NULL',

            self::FULFILLMENT_WITHOUT_CONTEXT =>
                'SELECT f.`id_ts_order_fulfillment` AS id, f.`code` AS detail
                 FROM `' . $p . $F . '` f
                 LEFT JOIN `' . $p . 'ts_order_context` oc ON oc.`id_ts_order_context` = f.`id_ts_order_context`
                 WHERE oc.`id_ts_order_context` IS NULL',

            self::FULFILLMENT_WRONG_RESERVATION =>
                'SELECT f.`id_ts_order_fulfillment` AS id, f.`code` AS detail
                 FROM `' . $p . $F . '` f
                 JOIN `' . $p . 'ts_stock_reservation` r ON r.`id_ts_stock_reservation` = f.`id_ts_stock_reservation`
                 WHERE r.`id_ts_order_context` <> f.`id_ts_order_context`',

            self::ITEM_WITHOUT_ORDER_DETAIL =>
                'SELECT fi.`id_ts_fulfillment_item` AS id, fi.`id_order_detail` AS detail
                 FROM `' . $p . $I . '` fi
                 LEFT JOIN `' . $p . 'order_detail` od ON od.`id_order_detail` = fi.`id_order_detail`
                 WHERE od.`id_order_detail` IS NULL',

            self::ITEM_PRODUCT_MISMATCH =>
                'SELECT fi.`id_ts_fulfillment_item` AS id, fi.`id_order_detail` AS detail
                 FROM `' . $p . $I . '` fi
                 JOIN `' . $p . 'order_detail` od ON od.`id_order_detail` = fi.`id_order_detail`
                 WHERE od.`product_id` <> fi.`id_product_snapshot`
                    OR od.`product_attribute_id` <> fi.`id_product_attribute_snapshot`',

            self::ALLOCATION_SUM_MISMATCH =>
                'SELECT fi.`id_ts_fulfillment_item` AS id, fi.`planned_quantity` AS detail
                 FROM `' . $p . $I . '` fi
                 WHERE fi.`planned_quantity` <> (
                     SELECT COALESCE(SUM(fa.`allocated_quantity`), 0) FROM `' . $p . $A . '` fa
                     WHERE fa.`id_ts_fulfillment_item` = fi.`id_ts_fulfillment_item`)',

            /* The snapshot diverging from the reservation is EXPECTED to be
               empty forever. It is checked anyway, because the day it is not
               empty is the day somebody edited an allocation by hand. */
            self::SNAPSHOT_DIVERGED =>
                'SELECT fa.`id_ts_fulfillment_allocation` AS id, fa.`id_ts_batch_allocation` AS detail
                 FROM `' . $p . $A . '` fa
                 JOIN `' . $p . 'ts_batch_allocation` ba
                     ON ba.`id_ts_batch_allocation` = fa.`id_ts_batch_allocation`
                 WHERE ba.`id_ts_stock_batch` <> fa.`id_ts_stock_batch`
                    OR ba.`id_ts_storage_location` <> fa.`id_ts_storage_location`
                    OR ba.`allocated_quantity` <> fa.`allocated_quantity`',

            self::COMPLETED_WITHOUT_MOVEMENTS =>
                'SELECT f.`id_ts_order_fulfillment` AS id, f.`code` AS detail
                 FROM `' . $p . $F . '` f
                 WHERE f.`fulfillment_status` = "' . FulfillmentStatus::COMPLETED . '"
                   AND NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_stock_movement` m
                       WHERE m.`movement_type` = "sale_out" AND m.`reference_type` = "fulfillment"
                         AND m.`reference_id` = f.`id_ts_order_fulfillment`)',

            self::MOVEMENT_WITHOUT_FULFILLMENT =>
                'SELECT m.`id_ts_stock_movement` AS id, m.`idempotency_key` AS detail
                 FROM `' . $p . 'ts_stock_movement` m
                 LEFT JOIN `' . $p . $F . '` f
                     ON f.`id_ts_order_fulfillment` = m.`reference_id`
                 WHERE m.`movement_type` = "sale_out"
                   AND (m.`reference_type` <> "fulfillment" OR f.`id_ts_order_fulfillment` IS NULL)',

            self::DUPLICATE_MOVEMENT =>
                'SELECT m.`reference_line_id` AS id, COUNT(*) AS detail
                 FROM `' . $p . 'ts_stock_movement` m
                 WHERE m.`movement_type` = "sale_out" AND m.`reference_type` = "fulfillment"
                 GROUP BY m.`reference_line_id` HAVING COUNT(*) > 1',

            self::CONSUMED_TOO_EARLY =>
                'SELECT r.`id_ts_stock_reservation` AS id, r.`code` AS detail
                 FROM `' . $p . 'ts_stock_reservation` r
                 JOIN `' . $p . $F . '` f ON f.`id_ts_stock_reservation` = r.`id_ts_stock_reservation`
                 WHERE r.`reservation_status` = "' . ReservationStatus::CONSUMED . '"
                   AND (SELECT COALESCE(SUM(fi.`consumed_quantity`), 0) FROM `' . $p . $I . '` fi
                        WHERE fi.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`)
                     < (SELECT COALESCE(SUM(fi.`planned_quantity`), 0) FROM `' . $p . $I . '` fi
                        WHERE fi.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`)',

            self::CONFIRMED_DESPITE_MOVEMENTS =>
                'SELECT r.`id_ts_stock_reservation` AS id, f.`code` AS detail
                 FROM `' . $p . 'ts_stock_reservation` r
                 JOIN `' . $p . $F . '` f ON f.`id_ts_stock_reservation` = r.`id_ts_stock_reservation`
                 WHERE r.`reservation_status` = "' . ReservationStatus::CONFIRMED . '"
                   AND (SELECT COALESCE(SUM(fi.`consumed_quantity`), 0) FROM `' . $p . $I . '` fi
                        WHERE fi.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`) > 0
                   AND (SELECT COALESCE(SUM(fi.`consumed_quantity`), 0) FROM `' . $p . $I . '` fi
                        WHERE fi.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`)
                     = (SELECT COALESCE(SUM(fi.`planned_quantity`), 0) FROM `' . $p . $I . '` fi
                        WHERE fi.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`)',

            self::CONSUMED_QUANTITY_INVALID =>
                'SELECT fi.`id_ts_fulfillment_item` AS id, fi.`consumed_quantity` AS detail
                 FROM `' . $p . $I . '` fi
                 WHERE fi.`consumed_quantity` > fi.`planned_quantity`',

            self::READY_BUT_INELIGIBLE =>
                'SELECT f.`id_ts_order_fulfillment` AS id, b.`code` AS detail
                 FROM `' . $p . $F . '` f
                 JOIN `' . $p . $I . '` fi ON fi.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`
                 JOIN `' . $p . $A . '` fa ON fa.`id_ts_fulfillment_item` = fi.`id_ts_fulfillment_item`
                 LEFT JOIN `' . $p . 'ts_stock_batch` b ON b.`id_ts_stock_batch` = fa.`id_ts_stock_batch`
                 LEFT JOIN `' . $p . 'ts_storage_location` l
                     ON l.`id_ts_storage_location` = fa.`id_ts_storage_location`
                 WHERE f.`fulfillment_status` = "' . FulfillmentStatus::READY . '"
                   AND (b.`id_ts_stock_batch` IS NULL OR b.`status` <> "open"
                        OR l.`id_ts_storage_location` IS NULL OR l.`active` <> 1)',

            self::FAILED_WITH_MOVEMENTS =>
                'SELECT f.`id_ts_order_fulfillment` AS id, f.`failure_code` AS detail
                 FROM `' . $p . $F . '` f
                 WHERE f.`fulfillment_status` = "' . FulfillmentStatus::FAILED . '"
                   AND EXISTS (SELECT 1 FROM `' . $p . 'ts_stock_movement` m
                       WHERE m.`movement_type` = "sale_out" AND m.`reference_type` = "fulfillment"
                         AND m.`reference_id` = f.`id_ts_order_fulfillment`)',

            self::LEGACY_ORDER_FULFILLED =>
                'SELECT f.`id_ts_order_fulfillment` AS id, f.`id_order` AS detail
                 FROM `' . $p . $F . '` f
                 LEFT JOIN `' . $p . 'ts_order_context` oc ON oc.`id_order` = f.`id_order`
                 WHERE oc.`id_ts_order_context` IS NULL',
        ];

        foreach ($queries as $code => $sql) {
            $rows = $this->db->executeS($sql . ' LIMIT ' . $limit);

            foreach ((array) $rows as $row) {
                $findings[] = [
                    'code' => $code,
                    'id' => (int) ($row['id'] ?? 0),
                    'detail' => (string) ($row['detail'] ?? ''),
                ];
            }
        }

        return $findings;
    }

    /**
     * The two repairs that have exactly one right answer.
     *
     * @return array<string, mixed>
     */
    public function repair(int $limit = 50): array
    {
        $now = $this->clock->now();
        $planned = 0;
        $completed = 0;
        $skipped = [];

        /* 1. A confirmed reservation with no plan. Re-running the planner is
              safe because the planner itself re-verifies everything and
              refuses if anything has moved — it is not this method deciding,
              it is this method asking. */
        foreach ($this->detect($limit) as $finding) {
            if ($finding['code'] !== self::CONFIRMED_WITHOUT_FULFILLMENT) {
                continue;
            }

            $idOrderContext = (int) $this->db->getValue(
                'SELECT `id_ts_order_context` FROM `' . _DB_PREFIX_ . 'ts_stock_reservation`
                 WHERE `id_ts_stock_reservation` = ' . (int) $finding['id']
            );

            if ($idOrderContext <= 0) {
                $skipped[] = ['id' => $finding['id'], 'why' => 'the reservation names no order context'];
                continue;
            }

            $result = $this->planning->plan($idOrderContext, 'employee', null);

            if (!empty($result['ok'])) {
                ++$planned;
            } else {
                $skipped[] = ['id' => $finding['id'], 'why' => (string) $result['code']];
            }
        }

        /* 2. A fulfillment whose movements exist in full but whose status was
              never advanced — the shape a crash between COMMIT and the next
              statement would leave. Completing it writes NO movement: it
              records what the ledger already proves. */
        $stalled = $this->db->executeS(
            'SELECT f.`id_ts_order_fulfillment`, f.`fulfillment_status`, f.`id_ts_stock_reservation`
             FROM `' . _DB_PREFIX_ . FulfillmentRepository::TABLE_FULFILLMENT . '` f
             WHERE f.`fulfillment_status` IN ("planned", "preparing", "ready")
               AND (SELECT COALESCE(SUM(fi.`planned_quantity`), 0)
                    FROM `' . _DB_PREFIX_ . FulfillmentRepository::TABLE_ITEM . '` fi
                    WHERE fi.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`) > 0
             LIMIT ' . max(1, min(200, $limit))
        );

        foreach ((array) $stalled as $row) {
            $id = (int) $row['id_ts_order_fulfillment'];
            $this->fulfillments->recomputeConsumed($id);
            $items = $this->fulfillments->itemsFor($id);

            $planned_ = array_sum(array_map(static function ($i) { return (int) $i['planned_quantity']; }, $items));
            $consumed = array_sum(array_map(static function ($i) { return (int) $i['consumed_quantity']; }, $items));

            /* ONLY when it is unambiguous. A partial consumption is exactly
               the case where a person must look, and completing it here would
               declare an order served that is not. */
            if ($planned_ <= 0 || $consumed !== $planned_) {
                continue;
            }

            if ($this->fulfillments->transition($id, (string) $row['fulfillment_status'],
                FulfillmentStatus::COMPLETED, ['completed_at' => $now, 'updated_at' => $now])) {
                $this->fulfillments->transitionItems($id, FulfillmentItemStatus::CONSUMED,
                    ['completed_at' => $now, 'updated_at' => $now]);

                $this->db->execute(
                    'UPDATE `' . _DB_PREFIX_ . 'ts_stock_reservation`
                     SET `reservation_status` = "' . ReservationStatus::CONSUMED . '", `updated_at` = "' . pSQL($now) . '"
                     WHERE `id_ts_stock_reservation` = ' . (int) $row['id_ts_stock_reservation'] . '
                       AND `reservation_status` = "' . ReservationStatus::CONFIRMED . '"'
                );

                ++$completed;
            }
        }

        return [
            'planned' => $planned,
            'completed' => $completed,
            'skipped' => $skipped,
            /* Repair posts no movement, ever. There is no branch that does. */
            'movements_created' => 0,
            'ledger_changed' => false,
        ];
    }

    /** @return string[] every code `detect()` can return */
    public static function codes(): array
    {
        return [
            self::CONFIRMED_WITHOUT_FULFILLMENT, self::FULFILLMENT_WITHOUT_CONTEXT,
            self::FULFILLMENT_WRONG_RESERVATION, self::ITEM_WITHOUT_ORDER_DETAIL,
            self::ITEM_PRODUCT_MISMATCH, self::ALLOCATION_SUM_MISMATCH,
            self::SNAPSHOT_DIVERGED, self::COMPLETED_WITHOUT_MOVEMENTS,
            self::MOVEMENT_WITHOUT_FULFILLMENT, self::DUPLICATE_MOVEMENT,
            self::CONSUMED_TOO_EARLY, self::CONFIRMED_DESPITE_MOVEMENTS,
            self::CONSUMED_QUANTITY_INVALID, self::READY_BUT_INELIGIBLE,
            self::FAILED_WITH_MOVEMENTS, self::LEGACY_ORDER_FULFILLED,
        ];
    }
}
