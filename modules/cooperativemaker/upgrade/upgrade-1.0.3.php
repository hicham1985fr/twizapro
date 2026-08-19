<?php
/**
 * 1.0.3 — clean up a cooperative's product list when a product is deleted.
 *
 * PrestaShop knows nothing about cooperative_product, so until now deleting a
 * product left its assignment row behind. That is not merely untidy: the home
 * page ranks cooperatives by how many rows they hold and shows the top six, so
 * orphans inflate a cooperative's rank and can float an empty one onto the
 * front page. Register actionProductDelete, and sweep whatever the missing
 * hook has already left behind.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_0_3($module)
{
    if (!$module->isRegisteredInHook('actionProductDelete')) {
        $module->registerHook('actionProductDelete');
    }

    Db::getInstance()->execute(
        'DELETE cp FROM `' . _DB_PREFIX_ . 'cooperative_product` cp
         LEFT JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = cp.`id_product`
         WHERE p.`id_product` IS NULL'
    );

    return true;
}
