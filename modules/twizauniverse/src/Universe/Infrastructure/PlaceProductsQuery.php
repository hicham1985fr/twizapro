<?php
/**
 * TWIZA Universe — the products of a place (ADR-331 step 4). Read-only.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  « Products of the place » are those offered by a partner standing in │
 * │  it, on the SAME terms as the membership rule (MembershipRuleQuery):   │
 * │  an approved, active partner that is not a demonstration partner, an  │
 * │  approved or draft offer — and here, a product the shop shows (active,│
 * │  visible in the catalogue). No category condition: a place shows all  │
 * │  it makes.                                                             │
 * │                                                                        │
 * │  The partner stays internal: the page counts partners, never names    │
 * │  one, and no product is labelled with its maker.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use Db;
use Twiza\Universe\Universe\Domain\Scope;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PlaceProductsQuery
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** FROM … WHERE for the partners standing in a place (aliases co, gc). */
    private function partnersIn(string $level, int $id): string
    {
        $where = MembershipRuleQuery::placeCondition([['level' => $level, 'id_place' => $id]]);

        if ($where === '' || $level === Scope::COUNTRY) {
            $where = '0';
        }

        return ' FROM `' . _DB_PREFIX_ . 'ts_cooperative` co
              LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city` gc ON gc.`id_ts_geo_city` = co.`id_ts_geo_city`
             WHERE co.`active` = 1 AND co.`status` = \'approved\'
               AND IFNULL(co.`external_source`, \'\') <> \'' . pSQL(MembershipRuleQuery::DEMO_MARKER) . '\'
               AND ' . $where;
    }

    private function productsIn(string $level, int $id): string
    {
        $states = implode(', ', array_map(static function (string $s): string {
            return '\'' . pSQL($s) . '\'';
        }, MembershipRuleQuery::OFFER_STATES));

        return ' FROM `' . _DB_PREFIX_ . 'product` p
             WHERE p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
               AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                            WHERE o.`id_product` = p.`id_product` AND o.`status` IN (' . $states . ')
                              AND o.`id_ts_cooperative` IN (SELECT co.`id_ts_cooperative`' . $this->partnersIn($level, $id) . '))';
    }

    public function count(string $level, int $id): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*)' . $this->productsIn($level, $id));
    }

    public function partners(string $level, int $id): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*)' . $this->partnersIn($level, $id));
    }

    /** @return int[] one page of the listing */
    public function ids(string $level, int $id, string $orderBy, string $orderWay, int $offset, int $limit, int $idLang): array
    {
        $order = ['name' => 'pl.`name`', 'date_add' => 'p.`date_add`'][$orderBy] ?? 'p.`date_add`';
        $way = strtoupper($orderWay) === 'ASC' ? 'ASC' : 'DESC';

        $rows = $this->db->executeS('SELECT p.`id_product`
              FROM (SELECT p.`id_product`' . $this->productsIn($level, $id) . ') ids
              JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = ids.`id_product`
              LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . '
                   AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
             ORDER BY ' . $order . ' ' . $way . ', p.`id_product` DESC
             LIMIT ' . max(0, $offset) . ', ' . max(1, $limit));

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_product'));
    }

    /**
     * The cities of a province that hold products — a city page's
     * neighbours, and a region page's cities. Most products first.
     *
     * @return array<int, int> id_ts_geo_city => products
     */
    public function citiesWithProducts(string $level, int $id, int $limit): array
    {
        $states = implode(', ', array_map(static function (string $s): string {
            return '\'' . pSQL($s) . '\'';
        }, MembershipRuleQuery::OFFER_STATES));

        $rows = $this->db->executeS('SELECT co.`id_ts_geo_city` AS city, COUNT(DISTINCT p.`id_product`) AS n
              FROM `' . _DB_PREFIX_ . 'ts_cooperative` co
              LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city` gc ON gc.`id_ts_geo_city` = co.`id_ts_geo_city`
              JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o ON o.`id_ts_cooperative` = co.`id_ts_cooperative` AND o.`status` IN (' . $states . ')
              JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = o.`id_product` AND p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
             WHERE co.`active` = 1 AND co.`status` = \'approved\'
               AND IFNULL(co.`external_source`, \'\') <> \'' . pSQL(MembershipRuleQuery::DEMO_MARKER) . '\'
               AND co.`id_ts_geo_city` > 0
               AND ' . (MembershipRuleQuery::placeCondition([['level' => $level, 'id_place' => $id]]) ?: '0') . '
             GROUP BY co.`id_ts_geo_city`
             ORDER BY n DESC, co.`id_ts_geo_city`
             LIMIT ' . (int) $limit);

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[(int) $r['city']] = (int) $r['n'];
        }

        return $out;
    }
}
