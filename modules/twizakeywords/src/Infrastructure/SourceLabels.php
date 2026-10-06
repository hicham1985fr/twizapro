<?php
/**
 * TWIZA Keywords — what an employee calls a source: « Catégorie · Art du
 * Textile › Tapis », « Type · Hanbel », « Nom contient · argan », « Univers ·
 * Tapis de Boujaad ». A key nobody can read is a provenance nobody can check.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Infrastructure;

use Db;
use Twiza\Keywords\Domain\SourceType;
use Twiza\Keywords\Extension\KeywordSources;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SourceLabels
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * @param string[] $keys « type:id »
     *
     * @return array<string, array{kind: string, name: string}>
     */
    public function forKeys(array $keys, int $idLang): array
    {
        $byType = [];

        foreach ($keys as $key) {
            [$type, $id] = SourceType::split($key);
            $byType[$type][] = $id;
        }

        $out = [];

        foreach ($byType as $type => $ids) {
            $names = $this->names((string) $type, $ids, $idLang);

            foreach ($ids as $id) {
                $out[SourceType::key((string) $type, $id)] = ['kind' => (string) $type, 'name' => $names[$id] ?? ('#' . $id)];
            }
        }

        return $out;
    }

    /**
     * Every source of a kind an employee may choose, id => name.
     *
     * @return array<int, string>
     */
    public function choices(string $type, int $idLang): array
    {
        switch ($type) {
            case SourceType::CATEGORY:
                return $this->categories(null, $idLang);
            case SourceType::FEATURE_VALUE:
                return $this->featureValues(null, $idLang);
            case SourceType::NAME_TERM:
                return (new SourceRepository($this->db))->terms();
            default:
                return KeywordSources::sources($type, $idLang);
        }
    }

    /** @param int[] $ids @return array<int, string> */
    private function names(string $type, array $ids, int $idLang): array
    {
        switch ($type) {
            case SourceType::CATEGORY:
                return $this->categories($ids, $idLang);
            case SourceType::FEATURE_VALUE:
                return $this->featureValues($ids, $idLang);
            case SourceType::NAME_TERM:
                return array_intersect_key((new SourceRepository($this->db))->terms(), array_flip($ids));
            default:
                return array_intersect_key(KeywordSources::sources($type, $idLang), array_flip($ids));
        }
    }

    /**
     * Categories with their path from under the home category, so « Tapis »
     * under Art du Textile and « Tapis » under a collection read apart.
     *
     * @param int[]|null $ids
     *
     * @return array<int, string>
     */
    private function categories(?array $ids, int $idLang): array
    {
        $rows = (array) $this->db->executeS('SELECT c.`id_category`, c.`id_parent`, c.`level_depth`, c.`active`, cl.`name`
              FROM `' . _DB_PREFIX_ . 'category` c
              JOIN `' . _DB_PREFIX_ . 'category_lang` cl ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . $idLang . '
                   AND cl.`id_shop` = ' . (int) \Configuration::get('PS_SHOP_DEFAULT') . '
             WHERE c.`level_depth` >= 2
             ORDER BY c.`nleft`');
        $byId = [];

        foreach ($rows as $r) {
            $byId[(int) $r['id_category']] = $r;
        }

        $out = [];

        foreach ($byId as $id => $r) {
            if ($ids !== null && !in_array($id, $ids, true)) {
                continue;
            }

            $path = [(string) $r['name']];
            $parent = (int) $r['id_parent'];

            while (isset($byId[$parent])) {
                array_unshift($path, (string) $byId[$parent]['name']);
                $parent = (int) $byId[$parent]['id_parent'];
            }

            $out[$id] = implode(' › ', $path) . ((int) $r['active'] === 1 ? '' : ' (—)');
        }

        return $out;
    }

    /**
     * « Feature · value » — every value of every feature.
     *
     * @param int[]|null $ids
     *
     * @return array<int, string>
     */
    private function featureValues(?array $ids, int $idLang): array
    {
        $out = [];

        foreach ((array) $this->db->executeS('SELECT fv.`id_feature_value`, fl.`name` AS feature, vl.`value`
              FROM `' . _DB_PREFIX_ . 'feature_value` fv
              JOIN `' . _DB_PREFIX_ . 'feature_lang` fl ON fl.`id_feature` = fv.`id_feature` AND fl.`id_lang` = ' . $idLang . '
              JOIN `' . _DB_PREFIX_ . 'feature_value_lang` vl ON vl.`id_feature_value` = fv.`id_feature_value` AND vl.`id_lang` = ' . $idLang . '
             WHERE ' . ($ids !== null ? 'fv.`id_feature_value` IN (' . (implode(', ', array_map('intval', $ids)) ?: '0') . ')' : 'fv.`custom` = 0') . '
             ORDER BY fl.`name`, vl.`value`') as $r) {
            $out[(int) $r['id_feature_value']] = $r['feature'] . ' · ' . $r['value'];
        }

        return $out;
    }
}
