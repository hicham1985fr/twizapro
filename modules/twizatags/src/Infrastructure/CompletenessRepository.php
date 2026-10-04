<?php
/**
 * TWIZA Tags — what the completeness panel and the suggestions read.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ ONLY, AND NEVER A PRICE.                                         │
 * │                                                                        │
 * │  For every ACTIVE product: its default category, its Type (feature 7, │
 * │  the one the shelves read) and the collections it is in. A product   │
 * │  on a shelf is in its collection: ADR-326 keeps the family link       │
 * │  beside the shelf link. A few hundred rows, read once per screen.     │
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

final class CompletenessRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * Every active product with its default category, its Type value (0 when
     * none) and its collections.
     *
     * @param int[] $collections the collection ids
     *
     * @return array<int, array{default: int, type: int, in: array<int, true>}>
     */
    public function facts(array $collections): array
    {
        $out = [];

        $rows = $this->db->executeS(
            'SELECT p.`id_product`, p.`id_category_default`,
                    (SELECT MIN(fp.`id_feature_value`) FROM `' . _DB_PREFIX_ . 'feature_product` fp
                      WHERE fp.`id_product` = p.`id_product` AND fp.`id_feature` = ' . (int) ShelfMap::FEATURE_TYPE . ') AS `type`
               FROM `' . _DB_PREFIX_ . 'product` p
              WHERE p.`active` = 1');

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_product']] = ['default' => (int) $row['id_category_default'],
                'type' => (int) $row['type'], 'in' => []];
        }

        $collections = array_values(array_filter(array_map('intval', $collections)));

        if ($out === [] || $collections === []) {
            return $out;
        }

        $links = $this->db->executeS(
            'SELECT cp.`id_product`, cp.`id_category` FROM `' . _DB_PREFIX_ . 'category_product` cp
              WHERE cp.`id_category` IN (' . implode(',', $collections) . ')');

        foreach (is_array($links) ? $links : [] as $link) {
            $idProduct = (int) $link['id_product'];

            if (isset($out[$idProduct])) {
                $out[$idProduct]['in'][(int) $link['id_category']] = true;
            }
        }

        return $out;
    }

    /**
     * Names for the panel: products, Type values and categories.
     *
     * @param int[] $productIds
     * @param int[] $typeValues
     * @param int[] $categories
     *
     * @return array{products: array<int, string>, types: array<int, string>, categories: array<int, string>}
     */
    public function names(array $productIds, array $typeValues, array $categories, int $idLang): array
    {
        $out = ['products' => [], 'types' => [], 'categories' => []];
        $shop = (int) \Context::getContext()->shop->id;
        $list = static function (array $ids): string {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

            return $ids === [] ? '0' : implode(',', $ids);
        };

        foreach ((array) $this->db->executeS('SELECT `id_product`, `name` FROM `' . _DB_PREFIX_ . 'product_lang`
             WHERE `id_lang` = ' . (int) $idLang . ' AND `id_shop` = ' . $shop . ' AND `id_product` IN (' . $list($productIds) . ')') as $row) {
            $out['products'][(int) $row['id_product']] = (string) $row['name'];
        }

        foreach ((array) $this->db->executeS('SELECT `id_feature_value`, `value` FROM `' . _DB_PREFIX_ . 'feature_value_lang`
             WHERE `id_lang` = ' . (int) $idLang . ' AND `id_feature_value` IN (' . $list($typeValues) . ')') as $row) {
            $out['types'][(int) $row['id_feature_value']] = (string) $row['value'];
        }

        foreach ((array) $this->db->executeS('SELECT `id_category`, `name` FROM `' . _DB_PREFIX_ . 'category_lang`
             WHERE `id_lang` = ' . (int) $idLang . ' AND `id_shop` = ' . $shop . ' AND `id_category` IN (' . $list($categories) . ')') as $row) {
            $out['categories'][(int) $row['id_category']] = (string) $row['name'];
        }

        return $out;
    }

    /**
     * The Type values in use on active products, for the bulk filter.
     *
     * @return array<int, array{id: int, name: string, products: int}>
     */
    public function typeValues(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT fp.`id_feature_value` AS `id`, fvl.`value` AS `name`, COUNT(DISTINCT p.`id_product`) AS `products`
               FROM `' . _DB_PREFIX_ . 'feature_product` fp
               JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = fp.`id_product` AND p.`active` = 1
               JOIN `' . _DB_PREFIX_ . 'feature_value_lang` fvl
                    ON fvl.`id_feature_value` = fp.`id_feature_value` AND fvl.`id_lang` = ' . (int) $idLang . '
              WHERE fp.`id_feature` = ' . (int) ShelfMap::FEATURE_TYPE . '
              GROUP BY fp.`id_feature_value`, fvl.`value`
              ORDER BY fvl.`value` ASC');

        return is_array($rows) ? $rows : [];
    }

    /**
     * The product badges, for the bulk filter — read from twizabadges' tables
     * when that module is enabled; nothing otherwise.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function productBadges(int $idLang): array
    {
        if (!\Module::isEnabled('twizabadges')) {
            return [];
        }

        try {
            $rows = $this->db->executeS(
                'SELECT b.`id_ts_badge` AS `id`, bl.`name`
                   FROM `' . _DB_PREFIX_ . 'ts_badge` b
                   JOIN `' . _DB_PREFIX_ . 'ts_badge_lang` bl ON bl.`id_ts_badge` = b.`id_ts_badge` AND bl.`id_lang` = ' . (int) $idLang . '
                  WHERE b.`active` = 1 AND EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_badge_assignment` a
                                                   WHERE a.`id_ts_badge` = b.`id_ts_badge` AND a.`entity_type` = \'product\')
                  ORDER BY bl.`name` ASC', true, false);
        } catch (\Throwable $e) {
            return [];
        }

        return is_array($rows) ? $rows : [];
    }
}
