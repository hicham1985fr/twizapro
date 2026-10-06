<?php
/**
 * TWIZA Super Tags — 1.0.0 → 1.1.0 (phase 2: the field in the category form).
 *
 * Registers the category-form hooks, the script hook and the deletion hook.
 * No table, no row. IDEMPOTENT.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaSuperTags $module
 */
function upgrade_module_1_1_0($module): bool
{
    foreach (TwizaSuperTags::HOOKS as $hook) {
        if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
            $module->addUpgradeError('twizasupertags 1.1.0: could not register on ' . $hook . '.');

            return false;
        }
    }

    return true;
}
