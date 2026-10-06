<?php
/**
 * TWIZA Keywords — 1.0.0 → 1.1.0 (Arabic search: ʿayn and hamza).
 *
 * Installs override/classes/Search.php: the search page transliterated an
 * Arabic query twice and lost every ع and ء on the way, so « عسل » found
 * nothing and « زعفران » found the wrong products. The index already holds
 * the right form — no reindex. A fresh install gets the override from
 * Module::install(). IDEMPOTENT: an override already in place is kept.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaKeywords $module
 */
function upgrade_module_1_1_0($module): bool
{
    $installed = (string) @file_get_contents(_PS_OVERRIDE_DIR_ . 'classes/Search.php');

    if (strpos($installed, 'qxtwzaynxq') !== false) {
        return true;
    }

    try {
        if (!$module->addOverride('Search')) {
            $module->addUpgradeError('twizakeywords 1.1.0: the Search override could not be installed.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizakeywords 1.1.0: ' . $e->getMessage());

        return false;
    }

    return true;
}
