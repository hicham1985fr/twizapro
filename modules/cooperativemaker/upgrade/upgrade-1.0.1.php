<?php
/**
 * 1.0.1 — allow a product to be assigned to multiple cooperatives.
 *
 * The original schema put a UNIQUE KEY on cooperative_product.id_product, which
 * limited each product to a single cooperative. Drop it (replacing it with a
 * plain index) so the composite primary key (id_cooperative, id_product) is the
 * only uniqueness constraint, allowing the same product in several cooperatives.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_0_1($module)
{
    $table = _DB_PREFIX_ . 'cooperative_product';
    $db = Db::getInstance();

    $hasUnique = (bool) $db->getValue(
        'SHOW INDEX FROM `' . bqSQL($table) . '` WHERE Key_name = "uniq_product"'
    );
    if ($hasUnique) {
        $db->execute('ALTER TABLE `' . bqSQL($table) . '` DROP INDEX `uniq_product`');
    }

    $hasIndex = (bool) $db->getValue(
        'SHOW INDEX FROM `' . bqSQL($table) . '` WHERE Key_name = "idx_product"'
    );
    if (!$hasIndex) {
        $db->execute('ALTER TABLE `' . bqSQL($table) . '` ADD INDEX `idx_product` (`id_product`)');
    }

    return true;
}
