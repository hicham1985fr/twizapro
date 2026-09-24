<?php
/**
 * TWIZA Solidarity — 1.32.0 → 1.34.0 (order outcomes moves to the showroom).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. ONE ROW'S `id_parent`.                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * 1.32.0 put « الاستلامات » under المعرض, on the reasoning that receiving is
 * how goods enter a shelf and therefore belongs to the room they enter.
 * The owner moved it to الإعداد, which says something the tables do not:
 * in these showrooms taking delivery is an OFFICE act, not a counter one.
 *
 * The model disagrees and stays where it is — `ReceivingCommitService`
 * still creates the batch, still writes the movement, still belongs to
 * stock. What moved is where a person looks for it, and those are two
 * different questions. The second one is answered by whoever opens the
 * menu.
 *
 * It renders LAST in that group, not first. PrestaShop assigns `position`
 * by arrival, so a tab moved into a group lands at the end of it — the
 * declaration order in `tabs()` governs creation and nothing else. Said
 * here because the obvious assumption is the other one.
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
function upgrade_module_1_34_0($module): bool
{
    $moduleVersion = '1.34.0';
    $logger = new Logger();

    try {
        $journal = new InstallJournal();
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('twizasolidarity 1.34.0: the tabs could not be reinstalled.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.34.0: tab installation threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.34.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── VERIFIED, NOT ASSUMED ──
       `install()` adopts an existing tab and re-points its parent. If that
       ever stopped happening, this upgrade would return true and the screen
       would still be in the old group — a menu that looks unchanged. */
    $id = (int) Tab::getIdFromClassName(TabInstaller::RECEIVING_TAB_CLASS);
    $expected = (int) Tab::getIdFromClassName(TabInstaller::SETUP_GROUP_CLASS);

    if ($id < 1 || $expected < 1) {
        $module->addUpgradeError('twizasolidarity 1.34.0: the receiving tab or its new group is absent.');
        $logger->error('twizasolidarity 1.34.0: the receiving tab or its new group is absent.');

        return false;
    }

    $tab = new Tab($id);

    if ((int) $tab->id_parent !== $expected) {
        $module->addUpgradeError('twizasolidarity 1.34.0: the receiving tab did not move; it is still under '
            . (int) $tab->id_parent . '.');
        $logger->error('twizasolidarity 1.34.0: the receiving tab did not move.');

        return false;
    }

    $logger->info('twizasolidarity 1.34.0: « نتائج الطلبات » is in المعرض, where the owner looked for it.');

    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
