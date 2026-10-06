<?php
/**
 * TWIZA Super Tags — 1.2.0 → 1.3.0 (phase 4: the filter beside a tag's products). No new
 * hook, no table, no row: checks the hooks are still there.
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
function upgrade_module_1_3_0($module): bool
{
    foreach (TwizaSuperTags::HOOKS as $hook) {
        if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
            $module->addUpgradeError('twizasupertags 1.3.0: could not register on ' . $hook . '.');

            return false;
        }
    }

    return true;
}
