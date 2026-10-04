<?php
/**
 * TWIZA Tags — what ShelfSync reads: who is on a family, on which of
 * its shelves, and with which Type.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS READS `category_product`; IT NEVER WRITES IT.                    │
 * │                                                                        │
 * │  A shelf link is written and removed by PrestaShop's Product API, in   │
 * │  ShelfSyncService. Nothing here reads a price.                         │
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

final class ShelfRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * The categories that really are children of a family — to check the
     * map's ids against before acting on them.
     *
     * @return int[]
     */
    public function childrenOf(int $idFamily): array
    {
        $rows = $this->db->executeS(
            'SELECT `id_category` FROM `' . _DB_PREFIX_ . 'category`
              WHERE `id_parent` = ' . (int) $idFamily . ' ORDER BY `id_category`');

        return array_map(static function ($row) {
            return (int) $row['id_category'];
        }, is_array($rows) ? $rows : []);
    }

    /**
     * @param int[]      $categories
     * @param int[]|null $productIds null = every product
     *
     * @return array<int, array<int, bool>> product => [category => true]
     */
    public function links(array $categories, ?array $productIds = null): array
    {
        $categories = array_values(array_filter(array_map('intval', $categories)));

        if ($categories === [] || ($productIds !== null && $productIds === [])) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT cp.`id_product`, cp.`id_category` FROM `' . _DB_PREFIX_ . 'category_product` cp
              WHERE cp.`id_category` IN (' . implode(',', $categories) . ')' . $this->productClause('cp', $productIds));
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[(int) $row['id_product']][(int) $row['id_category']] = true;
        }

        return $out;
    }

    /**
     * Each product's Type, as entered in French — the value the map is
     * written in. A product with no Type is absent.
     *
     * @param int[] $productIds
     *
     * @return array<int, string>
     */
    public function types(array $productIds): array
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));

        if ($productIds === []) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT fp.`id_product`, fvl.`value`
               FROM `' . _DB_PREFIX_ . 'feature_product` fp
               JOIN `' . _DB_PREFIX_ . 'feature_value_lang` fvl
                    ON fvl.`id_feature_value` = fp.`id_feature_value` AND fvl.`id_lang` = ' . ShelfMap::TYPE_LANG . '
              WHERE fp.`id_feature` = ' . ShelfMap::FEATURE_TYPE . $this->productClause('fp', $productIds) . '
              ORDER BY fp.`id_product`, fp.`id_feature_value`');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) $row['id_product'];

            /* The first value, as the split scripts read it. No product carries
               two today; ordered, so the answer does not depend on the plan. */
            if (!isset($out[$id])) {
                $out[$id] = (string) $row['value'];
            }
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
