<?php
/**
 * TWIZA Solidarity — the rules, exceptions and ledger of tag inheritance.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS READS `category_product`; IT NEVER WRITES IT.                    │
 * │                                                                        │
 * │  A link between a product and a tag is written and removed by          │
 * │  PrestaShop's Product API, in TagInheritanceService. What this owns is │
 * │  the module's three tables, and none is ever deleted from: a rule or   │
 * │  an exception is withdrawn with who and when, and the ledger lets a    │
 * │  link go by switching its row off.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ONLY ACTIVE PRODUCTS are read as covered, held or excepted — the choice
 * bin/taxonomy/inherit.php made: an inactive product is invisible to the
 * engine, which neither adds to it nor takes from it until it is switched
 * back on (and saved, which reconciles it).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagInheritanceRepository
{
    public const TABLE_RULE = 'ts_tag_rule';
    public const TABLE_OVERRIDE = 'ts_tag_product_override';
    public const TABLE_LEDGER = 'ts_tag_inherited';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /* ══════════════════════════ the tree ══════════════════════════ */

    /**
     * Every category with its parent, bounds and name — the whole tree is a
     * few hundred rows, read once per screen.
     *
     * @return array<int, array{id: int, parent: int, nleft: int, nright: int, depth: int, active: int, name: string}>
     */
    public function tree(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT c.`id_category`, c.`id_parent`, c.`nleft`, c.`nright`, c.`level_depth`, c.`active`, cl.`name`
               FROM `' . _DB_PREFIX_ . 'category` c
               LEFT JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . '
                   AND cl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              ORDER BY c.`nleft`');
        $tree = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $tree[(int) $row['id_category']] = [
                'id' => (int) $row['id_category'],
                'parent' => (int) $row['id_parent'],
                'nleft' => (int) $row['nleft'],
                'nright' => (int) $row['nright'],
                'depth' => (int) $row['level_depth'],
                'active' => (int) $row['active'],
                'name' => (string) $row['name'],
            ];
        }

        return $tree;
    }

    /** True when $idCategory is $idBranch or lies under it. */
    public static function within(array $tree, int $idCategory, int $idBranch): bool
    {
        if (!isset($tree[$idCategory], $tree[$idBranch])) {
            return false;
        }

        return $tree[$idCategory]['nleft'] >= $tree[$idBranch]['nleft']
            && $tree[$idCategory]['nright'] <= $tree[$idBranch]['nright'];
    }

    /** « Univers du Maroc › Terroir » — the path below the shop's home. */
    public static function path(array $tree, int $idCategory): string
    {
        $home = (int) \Configuration::get('PS_HOME_CATEGORY');
        $names = [];
        $guard = 0;

        while (isset($tree[$idCategory]) && $tree[$idCategory]['depth'] > 0 && $idCategory !== $home && $guard++ < 20) {
            array_unshift($names, $tree[$idCategory]['name']);
            $idCategory = $tree[$idCategory]['parent'];
        }

        return implode(' › ', $names);
    }

    /* ══════════════════════════ rules ══════════════════════════ */

    /**
     * Every rule of one tag — active or withdrawn — with how many active
     * products its subtree holds.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rulesOf(int $idTag): array
    {
        $rows = $this->db->executeS(
            'SELECT r.*, s.`nleft`, s.`nright`,
                    (SELECT COUNT(DISTINCT cp.`id_product`)
                       FROM `' . _DB_PREFIX_ . 'category` c
                       JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_category` = c.`id_category`
                       JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = cp.`id_product` AND p.`active` = 1
                      WHERE c.`nleft` >= s.`nleft` AND c.`nright` <= s.`nright`) AS `covers`,
                    CONCAT(ec.`firstname`, \' \', ec.`lastname`) AS `created_by_name`,
                    CONCAT(ew.`firstname`, \' \', ew.`lastname`) AS `withdrawn_by_name`
               FROM `' . _DB_PREFIX_ . self::TABLE_RULE . '` r
               LEFT JOIN `' . _DB_PREFIX_ . 'category` s ON s.`id_category` = r.`id_category_source`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` ec ON ec.`id_employee` = r.`created_by_employee`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` ew ON ew.`id_employee` = r.`withdrawn_by_employee`
              WHERE r.`id_category_tag` = ' . (int) $idTag . '
              ORDER BY r.`active` DESC, s.`nleft` ASC');

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, int[]> tag => its active sources */
    public function activeSources(?int $idTag = null): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_category_tag`, `id_category_source` FROM `' . _DB_PREFIX_ . self::TABLE_RULE . '`
              WHERE `active` = 1' . ($idTag !== null ? ' AND `id_category_tag` = ' . (int) $idTag : '') . '
              ORDER BY `id_ts_tag_rule`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_category_tag']][] = (int) $row['id_category_source'];
        }

        return $out;
    }

    /** @return array<string, mixed>|null */
    public function rule(int $idRule): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_RULE . '`
              WHERE `id_ts_tag_rule` = ' . (int) $idRule);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Record a rule, or switch a withdrawn one back on. One row per (tag,
     * source): the last withdrawal stays written beside the reactivation.
     *
     * @return string 'created' | 'reactivated' | 'already' | 'failed'
     */
    public function addRule(int $idTag, int $idSource, int $employee): string
    {
        $now = date('Y-m-d H:i:s');
        $row = $this->db->getRow('SELECT `id_ts_tag_rule`, `active` FROM `' . _DB_PREFIX_ . self::TABLE_RULE . '`
              WHERE `id_category_tag` = ' . (int) $idTag . ' AND `id_category_source` = ' . (int) $idSource);

        if (is_array($row) && $row !== []) {
            if ((int) $row['active'] === 1) {
                return 'already';
            }

            return $this->db->update(self::TABLE_RULE, [
                'active' => 1,
                'reactivated_by_employee' => (int) $employee,
                'reactivated_at' => $now,
            ], '`id_ts_tag_rule` = ' . (int) $row['id_ts_tag_rule']) ? 'reactivated' : 'failed';
        }

        return $this->db->insert(self::TABLE_RULE, [
            'id_category_tag' => (int) $idTag,
            'id_category_source' => (int) $idSource,
            'active' => 1,
            'created_by_employee' => (int) $employee,
            'created_at' => $now,
        ]) ? 'created' : 'failed';
    }

    public function withdrawRule(int $idRule, int $employee): bool
    {
        return (bool) $this->db->update(self::TABLE_RULE, [
            'active' => 0,
            'withdrawn_by_employee' => (int) $employee,
            'withdrawn_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_tag_rule` = ' . (int) $idRule . ' AND `active` = 1');
    }

    /**
     * The active products under any of these sources, each with the first
     * source that covers it.
     *
     * @param int[]      $sources
     * @param int[]|null $productIds null = every product
     *
     * @return array<int, int> product => source
     */
    public function coveredBy(array $sources, ?array $productIds = null): array
    {
        $sources = array_values(array_filter(array_map('intval', $sources)));

        if ($sources === [] || ($productIds !== null && $productIds === [])) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT cp.`id_product`, s.`id_category` AS `source`
               FROM `' . _DB_PREFIX_ . 'category` s
               JOIN `' . _DB_PREFIX_ . 'category` c ON c.`nleft` >= s.`nleft` AND c.`nright` <= s.`nright`
               JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_category` = c.`id_category`
               JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = cp.`id_product` AND p.`active` = 1
              WHERE s.`id_category` IN (' . implode(',', $sources) . ')'
                . $this->productClause('cp', $productIds) . '
              ORDER BY cp.`id_product`, s.`nleft`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) $row['id_product'];

            if (!isset($out[$id])) {
                $out[$id] = (int) $row['source'];
            }
        }

        return $out;
    }

    /* ══════════════════════════ exceptions ══════════════════════════ */

    /**
     * @param int[]|null $productIds
     *
     * @return array<int, string> product => include | exclude
     */
    public function overrides(int $idTag, ?array $productIds = null): array
    {
        if ($productIds !== null && $productIds === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT o.`id_product`, o.`mode` FROM `' . _DB_PREFIX_ . self::TABLE_OVERRIDE . '` o
              WHERE o.`active` = 1 AND o.`id_category_tag` = ' . (int) $idTag
                . $this->productClause('o', $productIds));
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_product']] = (string) $row['mode'];
        }

        return $out;
    }

    /**
     * Every exception of one tag, live or withdrawn, for the panel.
     *
     * @return array<int, array<string, mixed>>
     */
    public function overrideRows(int $idTag, int $idLang, bool $activeOnly = false): array
    {
        $rows = $this->db->executeS(
            'SELECT o.*, pl.`name` AS `product_name`,
                    CONCAT(ec.`firstname`, \' \', ec.`lastname`) AS `created_by_name`,
                    CONCAT(ew.`firstname`, \' \', ew.`lastname`) AS `withdrawn_by_name`
               FROM `' . _DB_PREFIX_ . self::TABLE_OVERRIDE . '` o
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                   AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` ec ON ec.`id_employee` = o.`created_by_employee`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` ew ON ew.`id_employee` = o.`withdrawn_by_employee`
              WHERE o.`id_category_tag` = ' . (int) $idTag . ($activeOnly ? ' AND o.`active` = 1' : '') . '
              ORDER BY o.`active` DESC, o.`created_at` DESC, o.`id_ts_tag_product_override` DESC
              LIMIT 500');

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function override(int $idOverride): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_OVERRIDE . '`
              WHERE `id_ts_tag_product_override` = ' . (int) $idOverride);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** The live exception of one (product, tag), or null. */
    public function liveOverride(int $idProduct, int $idTag): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE_OVERRIDE . '`
              WHERE `active` = 1 AND `id_product` = ' . (int) $idProduct . ' AND `id_category_tag` = ' . (int) $idTag);

        return is_array($row) && $row !== [] ? $row : null;
    }

    public function addOverride(int $idProduct, int $idTag, string $mode, string $reason, int $employee): bool
    {
        $data = [
            'id_product' => (int) $idProduct,
            'id_category_tag' => (int) $idTag,
            'mode' => pSQL($mode),
            'active' => 1,
            'created_by_employee' => (int) $employee,
            'created_at' => date('Y-m-d H:i:s'),
        ];

        if (trim($reason) !== '') {
            $data['reason'] = pSQL(trim($reason));
        }

        try {
            return (bool) $this->db->insert(self::TABLE_OVERRIDE, $data);
        } catch (\Throwable $e) {
            /* The live key refused a second live exception for the pair. */
            return false;
        }
    }

    public function withdrawOverride(int $idOverride, int $employee): bool
    {
        return (bool) $this->db->update(self::TABLE_OVERRIDE, [
            'active' => 0,
            'withdrawn_by_employee' => (int) $employee,
            'withdrawn_at' => date('Y-m-d H:i:s'),
        ], '`id_ts_tag_product_override` = ' . (int) $idOverride . ' AND `active` = 1');
    }

    /* ══════════════════════════ the ledger ══════════════════════════ */

    /**
     * @param int[]|null $productIds
     *
     * @return array<int, bool> product => true, for the links a rule holds
     */
    public function ledger(int $idTag, ?array $productIds = null): array
    {
        if ($productIds !== null && $productIds === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT l.`id_product` FROM `' . _DB_PREFIX_ . self::TABLE_LEDGER . '` l
              WHERE l.`active` = 1 AND l.`id_category_tag` = ' . (int) $idTag
                . $this->productClause('l', $productIds));
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_product']] = true;
        }

        return $out;
    }

    /** Hold a link: a new row, or the pair's old row switched back on. */
    public function hold(int $idProduct, int $idTag, int $idSource, string $origin): bool
    {
        $now = date('Y-m-d H:i:s');
        $id = (int) $this->db->getValue('SELECT `id_ts_tag_inherited` FROM `' . _DB_PREFIX_ . self::TABLE_LEDGER . '`
              WHERE `id_product` = ' . (int) $idProduct . ' AND `id_category_tag` = ' . (int) $idTag);

        if ($id > 0) {
            return (bool) $this->db->update(self::TABLE_LEDGER, [
                'id_category_source' => (int) $idSource,
                'origin' => pSQL($origin),
                'active' => 1,
                'held_at' => $now,
            ], '`id_ts_tag_inherited` = ' . $id);
        }

        return (bool) $this->db->insert(self::TABLE_LEDGER, [
            'id_product' => (int) $idProduct,
            'id_category_tag' => (int) $idTag,
            'id_category_source' => (int) $idSource,
            'origin' => pSQL($origin),
            'active' => 1,
            'held_at' => $now,
        ]);
    }

    /** Let a link go. The row stays, switched off, with when and why. */
    public function release(int $idProduct, int $idTag, string $reason): bool
    {
        return (bool) $this->db->update(self::TABLE_LEDGER, [
            'active' => 0,
            'released_at' => date('Y-m-d H:i:s'),
            'release_reason' => pSQL($reason),
        ], '`id_product` = ' . (int) $idProduct . ' AND `id_category_tag` = ' . (int) $idTag . ' AND `active` = 1');
    }

    /* ══════════════════════════ what the products are ══════════════════════════ */

    /**
     * @param int[] $productIds
     *
     * @return array<int, bool> product => true, for those carrying the tag
     */
    public function carried(int $idTag, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT cp.`id_product` FROM `' . _DB_PREFIX_ . 'category_product` cp
              WHERE cp.`id_category` = ' . (int) $idTag . $this->productClause('cp', $productIds));
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_product']] = true;
        }

        return $out;
    }

    /**
     * Whether each product is active, and its default category. Nothing else
     * is read from the product row — never a price.
     *
     * @param int[] $productIds
     *
     * @return array{active: array<int, bool>, defaults: array<int, int>}
     */
    public function productFacts(array $productIds): array
    {
        $out = ['active' => [], 'defaults' => []];

        if ($productIds === []) {
            return $out;
        }

        $rows = $this->db->executeS(
            'SELECT p.`id_product`, p.`active`, p.`id_category_default` FROM `' . _DB_PREFIX_ . 'product` p
              WHERE 1' . $this->productClause('p', $productIds));

        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) $row['id_product'];
            $out['defaults'][$id] = (int) $row['id_category_default'];

            if ((int) $row['active'] === 1) {
                $out['active'][$id] = true;
            }
        }

        return $out;
    }

    /**
     * The tags a run must look at: every tag with a live rule, and every tag
     * with a live exception or a held link on these products.
     *
     * @param int[]|null $productIds null = every product
     *
     * @return int[]
     */
    public function tagsInPlay(?array $productIds = null): array
    {
        $tags = array_keys($this->activeSources());

        foreach ([self::TABLE_OVERRIDE => 'o', self::TABLE_LEDGER => 'l'] as $table => $alias) {
            $rows = $this->db->executeS(
                'SELECT DISTINCT ' . $alias . '.`id_category_tag` FROM `' . _DB_PREFIX_ . $table . '` ' . $alias . '
                  WHERE ' . $alias . '.`active` = 1' . $this->productClause($alias, $productIds));

            foreach (is_array($rows) ? $rows : [] as $row) {
                $tags[] = (int) $row['id_category_tag'];
            }
        }

        $tags = array_values(array_unique(array_map('intval', $tags)));
        sort($tags);

        return $tags;
    }

    /**
     * For the product list: the live exception, whether a rule holds the
     * link, and whether an active rule's rayon covers the product.
     *
     * @param int[] $productIds
     *
     * @return array<int, array{mode: string, held: bool, covered_by: int}>
     */
    public function stateOf(int $idTag, array $productIds): array
    {
        $productIds = array_values(array_filter(array_map('intval', $productIds)));
        $sources = $this->activeSources($idTag)[$idTag] ?? [];
        $covered = $this->coveredBy($sources, $productIds);
        $overrides = $this->overrides($idTag, $productIds);
        $ledger = $this->ledger($idTag, $productIds);
        $out = [];

        foreach ($productIds as $id) {
            $out[$id] = [
                'mode' => (string) ($overrides[$id] ?? ''),
                'held' => !empty($ledger[$id]),
                'covered_by' => (int) ($covered[$id] ?? 0),
            ];
        }

        return $out;
    }

    /**
     * Product names, for the preview of what a run would take back.
     *
     * @param int[] $productIds
     *
     * @return array<int, string>
     */
    public function productNames(array $productIds, int $idLang): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT pl.`id_product`, pl.`name` FROM `' . _DB_PREFIX_ . 'product_lang` pl
              WHERE pl.`id_lang` = ' . (int) $idLang . ' AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id
                . $this->productClause('pl', $productIds));
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_product']] = (string) $row['name'];
        }

        return $out;
    }

    /** @param int[]|null $productIds */
    private function productClause(string $alias, ?array $productIds): string
    {
        if ($productIds === null) {
            return '';
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));

        return $ids === [] ? ' AND 0' : ' AND ' . $alias . '.`id_product` IN (' . implode(',', $ids) . ')';
    }
}
