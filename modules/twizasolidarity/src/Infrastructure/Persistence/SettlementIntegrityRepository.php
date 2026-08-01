<?php
/**
 * TWIZA Solidarity — fifty read-only checks on money.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ONE THAT MATTERS MOST IS `settlement_movement_settled_twice`.      │
 * │                                                                         │
 * │  Every other check here describes bookkeeping that is wrong. That one   │
 * │  describes a cooperative being paid twice for one jar — and unlike a    │
 * │  wrong total, nothing downstream would ever notice (ADR-157).           │
 * │                                                                         │
 * │  Second is `settlement_float_arithmetic`, which reads SOURCE. A float   │
 * │  in a money calculation does not produce a wrong row; it produces a row │
 * │  that is wrong by a centime, on some values, sometimes.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * SELECT only. Empty before schema 12.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Settlement\AdjustmentType;
use Twiza\Solidarity\Domain\Settlement\PaymentStatus;
use Twiza\Solidarity\Domain\Settlement\PeriodStatus;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;

final class SettlementIntegrityRepository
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

    /** @return array<int, array<string, mixed>> */
    public function runAll(): array
    {
        if (!$this->tableExists(SettlementRepository::TABLE_PERIOD)) {
            return [];
        }

        return array_merge(
            $this->periodChecks(), $this->statementChecks(), $this->lineChecks(),
            $this->arithmeticChecks(), $this->paymentChecks(), $this->boundaryChecks()
        );
    }

    /* ═══════════════════════ Periods (1–6) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function periodChecks(): array
    {
        $p = _DB_PREFIX_;
        $PE = $p . SettlementRepository::TABLE_PERIOD;
        $ST = $p . SettlementRepository::TABLE_STATEMENT;

        return [
            $this->result('settlement_period_invalid_dates', self::SEVERITY_ERROR,
                'FROM `' . $PE . '` pe WHERE pe.`period_start` >= pe.`period_end`', 'pe.`code`'),

            /* Two live windows claiming the same movements: whichever ran
               second would find them settled, so one cooperative would be paid
               and the other period would look empty. */
            $this->staticResult('settlement_period_overlap', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT CONCAT(a.`code`, " / ", b.`code`) AS `v`
                     FROM `' . $PE . '` a JOIN `' . $PE . '` b
                         ON b.`id_ts_settlement_period` > a.`id_ts_settlement_period`
                        AND a.`period_start` < b.`period_end` AND a.`period_end` > b.`period_start`
                     WHERE a.`period_status` NOT IN ("cancelled", "archived")
                       AND b.`period_status` NOT IN ("cancelled", "archived")')),

            $this->result('settlement_period_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $PE . '` pe WHERE pe.`period_status` NOT IN ('
                . self::quoteList(PeriodStatus::all()) . ')', 'pe.`code`'),

            $this->result('settlement_period_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $PE . '` pe WHERE pe.`opened_by_employee` = 0', 'pe.`code`'),

            $this->result('settlement_period_stale_policy', self::SEVERITY_WARNING,
                'FROM `' . $PE . '` pe WHERE pe.`policy_version` <> "'
                . pSQL(SettlementPolicy::VERSION) . '"', 'pe.`code`'),

            $this->result('settlement_cancelled_period_with_statements', self::SEVERITY_ERROR,
                'FROM `' . $PE . '` pe JOIN `' . $ST . '` s
                     ON s.`id_ts_settlement_period` = pe.`id_ts_settlement_period`
                 WHERE pe.`period_status` = "' . PeriodStatus::CANCELLED . '"', 'pe.`code`'),
        ];
    }

    /* ═══════════════════════ Statements (7–18) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function statementChecks(): array
    {
        $p = _DB_PREFIX_;
        $PE = $p . SettlementRepository::TABLE_PERIOD;
        $ST = $p . SettlementRepository::TABLE_STATEMENT;
        $LN = $p . SettlementRepository::TABLE_LINE;
        $approved = self::quoteList([StatementStatus::APPROVED, StatementStatus::LOCKED, StatementStatus::ARCHIVED]);

        return [
            $this->result('settlement_statement_without_period', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s LEFT JOIN `' . $PE . '` pe
                     ON pe.`id_ts_settlement_period` = s.`id_ts_settlement_period`
                 WHERE pe.`id_ts_settlement_period` IS NULL', 's.`code`'),

            $this->result('settlement_statement_without_cooperative_snapshot', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s WHERE s.`id_ts_cooperative_snapshot` = 0', 's.`code`'),

            $this->staticResult('settlement_statement_duplicate_scope', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT CONCAT(`id_ts_settlement_period`, "/", `id_ts_cooperative_snapshot`,
                                   "/", `currency_iso`) AS `v`
                     FROM `' . $ST . '`
                     GROUP BY `id_ts_settlement_period`, `id_ts_cooperative_snapshot`, `currency_iso`
                     HAVING COUNT(*) > 1')),

            $this->result('settlement_statement_without_lines', self::SEVERITY_WARNING,
                'FROM `' . $ST . '` s LEFT JOIN `' . $LN . '` l
                     ON l.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`
                 WHERE l.`id_ts_settlement_line` IS NULL', 's.`code`'),

            $this->result('settlement_statement_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s WHERE s.`statement_status` NOT IN ('
                . self::quoteList(StatementStatus::all()) . ')', 's.`code`'),

            $this->result('settlement_statement_currency_not_mad', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s WHERE s.`currency_iso` <> "' . SettlementPolicy::CURRENCY . '"', 's.`code`'),

            /* THE ONE THAT PROVES APPROVAL IS HUMAN. */
            $this->result('settlement_approved_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s WHERE s.`statement_status` IN (' . $approved . ')
                 AND (s.`approved_by_employee` IS NULL OR s.`approved_by_employee` = 0)', 's.`code`'),

            $this->result('settlement_approved_without_timestamp', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s WHERE s.`statement_status` IN (' . $approved . ')
                 AND s.`approved_at` IS NULL', 's.`code`'),

            /* An approved statement with no fingerprint cannot be checked
               against later tampering (ADR-160). */
            $this->result('settlement_approved_without_hash', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s WHERE s.`statement_status` IN (' . $approved . ')
                 AND (s.`payload_hash` IS NULL OR s.`payload_hash` = "")', 's.`code`'),

            /* And an UNAPPROVED one with a hash means one was written early. */
            $this->result('settlement_unapproved_with_hash', self::SEVERITY_WARNING,
                'FROM `' . $ST . '` s WHERE s.`statement_status` NOT IN (' . $approved . ')
                 AND s.`payload_hash` IS NOT NULL AND s.`payload_hash` <> ""', 's.`code`'),

            $this->result('settlement_statement_stale_policy', self::SEVERITY_WARNING,
                'FROM `' . $ST . '` s WHERE s.`policy_version` <> "'
                . pSQL(SettlementPolicy::VERSION) . '"', 's.`code`'),

            /* A cooperative archived while still owed. Not an error — the debt
               stands (ADR-163) — but somebody should know. */
            $this->result('settlement_archived_cooperative_unpaid', self::SEVERITY_WARNING,
                'FROM `' . $ST . '` s
                 LEFT JOIN `' . $p . 'ts_cooperative` c ON c.`id_ts_cooperative` = s.`id_ts_cooperative_snapshot`
                 WHERE s.`payment_status` IN ("unpaid", "partially_paid")
                   AND (c.`id_ts_cooperative` IS NULL OR c.`status` = "archived" OR c.`active` <> 1)',
                's.`code`'),
        ];
    }

    /* ═══════════════════════ Lines (19–30) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function lineChecks(): array
    {
        $p = _DB_PREFIX_;
        $ST = $p . SettlementRepository::TABLE_STATEMENT;
        $LN = $p . SettlementRepository::TABLE_LINE;
        $MV = $p . 'ts_stock_movement';
        $BT = $p . 'ts_stock_batch';

        return [
            $this->result('settlement_line_without_statement', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l LEFT JOIN `' . $ST . '` s
                     ON s.`id_ts_settlement_statement` = l.`id_ts_settlement_statement`
                 WHERE s.`id_ts_settlement_statement` IS NULL', 'l.`id_ts_settlement_line`'),

            $this->result('settlement_line_without_movement', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l LEFT JOIN `' . $MV . '` m
                     ON m.`id_ts_stock_movement` = l.`id_ts_stock_movement`
                 WHERE m.`id_ts_stock_movement` IS NULL', 'l.`id_ts_settlement_line`'),

            /* Money owed against something that was not a sale. */
            $this->result('settlement_line_movement_not_sale', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l JOIN `' . $MV . '` m
                     ON m.`id_ts_stock_movement` = l.`id_ts_stock_movement`
                 WHERE m.`movement_type` <> "sale_out"', 'l.`id_ts_settlement_line`'),

            $this->result('settlement_line_movement_wrong_sign', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l JOIN `' . $MV . '` m
                     ON m.`id_ts_stock_movement` = l.`id_ts_stock_movement`
                 WHERE m.`quantity_delta` >= 0', 'l.`id_ts_settlement_line`'),

            /* PAID TWICE FOR ONE JAR. The unique index prevents it; this proves
               the index is still there (ADR-157). */
            $this->staticResult('settlement_movement_settled_twice', self::SEVERITY_ERROR,
                ...$this->countAndSample(
                    'SELECT `id_ts_stock_movement` AS `v` FROM `' . $LN . '`
                     GROUP BY `id_ts_stock_movement` HAVING COUNT(*) > 1')),

            $this->result('settlement_line_quantity_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l JOIN `' . $MV . '` m
                     ON m.`id_ts_stock_movement` = l.`id_ts_stock_movement`
                 WHERE l.`quantity` <> ABS(m.`quantity_delta`)', 'l.`id_ts_settlement_line`'),

            $this->result('settlement_line_batch_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l JOIN `' . $MV . '` m
                     ON m.`id_ts_stock_movement` = l.`id_ts_stock_movement`
                 WHERE l.`id_ts_stock_batch` <> m.`id_ts_stock_batch`', 'l.`id_ts_settlement_line`'),

            /* THE PRICE MUST BE THE BATCH'S. Anything else means a figure was
               taken from somewhere it should not have been (ADR-156). */
            $this->result('settlement_line_price_not_batch_snapshot', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l JOIN `' . $BT . '` b ON b.`id_ts_stock_batch` = l.`id_ts_stock_batch`
                 WHERE l.`unit_purchase_price` <> b.`purchase_price_snapshot`',
                'l.`id_ts_settlement_line`'),

            $this->result('settlement_line_cooperative_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l JOIN `' . $BT . '` b ON b.`id_ts_stock_batch` = l.`id_ts_stock_batch`
                 WHERE l.`id_ts_cooperative_snapshot` <> b.`id_ts_cooperative_snapshot`',
                'l.`id_ts_settlement_line`'),

            $this->result('settlement_line_currency_not_mad', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l WHERE l.`currency_iso` <> "' . SettlementPolicy::CURRENCY . '"',
                'l.`id_ts_settlement_line`'),

            $this->result('settlement_line_quantity_not_positive', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l WHERE l.`quantity` < 1', 'l.`id_ts_settlement_line`'),

            /* A supply mode that should never have been settled on sale. */
            $this->result('settlement_line_supply_mode_ineligible', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l WHERE l.`supply_mode_snapshot` NOT IN ('
                . self::quoteList(SettlementPolicy::settlesOnSale()) . ')', 'l.`id_ts_settlement_line`'),
        ];
    }

    /* ═══════════════════════ Arithmetic (31–40) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function arithmeticChecks(): array
    {
        $p = _DB_PREFIX_;
        $ST = $p . SettlementRepository::TABLE_STATEMENT;
        $LN = $p . SettlementRepository::TABLE_LINE;
        $AD = $p . SettlementRepository::TABLE_ADJUSTMENT;
        $approved = self::quoteList([StatementStatus::APPROVED, StatementStatus::LOCKED, StatementStatus::ARCHIVED]);

        return [
            /* quantity x price must equal the stored amount, exactly. */
            $this->result('settlement_line_amount_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $LN . '` l
                 WHERE l.`line_amount` <> l.`quantity` * l.`unit_purchase_price`',
                'l.`id_ts_settlement_line`'),

            $this->result('settlement_gross_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s
                 WHERE s.`gross_amount` <> (SELECT COALESCE(SUM(l.`line_amount`), 0) FROM `' . $LN . '` l
                     WHERE l.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`)', 's.`code`'),

            $this->result('settlement_adjustment_total_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s
                 WHERE s.`adjustment_amount` <> (
                     SELECT COALESCE(SUM(CASE WHEN a.`adjustment_type` = "credit"
                         THEN a.`amount` ELSE -a.`amount` END), 0)
                     FROM `' . $AD . '` a WHERE a.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`)',
                's.`code`'),

            $this->result('settlement_net_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s WHERE s.`net_amount` <> s.`gross_amount` + s.`adjustment_amount`',
                's.`code`'),

            $this->result('settlement_eligible_quantity_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s
                 WHERE s.`eligible_quantity` <> (SELECT COALESCE(SUM(l.`quantity`), 0) FROM `' . $LN . '` l
                     WHERE l.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`)', 's.`code`'),

            $this->result('settlement_line_count_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s
                 WHERE s.`line_count` <> (SELECT COUNT(*) FROM `' . $LN . '` l
                     WHERE l.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`)', 's.`code`'),

            $this->result('settlement_adjustment_invalid_type', self::SEVERITY_ERROR,
                'FROM `' . $AD . '` a WHERE a.`adjustment_type` NOT IN ('
                . self::quoteList(AdjustmentType::all()) . ')', 'a.`id_ts_settlement_adjustment`'),

            /* The amount is always positive; the type carries the sign. */
            $this->result('settlement_adjustment_not_positive', self::SEVERITY_ERROR,
                'FROM `' . $AD . '` a WHERE a.`amount` <= 0', 'a.`id_ts_settlement_adjustment`'),

            $this->result('settlement_adjustment_without_reason', self::SEVERITY_ERROR,
                'FROM `' . $AD . '` a WHERE a.`reason_code` = "" OR a.`created_by_employee` = 0',
                'a.`id_ts_settlement_adjustment`'),

            /* AN ADJUSTMENT RECORDED AFTER APPROVAL. The service refuses it;
               this catches one written another way (ADR-160). */
            $this->result('settlement_adjustment_after_approval', self::SEVERITY_ERROR,
                'FROM `' . $AD . '` a JOIN `' . $ST . '` s
                     ON s.`id_ts_settlement_statement` = a.`id_ts_settlement_statement`
                 WHERE s.`statement_status` IN (' . $approved . ')
                   AND s.`approved_at` IS NOT NULL AND a.`created_at` > s.`approved_at`',
                'a.`id_ts_settlement_adjustment`'),
        ];
    }

    /* ═══════════════════════ Payments (41–46) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function paymentChecks(): array
    {
        $p = _DB_PREFIX_;
        $ST = $p . SettlementRepository::TABLE_STATEMENT;
        $PY = $p . SettlementRepository::TABLE_PAYMENT;

        return [
            $this->result('settlement_payment_without_statement', self::SEVERITY_ERROR,
                'FROM `' . $PY . '` py LEFT JOIN `' . $ST . '` s
                     ON s.`id_ts_settlement_statement` = py.`id_ts_settlement_statement`
                 WHERE s.`id_ts_settlement_statement` IS NULL', 'py.`id_ts_settlement_payment`'),

            $this->result('settlement_payment_invalid_amount', self::SEVERITY_ERROR,
                'FROM `' . $PY . '` py WHERE py.`amount` <= 0 OR py.`recorded_by_employee` = 0',
                'py.`id_ts_settlement_payment`'),

            $this->result('settlement_payment_currency_not_mad', self::SEVERITY_ERROR,
                'FROM `' . $PY . '` py WHERE py.`currency_iso` <> "' . SettlementPolicy::CURRENCY . '"',
                'py.`id_ts_settlement_payment`'),

            /* MORE RECORDED THAN OWED. The service refuses it; this catches one
               that arrived another way. */
            $this->result('settlement_payment_exceeds_net', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s
                 WHERE (SELECT COALESCE(SUM(py.`amount`), 0) FROM `' . $PY . '` py
                     WHERE py.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`)
                   > s.`net_amount`', 's.`code`'),

            $this->result('settlement_paid_with_balance_outstanding', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s WHERE s.`payment_status` = "' . PaymentStatus::PAID . '"
                   AND (SELECT COALESCE(SUM(py.`amount`), 0) FROM `' . $PY . '` py
                        WHERE py.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`)
                     < s.`net_amount`', 's.`code`'),

            $this->result('settlement_unpaid_with_full_payments', self::SEVERITY_ERROR,
                'FROM `' . $ST . '` s WHERE s.`payment_status` = "' . PaymentStatus::UNPAID . '"
                   AND (SELECT COALESCE(SUM(py.`amount`), 0) FROM `' . $PY . '` py
                        WHERE py.`id_ts_settlement_statement` = s.`id_ts_settlement_statement`) > 0',
                's.`code`'),
        ];
    }

    /* ═══════════════════════ Boundaries (47–50) ═══════════════════════ */

    /** @return array<int, array<string, mixed>> */
    private function boundaryChecks(): array
    {
        $offenders = ['stock' => [], 'bank' => [], 'float' => [], 'pii' => []];

        foreach ($this->settlementSources() as $name => $code) {
            if (preg_match('/\b(INSERT\s+INTO|UPDATE)\b[^;]{0,160}(ts_stock_batch|ts_stock_movement)/i', $code)
                || preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,160}stock_available/i', $code)
                || preg_match('/UPDATE[^;]{0,80}`?' . preg_quote(_DB_PREFIX_, '/') . 'product`?\s+SET/i', $code)
                || strpos($code, 'StockLedgerService') !== false) {
                $offenders['stock'][] = $name;
            }

            /* No bank execution, no credentials. Recording a payment records
               that somebody paid; it does not pay (ADR-161). */
            if (preg_match('/\b(iban|swift|bic|bank_account|account_number|routing_number)\b/i', $code)
                || preg_match('/\b(curl_|fsockopen|file_get_contents\s*\(\s*[\'"]https?)/i', $code)) {
                $offenders['bank'][] = $name;
            }

            /* FLOAT IN A MONEY CALCULATION. It does not produce a wrong row; it
               produces a row that is wrong by a centime, sometimes (ADR-159). */
            if (preg_match('/\(float\)|floatval\s*\(|round\s*\(\s*\$[a-z_]*(amount|price|total)/i', $code)) {
                $offenders['float'][] = $name;
            }

            if (preg_match('/[\'"](customer_name|customer_email|customer_phone|firstname|lastname)[\'"]/i', $code)) {
                $offenders['pii'][] = $name;
            }
        }

        return [
            $this->staticResult('settlement_created_stock', self::SEVERITY_ERROR,
                count($offenders['stock']), implode(', ', $offenders['stock'])),
            $this->staticResult('settlement_bank_execution_or_credentials', self::SEVERITY_ERROR,
                count($offenders['bank']), implode(', ', $offenders['bank'])),
            $this->staticResult('settlement_float_arithmetic', self::SEVERITY_ERROR,
                count($offenders['float']), implode(', ', $offenders['float'])),
            $this->staticResult('settlement_customer_pii', self::SEVERITY_ERROR,
                count($offenders['pii']), implode(', ', $offenders['pii'])),
        ];
    }

    /** @return array<string, string> */
    private function settlementSources(): array
    {
        $paths = [
            'SettlementPolicy' => '/src/Domain/Settlement/SettlementPolicy.php',
            'SettlementCalculationService' => '/src/Application/Settlement/SettlementCalculationService.php',
            'SettlementApprovalService' => '/src/Application/Settlement/SettlementApprovalService.php',
            'SettlementPaymentRecordingService' => '/src/Application/Settlement/SettlementPaymentRecordingService.php',
            'SettlementRepository' => '/src/Infrastructure/Persistence/SettlementRepository.php',
        ];

        $out = [];

        foreach ($paths as $name => $path) {
            $full = $this->moduleDir . $path;

            if (is_file($full)) {
                /* Comments stripped first. Every one of these files explains in
                   prose that it moves no money and touches no ledger, and a
                   scan that read the prose would report the explanation as the
                   violation — as P11.5 learned twice. */
                $out[$name] = self::stripComments((string) file_get_contents($full));
            }
        }

        return $out;
    }

    /* ═══════════════════════ Helpers ═══════════════════════ */

    private static function stripComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }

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

        return [count($rows), implode(', ', array_slice(array_map(static function (array $r): string {
            return (string) $r['v'];
        }, $rows), 0, self::SAMPLE_LIMIT))];
    }

    private function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /** @return array<string, mixed> */
    private function result(string $key, string $severity, string $from, string $sampleColumn): array
    {
        $count = (int) $this->db->getValue('SELECT COUNT(*) ' . $from);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS('SELECT ' . $sampleColumn . ' ' . $from . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(static function (array $r) {
                    return (string) reset($r);
                }, $rows));
            }
        }

        return ['key' => $key, 'severity' => $severity, 'count' => $count,
                'sample' => $sample, 'target' => 'AdminTsSettlements'];
    }

    /** @return array<string, mixed> */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
                'sample' => $count > 0 ? substr($sample, 0, 500) : '', 'target' => 'AdminTsSettlements'];
    }
}
