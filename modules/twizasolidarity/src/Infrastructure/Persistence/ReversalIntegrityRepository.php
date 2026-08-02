<?php
/**
 * TWIZA Solidarity — sixty read-only checks on the reverse path.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOT ONE WRITE, ON ANY PATH.                                            │
 * │                                                                         │
 * │  No `execute`, no `insert`, no `update`, no `delete`, no transaction —  │
 * │  only `executeS` and `getValue`. A diagnostic that repaired something   │
 * │  would be changing the thing it was asked to look at.                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Five of them read SOURCE rather than rows, because the defect they look for
 * is a line of code. A bad row can be found tomorrow; a line of code that
 * writes bad rows keeps writing them. All five strip comments first, through
 * `token_get_all`, because a rule described in a docblock once satisfied the
 * scan that was looking for it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Reversal\AuthorizationStatus;
use Twiza\Solidarity\Domain\Reversal\CancellationType;
use Twiza\Solidarity\Domain\Reversal\CaseStatus;
use Twiza\Solidarity\Domain\Reversal\InspectionDecision;
use Twiza\Solidarity\Domain\Reversal\ReturnFindingCode;
use Twiza\Solidarity\Domain\Reversal\ReturnStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalType;
use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\Stock\MovementType;

final class ReversalIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /** @return string[] */
    public static function keys(): array
    {
        return [
            /* Structure */
            'reversal_schema_tables_missing',
            'reversal_schema_unique_keys_missing',
            'reversal_money_column_not_decimal',
            /* Cancellation cases */
            'cancellation_case_invalid_type',
            'cancellation_case_invalid_status',
            'cancellation_case_approved_without_employee',
            'cancellation_case_approved_without_hash',
            'cancellation_case_unapproved_with_hash',
            'cancellation_case_without_order',
            'cancellation_case_duplicate_active_scope',
            'cancellation_case_orphan_context',
            'cancellation_case_orphan_fulfillment',
            'cancellation_case_orphan_reservation',
            /* Authorizations */
            'return_authorization_invalid_status',
            'return_authorization_without_case',
            'return_authorization_on_unapproved_case',
            'return_authorization_without_fulfillment_item',
            'return_authorization_quantity_not_positive',
            'return_authorization_exceeds_consumed',
            'return_authorization_type_expects_no_return',
            /* Returns */
            'customer_return_invalid_status',
            'customer_return_without_authorization',
            'customer_return_without_sales_point',
            'customer_return_committed_without_movements',
            'customer_return_received_without_employee',
            /* Return items */
            'return_item_without_return',
            'return_item_without_allocation',
            'return_item_quantity_not_positive',
            'return_item_dispositions_do_not_balance',
            'return_item_exceeds_consumed',
            'return_item_accepted_without_location',
            'return_item_quarantine_location_wrong_type',
            'return_item_damaged_location_wrong_type',
            'return_item_sellable_without_inspection',
            'return_item_sellable_with_critical_finding',
            /* Inspections */
            'return_inspection_invalid_status',
            'return_inspection_invalid_decision',
            'return_inspection_completed_without_employee',
            'return_inspection_without_item',
            'return_finding_invalid_code',
            /* Ledger */
            'return_movement_not_positive',
            'return_movement_without_return_item',
            'return_movement_wrong_reference_type',
            'return_movement_duplicated_for_disposition',
            'sale_out_reversed_or_deleted',
            /* Financial */
            'settlement_reversal_invalid_type',
            'settlement_reversal_invalid_status',
            'settlement_reversal_without_line',
            'settlement_reversal_arithmetic_mismatch',
            'settlement_reversal_price_not_original_line',
            'settlement_reversal_exceeds_line',
            'settlement_reversal_duplicate_for_movement',
            'settlement_reversal_without_physical_event',
            'settlement_reversal_approved_without_employee',
            'settlement_reversal_settles_on_own_statement',
            /* Source scans */
            'reversal_modifies_original_event',
            'reversal_automatic_refund_path',
            'reversal_float_arithmetic',
            'reversal_customer_pii',
            'reversal_order_status_trigger',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function runAll(): array
    {
        if (!$this->tableExists('ts_cancellation_case')) {
            /* Before schema 13 there is nothing to check, and pretending
               otherwise would report fifty clean checks that never ran. */
            return [];
        }

        return array_merge(
            $this->structureChecks(),
            $this->caseChecks(),
            $this->authorizationChecks(),
            $this->returnChecks(),
            $this->itemChecks(),
            $this->inspectionChecks(),
            $this->ledgerChecks(),
            $this->financialChecks(),
            $this->boundaryChecks()
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function structureChecks(): array
    {
        $missing = [];

        foreach (['ts_cancellation_case', 'ts_return_authorization', 'ts_customer_return',
                  'ts_customer_return_item', 'ts_return_inspection',
                  'ts_return_inspection_finding', 'ts_settlement_reversal'] as $table) {
            if (!$this->tableExists($table)) {
                $missing[] = $table;
            }
        }

        $keys = [];

        foreach ([
            'ts_customer_return_item' => 'uq_ts_customer_return_item_scope',
            'ts_return_inspection' => 'uq_ts_return_inspection_item',
            'ts_settlement_reversal' => 'uq_ts_settlement_reversal_movement',
        ] as $table => $key) {
            if ($this->tableExists($table) && !$this->indexExists($table, $key)) {
                $keys[] = $key;
            }
        }

        /* Money must be DECIMAL. A float column would round somebody's credit
           by a centime, sometimes (ADR-159). */
        $money = [];

        foreach ([['ts_settlement_reversal', 'unit_purchase_price'],
                  ['ts_settlement_reversal', 'amount']] as [$table, $column]) {
            if (!$this->tableExists($table)) {
                continue;
            }

            $rows = $this->db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . $table
                . '` LIKE \'' . pSQL($column) . '\'');

            if (!is_array($rows) || $rows === []
                || stripos((string) $rows[0]['Type'], 'decimal') !== 0) {
                $money[] = $table . '.' . $column;
            }
        }

        return [
            $this->staticResult('reversal_schema_tables_missing', self::SEVERITY_ERROR,
                count($missing), implode(', ', $missing)),
            $this->staticResult('reversal_schema_unique_keys_missing', self::SEVERITY_ERROR,
                count($keys), implode(', ', $keys)),
            $this->staticResult('reversal_money_column_not_decimal', self::SEVERITY_ERROR,
                count($money), implode(', ', $money)),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function caseChecks(): array
    {
        $p = _DB_PREFIX_;
        $types = $this->quoted(CancellationType::all());
        $statuses = $this->quoted(CaseStatus::all());
        $approved = $this->quoted(array_values(array_filter(CaseStatus::all(),
            [CaseStatus::class, 'isApproved'])));
        $active = $this->quoted(array_values(array_filter(CaseStatus::all(),
            [CaseStatus::class, 'isActive'])));

        return [
            $this->result('cancellation_case_invalid_type', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_cancellation_case` WHERE `cancellation_type` NOT IN (' . $types . ')',
                '`code`'),
            $this->result('cancellation_case_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_cancellation_case` WHERE `case_status` NOT IN (' . $statuses . ')',
                '`code`'),
            $this->result('cancellation_case_approved_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_cancellation_case`
                 WHERE `case_status` IN (' . $approved . ')
                   AND (`approved_by_employee` IS NULL OR `approved_by_employee` = 0)', '`code`'),
            $this->result('cancellation_case_approved_without_hash', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_cancellation_case`
                 WHERE `case_status` IN (' . $approved . ')
                   AND (`payload_hash` IS NULL OR `payload_hash` = "")', '`code`'),
            $this->result('cancellation_case_unapproved_with_hash', self::SEVERITY_WARNING,
                'FROM `' . $p . 'ts_cancellation_case`
                 WHERE `case_status` NOT IN (' . $approved . ')
                   AND `payload_hash` IS NOT NULL AND `payload_hash` <> ""', '`code`'),
            $this->result('cancellation_case_without_order', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_cancellation_case` WHERE `id_order` = 0', '`code`'),
            $this->result('cancellation_case_duplicate_active_scope', self::SEVERITY_ERROR,
                'FROM (SELECT `id_order`, `cancellation_type`, COUNT(*) AS n
                       FROM `' . $p . 'ts_cancellation_case`
                       WHERE `case_status` IN (' . $active . ')
                       GROUP BY `id_order`, `cancellation_type` HAVING COUNT(*) > 1) d', '`id_order`'),
            $this->result('cancellation_case_orphan_context', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_cancellation_case` c
                 WHERE c.`id_ts_order_context` IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_order_context` o
                       WHERE o.`id_ts_order_context` = c.`id_ts_order_context`)', 'c.`code`'),
            $this->result('cancellation_case_orphan_fulfillment', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_cancellation_case` c
                 WHERE c.`id_ts_order_fulfillment` IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_order_fulfillment` f
                       WHERE f.`id_ts_order_fulfillment` = c.`id_ts_order_fulfillment`)', 'c.`code`'),
            $this->result('cancellation_case_orphan_reservation', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_cancellation_case` c
                 WHERE c.`id_ts_stock_reservation` IS NOT NULL
                   AND NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_stock_reservation` r
                       WHERE r.`id_ts_stock_reservation` = c.`id_ts_stock_reservation`)', 'c.`code`'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function authorizationChecks(): array
    {
        $p = _DB_PREFIX_;
        $statuses = $this->quoted(AuthorizationStatus::all());
        $approved = $this->quoted(array_values(array_filter(CaseStatus::all(),
            [CaseStatus::class, 'isApproved'])));
        $returning = $this->quoted(CancellationType::expectsPhysicalReturn());

        return [
            $this->result('return_authorization_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_authorization`
                 WHERE `authorization_status` NOT IN (' . $statuses . ')', '`code`'),
            $this->result('return_authorization_without_case', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_authorization` a
                 WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_cancellation_case` c
                     WHERE c.`id_ts_cancellation_case` = a.`id_ts_cancellation_case`)', 'a.`code`'),
            $this->result('return_authorization_on_unapproved_case', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_authorization` a
                 JOIN `' . $p . 'ts_cancellation_case` c
                     ON c.`id_ts_cancellation_case` = a.`id_ts_cancellation_case`
                 WHERE c.`case_status` NOT IN (' . $approved . ')', 'a.`code`'),
            $this->result('return_authorization_without_fulfillment_item', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_authorization` a
                 WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_fulfillment_item` fi
                     WHERE fi.`id_ts_fulfillment_item` = a.`id_ts_fulfillment_item`)', 'a.`code`'),
            $this->result('return_authorization_quantity_not_positive', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_authorization` WHERE `authorized_quantity` <= 0', '`code`'),
            $this->result('return_authorization_exceeds_consumed', self::SEVERITY_ERROR,
                'FROM (SELECT a.`id_ts_fulfillment_item` AS k,
                              SUM(a.`authorized_quantity`) AS authorized,
                              MAX(fi.`consumed_quantity`) AS consumed
                       FROM `' . $p . 'ts_return_authorization` a
                       JOIN `' . $p . 'ts_fulfillment_item` fi
                           ON fi.`id_ts_fulfillment_item` = a.`id_ts_fulfillment_item`
                       WHERE a.`authorization_status` <> "'
                           . pSQL(AuthorizationStatus::CANCELLED) . '"
                       GROUP BY a.`id_ts_fulfillment_item`
                       HAVING SUM(a.`authorized_quantity`) > MAX(fi.`consumed_quantity`)) d', '`k`'),
            $this->result('return_authorization_type_expects_no_return', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_authorization` a
                 JOIN `' . $p . 'ts_cancellation_case` c
                     ON c.`id_ts_cancellation_case` = a.`id_ts_cancellation_case`
                 WHERE c.`cancellation_type` NOT IN (' . $returning . ')', 'a.`code`'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function returnChecks(): array
    {
        $p = _DB_PREFIX_;
        $statuses = $this->quoted(ReturnStatus::all());
        $returnTypes = $this->quoted(MovementType::returnTypes());

        return [
            $this->result('customer_return_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return` WHERE `return_status` NOT IN (' . $statuses . ')',
                '`code`'),
            $this->result('customer_return_without_authorization', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return` r
                 WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_return_authorization` a
                     WHERE a.`id_ts_return_authorization` = r.`id_ts_return_authorization`)', 'r.`code`'),
            $this->result('customer_return_without_sales_point', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return` r
                 WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_sales_point` sp
                     WHERE sp.`id_ts_sales_point` = r.`id_ts_sales_point`)', 'r.`code`'),
            /* A committed return with no movement means stock was promised and
               never delivered into the ledger. */
            $this->result('customer_return_committed_without_movements', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return` r
                 WHERE r.`return_status` = "' . pSQL(ReturnStatus::COMMITTED) . '"
                   AND NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_stock_movement` m
                       WHERE m.`movement_type` IN (' . $returnTypes . ')
                         AND m.`reference_type` = "customer_return"
                         AND m.`reference_id` = r.`id_ts_customer_return`)
                   AND EXISTS (SELECT 1 FROM `' . $p . 'ts_customer_return_item` ri
                       WHERE ri.`id_ts_customer_return` = r.`id_ts_customer_return`
                         AND (ri.`accepted_quantity` + ri.`quarantined_quantity`
                              + ri.`damaged_quantity`) > 0)', 'r.`code`'),
            $this->result('customer_return_received_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return`
                 WHERE `received_at` IS NOT NULL
                   AND (`received_by_employee` IS NULL OR `received_by_employee` = 0)', '`code`'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function itemChecks(): array
    {
        $p = _DB_PREFIX_;
        $critical = $this->quoted(array_merge(
            ReturnFindingCode::critical(), ReturnFindingCode::identityMismatch()));

        return [
            $this->result('return_item_without_return', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return_item` ri
                 WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_customer_return` r
                     WHERE r.`id_ts_customer_return` = ri.`id_ts_customer_return`)',
                'ri.`id_ts_customer_return_item`'),
            $this->result('return_item_without_allocation', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return_item` ri
                 WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_fulfillment_allocation` fa
                     WHERE fa.`id_ts_fulfillment_allocation` = ri.`id_ts_fulfillment_allocation`)',
                'ri.`id_ts_customer_return_item`'),
            $this->result('return_item_quantity_not_positive', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return_item` WHERE `returned_quantity` <= 0',
                '`id_ts_customer_return_item`'),
            /* THE invariant. Every unit that came back has to be somewhere. */
            $this->result('return_item_dispositions_do_not_balance', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return_item` ri
                 JOIN `' . $p . 'ts_customer_return` r
                     ON r.`id_ts_customer_return` = ri.`id_ts_customer_return`
                 WHERE r.`return_status` IN ("' . pSQL(ReturnStatus::READY_TO_COMMIT) . '", "'
                     . pSQL(ReturnStatus::COMMITTED) . '")
                   AND (ri.`accepted_quantity` + ri.`quarantined_quantity`
                        + ri.`damaged_quantity` + ri.`rejected_quantity`) <> ri.`returned_quantity`',
                'ri.`id_ts_customer_return_item`'),
            $this->result('return_item_exceeds_consumed', self::SEVERITY_ERROR,
                'FROM (SELECT ri.`id_ts_fulfillment_allocation` AS k,
                              SUM(ri.`returned_quantity`) AS returned,
                              MAX(fa.`consumed_quantity`) AS consumed
                       FROM `' . $p . 'ts_customer_return_item` ri
                       JOIN `' . $p . 'ts_fulfillment_allocation` fa
                           ON fa.`id_ts_fulfillment_allocation` = ri.`id_ts_fulfillment_allocation`
                       JOIN `' . $p . 'ts_customer_return` r
                           ON r.`id_ts_customer_return` = ri.`id_ts_customer_return`
                       WHERE r.`return_status` <> "' . pSQL(ReturnStatus::CANCELLED) . '"
                       GROUP BY ri.`id_ts_fulfillment_allocation`
                       HAVING SUM(ri.`returned_quantity`) > MAX(fa.`consumed_quantity`)) d', '`k`'),
            $this->result('return_item_accepted_without_location', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return_item`
                 WHERE `accepted_quantity` > 0
                   AND (`id_ts_storage_location_accepted` IS NULL
                        OR `id_ts_storage_location_accepted` = 0)',
                '`id_ts_customer_return_item`'),
            $this->result('return_item_quarantine_location_wrong_type', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return_item` ri
                 JOIN `' . $p . 'ts_storage_location` l
                     ON l.`id_ts_storage_location` = ri.`id_ts_storage_location_quarantine`
                 WHERE ri.`quarantined_quantity` > 0
                   AND l.`location_type` <> "' . pSQL(LocationType::QUARANTINE) . '"',
                'ri.`id_ts_customer_return_item`'),
            $this->result('return_item_damaged_location_wrong_type', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return_item` ri
                 JOIN `' . $p . 'ts_storage_location` l
                     ON l.`id_ts_storage_location` = ri.`id_ts_storage_location_damaged`
                 WHERE ri.`damaged_quantity` > 0
                   AND l.`location_type` <> "' . pSQL(LocationType::DAMAGED) . '"',
                'ri.`id_ts_customer_return_item`'),
            /* Sellable stock that nobody inspected. */
            $this->result('return_item_sellable_without_inspection', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return_item` ri
                 JOIN `' . $p . 'ts_storage_location` l
                     ON l.`id_ts_storage_location` = ri.`id_ts_storage_location_accepted`
                 WHERE ri.`accepted_quantity` > 0
                   AND l.`location_type` = "' . pSQL(LocationType::SELLABLE) . '"
                   AND NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_return_inspection` i
                       WHERE i.`id_ts_customer_return_item` = ri.`id_ts_customer_return_item`
                         AND i.`inspection_status` = "completed")',
                'ri.`id_ts_customer_return_item`'),
            /* Sellable stock somebody inspected and found damaged. */
            $this->result('return_item_sellable_with_critical_finding', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_customer_return_item` ri
                 JOIN `' . $p . 'ts_storage_location` l
                     ON l.`id_ts_storage_location` = ri.`id_ts_storage_location_accepted`
                 JOIN `' . $p . 'ts_return_inspection` i
                     ON i.`id_ts_customer_return_item` = ri.`id_ts_customer_return_item`
                 JOIN `' . $p . 'ts_return_inspection_finding` f
                     ON f.`id_ts_return_inspection` = i.`id_ts_return_inspection`
                 WHERE ri.`accepted_quantity` > 0
                   AND l.`location_type` = "' . pSQL(LocationType::SELLABLE) . '"
                   AND f.`finding_code` IN (' . $critical . ')',
                'ri.`id_ts_customer_return_item`'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function inspectionChecks(): array
    {
        $p = _DB_PREFIX_;
        $decisions = $this->quoted(InspectionDecision::all());
        $codes = $this->quoted(ReturnFindingCode::all());

        return [
            $this->result('return_inspection_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_inspection`
                 WHERE `inspection_status` NOT IN ("pending", "completed", "cancelled")', '`id_ts_return_inspection`'),
            $this->result('return_inspection_invalid_decision', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_inspection`
                 WHERE `decision` IS NOT NULL AND `decision` NOT IN (' . $decisions . ')',
                '`id_ts_return_inspection`'),
            $this->result('return_inspection_completed_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_inspection`
                 WHERE `inspection_status` = "completed"
                   AND (`inspected_by_employee` IS NULL OR `inspected_by_employee` = 0)',
                '`id_ts_return_inspection`'),
            $this->result('return_inspection_without_item', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_inspection` i
                 WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_customer_return_item` ri
                     WHERE ri.`id_ts_customer_return_item` = i.`id_ts_customer_return_item`)',
                'i.`id_ts_return_inspection`'),
            $this->result('return_finding_invalid_code', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_return_inspection_finding`
                 WHERE `finding_code` NOT IN (' . $codes . ')', '`id_ts_return_inspection_finding`'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function ledgerChecks(): array
    {
        $p = _DB_PREFIX_;
        $returnTypes = $this->quoted(MovementType::returnTypes());

        return [
            $this->result('return_movement_not_positive', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_stock_movement`
                 WHERE `movement_type` IN (' . $returnTypes . ') AND `quantity_delta` <= 0',
                '`id_ts_stock_movement`'),
            $this->result('return_movement_without_return_item', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_stock_movement` m
                 WHERE m.`movement_type` IN (' . $returnTypes . ')
                   AND NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_customer_return_item` ri
                       WHERE ri.`id_ts_customer_return_item` = m.`reference_line_id`)',
                'm.`id_ts_stock_movement`'),
            $this->result('return_movement_wrong_reference_type', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_stock_movement`
                 WHERE `movement_type` IN (' . $returnTypes . ')
                   AND `reference_type` <> "customer_return"', '`id_ts_stock_movement`'),
            $this->result('return_movement_duplicated_for_disposition', self::SEVERITY_ERROR,
                'FROM (SELECT `reference_line_id` AS k, `movement_type` AS t, COUNT(*) AS n
                       FROM `' . $p . 'ts_stock_movement`
                       WHERE `movement_type` IN (' . $returnTypes . ')
                       GROUP BY `reference_line_id`, `movement_type`
                       HAVING COUNT(*) > 1) d', '`k`'),
            /* The one that matters most: a `sale_out` that somebody reversed
               or pointed a reversal at. The reverse path adds records; it does
               not unmake the sale (ADR-172). */
            $this->result('sale_out_reversed_or_deleted', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_stock_movement`
                 WHERE `movement_type` = "' . pSQL(MovementType::SALE_OUT) . '"
                   AND (`quantity_delta` >= 0 OR `reverses_movement_id` IS NOT NULL)',
                '`id_ts_stock_movement`'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function financialChecks(): array
    {
        $p = _DB_PREFIX_;
        $types = $this->quoted(ReversalType::all());
        $statuses = $this->quoted(ReversalStatus::all());
        $counting = $this->quoted(array_values(array_filter(ReversalStatus::all(),
            [ReversalStatus::class, 'countsAgainstLine'])));
        $approved = $this->quoted(array_values(array_filter(ReversalStatus::all(),
            [ReversalStatus::class, 'isApproved'])));
        $needsMovement = $this->quoted(ReversalType::requiringReturnMovement());

        return [
            $this->result('settlement_reversal_invalid_type', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_settlement_reversal` WHERE `reversal_type` NOT IN (' . $types . ')',
                '`code`'),
            $this->result('settlement_reversal_invalid_status', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_settlement_reversal` WHERE `reversal_status` NOT IN (' . $statuses . ')',
                '`code`'),
            $this->result('settlement_reversal_without_line', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_settlement_reversal` v
                 WHERE NOT EXISTS (SELECT 1 FROM `' . $p . 'ts_settlement_line` l
                     WHERE l.`id_ts_settlement_line` = v.`id_ts_settlement_line`)', 'v.`code`'),
            /* quantity x unit price must equal the amount, exactly. */
            $this->result('settlement_reversal_arithmetic_mismatch', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_settlement_reversal`
                 WHERE ROUND(`quantity` * `unit_purchase_price`, 6) <> ROUND(`amount`, 6)', '`code`'),
            /* The price must be the ORIGINAL LINE's, not anything else. */
            $this->result('settlement_reversal_price_not_original_line', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_settlement_reversal` v
                 JOIN `' . $p . 'ts_settlement_line` l
                     ON l.`id_ts_settlement_line` = v.`id_ts_settlement_line`
                 WHERE ROUND(v.`unit_purchase_price`, 6) <> ROUND(l.`unit_purchase_price`, 6)',
                'v.`code`'),
            $this->result('settlement_reversal_exceeds_line', self::SEVERITY_ERROR,
                'FROM (SELECT v.`id_ts_settlement_line` AS k, SUM(v.`quantity`) AS reversed,
                              MAX(l.`quantity`) AS settled
                       FROM `' . $p . 'ts_settlement_reversal` v
                       JOIN `' . $p . 'ts_settlement_line` l
                           ON l.`id_ts_settlement_line` = v.`id_ts_settlement_line`
                       WHERE v.`reversal_status` IN (' . $counting . ')
                       GROUP BY v.`id_ts_settlement_line`
                       HAVING SUM(v.`quantity`) > MAX(l.`quantity`)) d', '`k`'),
            $this->result('settlement_reversal_duplicate_for_movement', self::SEVERITY_ERROR,
                'FROM (SELECT `id_ts_stock_movement_return` AS k, COUNT(*) AS n
                       FROM `' . $p . 'ts_settlement_reversal`
                       WHERE `id_ts_stock_movement_return` IS NOT NULL
                       GROUP BY `id_ts_stock_movement_return` HAVING COUNT(*) > 1) d', '`k`'),
            $this->result('settlement_reversal_without_physical_event', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_settlement_reversal`
                 WHERE `reversal_type` IN (' . $needsMovement . ')
                   AND (`id_ts_stock_movement_return` IS NULL OR `id_ts_stock_movement_return` = 0)',
                '`code`'),
            $this->result('settlement_reversal_approved_without_employee', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_settlement_reversal`
                 WHERE `reversal_status` IN (' . $approved . ')
                   AND (`approved_by_employee` IS NULL OR `approved_by_employee` = 0)', '`code`'),
            /* A credit settled on the statement it reverses is that statement
               being edited by another name (ADR-178). */
            $this->result('settlement_reversal_settles_on_own_statement', self::SEVERITY_ERROR,
                'FROM `' . $p . 'ts_settlement_reversal` v
                 JOIN `' . $p . 'ts_settlement_line` l
                     ON l.`id_ts_settlement_line` = v.`id_ts_settlement_line`
                 WHERE v.`id_ts_settlement_statement_credit` IS NOT NULL
                   AND v.`id_ts_settlement_statement_credit` = l.`id_ts_settlement_statement`',
                'v.`code`'),
        ];
    }

    /**
     * The five source scans.
     *
     * @return array<int, array<string, mixed>>
     */
    private function boundaryChecks(): array
    {
        $offenders = ['original' => [], 'refund' => [], 'float' => [], 'pii' => [], 'status' => []];

        foreach ($this->reversalSources() as $name => $code) {
            /* MODIFYING AN ORIGINAL EVENT. The whole phase turns on this not
               happening (ADR-172). */
            if (preg_match('/\b(UPDATE|DELETE\s+FROM)\b[^;]{0,160}ts_stock_movement/i', $code)
                || preg_match('/\b(UPDATE|DELETE\s+FROM)\b[^;]{0,160}ts_settlement_line/i', $code)
                || preg_match('/\b(UPDATE|DELETE\s+FROM)\b[^;]{0,160}ts_settlement_statement/i', $code)
                || preg_match('/\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b[^;]{0,160}stock_available/i', $code)
                || preg_match('/\bUPDATE\b[^;]{0,120}`?\w*product`?\s+SET/i', $code)) {
                $offenders['original'][] = $name;
            }

            /* AN AUTOMATIC REFUND. TWIZA records that somebody was credited;
               it does not pay anybody (ADR-182).

               Looking for CODE that refunds, not for the word. The first
               version matched any occurrence of "refund" and fired on
               ReversalPolicy::describe(), whose text says TWIZA executes
               none — a scan that flags the sentence denying the thing is a
               scan nobody will keep. */
            if (preg_match('/(->|::)\s*\w*[Rr]efund\w*\s*\(/', $code)
                || preg_match('/\bnew\s+\w*(Refund|Gateway|Chargeback)\w*\s*\(/i', $code)
                || preg_match('/\$\w*(refund|chargeback|gateway|payment_intent)\w*\b/i', $code)
                || preg_match('/\b(curl_|fsockopen|stream_socket_client|SoapClient)/i', $code)
                || preg_match('/file_get_contents\s*\(\s*[\'"]https?/i', $code)
                || preg_match('/[\'"](iban|swift|bic|card_number|cvv)[\'"]\s*=>/i', $code)) {
                $offenders['refund'][] = $name;
            }

            if (preg_match('/\(float\)|floatval\s*\(|round\s*\(\s*\$[a-z_]*(amount|price|total)/i', $code)) {
                $offenders['float'][] = $name;
            }

            if (preg_match('/\b(firstname|lastname|customer_email|customer_name|customer_phone)\b/i', $code)) {
                $offenders['pii'][] = $name;
            }

            /* REVERSING ON AN ORDER STATUS. A status can be clicked back and
               goods cannot (ADR-183). */
            if (preg_match('/\bOrderState\b|\bgetCurrentState\s*\(|\bid_order_state\b/i', $code)) {
                $offenders['status'][] = $name;
            }
        }

        return [
            $this->staticResult('reversal_modifies_original_event', self::SEVERITY_ERROR,
                count($offenders['original']), implode(', ', $offenders['original'])),
            $this->staticResult('reversal_automatic_refund_path', self::SEVERITY_ERROR,
                count($offenders['refund']), implode(', ', $offenders['refund'])),
            $this->staticResult('reversal_float_arithmetic', self::SEVERITY_ERROR,
                count($offenders['float']), implode(', ', $offenders['float'])),
            $this->staticResult('reversal_customer_pii', self::SEVERITY_ERROR,
                count($offenders['pii']), implode(', ', $offenders['pii'])),
            $this->staticResult('reversal_order_status_trigger', self::SEVERITY_ERROR,
                count($offenders['status']), implode(', ', $offenders['status'])),
        ];
    }

    /** @return array<string, string> */
    private function reversalSources(): array
    {
        $paths = [
            'CancellationCaseService' => '/src/Application/Reversal/CancellationCaseService.php',
            'CancellationExecutionService' => '/src/Application/Reversal/CancellationExecutionService.php',
            'ReturnAuthorizationService' => '/src/Application/Reversal/ReturnAuthorizationService.php',
            'CustomerReturnService' => '/src/Application/Reversal/CustomerReturnService.php',
            'CustomerReturnCommitService' => '/src/Application/Reversal/CustomerReturnCommitService.php',
            'FinancialReversalService' => '/src/Application/Reversal/FinancialReversalService.php',
            'ReversalRepository' => '/src/Infrastructure/Persistence/ReversalRepository.php',
            'ReversalPolicy' => '/src/Domain/Reversal/ReversalPolicy.php',
        ];

        $out = [];

        foreach ($paths as $name => $path) {
            $file = _PS_MODULE_DIR_ . 'twizasolidarity' . $path;

            if (!is_readable($file)) {
                continue;
            }

            /* Comments stripped FIRST. A rule described in a docblock once
               satisfied the scan that was looking for it — the docblock
               contained the very word being searched for. */
            $out[$name] = self::stripComments((string) file_get_contents($file));
        }

        return $out;
    }

    /** Remove comments through the tokeniser rather than by regex. */
    private static function stripComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    continue;
                }

                $out .= $token[1];
                continue;
            }

            $out .= $token;
        }

        return $out;
    }

    /** @param string[] $values */
    private function quoted(array $values): string
    {
        return implode(',', array_map(static function (string $value): string {
            return '"' . pSQL($value) . '"';
        }, $values));
    }

    private function tableExists(string $table): bool
    {
        $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($rows) && $rows !== [];
    }

    private function indexExists(string $table, string $key): bool
    {
        $rows = $this->db->executeS('SHOW INDEX FROM `' . _DB_PREFIX_ . $table
            . '` WHERE Key_name = \'' . pSQL($key) . '\'');

        return is_array($rows) && $rows !== [];
    }

    /** @return array<string, mixed> */
    private function result(string $key, string $severity, string $from, string $sampleColumn): array
    {
        $count = (int) $this->db->getValue('SELECT COUNT(*) ' . $from);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS('SELECT ' . $sampleColumn . ' ' . $from
                . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(static function (array $row) {
                    return (string) reset($row);
                }, $rows));
            }
        }

        return ['key' => $key, 'severity' => $severity, 'count' => $count,
                'sample' => $sample, 'target' => 'AdminTsReturns'];
    }

    /** @return array<string, mixed> */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
                'sample' => $count > 0 ? substr($sample, 0, 500) : '', 'target' => 'AdminTsReturns'];
    }
}
