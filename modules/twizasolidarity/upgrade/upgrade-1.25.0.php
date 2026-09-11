<?php
/**
 * TWIZA Solidarity — 1.24.0 → 1.25.0 (a tab, and no table).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. `TS_SCHEMA_VERSION` STAYS AT 34.                    │
 * │                                                                        │
 * │  The counter needed no new table because it had no new facts to        │
 * │  record: a counter sale is an order, a reservation, a fulfilment and   │
 * │  a `sale_out` movement, and all four already existed with nothing      │
 * │  ever written into them on this channel.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THIS DOES
 *
 * Installs `AdminTsPos`. `TabInstaller::install()` adopts every tab that
 * already exists rather than duplicating it, so running this on an install
 * that has the other thirteen adds exactly one row and leaves thirteen sets of
 * employee permissions untouched.
 *
 * WHY THE TAB IS A SEPARATE PERMISSION
 *
 * Every other tab in this module records something that already happened. This
 * one makes it happen: pressing Sell moves stock out of a shelf in real time.
 * A separate PrestaShop tab means a cashier can be granted the counter without
 * being granted receiving, settlements or the ledger — which is the ordinary
 * shape of a shop, and was not expressible while the counter was a script.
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
function upgrade_module_1_25_0($module): bool
{
    $moduleVersion = '1.25.0';
    $logger = new Logger();

    try {
        $journal = new InstallJournal();
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('twizasolidarity 1.25.0: the counter tab could not be installed.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.25.0: tab installation threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.25.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* Verified, not assumed: an installer that returns true and leaves no tab
       produces a module that claims a screen nobody can open. */
    if ((int) Tab::getIdFromClassName(TabInstaller::POS_TAB_CLASS) < 1) {
        $module->addUpgradeError('twizasolidarity 1.25.0: the counter tab is absent after installation.');
        $logger->error('twizasolidarity 1.25.0: the counter tab is absent after installation.');

        return false;
    }

    /* The schema version is deliberately NOT touched. Nothing about the tables
       changed, and moving it would make the two numbers stop meaning what they
       say — the schema version is what the data looks like, not what release
       last ran. */
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
