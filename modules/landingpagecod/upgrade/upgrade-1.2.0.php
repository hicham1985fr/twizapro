<?php
/**
 * Upgrade script: 1.1.0 → 1.2.0
 *
 * Adds the hide_chrome column to ps_product_landing.
 * This column controls whether the page header, navigation menus,
 * breadcrumb, and footer are removed per product (full landing-page mode).
 *
 * @author  Hicham Hamami - StationA
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_0($module)
{
    // Guard: skip if the column already exists (safe to re-run)
    $columns = Db::getInstance()->executeS(
        'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'product_landing` LIKE \'hide_chrome\''
    );

    if (!empty($columns)) {
        return true;
    }

    $sql = 'ALTER TABLE `' . _DB_PREFIX_ . 'product_landing`
            ADD COLUMN `hide_chrome` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0
            AFTER `hide_category_products`';

    return Db::getInstance()->execute($sql);
}
