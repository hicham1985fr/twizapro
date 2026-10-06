<?php
/**
 * TWIZA Universe — 1.7.0 → 1.8.0 (the partners are asked, not read).
 *
 * Creates the hook `actionTwizaUniversePartners`. The partner module
 * (twizasolidarity 1.75.0) answers it with a PartnerProvider; until it does,
 * Partners::ready() is false and the membership run does not start — it
 * never reads a silence as « no partners ». No table, no row. IDEMPOTENT.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaUniverse $module
 */
function upgrade_module_1_8_0($module): bool
{
    if (!$module->installPartnersHook()) {
        $module->addUpgradeError('twizauniverse 1.8.0: the hook actionTwizaUniversePartners could not be created.');

        return false;
    }

    return true;
}
