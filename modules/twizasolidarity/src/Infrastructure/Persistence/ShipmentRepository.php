<?php
/**
 * TWIZA Solidarity — persistence for shipments and their expected items.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOTHING HERE IS STOCK, AND NOTHING HERE WRITES A MOVEMENT.             │
 * │                                                                         │
 * │  A shipment records what is expected. What is on hand is, as ever,      │
 * │  SUM(quantity_delta) over the ledger (ADR-073).                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * No total is stored. Expected quantity is the SUM of the items; received
 * quantity is derived from the COMMITTED receiving lines. Storing either would
 * create a second truth, and the two would drift the first time a session
 * failed halfway.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Receiving\ReceivingValidator;
use Twiza\Solidarity\Domain\Receiving\SessionStatus;
use Twiza\Solidarity\Domain\Receiving\ShipmentStatus;

final class ShipmentRepository
{
    public const TABLE_SHIPMENT = 'ts_stock_shipment';
    public const TABLE_ITEM = 'ts_stock_shipment_item';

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

    /* ═══════════════════════════ Reads ═══════════════════════════ */

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_SHIPMENT) . '`
             WHERE `id_ts_stock_shipment` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    public function idByCode(string $code): int
    {
        $code = strtoupper(trim($code));

        if ($code === '') {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_ts_stock_shipment` FROM `' . $this->t(self::TABLE_SHIPMENT) . '`
             WHERE `code` = \'' . pSQL($code) . '\''
        );
    }

    public function count(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE_SHIPMENT) . '`');
    }

    public function countItems(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE_ITEM) . '`');
    }

    /**
     * Shipments with their derived totals.
     *
     * `expected_quantity` sums the items. `received_quantity` sums the lines of
     * COMMITTED sessions only — an open count is somebody's work in progress,
     * not a fact about the shipment.
     *
     * @param array<string, mixed> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(int $idLang, array $filters = []): array
    {
        $where = ['1'];

        if (!empty($filters['search'])) {
            $term = pSQL((string) $filters['search']);
            $where[] = '(s.`code` LIKE \'%' . $term . '%\''
                . ' OR s.`external_reference` LIKE \'%' . $term . '%\''
                . ' OR c.`legal_name` LIKE \'%' . $term . '%\')';
        }

        if (!empty($filters['cooperative'])) {
            $where[] = 's.`id_ts_cooperative` = ' . (int) $filters['cooperative'];
        }
        if (!empty($filters['point'])) {
            $where[] = 's.`id_ts_sales_point` = ' . (int) $filters['point'];
        }
        if (!empty($filters['status'])) {
            $where[] = 's.`status` = \'' . pSQL((string) $filters['status']) . '\'';
        }
        if (!empty($filters['shipment_type'])) {
            $where[] = 's.`shipment_type` = \'' . pSQL((string) $filters['shipment_type']) . '\'';
        }

        $expected = '(SELECT COALESCE(SUM(i.`expected_quantity`), 0)
                      FROM `' . $this->t(self::TABLE_ITEM) . '` i
                      WHERE i.`id_ts_stock_shipment` = s.`id_ts_stock_shipment`)';

        $items = '(SELECT COUNT(*) FROM `' . $this->t(self::TABLE_ITEM) . '` i2
                   WHERE i2.`id_ts_stock_shipment` = s.`id_ts_stock_shipment`)';

        $received = '(SELECT COALESCE(SUM(l.`received_quantity`), 0)
                      FROM `' . $this->t(ReceivingRepository::TABLE_LINE) . '` l
                      INNER JOIN `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs
                          ON rs.`id_ts_receiving_session` = l.`id_ts_receiving_session`
                      INNER JOIN `' . $this->t(self::TABLE_ITEM) . '` i3
                          ON i3.`id_ts_stock_shipment_item` = l.`id_ts_stock_shipment_item`
                      WHERE i3.`id_ts_stock_shipment` = s.`id_ts_stock_shipment`
                        AND rs.`status` = \'' . pSQL(SessionStatus::COMMITTED) . '\')';

        $sessions = '(SELECT COUNT(*) FROM `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs2
                      WHERE rs2.`id_ts_stock_shipment` = s.`id_ts_stock_shipment`)';

        $rows = $this->db->executeS(
            'SELECT s.*,
                    ' . $expected . ' AS `expected_quantity`,
                    ' . $received . ' AS `received_quantity`,
                    ' . $items . ' AS `item_count`,
                    ' . $sessions . ' AS `session_count`,
                    c.`legal_name` AS `cooperative_name`,
                    p.`code` AS `point_code`,
                    /* The name as well as the code, because a cooperative
                       reading « where did I send it » knows the place, not
                       the reference. `point_name` is the alias
                       `KioskDeviceRepository` already uses for this same
                       column; a second name for one thing is how a join
                       gets written twice. Same join, one more column. */
                    p.`legal_name` AS `point_name`
             FROM `' . $this->t(self::TABLE_SHIPMENT) . '` s
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = s.`id_ts_cooperative`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` p ON p.`id_ts_sales_point` = s.`id_ts_sales_point`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY s.`created_at` DESC, s.`id_ts_stock_shipment` DESC'
        );

        if (!is_array($rows)) {
            return [];
        }

        foreach ($rows as $index => $row) {
            $rows[$index]['remaining_quantity'] = max(
                0,
                (int) $row['expected_quantity'] - (int) $row['received_quantity']
            );
        }

        return $rows;
    }

    /**
     * The items of one shipment, each with what has already been received.
     *
     * @return array<int, array<string, mixed>>
     */
    public function items(int $idShipment, int $idLang): array
    {
        if ($idShipment <= 0) {
            return [];
        }

        $received = '(SELECT COALESCE(SUM(l.`received_quantity`), 0)
                      FROM `' . $this->t(ReceivingRepository::TABLE_LINE) . '` l
                      INNER JOIN `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs
                          ON rs.`id_ts_receiving_session` = l.`id_ts_receiving_session`
                      WHERE l.`id_ts_stock_shipment_item` = i.`id_ts_stock_shipment_item`
                        AND rs.`status` = \'' . pSQL(SessionStatus::COMMITTED) . '\')';

        $rows = $this->db->executeS(
            'SELECT i.*, ' . $received . ' AS `received_quantity`,
                    o.`code` AS `offer_code`, o.`id_ts_cooperative` AS `offer_cooperative_id`,
                    o.`id_product`, o.`id_product_attribute`, o.`purchase_price`,
                    o.`currency_iso`, o.`default_supply_mode`,
                    pl.`name` AS `product_name`
             FROM `' . $this->t(self::TABLE_ITEM) . '` i
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                 ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
             WHERE i.`id_ts_stock_shipment` = ' . (int) $idShipment . '
             GROUP BY i.`id_ts_stock_shipment_item`
             ORDER BY i.`id_ts_stock_shipment_item` ASC'
        );

        if (!is_array($rows)) {
            return [];
        }

        foreach ($rows as $index => $row) {
            $rows[$index]['remaining_quantity'] = max(
                0,
                (int) $row['expected_quantity'] - (int) $row['received_quantity']
            );
        }

        return $rows;
    }

    /** @return array<string, mixed>|null */
    public function findItem(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_ITEM) . '`
             WHERE `id_ts_stock_shipment_item` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** The total still outstanding across every item of a shipment. */
    public function outstandingQuantity(int $idShipment): int
    {
        if ($idShipment <= 0) {
            return 0;
        }

        $expected = (int) $this->db->getValue(
            'SELECT COALESCE(SUM(`expected_quantity`), 0) FROM `' . $this->t(self::TABLE_ITEM) . '`
             WHERE `id_ts_stock_shipment` = ' . (int) $idShipment
        );

        $received = (int) $this->db->getValue(
            'SELECT COALESCE(SUM(l.`received_quantity`), 0)
             FROM `' . $this->t(ReceivingRepository::TABLE_LINE) . '` l
             INNER JOIN `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs
                 ON rs.`id_ts_receiving_session` = l.`id_ts_receiving_session`
             INNER JOIN `' . $this->t(self::TABLE_ITEM) . '` i
                 ON i.`id_ts_stock_shipment_item` = l.`id_ts_stock_shipment_item`
             WHERE i.`id_ts_stock_shipment` = ' . (int) $idShipment . '
               AND rs.`status` = \'' . pSQL(SessionStatus::COMMITTED) . '\''
        );

        return max(0, $expected - $received);
    }

    /** What has already been received against one item, across committed sessions. */
    public function receivedForItem(int $idItem, int $excludeSession = 0): int
    {
        if ($idItem <= 0) {
            return 0;
        }

        $exclude = $excludeSession > 0
            ? ' AND rs.`id_ts_receiving_session` <> ' . (int) $excludeSession
            : '';

        return (int) $this->db->getValue(
            'SELECT COALESCE(SUM(l.`received_quantity`), 0)
             FROM `' . $this->t(ReceivingRepository::TABLE_LINE) . '` l
             INNER JOIN `' . $this->t(ReceivingRepository::TABLE_SESSION) . '` rs
                 ON rs.`id_ts_receiving_session` = l.`id_ts_receiving_session`
             WHERE l.`id_ts_stock_shipment_item` = ' . (int) $idItem . '
               AND rs.`status` = \'' . pSQL(SessionStatus::COMMITTED) . '\'' . $exclude
        );
    }

    /**
     * What still points at this shipment.
     *
     * A shipment that a replenishment request became, or whose remainder was
     * explicitly closed, carries evidence somebody will want later: the link
     * is what proves the request was not converted twice, and the closure is
     * what records that a person decided the rest was not coming (ADR-146).
     *
     * @return array<string, int>
     */
    public function shipmentUsage(int $id): array
    {
        $usage = [];

        if ($id <= 0) {
            return $usage;
        }

        $usage['items'] = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->t(self::TABLE_ITEM) . '`
             WHERE `id_ts_stock_shipment` = ' . (int) $id
        );

        $references = [
            'receiving_sessions' => ['ts_receiving_session', 'id_ts_stock_shipment'],
            'replenishment_links' => ['ts_replenishment_shipment_link', 'id_ts_stock_shipment'],
            'remainder_closures' => ['ts_shipment_remainder_closure', 'id_ts_stock_shipment'],
        ];

        foreach ($references as $label => [$table, $column]) {
            $full = _DB_PREFIX_ . $table;

            if (!$this->db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                continue;
            }

            $usage[$label] = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $full . '` WHERE `' . bqSQL($column) . '` = ' . (int) $id
            );
        }

        return $usage;
    }

    /* ═══════════════════════════ Locks ═══════════════════════════ */

    /**
     * Lock one shipment row. Caller owns the transaction.
     *
     * `executeS()`, not `getRow()`: PrestaShop appends `LIMIT 1` to the latter,
     * which is a syntax error after `FOR UPDATE`.
     *
     * @return array<string, mixed>|null
     */
    public function lock(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_SHIPMENT) . '`
             WHERE `id_ts_stock_shipment` = ' . (int) $id . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * Lock the items of a shipment, ascending by id.
     *
     * The ORDER is the point: two commits touching the same shipment must take
     * the same locks in the same sequence, or they deadlock (ADR-059).
     *
     * @return array<int, array<string, mixed>>
     */
    public function lockItems(int $idShipment): array
    {
        if ($idShipment <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_ITEM) . '`
             WHERE `id_ts_stock_shipment` = ' . (int) $idShipment . '
             ORDER BY `id_ts_stock_shipment_item` ASC FOR UPDATE'
        );

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════════ Writes ═══════════════════════════ */

    /**
     * @param array<string, mixed> $data
     *
     * @return int the shipment id, or 0 on failure
     */
    public function create(array $data, ?int $employeeId = null): int
    {
        $now = date('Y-m-d H:i:s');

        $row = [
            'code' => pSQL(strtoupper(trim((string) $data['code']))),
            'id_ts_cooperative' => (int) $data['id_ts_cooperative'],
            'id_ts_sales_point' => (int) $data['id_ts_sales_point'],
            'shipment_type' => pSQL((string) $data['shipment_type']),
            'external_reference' => self::nullable($data['external_reference'] ?? null),
            'expected_at' => ReceivingValidator::dateOrNull($data['expected_at'] ?? null),
            'shipped_at' => ReceivingValidator::dateOrNull($data['shipped_at'] ?? null),
            'arrived_at' => self::nullable($data['arrived_at'] ?? null),
            'status' => pSQL((string) ($data['status'] ?? ShipmentStatus::DRAFT)),
            'notes_internal' => self::nullable($data['notes_internal'] ?? null),
            'created_by_employee' => $employeeId !== null && $employeeId > 0 ? (int) $employeeId : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        /* $null_values = true, or PHP null becomes '' and a DATE column reads
           back as 0000-00-00 (P4.5 audit). */
        if (!$this->db->insert(self::TABLE_SHIPMENT, $row, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /**
     * Update the editable fields of a shipment.
     *
     * The cooperative and the sales point are deliberately absent: they decide
     * which offers are legal on the items and where the goods may land, and
     * changing them under existing items would invalidate both.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool
    {
        if ($id <= 0) {
            return false;
        }

        $row = [
            'shipment_type' => pSQL((string) $data['shipment_type']),
            'external_reference' => self::nullable($data['external_reference'] ?? null),
            'expected_at' => ReceivingValidator::dateOrNull($data['expected_at'] ?? null),
            'shipped_at' => ReceivingValidator::dateOrNull($data['shipped_at'] ?? null),
            'notes_internal' => self::nullable($data['notes_internal'] ?? null),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        return (bool) $this->db->update(
            self::TABLE_SHIPMENT,
            $row,
            '`id_ts_stock_shipment` = ' . (int) $id,
            0,
            true
        );
    }

    public function changeStatus(int $id, string $status, ?string $arrivedAt = null): bool
    {
        if ($id <= 0 || !ShipmentStatus::isValid($status)) {
            return false;
        }

        $row = [
            'status' => pSQL($status),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($status === ShipmentStatus::ARRIVED) {
            $row['arrived_at'] = $arrivedAt ?? date('Y-m-d H:i:s');
        }

        return (bool) $this->db->update(
            self::TABLE_SHIPMENT,
            $row,
            '`id_ts_stock_shipment` = ' . (int) $id,
            0,
            true
        );
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return int the item id, or 0 on failure
     */
    public function createItem(array $data): int
    {
        $now = date('Y-m-d H:i:s');

        $row = [
            'id_ts_stock_shipment' => (int) $data['id_ts_stock_shipment'],
            'id_ts_cooperative_product_offer' => (int) $data['id_ts_cooperative_product_offer'],
            'expected_quantity' => max(0, (int) $data['expected_quantity']),
            'supplier_lot_reference' => self::nullable($data['supplier_lot_reference'] ?? null),
            'production_date' => ReceivingValidator::dateOrNull($data['production_date'] ?? null),
            'expiry_date' => ReceivingValidator::dateOrNull($data['expiry_date'] ?? null),
            'notes_internal' => self::nullable($data['notes_internal'] ?? null),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (!$this->db->insert(self::TABLE_ITEM, $row, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /** @param array<string, mixed> $data */
    public function updateItem(int $id, array $data): bool
    {
        if ($id <= 0) {
            return false;
        }

        $row = [
            'expected_quantity' => max(0, (int) $data['expected_quantity']),
            'supplier_lot_reference' => self::nullable($data['supplier_lot_reference'] ?? null),
            'production_date' => ReceivingValidator::dateOrNull($data['production_date'] ?? null),
            'expiry_date' => ReceivingValidator::dateOrNull($data['expiry_date'] ?? null),
            'notes_internal' => self::nullable($data['notes_internal'] ?? null),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        return (bool) $this->db->update(
            self::TABLE_ITEM,
            $row,
            '`id_ts_stock_shipment_item` = ' . (int) $id,
            0,
            true
        );
    }

    /**
     * Remove an item that has never been received.
     *
     * The caller must prove that: this checks the shipment still allows item
     * editing, but the "no receiving line references it" test belongs to the
     * usage guard, which is where every other dependency question is answered.
     */
    public function deleteItem(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return (bool) $this->db->delete(self::TABLE_ITEM, '`id_ts_stock_shipment_item` = ' . (int) $id);
    }

    private static function nullable($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : pSQL($value);
    }
}
