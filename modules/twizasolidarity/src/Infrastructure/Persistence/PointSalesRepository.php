<?php
/**
 * TWIZA Solidarity — what was sold at a point, for the partner that runs it
 * (ADR-307, Profils Twiza.xlsx: « communiquer les relevés de vente »).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY. MONEY AS THE TILL RECORDED IT; COMMISSION AS ACCRUED.      │
 * │                                                                        │
 * │  Each sale or refund is a till movement of a session held AT this     │
 * │  point; the products are the order's own lines. No buyer, no order    │
 * │  number, no supplier and no purchase price: the partner runs the      │
 * │  counter, it does not own the goods' terms. The commission shown is   │
 * │  THIS partner's accruals on that order — never another's.             │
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

final class PointSalesRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * Sales and refunds at a point over the last `$days` days, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function movementsAt(int $idPoint, int $idPartner, int $idLang, int $days = 30): array
    {
        if ($idPoint < 1 || $idPartner < 1) {
            return [];
        }

        $rows = $this->rows(
            'SELECT m.`id_ts_till_movement` AS `id`, m.`movement_type`, m.`amount`, m.`id_order`, m.`occurred_at`,
                    (SELECT COALESCE(SUM(a.`amount`), 0) FROM `' . _DB_PREFIX_ . 'ts_commission_accrual` a
                      WHERE a.`id_order` = m.`id_order` AND a.`id_ts_cooperative_snapshot` = ' . (int) $idPartner . ') AS `commission`
               FROM `' . _DB_PREFIX_ . 'ts_till_movement` m
               JOIN `' . _DB_PREFIX_ . 'ts_till_session` s ON s.`id_ts_till_session` = m.`id_ts_till_session`
              WHERE s.`id_ts_sales_point` = ' . (int) $idPoint . '
                AND m.`movement_type` IN (\'sale\', \'refund\')
                AND m.`occurred_at` >= DATE_SUB(NOW(), INTERVAL ' . max(1, min(366, $days)) . ' DAY)
              ORDER BY m.`occurred_at` DESC, m.`id_ts_till_movement` DESC');

        $orders = array_values(array_filter(array_map('intval', array_column($rows, 'id_order'))));
        $lines = [];

        if ($orders !== []) {
            foreach ($this->rows('SELECT od.`id_order`, od.`product_quantity`, COALESCE(pl.`name`, od.`product_name`) AS `name`
                 FROM `' . _DB_PREFIX_ . 'order_detail` od
                 LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                        ON pl.`id_product` = od.`product_id` AND pl.`id_lang` = ' . (int) $idLang . '
                       AND pl.`id_shop` = od.`id_shop`
                 WHERE od.`id_order` IN (' . implode(',', $orders) . ')
                 ORDER BY od.`id_order_detail` ASC') as $line) {
                $lines[(int) $line['id_order']][] = ['name' => (string) $line['name'], 'quantity' => (int) $line['product_quantity']];
            }
        }

        foreach ($rows as &$row) {
            $row['lines'] = $lines[(int) $row['id_order']] ?? [];
            unset($row['id_order']);
        }
        unset($row);

        return $rows;
    }

    /**
     * The products a partner may count or ask for at this point: what the
     * ledger holds there, and what was sold there in the last 90 days.
     *
     * @param array<string, array<string, mixed>> $balances AvailabilityService::sellableTotals($idPoint)
     *
     * @return array<int, array{key: string, name: string, physical: int}>
     */
    public function productsAt(int $idPoint, int $idLang, array $balances): array
    {
        $keys = [];

        foreach ($balances as $key => $b) {
            $keys[(string) $key] = (int) $b['physical'];
        }

        foreach ($this->rows('SELECT DISTINCT od.`product_id`, od.`product_attribute_id`
             FROM `' . _DB_PREFIX_ . 'ts_till_movement` m
             JOIN `' . _DB_PREFIX_ . 'ts_till_session` s ON s.`id_ts_till_session` = m.`id_ts_till_session`
             JOIN `' . _DB_PREFIX_ . 'order_detail` od ON od.`id_order` = m.`id_order`
             WHERE s.`id_ts_sales_point` = ' . (int) $idPoint . '
               AND m.`occurred_at` >= DATE_SUB(NOW(), INTERVAL 90 DAY)') as $sold) {
            $key = (int) $sold['product_id'] . ':' . (int) $sold['product_attribute_id'];
            $keys[$key] = $keys[$key] ?? 0;
        }

        if ($keys === []) {
            return [];
        }

        $ids = array_unique(array_map(static function (string $k): int {
            return (int) explode(':', $k)[0];
        }, array_keys($keys)));
        $names = [];

        foreach ($this->rows('SELECT `id_product`, `name` FROM `' . _DB_PREFIX_ . 'product_lang`
             WHERE `id_lang` = ' . (int) $idLang . ' AND `id_shop` = ' . (int) \Context::getContext()->shop->id . '
               AND `id_product` IN (' . implode(',', $ids) . ')') as $n) {
            $names[(int) $n['id_product']] = (string) $n['name'];
        }

        $out = [];

        foreach ($keys as $key => $physical) {
            $out[] = ['key' => $key, 'name' => $names[(int) explode(':', $key)[0]] ?? ('#' . $key), 'physical' => $physical];
        }

        usort($out, static function (array $a, array $b): int {
            return strcmp($a['name'], $b['name']);
        });

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
