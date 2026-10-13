<?php
/**
 * TWIZA — the categories menu's tree (owner, 2026-10-13, header step 2).
 *
 * The trades of the shop: the ACTIVE children of the Marketplace root, in
 * the back office's own order, with their active children and
 * grandchildren. « Nos univers » and the « Familles commerciales » are left
 * out (owner's choice: the 12 trades only) — named by the id map, never by
 * a number written here, so another shop sets them in the « Pages &
 * catégories » tab.
 *
 * ONE query for the whole tree, kept in a file under var/cache until a
 * category changes (twizacontent clears it on every category hook) or a
 * day passes. Names and addresses are built per language.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizaCatMenu
{
    /** A day: the hooks clear it on any change; this is the safety net. */
    const TTL = 86400;

    /** Trade → sub-category → sub-sub-category: the menu's three levels. */
    const DEPTH = 3;

    /**
     * @param int[] $exclude top categories kept out of the menu
     *
     * @return array<int, array{id:int, name:string, url:string, children:array}>
     */
    public static function tree($idRoot, array $exclude, $idLang, $idShop)
    {
        $idRoot = (int) $idRoot;
        $exclude = array_values(array_filter(array_map('intval', $exclude)));
        sort($exclude);
        $file = self::file($idShop, $idLang, $idRoot . '-' . implode('.', $exclude));

        if (is_file($file) && filemtime($file) > time() - self::TTL) {
            $cached = json_decode((string) file_get_contents($file), true);

            if (is_array($cached)) {
                return $cached;
            }
        }

        $tree = self::build($idRoot, $exclude, (int) $idLang, (int) $idShop);

        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }

        @file_put_contents($file, json_encode($tree), LOCK_EX);

        return $tree;
    }

    /** Forget every cached tree (any shop, any language). */
    public static function clear()
    {
        foreach ((array) glob(_PS_CACHE_DIR_ . 'twizacontent/catmenu-*.json') as $f) {
            @unlink($f);
        }
    }

    private static function file($idShop, $idLang, $key)
    {
        return _PS_CACHE_DIR_ . 'twizacontent/catmenu-' . (int) $idShop . '-' . (int) $idLang . '-' . preg_replace('/[^0-9.\-]/', '', $key) . '.json';
    }

    private static function build($idRoot, array $exclude, $idLang, $idShop)
    {
        $root = new Category($idRoot);

        if (!Validate::isLoadedObject($root)) {
            return [];
        }

        $rows = Db::getInstance()->executeS('SELECT c.`id_category`, c.`id_parent`, c.`level_depth`, cl.`name`, cl.`link_rewrite`
              FROM `' . _DB_PREFIX_ . 'category` c
              JOIN `' . _DB_PREFIX_ . 'category_shop` cs ON cs.`id_category` = c.`id_category` AND cs.`id_shop` = ' . (int) $idShop . '
              JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . ' AND cl.`id_shop` = ' . (int) $idShop . '
             WHERE c.`active` = 1
               AND c.`nleft` > ' . (int) $root->nleft . ' AND c.`nright` < ' . (int) $root->nright . '
               AND c.`level_depth` <= ' . ((int) $root->level_depth + self::DEPTH) . '
             ORDER BY c.`level_depth`, cs.`position`, c.`id_category`');

        $link = Context::getContext()->link;
        $nodes = [];
        $children = [];

        foreach (is_array($rows) ? $rows : [] as $r) {
            $id = (int) $r['id_category'];
            $nodes[$id] = [
                'id' => $id,
                'name' => (string) $r['name'],
                'url' => $link->getCategoryLink($id, (string) $r['link_rewrite'], $idLang),
                'parent' => (int) $r['id_parent'],
            ];
            $children[(int) $r['id_parent']][] = $id;
        }

        /* An inactive category hides its whole branch: a child is only reached
           through a parent that made it into $nodes. */
        $walk = function ($parent) use (&$walk, &$nodes, $children) {
            $out = [];

            foreach ($children[$parent] ?? [] as $id) {
                $n = $nodes[$id];
                unset($n['parent']);
                $n['children'] = $walk($id);
                $out[] = $n;
            }

            return $out;
        };

        $tree = [];

        foreach ($children[$idRoot] ?? [] as $id) {
            if (in_array($id, $exclude, true)) {
                continue;
            }

            $n = $nodes[$id];
            unset($n['parent']);
            $n['children'] = $walk($id);
            $tree[] = $n;
        }

        return $tree;
    }
}
