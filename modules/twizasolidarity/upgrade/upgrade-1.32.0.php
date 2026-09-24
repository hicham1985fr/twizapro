<?php
/**
 * TWIZA Solidarity — 1.31.0 → 1.32.0 (sixteen tabs become three doors).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. `TS_SCHEMA_VERSION` STAYS AT 38.                    │
 * │                                                                        │
 * │  Not one table, column or row of business data is touched. This moves  │
 * │  `id_parent` on rows that already exist and adds three that hold no    │
 * │  data at all.                                                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY
 *
 * Sixteen tabs listed flat, in the order they happened to be built, is what
 * « I feel lost in my own project » looks like from the inside. The owner
 * said exactly that on 2026-09-24.
 *
 * And the list was never the truth: nobody uses sixteen. A cashier opens ONE
 * — the terminal, which since 2026-09-18 also opens the drawer, takes orders
 * and hands them over. A showroom manager opens five. The owner opens six.
 * The menu was the only place claiming otherwise.
 *
 * THE THREE GROUPS HAVE NO CONTROLLER, AND THAT IS THE CORE'S OWN PATTERN.
 * `AdminParentOrders`, `AdminParentCustomer` and the rest have no file on
 * disk either: a group tab is a row that holds children, and PrestaShop's
 * menu renders three levels — the group gets a collapse arrow, its children
 * sit under it.
 *
 * WHAT MOVES, AND WHAT IT COSTS
 *
 * Nothing about permissions changes: a tab is still the unit, each child
 * keeps its own row in `access`, and a profile granted the terminal still has
 * exactly the terminal. What a person had, they still have.
 *
 * Bookmarks keep working. A tab's URL is its controller name and its token,
 * neither of which this touches.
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
function upgrade_module_1_32_0($module): bool
{
    $moduleVersion = '1.32.0';
    $logger = new Logger();

    try {
        $journal = new InstallJournal();
        $tabs = new TabInstaller($module->name);

        /* `install()` creates what is missing and ADOPTS what is not: an
           existing tab has its `id_parent` re-pointed rather than being
           recreated, which is exactly the move this upgrade needs. The three
           groups are listed before their children in `tabs()`, so each child
           finds a parent that already exists. */
        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('twizasolidarity 1.32.0: the tab groups could not be installed.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.32.0: tab installation threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.32.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── VERIFIED, NOT ASSUMED ──
       An installer that returns true and leaves a child pointing at the old
       parent produces a menu that looks unchanged, which is the failure that
       would go unnoticed longest. Every group must exist, and every child
       must actually sit under the group the table names. */
    $groups = [
        TabInstaller::SHOWROOM_GROUP_CLASS,
        TabInstaller::PARTNERS_GROUP_CLASS,
        TabInstaller::SETUP_GROUP_CLASS,
    ];

    foreach ($groups as $group) {
        if ((int) Tab::getIdFromClassName($group) < 1) {
            $module->addUpgradeError('twizasolidarity 1.32.0: the group ' . $group . ' is absent after installation.');
            $logger->error('twizasolidarity 1.32.0: the group ' . $group . ' is absent after installation.');

            return false;
        }
    }

    $stranded = [];

    foreach (TabInstaller::tabs() as $definition) {
        if ($definition['parent'] === null) {
            continue;
        }

        $id = (int) Tab::getIdFromClassName($definition['class']);
        $expected = (int) Tab::getIdFromClassName($definition['parent']);

        if ($id < 1) {
            $stranded[] = $definition['class'] . ' (absent)';

            continue;
        }

        $tab = new Tab($id);

        if ((int) $tab->id_parent !== $expected) {
            $stranded[] = $definition['class'] . ' (still under ' . (int) $tab->id_parent . ')';
        }
    }

    if ($stranded !== []) {
        $module->addUpgradeError('twizasolidarity 1.32.0: tabs did not move: ' . implode(', ', $stranded));
        $logger->error('twizasolidarity 1.32.0: tabs did not move: ' . implode(', ', $stranded));

        return false;
    }

    $logger->info('twizasolidarity 1.32.0: the menu is three doors — المعرض, التعاونيات, الإعداد.'
        . ' No schema change, no permission change, no data touched.');

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
