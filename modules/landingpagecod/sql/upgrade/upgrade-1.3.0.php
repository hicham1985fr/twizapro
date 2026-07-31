<?php
/**
 * Upgrade 1.3.0: Add qty_packs column for quantity pack upsell feature.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_3_0($module)
{
    $db = Db::getInstance();

    // ADD COLUMN IF NOT EXISTS (safe to re-run)
    $cols = $db->executeS(
        'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'product_landing` LIKE \'qty_packs\''
    );

    if (empty($cols)) {
        if (!$db->execute(
            'ALTER TABLE `' . _DB_PREFIX_ . 'product_landing`
             ADD COLUMN `qty_packs` TEXT DEFAULT NULL AFTER `reviews`'
        )) {
            return false;
        }
    }

    return true;
}
