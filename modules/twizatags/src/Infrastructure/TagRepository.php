<?php
/**
 * TWIZA Tags — the main tags (أوسمة), where they stand, and what they hold.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A TAG IS A PRESTASHOP CATEGORY. THIS OWNS ONLY WHERE IT IS SHOWN.     │
 * │                                                                        │
 * │  The eight Super Tags of CPS §5 are the children of « Familles         │
 * │  commerciales ». Being a category gives each one a URL, SEO, paging,   │
 * │  sorting and the faceted filters without a line of code — so product  │
 * │  membership stays `category_product`, written through PrestaShop's own │
 * │  Product API, never by SQL here.                                       │
 * │                                                                        │
 * │  What a category cannot say is WHERE a tag is offered as a door. That  │
 * │  is `ts_tag_placement`: tag × place (0 = home), a position, and an     │
 * │  `active` flag. A placement is switched off, never deleted — which     │
 * │  door stood where is merchandising history.                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Infrastructure;

use Db;
use Twiza\Tags\Domain\ShelfMap;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagRepository
{
    public const TABLE_PLACEMENT = 'ts_tag_placement';

    /** Configuration keys the 1.48.0 migration resolves from link_rewrite. */
    public const CFG_TAG_ROOT = 'TS_TAG_ROOT_CATEGORY';
    public const CFG_UNIVERSE_ROOT = 'TS_UNIVERSE_ROOT_CATEGORY';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public static function tagRoot(): int
    {
        return (int) \Configuration::get(self::CFG_TAG_ROOT);
    }

    public static function universeRoot(): int
    {
        return (int) \Configuration::get(self::CFG_UNIVERSE_ROOT);
    }

    /**
     * Every tag — active or not — with its name and how many visible products
     * it holds.
     *
     * @return array<int, array<string, mixed>>
     */
    public function tags(int $idLang, bool $activeOnly = false): array
    {
        $root = self::tagRoot();

        if ($root < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT c.`id_category`, c.`active`, c.`position`, cl.`name`, cl.`link_rewrite`,
                    (SELECT COUNT(DISTINCT cp.`id_product`)
                       FROM `' . _DB_PREFIX_ . 'category_product` cp
                       JOIN `' . _DB_PREFIX_ . 'product` p
                            ON p.`id_product` = cp.`id_product` AND p.`active` = 1
                           AND p.`visibility` IN (\'both\', \'catalog\')
                      WHERE cp.`id_category` = c.`id_category`) AS `products`
               FROM `' . _DB_PREFIX_ . 'category` c
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . '
                   AND cl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE c.`id_parent` = ' . $root
                . ($activeOnly ? ' AND c.`active` = 1' : '') . '
              ORDER BY c.`position` ASC, c.`id_category` ASC');

        return is_array($rows) ? $rows : [];
    }

    public function isTag(int $idCategory): bool
    {
        $root = self::tagRoot();

        return $root > 0 && $idCategory > 0 && (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'category`
              WHERE `id_category` = ' . (int) $idCategory . ' AND `id_parent` = ' . $root) === 1;
    }

    /** The parent of a category, or 0. */
    public function parentOf(int $idCategory): int
    {
        return $idCategory < 1 ? 0 : (int) $this->db->getValue(
            'SELECT `id_parent` FROM `' . _DB_PREFIX_ . 'category` WHERE `id_category` = ' . (int) $idCategory);
    }

    /**
     * Every place a tag can be offered: the rayons, families and univers a
     * visitor can open. Grouped for the admin dropdown.
     *
     * @return array<int, array<string, mixed>>
     */
    public function places(int $idLang): array
    {
        $home = (int) \Configuration::get('PS_HOME_CATEGORY');
        $rows = $this->db->executeS(
            'SELECT c.`id_category`, c.`id_parent`, c.`level_depth`, cl.`name`
               FROM `' . _DB_PREFIX_ . 'category` c
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . '
                   AND cl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE c.`active` = 1 AND c.`level_depth` >= 2 AND c.`id_category` <> ' . $home . '
              ORDER BY c.`nleft` ASC');

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array<string, mixed>> every placement of every tag */
    public function placements(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT tp.*, cl.`name` AS `context_name`, c.`id_parent` AS `context_parent`
               FROM `' . _DB_PREFIX_ . self::TABLE_PLACEMENT . '` tp
               LEFT JOIN `' . _DB_PREFIX_ . 'category` c ON c.`id_category` = tp.`id_context`
               LEFT JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = tp.`id_context` AND cl.`id_lang` = ' . (int) $idLang . '
                   AND cl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              ORDER BY tp.`id_category_tag`, tp.`id_context` = 0 DESC, c.`nleft`, tp.`position`');

        return is_array($rows) ? $rows : [];
    }

    /**
     * The tags offered in one place, in order, each with how many products it
     * holds THERE. A tag that holds nothing there is left out — a door onto
     * an empty shelf is worse than no door.
     *
     * @return array<int, array<string, mixed>>
     */
    public function stripFor(int $idContext, int $idLang): array
    {
        $root = self::tagRoot();

        if ($root < 1) {
            return [];
        }

        $within = $idContext > 0
            ? ' AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` x
                             WHERE x.`id_product` = cp.`id_product` AND x.`id_category` = ' . (int) $idContext . ')'
            : '';

        $rows = $this->db->executeS(
            'SELECT tp.`id_category_tag`, tp.`position`, cl.`name`, cl.`link_rewrite`,
                    (SELECT COUNT(DISTINCT cp.`id_product`)
                       FROM `' . _DB_PREFIX_ . 'category_product` cp
                       JOIN `' . _DB_PREFIX_ . 'product` p
                            ON p.`id_product` = cp.`id_product` AND p.`active` = 1
                           AND p.`visibility` IN (\'both\', \'catalog\')
                      WHERE cp.`id_category` = tp.`id_category_tag`' . $within . ') AS `products`
               FROM `' . _DB_PREFIX_ . self::TABLE_PLACEMENT . '` tp
               JOIN `' . _DB_PREFIX_ . 'category` c
                    ON c.`id_category` = tp.`id_category_tag` AND c.`active` = 1 AND c.`id_parent` = ' . $root . '
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . '
                   AND cl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE tp.`active` = 1 AND tp.`id_context` = ' . (int) $idContext . '
              HAVING `products` > 0
              ORDER BY tp.`position` ASC, tp.`id_category_tag` ASC');

        return is_array($rows) ? $rows : [];
    }

    /**
     * The products a tag holds within a place, for one page of a listing.
     *
     * @return int[]
     */
    public function productIdsWithin(int $idTag, int $idContext, string $orderBy, string $orderWay,
        int $offset, int $limit, int $idLang): array
    {
        $order = [
            'position' => 'cp.`position`',
            'name' => 'pl.`name`',
            'date_add' => 'p.`date_add`',
        ][$orderBy] ?? 'cp.`position`';
        $way = strtoupper($orderWay) === 'DESC' ? 'DESC' : 'ASC';

        $rows = $this->db->executeS(
            /* No DISTINCT: (id_category, id_product) is the primary key of
               category_product, so a product appears once — and DISTINCT would
               forbid ordering by a column it does not select. */
            'SELECT cp.`id_product`
               FROM `' . _DB_PREFIX_ . 'category_product` cp
               JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = cp.`id_product` AND p.`active` = 1
                   AND p.`visibility` IN (\'both\', \'catalog\')
               JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON pl.`id_product` = cp.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                   AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE cp.`id_category` = ' . (int) $idTag . $this->withinClause($idContext) . '
              ORDER BY ' . $order . ' ' . $way . ', cp.`id_product` ASC
              LIMIT ' . max(0, $offset) . ', ' . max(1, $limit));

        return is_array($rows) ? array_map('intval', array_column($rows, 'id_product')) : [];
    }

    public function countWithin(int $idTag, int $idContext): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(DISTINCT cp.`id_product`)
               FROM `' . _DB_PREFIX_ . 'category_product` cp
               JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = cp.`id_product` AND p.`active` = 1
                   AND p.`visibility` IN (\'both\', \'catalog\')
              WHERE cp.`id_category` = ' . (int) $idTag . $this->withinClause($idContext));
    }

    private function withinClause(int $idContext): string
    {
        return $idContext > 0
            ? ' AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` x
                             WHERE x.`id_product` = cp.`id_product` AND x.`id_category` = ' . (int) $idContext . ')'
            : '';
    }

    /**
     * Offer a tag in a place, or bring an existing door back.
     *
     * One row per (tag, place): switching a door back on UPDATES the row
     * rather than adding a second.
     */
    public function place(int $idTag, int $idContext, int $position, int $employee): bool
    {
        $now = date('Y-m-d H:i:s');
        $existing = (int) $this->db->getValue(
            'SELECT `id_ts_tag_placement` FROM `' . _DB_PREFIX_ . self::TABLE_PLACEMENT . '`
              WHERE `id_category_tag` = ' . (int) $idTag . ' AND `id_context` = ' . (int) $idContext);

        if ($existing > 0) {
            return (bool) $this->db->update(self::TABLE_PLACEMENT, [
                'active' => 1,
                'position' => (int) $position,
                'updated_by_employee' => (int) $employee,
                'updated_at' => $now,
            ], '`id_ts_tag_placement` = ' . $existing);
        }

        return (bool) $this->db->insert(self::TABLE_PLACEMENT, [
            'id_category_tag' => (int) $idTag,
            'id_context' => (int) $idContext,
            'position' => (int) $position,
            'active' => 1,
            'created_by_employee' => (int) $employee,
            'updated_by_employee' => (int) $employee,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** Switch a door off. The row stays: which door stood where is history. */
    public function withdraw(int $idPlacement, int $employee): bool
    {
        return (bool) $this->db->update(self::TABLE_PLACEMENT, [
            'active' => 0,
            'updated_by_employee' => (int) $employee,
            'updated_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_tag_placement` = ' . (int) $idPlacement);
    }

    /**
     * Which of these collections each product is in.
     *
     * @param int[] $collections
     * @param int[] $productIds
     *
     * @return array<int, array<int, true>> product => collection => true
     */
    public function membership(array $collections, array $productIds): array
    {
        $collections = array_values(array_filter(array_map('intval', $collections)));
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        $out = [];

        if ($collections === [] || $productIds === []) {
            return $out;
        }

        $rows = $this->db->executeS('SELECT `id_product`, `id_category` FROM `' . _DB_PREFIX_ . 'category_product`
             WHERE `id_category` IN (' . implode(',', $collections) . ')
               AND `id_product` IN (' . implode(',', $productIds) . ')');

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_product']][(int) $row['id_category']] = true;
        }

        return $out;
    }

    /** The membership filter of the bulk tool. */
    public const MEMBERS_ALL = 'all';
    public const MEMBERS_IN = 'in';
    public const MEMBERS_OUT = 'out';

    /**
     * Products for the bulk tool (ADR-328 §3): active ones, filtered by any
     * category, by Type value, by product badge, by name and by whether they
     * are already in the collection — each saying whether it is, with its
     * Type. Never a price: the module reads none.
     *
     * @param array{category?: int, type?: int, badge?: int, search?: string, members?: string} $filter
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int}
     */
    public function candidates(int $idTag, array $filter, int $idLang, int $limit = 300): array
    {
        $where = ['p.`active` = 1'];
        $in = 'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` t
                        WHERE t.`id_product` = p.`id_product` AND t.`id_category` = ' . (int) $idTag . ')';

        if ((int) ($filter['category'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` r
                                WHERE r.`id_product` = p.`id_product` AND r.`id_category` = ' . (int) $filter['category'] . ')';
        }

        if ((int) ($filter['type'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'feature_product` f
                                WHERE f.`id_product` = p.`id_product` AND f.`id_feature` = ' . (int) ShelfMap::FEATURE_TYPE . '
                                  AND f.`id_feature_value` = ' . (int) $filter['type'] . ')';
        }

        if ((int) ($filter['badge'] ?? 0) > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_badge_assignment` b
                                WHERE b.`entity_type` = \'product\' AND b.`entity_id` = p.`id_product`
                                  AND b.`id_ts_badge` = ' . (int) $filter['badge'] . ')';
        }

        if (trim((string) ($filter['search'] ?? '')) !== '') {
            $where[] = 'pl.`name` LIKE \'%' . pSQL(trim((string) $filter['search'])) . '%\'';
        }

        $members = (string) ($filter['members'] ?? self::MEMBERS_ALL);

        if ($members === self::MEMBERS_IN) {
            $where[] = $in;
        } elseif ($members === self::MEMBERS_OUT) {
            $where[] = 'NOT ' . $in;
        }

        $from = '
               FROM `' . _DB_PREFIX_ . 'product` p
               JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                   AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE ' . implode(' AND ', $where);

        try {
            $total = (int) $this->db->getValue('SELECT COUNT(*)' . $from, false);
            $rows = $this->db->executeS(
                'SELECT p.`id_product`, pl.`name`, (' . $in . ') AS `tagged`,
                        (SELECT fvl.`value` FROM `' . _DB_PREFIX_ . 'feature_product` fp
                           JOIN `' . _DB_PREFIX_ . 'feature_value_lang` fvl
                                ON fvl.`id_feature_value` = fp.`id_feature_value` AND fvl.`id_lang` = ' . (int) $idLang . '
                          WHERE fp.`id_product` = p.`id_product` AND fp.`id_feature` = ' . (int) ShelfMap::FEATURE_TYPE . '
                          LIMIT 1) AS `type`'
                . $from . '
                  ORDER BY pl.`name` ASC
                  LIMIT ' . max(1, (int) $limit), true, false);
        } catch (\Throwable $e) {
            /* The badge table is twizabadges': absent, its filter finds nothing. */
            return ['rows' => [], 'total' => 0];
        }

        return ['rows' => is_array($rows) ? $rows : [], 'total' => $total];
    }
}
