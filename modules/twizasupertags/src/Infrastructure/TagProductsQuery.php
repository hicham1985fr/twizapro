<?php
/**
 * TWIZA Super Tags — a tag's products and its chips. Read-only.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A PRODUCT IS IN A TAG BY ITS DEFAULT CATEGORY (owner, 2026-10-06):     │
 * │  active, visible in the catalogue, and its default category carries    │
 * │  the tag.                                                              │
 * │                                                                        │
 * │  THE CHIPS of a tag's page are the tags the same categories carry,     │
 * │  of a type shown as chips (« النوع أ »), as subcategories show under   │
 * │  a parent: each narrows the page to the products of both. A chip with │
 * │  no product in common is not drawn.                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\SuperTags\Infrastructure;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagProductsQuery
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** @return int[] the categories that carry this tag */
    public function categoriesOf(int $idTag): array
    {
        return array_map('intval', array_column((array) $this->db->executeS('SELECT `id_category` FROM `' . _DB_PREFIX_ . 'ts_stag_category`
             WHERE `id_ts_stag` = ' . $idTag), 'id_category'));
    }

    /** WHERE for the products the shop shows whose default category is among these (and these). */
    private function where(int $idTag, int $idChip): string
    {
        $in = static function (array $ids): string {
            return implode(', ', array_map('intval', $ids)) ?: '0';
        };
        $sql = 'p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\') AND p.`id_category_default` IN (' . $in($this->categoriesOf($idTag)) . ')';

        if ($idChip > 0) {
            $sql .= ' AND p.`id_category_default` IN (' . $in($this->categoriesOf($idChip)) . ')';
        }

        return $sql;
    }

    public function count(int $idTag, int $idChip = 0): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product` p WHERE ' . $this->where($idTag, $idChip));
    }

    /** @return int[] one page of the listing */
    public function ids(int $idTag, int $idChip, string $orderBy, string $orderWay, int $offset, int $limit, int $idLang): array
    {
        $order = ['name' => 'pl.`name`', 'date_add' => 'p.`date_add`', 'position' => 'p.`date_add`'][$orderBy] ?? 'p.`date_add`';
        $way = strtoupper($orderWay) === 'ASC' ? 'ASC' : 'DESC';
        $rows = $this->db->executeS('SELECT p.`id_product`
              FROM `' . _DB_PREFIX_ . 'product` p
              LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . '
                   AND pl.`id_shop` = ' . (int) \Configuration::get('PS_SHOP_DEFAULT') . '
             WHERE ' . $this->where($idTag, $idChip) . '
             ORDER BY ' . $order . ' ' . $way . ', p.`id_product` DESC
             LIMIT ' . max(0, $offset) . ', ' . max(1, $limit));

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_product'));
    }

    /**
     * The chips: id tag => products in common, for the active tags of a
     * chips type carried by the categories that carry this tag — most first.
     *
     * @return array<int, int>
     */
    public function chips(int $idTag): array
    {
        $cats = $this->categoriesOf($idTag);

        if ($cats === []) {
            return [];
        }

        $rows = $this->db->executeS('SELECT sc.`id_ts_stag` AS id, COUNT(DISTINCT p.`id_product`) AS n
              FROM `' . _DB_PREFIX_ . 'ts_stag_category` sc
              JOIN `' . _DB_PREFIX_ . 'ts_stag` s ON s.`id_ts_stag` = sc.`id_ts_stag` AND s.`active` = 1
              JOIN `' . _DB_PREFIX_ . 'ts_stag_type` t ON t.`id_ts_stag_type` = s.`id_ts_stag_type` AND t.`active` = 1 AND t.`place_chips` = 1
              JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_category_default` = sc.`id_category`
                   AND p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
             WHERE sc.`id_category` IN (' . implode(', ', $cats) . ') AND sc.`id_ts_stag` <> ' . $idTag . '
             GROUP BY sc.`id_ts_stag`
             HAVING n > 0
             ORDER BY n DESC, sc.`id_ts_stag`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[(int) $r['id']] = (int) $r['n'];
        }

        return $out;
    }

    /**
     * Tags of a type shown at this place, active, with at least one product:
     * id tag => products, in the type's then the tag's order.
     *
     * @param string $place place_header | place_marketplace | place_chips
     *
     * @return array<int, int>
     */
    public function placed(string $place): array
    {
        if (!in_array($place, ['place_header', 'place_marketplace', 'place_chips'], true)) {
            return [];
        }

        $rows = $this->db->executeS('SELECT s.`id_ts_stag` AS id, COUNT(DISTINCT p.`id_product`) AS n
              FROM `' . _DB_PREFIX_ . 'ts_stag` s
              JOIN `' . _DB_PREFIX_ . 'ts_stag_type` t ON t.`id_ts_stag_type` = s.`id_ts_stag_type` AND t.`active` = 1 AND t.`' . $place . '` = 1
              JOIN `' . _DB_PREFIX_ . 'ts_stag_category` sc ON sc.`id_ts_stag` = s.`id_ts_stag`
              JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_category_default` = sc.`id_category`
                   AND p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
             WHERE s.`active` = 1
             GROUP BY s.`id_ts_stag`, t.`position`, s.`position`
             ORDER BY t.`position`, s.`position`, s.`id_ts_stag`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[(int) $r['id']] = (int) $r['n'];
        }

        return $out;
    }
}
