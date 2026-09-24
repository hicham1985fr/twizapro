<?php
/**
 * TWIZA Solidarity — 1.32.0 → 1.33.0 (order outcomes moves to the showroom).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. ONE ROW'S `id_parent`.                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * 1.32.0 put « نتائج الطلبات » under الإعداد on the reasoning that an
 * order-state MAP is configuration. The owner looked at the menu and said it
 * was in the wrong place, which settles it: the screen is read to find out
 * what became of orders, and that is the showroom's day, not its setup.
 *
 * It sits last in that group, after returns — the day runs sell, count,
 * shelf, receive, fulfil, take back, and then look at what happened.
 *
 * A menu is judged by the person using it and not by the person who built
 * the tables underneath, and one upgrade to move one row is the cheap half
 * of learning that.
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
function upgrade_module_1_33_0($module): bool
{
    $moduleVersion = '1.33.0';
    $logger = new Logger();

    try {
        $journal = new InstallJournal();
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('twizasolidarity 1.33.0: the tabs could not be reinstalled.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.33.0: tab installation threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.33.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── VERIFIED, NOT ASSUMED ──
       `install()` adopts an existing tab and re-points its parent. If that
       ever stopped happening, this upgrade would return true and the screen
       would still be in the old group — a menu that looks unchanged. */
    $id = (int) Tab::getIdFromClassName(TabInstaller::ORDER_OUTCOMES_TAB_CLASS);
    $expected = (int) Tab::getIdFromClassName(TabInstaller::SHOWROOM_GROUP_CLASS);

    if ($id < 1 || $expected < 1) {
        $module->addUpgradeError('twizasolidarity 1.33.0: the outcomes tab or its new group is absent.');
        $logger->error('twizasolidarity 1.33.0: the outcomes tab or its new group is absent.');

        return false;
    }

    $tab = new Tab($id);

    if ((int) $tab->id_parent !== $expected) {
        $module->addUpgradeError('twizasolidarity 1.33.0: the outcomes tab did not move; it is still under '
            . (int) $tab->id_parent . '.');
        $logger->error('twizasolidarity 1.33.0: the outcomes tab did not move.');

        return false;
    }

    $logger->info('twizasolidarity 1.33.0: « نتائج الطلبات » is in المعرض, where the owner looked for it.');

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
