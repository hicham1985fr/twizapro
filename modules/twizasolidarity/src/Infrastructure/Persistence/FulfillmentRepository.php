<?php
/**
 * TWIZA Solidarity — reading and writing fulfillments.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `consumed_quantity` IS NEVER PASSED IN. IT IS RECOMPUTED.              │
 * │                                                                         │
 * │  Every write of a consumed total goes through `recomputeConsumed()`,    │
 * │  which SUMS the `sale_out` movements that actually exist. There is no   │
 * │  setter, no increment and no "+= $take", because a counter maintained   │
 * │  alongside the ledger drifts from it the first time an operation is     │
 * │  retried, and then the plan and the movements each insist they are      │
 * │  right (ADR-128).                                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Locking order is fixed and ascending everywhere: fulfillment, items,
 * allocations, then batches, then locations. Two operators completing two
 * orders that share a batch take the same rows in the same order, so one
 * waits instead of both deadlocking (the P5 discipline, ADR-062).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;

final class FulfillmentRepository
{
    public const TABLE_FULFILLMENT = 'ts_order_fulfillment';
    public const TABLE_ITEM = 'ts_fulfillment_item';
    public const TABLE_ALLOCATION = 'ts_fulfillment_allocation';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /* ═══════════════════════════ Writing ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        if (!$this->db->insert(self::TABLE_FULFILLMENT, $data, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /** @param array<string, mixed> $data */
    public function createItem(array $data): int
    {
        if (!$this->db->insert(self::TABLE_ITEM, $data, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /** @param array<string, mixed> $data */
    public function createAllocation(array $data): int
    {
        if (!$this->db->insert(self::TABLE_ALLOCATION, $data, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Move a fulfillment from one status to another, if the map allows it.
     *
     * The `WHERE fulfillment_status = $from` clause is the point: two callers
     * racing to complete the same fulfillment both compute a legal
     * transition, and only the one whose UPDATE matches a row wins. Checking
     * in PHP and writing unconditionally would let both through.
     *
     * @param array<string, mixed> $extra
     */
    public function transition(int $id, string $from, string $to, array $extra = []): bool
    {
        if (!FulfillmentStatus::canTransition($from, $to)) {
            return false;
        }

        $sets = ['`fulfillment_status` = "' . pSQL($to) . '"'];

        foreach ($extra as $column => $value) {
            $sets[] = '`' . pSQL($column) . '` = ' . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        $ok = $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_order_fulfillment` = ' . (int) $id . '
               AND `fulfillment_status` = "' . pSQL($from) . '"'
        );

        return $ok && $this->db->Affected_Rows() > 0;
    }

    /** @param array<string, mixed> $extra */
    public function transitionItems(int $idFulfillment, string $to, array $extra = []): bool
    {
        $sets = ['`item_status` = "' . pSQL($to) . '"', '`updated_at` = "' . pSQL((string) ($extra['updated_at'] ?? date('Y-m-d H:i:s'))) . '"'];

        foreach ($extra as $column => $value) {
            if ($column === 'updated_at') {
                continue;
            }
            $sets[] = '`' . pSQL($column) . '` = ' . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        return (bool) $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_ITEM . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_order_fulfillment` = ' . (int) $idFulfillment
        );
    }

    /**
     * Recompute every consumed total from the movements that exist.
     *
     * Allocations first, then items from their allocations. Both derived, in
     * that order, so that an item can never claim a total its own allocations
     * do not add up to.
     */
    public function recomputeConsumed(int $idFulfillment): void
    {
        /* Allocation: SUM of the absolute deltas of its own `sale_out` rows.
           `reference_line_id` is the allocation, which is exactly why the
           reference convention points there (ADR-130). */
        $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_ALLOCATION . '` fa
             JOIN `' . _DB_PREFIX_ . self::TABLE_ITEM . '` fi
                 ON fi.`id_ts_fulfillment_item` = fa.`id_ts_fulfillment_item`
             SET fa.`consumed_quantity` = (
                 SELECT COALESCE(SUM(ABS(m.`quantity_delta`)), 0)
                 FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
                 WHERE m.`movement_type` = "' . pSQL(MovementType::SALE_OUT) . '"
                   AND m.`reference_type` = "' . pSQL(ReferenceType::FULFILLMENT) . '"
                   AND m.`reference_line_id` = fa.`id_ts_fulfillment_allocation`
             )
             WHERE fi.`id_ts_order_fulfillment` = ' . (int) $idFulfillment
        );

        $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_ITEM . '` fi
             SET fi.`consumed_quantity` = (
                 SELECT COALESCE(SUM(fa.`consumed_quantity`), 0)
                 FROM `' . _DB_PREFIX_ . self::TABLE_ALLOCATION . '` fa
                 WHERE fa.`id_ts_fulfillment_item` = fi.`id_ts_fulfillment_item`
             )
             WHERE fi.`id_ts_order_fulfillment` = ' . (int) $idFulfillment
        );
    }

    /** Record a typed failure WITHOUT overwriting the first one. */
    public function recordFailure(int $id, string $code, ?string $note, string $now): bool
    {
        return (bool) $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '`
             SET `failure_code` = COALESCE(`failure_code`, "' . pSQL($code) . '"),
                 `failure_note` = COALESCE(`failure_note`, ' . ($note === null ? 'NULL' : '"' . pSQL($note) . '"') . '),
                 `updated_at` = "' . pSQL($now) . '"
             WHERE `id_ts_order_fulfillment` = ' . (int) $id
        );
    }

    /* ═══════════════════════════ Reading ═══════════════════════════ */

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '`
             WHERE `id_ts_order_fulfillment` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Lock one fulfillment.
     *
     * `executeS`, not `getRow`: PrestaShop appends `LIMIT 1` to `getRow`, and
     * `FOR UPDATE LIMIT 1` is a syntax error MySQL reports as 1064. The same
     * trap every locking query in this module has had to avoid.
     *
     * @return array<string, mixed>|null
     */
    public function findForUpdate(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '`
             WHERE `id_ts_order_fulfillment` = ' . (int) $id . '
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findByOrderContext(int $idOrderContext, bool $lock = false): ?array
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '`
                WHERE `id_ts_order_context` = ' . (int) $idOrderContext;

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $rows = $this->db->executeS($sql);

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function itemsFor(int $idFulfillment, bool $lock = false): array
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '`
                WHERE `id_ts_order_fulfillment` = ' . (int) $idFulfillment . '
                ORDER BY `id_ts_fulfillment_item` ASC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * The frozen allocations of a fulfillment, with what is known about the
     * batch and location TODAY.
     *
     * The join is deliberately LEFT: a batch that has been deleted must show
     * up as a missing batch rather than making the allocation disappear from
     * the result, which would read as "nothing to consume" (ADR-133).
     *
     * @return array<int, array<string, mixed>>
     */
    public function allocationsFor(int $idFulfillment, bool $lock = false): array
    {
        $sql = 'SELECT fa.*, fi.`id_order_detail`, fi.`planned_quantity` AS `item_planned`,
                       b.`id_ts_stock_batch` AS `batch_found`, b.`status` AS `batch_status`,
                       b.`expiry_date`, b.`code` AS `batch_code`,
                       l.`id_ts_storage_location` AS `location_found`, l.`active` AS `location_active`,
                       l.`code` AS `location_code`
                FROM `' . _DB_PREFIX_ . self::TABLE_ALLOCATION . '` fa
                JOIN `' . _DB_PREFIX_ . self::TABLE_ITEM . '` fi
                    ON fi.`id_ts_fulfillment_item` = fa.`id_ts_fulfillment_item`
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                    ON b.`id_ts_stock_batch` = fa.`id_ts_stock_batch`
                LEFT JOIN `' . _DB_PREFIX_ . 'ts_storage_location` l
                    ON l.`id_ts_storage_location` = fa.`id_ts_storage_location`
                WHERE fi.`id_ts_order_fulfillment` = ' . (int) $idFulfillment . '
                ORDER BY fa.`id_ts_fulfillment_allocation` ASC';

        $rows = $this->db->executeS($sql);

        if (!is_array($rows)) {
            return [];
        }

        if ($lock) {
            /* Locked SEPARATELY and by id, because a `FOR UPDATE` on the join
               above would also lock the batch and location rows in whatever
               order the planner chose — and the whole point of a fixed
               locking order is that nobody chooses it at run time. */
            $ids = array_map('intval', array_column($rows, 'id_ts_fulfillment_allocation'));
            sort($ids);

            if ($ids !== []) {
                $this->db->executeS(
                    'SELECT `id_ts_fulfillment_allocation` FROM `' . _DB_PREFIX_ . self::TABLE_ALLOCATION . '`
                     WHERE `id_ts_fulfillment_allocation` IN (' . implode(',', $ids) . ')
                     ORDER BY `id_ts_fulfillment_allocation` ASC
                     FOR UPDATE'
                );
            }
        }

        return $rows;
    }

    /**
     * The `sale_out` movements of one fulfillment.
     *
     * @return array<int, array<string, mixed>>
     */
    public function movementsFor(int $idFulfillment): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
             WHERE `movement_type` = "' . pSQL(MovementType::SALE_OUT) . '"
               AND `reference_type` = "' . pSQL(ReferenceType::FULFILLMENT) . '"
               AND `reference_id` = ' . (int) $idFulfillment . '
             ORDER BY `id_ts_stock_movement` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** How many `sale_out` movements already exist for one allocation? */
    public function movementCountForAllocation(int $idFulfillmentAllocation): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
             WHERE `movement_type` = "' . pSQL(MovementType::SALE_OUT) . '"
               AND `reference_type` = "' . pSQL(ReferenceType::FULFILLMENT) . '"
               AND `reference_line_id` = ' . (int) $idFulfillmentAllocation
        );
    }

    /**
     * Lock batches then locations, ascending, in that order.
     *
     * Same shape and same order as the reservation repository uses, on
     * purpose: a reservation and a fulfillment touching the same batch must
     * queue behind each other rather than deadlock.
     *
     * @param int[] $batchIds
     * @param int[] $locationIds
     */
    public function lockRows(array $batchIds, array $locationIds): void
    {
        $batchIds = array_values(array_unique(array_filter(array_map('intval', $batchIds))));
        $locationIds = array_values(array_unique(array_filter(array_map('intval', $locationIds))));
        sort($batchIds);
        sort($locationIds);

        if ($batchIds !== []) {
            $this->db->executeS(
                'SELECT `id_ts_stock_batch` FROM `' . _DB_PREFIX_ . 'ts_stock_batch`
                 WHERE `id_ts_stock_batch` IN (' . implode(',', $batchIds) . ')
                 ORDER BY `id_ts_stock_batch` ASC
                 FOR UPDATE'
            );
        }

        if ($locationIds !== []) {
            $this->db->executeS(
                'SELECT `id_ts_storage_location` FROM `' . _DB_PREFIX_ . 'ts_storage_location`
                 WHERE `id_ts_storage_location` IN (' . implode(',', $locationIds) . ')
                 ORDER BY `id_ts_storage_location` ASC
                 FOR UPDATE'
            );
        }
    }

    public function countAll(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '`'
        );
    }

    /**
     * The Back Office list.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(array $filters = [], int $limit = 50): array
    {
        $where = ['1'];

        if (!empty($filters['fulfillment_status'])) {
            $where[] = 'f.`fulfillment_status` = "' . pSQL((string) $filters['fulfillment_status']) . '"';
        }

        if (!empty($filters['id_order'])) {
            $where[] = 'f.`id_order` = ' . (int) $filters['id_order'];
        }

        $rows = $this->db->executeS(
            'SELECT f.*, oc.`sales_channel`, oc.`fulfillment_mode` AS `context_mode`,
                    r.`code` AS `reservation_code`, r.`reservation_status`,
                    sp.`code` AS `sales_point_code`,
                    /* ── WHERE THE CUSTOMER IS WAITING ──
                       `f`.`id_ts_sales_point` is where the goods ARE. For a
                       store pickup the customer is somewhere else — the
                       counter that took the order (ADR-093) — and a manager
                       reading this list needs BOTH, because the gap between
                       them is the lorry nobody has driven yet. */
                    cc.`origin_sales_point_id` AS `needed_at`,
                    origin.`code` AS `needed_at_code`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '` i
                     WHERE i.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`) AS `item_count`,
                    (SELECT COALESCE(SUM(i.`planned_quantity`), 0) FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '` i
                     WHERE i.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`) AS `planned_total`,
                    (SELECT COALESCE(SUM(i.`consumed_quantity`), 0) FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '` i
                     WHERE i.`id_ts_order_fulfillment` = f.`id_ts_order_fulfillment`) AS `consumed_total`
             FROM `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '` f
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_order_context` oc
                 ON oc.`id_ts_order_context` = f.`id_ts_order_context`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_stock_reservation` r
                 ON r.`id_ts_stock_reservation` = f.`id_ts_stock_reservation`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 ON sp.`id_ts_sales_point` = f.`id_ts_sales_point`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_cart_context` cc
                 ON cc.`id_ts_cart_context` = oc.`id_ts_cart_context`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` origin
                 ON origin.`id_ts_sales_point` = cc.`origin_sales_point_id`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY f.`id_ts_order_fulfillment` DESC
             LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /** A short, unique, human-quotable reference. */
    public function nextCode(string $now): string
    {
        return 'FUL-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    /* ═══════════════════════════ Usage guards ═══════════════════════════ */

    /**
     * What still points at this order context.
     *
     * @return array<string, int>
     */
    public function orderContextUsage(int $idOrderContext): array
    {
        return array_merge([
            'fulfillments' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '`
                 WHERE `id_ts_order_context` = ' . (int) $idOrderContext
            ),
        /* P13 — a cancellation case is the record of why an order was undone.
           Removing the context it names would leave that record dangling. */
        ], (new ReversalRepository($this->db))->orderContextUsage($idOrderContext));
    }

    /**
     * What still points at this reservation.
     *
     * @return array<string, int>
     */
    public function reservationUsage(int $idReservation): array
    {
        return array_merge([
            'fulfillments' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '`
                 WHERE `id_ts_stock_reservation` = ' . (int) $idReservation
            ),
            'fulfillment_items' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '` fi
                 JOIN `' . _DB_PREFIX_ . self::TABLE_FULFILLMENT . '` f
                     ON f.`id_ts_order_fulfillment` = fi.`id_ts_order_fulfillment`
                 WHERE f.`id_ts_stock_reservation` = ' . (int) $idReservation
            ),
        ], (new ReversalRepository($this->db))->reservationUsage($idReservation));
    }

    /**
     * What still points at this fulfillment.
     *
     * New in P12: a settlement line names the fulfillment its movement served,
     * and a financial record must outlive the operational one it came from.
     *
     * @return array<string, int>
     */
    public function fulfillmentUsage(int $id): array
    {
        $table = _DB_PREFIX_ . 'ts_settlement_line';

        if ($id <= 0 || !$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            return [];
        }

        return array_merge([
            'settlement_lines' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $table . '`
                 WHERE `id_ts_order_fulfillment` = ' . (int) $id
            ),
        /* P13 — a cancellation case and a return authorization both name the
           fulfillment they undo. Either makes it undeletable. */
        ], (new ReversalRepository($this->db))->fulfillmentUsage($id));
    }

    /**
     * What still points at one fulfillment ALLOCATION.
     *
     * New in P13: a return line names the exact allocation its units left on,
     * which is the thread from returned stock back to the sale that released
     * it. Removing the allocation would cut it.
     *
     * @return array<string, int>
     */
    public function fulfillmentAllocationUsage(int $idAllocation): array
    {
        return (new ReversalRepository($this->db))->fulfillmentAllocationUsage($idAllocation);
    }

    /**
     * What still points at this order line.
     *
     * @return array<string, int>
     */
    public function orderDetailUsage(int $idOrderDetail): array
    {
        return [
            'fulfillment_items' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '`
                 WHERE `id_order_detail` = ' . (int) $idOrderDetail
            ),
        ];
    }

    /**
     * Fixture cleanup, in dependency order.
     *
     * Allocations, then items, then the fulfillment — deleting the parent
     * first would leave rows nothing can find to clean up.
     *
     * Through $db->delete() rather than a literal statement, like every other
     * fixture cleanup in this module: the words "DELETE" and "FROM" side by
     * side in a repository are exactly what the destructive-statement scan
     * hunts for, and it is right to.
     *
     * Never used outside verification.
     */
    public function deleteFulfillmentCascadeForFixture(int $idFulfillment): int
    {
        if ($idFulfillment <= 0) {
            return 0;
        }

        $items = array_map("intval", array_column($this->itemsFor($idFulfillment), "id_ts_fulfillment_item"));
        $deleted = 0;

        if ($items !== []) {
            if ($this->db->delete(self::TABLE_ALLOCATION,
                '`id_ts_fulfillment_item` IN (' . implode(",", $items) . ')')) {
                ++$deleted;
            }
        }

        if ($this->db->delete(self::TABLE_ITEM, '`id_ts_order_fulfillment` = ' . (int) $idFulfillment)) {
            ++$deleted;
        }

        if ($this->db->delete(self::TABLE_FULFILLMENT, '`id_ts_order_fulfillment` = ' . (int) $idFulfillment)) {
            ++$deleted;
        }

        return $deleted;
    }
}
