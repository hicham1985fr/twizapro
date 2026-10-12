<?php
/**
 * TWIZA Templates — what the shop's core catalogue offers a template, and
 * what an existing product carries. PrestaShop's own tables only, read only.
 *
 * Collections are categories too (twizatags, ADR-328), but they are chosen
 * apart — through their provider, which keeps their manual order — so the
 * category list leaves them out, and leaves out a parent that holds nothing
 * but collections (their root).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Infrastructure;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CatalogueReader
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Every category under the home one, as a path, minus $collections and
     * any parent holding only collections.
     *
     * @param int[] $collections
     *
     * @return array<int, array{id: int, path: string, active: bool, depth: int}>
     */
    public function categories(int $idLang, array $collections = []): array
    {
        $home = (int) \Configuration::get('PS_HOME_CATEGORY');
        $idShop = (int) \Context::getContext()->shop->id;
        $rows = $this->db->executeS(
            'SELECT c.`id_category`, c.`id_parent`, c.`active`, c.`level_depth`, c.`nleft`, cl.`name`
               FROM `' . _DB_PREFIX_ . 'category` c
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON cl.`id_category` = c.`id_category`
                    AND cl.`id_lang` = ' . $idLang . ' AND cl.`id_shop` = ' . $idShop . '
              ORDER BY c.`nleft` ASC'
        ) ?: [];

        $byId = [];
        $children = [];

        foreach ($rows as $r) {
            $byId[(int) $r['id_category']] = $r;
            $children[(int) $r['id_parent']][] = (int) $r['id_category'];
        }

        $skip = array_fill_keys(array_map('intval', $collections), true);

        foreach ($collections as $c) {
            $parent = (int) ($byId[(int) $c]['id_parent'] ?? 0);

            if ($parent > 0 && $parent !== $home) {
                $kids = $children[$parent] ?? [];

                if ($kids !== [] && array_diff($kids, array_map('intval', $collections)) === []) {
                    $skip[$parent] = true;
                }
            }
        }

        $out = [];

        foreach ($rows as $r) {
            $id = (int) $r['id_category'];

            if ($id === $home || !$this->under($id, $home, $byId) || isset($skip[$id])) {
                continue;
            }

            $names = [];
            $cursor = $id;

            while (isset($byId[$cursor]) && $cursor !== $home) {
                array_unshift($names, (string) $byId[$cursor]['name']);
                $cursor = (int) $byId[$cursor]['id_parent'];
            }

            $out[$id] = [
                'id' => $id,
                'path' => implode(' › ', $names),
                'active' => (int) $r['active'] === 1,
                'depth' => count($names),
            ];
        }

        return $out;
    }

    /**
     * Every feature and its non-custom values.
     *
     * @return array<int, array{name: string, values: array<int, string>}>
     */
    public function features(int $idLang): array
    {
        $out = [];

        foreach ((array) $this->db->executeS(
            'SELECT f.`id_feature`, fl.`name` FROM `' . _DB_PREFIX_ . 'feature` f
               JOIN `' . _DB_PREFIX_ . 'feature_lang` fl ON fl.`id_feature` = f.`id_feature` AND fl.`id_lang` = ' . $idLang . '
              ORDER BY f.`position` ASC'
        ) as $f) {
            $out[(int) $f['id_feature']] = ['name' => (string) $f['name'], 'values' => []];
        }

        foreach ((array) $this->db->executeS(
            'SELECT fv.`id_feature`, fv.`id_feature_value`, vl.`value` FROM `' . _DB_PREFIX_ . 'feature_value` fv
               JOIN `' . _DB_PREFIX_ . 'feature_value_lang` vl ON vl.`id_feature_value` = fv.`id_feature_value` AND vl.`id_lang` = ' . $idLang . '
              WHERE fv.`custom` = 0
              ORDER BY vl.`value` ASC'
        ) as $v) {
            if (isset($out[(int) $v['id_feature']])) {
                $out[(int) $v['id_feature']]['values'][(int) $v['id_feature_value']] = (string) $v['value'];
            }
        }

        return $out;
    }

    /** @return array<int, string> id => name */
    public function taxes(): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT `id_tax_rules_group`, `name` FROM `' . _DB_PREFIX_ . 'tax_rules_group`
                WHERE `active` = 1 AND `deleted` = 0 ORDER BY `name` ASC') as $t) {
            $out[(int) $t['id_tax_rules_group']] = (string) $t['name'];
        }

        return $out;
    }

    /**
     * What a product carries that a template can hold — its categories, its
     * feature values (one per feature), its settings. Never its name, price,
     * photos or texts: those are the product's own.
     *
     * @return array<string, mixed>|null
     */
    public function product(int $idProduct, int $idLang): ?array
    {
        $idShop = (int) \Context::getContext()->shop->id;
        $p = $this->db->getRow('SELECT p.`id_product`, ps.`id_category_default`, ps.`id_tax_rules_group`, ps.`visibility`,
                    ps.`condition`, p.`weight`, pl.`name`
               FROM `' . _DB_PREFIX_ . 'product` p
               JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . '
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = p.`id_product`
                    AND pl.`id_lang` = ' . $idLang . ' AND pl.`id_shop` = ' . $idShop . '
              WHERE p.`id_product` = ' . $idProduct);

        if (!is_array($p) || $p === []) {
            return null;
        }

        $categories = array_map('intval', array_column((array) $this->db->executeS(
            'SELECT `id_category` FROM `' . _DB_PREFIX_ . 'category_product` WHERE `id_product` = ' . $idProduct . ' ORDER BY `id_category`'
        ), 'id_category'));

        $features = [];

        foreach ((array) $this->db->executeS('SELECT fp.`id_feature`, fp.`id_feature_value` FROM `' . _DB_PREFIX_ . 'feature_product` fp
                JOIN `' . _DB_PREFIX_ . 'feature_value` fv ON fv.`id_feature_value` = fp.`id_feature_value` AND fv.`custom` = 0
               WHERE fp.`id_product` = ' . $idProduct . ' ORDER BY fp.`id_feature_value`') as $f) {
            if (!isset($features[(int) $f['id_feature']])) {
                $features[(int) $f['id_feature']] = (int) $f['id_feature_value'];
            }
        }

        return [
            'name' => (string) $p['name'],
            'categories' => $categories,
            'default_category' => (int) $p['id_category_default'],
            'features' => $features,
            'tax' => (int) $p['id_tax_rules_group'],
            'visibility' => (string) $p['visibility'],
            'condition' => (string) $p['condition'],
            'weight' => (float) $p['weight'],
        ];
    }

    /** @param array<int, array<string, mixed>> $byId */
    private function under(int $id, int $home, array $byId): bool
    {
        $guard = 0;

        while (isset($byId[$id]) && $guard++ < 40) {
            $parent = (int) $byId[$id]['id_parent'];

            if ($parent === $home) {
                return true;
            }

            $id = $parent;
        }

        return false;
    }
}
