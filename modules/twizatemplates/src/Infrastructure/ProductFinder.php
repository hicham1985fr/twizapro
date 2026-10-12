<?php
/**
 * TWIZA Templates — the products a bulk application may reach, found by a
 * category, a feature value, a name or reference, or « made from this
 * template ». PrestaShop's own tables and this module's, read only.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Infrastructure;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProductFinder
{
    public const LIMIT = 200;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * @param array{category: int, value: int, q: string, template: int} $filter
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int}
     */
    public function find(array $filter, int $idLang): array
    {
        $idShop = (int) \Context::getContext()->shop->id;
        $where = ['1'];
        $join = '';

        if ((int) $filter['category'] > 0) {
            $join .= ' JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_product` = p.`id_product` AND cp.`id_category` = ' . (int) $filter['category'];
        }

        if ((int) $filter['value'] > 0) {
            $join .= ' JOIN `' . _DB_PREFIX_ . 'feature_product` fp ON fp.`id_product` = p.`id_product` AND fp.`id_feature_value` = ' . (int) $filter['value'];
        }

        if ((int) $filter['template'] > 0) {
            $join .= ' JOIN `' . _DB_PREFIX_ . TemplateRepository::TABLE_PRODUCT . '` tp ON tp.`id_product` = p.`id_product`
                       AND tp.`id_ts_product_template` = ' . (int) $filter['template'];
        }

        $q = trim((string) $filter['q']);

        if ($q !== '') {
            $like = pSQL(str_replace(['%', '_'], ['\\%', '\\_'], $q));
            $where[] = '(pl.`name` LIKE \'%' . $like . '%\' OR p.`reference` LIKE \'%' . $like . '%\'' . (ctype_digit($q) ? ' OR p.`id_product` = ' . (int) $q : '') . ')';
        }

        $from = ' FROM `' . _DB_PREFIX_ . 'product` p
                  JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . '
                  JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . $idLang . ' AND pl.`id_shop` = ' . $idShop
                  . $join . ' WHERE ' . implode(' AND ', $where);

        $total = (int) $this->db->getValue('SELECT COUNT(DISTINCT p.`id_product`)' . $from);
        $rows = (array) $this->db->executeS('SELECT DISTINCT p.`id_product`, pl.`name`, p.`reference`, ps.`active`' . $from
            . ' ORDER BY p.`id_product` DESC LIMIT ' . self::LIMIT);

        return ['rows' => $rows, 'total' => $total];
    }
}
