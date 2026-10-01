<?php
/**
 * TWIZA Solidarity — a showroom partner's shelf counts and restock requests
 * (ADR-307).
 *
 * A count or a request is written with its lines in one transaction, or not
 * at all. The partner's reads carry it in the WHERE clause; the employee's
 * decisions are guarded by the status they were read in.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\SalesPoint\PointReportRules;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PointReportRepository
{
    public const COUNTS = 'ts_point_count';
    public const COUNT_LINES = 'ts_point_count_line';
    public const RESTOCKS = 'ts_point_restock';
    public const RESTOCK_LINES = 'ts_point_restock_line';
    public const HOURS = 'ts_point_hours_request';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public function clientKeyUsed(string $key): bool
    {
        return (int) $this->db->getValue('SELECT
              (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::COUNTS . '` WHERE `client_key` = \'' . pSQL($key) . '\')
            + (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::RESTOCKS . '` WHERE `client_key` = \'' . pSQL($key) . '\')') > 0;
    }

    /**
     * @param array<string, mixed> $head id_ts_cooperative, id_ts_sales_point, note, customer, client_key
     * @param array<int, array{id_product: int, id_product_attribute: int, quantity: int, system: int}> $lines
     */
    public function createCount(array $head, array $lines): int
    {
        return $this->createWithLines(self::COUNTS, 'PCT', [
            'id_ts_cooperative' => (int) $head['id_ts_cooperative'],
            'id_ts_sales_point' => (int) $head['id_ts_sales_point'],
            'status' => PointReportRules::COUNT_SUBMITTED,
            'note' => $head['note'] === '' ? null : pSQL((string) $head['note']),
            'counted_by_customer' => (int) $head['customer'],
            'counted_at' => date('Y-m-d H:i:s'),
            'client_key' => pSQL((string) $head['client_key']),
        ], self::COUNT_LINES, 'id_ts_point_count', array_map(static function (array $l): array {
            return ['id_product' => $l['id_product'], 'id_product_attribute' => $l['id_product_attribute'],
                'system_quantity' => (int) $l['system'], 'counted_quantity' => (int) $l['quantity']];
        }, $lines));
    }

    /**
     * @param array<string, mixed> $head
     * @param array<int, array{id_product: int, id_product_attribute: int, quantity: int}> $lines
     */
    public function createRestock(array $head, array $lines): int
    {
        return $this->createWithLines(self::RESTOCKS, 'PRS', [
            'id_ts_cooperative' => (int) $head['id_ts_cooperative'],
            'id_ts_sales_point' => (int) $head['id_ts_sales_point'],
            'status' => PointReportRules::RESTOCK_SUBMITTED,
            'note' => $head['note'] === '' ? null : pSQL((string) $head['note']),
            'requested_by_customer' => (int) $head['customer'],
            'requested_at' => date('Y-m-d H:i:s'),
            'client_key' => pSQL((string) $head['client_key']),
        ], self::RESTOCK_LINES, 'id_ts_point_restock', array_map(static function (array $l): array {
            return ['id_product' => $l['id_product'], 'id_product_attribute' => $l['id_product_attribute'],
                'quantity' => (int) $l['quantity']];
        }, $lines));
    }

    /** @return array<int, array<string, mixed>> one partner's counts, newest first, with lines */
    public function countsOf(int $idPartner, int $idLang, int $limit = 20): array
    {
        return $this->withLines($this->rows('SELECT * FROM `' . _DB_PREFIX_ . self::COUNTS . '`
             WHERE `id_ts_cooperative` = ' . (int) $idPartner . ' ORDER BY `counted_at` DESC LIMIT ' . max(1, min(100, $limit))),
            self::COUNT_LINES, 'id_ts_point_count', $idLang);
    }

    /** @return array<int, array<string, mixed>> one partner's restock requests, newest first, with lines */
    public function restocksOf(int $idPartner, int $idLang, int $limit = 20): array
    {
        return $this->withLines($this->rows('SELECT * FROM `' . _DB_PREFIX_ . self::RESTOCKS . '`
             WHERE `id_ts_cooperative` = ' . (int) $idPartner . ' ORDER BY `requested_at` DESC LIMIT ' . max(1, min(100, $limit))),
            self::RESTOCK_LINES, 'id_ts_point_restock', $idLang);
    }

    /** @return array<int, array<string, mixed>> the employee's view: open first, then recent */
    public function queue(string $table, int $idLang, int $limit = 100): array
    {
        $key = $table === self::COUNTS ? 'id_ts_point_count' : 'id_ts_point_restock';
        $lines = $table === self::COUNTS ? self::COUNT_LINES : self::RESTOCK_LINES;
        $at = $table === self::COUNTS ? 'counted_at' : 'requested_at';

        return $this->withLines($this->rows('SELECT r.*, c.`code` AS `partner_code`,
                    COALESCE(NULLIF(TRIM(c.`display_name_fallback`), \'\'), c.`legal_name`) AS `partner_name`,
                    sp.`code` AS `point_code`
               FROM `' . _DB_PREFIX_ . $table . '` r
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = r.`id_ts_cooperative`
               JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp ON sp.`id_ts_sales_point` = r.`id_ts_sales_point`
              ORDER BY r.`status` = \'submitted\' DESC, r.`' . $at . '` DESC
              LIMIT ' . max(1, min(300, $limit))), $lines, $key, $idLang);
    }

    public function openCount(string $table): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . pSQL($table) . '` WHERE `status` = \'submitted\'');
    }

    public function markCountReviewed(int $id, int $idEmployee, string $note): bool
    {
        $this->db->update(self::COUNTS, [
            'status' => PointReportRules::COUNT_REVIEWED,
            'reviewed_by_employee' => (int) $idEmployee,
            'reviewed_at' => date('Y-m-d H:i:s'),
            'review_note' => $note === '' ? null : pSQL($note),
        ], '`id_ts_point_count` = ' . (int) $id . ' AND `status` = \'' . PointReportRules::COUNT_SUBMITTED . '\'', 1, true);

        return $this->db->Affected_Rows() === 1;
    }

    public function decideRestock(int $id, string $status, int $idEmployee, string $reason, string $replenishmentCode): bool
    {
        $this->db->update(self::RESTOCKS, [
            'status' => pSQL($status),
            'decided_by_employee' => (int) $idEmployee,
            'decided_at' => date('Y-m-d H:i:s'),
            'decision_reason' => $reason === '' ? null : pSQL($reason),
            'replenishment_code' => $replenishmentCode === '' ? null : pSQL($replenishmentCode),
        ], '`id_ts_point_restock` = ' . (int) $id . ' AND `status` = \'' . PointReportRules::RESTOCK_SUBMITTED . '\'', 1, true);

        return $this->db->Affected_Rows() === 1;
    }

    /** @return array<string, mixed>|null */
    public function find(string $table, int $id): ?array
    {
        $key = $table === self::COUNTS ? 'id_ts_point_count' : ($table === self::HOURS ? 'id_ts_point_hours_request' : 'id_ts_point_restock');
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . pSQL($table) . '` WHERE `' . $key . '` = ' . (int) $id);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /* ═══════════════ ADR-322 — a proposed week of opening hours ═══════════════ */

    /**
     * @param array<int, array<string, mixed>> $week
     *
     * @return int the id, -1 when one already waits for this point, 0 on failure
     */
    public function createHours(int $idPartner, int $idPoint, array $week, string $note, int $idCustomer, string $clientKey): int
    {
        try {
            $ok = $this->db->insert(self::HOURS, [
                'code' => pSQL('PHR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)))),
                'id_ts_cooperative' => (int) $idPartner,
                'id_ts_sales_point' => (int) $idPoint,
                'status' => PointReportRules::HOURS_SUBMITTED,
                'hours_json' => pSQL((string) json_encode($week)),
                'note' => $note === '' ? null : pSQL($note),
                'requested_by_customer' => (int) $idCustomer,
                'requested_at' => date('Y-m-d H:i:s'),
                'client_key' => pSQL($clientKey),
            ], true);
        } catch (\Throwable $e) {
            return stripos($e->getMessage(), 'uq_ts_point_hours_live') !== false ? -1 : 0;
        }

        if (!$ok) {
            return stripos((string) $this->db->getMsgError(), 'uq_ts_point_hours_live') !== false ? -1 : 0;
        }

        return (int) $this->db->Insert_ID();
    }

    public function hoursKeyUsed(string $key): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::HOURS . '` WHERE `client_key` = \'' . pSQL($key) . '\'') > 0;
    }

    /** @return array<string, mixed>|null the latest proposal for a point */
    public function latestHours(int $idPoint): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::HOURS . '` WHERE `id_ts_sales_point` = ' . (int) $idPoint
            . ' ORDER BY `id_ts_point_hours_request` DESC');

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<int, array<string, mixed>> proposals, waiting first */
    public function hoursQueue(int $limit = 100): array
    {
        $rows = $this->db->executeS('SELECT h.*, c.`code` AS `partner_code`,
                    COALESCE(NULLIF(TRIM(c.`display_name_fallback`), \'\'), c.`legal_name`) AS `partner_name`, sp.`code` AS `point_code`
               FROM `' . _DB_PREFIX_ . self::HOURS . '` h
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = h.`id_ts_cooperative`
               JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp ON sp.`id_ts_sales_point` = h.`id_ts_sales_point`
              ORDER BY h.`status` = \'submitted\' DESC, h.`requested_at` DESC LIMIT ' . max(1, min(300, $limit)));

        return is_array($rows) ? $rows : [];
    }

    public function decideHours(int $id, string $from, string $to, int $idEmployee, string $reason): bool
    {
        $this->db->update(self::HOURS, ['status' => pSQL($to), 'decided_by_employee' => $idEmployee > 0 ? (int) $idEmployee : null,
            'decided_at' => $idEmployee > 0 ? date('Y-m-d H:i:s') : null, 'decision_reason' => $reason === '' ? null : pSQL($reason)],
            '`id_ts_point_hours_request` = ' . (int) $id . ' AND `status` = \'' . pSQL($from) . '\'', 1, true);

        return $this->db->Affected_Rows() === 1;
    }

    /**
     * Does this replenishment request exist FOR THIS POINT? A restock taken
     * into another point's request would read « taken » while nothing comes
     * to the shelf that asked (found in review, 2026-10-01).
     */
    public function replenishmentExists(string $code, int $idPoint): bool
    {
        return $code !== '' && $idPoint > 0 && (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_replenishment_request`
             WHERE `code` = \'' . pSQL($code) . '\' AND `id_ts_sales_point` = ' . (int) $idPoint) > 0;
    }

    /**
     * @param array<string, mixed> $head
     * @param array<int, array<string, int>> $lines
     */
    private function createWithLines(string $table, string $prefix, array $head, string $lineTable, string $key, array $lines): int
    {
        $this->db->execute('START TRANSACTION');

        try {
            $head['code'] = pSQL($prefix . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))));

            if (!$this->db->insert($table, $head, true)) {
                $this->db->execute('ROLLBACK');

                return 0;
            }

            $id = (int) $this->db->Insert_ID();

            foreach ($lines as $line) {
                if (!$this->db->insert($lineTable, [$key => $id] + $line)) {
                    $this->db->execute('ROLLBACK');

                    return 0;
                }
            }

            $this->db->execute('COMMIT');

            return $id;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 0;
        }
    }

    /**
     * @param array<int, array<string, mixed>> $heads
     *
     * @return array<int, array<string, mixed>>
     */
    private function withLines(array $heads, string $lineTable, string $key, int $idLang): array
    {
        $ids = array_map('intval', array_column($heads, $key));

        if ($ids === []) {
            return [];
        }

        $byHead = [];

        foreach ($this->rows('SELECT l.*, COALESCE(pl.`name`, CONCAT(\'#\', l.`id_product`)) AS `product_name`
             FROM `' . _DB_PREFIX_ . $lineTable . '` l
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON pl.`id_product` = l.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                   AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
             WHERE l.`' . $key . '` IN (' . implode(',', $ids) . ')
             ORDER BY `product_name` ASC') as $line) {
            $byHead[(int) $line[$key]][] = $line;
        }

        foreach ($heads as &$head) {
            $head['lines'] = $byHead[(int) $head[$key]] ?? [];
        }
        unset($head);

        return $heads;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
