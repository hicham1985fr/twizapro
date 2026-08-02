<?php
/**
 * TWIZA Solidarity — persistence for stock batches and the ledger.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE LEDGER IS APPEND-ONLY (ADR-053).                                   │
 * │                                                                         │
 * │  There is no updateMovement() and no deleteMovement() on this class,    │
 * │  and there must never be one. The only DELETE against the movement      │
 * │  table lives in deleteBatchCascadeForFixture(), which the CLI fixture   │
 * │  cleaner alone can reach and which refuses anything without the TEST-   │
 * │  marker.                                                                │
 * │                                                                         │
 * │  There is also no quantity column and no balance column anywhere. The   │
 * │  balance of anything is SUM(quantity_delta), computed on demand.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * This repository never writes to a PrestaShop table. In particular it never
 * writes to `stock_available` (ADR-061).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Geography\DeletionOutcome;
use Twiza\Solidarity\Domain\Stock\BatchStatus;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\StockValidator;

final class StockRepository
{
    public const TABLE_BATCH = 'ts_stock_batch';
    public const TABLE_MOVEMENT = 'ts_stock_movement';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    private function t(string $table): string
    {
        return _DB_PREFIX_ . $table;
    }

    /* ═══════════════════════════ Batch reads ═══════════════════════════ */

    /** @return array<string, mixed>|null */
    public function findBatch(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_BATCH) . '`
             WHERE `id_ts_stock_batch` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    public function batchIdByCode(string $code): int
    {
        $code = trim($code);

        if ($code === '') {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_ts_stock_batch` FROM `' . $this->t(self::TABLE_BATCH) . '`
             WHERE `code` = \'' . pSQL($code) . '\''
        );
    }

    public function countBatches(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE_BATCH) . '`');
    }

    public function countMovements(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE_MOVEMENT) . '`');
    }

    /**
     * Batches with their DERIVED balance and location count.
     *
     * The balance is a subquery, not a column. There is nowhere it could be
     * cached, which is the point.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchBatches(int $idLang, array $filters = []): array
    {
        $where = ['1'];

        if (!empty($filters['search'])) {
            $term = pSQL((string) $filters['search']);
            $where[] = '(b.`code` LIKE \'%' . $term . '%\''
                . ' OR b.`supplier_lot_reference` LIKE \'%' . $term . '%\''
                . ' OR o.`code` LIKE \'%' . $term . '%\''
                . ' OR pl.`name` LIKE \'%' . $term . '%\')';
        }

        if (!empty($filters['cooperative'])) {
            $where[] = 'b.`id_ts_cooperative_snapshot` = ' . (int) $filters['cooperative'];
        }
        if (!empty($filters['offer'])) {
            $where[] = 'b.`id_ts_cooperative_product_offer` = ' . (int) $filters['offer'];
        }
        if (!empty($filters['product'])) {
            $where[] = 'b.`id_product_snapshot` = ' . (int) $filters['product'];
        }
        if (!empty($filters['supply_mode'])) {
            $where[] = 'b.`supply_mode_snapshot` = \'' . pSQL((string) $filters['supply_mode']) . '\'';
        }
        if (!empty($filters['status'])) {
            $where[] = 'b.`status` = \'' . pSQL((string) $filters['status']) . '\'';
        }
        if (!empty($filters['expired'])) {
            $where[] = 'b.`expiry_date` IS NOT NULL AND b.`expiry_date` < CURDATE()';
        }

        $balance = '(SELECT COALESCE(SUM(m.`quantity_delta`), 0)
                     FROM `' . $this->t(self::TABLE_MOVEMENT) . '` m
                     WHERE m.`id_ts_stock_batch` = b.`id_ts_stock_batch`)';

        $locations = '(SELECT COUNT(DISTINCT m2.`id_ts_storage_location`)
                       FROM `' . $this->t(self::TABLE_MOVEMENT) . '` m2
                       WHERE m2.`id_ts_stock_batch` = b.`id_ts_stock_batch`)';

        if (!empty($filters['has_balance'])) {
            $where[] = $balance . ' > 0';
        }
        if (!empty($filters['zero_balance'])) {
            $where[] = $balance . ' = 0';
        }

        $rows = $this->db->executeS(
            'SELECT b.*, ' . $balance . ' AS `ledger_balance`, ' . $locations . ' AS `location_count`,
                    o.`code` AS `offer_code`, c.`legal_name` AS `cooperative_name`,
                    pl.`name` AS `product_name`, p.`id_product` AS `product_found`
             FROM `' . $this->t(self::TABLE_BATCH) . '` b
             LEFT JOIN `' . $this->t('ts_cooperative_product_offer') . '` o
                 ON o.`id_ts_cooperative_product_offer` = b.`id_ts_cooperative_product_offer`
             LEFT JOIN `' . $this->t('ts_cooperative') . '` c
                 ON c.`id_ts_cooperative` = b.`id_ts_cooperative_snapshot`
             LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = b.`id_product_snapshot`
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = b.`id_product_snapshot` AND pl.`id_lang` = ' . (int) $idLang . '
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY b.`created_at` DESC, b.`id_ts_stock_batch` DESC'
        );

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════════ Batch writes ═══════════════════════════ */

    /**
     * Create a batch with its economics frozen.
     *
     * Snapshots are written once and never rewritten: `updateBatch()` below
     * deliberately cannot touch a `*_snapshot` column (ADR-054).
     *
     * @param array<string, mixed> $data
     *
     * @return int the batch id, or 0 on failure
     */
    /**
     * What still points at one BATCH, from the reverse path.
     *
     * A return batch is identified by the return movements posted onto it, not
     * by a column somebody could edit.
     *
     * @return array<string, int>
     */
    public function returnBatchUsage(int $idBatch): array
    {
        $types = implode(',', array_map(static function (string $type): string {
            return '"' . pSQL($type) . '"';
        }, MovementType::returnTypes()));

        return ['return_movements' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
             WHERE `movement_type` IN (' . $types . ')
               AND `id_ts_stock_batch` = ' . (int) $idBatch)];
    }

    public function createBatch(array $data, ?int $employeeId = null): int
    {
        $now = date('Y-m-d H:i:s');

        $row = [
            'code' => pSQL((string) $data['code']),
            'id_ts_cooperative_product_offer' => (int) $data['id_ts_cooperative_product_offer'],
            'id_ts_cooperative_snapshot' => (int) $data['id_ts_cooperative_snapshot'],
            'id_product_snapshot' => (int) $data['id_product_snapshot'],
            'id_product_attribute_snapshot' => max(0, (int) ($data['id_product_attribute_snapshot'] ?? 0)),
            'purchase_price_snapshot' => StockValidator::formatPrice($data['purchase_price_snapshot']),
            'currency_iso_snapshot' => pSQL(strtoupper((string) $data['currency_iso_snapshot'])),
            'supply_mode_snapshot' => pSQL((string) $data['supply_mode_snapshot']),
            'supplier_lot_reference' => self::nullable($data['supplier_lot_reference'] ?? null),
            'production_date' => StockValidator::normaliseDate($data['production_date'] ?? null),
            'expiry_date' => StockValidator::normaliseDate($data['expiry_date'] ?? null),
            'status' => pSQL((string) ($data['status'] ?? BatchStatus::DRAFT)),
            'block_reason' => self::nullable($data['block_reason'] ?? null),
            'notes_internal' => self::nullable($data['notes_internal'] ?? null, true),
            'created_by_employee' => ($employeeId === null || $employeeId <= 0) ? null : (int) $employeeId,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        /* $null_values = true: PrestaShop otherwise writes '' for a PHP null,
           and a DATE column reads '' back as 0000-00-00 — a date rather than an
           absence. See P4_5_NULL_PERSISTENCE_AUDIT.md. */
        if (!$this->db->insert(self::TABLE_BATCH, $row, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Update the mutable part of a batch.
     *
     * The snapshot columns are absent from this method by design: they are the
     * frozen record of what was agreed, and nothing may rewrite them.
     */
    public function updateBatch(int $id, array $data): bool
    {
        if ($id <= 0) {
            return false;
        }

        $row = [
            'supplier_lot_reference' => self::nullable($data['supplier_lot_reference'] ?? null),
            'production_date' => StockValidator::normaliseDate($data['production_date'] ?? null),
            'expiry_date' => StockValidator::normaliseDate($data['expiry_date'] ?? null),
            'block_reason' => self::nullable($data['block_reason'] ?? null),
            'notes_internal' => self::nullable($data['notes_internal'] ?? null, true),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        return (bool) $this->db->update(
            self::TABLE_BATCH,
            $row,
            '`id_ts_stock_batch` = ' . (int) $id,
            0,
            true
        );
    }

    public function changeBatchStatus(int $id, string $status, ?string $blockReason = null): bool
    {
        if ($id <= 0 || !BatchStatus::isValid($status)) {
            return false;
        }

        $row = [
            'status' => pSQL($status),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        /* A block reason belongs to a block. Leaving a stale one on an
           unblocked batch would misrepresent its history. */
        $row['block_reason'] = $status === BatchStatus::BLOCKED
            ? self::nullable($blockReason)
            : null;

        return (bool) $this->db->update(
            self::TABLE_BATCH,
            $row,
            '`id_ts_stock_batch` = ' . (int) $id,
            0,
            true
        );
    }

    /* ═══════════════════════════ Ledger reads ═══════════════════════════ */

    /**
     * The balance of one batch, across every location.
     *
     * DERIVED. There is no stored value to disagree with this.
     */
    public function batchBalance(int $idBatch): int
    {
        if ($idBatch <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(`quantity_delta`), 0) FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `id_ts_stock_batch` = ' . (int) $idBatch
        );
    }

    /** The balance of one batch in one location. */
    public function batchLocationBalance(int $idBatch, int $idLocation): int
    {
        if ($idBatch <= 0 || $idLocation <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(`quantity_delta`), 0) FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `id_ts_stock_batch` = ' . (int) $idBatch . '
               AND `id_ts_storage_location` = ' . (int) $idLocation
        );
    }

    /**
     * Balances of one batch, per location.
     *
     * @return array<int, array{id_ts_storage_location: int, balance: int}>
     */
    public function balancesByLocation(int $idBatch): array
    {
        if ($idBatch <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT `id_ts_storage_location`, SUM(`quantity_delta`) AS `balance`
             FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `id_ts_stock_batch` = ' . (int) $idBatch . '
             GROUP BY `id_ts_storage_location`
             ORDER BY `id_ts_storage_location` ASC'
        );

        $out = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[] = [
                'id_ts_storage_location' => (int) $row['id_ts_storage_location'],
                'balance' => (int) $row['balance'],
            ];
        }

        return $out;
    }

    /** The balance attributable to one offer, across all of its batches. */
    public function offerBalance(int $idOffer): int
    {
        if ($idOffer <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(m.`quantity_delta`), 0)
             FROM `' . $this->t(self::TABLE_MOVEMENT) . '` m
             INNER JOIN `' . $this->t(self::TABLE_BATCH) . '` b
                 ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
             WHERE b.`id_ts_cooperative_product_offer` = ' . (int) $idOffer
        );
    }

    /** @return array<string, mixed>|null */
    public function findMovement(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `id_ts_stock_movement` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findMovementByIdempotencyKey(string $key): ?array
    {
        $key = trim($key);

        if ($key === '') {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `idempotency_key` = \'' . pSQL($key) . '\''
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The movements of one batch, oldest first, with a running balance.
     *
     * @return array<int, array<string, mixed>>
     */
    public function movementsOfBatch(int $idBatch): array
    {
        if ($idBatch <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `id_ts_stock_batch` = ' . (int) $idBatch . '
             ORDER BY `occurred_at` ASC, `id_ts_stock_movement` ASC'
        );

        $running = 0;
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $running += (int) $row['quantity_delta'];
            $row['running_balance'] = $running;
            $out[] = $row;
        }

        return $out;
    }

    /**
     * How many opening movements a batch already has.
     *
     * A batch has at most ONE logical opening (ADR-066). This is the query
     * that enforces it, and it is deliberately a count rather than a boolean
     * so a diagnostic can report *how many* when the invariant is broken.
     */
    public function openingCount(int $idBatch): int
    {
        if ($idBatch <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `id_ts_stock_batch` = ' . (int) $idBatch . '
               AND `movement_type` = \'' . pSQL(MovementType::OPENING_IN) . '\''
        );
    }

    /**
     * Every ORIGINAL movement sharing a correlation key.
     *
     * "Original" means it reverses nothing — a compensating movement carries
     * the same correlation only when it is itself part of a correction pair,
     * and must never be mistaken for a side of the transfer it corrects.
     *
     * @return array<int, array<string, mixed>>
     */
    public function movementsByCorrelation(string $correlation): array
    {
        $correlation = trim($correlation);

        if ($correlation === '') {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `correlation_key` = \'' . pSQL($correlation) . '\'
               AND `reverses_movement_id` IS NULL
             ORDER BY `id_ts_stock_movement` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The compensating movements already written for a correlation, if any.
     *
     * Used to answer a repeated correction request with the SAME result rather
     * than a refusal: asking twice is a retry, not an error (ADR-065).
     *
     * @return array<int, array<string, mixed>>
     */
    public function compensationsForCorrelation(string $correctionCorrelation): array
    {
        $correctionCorrelation = trim($correctionCorrelation);

        if ($correctionCorrelation === '') {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `correlation_key` = \'' . pSQL($correctionCorrelation) . '\'
               AND `reverses_movement_id` IS NOT NULL
             ORDER BY `id_ts_stock_movement` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** How many times a movement has already been reversed. */
    public function reversalCount(int $idMovement): int
    {
        if ($idMovement <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `reverses_movement_id` = ' . (int) $idMovement
        );
    }

    /* ═══════════════════════════ Usage guards ═══════════════════════════ */

    /**
     * What references this batch. The registration point for P6+.
     *
     * @return array<string, int>
     */
    /** Does a table exist yet? Schema 9 arrives after some installs. */
    private function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($this->t($table)) . '\'');

        return is_array($rows) && $rows !== [];
    }

    public function batchUsage(int $id): array
    {
        $usage = [];

        if ($id <= 0) {
            return $usage;
        }

        $usage['stock_movements'] = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `id_ts_stock_batch` = ' . (int) $id
        );

        /* P9: allocations, LIVE and HISTORICAL.

           Historical ones count too. A released reservation's allocations are
           kept deliberately — they are the record of what was held for whom
           (ADR-125) — and hard-deleting the batch underneath them would turn
           that record into a dangling id nobody can resolve. */
        if ($this->tableExists('ts_batch_allocation')) {
            $usage['batch_allocations'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $this->t('ts_batch_allocation') . '`
                 WHERE `id_ts_stock_batch` = ' . (int) $id
            );
        }

        /* P10: fulfillment allocations, for the same reason one step further
           on. A fulfillment allocation is the record of which units served a
           real order; the movements already pinned this batch, but a plan
           that was cancelled before any movement would otherwise leave
           nothing holding the batch in place. */
        /* P12: a settlement line is a financial record naming this batch as
           the economic source of what was sold. It outlives everything else
           here, and a batch it points at can never be hard-deleted. */
        if ($this->tableExists('ts_settlement_line')) {
            $usage['settlement_lines'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $this->t('ts_settlement_line') . '`
                 WHERE `id_ts_stock_batch` = ' . (int) $id
            );
        }

        if ($this->tableExists('ts_fulfillment_allocation')) {
            $usage['fulfillment_allocations'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $this->t('ts_fulfillment_allocation') . '`
                 WHERE `id_ts_stock_batch` = ' . (int) $id
            );
        }

        return $usage;
    }

    /**
     * Batches attributable to one offer.
     *
     * Registered into `OfferRepository::offerUsage()` so a fixture offer with
     * a batch cannot be removed.
     */
    /**
     * What still points at one MOVEMENT.
     *
     * New in P12. A settled movement is the evidence behind a payment; the
     * ledger is append-only anyway, and this makes the financial dependency
     * legible to a fixture cleanup that would otherwise remove it first.
     *
     * @return array<string, int>
     */
    public function movementUsage(int $id): array
    {
        $usage = [];

        if ($id <= 0) {
            return $usage;
        }

        if ($this->tableExists('ts_settlement_line')) {
            $usage['settlement_lines'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $this->t('ts_settlement_line') . '`
                 WHERE `id_ts_stock_movement` = ' . (int) $id
            );
        }

        /* P13 — a financial reversal names the return movement it credits, and
           one credit per movement is what stops the same physical return being
           paid for twice. That movement can never be removed (ADR-180). */
        if ($this->tableExists('ts_settlement_reversal')) {
            $usage['settlement_reversals'] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $this->t('ts_settlement_reversal') . '`
                 WHERE `id_ts_stock_movement_return` = ' . (int) $id
            );
        }

        return $usage;
    }

    public function batchesForOffer(int $idOffer): int
    {
        if ($idOffer <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->t(self::TABLE_BATCH) . '`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer
        );
    }

    /** Batches whose frozen cooperative snapshot points at this cooperative. */
    public function batchesForCooperative(int $idCooperative): int
    {
        if ($idCooperative <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->t(self::TABLE_BATCH) . '`
             WHERE `id_ts_cooperative_snapshot` = ' . (int) $idCooperative
        );
    }

    /**
     * Movements that ever touched this storage location.
     *
     * A location with ledger history can never be deleted, **even at a zero
     * balance** — removing it would orphan the movements that name it and make
     * the history unreadable.
     */
    public function movementsForLocation(int $idLocation): int
    {
        if ($idLocation <= 0) {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->t(self::TABLE_MOVEMENT) . '`
             WHERE `id_ts_storage_location` = ' . (int) $idLocation
        );
    }

    /* ═══════════════════════ Fixture cleanup only ═══════════════════════ */

    /**
     * Remove a batch and its movements.
     *
     * NOT reachable from the Back Office. This exists solely for the CLI
     * fixture cleaner, which refuses any code without the `TEST-` marker, and
     * it is the ONLY delete against the movement table in the whole module.
     *
     * Movements go first so no orphan can survive a partial failure.
     */
    public function deleteBatchCascadeForFixture(int $idBatch): DeletionOutcome
    {
        if ($idBatch <= 0) {
            return DeletionOutcome::notFound();
        }

        $this->db->execute('START TRANSACTION');

        try {
            /* executeS(): getValue()/getRow() append LIMIT 1, a syntax error
               after FOR UPDATE. */
            $locked = $this->db->executeS(
                'SELECT `id_ts_stock_batch`, `code` FROM `' . $this->t(self::TABLE_BATCH) . '`
                 WHERE `id_ts_stock_batch` = ' . (int) $idBatch . ' FOR UPDATE'
            );

            if (!is_array($locked) || $locked === []) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::notFound();
            }

            $movementsOk = $this->db->delete(
                self::TABLE_MOVEMENT,
                '`id_ts_stock_batch` = ' . (int) $idBatch
            );
            $batchOk = $this->db->delete(
                self::TABLE_BATCH,
                '`id_ts_stock_batch` = ' . (int) $idBatch
            );

            if ($movementsOk === false || $batchOk === false) {
                $this->db->execute('ROLLBACK');

                return DeletionOutcome::failed('The delete statement failed.');
            }

            $this->db->execute('COMMIT');

            return DeletionOutcome::deleted();
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return DeletionOutcome::failed($e->getMessage());
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function listBatchFixtures(string $prefix): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_ts_stock_batch`, `code`, `status`, `id_ts_cooperative_product_offer`
             FROM `' . $this->t(self::TABLE_BATCH) . '`
             WHERE `code` LIKE \'' . pSQL($prefix) . '%\'
             ORDER BY `code` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */

    /** Empty string means "absent", and absent means SQL NULL. */
    private static function nullable($value, bool $allowHtml = false): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : pSQL($value, $allowHtml);
    }
}
