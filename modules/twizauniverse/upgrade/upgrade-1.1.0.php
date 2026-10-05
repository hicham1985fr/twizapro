<?php
/**
 * TWIZA Universe — 1.0.0 → 1.1.0 (ADR-331 step 2: the univers).
 *
 * Five tables, created if they are not there. No row is written here: the
 * univers are created by bin/univers-v1.php, on the owner's decision.
 * IDEMPOTENT.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaUniverse $module
 */
function upgrade_module_1_1_0($module): bool
{
    if (!$module->installTables()) {
        $module->addUpgradeError('twizauniverse 1.1.0: ' . implode(' ', (array) $module->getErrors()));

        return false;
    }

    return true;
}
