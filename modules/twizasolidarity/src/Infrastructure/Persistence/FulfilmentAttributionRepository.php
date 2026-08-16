<?php
/**
 * TWIZA Solidarity — reading who fulfilled what, out of evidence already written.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A READ MODEL. IT WRITES NOTHING, AND IT ADDS NO TABLE.                │
 * │                                                                        │
 * │  The chain it walks is immutable end to end:                           │
 * │                                                                        │
 * │    ts_fulfillment_item          the fulfilled order line               │
 * │      → ts_fulfillment_allocation.id_ts_stock_batch     NOT NULL        │
 * │        → ts_stock_batch.id_ts_cooperative_snapshot     NOT NULL,       │
 * │                                                        INSERT-ONLY     │
 * │                                                                        │
 * │  NOT ONE JOIN TOUCHES `ts_cooperative_product_offer`. The offer is     │
 * │  mutable — its owner, price and terms can all change — so reaching it  │
 * │  for a historical answer would let today's catalogue restate who       │
 * │  fulfilled an order last spring, and the restatement would look like   │
 * │  a correction.                                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE GRAIN IS THE ALLOCATION, NOT THE ORDER
 *
 * One order line's units can be drawn from two batches belonging to two
 * different cooperatives. Answering per order — or even per line — would force
 * one of them to be dropped, and the one dropped would be whichever the query
 * happened to reach second. The allocation is the finest grain at which the
 * evidence is unambiguous, and it carries its own consumed quantity.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfilmentAttribution;
use Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecution;
use Twiza\Solidarity\Domain\Stock\MovementType;

final class FulfilmentAttributionRepository
{
    public const VERSION = 'p17d3-fulfilment-attribution-repository-1.0.0';

    /** @var \Db */
    private $db;

    /** @var array<string,bool> */
    private $tableExists = [];

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /**
     * Every attributable consumption for one order, finest grain first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function forOrder(int $idOrder): array
    {
        if ($idOrder <= 0 || !$this->chainExists()) {
            return [];
        }

        return $this->read('f.`id_order` = ' . (int) $idOrder);
    }

    /**
     * The same, for one order line.
     *
     * @return array<int,array<string,mixed>>
     */
    public function forOrderLine(int $idOrderDetail): array
    {
        if ($idOrderDetail <= 0 || !$this->chainExists()) {
            return [];
        }

        return $this->read('fi.`id_order_detail` = ' . (int) $idOrderDetail);
    }

    /**
     * The walk itself.
     *
     * Every column here comes from a row that cannot be restated: the
     * fulfilment item, its allocation, and the batch's receipt-time snapshot.
     *
     * @return array<int,array<string,mixed>>
     */
    private function read(string $where): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT fa.`id_ts_fulfillment_allocation` AS id_allocation,
                    fi.`id_ts_fulfillment_item`       AS id_item,
                    f.`id_ts_order_fulfillment`        AS id_fulfilment,
                    f.`id_order`                       AS id_order,
                    fi.`id_order_detail`               AS id_order_detail,
                    fi.`id_product_snapshot`           AS id_product,
                    fa.`id_ts_stock_batch`             AS id_batch,

                    /* THE ATTRIBUTION. Captured when the stock was received,
                       never rewritten, and reached without touching the
                       offer. */
                    b.`id_ts_cooperative_snapshot`     AS id_cooperative,
                    b.`supply_mode_snapshot`           AS supply_mode,

                    fa.`consumed_quantity`             AS attributed_quantity,
                    fi.`consumed_quantity`             AS item_consumed_quantity,
                    fi.`item_status`                   AS item_status,
                    f.`fulfillment_status`             AS fulfilment_status,
                    f.`completed_at`                   AS completed_at,
                    fi.`completed_at`                  AS item_completed_at
               FROM `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
               INNER JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
                       ON fi.`id_ts_fulfillment_item` = fa.`id_ts_fulfillment_item`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
                       ON f.`id_ts_order_fulfillment` = fi.`id_ts_order_fulfillment`
               INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                       ON b.`id_ts_stock_batch` = fa.`id_ts_stock_batch`
              WHERE ' . $where . '
              ORDER BY fa.`id_ts_fulfillment_allocation` ASC');

        $out = [];

        foreach ($rows as $row) {
            $idCooperative = (int) $row['id_cooperative'];
            $assigned = $this->assignedCooperativeForLine((int) $row['id_order_detail']);

            $out[] = [
                'id_allocation' => (int) $row['id_allocation'],
                'id_item' => (int) $row['id_item'],
                'id_fulfilment' => (int) $row['id_fulfilment'],
                'id_order' => (int) $row['id_order'],
                'id_order_detail' => (int) $row['id_order_detail'],
                'id_product' => (int) $row['id_product'],
                'id_batch' => (int) $row['id_batch'],

                'id_cooperative' => $idCooperative > 0 ? $idCooperative : null,
                'evidence_kind' => FulfilmentAttribution::EVIDENCE_STOCK_BATCH_CONSUMED,
                'evidence_meaning' => FulfilmentAttribution::meaningOf(
                    FulfilmentAttribution::EVIDENCE_STOCK_BATCH_CONSUMED),

                'supply_mode' => (string) $row['supply_mode'],
                'attributed_quantity' => (int) $row['attributed_quantity'],
                'item_consumed_quantity' => (int) $row['item_consumed_quantity'],
                'item_status' => (string) $row['item_status'],
                'fulfilment_status' => (string) $row['fulfilment_status'],
                'completed_at' => $row['item_completed_at'] ?? $row['completed_at'],

                /* Measured, never acted upon. */
                'assigned_cooperative' => $assigned,
                'consistency' => FulfilmentAttribution::compare($assigned, $idCooperative),

                /* P17-D4 — WHO PERFORMED IT, kept apart from whose goods it
                   was. No sales point belongs to a cooperative and no
                   cooperative has a fulfilment action, so the executing party
                   is the platform and the executing COOPERATIVE is null. That
                   is not a mismatch; it is the shape of the workflow. */
                'executor_kind' => FulfilmentExecution::EXECUTOR_PLATFORM,
                'executing_cooperative' => null,
                'supply_vs_executor' => FulfilmentExecution::compareSupplyToExecutor(
                    $idCooperative > 0 ? $idCooperative : null, null),
                'assignment_vs_executor' => FulfilmentExecution::compareAssignmentToExecutor(
                    $assigned, null),

                /* And WHO RECORDED it, which is a different claim entirely. */
                'recorder' => $this->recorderForAllocation((int) $row['id_allocation']),

                'attribution_version' => FulfilmentAttribution::VERSION,
                'execution_version' => FulfilmentExecution::VERSION,
            ];
        }

        return $out;
    }

    /**
     * Who RECORDED the completion of this consumption, from the ledger.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  READ FROM `ts_stock_movement`, WHICH IS APPEND-ONLY.          │
     * │                                                                │
     * │  `consume()` posts a SALE_OUT carrying the employee who        │
     * │  asserted that goods left the building, referenced back to the │
     * │  fulfilment and the exact allocation. That row is never        │
     * │  updated, so the recorder is as durable as the consumption.    │
     * │                                                                │
     * │  It says WHO PRESSED COMPLETE. It does not say who performed   │
     * │  the physical work — see FulfilmentExecution.                  │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<string,mixed>|null
     */
    public function recorderForAllocation(int $idAllocation): ?array
    {
        if ($idAllocation <= 0 || !$this->tableExists('ts_stock_movement')) {
            return null;
        }

        $rows = (array) $this->db->executeS(
            'SELECT `actor_type`, `actor_id`, `occurred_at`, `movement_type`
               FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
              WHERE `reference_line_id` = ' . (int) $idAllocation . '
                AND `movement_type` = \'' . pSQL(MovementType::SALE_OUT) . '\'
              ORDER BY `id_ts_stock_movement` ASC');

        if ($rows === []) {
            return null;
        }

        return [
            'recorder_type' => (string) $rows[0]['actor_type'],
            'recorder_id' => $rows[0]['actor_id'] === null ? null : (int) $rows[0]['actor_id'],
            'recorded_at' => (string) $rows[0]['occurred_at'],
        ];
    }

    /**
     * Which cooperative was CHOSEN for this line, if any.
     *
     * Deliberately separate from the fulfilment evidence, and deliberately
     * allowed to disagree with it: an assignment records a decision, a batch
     * records what left the shelf, and forcing them to agree would destroy
     * the only signal that they ever did not.
     */
    public function assignedCooperativeForLine(int $idOrderDetail): ?int
    {
        if (!$this->tableExists('ts_order_line_assignment')) {
            return null;
        }

        $proving = [];

        foreach (AssignmentStatus::all() as $status) {
            if (AssignmentStatus::provesInvolvement($status)) {
                $proving[] = '\'' . pSQL($status) . '\'';
            }
        }

        $id = $this->db->getValue(
            'SELECT `id_ts_cooperative`
               FROM `' . _DB_PREFIX_ . 'ts_order_line_assignment`
              WHERE `id_order_detail` = ' . (int) $idOrderDetail . '
                AND `assignment_status` IN (' . implode(',', $proving) . ')
              ORDER BY `active_line_key` IS NULL ASC, `id_ts_order_line_assignment` DESC');

        return ($id === false || $id === null || (int) $id <= 0) ? null : (int) $id;
    }

    /**
     * How much of the store's fulfilment history is attributable at all.
     *
     * Reports PROVABLE and RECONSTRUCTABLE separately, because §16 turns on
     * the difference and a single "attributable" number would hide it.
     *
     * @return array<string,int>
     */
    public function coverage(): array
    {
        if (!$this->chainExists()) {
            return ['fulfilment_items' => 0, 'allocations' => 0,
                'provable_from_batch_snapshot' => 0, 'without_allocation' => 0];
        }

        $items = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_fulfillment_item`');

        $allocations = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_fulfillment_allocation`');

        /* Provable: the allocation resolves to a batch carrying a cooperative.
           The columns are NOT NULL, so this should equal `allocations` — and
           the check exists so that a schema change making it not so is
           visible rather than silently halving the evidence. */
        $provable = (int) $this->db->getValue(
            'SELECT COUNT(*)
               FROM `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
               INNER JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                       ON b.`id_ts_stock_batch` = fa.`id_ts_stock_batch`
              WHERE b.`id_ts_cooperative_snapshot` > 0');

        /* A fulfilled item with no allocation would be execution nobody can
           attribute — the made-to-order gap, if it ever materialises. */
        $orphanItems = (int) $this->db->getValue(
            'SELECT COUNT(*)
               FROM `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
                      ON fa.`id_ts_fulfillment_item` = fi.`id_ts_fulfillment_item`
              WHERE fa.`id_ts_fulfillment_allocation` IS NULL');

        return [
            'fulfilment_items' => $items,
            'allocations' => $allocations,
            'provable_from_batch_snapshot' => $provable,
            'without_allocation' => $orphanItems,
        ];
    }

    private function chainExists(): bool
    {
        return $this->tableExists('ts_fulfillment_allocation')
            && $this->tableExists('ts_fulfillment_item')
            && $this->tableExists('ts_order_fulfillment')
            && $this->tableExists('ts_stock_batch');
    }

    private function tableExists(string $table): bool
    {
        if (array_key_exists($table, $this->tableExists)) {
            return $this->tableExists[$table];
        }

        return $this->tableExists[$table] = (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM information_schema.`TABLES`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` = \'' . pSQL(_DB_PREFIX_ . $table) . '\'');
    }
}
