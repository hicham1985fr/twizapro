<?php
/**
 * TWIZA Universe — the univers: their names and pages, scopes, categories and
 * products (ADR-331 step 2). Reads and writes the five ts_universe* tables;
 * never a price.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Infrastructure;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class UniverseRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    private function t(string $table): string
    {
        return '`' . _DB_PREFIX_ . $table . '`';
    }

    /**
     * Every univers with its name in a language and how many active products
     * it holds — the root first, then by position.
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(int $idLang, bool $activeOnly = false): array
    {
        $rows = $this->db->executeS(
            'SELECT u.*, ul.`name`, ul.`link_rewrite`, ul.`tagline`,
                    (SELECT COUNT(*) FROM ' . $this->t('ts_universe_product') . ' up
                       JOIN ' . $this->t('product') . ' p ON p.`id_product` = up.`id_product` AND p.`active` = 1
                      WHERE up.`id_ts_universe` = u.`id_ts_universe`) AS `products`
               FROM ' . $this->t('ts_universe') . ' u
               LEFT JOIN ' . $this->t('ts_universe_lang') . ' ul
                    ON ul.`id_ts_universe` = u.`id_ts_universe` AND ul.`id_lang` = ' . (int) $idLang . '
              WHERE 1' . ($activeOnly ? ' AND u.`active` = 1' : '') . '
              ORDER BY u.`is_root` DESC, u.`position` ASC, u.`id_ts_universe` ASC');

        return is_array($rows) ? $rows : [];
    }

    /** @return array<string, mixed>|null */
    public function get(int $id, int $idLang): ?array
    {
        $row = $this->db->getRow(
            'SELECT u.*, ul.`name`, ul.`link_rewrite`, ul.`tagline`, ul.`story`, ul.`meta_title`, ul.`meta_description`
               FROM ' . $this->t('ts_universe') . ' u
               LEFT JOIN ' . $this->t('ts_universe_lang') . ' ul
                    ON ul.`id_ts_universe` = u.`id_ts_universe` AND ul.`id_lang` = ' . (int) $idLang . '
              WHERE u.`id_ts_universe` = ' . (int) $id);

        return is_array($row) ? $row : null;
    }

    public function idByCode(string $code): int
    {
        return (int) $this->db->getValue('SELECT `id_ts_universe` FROM ' . $this->t('ts_universe')
            . ' WHERE `code` = \'' . pSQL($code) . '\'');
    }

    public function idByRewrite(string $rewrite, int $idLang): int
    {
        return (int) $this->db->getValue('SELECT `id_ts_universe` FROM ' . $this->t('ts_universe_lang')
            . ' WHERE `id_lang` = ' . (int) $idLang . ' AND `link_rewrite` = \'' . pSQL($rewrite) . '\'');
    }

    public function rootId(): int
    {
        return (int) $this->db->getValue('SELECT `id_ts_universe` FROM ' . $this->t('ts_universe')
            . ' WHERE `is_root` = 1 ORDER BY `id_ts_universe`', false);
    }

    /** @return array<int, array<string, string>> id_lang => fields */
    public function translations(int $id): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT * FROM ' . $this->t('ts_universe_lang')
            . ' WHERE `id_ts_universe` = ' . (int) $id) as $row) {
            $out[(int) $row['id_lang']] = $row;
        }

        return $out;
    }

    /**
     * Insert or update a univers and its fields in the languages given.
     *
     * @param array<string, mixed>                $data  code, is_root, active, position, hero_image
     * @param array<int, array<string, string>>   $langs id_lang => name, link_rewrite, tagline, story, meta_title, meta_description
     */
    public function save(int $id, array $data, array $langs, int $employee): int
    {
        $now = date('Y-m-d H:i:s');
        $row = [
            'code' => pSQL((string) $data['code']),
            'is_root' => !empty($data['is_root']) ? 1 : 0,
            'active' => !empty($data['active']) ? 1 : 0,
            'position' => max(0, (int) ($data['position'] ?? 0)),
            'hero_image' => isset($data['hero_image']) && $data['hero_image'] !== '' ? pSQL((string) $data['hero_image']) : null,
            'updated_at' => $now,
        ];

        if ($id > 0) {
            if (!$this->db->update('ts_universe', $row, '`id_ts_universe` = ' . $id, 0, true)) {
                return 0;
            }
        } else {
            $row['created_by_employee'] = $employee;
            $row['created_at'] = $now;

            if (!$this->db->insert('ts_universe', $row, true)) {
                return 0;
            }

            $id = (int) $this->db->Insert_ID();
        }

        foreach ($langs as $idLang => $f) {
            $this->db->execute('REPLACE INTO ' . $this->t('ts_universe_lang')
                . ' (`id_ts_universe`, `id_lang`, `name`, `link_rewrite`, `tagline`, `story`, `meta_title`, `meta_description`) VALUES ('
                . $id . ', ' . (int) $idLang . ', \'' . pSQL((string) ($f['name'] ?? '')) . '\', \''
                . pSQL((string) ($f['link_rewrite'] ?? '')) . '\', \'' . pSQL((string) ($f['tagline'] ?? '')) . '\', \''
                . pSQL((string) ($f['story'] ?? ''), true) . '\', \'' . pSQL((string) ($f['meta_title'] ?? '')) . '\', \''
                . pSQL((string) ($f['meta_description'] ?? '')) . '\')');
        }

        return $id;
    }

    /** @return array<int, array{level: string, id_place: int}> */
    public function places(int $id): array
    {
        $rows = $this->db->executeS('SELECT `level`, `id_place` FROM ' . $this->t('ts_universe_place')
            . ' WHERE `id_ts_universe` = ' . (int) $id);

        return array_map(static function (array $r): array {
            return ['level' => (string) $r['level'], 'id_place' => (int) $r['id_place']];
        }, is_array($rows) ? $rows : []);
    }

    /** @param array<int, array{level: string, id_place: int}> $places */
    public function setPlaces(int $id, array $places): void
    {
        $this->db->delete('ts_universe_place', '`id_ts_universe` = ' . (int) $id);

        foreach ($places as $p) {
            $this->db->insert('ts_universe_place', ['id_ts_universe' => (int) $id,
                'level' => pSQL($p['level']), 'id_place' => (int) $p['id_place']], false, true, Db::INSERT_IGNORE);
        }
    }

    /** @return int[] */
    public function categories(int $id): array
    {
        return array_map('intval', array_column((array) $this->db->executeS('SELECT `id_category` FROM '
            . $this->t('ts_universe_category') . ' WHERE `id_ts_universe` = ' . (int) $id), 'id_category'));
    }

    /** @param int[] $categories */
    public function setCategories(int $id, array $categories): void
    {
        $this->db->delete('ts_universe_category', '`id_ts_universe` = ' . (int) $id);

        foreach (array_unique(array_filter(array_map('intval', $categories))) as $idCategory) {
            $this->db->insert('ts_universe_category', ['id_ts_universe' => (int) $id, 'id_category' => $idCategory]);
        }
    }

    /** The product types (feature values) it admits beside its categories. @return int[] */
    public function features(int $id): array
    {
        return array_map('intval', array_column((array) $this->db->executeS('SELECT `id_feature_value` FROM '
            . $this->t('ts_universe_feature') . ' WHERE `id_ts_universe` = ' . (int) $id), 'id_feature_value'));
    }

    /** @param int[] $values */
    public function setFeatures(int $id, array $values): void
    {
        $this->db->delete('ts_universe_feature', '`id_ts_universe` = ' . (int) $id);

        foreach (array_unique(array_filter(array_map('intval', $values))) as $idValue) {
            $this->db->insert('ts_universe_feature', ['id_ts_universe' => (int) $id, 'id_feature_value' => $idValue]);
        }
    }

    /**
     * Every product feature's values that some product carries, grouped by
     * feature, for picking a univers' types.
     *
     * @return array<int, array{id_feature_value: int, feature: string, value: string, products: int}>
     */
    public function featureValues(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT fv.`id_feature_value`, fl.`name` AS feature, fvl.`value`,
                    (SELECT COUNT(*) FROM ' . $this->t('feature_product') . ' fp WHERE fp.`id_feature_value` = fv.`id_feature_value`) AS products
               FROM ' . $this->t('feature_value') . ' fv
               JOIN ' . $this->t('feature') . ' f ON f.`id_feature` = fv.`id_feature`
               JOIN ' . $this->t('feature_lang') . ' fl ON fl.`id_feature` = fv.`id_feature` AND fl.`id_lang` = ' . (int) $idLang . '
               JOIN ' . $this->t('feature_value_lang') . ' fvl ON fvl.`id_feature_value` = fv.`id_feature_value` AND fvl.`id_lang` = ' . (int) $idLang . '
              WHERE fv.`custom` = 0
             HAVING products > 0
              ORDER BY f.`position`, fl.`name`, fvl.`value`');

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array{id_product: int, source: string}> */
    public function products(int $id): array
    {
        $rows = $this->db->executeS('SELECT `id_product`, `source` FROM ' . $this->t('ts_universe_product')
            . ' WHERE `id_ts_universe` = ' . (int) $id);

        return is_array($rows) ? $rows : [];
    }

    /**
     * The active, visible products of a univers, for a page of its listing.
     *
     * @return int[]
     */
    public function productIds(int $id, string $orderBy, string $orderWay, int $offset, int $limit, int $idLang): array
    {
        $order = [
            'name' => 'pl.`name`',
            'date_add' => 'p.`date_add`',
            'position' => 'up.`created_at`',
        ][$orderBy] ?? 'up.`created_at`';
        $way = strtoupper($orderWay) === 'ASC' ? 'ASC' : 'DESC';

        $rows = $this->db->executeS(
            'SELECT p.`id_product`
               FROM ' . $this->t('ts_universe_product') . ' up
               JOIN ' . $this->t('product') . ' p
                    ON p.`id_product` = up.`id_product` AND p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
               LEFT JOIN ' . $this->t('product_lang') . ' pl
                    ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                   AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE up.`id_ts_universe` = ' . (int) $id . '
              ORDER BY ' . $order . ' ' . $way . ', p.`id_product` DESC
              LIMIT ' . max(0, $offset) . ', ' . max(1, $limit));

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_product'));
    }

    public function countProducts(int $id): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM ' . $this->t('ts_universe_product') . ' up
               JOIN ' . $this->t('product') . ' p
                    ON p.`id_product` = up.`id_product` AND p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
              WHERE up.`id_ts_universe` = ' . (int) $id);
    }

    public function addProduct(int $id, int $idProduct, string $source, int $employee): bool
    {
        return $this->db->insert('ts_universe_product', ['id_ts_universe' => $id, 'id_product' => $idProduct,
            'source' => pSQL($source), 'created_by_employee' => $employee, 'created_at' => date('Y-m-d H:i:s')],
            false, true, Db::INSERT_IGNORE);
    }

    /** A row the rule put in becomes a person's: the rule will never take it out. */
    public function makeManual(int $id, int $idProduct, int $employee): bool
    {
        return $this->db->update('ts_universe_product', ['source' => 'manual', 'created_by_employee' => $employee],
            '`id_ts_universe` = ' . (int) $id . ' AND `id_product` = ' . (int) $idProduct . ' AND `source` <> \'manual\'');
    }

    public function removeProduct(int $id, int $idProduct): bool
    {
        return $this->db->delete('ts_universe_product', '`id_ts_universe` = ' . (int) $id . ' AND `id_product` = ' . (int) $idProduct);
    }

    /**
     * A univers' products as the screen lists them: name, reference, whether
     * the shop shows it, how it came in. Newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function members(int $id, int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT up.`id_product`, up.`source`, up.`created_at`, p.`reference`, p.`active`, pl.`name`, i.`id_image`, pl.`link_rewrite`
               FROM ' . $this->t('ts_universe_product') . ' up
               LEFT JOIN ' . $this->t('product') . ' p ON p.`id_product` = up.`id_product`
               LEFT JOIN ' . $this->t('product_lang') . ' pl ON pl.`id_product` = up.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                    AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
               LEFT JOIN ' . $this->t('image_shop') . ' i ON i.`id_product` = up.`id_product` AND i.`cover` = 1
                    AND i.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE up.`id_ts_universe` = ' . (int) $id . '
              ORDER BY up.`created_at` DESC, up.`id_product` DESC');

        return is_array($rows) ? $rows : [];
    }

    /**
     * Products to add: by id, by reference, or by words of the name. The ones
     * already in the univers are left out. Twenty at most.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchProducts(int $id, string $query, int $idLang, int $limit = 20): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $like = '\'%' . pSQL(addcslashes($query, '%_\\')) . '%\'';
        $where = ctype_digit($query)
            ? '(p.`id_product` = ' . (int) $query . ' OR p.`reference` LIKE ' . $like . ')'
            : '(pl.`name` LIKE ' . $like . ' OR p.`reference` LIKE ' . $like . ')';

        $rows = $this->db->executeS(
            'SELECT p.`id_product`, p.`reference`, p.`active`, pl.`name`
               FROM ' . $this->t('product') . ' p
               JOIN ' . $this->t('product_lang') . ' pl ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                    AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE ' . $where . '
                AND p.`id_product` NOT IN (SELECT `id_product` FROM ' . $this->t('ts_universe_product') . ' WHERE `id_ts_universe` = ' . (int) $id . ')
              ORDER BY p.`active` DESC, pl.`name` ASC
              LIMIT ' . (int) $limit);

        return is_array($rows) ? $rows : [];
    }

    public function productExists(int $idProduct): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM ' . $this->t('product') . ' WHERE `id_product` = ' . $idProduct) > 0;
    }

    /**
     * The Marketplace's categories, in tree order, for picking the ones a
     * univers admits (each admits its subtree).
     *
     * @return array<int, array{id_category: int, level_depth: int, name: string, active: int}>
     */
    public function categoryTree(int $idLang): array
    {
        $home = (int) \Configuration::get('PS_HOME_CATEGORY');
        $bounds = $this->db->getRow('SELECT `nleft`, `nright` FROM ' . $this->t('category') . ' WHERE `id_category` = ' . $home);

        if (!is_array($bounds)) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT c.`id_category`, c.`level_depth`, c.`active`, cl.`name`
               FROM ' . $this->t('category') . ' c
               JOIN ' . $this->t('category_lang') . ' cl ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . '
                    AND cl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              WHERE c.`nleft` >= ' . (int) $bounds['nleft'] . ' AND c.`nright` <= ' . (int) $bounds['nright'] . '
              ORDER BY c.`nleft`');

        return is_array($rows) ? $rows : [];
    }

    /** Where a new univers goes: after the last one. */
    public function nextPosition(): int
    {
        return (int) $this->db->getValue('SELECT COALESCE(MAX(`position`), 0) + 1 FROM ' . $this->t('ts_universe'));
    }

    public function setActive(int $id, bool $active): bool
    {
        return $this->db->update('ts_universe', ['active' => $active ? 1 : 0, 'updated_at' => date('Y-m-d H:i:s')],
            '`id_ts_universe` = ' . (int) $id);
    }

    /** Remove a univers and everything that belongs to it (a creation script's rollback). */
    public function purge(int $id): void
    {
        foreach (['ts_universe_product', 'ts_universe_exclusion', 'ts_universe_feature', 'ts_universe_category', 'ts_universe_place', 'ts_universe_lang', 'ts_universe'] as $table) {
            $this->db->delete($table, '`id_ts_universe` = ' . (int) $id);
        }
    }
}
