<?php
/**
 * TWIZA Universe — 1.6.0 → 1.7.0 (ADR-331 step 4: the pages of the regions
 * and cities).
 *
 * Creates ts_place_page, ts_place_page_lang, ts_place_card and
 * ts_place_card_lang (CREATE TABLE IF NOT EXISTS) and the screen
 * AdminTwizaPlacePage, with the geography screen's rights. The routes
 * /region/… and /ville/… come from the moduleRoutes hook, registered in 1.2.0.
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
function upgrade_module_1_7_0($module): bool
{
    if (!$module->installTables()) {
        $module->addUpgradeError('twizauniverse 1.7.0: the place-page tables could not be created.');

        return false;
    }

    if (!$module->installPlaceTab()) {
        $module->addUpgradeError('twizauniverse 1.7.0: the screen of the place pages could not be installed.');

        return false;
    }

    return true;
}
