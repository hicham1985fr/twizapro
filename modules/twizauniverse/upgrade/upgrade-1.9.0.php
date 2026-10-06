<?php
/**
 * TWIZA Universe — 1.8.0 → 1.9.0 (the univers hand search words down).
 *
 * Registers on `actionTwizaKeywordSources`, which twizakeywords asks: this
 * module answers which univers exist and which products each holds. No table,
 * no row. IDEMPOTENT.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaUniverse $module
 */
function upgrade_module_1_9_0($module): bool
{
    if ($module->isRegisteredInHook('actionTwizaKeywordSources')) {
        return true;
    }

    if (!$module->registerHook('actionTwizaKeywordSources')) {
        $module->addUpgradeError('twizauniverse 1.9.0: could not register on actionTwizaKeywordSources.');

        return false;
    }

    return true;
}
