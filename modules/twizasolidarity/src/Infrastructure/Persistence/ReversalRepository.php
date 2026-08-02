<?php
/**
 * TWIZA Solidarity — reading and writing the reverse path.
 *
 * Every write here is an INSERT or a narrow status UPDATE. There is no method
 * that changes a quantity, a price or an amount after the fact, and no method
 * that deletes anything except the fixture cascade, which says so in its name.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOTHING IN THIS FILE TOUCHES AN ORIGINAL EVENT.                        │
 * │                                                                         │
 * │  No UPDATE against `ts_stock_movement`. No UPDATE against               │
 * │  `ts_settlement_line`. No UPDATE against `ts_settlement_statement`. The │
 * │  reverse path is written entirely in its own seven tables (ADR-172).    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Reversal\AuthorizationStatus;
use Twiza\Solidarity\Domain\Reversal\CaseStatus;
use Twiza\Solidarity\Domain\Reversal\ReturnStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalStatus;
use Twiza\Solidarity\Domain\Stock\MovementType;

final class ReversalRepository
{
    public const TABLE_CASE = 'ts_cancellation_case';
    public const TABLE_AUTHORIZATION = 'ts_return_authorization';
    public const TABLE_RETURN = 'ts_customer_return';
    public const TABLE_RETURN_ITEM = 'ts_customer_return_item';
    public const TABLE_INSPECTION = 'ts_return_inspection';
    public const TABLE_FINDING = 'ts_return_inspection_finding';
    public const TABLE_REVERSAL = 'ts_settlement_reversal';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /* ═══════════════════════════ Cancellation cases ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createCase(array $data): int
    {
        return $this->db->insert(self::TABLE_CASE, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findCase(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CASE . '`
             WHERE `id_ts_cancellation_case` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findCaseForUpdate(int $id): ?array
    {
        /* executeS, not getRow: PrestaShop appends LIMIT 1 to getRow, and
           `FOR UPDATE LIMIT 1` is a syntax error. */
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CASE . '`
             WHERE `id_ts_cancellation_case` = ' . (int) $id . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findCaseByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CASE . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Live cases for one order, optionally of one type.
     *
     * "Live" excludes resolved, rejected, cancelled and archived — an order
     * can be returned twice, and a finished case must not block the second.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeCasesForOrder(int $idOrder, ?string $type = null): array
    {
        $live = implode(',', array_map(static function (string $s): string {
            return '"' . pSQL($s) . '"';
        }, array_values(array_filter(CaseStatus::all(), [CaseStatus::class, 'isActive']))));

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_CASE . '`
             WHERE `id_order` = ' . (int) $idOrder . '
               AND `case_status` IN (' . $live . ')'
            . ($type === null ? '' : ' AND `cancellation_type` = "' . pSQL($type) . '"')
            . ' ORDER BY `id_ts_cancellation_case` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Move a case, and refuse to move it from a status it is no longer in.
     *
     * The `AND case_status = from` is the lock: two employees pressing approve
     * at once means one UPDATE affects a row and the other affects none.
     *
     * @param array<string, mixed> $extra
     */
    public function transitionCase(int $id, string $from, string $to, array $extra = []): bool
    {
        if (!CaseStatus::canTransition($from, $to)) {
            return false;
        }

        $sets = ['`case_status` = "' . pSQL($to) . '"'];

        foreach ($extra as $column => $value) {
            $sets[] = '`' . pSQL($column) . '` = '
                . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        $ok = $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_CASE . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_cancellation_case` = ' . (int) $id . '
               AND `case_status` = "' . pSQL($from) . '"'
        );

        return $ok && $this->db->Affected_Rows() > 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function searchCases(array $filters = [], int $limit = 100): array
    {
        $where = ['1'];

        if (!empty($filters['case_status'])) {
            $where[] = 'c.`case_status` = "' . pSQL((string) $filters['case_status']) . '"';
        }

        if (!empty($filters['id_order'])) {
            $where[] = 'c.`id_order` = ' . (int) $filters['id_order'];
        }

        $rows = $this->db->executeS(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '` a
                     WHERE a.`id_ts_cancellation_case` = c.`id_ts_cancellation_case`) AS `authorization_count`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '` r
                     WHERE r.`id_ts_cancellation_case` = c.`id_ts_cancellation_case`) AS `reversal_count`
             FROM `' . _DB_PREFIX_ . self::TABLE_CASE . '` c
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY c.`id_ts_cancellation_case` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countCases(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_CASE . '`');
    }

    public function nextCaseCode(string $now): string
    {
        return 'CAN-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /* ═══════════════════════════ Authorizations ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createAuthorization(array $data): int
    {
        return $this->db->insert(self::TABLE_AUTHORIZATION, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findAuthorization(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '`
             WHERE `id_ts_return_authorization` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findAuthorizationForUpdate(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '`
             WHERE `id_ts_return_authorization` = ' . (int) $id . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findAuthorizationByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * How many units of a fulfillment item are already spoken for.
     *
     * Counts every authorization that has not been cancelled — an expired one
     * still counted against the item while it was live, and re-authorizing the
     * same units on top of it is exactly the double-return this prevents.
     */
    public function authorizedQuantityForItem(int $idFulfillmentItem, int $excludeId = 0): int
    {
        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(`authorized_quantity`), 0)
             FROM `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '`
             WHERE `id_ts_fulfillment_item` = ' . (int) $idFulfillmentItem . '
               AND `authorization_status` NOT IN ("' . pSQL(AuthorizationStatus::CANCELLED) . '")'
            . ($excludeId > 0 ? ' AND `id_ts_return_authorization` <> ' . (int) $excludeId : '')
        );
    }

    /** @param array<string, mixed> $extra */
    public function transitionAuthorization(int $id, string $from, string $to, array $extra = []): bool
    {
        if (!AuthorizationStatus::canTransition($from, $to)) {
            return false;
        }

        $sets = ['`authorization_status` = "' . pSQL($to) . '"'];

        foreach ($extra as $column => $value) {
            $sets[] = '`' . pSQL($column) . '` = '
                . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        $ok = $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_return_authorization` = ' . (int) $id . '
               AND `authorization_status` = "' . pSQL($from) . '"'
        );

        return $ok && $this->db->Affected_Rows() > 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function authorizationsForCase(int $idCase): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '`
             WHERE `id_ts_cancellation_case` = ' . (int) $idCase . '
             ORDER BY `id_ts_return_authorization` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array<string, mixed>> */
    public function searchAuthorizations(array $filters = [], int $limit = 100): array
    {
        $where = ['1'];

        if (!empty($filters['authorization_status'])) {
            $where[] = 'a.`authorization_status` = "' . pSQL((string) $filters['authorization_status']) . '"';
        }

        $rows = $this->db->executeS(
            'SELECT a.*, c.`code` AS `case_code`, c.`cancellation_type`,
                    (SELECT COALESCE(SUM(ri.`returned_quantity`), 0)
                     FROM `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '` ri
                     JOIN `' . _DB_PREFIX_ . self::TABLE_RETURN . '` r
                         ON r.`id_ts_customer_return` = ri.`id_ts_customer_return`
                     WHERE r.`id_ts_return_authorization` = a.`id_ts_return_authorization`
                       AND r.`return_status` <> "' . pSQL(ReturnStatus::CANCELLED) . '") AS `received_quantity`
             FROM `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '` a
             LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_CASE . '` c
                 ON c.`id_ts_cancellation_case` = a.`id_ts_cancellation_case`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY a.`id_ts_return_authorization` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countAuthorizations(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '`');
    }

    public function nextAuthorizationCode(string $now): string
    {
        return 'RMA-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /* ═══════════════════════════ Returns ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createReturn(array $data): int
    {
        return $this->db->insert(self::TABLE_RETURN, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findReturn(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RETURN . '`
             WHERE `id_ts_customer_return` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findReturnForUpdate(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RETURN . '`
             WHERE `id_ts_customer_return` = ' . (int) $id . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findReturnByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RETURN . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @param array<string, mixed> $extra */
    public function transitionReturn(int $id, string $from, string $to, array $extra = []): bool
    {
        if (!ReturnStatus::canTransition($from, $to)) {
            return false;
        }

        $sets = ['`return_status` = "' . pSQL($to) . '"'];

        foreach ($extra as $column => $value) {
            $sets[] = '`' . pSQL($column) . '` = '
                . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        $ok = $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_RETURN . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_customer_return` = ' . (int) $id . '
               AND `return_status` = "' . pSQL($from) . '"'
        );

        return $ok && $this->db->Affected_Rows() > 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function returnsForAuthorization(int $idAuthorization): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RETURN . '`
             WHERE `id_ts_return_authorization` = ' . (int) $idAuthorization . '
             ORDER BY `id_ts_customer_return` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many units have physically come back on one authorization.
     *
     * Cancelled returns do not count; the goods were never accepted.
     */
    public function receivedQuantityForAuthorization(int $idAuthorization, int $excludeReturn = 0): int
    {
        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(ri.`returned_quantity`), 0)
             FROM `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '` ri
             JOIN `' . _DB_PREFIX_ . self::TABLE_RETURN . '` r
                 ON r.`id_ts_customer_return` = ri.`id_ts_customer_return`
             WHERE r.`id_ts_return_authorization` = ' . (int) $idAuthorization . '
               AND r.`return_status` <> "' . pSQL(ReturnStatus::CANCELLED) . '"'
            . ($excludeReturn > 0 ? ' AND r.`id_ts_customer_return` <> ' . (int) $excludeReturn : '')
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function searchReturns(array $filters = [], int $limit = 100): array
    {
        $where = ['1'];

        if (!empty($filters['return_status'])) {
            $where[] = 'r.`return_status` = "' . pSQL((string) $filters['return_status']) . '"';
        }

        if (!empty($filters['id_ts_return_authorization'])) {
            $where[] = 'r.`id_ts_return_authorization` = ' . (int) $filters['id_ts_return_authorization'];
        }

        $rows = $this->db->executeS(
            'SELECT r.*, a.`code` AS `authorization_code`, a.`authorized_quantity`,
                    a.`id_order`, a.`id_ts_order_fulfillment`, a.`id_ts_fulfillment_item`,
                    p.`code` AS `sales_point_code`,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '` ri
                     WHERE ri.`id_ts_customer_return` = r.`id_ts_customer_return`) AS `item_count`,
                    (SELECT COALESCE(SUM(ri.`returned_quantity`), 0)
                     FROM `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '` ri
                     WHERE ri.`id_ts_customer_return` = r.`id_ts_customer_return`) AS `returned_quantity`
             FROM `' . _DB_PREFIX_ . self::TABLE_RETURN . '` r
             LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '` a
                 ON a.`id_ts_return_authorization` = r.`id_ts_return_authorization`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` p
                 ON p.`id_ts_sales_point` = r.`id_ts_sales_point`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY r.`id_ts_customer_return` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countReturns(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_RETURN . '`');
    }

    public function nextReturnCode(string $now): string
    {
        return 'RET-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /* ═══════════════════════════ Return items ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createReturnItem(array $data): int
    {
        return $this->db->insert(self::TABLE_RETURN_ITEM, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /**
     * The ONLY update to a return item, and it writes dispositions and
     * locations — never the returned quantity, which is what physically
     * arrived and is not somebody's to revise.
     *
     * @param array<string, mixed> $data
     */
    public function updateReturnItemDispositions(int $id, array $data): bool
    {
        $allowed = ['accepted_quantity', 'quarantined_quantity', 'damaged_quantity',
            'rejected_quantity', 'id_ts_storage_location_accepted',
            'id_ts_storage_location_quarantine', 'id_ts_storage_location_damaged', 'updated_at'];

        $sets = [];

        foreach ($data as $column => $value) {
            if (!in_array($column, $allowed, true)) {
                continue;
            }

            $sets[] = '`' . pSQL($column) . '` = '
                . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        if ($sets === []) {
            return false;
        }

        return (bool) $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_customer_return_item` = ' . (int) $id
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function itemsForReturn(int $idReturn, bool $lock = false): array
    {
        $sql = 'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '`
                WHERE `id_ts_customer_return` = ' . (int) $idReturn . '
                ORDER BY `id_ts_customer_return_item` ASC';

        if ($lock) {
            $sql .= ' FOR UPDATE';
        }

        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many units of one ALLOCATION have already come back.
     *
     * Per allocation, not per item: an item may have left on three batches,
     * and returning three units does not say which batch they came from unless
     * the allocation is named.
     */
    public function returnedQuantityForAllocation(int $idAllocation, int $excludeReturn = 0): int
    {
        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(ri.`returned_quantity`), 0)
             FROM `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '` ri
             JOIN `' . _DB_PREFIX_ . self::TABLE_RETURN . '` r
                 ON r.`id_ts_customer_return` = ri.`id_ts_customer_return`
             WHERE ri.`id_ts_fulfillment_allocation` = ' . (int) $idAllocation . '
               AND r.`return_status` <> "' . pSQL(ReturnStatus::CANCELLED) . '"'
            . ($excludeReturn > 0 ? ' AND r.`id_ts_customer_return` <> ' . (int) $excludeReturn : '')
        );
    }

    public function countReturnItems(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '`');
    }

    /* ═══════════════════════════ Inspections ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createInspection(array $data): int
    {
        return $this->db->insert(self::TABLE_INSPECTION, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findInspectionForItem(int $idReturnItem): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_INSPECTION . '`
             WHERE `id_ts_customer_return_item` = ' . (int) $idReturnItem
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @param array<string, mixed> $data */
    public function completeInspection(int $id, array $data): bool
    {
        $allowed = ['inspection_status', 'decision', 'inspected_by_employee',
            'inspected_at', 'notes_internal', 'updated_at'];

        $sets = [];

        foreach ($data as $column => $value) {
            if (!in_array($column, $allowed, true)) {
                continue;
            }

            $sets[] = '`' . pSQL($column) . '` = '
                . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        if ($sets === []) {
            return false;
        }

        return (bool) $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_INSPECTION . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_return_inspection` = ' . (int) $id
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function inspectionsForReturn(int $idReturn): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_INSPECTION . '`
             WHERE `id_ts_customer_return` = ' . (int) $idReturn . '
             ORDER BY `id_ts_return_inspection` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @param array<string, mixed> $data */
    public function createFinding(array $data): int
    {
        return $this->db->insert(self::TABLE_FINDING, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function findingsForInspection(int $idInspection): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_FINDING . '`
             WHERE `id_ts_return_inspection` = ' . (int) $idInspection . '
             ORDER BY `id_ts_return_inspection_finding` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @return string[] */
    public function findingCodesForItem(int $idReturnItem): array
    {
        $rows = $this->db->executeS(
            'SELECT f.`finding_code`
             FROM `' . _DB_PREFIX_ . self::TABLE_FINDING . '` f
             JOIN `' . _DB_PREFIX_ . self::TABLE_INSPECTION . '` i
                 ON i.`id_ts_return_inspection` = f.`id_ts_return_inspection`
             WHERE i.`id_ts_customer_return_item` = ' . (int) $idReturnItem
        );

        return is_array($rows) ? array_column($rows, 'finding_code') : [];
    }

    public function countInspections(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_INSPECTION . '`');
    }

    /* ═══════════════════════════ Financial reversals ═══════════════════════════ */

    /** @param array<string, mixed> $data */
    public function createReversal(array $data): int
    {
        return $this->db->insert(self::TABLE_REVERSAL, $data, true) ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<string, mixed>|null */
    public function findReversal(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`
             WHERE `id_ts_settlement_reversal` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findReversalForUpdate(int $id): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`
             WHERE `id_ts_settlement_reversal` = ' . (int) $id . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findReversalByOperationKey(string $key): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`
             WHERE `operation_key` = "' . pSQL($key) . '"'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findReversalByReturnMovement(int $idMovement): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`
             WHERE `id_ts_stock_movement_return` = ' . (int) $idMovement
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Units of one settlement line already claimed by a reversal.
     *
     * Rejected and cancelled reversals are excluded: the units they named are
     * free for a correct record to claim.
     */
    public function reversedQuantityForLine(int $idLine, int $excludeId = 0): int
    {
        $counting = implode(',', array_map(static function (string $s): string {
            return '"' . pSQL($s) . '"';
        }, array_values(array_filter(ReversalStatus::all(),
            [ReversalStatus::class, 'countsAgainstLine']))));

        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(`quantity`), 0)
             FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`
             WHERE `id_ts_settlement_line` = ' . (int) $idLine . '
               AND `reversal_status` IN (' . $counting . ')'
            . ($excludeId > 0 ? ' AND `id_ts_settlement_reversal` <> ' . (int) $excludeId : '')
        );
    }

    /** Lock every reversal of a line, so a concurrent credit cannot slip past. */
    public function lockReversalsForLine(int $idLine): void
    {
        $this->db->executeS(
            'SELECT `id_ts_settlement_reversal` FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`
             WHERE `id_ts_settlement_line` = ' . (int) $idLine . ' FOR UPDATE'
        );
    }

    /** @param array<string, mixed> $extra */
    public function transitionReversal(int $id, string $from, string $to, array $extra = []): bool
    {
        if (!ReversalStatus::canTransition($from, $to)) {
            return false;
        }

        $sets = ['`reversal_status` = "' . pSQL($to) . '"'];

        foreach ($extra as $column => $value) {
            $sets[] = '`' . pSQL($column) . '` = '
                . ($value === null ? 'NULL' : '"' . pSQL((string) $value) . '"');
        }

        $ok = $this->db->execute(
            'UPDATE `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`
             SET ' . implode(', ', $sets) . '
             WHERE `id_ts_settlement_reversal` = ' . (int) $id . '
               AND `reversal_status` = "' . pSQL($from) . '"'
        );

        return $ok && $this->db->Affected_Rows() > 0;
    }

    /** @return array<int, array<string, mixed>> */
    public function searchReversals(array $filters = [], int $limit = 100): array
    {
        $where = ['1'];

        if (!empty($filters['reversal_status'])) {
            $where[] = 'v.`reversal_status` = "' . pSQL((string) $filters['reversal_status']) . '"';
        }

        $rows = $this->db->executeS(
            'SELECT v.*, l.`quantity` AS `line_quantity`,
                    l.`unit_purchase_price` AS `line_unit_price`,
                    l.`line_amount` AS `line_amount`,
                    l.`id_ts_cooperative_snapshot`, l.`supply_mode_snapshot`,
                    s.`code` AS `statement_code`, s.`statement_status`, s.`payment_status`,
                    c.`code` AS `case_code`, c.`cancellation_type`,
                    r.`code` AS `return_code`
             FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '` v
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_settlement_line` l
                 ON l.`id_ts_settlement_line` = v.`id_ts_settlement_line`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_settlement_statement` s
                 ON s.`id_ts_settlement_statement` = l.`id_ts_settlement_statement`
             LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_CASE . '` c
                 ON c.`id_ts_cancellation_case` = v.`id_ts_cancellation_case`
             LEFT JOIN `' . _DB_PREFIX_ . self::TABLE_RETURN . '` r
                 ON r.`id_ts_customer_return` = v.`id_ts_customer_return`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY v.`id_ts_settlement_reversal` DESC
             LIMIT ' . max(1, min(500, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countReversals(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`');
    }

    public function nextReversalCode(string $now): string
    {
        return 'REV-' . date('Ymd', strtotime($now)) . '-' . strtoupper(bin2hex(random_bytes(3)));
    }

    /* ═══════════════════════════ Reads across the boundary ═══════════════════════════ */

    /**
     * The original allocation a return is coming back against, with everything
     * needed to price and place it — read, never written.
     *
     * @return array<string, mixed>|null
     */
    public function originalAllocation(int $idAllocation, bool $lock = false): ?array
    {
        $sql = 'SELECT fa.*, fi.`id_ts_order_fulfillment`, fi.`id_order_detail`,
                       fi.`id_product_snapshot`, fi.`id_product_attribute_snapshot`,
                       fi.`consumed_quantity` AS `item_consumed_quantity`,
                       b.`id_ts_cooperative_product_offer`, b.`id_ts_cooperative_snapshot`,
                       b.`purchase_price_snapshot`, b.`currency_iso_snapshot`,
                       b.`supply_mode_snapshot`, b.`supplier_lot_reference`,
                       b.`production_date`, b.`expiry_date`, b.`code` AS `batch_code`,
                       f.`id_order`, f.`id_ts_sales_point`
                FROM `' . _DB_PREFIX_ . 'ts_fulfillment_allocation` fa
                JOIN `' . _DB_PREFIX_ . 'ts_fulfillment_item` fi
                    ON fi.`id_ts_fulfillment_item` = fa.`id_ts_fulfillment_item`
                JOIN `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
                    ON f.`id_ts_order_fulfillment` = fi.`id_ts_order_fulfillment`
                JOIN `' . _DB_PREFIX_ . 'ts_stock_batch` b
                    ON b.`id_ts_stock_batch` = fa.`id_ts_stock_batch`
                WHERE fa.`id_ts_fulfillment_allocation` = ' . (int) $idAllocation;

        if ($lock) {
            /* The BATCH is not locked here — this is a read of frozen
               snapshot columns, and locking a batch from the return path
               would deadlock against a concurrent sale on the same batch. */
            $sql .= ' FOR UPDATE';
        }

        $rows = $this->db->executeS($sql);

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The settlement line that priced one `sale_out`, if there is one.
     *
     * @return array<string, mixed>|null
     */
    public function settlementLineForMovement(int $idMovement): ?array
    {
        $rows = $this->db->executeS(
            'SELECT l.*, s.`statement_status`, s.`payment_status`, s.`code` AS `statement_code`,
                    s.`id_ts_settlement_period`
             FROM `' . _DB_PREFIX_ . 'ts_settlement_line` l
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_settlement_statement` s
                 ON s.`id_ts_settlement_statement` = l.`id_ts_settlement_statement`
             WHERE l.`id_ts_stock_movement` = ' . (int) $idMovement
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The `sale_out` movements an allocation produced.
     *
     * @return array<int, array<string, mixed>>
     */
    public function saleMovementsForAllocation(int $idAllocation): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
             WHERE `movement_type` = "' . pSQL(MovementType::SALE_OUT) . '"
               AND `reference_type` = "fulfillment"
               AND `reference_line_id` = ' . (int) $idAllocation . '
             ORDER BY `id_ts_stock_movement` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Return movements already posted for one return item.
     *
     * @return array<int, array<string, mixed>>
     */
    public function returnMovementsForItem(int $idReturnItem): array
    {
        $types = implode(',', array_map(static function (string $t): string {
            return '"' . pSQL($t) . '"';
        }, MovementType::returnTypes()));

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
             WHERE `movement_type` IN (' . $types . ')
               AND `reference_type` = "customer_return"
               AND `reference_line_id` = ' . (int) $idReturnItem . '
             ORDER BY `id_ts_stock_movement` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════════ Usage guards ═══════════════════════════ */

    /**
     * Reverse-path records that depend on an order context.
     *
     * @return array<string, int>
     */
    public function orderContextUsage(int $idContext): array
    {
        return ['cancellation_cases' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_CASE . '`
             WHERE `id_ts_order_context` = ' . (int) $idContext)];
    }

    /** @return array<string, int> */
    public function fulfillmentUsage(int $idFulfillment): array
    {
        return [
            'cancellation_cases' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_CASE . '`
                 WHERE `id_ts_order_fulfillment` = ' . (int) $idFulfillment),
            'return_authorizations' => (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_AUTHORIZATION . '`
                 WHERE `id_ts_order_fulfillment` = ' . (int) $idFulfillment),
        ];
    }

    /** @return array<string, int> */
    public function fulfillmentAllocationUsage(int $idAllocation): array
    {
        return ['return_items' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '`
             WHERE `id_ts_fulfillment_allocation` = ' . (int) $idAllocation)];
    }

    /** @return array<string, int> */
    public function reservationUsage(int $idReservation): array
    {
        return ['cancellation_cases' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_CASE . '`
             WHERE `id_ts_stock_reservation` = ' . (int) $idReservation)];
    }

    /** @return array<string, int> */
    public function movementUsage(int $idMovement): array
    {
        return ['settlement_reversals' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`
             WHERE `id_ts_stock_movement_return` = ' . (int) $idMovement)];
    }

    /**
     * Return batches that originated from one batch.
     *
     * Read from the movements, because a return batch is linked to its origin
     * by the allocation the goods left on rather than by a column somebody
     * could edit.
     *
     * @return array<string, int>
     */
    public function batchUsage(int $idBatch): array
    {
        $types = implode(',', array_map(static function (string $t): string {
            return '"' . pSQL($t) . '"';
        }, MovementType::returnTypes()));

        return ['return_movements' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
             WHERE `movement_type` IN (' . $types . ')
               AND `id_ts_stock_batch` = ' . (int) $idBatch)];
    }

    /** @return array<string, int> */
    public function settlementLineUsage(int $idLine): array
    {
        return ['settlement_reversals' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_REVERSAL . '`
             WHERE `id_ts_settlement_line` = ' . (int) $idLine)];
    }

    /** @return array<string, int> */
    public function salesPointUsage(int $idPoint): array
    {
        return ['customer_returns' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_RETURN . '`
             WHERE `id_ts_sales_point` = ' . (int) $idPoint)];
    }

    /** @return array<string, int> */
    public function storageLocationUsage(int $idLocation): array
    {
        return ['return_items' => (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE_RETURN_ITEM . '`
             WHERE `id_ts_storage_location_accepted` = ' . (int) $idLocation . '
                OR `id_ts_storage_location_quarantine` = ' . (int) $idLocation . '
                OR `id_ts_storage_location_damaged` = ' . (int) $idLocation)];
    }

    /* ═══════════════════════════ Fixtures ═══════════════════════════ */

    /**
     * Remove one cancellation case and everything hanging from it.
     *
     * FOR FIXTURES. There is no operator-facing delete for any reverse-path
     * record, and there must never be one: a return that was committed is the
     * explanation for stock that exists.
     */
    /**
     * The movements one committed return posted, and the batches they made.
     *
     * FOR FIXTURES ONLY. Nothing operator-facing deletes a movement: the
     * ledger is append-only, and a return movement is the explanation for
     * stock that exists (ADR-053, ADR-172).
     */
    public function deleteReturnLedgerForFixture(int $idReturn): int
    {
        $types = implode(',', array_map(static function (string $t): string {
            return '"' . pSQL($t) . '"';
        }, MovementType::returnTypes()));

        $rows = $this->db->executeS(
            'SELECT `id_ts_stock_movement`, `id_ts_stock_batch`
             FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
             WHERE `movement_type` IN (' . $types . ')
               AND `reference_type` = "customer_return"
               AND `reference_id` = ' . (int) $idReturn
        );

        $removed = 0;
        $batches = [];

        foreach ((array) $rows as $row) {
            $batches[(int) $row['id_ts_stock_batch']] = true;
            $removed += (int) $this->db->delete('ts_stock_movement',
                '`id_ts_stock_movement` = ' . (int) $row['id_ts_stock_movement']);
        }

        foreach (array_keys($batches) as $idBatch) {
            /* Only if nothing else is left on it — a batch with another
               movement is not this fixture's to remove. */
            $others = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
                 WHERE `id_ts_stock_batch` = ' . (int) $idBatch);

            if ($others === 0) {
                $removed += (int) $this->db->delete('ts_stock_batch',
                    '`id_ts_stock_batch` = ' . (int) $idBatch);
            }
        }

        return $removed;
    }

    public function deleteCaseCascadeForFixture(int $idCase): int
    {
        $removed = 0;

        foreach ($this->authorizationsForCase($idCase) as $authorization) {
            $idAuthorization = (int) $authorization['id_ts_return_authorization'];

            foreach ($this->returnsForAuthorization($idAuthorization) as $return) {
                $idReturn = (int) $return['id_ts_customer_return'];

                /* The movements a committed return posted, and the batches
                   they created. Fixture-only: the first version of this left
                   four return batches behind on the live store, because
                   `p9_clean` matches batch codes it made and a return batch is
                   named after the batch it came FROM. */
                $removed += $this->deleteReturnLedgerForFixture($idReturn);

                foreach ($this->inspectionsForReturn($idReturn) as $inspection) {
                    $removed += (int) $this->db->delete(self::TABLE_FINDING,
                        '`id_ts_return_inspection` = ' . (int) $inspection['id_ts_return_inspection']);
                }

                $removed += (int) $this->db->delete(self::TABLE_INSPECTION,
                    '`id_ts_customer_return` = ' . $idReturn);
                $removed += (int) $this->db->delete(self::TABLE_RETURN_ITEM,
                    '`id_ts_customer_return` = ' . $idReturn);
                $removed += (int) $this->db->delete(self::TABLE_RETURN,
                    '`id_ts_customer_return` = ' . $idReturn);
            }

            $removed += (int) $this->db->delete(self::TABLE_AUTHORIZATION,
                '`id_ts_return_authorization` = ' . $idAuthorization);
        }

        $removed += (int) $this->db->delete(self::TABLE_REVERSAL,
            '`id_ts_cancellation_case` = ' . (int) $idCase);
        $removed += (int) $this->db->delete(self::TABLE_CASE,
            '`id_ts_cancellation_case` = ' . (int) $idCase);

        return $removed;
    }
}
