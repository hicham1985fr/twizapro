<?php
/**
 * TWIZA Universe — 1.2.0 → 1.3.0 (ADR-331 step 2c: the univers screen).
 *
 * Adds the screen AdminTwizaUniverse beside the geography one, with the
 * geography screen's access rights. No table changes. IDEMPOTENT.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaUniverse $module
 */
function upgrade_module_1_3_0($module): bool
{
    if (!$module->installUniverseTab()) {
        $module->addUpgradeError('twizauniverse 1.3.0: the univers screen could not be installed.');

        return false;
    }

    return true;
}
