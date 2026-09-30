<?php
/**
 * TWIZA Solidarity — suppliers' answers to supply requests (ADR-306).
 *
 * Append-only for the partner: an answer is never edited, a later one is a
 * new row. The only update is the employee's « applied » stamp, guarded so an
 * answer is applied once.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class AssignmentResponseRepository
{
    public const TABLE = 'ts_assignment_response';
    public const CLIENT_KEY_USED = -2;

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** @param array<string, mixed> $row validated */
    public function create(array $row): int
    {
        try {
            $ok = $this->db->insert(self::TABLE, [
                'id_ts_order_line_assignment' => (int) $row['id_ts_order_line_assignment'],
                'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
                'response' => pSQL((string) $row['response']),
                'ready_by' => ($row['ready_by'] ?? '') === '' ? null : pSQL((string) $row['ready_by']),
                'reason_code' => ($row['reason_code'] ?? '') === '' ? null : pSQL((string) $row['reason_code']),
                'note' => ($row['note'] ?? '') === '' ? null : pSQL((string) $row['note']),
                'responded_by_customer' => (int) $row['responded_by_customer'],
                'responded_at' => date('Y-m-d H:i:s'),
                'client_key' => pSQL((string) $row['client_key']),
            ], true);
        } catch (\Throwable $e) {
            return stripos($e->getMessage(), 'uq_ts_assignment_response_client') !== false ? self::CLIENT_KEY_USED : 0;
        }

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    public function clientKeyUsed(string $key): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `client_key` = \'' . pSQL($key) . '\'') > 0;
    }

    /**
     * The latest answer for each of these assignments, applied or not.
     *
     * @param int[] $idAssignments
     *
     * @return array<int, array<string, mixed>> keyed by assignment id
     */
    public function latestFor(array $idAssignments): array
    {
        $ids = array_values(array_filter(array_map('intval', $idAssignments)));

        if ($ids === []) {
            return [];
        }

        $rows = $this->db->executeS('SELECT r.* FROM `' . _DB_PREFIX_ . self::TABLE . '` r
             WHERE r.`id_ts_order_line_assignment` IN (' . implode(',', $ids) . ')
               AND r.`id_ts_assignment_response` = (
                   SELECT MAX(x.`id_ts_assignment_response`) FROM `' . _DB_PREFIX_ . self::TABLE . '` x
                    WHERE x.`id_ts_order_line_assignment` = r.`id_ts_order_line_assignment`)');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_ts_order_line_assignment']] = $row;
        }

        return $out;
    }

    public function markApplied(int $idResponse, string $outcome, int $idEmployee): bool
    {
        $this->db->update(self::TABLE, [
            'applied_outcome' => pSQL($outcome),
            'applied_by_employee' => (int) $idEmployee,
            'applied_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_assignment_response` = ' . (int) $idResponse . ' AND `applied_outcome` IS NULL', 1, true);

        return $this->db->Affected_Rows() === 1;
    }
}
