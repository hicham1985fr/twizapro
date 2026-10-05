<?php
/**
 * TWIZA Universe — 1.4.0 → 1.5.0 (ADR-331 step 3, owner's option 1: a univers
 * admits product types beside its categories).
 *
 * Creates ts_universe_feature (CREATE TABLE IF NOT EXISTS). Which types each
 * univers admits is set by bin/univers-types.php. IDEMPOTENT.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaUniverse $module
 */
function upgrade_module_1_5_0($module): bool
{
    if (!$module->installTables()) {
        $module->addUpgradeError('twizauniverse 1.5.0: ts_universe_feature could not be created.');

        return false;
    }

    return true;
}
