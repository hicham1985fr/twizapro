<?php
/**
 * TWIZA Tags — the Types a collection holds, for its round chips (ADR-328 §6).
 *
 * Each Type (feature 7, the one the shelves and the « Type » filter read)
 * with how many ACTIVE, VISIBLE products of the collection carry it, and one
 * of them to show: the most recent that has a cover image. Read only; no
 * price.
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

final class CollectionTypesRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * @return array<int, array{id: int, name: string, products: int, id_product: int, id_image: int, link_rewrite: string}>
     *         most products first
     */
    public function typesIn(int $idCollection, int $idLang): array
    {
        $shop = (int) \Context::getContext()->shop->id;
        $rows = $this->db->executeS(
            'SELECT fp.`id_feature_value` AS `id`, fvl.`value` AS `name`, COUNT(DISTINCT p.`id_product`) AS `products`,
                    MAX(CASE WHEN i.`id_image` IS NOT NULL THEN p.`id_product` END) AS `id_product`
               FROM `' . _DB_PREFIX_ . 'category_product` cp
               JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = cp.`id_product` AND p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
               JOIN `' . _DB_PREFIX_ . 'feature_product` fp
                    ON fp.`id_product` = p.`id_product` AND fp.`id_feature` = ' . (int) ShelfMap::FEATURE_TYPE . '
               JOIN `' . _DB_PREFIX_ . 'feature_value_lang` fvl
                    ON fvl.`id_feature_value` = fp.`id_feature_value` AND fvl.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'image_shop` i
                    ON i.`id_product` = p.`id_product` AND i.`cover` = 1 AND i.`id_shop` = ' . $shop . '
              WHERE cp.`id_category` = ' . (int) $idCollection . '
              GROUP BY fp.`id_feature_value`, fvl.`value`
              ORDER BY `products` DESC, fvl.`value` ASC');

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $idProduct = (int) $row['id_product'];
            $image = $idProduct > 0 ? $this->db->getRow(
                'SELECT i.`id_image`, pl.`link_rewrite`
                   FROM `' . _DB_PREFIX_ . 'image_shop` i
                   JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                        ON pl.`id_product` = i.`id_product` AND pl.`id_lang` = ' . (int) $idLang . ' AND pl.`id_shop` = ' . $shop . '
                  WHERE i.`id_product` = ' . $idProduct . ' AND i.`cover` = 1 AND i.`id_shop` = ' . $shop) : false;

            $out[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'products' => (int) $row['products'],
                'id_product' => $idProduct,
                'id_image' => is_array($image) ? (int) $image['id_image'] : 0,
                'link_rewrite' => is_array($image) ? (string) $image['link_rewrite'] : '',
            ];
        }

        return $out;
    }

    /** The name the « Type » filter carries in this language — the facet's label. */
    public function typeLabel(int $idLang): string
    {
        return (string) $this->db->getValue(
            'SELECT `name` FROM `' . _DB_PREFIX_ . 'feature_lang`
              WHERE `id_feature` = ' . (int) ShelfMap::FEATURE_TYPE . ' AND `id_lang` = ' . (int) $idLang);
    }
}
