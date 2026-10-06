<?php
/**
 * TWIZA Super Tags — types, tags, the categories that carry them, and the
 * history of every assignment.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\SuperTags\Infrastructure;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SuperTagRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /* ═══════════════════════════ types ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> id => type, with its names by language */
    public function types(): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'ts_stag_type` ORDER BY `position`, `id_ts_stag_type`') as $r) {
            $r['names'] = [];
            $out[(int) $r['id_ts_stag_type']] = $r;
        }

        foreach ((array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'ts_stag_type_lang`') as $r) {
            if (isset($out[(int) $r['id_ts_stag_type']])) {
                $out[(int) $r['id_ts_stag_type']]['names'][(int) $r['id_lang']] = (string) $r['name'];
            }
        }

        return $out;
    }

    /**
     * @param array{code: string, active: int, place_marketplace: int, place_header: int, place_chips: int} $data
     * @param array<int, string> $names id_lang => name
     */
    public function saveType(int $id, array $data, array $names): int
    {
        $now = date('Y-m-d H:i:s');
        $row = [
            'code' => pSQL($data['code']),
            'active' => (int) $data['active'],
            'place_marketplace' => (int) $data['place_marketplace'],
            'place_header' => (int) $data['place_header'],
            'place_chips' => (int) $data['place_chips'],
            'updated_at' => pSQL($now),
        ];

        if ($id > 0) {
            $this->db->update('ts_stag_type', $row, '`id_ts_stag_type` = ' . $id);
        } else {
            $row['created_at'] = pSQL($now);
            $row['position'] = (int) $this->db->getValue('SELECT IFNULL(MAX(`position`), -1) + 1 FROM `' . _DB_PREFIX_ . 'ts_stag_type`');

            if (!$this->db->insert('ts_stag_type', $row)) {
                return 0;
            }

            $id = (int) $this->db->Insert_ID();
        }

        foreach ($names as $idLang => $name) {
            $this->db->insert('ts_stag_type_lang', ['id_ts_stag_type' => $id, 'id_lang' => (int) $idLang, 'name' => pSQL($name)],
                false, true, Db::REPLACE);
        }

        return $id;
    }

    public function codeTaken(string $code, int $exceptId): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stag_type`
             WHERE `code` = \'' . pSQL($code) . '\' AND `id_ts_stag_type` <> ' . $exceptId) > 0;
    }

    /* ═══════════════════════════ tags ═══════════════════════════ */

    /** @return array<int, array<string, mixed>> id => tag, with its names and addresses by language */
    public function tags(): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'ts_stag` ORDER BY `id_ts_stag_type`, `position`, `id_ts_stag`') as $r) {
            $r['names'] = [];
            $r['rewrites'] = [];
            $out[(int) $r['id_ts_stag']] = $r;
        }

        foreach ((array) $this->db->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'ts_stag_lang`') as $r) {
            if (isset($out[(int) $r['id_ts_stag']])) {
                $out[(int) $r['id_ts_stag']]['names'][(int) $r['id_lang']] = (string) $r['name'];
                $out[(int) $r['id_ts_stag']]['rewrites'][(int) $r['id_lang']] = (string) $r['link_rewrite'];
            }
        }

        return $out;
    }

    /** @param array<int, string> $names id_lang => name */
    public function saveTag(int $id, int $idType, int $active, array $names): int
    {
        $now = date('Y-m-d H:i:s');
        $row = ['id_ts_stag_type' => $idType, 'active' => $active, 'updated_at' => pSQL($now)];

        if ($id > 0) {
            $this->db->update('ts_stag', $row, '`id_ts_stag` = ' . $id);
        } else {
            $row['created_at'] = pSQL($now);
            $row['position'] = (int) $this->db->getValue('SELECT IFNULL(MAX(`position`), -1) + 1 FROM `' . _DB_PREFIX_ . 'ts_stag`
                 WHERE `id_ts_stag_type` = ' . $idType);

            if (!$this->db->insert('ts_stag', $row)) {
                return 0;
            }

            $id = (int) $this->db->Insert_ID();
        }

        foreach ($names as $idLang => $name) {
            $rewrite = self::rewrite($name) ?: ('tag-' . $id);
            $existing = $this->db->getRow('SELECT `description`, `meta_title`, `meta_description` FROM `' . _DB_PREFIX_ . 'ts_stag_lang`
                 WHERE `id_ts_stag` = ' . $id . ' AND `id_lang` = ' . (int) $idLang);
            $this->db->insert('ts_stag_lang', [
                'id_ts_stag' => $id,
                'id_lang' => (int) $idLang,
                'name' => pSQL($name),
                'link_rewrite' => pSQL($rewrite),
                'description' => pSQL((string) ($existing['description'] ?? ''), true),
                'meta_title' => pSQL((string) ($existing['meta_title'] ?? '')),
                'meta_description' => pSQL((string) ($existing['meta_description'] ?? '')),
            ], false, true, Db::REPLACE);
        }

        return $id;
    }

    /**
     * A tag's address, as the shop builds a product's since 2026-10-05: a
     * Latin name with its accents folded (« Décoration » → decoration, never a
     * percent-encoded « d%C3%A9coration »), an Arabic name kept Arabic.
     */
    public static function rewrite(string $name): string
    {
        return (string) \Tools::str2url(preg_match('~\p{Arabic}~u', $name) === 1 ? $name : \Tools::replaceAccentedChars($name));
    }

    /* ═══════════════════════════ the tree ═══════════════════════════ */

    /** @return array<int, int> id_category => id_parent, every category */
    public function parents(): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT `id_category`, `id_parent` FROM `' . _DB_PREFIX_ . 'category`') as $r) {
            $out[(int) $r['id_category']] = (int) $r['id_parent'];
        }

        return $out;
    }

    /** @return array<int, int[]> id_category => [id tag] */
    public function assignments(): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT `id_category`, `id_ts_stag` FROM `' . _DB_PREFIX_ . 'ts_stag_category` ORDER BY `id_ts_stag`') as $r) {
            $out[(int) $r['id_category']][] = (int) $r['id_ts_stag'];
        }

        return $out;
    }

    public function assign(int $idTag, int $idCategory, int $idEmployee): bool
    {
        $ok = (bool) $this->db->insert('ts_stag_category', [
            'id_ts_stag' => $idTag, 'id_category' => $idCategory, 'assigned_by_employee' => $idEmployee,
            'assigned_at' => pSQL(date('Y-m-d H:i:s')),
        ], false, true, Db::INSERT_IGNORE);
        $this->log('assign', $idTag, $idCategory, '', $idEmployee);

        return $ok;
    }

    public function unassign(int $idTag, int $idCategory, string $reason, int $idEmployee): void
    {
        $this->db->delete('ts_stag_category', '`id_ts_stag` = ' . $idTag . ' AND `id_category` = ' . $idCategory);
        $this->log('unassign', $idTag, $idCategory, $reason, $idEmployee);
    }

    private function log(string $action, int $idTag, int $idCategory, string $reason, int $idEmployee): void
    {
        $this->db->insert('ts_stag_log', [
            'action' => pSQL($action), 'id_ts_stag' => $idTag, 'id_category' => $idCategory,
            'reason' => pSQL(substr($reason, 0, 64)), 'id_employee' => $idEmployee, 'created_at' => pSQL(date('Y-m-d H:i:s')),
        ]);
    }

    /**
     * The categories under « Marketplace » with their names and how many
     * active products have them as DEFAULT category, the tree order.
     *
     * @return array<int, array{id: int, parent: int, depth: int, name: string, active: int, products: int}>
     */
    public function tree(int $home, int $idLang): array
    {
        $b = $this->db->getRow('SELECT `nleft`, `nright`, `level_depth` FROM `' . _DB_PREFIX_ . 'category` WHERE `id_category` = ' . $home);

        if (!$b) {
            return [];
        }

        $rows = (array) $this->db->executeS('SELECT c.`id_category`, c.`id_parent`, c.`level_depth`, c.`active`, cl.`name`,
                (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'product` p WHERE p.`id_category_default` = c.`id_category` AND p.`active` = 1) AS products
              FROM `' . _DB_PREFIX_ . 'category` c
              JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . '
                   AND cl.`id_shop` = ' . (int) \Configuration::get('PS_SHOP_DEFAULT') . '
             WHERE c.`nleft` > ' . (int) $b['nleft'] . ' AND c.`nright` < ' . (int) $b['nright'] . '
             ORDER BY c.`nleft`');
        $out = [];

        foreach ($rows as $r) {
            $out[(int) $r['id_category']] = [
                'id' => (int) $r['id_category'], 'parent' => (int) $r['id_parent'],
                'depth' => (int) $r['level_depth'] - (int) $b['level_depth'] - 1,
                'name' => (string) $r['name'], 'active' => (int) $r['active'], 'products' => (int) $r['products'],
            ];
        }

        return $out;
    }
}
