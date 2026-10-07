<?php
/**
 * TWIZA Super Tags — 1.4.0 → 1.5.0 (the module carries its own styles on a theme that lacks them).
 * Registers displayWrapperTop and displayContentWrapperTop. No table, no row.
 * IDEMPOTENT.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaSuperTags $module
 */
function upgrade_module_1_5_0($module): bool
{
    foreach (TwizaSuperTags::HOOKS as $hook) {
        if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
            $module->addUpgradeError('twizasupertags 1.5.0: could not register on ' . $hook . '.');

            return false;
        }
    }

    return true;
}
