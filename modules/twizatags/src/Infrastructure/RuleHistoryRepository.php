<?php
/**
 * TWIZA Tags — the inheritance rules a collection once had, read as history.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ ONLY (ADR-328).                                                  │
 * │                                                                        │
 * │  ADR-323 let a rayon put its products in a main tag. ADR-328 retired   │
 * │  that: a collection is filled directly, and the links the rules had    │
 * │  written were kept. `ts_tag_rule` stays, in twizasolidarity's schema,  │
 * │  so the screen can say which rayons once fed a collection. Nothing     │
 * │  here writes a row, and nothing reads `ts_tag_inherited` or the        │
 * │  exceptions: they are history the screen does not need.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Infrastructure;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class RuleHistoryRepository
{
    public const TABLE_RULE = 'ts_tag_rule';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * Every category with its parent and name, for the path of a rule's source.
     *
     * @return array<int, array{id: int, parent: int, depth: int, name: string}>
     */
    public function tree(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT c.`id_category`, c.`id_parent`, c.`level_depth`, cl.`name`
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
                'depth' => (int) $row['level_depth'],
                'name' => (string) $row['name'],
            ];
        }

        return $tree;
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

    /**
     * Every rule one tag ever had, with who recorded and withdrew it. Empty
     * when the table is not there (a shop that never ran ADR-323).
     *
     * @return array<int, array<string, mixed>>
     */
    public function rulesOf(int $idTag): array
    {
        try {
            $rows = $this->db->executeS(
                'SELECT r.*,
                        CONCAT(ec.`firstname`, \' \', ec.`lastname`) AS `created_by_name`,
                        CONCAT(ew.`firstname`, \' \', ew.`lastname`) AS `withdrawn_by_name`
                   FROM `' . _DB_PREFIX_ . self::TABLE_RULE . '` r
                   LEFT JOIN `' . _DB_PREFIX_ . 'employee` ec ON ec.`id_employee` = r.`created_by_employee`
                   LEFT JOIN `' . _DB_PREFIX_ . 'employee` ew ON ew.`id_employee` = r.`withdrawn_by_employee`
                  WHERE r.`id_category_tag` = ' . (int) $idTag . '
                  ORDER BY r.`created_at` ASC', true, false);
        } catch (\Throwable $e) {
            return [];
        }

        return is_array($rows) ? $rows : [];
    }
}
