<?php
/**
 * TWIZA Universe — 1.1.0 → 1.2.0 (ADR-331 step 2b: the univers' pages).
 *
 * Registers `moduleRoutes` (/univers, /univers/{rewrite}) and
 * `actionDispatcher` (the old univers categories answer 301). Which category
 * goes where is set by bin/univers-redirects.php. IDEMPOTENT.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaUniverse $module
 */
function upgrade_module_1_2_0($module): bool
{
    foreach (TwizaUniverse::HOOKS as $hook) {
        if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
            $module->addUpgradeError('twizauniverse 1.2.0: ' . $hook . ' could not be registered.');

            return false;
        }
    }

    return true;
}
