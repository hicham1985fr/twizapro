<?php
/**
 * TWIZA Solidarity — 1.30.0 → 1.31.0 (the terminal gets its own door).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. `TS_SCHEMA_VERSION` STAYS AT 38.                    │
 * │                                                                        │
 * │  T1 and T2 are a SCREEN. Everything behind them — the shelf, the       │
 * │  prices, the drawer — is read through services that already exist and  │
 * │  tables that already hold the answers. A terminal that needed a table  │
 * │  before it could show a photograph would be a terminal built the wrong │
 * │  way round.                                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE TERMINAL IS A SEPARATE TAB FROM THE COUNTER
 *
 * They are the same sale seen by two people. `AdminTsPos` is how an
 * administrator looks at a counter — inside the back office, beside the till
 * report and the diagnostics. `AdminTsTerminal` IS the counter: full screen,
 * no menu, nothing to wander into.
 *
 * And a tab is the unit of permission, so a cashier's profile can be given
 * the terminal WITHOUT being given the back-office view of it — which is the
 * shape a shop actually has.
 *
 * WHAT IT DOES NOT DO YET: SELL.
 *
 * The tiles are inert and the basket pane says so. T3 and T4 make it sell;
 * until then the screen offers a link back to `AdminTsPos`, because a cashier
 * sent to a terminal that cannot ring a sale needs somewhere to go.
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
function upgrade_module_1_31_0($module): bool
{
    $moduleVersion = '1.31.0';
    $logger = new Logger();

    try {
        $journal = new InstallJournal();
        $tabs = new TabInstaller($module->name);

        /* Idempotent: `install()` adopts every tab that already exists rather
           than duplicating it. */
        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('twizasolidarity 1.31.0: the terminal tab could not be installed.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.31.0: tab installation threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.31.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* Verified, not assumed: an installer that returns true and leaves no tab
       produces a module that claims a screen nobody can open. */
    if ((int) Tab::getIdFromClassName(TabInstaller::TERMINAL_TAB_CLASS) < 1) {
        $module->addUpgradeError('twizasolidarity 1.31.0: the terminal tab is absent after installation.');
        $logger->error('twizasolidarity 1.31.0: the terminal tab is absent after installation.');

        return false;
    }

    $logger->info('twizasolidarity 1.31.0: the counter terminal is installed. It shows a shelf and'
        . ' does not sell yet — T3 (basket) and T4 (tender) follow.');

    /* The schema version is deliberately NOT touched. Nothing about the tables
       changed, and moving it would make the two numbers stop meaning what they
       say. */
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
