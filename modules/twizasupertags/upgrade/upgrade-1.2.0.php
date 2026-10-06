<?php
/**
 * TWIZA Super Tags — 1.1.0 → 1.2.0 (phase 3: a tag's page and the bar under
 * the header). Registers moduleRoutes and displayHeader. No table, no row.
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
function upgrade_module_1_2_0($module): bool
{
    foreach (TwizaSuperTags::HOOKS as $hook) {
        if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
            $module->addUpgradeError('twizasupertags 1.2.0: could not register on ' . $hook . '.');

            return false;
        }
    }

    return true;
}
