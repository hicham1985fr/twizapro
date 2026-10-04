<?php
/**
 * TWIZA Tags — 1.2.0 → 1.3.0 (ADR-328 §6: a search refined by collection).
 *
 * Registers `productSearchProvider`: the search page narrows by collection
 * and counts its matches per collection. No row is written. IDEMPOTENT.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_3_0($module): bool
{
    if ($module->isRegisteredInHook('productSearchProvider')) {
        return true;
    }

    if (!$module->registerHook('productSearchProvider')) {
        $module->addUpgradeError('twizatags 1.3.0: productSearchProvider could not be registered.');

        return false;
    }

    return true;
}
