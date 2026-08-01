<?php
/**
 * TWIZA Solidarity — reads and writes for reservations and allocations.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  free_to_reserve = ledger_balance − allocations of HOLDING reservations │
 * │                                                                         │
 * │  Two things make that sum trustworthy, and both are easy to get wrong:  │
 * │                                                                         │
 * │  1. A reservation whose `expires_at` has passed does NOT hold, whatever │
 * │     its status column still says. Trusting the column alone would let   │
 * │     an abandoned basket sterilise the last jar until a cron happened to │
 * │     run — so expiry is evaluated in the QUERY, against one instant the  │
 * │     caller supplies (ADR-119, ADR-123).                                 │
 * │                                                                         │
 * │  2. The read that decides must be the read that LOCKS. Computing a free │
 * │     quantity and then inserting against it is a race; two requests for  │
 * │     the last unit would both see one free and both take it.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * MASTER connection throughout. A replica read here would be a stale answer
 * to the one question that must not be stale.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Reservation\ReservationStatus;

final class ReservationRepository
{
    public const TABLE_RESERVATION = 'ts_stock_reservation';
    public const TABLE_ITEM = 'ts_stock_reservation_item';
    public const TABLE_ALLOCATION = 'ts_batch_allocation';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /* ═══════════════════════ Free to reserve ═══════════════════════ */

    /**
     * The SQL fragment that recognises a reservation which is HOLDING stock.
     *
     * Defined once and used by every query that subtracts, because two
     * spellings of "still holding" would eventually disagree — and the phase
     * before this one was entirely about two spellings of one policy
     * disagreeing (ADR-098).
     */
    public static function holdingCondition(string $alias, string $now): string
    {
        $statuses = implode(',', array_map(static function (string $s): string {
            return '\'' . pSQL($s) . '\'';
        }, ReservationStatus::holding()));

        /* Status AND clock. A row that says `active` but expired an hour ago
           holds nothing, and must not be counted as if it did. */
        return $alias . '.`reservation_status` IN (' . $statuses . ')
                AND ' . $alias . '.`expires_at` >= \'' . pSQL($now) . '\'';
    }

    /**
     * Every batch/location holding stock for this product, with what is free.
     *
     * ONE query. `balance` comes from the ledger, `reserved` from live
     * allocations, and `free` is the difference — computed in SQL so the two
     * halves cannot be read a moment apart.
     *
     * `FOR UPDATE` is applied by the caller through `lockCandidates()`; this
     * method is the read-only form used for reporting.
     *
     * @return array<int, array<string, mixed>>
     */
    public function candidates(
        int $idProduct,
        int $idProductAttribute,
        string $now,
        int $idSalesPoint = 0,
        bool $eligibleOnly = true
    ): array {
        $where = [
            'bt.`id_product_snapshot` = ' . (int) $idProduct,
            'bt.`id_product_attribute_snapshot` = ' . (int) $idProductAttribute,
        ];

        if ($idSalesPoint > 0) {
            $where[] = 'sl.`id_ts_sales_point` = ' . (int) $idSalesPoint;
        }

        if ($eligibleOnly) {
            /* The SAME eligibility P7A applies, expressed once here for the
               join. It is not a second policy: a batch that P7A would exclude
               must never be allocated, and a diagnostic re-checks every
               allocation against the canonical service (ADR-122). */
            $where[] = 'sl.`location_type` = \'sellable\'';
            $where[] = 'sl.`active` = 1';
            $where[] = 'sp.`status` = \'active\'';
            $where[] = 'sp.`active` = 1';
            $where[] = 'sp.`can_store_stock` = 1';
            $where[] = 'bt.`status` = \'open\'';
            $where[] = '(bt.`expiry_date` IS NULL OR bt.`expiry_date` >= \'' . pSQL(substr($now, 0, 10)) . '\')';
            $where[] = 'p.`id_product` IS NOT NULL';
        }

        $sql = 'SELECT
                    mv.`id_ts_stock_batch`,
                    mv.`id_ts_storage_location`,
                    bt.`code` AS `batch_code`,
                    bt.`expiry_date`,
                    bt.`created_at` AS `batch_created_at`,
                    bt.`id_ts_cooperative_snapshot`,
                    sl.`code` AS `location_code`,
                    sl.`id_ts_sales_point`,
                    sp.`code` AS `point_code`,
                    SUM(mv.`quantity_delta`) AS `balance`,
                    COALESCE(res.`reserved`, 0) AS `reserved`,
                    SUM(mv.`quantity_delta`) - COALESCE(res.`reserved`, 0) AS `free`
                FROM `' . _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT . '` mv
                INNER JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
                    ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                INNER JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                    ON sl.`id_ts_storage_location` = mv.`id_ts_storage_location`
                INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                    ON sp.`id_ts_sales_point` = sl.`id_ts_sales_point`
                LEFT JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = bt.`id_product_snapshot`
                /* Live allocations, per batch and location. A correlated
                   sub-select rather than a join, so a batch with no
                   reservation still appears with `reserved` = 0 instead of
                   dropping out of the result. */
                LEFT JOIN (
                    SELECT al.`id_ts_stock_batch`, al.`id_ts_storage_location`,
                           SUM(al.`allocated_quantity`) AS `reserved`
                    FROM `' . _DB_PREFIX_ . self::TABLE_ALLOCATION . '` al
                    INNER JOIN `' . _DB_PREFIX_ . self::TABLE_RESERVATION . '` r
                        ON r.`id_ts_stock_reservation` = al.`id_ts_stock_reservation`
                    WHERE ' . self::holdingCondition('r', $now) . '
                    GROUP BY al.`id_ts_stock_batch`, al.`id_ts_storage_location`
                ) res
                    ON res.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                   AND res.`id_ts_storage_location` = mv.`id_ts_storage_location`
                WHERE ' . implode(' AND ', $where) . '
                GROUP BY mv.`id_ts_stock_batch`, mv.`id_ts_storage_location`
                HAVING SUM(mv.`quantity_delta`) > 0
                ORDER BY bt.`id_ts_stock_batch` ASC, sl.`id_ts_storage_location` ASC';

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * Lock the batches and locations a reservation is about to touch.
     *
     * DETERMINISTIC ORDER, ascending by id, batches before locations. Two
     * requests taking the same rows in the same order queue behind each
     * other; two requests taking them in opposite orders deadlock. The order
     * is the whole protection, and it is asserted by a test (ADR-120).
     *
     * `executeS`, never `getRow`: PrestaShop appends `LIMIT 1` to `getRow`,
     * which lands after `FOR UPDATE` and is a syntax error.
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
                'SELECT `id_ts_stock_batch` FROM `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '`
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

    /**
     * Lock every reservation that currently holds any of these batches.
     *
     * Without this, a concurrent release could remove an allocation between
     * our count and our insert, and the arithmetic would be right about a
     * world that no longer existed.
     *
     * @param int[] $batchIds
     */
    public function lockAffectedReservations(array $batchIds, string $now): void
    {
        $batchIds = array_values(array_unique(array_filter(array_map('intval', $batchIds))));

        if ($batchIds === []) {
            return;
        }

        sort($batchIds);

        $this->db->executeS(
            'SELECT r.`id_ts_stock_reservation`
             FROM `' . _DB_PREFIX_ . self::TABLE_RESERVATION . '` r
             INNER JOIN `' . _DB_PREFIX_ . self::TABLE_ALLOCATION . '` al
                 ON al.`id_ts_stock_reservation` = r.`id_ts_stock_reservation`
             WHERE al.`id_ts_stock_batch` IN (' . implode(',', $batchIds) . ')
               AND ' . self::holdingCondition('r', $now) . '
             ORDER BY r.`id_ts_stock_reservation` ASC
             FOR UPDATE'
        );
    }

    /* ═══════════════════════ Reservations ═══════════════════════ */

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        if (!$this->db->insert(self::TABLE_RESERVATION, $data, true)) {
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

    /** @return array<string, mixed>|null */
    public function findByIdempotencyKey(string $key): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RESERVATION . '`
             WHERE `idempotency_key` = \'' . pSQL($key) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RESERVATION . '`
             WHERE `id_ts_stock_reservation` = ' . (int) $id
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** Locked, for confirmation and release. @return array<string, mixed>|null */
    public function findForUpdate(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RESERVATION . '`
             WHERE `id_ts_stock_reservation` = ' . (int) $id . '
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The live reservation for a context, if there is one.
     *
     * Expiry is evaluated here too: a past-due `active` row is not a live
     * reservation, and returning it would refuse a customer a new one on the
     * strength of a claim that has already lapsed.
     *
     * @return array<string, mixed>|null
     */
    public function findHoldingForContext(int $idContext, string $now, bool $lock = false): ?array
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RESERVATION . '` r
                WHERE r.`id_ts_cart_context` = ' . (int) $idContext . '
                  AND ' . self::holdingCondition('r', $now) . '
                ORDER BY r.`id_ts_stock_reservation` DESC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $rows = $this->db->executeS($sql);

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function itemsFor(int $idReservation): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ITEM . '`
             WHERE `id_ts_stock_reservation` = ' . (int) $idReservation . '
             ORDER BY `id_ts_stock_reservation_item` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array<string, mixed>> */
    public function allocationsFor(int $idReservation): array
    {
        $rows = $this->db->executeS(
            'SELECT al.*, bt.`code` AS `batch_code`, sl.`code` AS `location_code`
             FROM `' . _DB_PREFIX_ . self::TABLE_ALLOCATION . '` al
             LEFT JOIN `' . _DB_PREFIX_ . StockRepository::TABLE_BATCH . '` bt
                 ON bt.`id_ts_stock_batch` = al.`id_ts_stock_batch`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_storage_location` sl
                 ON sl.`id_ts_storage_location` = al.`id_ts_storage_location`
             WHERE al.`id_ts_stock_reservation` = ' . (int) $idReservation . '
             ORDER BY al.`allocation_rank` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Move a reservation to a new status.
     *
     * The transition is checked against the state machine FIRST, and the
     * WHERE pins the current status too — so two concurrent callers cannot
     * both believe they performed it.
     *
     * @param array<string, mixed> $extra
     */
    public function transition(int $id, string $from, string $to, array $extra = []): bool
    {
        if (!ReservationStatus::canTransition($from, $to)) {
            return false;
        }

        $data = array_merge($extra, [
            'reservation_status' => $to,
            'updated_at' => $extra['updated_at'] ?? date('Y-m-d H:i:s'),
        ]);

        $this->db->update(
            self::TABLE_RESERVATION,
            $data,
            '`id_ts_stock_reservation` = ' . (int) $id
                . ' AND `reservation_status` = \'' . pSQL($from) . '\'',
            0,
            true
        );

        return $this->db->Affected_Rows() > 0;
    }

    /**
     * Mark every past-due holding reservation as expired.
     *
     * Housekeeping for REPORTING only. Correctness never depended on it: every
     * query already treats a past-due row as holding nothing (ADR-123). What
     * this buys is a status column that matches reality, so the Back Office
     * and the diagnostics agree with the arithmetic.
     *
     * @return int how many were updated
     */
    public function expireOverdue(string $now, int $limit = 500): int
    {
        $statuses = implode(',', array_map(static function (string $s): string {
            return '\'' . pSQL($s) . '\'';
        }, ReservationStatus::holding()));

        /* CONFIRMED is deliberately included in `holding()`, but a confirmed
           reservation belongs to a real order and must NOT be expired out
           from under it — expiry applies to the ones nobody has ordered
           against yet. */
        $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_RESERVATION . '`
             SET `reservation_status` = \'' . pSQL(ReservationStatus::EXPIRED) . '\',
                 `released_at` = \'' . pSQL($now) . '\',
                 `release_reason` = \'expired\',
                 `updated_at` = \'' . pSQL($now) . '\'
             WHERE `reservation_status` = \'' . pSQL(ReservationStatus::ACTIVE) . '\'
               AND `reservation_status` IN (' . $statuses . ')
               AND `expires_at` < \'' . pSQL($now) . '\'
             LIMIT ' . max(1, (int) $limit)
        );

        return (int) $this->db->Affected_Rows();
    }

    /**
     * Reservations for the administration list.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(array $filters = [], int $limit = 50): array
    {
        $where = ['1'];

        if (!empty($filters['status'])) {
            $where[] = 'r.`reservation_status` = \'' . pSQL((string) $filters['status']) . '\'';
        }

        if (!empty($filters['sales_channel'])) {
            $where[] = 'r.`sales_channel` = \'' . pSQL((string) $filters['sales_channel']) . '\'';
        }

        if (!empty($filters['expired'])) {
            $where[] = 'r.`expires_at` < \'' . pSQL((string) ($filters['now'] ?? date('Y-m-d H:i:s'))) . '\'';
        }

        $rows = $this->db->executeS(
            'SELECT r.*, i.`id_product`, i.`id_product_attribute`,
                    i.`requested_quantity`, i.`reserved_quantity`, i.`unreserved_quantity`,
                    i.`reservation_result`, oc.`id_order`
             FROM `' . _DB_PREFIX_ . self::TABLE_RESERVATION . '` r
             LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_ITEM . '` i
                 ON i.`id_ts_stock_reservation` = r.`id_ts_stock_reservation`
             LEFT JOIN `' . _DB_PREFIX_ . OrderContextRepository::TABLE_ORDER_CONTEXT . '` oc
                 ON oc.`id_ts_order_context` = r.`id_ts_order_context`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY r.`id_ts_stock_reservation` DESC
             LIMIT ' . max(1, (int) $limit)
        );

        return is_array($rows) ? $rows : [];
    }

    public function countAll(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_RESERVATION . '`'
        );
    }

    /**
     * What still points at this reservation.
     *
     * A fulfillment copied this reservation's allocations, so the reservation
     * is the provenance of every unit that left for the order. Removing it
     * would leave the fulfillment unable to say where its plan came from.
     *
     * @return array<string, int>
     */
    public function reservationUsage(int $id): array
    {
        $usage = [];

        if ($id <= 0) {
            return $usage;
        }

        $fulfillments = _DB_PREFIX_ . 'ts_order_fulfillment';

        if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($fulfillments) . '\'')) {
            return $usage;
        }

        $usage['fulfillments'] = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $fulfillments . '`
             WHERE `id_ts_stock_reservation` = ' . (int) $id
        );

        $usage['fulfillment_items'] = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
             JOIN `' . $fulfillments . '` f
                 ON f.`id_ts_order_fulfillment` = fi.`id_ts_order_fulfillment`
             WHERE f.`id_ts_stock_reservation` = ' . (int) $id
        );

        return $usage;
    }

    /** A short, unique, human-quotable reference. */
    public function nextCode(string $now): string
    {
        return 'RSV-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(4)));
    }
}
