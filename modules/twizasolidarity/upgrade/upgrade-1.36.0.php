<?php
/**
 * TWIZA Solidarity — 1.35.0 → 1.36.0 (the badge screen gets a tab).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. SCHEMA STAYS AT 39.                                 │
 * │                                                                        │
 * │  1.35.0 created the four tables. This adds one Back Office tab and     │
 * │  nothing else: no column, no index, no row of data, and not one badge. │
 * │  What TWIZA says about its own catalogue is a decision somebody makes  │
 * │  on the screen, never a default a migration installs.                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `TabInstaller::install()` adopts a tab that already exists rather than
 * creating a second one, so this is safe to run twice — and the permission
 * rows an employee already holds survive it, which is the whole reason the
 * class names are treated as immutable.
 *
 * AND IT IS VERIFIED BY LOOKING. `install()` returning true and the tab being
 * absent is the failure this checks for: an upgrade that reports success
 * while the menu is unchanged is worse than one that fails loudly.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_36_0($module): bool
{
    $moduleVersion = '1.36.0';
    $logger = new Logger();

    try {
        $journal = new InstallJournal();
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }

            $logger->error('twizasolidarity 1.36.0: the tabs could not be reinstalled.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.36.0: tab installation threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.36.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $id = (int) Tab::getIdFromClassName(TabInstaller::BADGES_TAB_CLASS);
    $parent = (int) Tab::getIdFromClassName(TabInstaller::SETUP_GROUP_CLASS);

    if ($id < 1 || $parent < 1) {
        $module->addUpgradeError(
            'twizasolidarity 1.36.0: the badges tab or its group is absent after installation.');
        $logger->error('twizasolidarity 1.36.0: the badges tab or its group is absent.');

        return false;
    }

    $tab = new Tab($id);

    if ((int) $tab->id_parent !== $parent) {
        $module->addUpgradeError('twizasolidarity 1.36.0: the badges tab is not under الإعداد.');
        $logger->error('twizasolidarity 1.36.0: the badges tab has the wrong parent.');

        return false;
    }

    $logger->info('twizasolidarity 1.36.0: the badge screen has a tab. Its four permission'
        . ' rows split one job in two — `add` puts a badge on something, `edit` verifies'
        . ' what it claims — so a shop can grant assignment without granting publication.');

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
