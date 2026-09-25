<?php
/**
 * TWIZA Solidarity — read-only integrity checks for the stock ledger.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SELECT ONLY. NOTHING HERE REPAIRS ANYTHING.                            │
 * │                                                                         │
 * │  A ledger that could be silently corrected is not a ledger. Every       │
 * │  check reports; a human decides, and the correction is itself a new     │
 * │  movement (ADR-062).                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Stock\ActorType;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;
use Twiza\Solidarity\Domain\Stock\BatchStatus;
use Twiza\Solidarity\Domain\Stock\IdempotencyKey;
use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;

final class StockIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    public const FIXTURE_PREFIX = 'TEST-';

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    /**
     * The module's own source, read once for the whole request (ADR-199).
     *
     * @var ModuleSourceIndex
     */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?: \Db::getInstance(_PS_USE_SQL_SLAVE_);
        $this->source = $source ?: ModuleSourceIndex::shared();
    }

    /**
     * Returns an empty set before schema 5 exists, so the health page keeps
     * rendering on an installation that has not been upgraded.
     *
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        if (!$this->tableExists(StockRepository::TABLE_BATCH)) {
            return [];
        }

        return array_merge(
            $this->batchChecks(),
            $this->movementChecks(),
            $this->transferChecks(),
            $this->openingChecks(),
            $this->balanceChecks(),
            $this->guardChecks()
        );
    }

    /* ═══════════════════════════ Batch ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function batchChecks(): array
    {
        $b = $this->batches();
        $o = _DB_PREFIX_ . 'ts_cooperative_product_offer';

        return [
            /* 1 */ $this->result('stock_batch_without_offer', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt LEFT JOIN `' . $o . '` o
                 ON o.`id_ts_cooperative_product_offer` = bt.`id_ts_cooperative_product_offer`
                 WHERE o.`id_ts_cooperative_product_offer` IS NULL'),

            /* 2 */ $this->result('stock_batch_cooperative_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt INNER JOIN `' . $o . '` o
                 ON o.`id_ts_cooperative_product_offer` = bt.`id_ts_cooperative_product_offer`
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = bt.`id_ts_cooperative_snapshot`
                 WHERE c.`id_ts_cooperative` IS NULL'),

            /* 3 */ $this->result('stock_batch_product_missing', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt LEFT JOIN `' . _DB_PREFIX_ . 'product` p
                 ON p.`id_product` = bt.`id_product_snapshot`
                 WHERE p.`id_product` IS NULL'),

            /* 4 */ $this->result('stock_batch_attribute_invalid', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt LEFT JOIN `' . _DB_PREFIX_ . 'product_attribute` pa
                 ON pa.`id_product_attribute` = bt.`id_product_attribute_snapshot`
                 WHERE bt.`id_product_attribute_snapshot` > 0
                   AND (pa.`id_product_attribute` IS NULL OR pa.`id_product` <> bt.`id_product_snapshot`)'),

            /* 5 + 6 */ $this->result('stock_batch_invalid_economics', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt
                 WHERE bt.`purchase_price_snapshot` <= 0 OR bt.`currency_iso_snapshot` <> \'MAD\''),

            /* 7 */ $this->result('stock_batch_invalid_vocabulary', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt
                 WHERE bt.`supply_mode_snapshot` NOT IN (\'consignment\',\'purchased\',\'made_to_order\')
                    OR bt.`status` NOT IN (' . $this->quoteList(BatchStatus::all()) . ')'),

            /* 8 */ $this->result('stock_batch_invalid_dates', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt
                 WHERE bt.`production_date` IS NOT NULL AND bt.`expiry_date` IS NOT NULL
                   AND bt.`expiry_date` < bt.`production_date`'),

            /* expired — reported, never acted on. No FEFO in P5. */
            $this->result('stock_batch_expired_with_balance', self::SEVERITY_WARNING,
                'FROM `' . $b . '` bt
                 WHERE bt.`expiry_date` IS NOT NULL AND bt.`expiry_date` < CURDATE()
                   AND (SELECT COALESCE(SUM(m.`quantity_delta`),0) FROM `' . $this->movements() . '` m
                        WHERE m.`id_ts_stock_batch` = bt.`id_ts_stock_batch`) > 0'),

            /* 9 */ $this->result('stock_batch_archived_with_balance', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt
                 WHERE bt.`status` = \'' . pSQL(BatchStatus::ARCHIVED) . '\'
                   AND (SELECT COALESCE(SUM(m.`quantity_delta`),0) FROM `' . $this->movements() . '` m
                        WHERE m.`id_ts_stock_batch` = bt.`id_ts_stock_batch`) <> 0'),

            /* 28 */ $this->result('stock_batch_duplicate_code', self::SEVERITY_ERROR,
                'FROM (SELECT `code` FROM `' . $b . '` GROUP BY `code` HAVING COUNT(*) > 1) d', 'd.`code`'),

            /* 40 */ $this->result('stock_batch_duplicate_supplier_lot', self::SEVERITY_WARNING,
                /* ┌──────────────────────────────────────────────────────────┐
                   │  ONE RECEIPT SPLIT IN TWO IS NOT A DUPLICATE.            │
                   └──────────────────────────────────────────────────────────┘

                   This counted BATCHES, so it fired on its own system's correct
                   output: a receipt that accepts some units and quarantines the
                   rest creates two batches from one supplier lot, and
                   ReceivingCommitService names them `-A-` and `-Q-` for exactly
                   that reason. Every split receipt tripped it, and a check that
                   fires on correct behaviour teaches people to ignore checks.

                   What it means to catch is the same lot reference typed for two
                   DIFFERENT arrivals, which breaks traceability. So it counts
                   distinct receipts, not rows. The provenance needs no new
                   column: the movement already carries `reference_type` =
                   receiving and `reference_id` = the session.

                   COALESCE onto the negated batch id, not NULL: a batch with no
                   receiving movement is an origin of its own, and NULL would
                   collapse two such batches into one group and hide a real
                   duplicate. */
                'FROM (SELECT b.`supplier_lot_reference` AS `code`
                         FROM `' . $b . '` b
                         LEFT JOIN `' . $this->movements() . '` m
                                ON m.`id_ts_stock_batch` = b.`id_ts_stock_batch`
                               AND m.`reference_type` = \'' . pSQL(ReferenceType::RECEIVING) . '\'
                        WHERE b.`supplier_lot_reference` IS NOT NULL
                          AND TRIM(b.`supplier_lot_reference`) <> \'\'
                        GROUP BY b.`id_ts_cooperative_product_offer`, b.`supplier_lot_reference`
                       HAVING COUNT(DISTINCT COALESCE(m.`reference_id`, -b.`id_ts_stock_batch`)) > 1) d',
                'd.`code`'),

            /* 29 */ $this->result('stock_batch_test_fixture', self::SEVERITY_WARNING,
                'FROM `' . $b . '` bt WHERE bt.`code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\''),
        ];
    }

    /* ═══════════════════════════ Movement ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function movementChecks(): array
    {
        $m = $this->movements();
        $b = $this->batches();
        $l = _DB_PREFIX_ . 'ts_storage_location';
        $sp = _DB_PREFIX_ . 'ts_sales_point';

        /* Type/sign disagreement, expressed as SQL from the domain map so the
           two cannot drift apart. */
        $signClauses = [];
        foreach (MovementType::signs() as $type => $sign) {
            $signClauses[] = '(mv.`movement_type` = \'' . pSQL($type) . '\' AND mv.`quantity_delta` '
                . ($sign > 0 ? '<= 0' : '>= 0') . ')';
        }

        return [
            /* 11 */ $this->result('stock_movement_without_batch', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv LEFT JOIN `' . $b . '` bt
                 ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                 WHERE bt.`id_ts_stock_batch` IS NULL', 'mv.`id_ts_stock_movement`'),

            /* 12 */ $this->result('stock_movement_without_location', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv LEFT JOIN `' . $l . '` sl
                 ON sl.`id_ts_storage_location` = mv.`id_ts_storage_location`
                 WHERE sl.`id_ts_storage_location` IS NULL', 'mv.`id_ts_stock_movement`'),

            /* 13 */ $this->result('stock_movement_zero_delta', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv WHERE mv.`quantity_delta` = 0', 'mv.`id_ts_stock_movement`'),

            /* 14 */ $this->result('stock_movement_sign_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv WHERE ' . implode(' OR ', $signClauses)
                . ' OR mv.`movement_type` NOT IN (' . $this->quoteList(MovementType::all()) . ')',
                'mv.`id_ts_stock_movement`'),

            /* 15 — should be impossible: the index forbids it. Checked anyway,
               because that is how we learn if the index was ever dropped. */
            $this->result('stock_movement_duplicate_idempotency', self::SEVERITY_ERROR,
                'FROM (SELECT `idempotency_key` AS `code` FROM `' . $m . '`
                       GROUP BY `idempotency_key` HAVING COUNT(*) > 1) d', 'd.`code`'),

            /* 16 */ $this->result('stock_transfer_incomplete_pair', self::SEVERITY_ERROR,
                'FROM (SELECT `correlation_key` AS `code` FROM `' . $m . '`
                       WHERE `movement_type` IN (\'' . pSQL(MovementType::INTERNAL_TRANSFER_OUT) . '\',\''
                       . pSQL(MovementType::INTERNAL_TRANSFER_IN) . '\') AND `correlation_key` IS NOT NULL
                       GROUP BY `correlation_key` HAVING COUNT(*) = 1) d', 'd.`code`'),

            /* 17 */ $this->result('stock_transfer_pair_not_balanced', self::SEVERITY_ERROR,
                'FROM (SELECT `correlation_key` AS `code` FROM `' . $m . '`
                       WHERE `movement_type` IN (\'' . pSQL(MovementType::INTERNAL_TRANSFER_OUT) . '\',\''
                       . pSQL(MovementType::INTERNAL_TRANSFER_IN) . '\') AND `correlation_key` IS NOT NULL
                       GROUP BY `correlation_key` HAVING SUM(`quantity_delta`) <> 0) d', 'd.`code`'),

            /* 18 */ $this->result('stock_transfer_same_location', self::SEVERITY_ERROR,
                'FROM (SELECT `correlation_key` AS `code` FROM `' . $m . '`
                       WHERE `movement_type` IN (\'' . pSQL(MovementType::INTERNAL_TRANSFER_OUT) . '\',\''
                       . pSQL(MovementType::INTERNAL_TRANSFER_IN) . '\') AND `correlation_key` IS NOT NULL
                       GROUP BY `correlation_key`
                       HAVING COUNT(DISTINCT `id_ts_storage_location`) < 2) d', 'd.`code`'),

            /* 20 */ $this->result('stock_movement_reversed_twice', self::SEVERITY_ERROR,
                'FROM (SELECT `reverses_movement_id` AS `code` FROM `' . $m . '`
                       WHERE `reverses_movement_id` IS NOT NULL
                       GROUP BY `reverses_movement_id` HAVING COUNT(*) > 1) d', 'd.`code`'),

            /* 21 */ $this->result('stock_reversal_sign_invalid', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv INNER JOIN `' . $m . '` orig
                 ON orig.`id_ts_stock_movement` = mv.`reverses_movement_id`
                 WHERE mv.`reverses_movement_id` IS NOT NULL
                   AND mv.`quantity_delta` <> -orig.`quantity_delta`', 'mv.`id_ts_stock_movement`'),

            /* 22 + 23 */ $this->result('stock_movement_missing_reason', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`movement_type` IN (\'' . pSQL(MovementType::MANUAL_ADJUSTMENT_IN) . '\',\''
                 . pSQL(MovementType::MANUAL_ADJUSTMENT_OUT) . '\',\''
                 . pSQL(MovementType::CORRECTION_IN) . '\',\'' . pSQL(MovementType::CORRECTION_OUT) . '\')
                   AND TRIM(COALESCE(mv.`reason_note`, \'\')) = \'\'
                   AND TRIM(COALESCE(mv.`reason_code`, \'\')) = \'\'', 'mv.`id_ts_stock_movement`'),

            /* 24 + 25 */ $this->result('stock_movement_invalid_actor', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`actor_type` NOT IN (' . $this->quoteList(ActorType::all()) . ')
                    OR (mv.`actor_type` = \'' . pSQL(ActorType::EMPLOYEE) . '\'
                        AND (mv.`actor_id` IS NULL OR mv.`actor_id` = 0))', 'mv.`id_ts_stock_movement`'),

            /* 26 */ $this->result('stock_movement_invalid_reference', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`reference_type` IS NOT NULL
                   AND mv.`reference_type` NOT IN (' . $this->quoteList(ReferenceType::all()) . ')',
                'mv.`id_ts_stock_movement`'),

            /* 27 — a movement created before the batch it belongs to. The
               ledger has no updated_at, so this is the only tamper signal the
               row itself can give. */
            $this->result('stock_movement_predates_batch', self::SEVERITY_WARNING,
                'FROM `' . $m . '` mv INNER JOIN `' . $b . '` bt
                 ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                 WHERE mv.`created_at` < bt.`created_at`', 'mv.`id_ts_stock_movement`'),

            /* 33 */ $this->result('stock_movement_inactive_location', self::SEVERITY_WARNING,
                'FROM `' . $m . '` mv INNER JOIN `' . $l . '` sl
                 ON sl.`id_ts_storage_location` = mv.`id_ts_storage_location`
                 WHERE sl.`active` <> 1', 'mv.`id_ts_stock_movement`'),

            /* 34 */ $this->result('stock_movement_non_storage_point', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 INNER JOIN `' . $l . '` sl ON sl.`id_ts_storage_location` = mv.`id_ts_storage_location`
                 INNER JOIN `' . $sp . '` p ON p.`id_ts_sales_point` = sl.`id_ts_sales_point`
                 WHERE p.`can_store_stock` <> 1', 'mv.`id_ts_stock_movement`'),

            /* 35 */ $this->result('stock_opening_invalid_location_type', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv INNER JOIN `' . $l . '` sl
                 ON sl.`id_ts_storage_location` = mv.`id_ts_storage_location`
                 WHERE mv.`movement_type` = \'' . pSQL(MovementType::OPENING_IN) . '\'
                   AND sl.`location_type` NOT IN (\'sellable\',\'general\')',
                'mv.`id_ts_stock_movement`'),

            /* 10 */ $this->result('stock_movement_into_closed_batch', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv INNER JOIN `' . $b . '` bt
                 ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                 WHERE bt.`status` IN (\'' . pSQL(BatchStatus::CLOSED) . '\',\''
                 . pSQL(BatchStatus::ARCHIVED) . '\') AND mv.`created_at` > bt.`updated_at`',
                'mv.`id_ts_stock_movement`'),

            /* 36 */ $this->result('stock_intended_null_as_zero', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`reference_id` = 0 OR mv.`reference_line_id` = 0
                    OR mv.`reverses_movement_id` = 0', 'mv.`id_ts_stock_movement`'),

            /* 29 */ $this->result('stock_movement_test_fixture', self::SEVERITY_WARNING,
                'FROM `' . $m . '` mv INNER JOIN `' . $b . '` bt
                 ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                 WHERE bt.`code` LIKE \'' . pSQL(self::FIXTURE_PREFIX) . '%\'
                    OR mv.`actor_type` = \'' . pSQL(ActorType::FIXTURE) . '\'',
                'mv.`id_ts_stock_movement`'),
        ];
    }

    /* ═══════════════════════ Transfers and corrections ═══════════════════════ */

    /**
     * The transfer-pair and compensation-pair invariants (P5.5.7 1–10).
     *
     * Every one of these describes a shape the service refuses to create. They
     * exist because data can arrive from a migration, from an older version,
     * or from someone with a MySQL client, and none of those go through the
     * service.
     *
     * @return array<int, array<string, mixed>>
     */
    private function transferChecks(): array
    {
        $m = $this->movements();
        $sides = '\'' . pSQL(MovementType::INTERNAL_TRANSFER_OUT) . '\',\''
            . pSQL(MovementType::INTERNAL_TRANSFER_IN) . '\'';
        $corrections = '\'' . pSQL(MovementType::CORRECTION_IN) . '\',\''
            . pSQL(MovementType::CORRECTION_OUT) . '\'';
        $correctionPrefix = pSQL(IdempotencyKey::TRANSFER_CORRECTION_PREFIX);

        /* Original transfer sides, grouped by their correlation key. */
        $transferSides = 'SELECT `correlation_key`, COUNT(*) AS `n`,
                                 SUM(`quantity_delta`) AS `net`,
                                 COUNT(DISTINCT `id_ts_stock_batch`) AS `batches`,
                                 COUNT(DISTINCT `id_ts_storage_location`) AS `locations`
                          FROM `' . $m . '`
                          WHERE `movement_type` IN (' . $sides . ')
                            AND `correlation_key` IS NOT NULL
                            AND `reverses_movement_id` IS NULL
                          GROUP BY `correlation_key`';

        return [
            /* 2 — more than two sides is not a transfer at all. */
            $this->result('stock_transfer_too_many_sides', self::SEVERITY_ERROR,
                'FROM (SELECT `correlation_key` AS `code` FROM (' . $transferSides . ') g
                       WHERE g.`n` > 2) d', 'd.`code`'),

            /* 4 — one transfer, two batches: stock cannot move between them. */
            $this->result('stock_transfer_pair_cross_batch', self::SEVERITY_ERROR,
                'FROM (SELECT `correlation_key` AS `code` FROM (' . $transferSides . ') g
                       WHERE g.`batches` > 1) d', 'd.`code`'),

            /* 6 — a compensation against a transfer side that does not belong
                   to a proper transfer correction. Half a transfer was
                   reversed, which is the defect P5.5 exists to close. */
            $this->result('stock_transfer_side_corrected_alone', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 INNER JOIN `' . $m . '` orig
                     ON orig.`id_ts_stock_movement` = mv.`reverses_movement_id`
                 WHERE orig.`movement_type` IN (' . $sides . ')
                   AND (mv.`correlation_key` IS NULL
                        OR orig.`correlation_key` IS NULL
                        OR mv.`correlation_key` <> CONCAT(\'' . $correctionPrefix . '\', orig.`correlation_key`))',
                'mv.`id_ts_stock_movement`'),

            /* 7 — exactly one of the two sides carries a reversal. */
            $this->result('stock_transfer_partial_reversal', self::SEVERITY_ERROR,
                'FROM (SELECT g.`correlation_key` AS `code` FROM (
                          SELECT o.`correlation_key`,
                                 COUNT(*) AS `n`,
                                 SUM(CASE WHEN (SELECT COUNT(*) FROM `' . $m . '` r
                                                WHERE r.`reverses_movement_id` = o.`id_ts_stock_movement`) > 0
                                          THEN 1 ELSE 0 END) AS `reversed`
                          FROM `' . $m . '` o
                          WHERE o.`movement_type` IN (' . $sides . ')
                            AND o.`correlation_key` IS NOT NULL
                            AND o.`reverses_movement_id` IS NULL
                          GROUP BY o.`correlation_key`
                       ) g
                       WHERE g.`n` = 2 AND g.`reversed` = 1) d', 'd.`code`'),

            /* 8 — the same transfer corrected more than once. */
            $this->result('stock_transfer_corrected_twice', self::SEVERITY_ERROR,
                'FROM (SELECT `correlation_key` AS `code` FROM `' . $m . '`
                       WHERE `correlation_key` LIKE \'' . $correctionPrefix . '%\'
                         AND `movement_type` IN (' . $corrections . ')
                       GROUP BY `correlation_key` HAVING COUNT(*) > 2) d', 'd.`code`'),

            /* 9 — a compensation pair with only one half written. */
            $this->result('stock_correction_pair_incomplete', self::SEVERITY_ERROR,
                'FROM (SELECT `correlation_key` AS `code` FROM `' . $m . '`
                       WHERE `correlation_key` LIKE \'' . $correctionPrefix . '%\'
                         AND `movement_type` IN (' . $corrections . ')
                       GROUP BY `correlation_key` HAVING COUNT(*) = 1) d', 'd.`code`'),

            /* 10 — a compensation pair that does not cancel its transfer. */
            $this->result('stock_correction_pair_not_balanced', self::SEVERITY_ERROR,
                'FROM (SELECT `correlation_key` AS `code` FROM `' . $m . '`
                       WHERE `correlation_key` LIKE \'' . $correctionPrefix . '%\'
                         AND `movement_type` IN (' . $corrections . ')
                       GROUP BY `correlation_key`
                       HAVING COUNT(*) = 2 AND SUM(`quantity_delta`) <> 0) d', 'd.`code`'),
        ];
    }

    /* ═══════════════════════════ Opening ═══════════════════════════ */

    /**
     * The opening-balance invariants (P5.5.7 11–18).
     *
     * @return array<int, array<string, mixed>>
     */
    private function openingChecks(): array
    {
        $m = $this->movements();
        $b = $this->batches();
        $opening = '\'' . pSQL(MovementType::OPENING_IN) . '\'';

        /* A batch may legitimately hold stock from either of two origins: an
           administrative opening (P5.5) or a committed receipt (P6). Before P6
           this check knew only the first, so every received batch would have
           been flagged forever (ADR-078). */
        /* Read off the domain, not spelt here. This was `OPENING_IN` and
           `RECEIPT_IN`, and a committed customer return — which mints a
           batch of its own — was therefore « open without an opening ».
           An ERROR, on correct work, on the first return this module ever
           committed. */
        $origins = implode(',', array_map(static function (string $type): string {
            return '\'' . pSQL($type) . '\'';
        }, MovementType::batchOpening()));

        /* reference_type → the only actor_type allowed to declare it. */
        $mismatch = [];
        foreach (ReferenceType::openingActorFor() as $reference => $actor) {
            $mismatch[] = '(mv.`reference_type` = \'' . pSQL($reference) . '\''
                . ' AND mv.`actor_type` <> \'' . pSQL($actor) . '\')';
        }

        return [
            /* 11 */ $this->result('stock_batch_multiple_openings', self::SEVERITY_ERROR,
                'FROM (SELECT `id_ts_stock_batch` AS `code` FROM `' . $m . '`
                       WHERE `movement_type` = ' . $opening . '
                       GROUP BY `id_ts_stock_batch` HAVING COUNT(*) > 1) d', 'd.`code`'),

            /* 12 — open, but the ledger never says how it started. */
            $this->result('stock_batch_open_without_opening', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt
                 WHERE bt.`status` <> \'' . pSQL(BatchStatus::DRAFT) . '\'
                   AND NOT EXISTS (SELECT 1 FROM `' . $m . '` mv
                                   WHERE mv.`id_ts_stock_batch` = bt.`id_ts_stock_batch`
                                     AND mv.`movement_type` IN (' . $origins . '))
                   AND EXISTS (SELECT 1 FROM `' . $m . '` mv2
                               WHERE mv2.`id_ts_stock_batch` = bt.`id_ts_stock_batch`)'),

            /* 13 — a draft holds nothing by definition. */
            $this->result('stock_batch_draft_with_balance', self::SEVERITY_ERROR,
                'FROM `' . $b . '` bt
                 WHERE bt.`status` = \'' . pSQL(BatchStatus::DRAFT) . '\'
                   AND (SELECT COALESCE(SUM(mv.`quantity_delta`),0) FROM `' . $m . '` mv
                        WHERE mv.`id_ts_stock_batch` = bt.`id_ts_stock_batch`) <> 0'),

            /* 14 — an opening declared onto a batch that may not receive one. */
            $this->result('stock_opening_on_ineligible_batch', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv INNER JOIN `' . $b . '` bt
                     ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
                 WHERE mv.`movement_type` = ' . $opening . '
                   AND bt.`status` IN (\'' . pSQL(BatchStatus::BLOCKED) . '\',\''
                   . pSQL(BatchStatus::CLOSED) . '\',\'' . pSQL(BatchStatus::ARCHIVED) . '\')
                   AND mv.`created_at` > bt.`updated_at`', 'mv.`id_ts_stock_movement`'),

            /* 15 — an opening that does not say why. */
            $this->result('stock_opening_missing_reason', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`movement_type` = ' . $opening . '
                   AND TRIM(COALESCE(mv.`reason_note`, \'\')) = \'\'
                   AND TRIM(COALESCE(mv.`reason_code`, \'\')) = \'\'', 'mv.`id_ts_stock_movement`'),

            /* 16 — an employee opening that names no employee. */
            $this->result('stock_opening_employee_without_actor', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`movement_type` = ' . $opening . '
                   AND mv.`actor_type` = \'' . pSQL(ActorType::EMPLOYEE) . '\'
                   AND (mv.`actor_id` IS NULL OR mv.`actor_id` = 0)', 'mv.`id_ts_stock_movement`'),

            /* 17 — the reference and the actor disagree about who declared it,
                    or the reference is not one an opening may carry. A
                    `system` opening lands here, which is the point. */
            $this->result('stock_opening_reference_actor_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $m . '` mv
                 WHERE mv.`movement_type` = ' . $opening . '
                   AND (mv.`reference_type` IS NULL
                        OR mv.`reference_type` NOT IN (' . $this->quoteList(ReferenceType::openingReferences()) . ')
                        OR ' . implode(' OR ', $mismatch) . ')', 'mv.`id_ts_stock_movement`'),

            /* 18 — two openings on one batch that disagree about what they
                    declare. Distinct from 11: this one proves a conflicting
                    re-send got through rather than being refused. */
            $this->result('stock_opening_conflicting_payload', self::SEVERITY_ERROR,
                'FROM (SELECT `id_ts_stock_batch` AS `code` FROM `' . $m . '`
                       WHERE `movement_type` = ' . $opening . '
                       GROUP BY `id_ts_stock_batch`
                       HAVING COUNT(DISTINCT `payload_fingerprint`) > 1) d', 'd.`code`'),
        ];
    }

    /* ═══════════════════════════ Balances ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function balanceChecks(): array
    {
        $m = $this->movements();

        return [
            /* 19 — a negative balance anywhere means a guard was bypassed. */
            $this->result('stock_negative_balance_by_location', self::SEVERITY_ERROR,
                'FROM (SELECT CONCAT(`id_ts_stock_batch`, \'/\', `id_ts_storage_location`) AS `code`
                       FROM `' . $m . '`
                       GROUP BY `id_ts_stock_batch`, `id_ts_storage_location`
                       HAVING SUM(`quantity_delta`) < 0) d', 'd.`code`'),

            $this->result('stock_negative_balance_by_batch', self::SEVERITY_ERROR,
                'FROM (SELECT `id_ts_stock_batch` AS `code` FROM `' . $m . '`
                       GROUP BY `id_ts_stock_batch` HAVING SUM(`quantity_delta`) < 0) d', 'd.`code`'),
        ];
    }

    /* ═══════════════════════════ Guards ═══════════════════════════ */

    /**
     * These check the GUARDS, not the data.
     *
     * A registration entry silently removed from a usage guard breaks nothing
     * until something is destroyed, so each is asserted directly.
     *
     * @return array<int, array<string, mixed>>
     */
    private function guardChecks(): array
    {
        $missing = [];

        $offers = new OfferRepository($this->db);
        if (!array_key_exists('stock_batches', $offers->offerUsage(0))) {
            $missing[] = 'offerUsage() does not count batches';
        }

        $cleaner = new \Twiza\Solidarity\Infrastructure\Maintenance\FixtureCleaner($this->db);
        if (!array_key_exists('stock_batches', $cleaner->cooperativeUsage(0))) {
            $missing[] = 'cooperativeUsage() does not count batches';
        }

        $points = new SalesPointRepository($this->db);
        if (!array_key_exists('stock_movements', $points->locationUsage(0))) {
            $missing[] = 'locationUsage() does not count movements';
        }

        /* 38 — the append-only surface must stay absent. */
        $surface = [];
        foreach (['updateMovement', 'deleteMovement', 'setBalance', 'setQuantity'] as $method) {
            if (method_exists(StockRepository::class, $method)) {
                $surface[] = StockRepository::class . '::' . $method . '()';
            }
        }

        /* 37 — TWIZA must never have written to PrestaShop's stock table. */
        $stockAvailableWrite = $this->moduleWritesStockAvailable();

        return [
            $this->staticResult('stock_usage_guard_not_registered', self::SEVERITY_ERROR,
                count($missing), implode(', ', $missing)),
            $this->staticResult('stock_append_only_surface_violated', self::SEVERITY_ERROR,
                count($surface), implode(', ', $surface)),
            $this->staticResult('stock_available_written_by_twiza', self::SEVERITY_ERROR,
                $stockAvailableWrite === '' ? 0 : 1, $stockAvailableWrite),
        ];
    }

    private function moduleWritesStockAvailable(): string
    {
        foreach ($this->source->paths(['src']) as $path) {
            $name = basename($path);

            /* Comments stripped, and the verbs anchored. Without a word
               boundary `UPDATE` matches inside `updated_at`, so a file that
               merely mentions both `updated_at` and `stock_available` was
               reported as writing to it — which P11.5 triggered by adding a
               scan whose own pattern names both. */
            if (preg_match('/\\b(INSERT\\s+INTO|UPDATE|DELETE\\s+FROM)\\b[^;]{0,120}stock_available/i',
                    $this->source->withoutComments($path))) {
                return $name;
            }

            /* P15 permits the API call from ONE file, and from nowhere else
               (ADR-191). The SQL half above still applies to every file
               including that one: the writer asks PrestaShop to make the
               change, it does not make it itself.

               Strings stripped too — a file that names the API in a sentence
               meant for an operator is not calling it. */
            if ($name !== 'StockAvailableWriter.php'
                && preg_match('/StockAvailable::(update|set)/i',
                    $this->source->withoutCommentsAndStrings($path))) {
                return $name;
            }
        }

        return '';
    }

    /* ═══════════════════════════ Internals ═══════════════════════════ */



    private function batches(): string
    {
        return _DB_PREFIX_ . StockRepository::TABLE_BATCH;
    }

    private function movements(): string
    {
        return _DB_PREFIX_ . StockRepository::TABLE_MOVEMENT;
    }

    private function tableExists(string $table): bool
    {
        return (bool) $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\''
        );
    }

    /** @param string[] $values */
    private function quoteList(array $values): string
    {
        return implode(',', array_map(
            static function (string $value) {
                return '\'' . pSQL($value) . '\'';
            },
            $values
        ));
    }

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    private function result(string $key, string $severity, string $from, string $sampleColumn = 'bt.`code`'): array
    {
        $count = (int) $this->db->getValue('SELECT COUNT(*) ' . $from);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS('SELECT ' . $sampleColumn . ' ' . $from . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(
                    static function (array $row) {
                        return (string) reset($row);
                    },
                    $rows
                ));
            }
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsStockLedger',
        ];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsStockLedger',
        ];
    }
}
