<?php
/**
 * TWIZA Solidarity — reading and writing settlements.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT READS THE LEDGER AND NEVER WRITES IT.                               │
 * │                                                                         │
 * │  Not one method here creates a movement, a batch, a `stock_available`   │
 * │  row, a product change or an order change. Settlement is arithmetic     │
 * │  ABOUT stock that already moved; if calculating a statement could move  │
 * │  stock, a shop's ledger would change every time somebody opened the     │
 * │  accounts (ADR-164).                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Every money column is DECIMAL and every sum is computed in SQL or bcmath.
 * There is no PHP float in this file, and a diagnostic scans for one.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Settlement\PeriodStatus;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;
use Twiza\Solidarity\Domain\Stock\MovementType;

final class SettlementRepository
{
    public const TABLE_PERIOD = 'ts_settlement_period';
    public const TABLE_STATEMENT = 'ts_settlement_statement';
    public const TABLE_LINE = 'ts_settlement_line';
    public const TABLE_ADJUSTMENT = 'ts_settlement_adjustment';
    public const TABLE_PAYMENT = 'ts_settlement_payment';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /* ═══════════════════════════ Periods ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createPeriod(array $data): int
    {
        return $this->db->insert(self::TABLE_PERIOD, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findPeriod(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PERIOD . '`
             WHERE `id_ts_settlement_period` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Lock one period.
     *
     * `executeS`, not `getRow`: PrestaShop appends `LIMIT 1` to `getRow`, and
     * `FOR UPDATE LIMIT 1` is a syntax error MySQL reports as 1064.
     *
     * @return array<string, mixed>|null
     */
    public function findPeriodForUpdate(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PERIOD . '`
             WHERE `id_ts_settlement_period` = ' . (int) $id . '
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Periods whose window overlaps a candidate window.
     *
     * Two overlapping active periods would each claim the same movements, and
     * whichever calculated second would find them already settled — so one
     * cooperative would be paid and the other period would look empty.
     *
     * @return array<int, array<string, mixed>>
     */
    public function overlappingPeriods(string $start, string $end, int $excludeId = 0): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PERIOD . '`
             WHERE `period_status` NOT IN ("cancelled", "archived")
               AND `id_ts_settlement_period` <> ' . (int) $excludeId . '
               AND `period_start` < "' . pSQL($end) . '"
               AND `period_end` > "' . pSQL($start) . '"'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @param array<string, mixed> $extra */
    public function transitionPeriod(int $id, string $from, string $to, array $extra = []): bool
    {
        if (!PeriodStatus::canTransition($from, $to)) {
            return false;
        }

        $sets = ['`period_status` = "' . pSQL($to) . '"'];

        foreach ($extra as $column => $value) {
            $sets[] = '`' . pSQL($column) . '` = ' . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        $ok = $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_PERIOD . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_settlement_period` = ' . (int) $id . '
               AND `period_status` = "' . pSQL($from) . '"'
        );

        return $ok && $this->db->Affected_Rows() > 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function searchPeriods(int $limit = 50): array
    {
        $rows = $this->db->executeS(
            'SELECT p.*,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '` s
                     WHERE s.`id_ts_settlement_period` = p.`id_ts_settlement_period`) AS `statement_count`,
                    (SELECT COALESCE(SUM(s.`gross_amount`), 0) FROM `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '` s
                     WHERE s.`id_ts_settlement_period` = p.`id_ts_settlement_period`) AS `gross_total`,
                    (SELECT COALESCE(SUM(s.`net_amount`), 0) FROM `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '` s
                     WHERE s.`id_ts_settlement_period` = p.`id_ts_settlement_period`) AS `net_total`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '` l
                     JOIN `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '` s2
                         ON s2.`id_ts_settlement_statement` = l.`id_ts_settlement_statement`
                     WHERE s2.`id_ts_settlement_period` = p.`id_ts_settlement_period`) AS `settled_movements`
             FROM `' . _DB_PREFIX_ . self::TABLE_PERIOD . '` p
             ORDER BY p.`id_ts_settlement_period` DESC
             LIMIT ' . max(1, min(200, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countPeriods(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_PERIOD . '`');
    }

    public function nextPeriodCode(string $now): string
    {
        return 'PER-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /* ═══════════════════════════ Eligible movements ═══════════════════════════ */

    /**
     * Every `sale_out` in the window that is not already settled, with the
     * financial facts frozen on its batch.
     *
     * `occurred_at`, not `created_at`. When goods LEFT is a fact about the
     * world; when the row was written is a fact about the software, and a
     * movement backdated by an operator belongs to the period it happened in
     * (ADR-155).
     *
     * The window is `start <= occurred_at < end` — half-open, so a movement at
     * midnight belongs to exactly one period and never to both.
     *
     * @return array<int, array<string, mixed>>
     */
    public function eligibleMovements(string $start, string $end, int $limit = 5000): array
    {
        $rows = $this->db->executeS(
            'SELECT m.`id_ts_stock_movement`, m.`quantity_delta`, m.`movement_type`,
                    m.`occurred_at`, m.`reference_id`, m.`reference_line_id`,
                    b.`id_ts_stock_batch`, b.`code` AS `batch_code`,
                    b.`id_ts_cooperative_snapshot`, b.`id_product_snapshot`,
                    b.`id_product_attribute_snapshot`, b.`purchase_price_snapshot`,
                    b.`currency_iso_snapshot`, b.`supply_mode_snapshot`,
                    f.`id_order`, fi.`id_order_detail`
             FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
             JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                 ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
                 ON fa.`id_ts_fulfillment_allocation` = m.`reference_line_id`
                AND m.`reference_type` = "fulfillment"
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
                 ON fi.`id_ts_fulfillment_item` = fa.`id_ts_fulfillment_item`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
                 ON f.`id_ts_order_fulfillment` = fi.`id_ts_order_fulfillment`
             WHERE m.`movement_type` = "' . pSQL(MovementType::SALE_OUT) . '"
               AND m.`occurred_at` >= "' . pSQL($start) . '"
               AND m.`occurred_at` < "' . pSQL($end) . '"
               AND NOT EXISTS (
                   SELECT 1 FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '` sl
                   WHERE sl.`id_ts_stock_movement` = m.`id_ts_stock_movement`)
             ORDER BY m.`id_ts_stock_movement` ASC
             LIMIT ' . max(1, min(20000, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many sales fall in a window, and how many of those are still owed
     * for — counted, not listed.
     *
     * `eligible` counts only the supply modes V1 settles on sale, so a window
     * full of purchased-mode sales does not report work that will never be
     * done. `unsettled` is the subset with no settlement line; on a closed
     * period that number is the late movements, which is why the screen can
     * label them without recomputing anything.
     *
     * @return array{eligible: int, unsettled: int, cooperatives: int}
     */
    public function periodMovementCounts(string $start, string $end): array
    {
        $modes = implode(',', array_map(static function (string $m): string {
            return '"' . pSQL($m) . '"';
        }, SettlementPolicy::settlesOnSale()));

        $window = 'FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
             JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
             WHERE m.`movement_type` = "' . pSQL(MovementType::SALE_OUT) . '"
               AND b.`supply_mode_snapshot` IN (' . $modes . ')
               AND m.`occurred_at` >= "' . pSQL($start) . '"
               AND m.`occurred_at` < "' . pSQL($end) . '"';

        $unsettled = ' AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '` sl
                   WHERE sl.`id_ts_stock_movement` = m.`id_ts_stock_movement`)';

        return [
            'eligible' => (int) $this->db->getValue('SELECT COUNT(*) ' . $window),
            'unsettled' => (int) $this->db->getValue('SELECT COUNT(*) ' . $window . $unsettled),
            'cooperatives' => (int) $this->db->getValue(
                'SELECT COUNT(DISTINCT b.`id_ts_cooperative_snapshot`) ' . $window),
        ];
    }

    /** Is this movement already on a settlement line? */
    public function isMovementSettled(int $idMovement): bool
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
             WHERE `id_ts_stock_movement` = ' . (int) $idMovement
        ) > 0;
    }

    /* ═══════════════════════════ Statements ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createStatement(array $data): int
    {
        return $this->db->insert(self::TABLE_STATEMENT, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findStatement(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '`
             WHERE `id_ts_settlement_statement` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findStatementForUpdate(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '`
             WHERE `id_ts_settlement_statement` = ' . (int) $id . '
             FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findStatementForScope(int $idPeriod, int $idCooperative, string $currency): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '`
             WHERE `id_ts_settlement_period` = ' . (int) $idPeriod . '
               AND `id_ts_cooperative_snapshot` = ' . (int) $idCooperative . '
               AND `currency_iso` = "' . pSQL($currency) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @param array<string, mixed> $extra */
    public function transitionStatement(int $id, string $from, string $to, array $extra = []): bool
    {
        if (!StatementStatus::canTransition($from, $to)) {
            return false;
        }

        $sets = ['`statement_status` = "' . pSQL($to) . '"'];

        foreach ($extra as $column => $value) {
            $sets[] = '`' . pSQL($column) . '` = ' . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        $ok = $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_settlement_statement` = ' . (int) $id . '
               AND `statement_status` = "' . pSQL($from) . '"'
        );

        return $ok && $this->db->Affected_Rows() > 0;
    }

    /**
     * Recompute every derived total from the rows beneath.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  NO TOTAL IS EVER PASSED IN.                                      │
     * │                                                                   │
     * │  Gross is SUM(line_amount). Adjustments are SUM with the sign the  │
     * │  TYPE implies. Net is gross plus adjustments. All in SQL DECIMAL,  │
     * │  so the stored figure and the sum of the visible rows can never    │
     * │  disagree (ADR-159).                                              │
     * └──────────────────────────────────────────────────────────────────┘
     */
    public function recomputeStatementTotals(int $idStatement): void
    {
        $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '` s
             SET s.`gross_amount` = (
                     SELECT COALESCE(SUM(l.`line_amount`), 0)
                     FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '` l
                     WHERE l.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`),
                 s.`eligible_quantity` = (
                     SELECT COALESCE(SUM(l.`quantity`), 0)
                     FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '` l
                     WHERE l.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`),
                 s.`line_count` = (
                     SELECT COUNT(*)
                     FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '` l
                     WHERE l.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`),
                 s.`adjustment_amount` = (
                     SELECT COALESCE(SUM(
                         CASE WHEN a.`adjustment_type` IN ("' . implode('", "', \Twiza\Solidarity\Domain\Settlement\AdjustmentType::raising()) . '") THEN a.`amount` ELSE -a.`amount` END
                     ), 0)
                     FROM `' . _DB_PREFIX_ . self::TABLE_ADJUSTMENT . '` a
                     WHERE a.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`),
                 /* ADR-292 — the commission as its OWN category: the signed sum
                    of the entitlements this statement carries. Never folded
                    into gross (purchase lines) or adjustments (decisions). */
                 s.`commission_amount` = (
                     SELECT COALESCE(SUM(x.`amount`), 0)
                     FROM `' . _DB_PREFIX_ . 'ts_commission_accrual` x
                     WHERE x.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`)
             WHERE s.`id_ts_settlement_statement` = ' . (int) $idStatement
        );

        /* Net second, so it uses the gross and adjustments just written. */
        $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '`
             SET `net_amount` = `gross_amount` + `adjustment_amount` + `commission_amount`
             WHERE `id_ts_settlement_statement` = ' . (int) $idStatement
        );
    }

    /** Recompute the derived payment status from what has actually been recorded. */
    public function recomputePaymentStatus(int $idStatement, string $status, ?string $paidAt): bool
    {
        return (bool) $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '`
             SET `payment_status` = "' . pSQL($status) . '",
                 `paid_at` = ' . ($paidAt === null ? 'NULL' : '"' . pSQL($paidAt) . '"') . '
             WHERE `id_ts_settlement_statement` = ' . (int) $idStatement
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function searchStatements(array $filters = [], int $limit = 100): array
    {
        $where = ['1'];

        if (!empty($filters['id_ts_settlement_period'])) {
            $where[] = 's.`id_ts_settlement_period` = ' . (int) $filters['id_ts_settlement_period'];
        }

        if (!empty($filters['statement_status'])) {
            $where[] = 's.`statement_status` = "' . pSQL((string) $filters['statement_status']) . '"';
        }

        $rows = $this->db->executeS(
            'SELECT s.*, p.`code` AS `period_code`, p.`period_start`, p.`period_end`,
                    c.`code` AS `cooperative_code`, c.`status` AS `cooperative_status`,
                    c.`active` AS `cooperative_active`,
                    (SELECT COALESCE(SUM(pa.`amount`), 0) FROM `' . _DB_PREFIX_ . self::TABLE_PAYMENT . '` pa
                     WHERE pa.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`) AS `paid_total`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_ADJUSTMENT . '` a
                     WHERE a.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`) AS `adjustment_count`
             FROM `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '` s
             LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_PERIOD . '` p
                 ON p.`id_ts_settlement_period` = s.`id_ts_settlement_period`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                 ON c.`id_ts_cooperative` = s.`id_ts_cooperative_snapshot`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY s.`id_ts_settlement_statement` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countStatements(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '`');
    }

    public function nextStatementCode(string $now): string
    {
        return 'STM-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(4)));
    }

    /* ═══════════════════════════ Lines ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createLine(array $data): int
    {
        return $this->db->insert(self::TABLE_LINE, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function linesFor(int $idStatement, bool $lock = false): array
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
                WHERE `id_ts_settlement_statement` = ' . (int) $idStatement . '
                ORDER BY `id_ts_settlement_line` ASC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    public function countLines(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`');
    }

    /* ═══════════════════════════ Adjustments ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createAdjustment(array $data): int
    {
        return $this->db->insert(self::TABLE_ADJUSTMENT, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function adjustmentsFor(int $idStatement, bool $lock = false): array
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_ADJUSTMENT . '`
                WHERE `id_ts_settlement_statement` = ' . (int) $idStatement . '
                ORDER BY `id_ts_settlement_adjustment` ASC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════════ Payments ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createPayment(array $data): int
    {
        return $this->db->insert(self::TABLE_PAYMENT, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findPaymentByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PAYMENT . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<int, array<string, mixed>> */
    public function paymentsFor(int $idStatement, bool $lock = false): array
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_PAYMENT . '`
                WHERE `id_ts_settlement_statement` = ' . (int) $idStatement . '
                ORDER BY `id_ts_settlement_payment` ASC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * What has been recorded against a statement, as an exact decimal string.
     *
     * Returned as a STRING, never a float. Casting a DECIMAL to a PHP float on
     * the way out would undo the point of storing it as DECIMAL.
     */
    public function paidTotal(int $idStatement): string
    {
        $value = $this->db->getValue(
            'SELECT COALESCE(SUM(`amount`), 0) FROM `' . _DB_PREFIX_ . self::TABLE_PAYMENT . '`
             WHERE `id_ts_settlement_statement` = ' . (int) $idStatement
        );

        return SettlementPolicy::normalise($value);
    }

    /* ═══════════════════════════ Usage guards ═══════════════════════════ */

    /** @return array<string, int> */
    public function movementUsage(int $idMovement): array
    {
        return [
            'settlement_lines' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
                 WHERE `id_ts_stock_movement` = ' . (int) $idMovement
            ),
        ];
    }

    /** @return array<string, int> */
    public function batchUsage(int $idBatch): array
    {
        return [
            'settlement_lines' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
                 WHERE `id_ts_stock_batch` = ' . (int) $idBatch
            ),
        ];
    }

    /** @return array<string, int> */
    public function fulfillmentUsage(int $idFulfillment): array
    {
        return [
            'settlement_lines' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
                 WHERE `id_ts_order_fulfillment` = ' . (int) $idFulfillment
            ),
        ];
    }

    /** @return array<string, int> */
    public function cooperativeUsage(int $idCooperative): array
    {
        return [
            'settlement_statements' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_STATEMENT . '`
                 WHERE `id_ts_cooperative_snapshot` = ' . (int) $idCooperative
            ),
            'settlement_lines' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_LINE . '`
                 WHERE `id_ts_cooperative_snapshot` = ' . (int) $idCooperative
            ),
        ];
    }

    /**
     * Fixture cleanup, deepest child first.
     *
     * Through `$db->delete()` rather than a literal statement, like every other
     * fixture cleanup here: the destructive-statement scan hunts for the words
     * side by side in a repository, and it is right to.
     */
    /**
     * What still points at one settlement LINE.
     *
     * New in P13: a financial reversal credits a specific line, and the line it
     * credits must outlive it — a credit whose original is gone is a figure
     * nobody can check (ADR-178).
     *
     * @return array<string, int>
     */
    public function settlementLineUsage(int $idLine): array
    {
        $table = _DB_PREFIX_ . 'ts_settlement_reversal';

        if ($idLine <= 0 || !$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            return [];
        }

        return ['settlement_reversals' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $table . '`
             WHERE `id_ts_settlement_line` = ' . (int) $idLine)];
    }

    public function deleteStatementCascadeForFixture(int $idStatement): int
    {
        if ($idStatement <= 0) {
            return 0;
        }

        $deleted = 0;

        foreach ([self::TABLE_PAYMENT, self::TABLE_ADJUSTMENT, self::TABLE_LINE, self::TABLE_STATEMENT] as $table) {
            $column = $table === self::TABLE_STATEMENT
                ? '`id_ts_settlement_statement` = ' . (int) $idStatement
                : '`id_ts_settlement_statement` = ' . (int) $idStatement;

            if ($this->db->delete($table, $column)) {
                ++$deleted;
            }
        }

        return $deleted;
    }
}
