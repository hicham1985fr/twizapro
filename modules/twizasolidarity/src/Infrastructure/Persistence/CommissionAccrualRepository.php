<?php
/**
 * TWIZA Solidarity — commission entitlements, APPEND-ONLY.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO UPDATE OF AN AMOUNT, NO DELETE, NO updated_at.                     │
 * │                                                                        │
 * │  A row is written once. A refund or a correction is a NEW row, type    │
 * │  `reversal`, pointing at the one it reverses. The one write after      │
 * │  insertion is attaching the row to the settlement statement that       │
 * │  carries it — once, only while it is unattached, and never on the      │
 * │  amount.                                                               │
 * │                                                                        │
 * │  `operation_key` is UNIQUE: a pass run twice, or an event seen twice,  │
 * │  is refused by the database rather than by an `if` somebody forgot.    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CommissionAccrualRepository
{
    public const TABLE = 'ts_commission_accrual';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public function exists(string $operationKey): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `operation_key` = \'' . pSQL($operationKey) . '\'') > 0;
    }

    /**
     * Append one entitlement. Returns 0 — and writes nothing — when the event
     * was already recorded under that agreement.
     *
     * @param array<string, mixed> $row
     */
    public function append(array $row): int
    {
        if ($this->exists((string) $row['operation_key'])) {
            return 0;
        }

        $row['code'] = 'CC-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
        $row['created_at'] = date('Y-m-d H:i:s');

        foreach ($row as $key => $value) {
            $row[$key] = is_string($value) ? pSQL($value) : $value;
        }

        try {
            return $this->db->insert(self::TABLE, $row, true) ? (int) $this->db->Insert_ID() : 0;
        } catch (\Throwable $e) {
            /* The unique key refusing a concurrent duplicate is a success of
               the design, not a failure of the pass. */
            return 0;
        }
    }

    /** @return array<string, mixed>|null the earned row for one event under one agreement */
    public function earnedFor(int $idAgreement, string $column, int $value): ?array
    {
        $allowed = ['id_order', 'id_ts_till_movement', 'id_ts_receiving_line', 'id_ts_cooperative_activated'];

        if (!in_array($column, $allowed, true)) {
            return null;
        }

        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_commission_agreement` = ' . (int) $idAgreement . '
               AND `accrual_type` = \'earned\' AND `' . $column . '` = ' . (int) $value . '
             ORDER BY `id_ts_commission_accrual` ASC');

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** What has already been reversed against one earned row (a negative number, or 0). */
    public function reversedAgainst(int $idAccrual): string
    {
        return (string) ($this->db->getValue('SELECT COALESCE(SUM(`amount`), 0) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `reverses_accrual_id` = ' . (int) $idAccrual) ?: '0');
    }

    /** @return array<int, array<string, mixed>> */
    public function recent(int $idLang, int $idPartner = 0, int $limit = 200): array
    {
        $rows = $this->db->executeS(
            'SELECT x.*, a.`code` AS `agreement_code`, a.`rule`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `partner_name`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` x
               JOIN `' . _DB_PREFIX_ . CommissionAgreementRepository::TABLE . '` a
                    ON a.`id_ts_commission_agreement` = x.`id_ts_commission_agreement`
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = x.`id_ts_cooperative_snapshot`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang
            . ($idPartner > 0 ? ' WHERE x.`id_ts_cooperative_snapshot` = ' . (int) $idPartner : '') . '
              ORDER BY x.`id_ts_commission_accrual` DESC
              LIMIT ' . max(1, (int) $limit));

        return is_array($rows) ? $rows : [];
    }

    /** @return array{earned: string, reversed: string, net: string, rows: int, unattached: string, zero_basis: int} */
    public function totals(int $idPartner = 0): array
    {
        $row = $this->db->getRow('SELECT
                COALESCE(SUM(CASE WHEN `accrual_type` = \'earned\' THEN `amount` END), 0) AS `earned`,
                COALESCE(SUM(CASE WHEN `accrual_type` = \'reversal\' THEN `amount` END), 0) AS `reversed`,
                COALESCE(SUM(`amount`), 0) AS `net`, COUNT(*) AS `n`,
                COALESCE(SUM(CASE WHEN `id_ts_settlement_statement` IS NULL THEN `amount` END), 0) AS `unattached`,
                SUM(CASE WHEN `accrual_type` = \'earned\' AND `basis_amount` = 0 THEN 1 ELSE 0 END) AS `zero_basis`
              FROM `' . _DB_PREFIX_ . self::TABLE . '`'
            . ($idPartner > 0 ? ' WHERE `id_ts_cooperative_snapshot` = ' . (int) $idPartner : ''));

        return ['earned' => (string) ($row['earned'] ?? '0'), 'reversed' => (string) ($row['reversed'] ?? '0'),
            'net' => (string) ($row['net'] ?? '0'), 'rows' => (int) ($row['n'] ?? 0),
            'unattached' => (string) ($row['unattached'] ?? '0'), 'zero_basis' => (int) ($row['zero_basis'] ?? 0)];
    }

    /**
     * The unattached entitlements of one partner that occurred inside a
     * period — what a settlement calculation carries onto the statement.
     *
     * @return array<int, array<string, mixed>>
     */
    public function unattachedIn(string $start, string $end): array
    {
        $rows = $this->db->executeS('SELECT `id_ts_commission_accrual`, `id_ts_cooperative_snapshot`, `currency_iso`
               FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `id_ts_settlement_statement` IS NULL
                AND `occurred_at` >= \'' . pSQL($start) . '\' AND `occurred_at` <= \'' . pSQL($end) . '\'
              ORDER BY `id_ts_commission_accrual` ASC');

        return is_array($rows) ? $rows : [];
    }

    /** Attach once. The WHERE refuses a row already carried by a statement. */
    /**
     * The commission lines one statement carries, locked while it is
     * approved — what approval verifies the commission total against.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forStatement(int $idStatement, bool $lock = false): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_ts_commission_accrual`, `amount` FROM `' . _DB_PREFIX_ . self::TABLE . '`
              WHERE `id_ts_settlement_statement` = ' . (int) $idStatement
            . ($lock ? ' FOR UPDATE' : ''));

        return is_array($rows) ? $rows : [];
    }

    public function attach(int $idAccrual, int $idStatement): bool
    {
        $this->db->update(self::TABLE, ['id_ts_settlement_statement' => (int) $idStatement],
            '`id_ts_commission_accrual` = ' . (int) $idAccrual . ' AND `id_ts_settlement_statement` IS NULL', 1);

        return (int) $this->db->Affected_Rows() === 1;
    }
}
