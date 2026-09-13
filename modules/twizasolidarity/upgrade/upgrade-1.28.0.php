<?php
/**
 * TWIZA Solidarity — 1.27.0 → 1.28.0 (the Z report gets its own door).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO SCHEMA CHANGE. `TS_SCHEMA_VERSION` STAYS AT 36.                    │
 * │                                                                        │
 * │  1.27.0 built the drawer and everything that goes into it. The report  │
 * │  reads those two tables and writes nothing, so it needs no column, no  │
 * │  index and no backfill — it needs a screen and a permission.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE TILL IS A SEPARATE TAB FROM THE COUNTER
 *
 * They are read by different people in different postures. `AdminTsPos` is
 * used standing up with a customer waiting; `AdminTsTill` is read sitting
 * down, afterwards, by somebody checking. A PrestaShop tab is also the unit
 * of permission, so this makes « may stand at the counter » and « may read
 * what the counter took » two separate grants — which is the ordinary shape
 * of a shop, and was not expressible while the report did not exist.
 *
 * AND WHY IT WRITES NOTHING
 *
 * A reconciliation surface that could adjust the thing it reconciles is not
 * one. Opening and closing a drawer stays where the money is.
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
function upgrade_module_1_28_0($module): bool
{
    $moduleVersion = '1.28.0';
    $logger = new Logger();

    try {
        $journal = new InstallJournal();
        $tabs = new TabInstaller($module->name);

        /* Idempotent: `install()` adopts every tab that already exists rather
           than duplicating it, so this adds one row and leaves fourteen sets
           of employee permissions untouched. */
        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('twizasolidarity 1.28.0: the till tab could not be installed.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.28.0: tab installation threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.28.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* Verified, not assumed: an installer that returns true and leaves no tab
       produces a module that claims a screen nobody can open. */
    if ((int) Tab::getIdFromClassName(TabInstaller::TILL_TAB_CLASS) < 1) {
        $module->addUpgradeError('twizasolidarity 1.28.0: the till tab is absent after installation.');
        $logger->error('twizasolidarity 1.28.0: the till tab is absent after installation.');

        return false;
    }

    /* ── WHAT THE FIRST REPORT WILL SHOW AS UNCOUNTED ──
       Logged so that whoever opens the screen already knows the number rather
       than discovering it. It is the cost of an advisory session (owner
       decision D-2) and the figure that decides whether it stays advisory. */
    $unattached = (int) Db::getInstance()->getValue(
        'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` o
           JOIN `' . _DB_PREFIX_ . 'ts_cart_context` c ON c.`id_cart` = o.`id_cart`
          WHERE c.`sales_channel` = \'pos_counter\'
            AND NOT EXISTS (
                SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_till_movement` m
                 WHERE m.`id_order` = o.`id_order`)'
    );

    $logger->info('twizasolidarity 1.28.0: till report tab installed; ' . $unattached
        . ' counter sale(s) will show as counted by no drawer.');

    /* The schema version is deliberately NOT touched. Nothing about the tables
       changed, and moving it would make the two numbers stop meaning what they
       say — the schema version is what the data looks like, not what release
       last ran. */
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
