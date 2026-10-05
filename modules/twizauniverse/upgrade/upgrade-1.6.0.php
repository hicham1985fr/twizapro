<?php
/**
 * TWIZA Universe — 1.5.0 → 1.6.0 (ADR-331 step 3b: the « Origine » filter
 * mirrors the univers).
 *
 * Adds ts_universe.id_feature_value — the « Origine » value a univers is shown
 * by in the shop's filter (the theme labels that filter « Univers »). Which
 * value each univers gets is set by bin/origin-v1.php. IDEMPOTENT.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaUniverse $module
 */
function upgrade_module_1_6_0($module): bool
{
    $db = Db::getInstance();
    $has = (int) $db->getValue('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = \'' . _DB_PREFIX_ . 'ts_universe\' AND COLUMN_NAME = \'id_feature_value\'');

    if ($has === 0 && !$db->execute('ALTER TABLE `' . _DB_PREFIX_ . 'ts_universe`
            ADD COLUMN `id_feature_value` INT UNSIGNED NULL DEFAULT NULL AFTER `hero_image`')) {
        $module->addUpgradeError('twizauniverse 1.6.0: ts_universe.id_feature_value could not be added.');

        return false;
    }

    return true;
}
