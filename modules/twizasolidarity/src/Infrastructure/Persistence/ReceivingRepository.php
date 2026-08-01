<?php
/**
 * TWIZA Solidarity — persistence for receiving sessions, lines and inspections.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A COUNT IS NOT STOCK.                                                  │
 * │                                                                         │
 * │  Every quantity in these tables is a statement about what someone saw    │
 * │  on the dock. The ledger learns nothing until `ReceivingCommitService`   │
 * │  posts `receipt_in` movements, and then it learns it all at once         │
 * │  (ADR-074).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `shortage_quantity` and `excess_quantity` are written here but never
 * accepted from a caller: they are recomputed from expected and received on
 * every write, because a submitted shortage is an opinion and a derived one is
 * arithmetic.
 *
 * There is no update method for a committed session, a committed line, an
 * inspection or a finding, and there must never be one (ADR-084).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Receiving\InspectionStatus;
use Twiza\Solidarity\Domain\Receiving\ReceivingValidator;
use Twiza\Solidarity\Domain\Receiving\SessionStatus;

final class ReceivingRepository
{
    public const TABLE_SESSION = 'ts_receiving_session';
    public const TABLE_LINE = 'ts_receiving_line';
    public const TABLE_INSPECTION = 'ts_quality_inspection';
    public const TABLE_FINDING = 'ts_quality_inspection_finding';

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

    /* ═══════════════════════════ Sessions ═══════════════════════════ */

    /** @return array<string, mixed>|null */
    public function findSession(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_SESSION) . '`
             WHERE `id_ts_receiving_session` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    public function findSessionByIdempotencyKey(string $key): ?array
    {
        $key = trim($key);

        if ($key === '') {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_SESSION) . '`
             WHERE `idempotency_key` = \'' . pSQL($key) . '\''
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    public function sessionIdByCode(string $code): int
    {
        $code = strtoupper(trim($code));

        if ($code === '') {
            return 0;
        }

        return (int) $this->db->getValue(
            'SELECT `id_ts_receiving_session` FROM `' . $this->t(self::TABLE_SESSION) . '`
             WHERE `code` = \'' . pSQL($code) . '\''
        );
    }

    /**
     * The session currently occupying a shipment, if any.
     *
     * One active session per shipment: two people counting the same lorry at
     * once would each see half the goods and both be sure they were right
     * (ADR-083).
     *
     * @return array<string, mixed>|null
     */
    public function activeSessionOf(int $idShipment): ?array
    {
        if ($idShipment <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_SESSION) . '`
             WHERE `id_ts_stock_shipment` = ' . (int) $idShipment . '
               AND `status` IN (' . $this->quoteList(self::activeStatuses()) . ')
             ORDER BY `id_ts_receiving_session` ASC'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return string[] */
    public static function activeStatuses(): array
    {
        return array_values(array_filter(
            SessionStatus::all(),
            static function (string $status) {
                return SessionStatus::isActive($status);
            }
        ));
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchSessions(array $filters = []): array
    {
        $where = ['1'];

        if (!empty($filters['shipment'])) {
            $where[] = 'r.`id_ts_stock_shipment` = ' . (int) $filters['shipment'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'r.`status` = \'' . pSQL((string) $filters['status']) . '\'';
        }
        if (!empty($filters['point'])) {
            $where[] = 'r.`id_ts_sales_point` = ' . (int) $filters['point'];
        }

        $lines = '(SELECT COUNT(*) FROM `' . $this->t(self::TABLE_LINE) . '` l
                   WHERE l.`id_ts_receiving_session` = r.`id_ts_receiving_session`)';

        $rows = $this->db->executeS(
            'SELECT r.*, ' . $lines . ' AS `line_count`,
                    s.`code` AS `shipment_code`, s.`status` AS `shipment_status`
             FROM `' . $this->t(self::TABLE_SESSION) . '` r
             LEFT JOIN `' . _DB_PREFIX_ . ShipmentRepository::TABLE_SHIPMENT . '` s
                 ON s.`id_ts_stock_shipment` = r.`id_ts_stock_shipment`
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY r.`started_at` DESC, r.`id_ts_receiving_session` DESC'
        );

        return is_array($rows) ? $rows : [];
    }

    public function countSessions(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE_SESSION) . '`');
    }

    /** @return array<string, mixed>|null */
    public function lockSession(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_SESSION) . '`
             WHERE `id_ts_receiving_session` = ' . (int) $id . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return int the session id, or 0 on failure
     */
    public function createSession(array $data): int
    {
        $now = date('Y-m-d H:i:s');

        $row = [
            'code' => pSQL(strtoupper(trim((string) $data['code']))),
            'id_ts_stock_shipment' => (int) $data['id_ts_stock_shipment'],
            'id_ts_sales_point' => (int) $data['id_ts_sales_point'],
            'status' => pSQL((string) ($data['status'] ?? SessionStatus::DRAFT)),
            'started_by_employee' => (int) $data['started_by_employee'],
            'started_at' => $now,
            'completed_by_employee' => null,
            'completed_at' => null,
            'idempotency_key' => pSQL(trim((string) $data['idempotency_key'])),
            'notes_internal' => self::nullable($data['notes_internal'] ?? null),
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (!$this->db->insert(self::TABLE_SESSION, $row, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    public function changeSessionStatus(int $id, string $status, ?int $employeeId = null): bool
    {
        if ($id <= 0 || !SessionStatus::isValid($status)) {
            return false;
        }

        $row = [
            'status' => pSQL($status),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($status === SessionStatus::COMMITTED) {
            $row['completed_by_employee'] = $employeeId !== null && $employeeId > 0 ? (int) $employeeId : null;
            $row['completed_at'] = date('Y-m-d H:i:s');
        }

        return (bool) $this->db->update(
            self::TABLE_SESSION,
            $row,
            '`id_ts_receiving_session` = ' . (int) $id,
            0,
            true
        );
    }

    /* ═══════════════════════════ Lines ═══════════════════════════ */

    /** @return array<string, mixed>|null */
    public function findLine(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_LINE) . '`
             WHERE `id_ts_receiving_line` = ' . (int) $id
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The lines of a session, joined to what they are receiving.
     *
     * @return array<int, array<string, mixed>>
     */
    public function linesOfSession(int $idSession, int $idLang = 0): array
    {
        if ($idSession <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT l.*, i.`expected_quantity`, i.`id_ts_cooperative_product_offer`,
                    i.`supplier_lot_reference` AS `item_lot`, i.`production_date` AS `item_production_date`,
                    i.`expiry_date` AS `item_expiry_date`, i.`id_ts_stock_shipment`,
                    o.`code` AS `offer_code`, o.`id_ts_cooperative`, o.`id_product`,
                    o.`id_product_attribute`, o.`purchase_price`, o.`currency_iso`,
                    o.`default_supply_mode`,
                    insp.`id_ts_quality_inspection`, insp.`status` AS `inspection_status`,
                    insp.`overall_decision`, insp.`inspected_by_employee`, insp.`inspected_at`
             FROM `' . $this->t(self::TABLE_LINE) . '` l
             LEFT JOIN `' . _DB_PREFIX_ . ShipmentRepository::TABLE_ITEM . '` i
                 ON i.`id_ts_stock_shipment_item` = l.`id_ts_stock_shipment_item`
             LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                 ON o.`id_ts_cooperative_product_offer` = i.`id_ts_cooperative_product_offer`
             LEFT JOIN `' . $this->t(self::TABLE_INSPECTION) . '` insp
                 ON insp.`id_ts_receiving_line` = l.`id_ts_receiving_line`
             WHERE l.`id_ts_receiving_session` = ' . (int) $idSession . '
             ORDER BY l.`id_ts_receiving_line` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Lock the lines of a session, ascending by id (ADR-059).
     *
     * @return array<int, array<string, mixed>>
     */
    public function lockLines(int $idSession): array
    {
        if ($idSession <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_LINE) . '`
             WHERE `id_ts_receiving_session` = ' . (int) $idSession . '
             ORDER BY `id_ts_receiving_line` ASC FOR UPDATE'
        );

        return is_array($rows) ? $rows : [];
    }

    public function countLines(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE_LINE) . '`');
    }

    /**
     * Create or update the line for one shipment item in one session.
     *
     * Shortage and excess are DERIVED here from the expected quantity, whatever
     * the caller sent. The UNIQUE index on (session, item) is what makes the
     * upsert safe: a double-submitted count updates rather than duplicating.
     *
     * @param array<string, mixed> $data
     *
     * @return int the line id, or 0 on failure
     */
    public function saveLine(array $data, int $expectedQuantity): int
    {
        $q = ReceivingValidator::deriveQuantities($data, $expectedQuantity);
        $now = date('Y-m-d H:i:s');
        $idSession = (int) $data['id_ts_receiving_session'];
        $idItem = (int) $data['id_ts_stock_shipment_item'];

        $existing = (int) $this->db->getValue(
            'SELECT `id_ts_receiving_line` FROM `' . $this->t(self::TABLE_LINE) . '`
             WHERE `id_ts_receiving_session` = ' . $idSession . '
               AND `id_ts_stock_shipment_item` = ' . $idItem
        );

        $row = [
            'id_ts_storage_location_accepted' => self::nullableId($data['id_ts_storage_location_accepted'] ?? null),
            'id_ts_storage_location_quarantine' => self::nullableId($data['id_ts_storage_location_quarantine'] ?? null),
            'received_quantity' => $q['received'],
            'accepted_quantity' => $q['accepted'],
            'quarantined_quantity' => $q['quarantined'],
            'rejected_quantity' => $q['rejected'],
            'shortage_quantity' => $q['shortage'],
            'excess_quantity' => $q['excess'],
            'supplier_lot_reference_snapshot' => self::nullable($data['supplier_lot_reference_snapshot'] ?? null),
            'production_date_snapshot' => ReceivingValidator::dateOrNull($data['production_date_snapshot'] ?? null),
            'expiry_date_snapshot' => ReceivingValidator::dateOrNull($data['expiry_date_snapshot'] ?? null),
            'decision_status' => pSQL((string) ($data['decision_status'] ?? InspectionStatus::PENDING)),
            'notes_internal' => self::nullable($data['notes_internal'] ?? null),
            'updated_at' => $now,
        ];

        if ($existing > 0) {
            $written = (bool) $this->db->update(
                self::TABLE_LINE,
                $row,
                '`id_ts_receiving_line` = ' . $existing,
                0,
                true
            );

            return $written ? $existing : 0;
        }

        $row['id_ts_receiving_session'] = $idSession;
        $row['id_ts_stock_shipment_item'] = $idItem;
        $row['created_at'] = $now;

        if (!$this->db->insert(self::TABLE_LINE, $row, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /* ═══════════════════════════ Inspections ═══════════════════════════ */

    /** @return array<string, mixed>|null */
    public function findInspectionForLine(int $idLine): ?array
    {
        if ($idLine <= 0) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_INSPECTION) . '`
             WHERE `id_ts_receiving_line` = ' . (int) $idLine
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    public function countInspections(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE_INSPECTION) . '`');
    }

    public function countFindings(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . $this->t(self::TABLE_FINDING) . '`');
    }

    /**
     * Create or update the single inspection of a line.
     *
     * @param array<string, mixed> $data
     *
     * @return int the inspection id, or 0 on failure
     */
    public function saveInspection(int $idLine, array $data): int
    {
        $existing = $this->findInspectionForLine($idLine);

        $row = [
            'status' => pSQL((string) $data['status']),
            'overall_decision' => self::nullable($data['overall_decision'] ?? null),
            'inspected_by_employee' => self::nullableId($data['inspected_by_employee'] ?? null),
            'inspected_at' => InspectionStatus::isComplete((string) $data['status'])
                ? date('Y-m-d H:i:s')
                : self::nullable($data['inspected_at'] ?? null),
            'notes_internal' => self::nullable($data['notes_internal'] ?? null),
        ];

        if ($existing !== null) {
            $written = (bool) $this->db->update(
                self::TABLE_INSPECTION,
                $row,
                '`id_ts_quality_inspection` = ' . (int) $existing['id_ts_quality_inspection'],
                0,
                true
            );

            return $written ? (int) $existing['id_ts_quality_inspection'] : 0;
        }

        $row['id_ts_receiving_line'] = (int) $idLine;
        $row['created_at'] = date('Y-m-d H:i:s');

        if (!$this->db->insert(self::TABLE_INSPECTION, $row, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /** @return array<int, array<string, mixed>> */
    public function findingsOf(int $idInspection): array
    {
        if ($idInspection <= 0) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . $this->t(self::TABLE_FINDING) . '`
             WHERE `id_ts_quality_inspection` = ' . (int) $idInspection . '
             ORDER BY `id_ts_quality_inspection_finding` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /** @param array<string, mixed> $data */
    public function addFinding(int $idInspection, array $data): int
    {
        $row = [
            'id_ts_quality_inspection' => (int) $idInspection,
            'finding_code' => pSQL((string) $data['finding_code']),
            'severity' => pSQL((string) $data['severity']),
            'quantity_affected' => self::nullableId($data['quantity_affected'] ?? null),
            'description' => self::nullable($data['description'] ?? null),
            'created_at' => date('Y-m-d H:i:s'),
        ];

        if (!$this->db->insert(self::TABLE_FINDING, $row, true)) {
            return 0;
        }

        return (int) $this->db->Insert_ID();
    }

    /** Remove a finding from an inspection that is not yet completed. */
    public function deleteFinding(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        return (bool) $this->db->delete(self::TABLE_FINDING, '`id_ts_quality_inspection_finding` = ' . (int) $id);
    }

    /* ═══════════════════════════ Helpers ═══════════════════════════ */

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

    private static function nullable($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : pSQL($value);
    }

    /** An absent id stays NULL — never 0, which would read as "row zero". */
    private static function nullableId($value): ?int
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $value = (int) $value;

        return $value > 0 ? $value : null;
    }
}
