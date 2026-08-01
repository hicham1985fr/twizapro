<?php
/**
 * TWIZA Solidarity — fifty read-only checks on fulfillment.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ONE THAT MATTERS MOST IS `duplicate_sale_for_allocation`.          │
 * │                                                                         │
 * │  Every other check here describes bookkeeping that is wrong. That one   │
 * │  describes stock that left the ledger twice for one order — a shelf     │
 * │  that is short, a cooperative that will be paid for goods it did not    │
 * │  sell, and a discrepancy nobody can explain three months later          │
 * │  (ADR-128).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * SELECT only. Every one of them. A diagnostic that repaired something would
 * be a repair nobody asked for, running on a screen somebody opened because
 * they were already worried.
 *
 * Several checks are expected to be empty forever — `p10_stock_available_write`,
 * `p10_product_modification`, `replenishment_entity_introduced`. They are here
 * because the day one is not empty is the day P10 grew a boundary violation,
 * and a check that only fires when something is already broken is worth more
 * than a comment saying it must not happen.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Cart\FulfillmentMode;
use Twiza\Solidarity\Domain\Fulfillment\ConsumptionTransition;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentFailure;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentItemStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentType;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;

final class FulfillmentIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    /** @var string */
    private $moduleDir;

    public function __construct(?\Db $db = null, ?string $moduleDir = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
        $this->moduleDir = $moduleDir ?: (_PS_MODULE_DIR_ . 'twizasolidarity');
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        /* Before schema 10 there is nothing to check, and an empty set is the
           right answer rather than fifty errors about missing tables. */
        if (!$this->tableExists(FulfillmentRepository::TABLE_FULFILLMENT)) {
            return [];
        }

        return array_merge(
            $this->structureChecks(),
            $this->vocabularyChecks(),
            $this->quantityChecks(),
            $this->movementChecks(),
            $this->reservationChecks(),
            $this->boundaryChecks()
        );
    }

    /* ═══════════════════════ Structure (1–12) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function structureChecks(): array
    {
        $p = _DB_PREFIX_;
        $f = $p . FulfillmentRepository::TABLE_FULFILLMENT;
        $i = $p . FulfillmentRepository::TABLE_ITEM;
        $a = $p . FulfillmentRepository::TABLE_ALLOCATION;

        return [
            /* 1 */ $this->result('fulfillment_without_order', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 LEFT JOIN `' . $p . 'orders` o ON o.`id_order` = fu.`id_order`
                 WHERE o.`id_order` IS NULL', 'fu.`code`'),

            /* 2 */ $this->result('fulfillment_without_order_context', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 LEFT JOIN `' . $p . 'ts_order_context` oc ON oc.`id_ts_order_context` = fu.`id_ts_order_context`
                 WHERE oc.`id_ts_order_context` IS NULL', 'fu.`code`'),

            /* 3 */ $this->result('fulfillment_without_reservation', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 LEFT JOIN `' . $p . 'ts_stock_reservation` rs
                     ON rs.`id_ts_stock_reservation` = fu.`id_ts_stock_reservation`
                 WHERE rs.`id_ts_stock_reservation` IS NULL', 'fu.`code`'),

            /* 4 — a plan against an unconfirmed reservation claims an order
                   owns stock it was never given. */
            /* 4 */ $this->result('fulfillment_reservation_not_confirmed', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 JOIN `' . $p . 'ts_stock_reservation` rs
                     ON rs.`id_ts_stock_reservation` = fu.`id_ts_stock_reservation`
                 WHERE rs.`reservation_status` NOT IN ("' . ReservationStatus::CONFIRMED . '",
                     "' . ReservationStatus::CONSUMED . '")', 'fu.`code`'),

            /* 5 — two plans for one context would each believe they own the
                   reservation, and the second consumption would find the
                   stock already gone. The unique index prevents it; this
                   proves the index is still there. */
            /* 5 */ $this->staticResult('duplicate_fulfillment_per_context', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `id_ts_order_context` AS `v` FROM `' . $f . '`
                     GROUP BY `id_ts_order_context` HAVING COUNT(*) > 1')),

            /* 6 */ $this->result('fulfillment_payload_hash_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 JOIN `' . $p . 'ts_order_context` oc ON oc.`id_ts_order_context` = fu.`id_ts_order_context`
                 WHERE oc.`plan_payload_hash` <> fu.`payload_hash`', 'fu.`code`'),

            /* 7 */ $this->result('fulfillment_without_item', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 LEFT JOIN `' . $i . '` fi ON fi.`id_ts_order_fulfillment` = fu.`id_ts_order_fulfillment`
                 WHERE fi.`id_ts_fulfillment_item` IS NULL', 'fu.`code`'),

            /* 8 */ $this->result('fulfillment_item_without_fulfillment', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi
                 LEFT JOIN `' . $f . '` fu ON fu.`id_ts_order_fulfillment` = fi.`id_ts_order_fulfillment`
                 WHERE fu.`id_ts_order_fulfillment` IS NULL', 'fi.`id_ts_fulfillment_item`'),

            /* 9 */ $this->result('fulfillment_item_without_order_detail', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi
                 LEFT JOIN `' . $p . 'order_detail` od ON od.`id_order_detail` = fi.`id_order_detail`
                 WHERE od.`id_order_detail` IS NULL', 'fi.`id_ts_fulfillment_item`'),

            /* 10 */ $this->result('fulfillment_item_without_reservation_item', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi
                 LEFT JOIN `' . $p . 'ts_stock_reservation_item` ri
                     ON ri.`id_ts_stock_reservation_item` = fi.`id_ts_stock_reservation_item`
                 WHERE ri.`id_ts_stock_reservation_item` IS NULL', 'fi.`id_ts_fulfillment_item`'),

            /* 11 */ $this->result('fulfillment_allocation_without_item', self::SEVERITY_ERROR,
                'FROM `' . $a . '` fa
                 LEFT JOIN `' . $i . '` fi ON fi.`id_ts_fulfillment_item` = fa.`id_ts_fulfillment_item`
                 WHERE fi.`id_ts_fulfillment_item` IS NULL', 'fa.`id_ts_fulfillment_allocation`'),

            /* 12 */ $this->result('fulfillment_allocation_without_source', self::SEVERITY_ERROR,
                'FROM `' . $a . '` fa
                 LEFT JOIN `' . $p . 'ts_batch_allocation` ba
                     ON ba.`id_ts_batch_allocation` = fa.`id_ts_batch_allocation`
                 WHERE ba.`id_ts_batch_allocation` IS NULL', 'fa.`id_ts_fulfillment_allocation`'),
        ];
    }

    /* ═══════════════════════ Vocabulary (13–22) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function vocabularyChecks(): array
    {
        $p = _DB_PREFIX_;
        $f = $p . FulfillmentRepository::TABLE_FULFILLMENT;
        $i = $p . FulfillmentRepository::TABLE_ITEM;
        $a = $p . FulfillmentRepository::TABLE_ALLOCATION;

        return [
            /* 13 */ $this->result('fulfillment_invalid_type', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu WHERE fu.`fulfillment_type` NOT IN ('
                . self::quoteList(FulfillmentType::all()) . ')', 'fu.`code`'),

            /* 14 */ $this->result('fulfillment_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu WHERE fu.`fulfillment_status` NOT IN ('
                . self::quoteList(FulfillmentStatus::all()) . ')', 'fu.`code`'),

            /* 15 */ $this->result('fulfillment_invalid_delivery_mode', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu WHERE fu.`delivery_mode` NOT IN ('
                . self::quoteList(FulfillmentMode::all()) . ')', 'fu.`code`'),

            /* 16 — a plan promising pickup for an order placed for delivery
                    is not a variation, it is a contradiction. */
            /* 16 */ $this->result('fulfillment_mode_type_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu WHERE NOT ('
                . '(fu.`delivery_mode` = "' . FulfillmentMode::IMMEDIATE_IN_STORE . '"'
                . ' AND fu.`fulfillment_type` = "' . FulfillmentType::IMMEDIATE_STORE . '")'
                . ' OR (fu.`delivery_mode` = "' . FulfillmentMode::STORE_PICKUP . '"'
                . ' AND fu.`fulfillment_type` = "' . FulfillmentType::STORE_PICKUP . '")'
                . ' OR (fu.`delivery_mode` = "' . FulfillmentMode::HOME_DELIVERY . '"'
                . ' AND fu.`fulfillment_type` = "' . FulfillmentType::HOME_DELIVERY_PREPARATION . '"))',
                'fu.`code`'),

            /* 17 */ $this->result('fulfillment_context_mode_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 JOIN `' . $p . 'ts_order_context` oc ON oc.`id_ts_order_context` = fu.`id_ts_order_context`
                 WHERE oc.`fulfillment_mode` <> fu.`delivery_mode`', 'fu.`code`'),

            /* 18 */ $this->result('fulfillment_item_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi WHERE fi.`item_status` NOT IN ('
                . self::quoteList(FulfillmentItemStatus::all()) . ')', 'fi.`id_ts_fulfillment_item`'),

            /* 19 — declared and never written by P10. If one appears, the
                    all-or-nothing rule has been broken somewhere. */
            /* 19 */ $this->result('fulfillment_partial_status_written', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu WHERE fu.`fulfillment_status` = "'
                . FulfillmentStatus::PARTIALLY_COMPLETED . '"', 'fu.`code`'),

            /* 20 */ $this->result('fulfillment_item_partial_status_written', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi WHERE fi.`item_status` = "'
                . FulfillmentItemStatus::PARTIALLY_CONSUMED . '"', 'fi.`id_ts_fulfillment_item`'),

            /* 21 */ $this->result('fulfillment_invalid_failure_code', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu WHERE fu.`failure_code` IS NOT NULL
                 AND fu.`failure_code` NOT IN (' . self::quoteList(FulfillmentFailure::all()) . ')',
                'fu.`code`'),

            /* 22 */ $this->result('fulfillment_allocation_invalid_reason', self::SEVERITY_WARNING,
                'FROM `' . $a . '` fa WHERE fa.`allocation_reason` = ""',
                'fa.`id_ts_fulfillment_allocation`'),
        ];
    }

    /* ═══════════════════════ Quantities (23–32) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function quantityChecks(): array
    {
        $p = _DB_PREFIX_;
        $f = $p . FulfillmentRepository::TABLE_FULFILLMENT;
        $i = $p . FulfillmentRepository::TABLE_ITEM;
        $a = $p . FulfillmentRepository::TABLE_ALLOCATION;

        return [
            /* 23 */ $this->result('fulfillment_item_product_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi
                 JOIN `' . $p . 'order_detail` od ON od.`id_order_detail` = fi.`id_order_detail`
                 WHERE od.`product_id` <> fi.`id_product_snapshot`', 'fi.`id_ts_fulfillment_item`'),

            /* 24 */ $this->result('fulfillment_item_combination_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi
                 JOIN `' . $p . 'order_detail` od ON od.`id_order_detail` = fi.`id_order_detail`
                 WHERE od.`product_attribute_id` <> fi.`id_product_attribute_snapshot`',
                'fi.`id_ts_fulfillment_item`'),

            /* 25 */ $this->result('fulfillment_item_requested_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi
                 JOIN `' . $p . 'order_detail` od ON od.`id_order_detail` = fi.`id_order_detail`
                 WHERE od.`product_quantity` <> fi.`requested_quantity`', 'fi.`id_ts_fulfillment_item`'),

            /* 26 — the active P10 contract requires full quantity. */
            /* 26 */ $this->result('fulfillment_item_planned_below_requested', self::SEVERITY_WARNING,
                'FROM `' . $i . '` fi WHERE fi.`planned_quantity` < fi.`requested_quantity`',
                'fi.`id_ts_fulfillment_item`'),

            /* 27 */ $this->result('fulfillment_item_planned_mismatch_reservation', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi
                 JOIN `' . $p . 'ts_stock_reservation_item` ri
                     ON ri.`id_ts_stock_reservation_item` = fi.`id_ts_stock_reservation_item`
                 WHERE ri.`reserved_quantity` <> fi.`planned_quantity`', 'fi.`id_ts_fulfillment_item`'),

            /* 28 */ $this->result('fulfillment_allocation_sum_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi
                 WHERE fi.`planned_quantity` <> (
                     SELECT COALESCE(SUM(fa.`allocated_quantity`), 0) FROM `' . $a . '` fa
                     WHERE fa.`id_ts_fulfillment_item` = fi.`id_ts_fulfillment_item`)',
                'fi.`id_ts_fulfillment_item`'),

            /* 29 */ $this->result('fulfillment_allocation_quantity_invalid', self::SEVERITY_ERROR,
                'FROM `' . $a . '` fa WHERE fa.`allocated_quantity` <= 0',
                'fa.`id_ts_fulfillment_allocation`'),

            /* 30 — the snapshot is frozen. If it has drifted from the
                    reservation allocation it was copied from, somebody edited
                    one of them by hand (ADR-130). */
            /* 30 */ $this->result('fulfillment_snapshot_diverged', self::SEVERITY_ERROR,
                'FROM `' . $a . '` fa
                 JOIN `' . $p . 'ts_batch_allocation` ba
                     ON ba.`id_ts_batch_allocation` = fa.`id_ts_batch_allocation`
                 WHERE ba.`id_ts_stock_batch` <> fa.`id_ts_stock_batch`
                    OR ba.`id_ts_storage_location` <> fa.`id_ts_storage_location`
                    OR ba.`allocated_quantity` <> fa.`allocated_quantity`',
                'fa.`id_ts_fulfillment_allocation`'),

            /* 31 */ $this->result('fulfillment_consumed_above_planned', self::SEVERITY_ERROR,
                'FROM `' . $i . '` fi WHERE fi.`consumed_quantity` > fi.`planned_quantity`',
                'fi.`id_ts_fulfillment_item`'),

            /* 32 */ $this->result('fulfillment_completed_with_partial_quantity', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 JOIN `' . $i . '` fi ON fi.`id_ts_order_fulfillment` = fu.`id_ts_order_fulfillment`
                 WHERE fu.`fulfillment_status` = "' . FulfillmentStatus::COMPLETED . '"
                   AND fi.`consumed_quantity` <> fi.`planned_quantity`', 'fu.`code`'),
        ];
    }

    /* ═══════════════════════ Movements (33–41) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function movementChecks(): array
    {
        $p = _DB_PREFIX_;
        $f = $p . FulfillmentRepository::TABLE_FULFILLMENT;
        $i = $p . FulfillmentRepository::TABLE_ITEM;
        $a = $p . FulfillmentRepository::TABLE_ALLOCATION;
        $m = $p . 'ts_stock_movement';
        $sale = MovementType::SALE_OUT;
        $ref = ReferenceType::FULFILLMENT;

        return [
            /* 33 */ $this->result('completed_fulfillment_without_movement', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 WHERE fu.`fulfillment_status` = "' . FulfillmentStatus::COMPLETED . '"
                   AND NOT EXISTS (SELECT 1 FROM `' . $m . '` mv WHERE mv.`movement_type` = "' . $sale . '"
                       AND mv.`reference_type` = "' . $ref . '"
                       AND mv.`reference_id` = fu.`id_ts_order_fulfillment`)', 'fu.`code`'),

            /* 34 */ $this->result('sale_movement_without_fulfillment', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 LEFT JOIN `' . $f . '` fu ON fu.`id_ts_order_fulfillment` = mv.`reference_id`
                 WHERE mv.`movement_type` = "' . $sale . '"
                   AND (mv.`reference_type` <> "' . $ref . '" OR fu.`id_ts_order_fulfillment` IS NULL)',
                'mv.`idempotency_key`'),

            /* 35 — a sale that adds stock. */
            /* 35 */ $this->result('sale_movement_wrong_sign', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv WHERE mv.`movement_type` = "' . $sale . '"
                 AND mv.`quantity_delta` >= 0', 'mv.`idempotency_key`'),

            /* 36 */ $this->result('sale_movement_without_allocation_line', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 LEFT JOIN `' . $a . '` fa
                     ON fa.`id_ts_fulfillment_allocation` = mv.`reference_line_id`
                 WHERE mv.`movement_type` = "' . $sale . '" AND mv.`reference_type` = "' . $ref . '"
                   AND fa.`id_ts_fulfillment_allocation` IS NULL', 'mv.`idempotency_key`'),

            /* 37 — THE ONE THAT MATTERS MOST. Stock left twice for one order. */
            /* 37 */ $this->staticResult('duplicate_sale_for_allocation', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `reference_line_id` AS `v` FROM `' . $m . '`
                     WHERE `movement_type` = "' . $sale . '" AND `reference_type` = "' . $ref . '"
                     GROUP BY `reference_line_id` HAVING COUNT(*) > 1')),

            /* 38 */ $this->result('sale_movement_quantity_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 JOIN `' . $a . '` fa ON fa.`id_ts_fulfillment_allocation` = mv.`reference_line_id`
                 WHERE mv.`movement_type` = "' . $sale . '" AND mv.`reference_type` = "' . $ref . '"
                   AND ABS(mv.`quantity_delta`) <> fa.`allocated_quantity`', 'mv.`idempotency_key`'),

            /* 39 — served from a batch or location nobody planned. */
            /* 39 */ $this->result('sale_movement_batch_location_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 JOIN `' . $a . '` fa ON fa.`id_ts_fulfillment_allocation` = mv.`reference_line_id`
                 WHERE mv.`movement_type` = "' . $sale . '" AND mv.`reference_type` = "' . $ref . '"
                   AND (mv.`id_ts_stock_batch` <> fa.`id_ts_stock_batch`
                        OR mv.`id_ts_storage_location` <> fa.`id_ts_storage_location`)',
                'mv.`idempotency_key`'),

            /* 40 */ $this->result('sale_movement_invalid_reason', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv WHERE mv.`movement_type` = "' . $sale . '"
                 AND (mv.`reason_code` IS NULL OR mv.`reason_code` NOT IN ('
                . self::quoteList(array_map(static function (string $t): string {
                    return (string) ConsumptionTransition::reasonCode($t);
                }, ConsumptionTransition::all())) . '))', 'mv.`idempotency_key`'),

            /* 41 — a sale is a person saying goods left. */
            /* 41 */ $this->result('sale_movement_invalid_actor', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv WHERE mv.`movement_type` = "' . $sale . '"
                 AND (mv.`actor_type` <> "employee" OR mv.`actor_id` IS NULL OR mv.`actor_id` = 0)',
                'mv.`idempotency_key`'),
        ];
    }

    /* ═══════════════════════ Reservations (42–46) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function reservationChecks(): array
    {
        $p = _DB_PREFIX_;
        $f = $p . FulfillmentRepository::TABLE_FULFILLMENT;
        $i = $p . FulfillmentRepository::TABLE_ITEM;
        $planned = '(SELECT COALESCE(SUM(fi.`planned_quantity`), 0) FROM `' . $i . '` fi
                     WHERE fi.`id_ts_order_fulfillment` = fu.`id_ts_order_fulfillment`)';
        $consumed = '(SELECT COALESCE(SUM(fi.`consumed_quantity`), 0) FROM `' . $i . '` fi
                      WHERE fi.`id_ts_order_fulfillment` = fu.`id_ts_order_fulfillment`)';

        return [
            /* 42 — consumed before the movements exist: the stock is claimed
                    gone and is still on the shelf. */
            /* 42 */ $this->result('reservation_consumed_too_early', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 JOIN `' . $p . 'ts_stock_reservation` rs
                     ON rs.`id_ts_stock_reservation` = fu.`id_ts_stock_reservation`
                 WHERE rs.`reservation_status` = "' . ReservationStatus::CONSUMED . '"
                   AND ' . $consumed . ' < ' . $planned, 'fu.`code`'),

            /* 43 — the other direction: everything left, and the reservation
                    is still holding it back. THIS IS THE DOUBLE SUBTRACTION. */
            /* 43 */ $this->result('reservation_confirmed_despite_consumption', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 JOIN `' . $p . 'ts_stock_reservation` rs
                     ON rs.`id_ts_stock_reservation` = fu.`id_ts_stock_reservation`
                 WHERE rs.`reservation_status` = "' . ReservationStatus::CONFIRMED . '"
                   AND ' . $planned . ' > 0 AND ' . $consumed . ' = ' . $planned, 'fu.`code`'),

            /* 44 */ $this->result('consumed_reservation_still_allocating', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_stock_reservation` rs
                 WHERE rs.`reservation_status` = "' . ReservationStatus::CONSUMED . '"
                   AND NOT EXISTS (SELECT 1 FROM `' . $f . '` fu
                       WHERE fu.`id_ts_stock_reservation` = rs.`id_ts_stock_reservation`)',
                'rs.`code`'),

            /* 45 */ $this->result('confirmed_reservation_without_fulfillment', self::SEVERITY_WARNING,
                'FROM `' . $p . 'ts_stock_reservation` rs
                 LEFT JOIN `' . $f . '` fu ON fu.`id_ts_stock_reservation` = rs.`id_ts_stock_reservation`
                 WHERE rs.`reservation_status` = "' . ReservationStatus::CONFIRMED . '"
                   AND fu.`id_ts_order_fulfillment` IS NULL', 'rs.`code`'),

            /* 46 */ $this->result('failed_fulfillment_with_movements', self::SEVERITY_ERROR,
                'FROM `' . $f . '` fu
                 WHERE fu.`fulfillment_status` = "' . FulfillmentStatus::FAILED . '"
                   AND EXISTS (SELECT 1 FROM `' . $p . 'ts_stock_movement` mv
                       WHERE mv.`movement_type` = "' . MovementType::SALE_OUT . '"
                         AND mv.`reference_type` = "' . ReferenceType::FULFILLMENT . '"
                         AND mv.`reference_id` = fu.`id_ts_order_fulfillment`)', 'fu.`code`'),
        ];
    }

    /* ═══════════════════════ Boundaries (47–50) ═══════════════════════ */

    /**
     * Source scans. They read code, not data.
     *
     * These are the checks that would fire if a future phase quietly grew a
     * `stock_available` write, a product update, an unapproved hook, or a
     * replenishment table. They are cheap and they are the only thing that
     * notices a boundary being crossed by somebody who did not read the ADR.
     *
     * @return array<int, array<string, mixed>>
     */
    private function boundaryChecks(): array
    {
        $sources = $this->fulfillmentSources();
        $offenders = ['sa' => [], 'product' => [], 'hook' => [], 'entity' => []];

        foreach ($sources as $name => $code) {
            if (preg_match('/(INSERT\s+INTO|UPDATE|DELETE\s+FROM)[^;]{0,160}stock_available/i', $code)) {
                $offenders['sa'][] = $name;
            }

            if (preg_match('/(->update\s*\(\s*[\'"]product|UPDATE[^;]{0,80}`?' . preg_quote(_DB_PREFIX_, '/') . 'product`?\s+SET)/i', $code)) {
                $offenders['product'][] = $name;
            }

            if (preg_match('/->registerHook\s*\(/', $code) || preg_match('/public function hook[A-Z]/', $code)) {
                $offenders['hook'][] = $name;
            }

            /* Replenishment and settlement belong to P11 and P12. A class
               named for one appearing in P10's files means a phase boundary
               was crossed without anybody deciding to cross it. */
            if (preg_match('/\b(class|function)\s+\w*(Replenish|Settlement|Commission|Payout)\w*/i', $code)) {
                $offenders['entity'][] = $name;
            }
        }

        return [
            /* 47 */ $this->staticResult('p10_stock_available_write', self::SEVERITY_ERROR,
                count($offenders['sa']), implode(', ', $offenders['sa'])),
            /* 48 */ $this->staticResult('p10_product_modification', self::SEVERITY_ERROR,
                count($offenders['product']), implode(', ', $offenders['product'])),
            /* 49 */ $this->staticResult('p10_unapproved_hook', self::SEVERITY_ERROR,
                count($offenders['hook']), implode(', ', $offenders['hook'])),
            /* 50 */ $this->staticResult('p10_out_of_scope_entity', self::SEVERITY_ERROR,
                count($offenders['entity']), implode(', ', $offenders['entity'])),
        ];
    }

    /** @return array<string, string> */
    private function fulfillmentSources(): array
    {
        $paths = [
            'FulfillmentPlanningService' => '/src/Application/Fulfillment/FulfillmentPlanningService.php',
            'FulfillmentConsumptionService' => '/src/Application/Fulfillment/FulfillmentConsumptionService.php',
            'FulfillmentLifecycleService' => '/src/Application/Fulfillment/FulfillmentLifecycleService.php',
            'FulfillmentReconciliationService' => '/src/Application/Fulfillment/FulfillmentReconciliationService.php',
            'FulfillmentRepository' => '/src/Infrastructure/Persistence/FulfillmentRepository.php',
        ];

        $out = [];

        foreach ($paths as $name => $path) {
            $full = $this->moduleDir . $path;

            if (is_file($full)) {
                $out[$name] = (string) file_get_contents($full);
            }
        }

        return $out;
    }

    /* ═══════════════════════ Helpers ═══════════════════════ */

    /** @param string[] $values */
    private static function quoteList(array $values): string
    {
        return implode(',', array_map(static function (string $v): string {
            return '\'' . pSQL($v) . '\'';
        }, $values));
    }

    /** @return array{0:int, 1:string} */
    private function countAndSample(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        if (!is_array($rows) || $rows === []) {
            return [0, ''];
        }

        $sample = array_slice(array_map(static function (array $row): string {
            return (string) $row['v'];
        }, $rows), 0, self::SAMPLE_LIMIT);

        return [count($rows), implode(', ', $sample)];
    }

    private function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function result(string $key, string $severity, string $from, string $sampleColumn): array
    {
        $count = (int) $this->db->getValue('SELECT COUNT(*) ' . $from);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS('SELECT ' . $sampleColumn . ' ' . $from . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(static function (array $row) {
                    return (string) reset($row);
                }, $rows));
            }
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsFulfillments',
        ];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $count > 0 ? substr($sample, 0, 500) : '',
            'target' => 'AdminTsFulfillments',
        ];
    }
}
