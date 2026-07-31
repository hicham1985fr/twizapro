<?php
/**
 * SQL install script for landingpagecod.
 *
 * Creates the ps_product_landing table with JSON columns for features/reviews.
 * id_product is both the primary key and a foreign-key reference (conceptual)
 * to ps_product. One row per product — no duplication.
 *
 * @author  Hicham Hamami - StationA
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

$sql = array();

$sql[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'product_landing` (
    `id_product`      INT(10) UNSIGNED NOT NULL,
    `enable_landing`  TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    `hide_tabs`       TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    `hide_related`    TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    `hide_category_products` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    `hide_chrome`     TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
    `features`        TEXT DEFAULT NULL,
    `reviews`         TEXT DEFAULT NULL,
    `qty_packs`       TEXT DEFAULT NULL,
    `date_add`        DATETIME NOT NULL,
    `date_upd`        DATETIME NOT NULL,
    PRIMARY KEY (`id_product`)
) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';
