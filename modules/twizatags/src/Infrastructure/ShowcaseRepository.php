<?php
/**
 * TWIZA Tags — what the Marketplace showcase picks (ADR-329).
 *
 * Product IDS only, chosen by what visitors bought (order_detail quantities)
 * and by whether they have a photo to show; never a price — the showcase
 * hands the ids to PrestaShop's own product presenter, which formats prices
 * exactly as every card of the shop does. Active, visible products only.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Tags\Infrastructure;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ShowcaseRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * The most bought products with a cover photo — in one category's subtree,
     * or in the whole shop — most bought first, then newest.
     *
     * @param int[] $exclude
     *
     * @return int[]
     */
    public function bestSellers(int $limit, int $idCategory = 0, array $exclude = []): array
    {
        $shop = (int) \Context::getContext()->shop->id;
        $where = ['p.`active` = 1', 'p.`visibility` IN (\'both\', \'catalog\')'];

        if ($idCategory > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category_product` cp
                                  JOIN `' . _DB_PREFIX_ . 'category` c ON c.`id_category` = cp.`id_category`
                                  JOIN `' . _DB_PREFIX_ . 'category` r ON r.`id_category` = ' . (int) $idCategory . '
                                 WHERE cp.`id_product` = p.`id_product`
                                   AND c.`nleft` >= r.`nleft` AND c.`nright` <= r.`nright`)';
        }

        $exclude = array_values(array_filter(array_map('intval', $exclude)));

        if ($exclude !== []) {
            $where[] = 'p.`id_product` NOT IN (' . implode(',', $exclude) . ')';
        }

        $rows = $this->db->executeS(
            'SELECT p.`id_product`,
                    COALESCE((SELECT SUM(od.`product_quantity`) FROM `' . _DB_PREFIX_ . 'order_detail` od
                               WHERE od.`product_id` = p.`id_product`), 0) AS `sold`
               FROM `' . _DB_PREFIX_ . 'product` p
               JOIN `' . _DB_PREFIX_ . 'image_shop` i
                    ON i.`id_product` = p.`id_product` AND i.`cover` = 1 AND i.`id_shop` = ' . $shop . '
              WHERE ' . implode(' AND ', $where) . '
              ORDER BY `sold` DESC, p.`date_add` DESC
              LIMIT ' . max(1, $limit));

        return array_map('intval', array_column(is_array($rows) ? $rows : [], 'id_product'));
    }

    /**
     * How good a product's cover can look, from its ORIGINAL file: the short
     * side in pixels (capped at 1000) less a penalty for an extreme ratio.
     * PrestaShop pads every derived size to a square, so a 250-pixel or a
     * very tall original shows as a small picture lost in white. 0 when the
     * file is not there.
     */
    public function photoScore(int $idProduct): int
    {
        $cover = \Product::getCover($idProduct);
        $idImage = is_array($cover) ? (int) $cover['id_image'] : 0;

        if ($idImage < 1) {
            return 0;
        }

        $file = _PS_PROD_IMG_DIR_ . \Image::getImgFolderStatic($idImage) . $idImage . '.jpg';
        $size = is_file($file) ? @getimagesize($file) : false;

        if (!is_array($size) || $size[0] < 1 || $size[1] < 1) {
            return 0;
        }

        return (int) round(min(min($size[0], $size[1]), 1000) - abs(log($size[0] / $size[1])) * 300);
    }

    /**
     * The first $limit ids, in their order, whose cover scores at least $min.
     *
     * @param int[] $ids
     *
     * @return int[]
     */
    public function withGoodPhotos(array $ids, int $limit, int $min = 400): array
    {
        $out = [];

        foreach ($ids as $id) {
            if ($this->photoScore((int) $id) >= $min) {
                $out[] = (int) $id;
            }

            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * The id whose cover will look best, or 0.
     *
     * @param int[] $ids
     */
    public function bestPhoto(array $ids): int
    {
        $best = 0;
        $score = 0;

        foreach ($ids as $id) {
            $s = $this->photoScore((int) $id);

            if ($s > $score) {
                [$best, $score] = [(int) $id, $s];
            }
        }

        return $best;
    }

    /**
     * A product's cover: its image id and the link_rewrite its URL is built on.
     *
     * @return array{id_image: int, link_rewrite: string}|null
     */
    public function cover(int $idProduct, int $idLang): ?array
    {
        $shop = (int) \Context::getContext()->shop->id;
        $row = $this->db->getRow(
            'SELECT i.`id_image`, pl.`link_rewrite`
               FROM `' . _DB_PREFIX_ . 'image_shop` i
               JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                    ON pl.`id_product` = i.`id_product` AND pl.`id_lang` = ' . (int) $idLang . ' AND pl.`id_shop` = ' . $shop . '
              WHERE i.`id_product` = ' . (int) $idProduct . ' AND i.`cover` = 1 AND i.`id_shop` = ' . $shop);

        return is_array($row) ? ['id_image' => (int) $row['id_image'], 'link_rewrite' => (string) $row['link_rewrite']] : null;
    }

    /**
     * The active children of a branch that hold at least one active product,
     * with how many, most first.
     *
     * @return array<int, array{id: int, name: string, link_rewrite: string, products: int}>
     */
    public function branch(int $idParent, int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT c.`id_category` AS `id`, cl.`name`, cl.`link_rewrite`, COUNT(DISTINCT p.`id_product`) AS `products`
               FROM `' . _DB_PREFIX_ . 'category` c
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = ' . (int) $idLang . '
                   AND cl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
               JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_category` = c.`id_category`
               JOIN `' . _DB_PREFIX_ . 'product` p
                    ON p.`id_product` = cp.`id_product` AND p.`active` = 1 AND p.`visibility` IN (\'both\', \'catalog\')
              WHERE c.`id_parent` = ' . (int) $idParent . ' AND c.`active` = 1
              GROUP BY c.`id_category`, cl.`name`, cl.`link_rewrite`
              ORDER BY `products` DESC, c.`position` ASC');

        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $out[] = ['id' => (int) $row['id'], 'name' => (string) $row['name'],
                'link_rewrite' => (string) $row['link_rewrite'], 'products' => (int) $row['products']];
        }

        return $out;
    }
}
