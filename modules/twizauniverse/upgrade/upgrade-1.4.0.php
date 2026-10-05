<?php
/**
 * TWIZA Universe — 1.3.0 → 1.4.0 (ADR-331 step 3: the membership engine).
 *
 * Creates ts_universe_exclusion, ts_universe_run and ts_universe_run_change
 * (CREATE TABLE IF NOT EXISTS). The automatic runs start OFF: they are
 * switched on when a person applies the first run. IDEMPOTENT.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaUniverse $module
 */
function upgrade_module_1_4_0($module): bool
{
    if (!$module->installTables()) {
        $module->addUpgradeError('twizauniverse 1.4.0: the membership tables could not be created.');

        return false;
    }

    if (Configuration::get('TS_UNIVERSE_AUTO') === false) {
        Configuration::updateValue('TS_UNIVERSE_AUTO', '0');
    }

    return true;
}
