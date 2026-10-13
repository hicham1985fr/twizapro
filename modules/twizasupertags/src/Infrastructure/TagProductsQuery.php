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

    /**
     * WHERE for the products the shop shows whose default category is among
     * these (and these), narrowed by the filters — all of them, or all but
     * one (a facet counts its values with the OTHER filters applied).
     *
     * @param array{features?: array<int, int[]>, categories?: int[], price?: array{0: float, 1: float}|null} $filters
     */
    private function where(int $idTag, int $idChip, array $filters = [], int $exceptFeature = 0, bool $exceptPrice = false, bool $exceptCategory = false): string
    {
        $in = static function (array $ids): string {
            return implode(', ', array_map('intval', $ids)) ?: '0';
        };
        $sql = 'p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\') AND p.`id_category_default` IN (' . $in($this->categoriesOf($idTag)) . ')';

        if ($idChip > 0) {
            $sql .= ' AND p.`id_category_default` IN (' . $in($this->categoriesOf($idChip)) . ')';
        }

        /* the « Catégorie » facet: among the tag's own categories, those ticked */
        if (!$exceptCategory && !empty($filters['categories'])) {
            $sql .= ' AND p.`id_category_default` IN (' . $in($filters['categories']) . ')';
        }

        /* a facet's values are OR'd, facets are AND'd */
        foreach ($filters['features'] ?? [] as $idFeature => $values) {
            if ((int) $idFeature === $exceptFeature || $values === []) {
                continue;
            }

            $sql .= ' AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'feature_product` fp' . (int) $idFeature . '
                WHERE fp' . (int) $idFeature . '.`id_product` = p.`id_product` AND fp' . (int) $idFeature . '.`id_feature_value` IN (' . $in($values) . '))';
        }

        if (!$exceptPrice && !empty($filters['price'])) {
            [$min, $max] = $filters['price'];
            $sql .= ' AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'layered_price_index` lpi
                WHERE lpi.`id_product` = p.`id_product` AND ' . $this->priceScope('lpi') . '
                  AND lpi.`price_max` >= ' . (float) $min . ' AND lpi.`price_min` <= ' . (float) $max . ')';
        }

        return $sql;
    }

    /**
     * The price a filter reads is PrestaShop's OWN, from ps_facetedsearch's
     * index (tax included, as a customer sees it) — this module computes no
     * price.
     */
    private function priceScope(string $alias): string
    {
        $ctx = \Context::getContext();

        return $alias . '.`id_shop` = ' . (int) ($ctx->shop->id ?? \Configuration::get('PS_SHOP_DEFAULT'))
            . ' AND ' . $alias . '.`id_currency` = ' . (int) ($ctx->currency->id ?? \Configuration::get('PS_CURRENCY_DEFAULT'))
            . ' AND ' . $alias . '.`id_country` = ' . (int) ($ctx->country->id ?? \Configuration::get('PS_COUNTRY_DEFAULT'));
    }

    /**
     * One facet's values among the page's products, with the OTHER filters
     * applied: id value => [name, count], most first.
     *
     * @param array{features?: array<int, int[]>, price?: array{0: float, 1: float}|null} $filters
     *
     * @return array<int, array{name: string, count: int}>
     */
    public function featureValues(int $idFeature, int $idTag, int $idChip, array $filters, int $idLang): array
    {
        $rows = $this->db->executeS('SELECT fp.`id_feature_value` AS id, vl.`value` AS name, COUNT(DISTINCT p.`id_product`) AS n
              FROM `' . _DB_PREFIX_ . 'product` p
              JOIN `' . _DB_PREFIX_ . 'feature_product` fp ON fp.`id_product` = p.`id_product` AND fp.`id_feature` = ' . $idFeature . '
              JOIN `' . _DB_PREFIX_ . 'feature_value_lang` vl ON vl.`id_feature_value` = fp.`id_feature_value` AND vl.`id_lang` = ' . $idLang . '
             WHERE ' . $this->where($idTag, $idChip, $filters, $idFeature) . '
             GROUP BY fp.`id_feature_value`, vl.`value`
             ORDER BY n DESC, vl.`value`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[(int) $r['id']] = ['name' => (string) $r['name'], 'count' => (int) $r['n']];
        }

        return $out;
    }

    /**
     * The « Catégorie » facet: the default categories of the page's products,
     * with the OTHER filters applied — id category => [name, count], most first.
     *
     * @return array<int, array{name: string, count: int}>
     */
    public function categoryValues(int $idTag, int $idChip, array $filters, int $idLang): array
    {
        $rows = $this->db->executeS('SELECT p.`id_category_default` AS id, cl.`name`, COUNT(*) AS n
              FROM `' . _DB_PREFIX_ . 'product` p
              JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON cl.`id_category` = p.`id_category_default` AND cl.`id_lang` = ' . $idLang . '
                   AND cl.`id_shop` = ' . (int) \Configuration::get('PS_SHOP_DEFAULT') . '
             WHERE ' . $this->where($idTag, $idChip, $filters, 0, false, true) . '
             GROUP BY p.`id_category_default`, cl.`name`
             ORDER BY n DESC, cl.`name`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[(int) $r['id']] = ['name' => (string) $r['name'], 'count' => (int) $r['n']];
        }

        return $out;
    }

    /**
     * The lowest and highest price among the page's products, with the other
     * filters applied, or null when none has a price in the index.
     *
     * @return array{0: float, 1: float}|null
     */
    public function priceRange(int $idTag, int $idChip, array $filters): ?array
    {
        $r = $this->db->getRow('SELECT MIN(lpi.`price_min`) AS lo, MAX(lpi.`price_max`) AS hi
              FROM `' . _DB_PREFIX_ . 'product` p
              JOIN `' . _DB_PREFIX_ . 'layered_price_index` lpi ON lpi.`id_product` = p.`id_product` AND ' . $this->priceScope('lpi') . '
             WHERE ' . $this->where($idTag, $idChip, $filters, 0, true));

        return $r && $r['hi'] !== null ? [(float) $r['lo'], (float) $r['hi']] : null;
    }

    public function count(int $idTag, int $idChip = 0, array $filters = []): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product` p WHERE ' . $this->where($idTag, $idChip, $filters));
    }

    /** @return int[] one page of the listing */
    public function ids(int $idTag, int $idChip, string $orderBy, string $orderWay, int $offset, int $limit, int $idLang, array $filters = []): array
    {
        $order = ['name' => 'pl.`name`', 'date_add' => 'p.`date_add`', 'position' => 'p.`date_add`'][$orderBy] ?? 'p.`date_add`';
        $way = strtoupper($orderWay) === 'ASC' ? 'ASC' : 'DESC';
        $rows = $this->db->executeS('SELECT p.`id_product`
              FROM `' . _DB_PREFIX_ . 'product` p
              LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . '
                   AND pl.`id_shop` = ' . (int) \Configuration::get('PS_SHOP_DEFAULT') . '
             WHERE ' . $this->where($idTag, $idChip, $filters) . '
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

    /**
     * 2026-10-13 — the header's tags, per top category of the shop: for each
     * active child of `$idRoot`, the tags of a type « placed in the header »
     * that hold a product filed anywhere under it. ONE query for the whole
     * menu, in the type's then the tag's order.
     *
     * @return array<int, array<int, int>> id_category (top) => [id_tag => products]
     */
    public function headerByTop(int $idRoot): array
    {
        if ($idRoot < 1) {
            return [];
        }

        $rows = $this->db->executeS('SELECT tr.`id_category` AS top, s.`id_ts_stag` AS id, COUNT(DISTINCT p.`id_product`) AS n
              FROM `' . _DB_PREFIX_ . 'category` tr
              JOIN `' . _DB_PREFIX_ . 'category` sub ON sub.`nleft` >= tr.`nleft` AND sub.`nright` <= tr.`nright`
              JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_category` = sub.`id_category`
              JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = cp.`id_product`
                   AND p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
              JOIN `' . _DB_PREFIX_ . 'ts_stag_category` sc ON sc.`id_category` = p.`id_category_default`
              JOIN `' . _DB_PREFIX_ . 'ts_stag` s ON s.`id_ts_stag` = sc.`id_ts_stag` AND s.`active` = 1
              JOIN `' . _DB_PREFIX_ . 'ts_stag_type` t ON t.`id_ts_stag_type` = s.`id_ts_stag_type` AND t.`active` = 1 AND t.`place_header` = 1
             WHERE tr.`id_parent` = ' . $idRoot . ' AND tr.`active` = 1
             GROUP BY tr.`id_category`, s.`id_ts_stag`, t.`position`, s.`position`
             ORDER BY tr.`id_category`, t.`position`, s.`position`, s.`id_ts_stag`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $out[(int) $r['top']][(int) $r['id']] = (int) $r['n'];
        }

        return $out;
    }
}
