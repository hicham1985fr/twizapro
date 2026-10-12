<?php
/**
 * twizakeywords 1.2.0 (2026-10-12) — the suggestions under the search box
 * (controllers/front/suggest.php) and a typo budget in the Search override.
 *
 * The override gains findClosestWeightestWord(), so the installed copy is
 * replaced: removed, then added from this module. Nothing in the database.
 *
 * @license Proprietary
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_0($module): bool
{
    $installed = (string) @file_get_contents(_PS_OVERRIDE_DIR_ . 'classes/Search.php');

    if (strpos($installed, 'twizaTypoBudget') !== false) {
        return true;
    }

    try {
        $module->removeOverride('Search');

        if (!$module->addOverride('Search')) {
            $module->addUpgradeError('twizakeywords 1.2.0: the Search override could not be reinstalled.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizakeywords 1.2.0: ' . $e->getMessage());

        return false;
    }

    return true;
}
