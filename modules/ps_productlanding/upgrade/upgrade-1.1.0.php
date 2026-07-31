<?php
/**
 * Upgrade script: 1.0.0 → 1.1.0
 *
 * Adds the hide_category_products column to ps_product_landing.
 * This column controls whether "Products from the same category"
 * (rendered by ps_categoryproducts) is shown or hidden per product.
 *
 * @author  Hicham Hamami - StationA
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_1_0($module)
{
    $sql = 'ALTER TABLE `' . _DB_PREFIX_ . 'product_landing`
            ADD COLUMN `hide_category_products` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0
            AFTER `hide_related`';

    return Db::getInstance()->execute($sql);
}
