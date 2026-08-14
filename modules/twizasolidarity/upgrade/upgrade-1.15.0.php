<?php
/**
 * TWIZA Solidarity — schema 24 → 25 (P17-B.1, the order outcome log).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE EMPTY TABLE. NO ORDER IS READ, WRITTEN, BACKFILLED OR REWRITTEN   │
 * │  BY THIS MIGRATION.                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NOTHING IS BACKFILLED
 *
 * It would be easy, and wrong, to sweep the 602 existing orders through the
 * mapping here and call the result history. Eight of this store's 31 order
 * states are still awaiting an owner decision — including "Annulée - Raison
 * Valable", the single largest terminal bucket at 98 orders. A backfill run
 * now would stamp `p17b1-outcome-map-1.0.0` onto all of them, and the version
 * that gets stamped is the version later analysis trusts.
 *
 * So the table is created empty and stays empty until something explicitly
 * observes into it. Observation is a decision with a date; a migration is not
 * the place to take it.
 *
 * WHY THE PRESTASHOP TABLES ARE NOT TOUCHED
 *
 * §11: historical PrestaShop orders are not rewritten. This migration adds no
 * column to `orders`, `order_detail`, `order_state` or `order_history`, and
 * changes no row in any of them. TWIZA's reading of an order lives beside the
 * order, never inside it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param \Module $module
 *
 * @return bool
 */
function upgrade_module_1_15_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.15.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '25';
    $moduleVersion = '1.15.0';

    $table = _DB_PREFIX_ . 'ts_order_outcome';

    $definition =
        '`id_ts_order_outcome` INT UNSIGNED NOT NULL AUTO_INCREMENT,
         `scope` VARCHAR(16) NOT NULL DEFAULT \'order\',
         `id_order` INT UNSIGNED NOT NULL,
         `id_order_detail` INT UNSIGNED NULL DEFAULT NULL,
         `id_order_state` INT UNSIGNED NULL DEFAULT NULL,
         `id_order_history` INT UNSIGNED NULL DEFAULT NULL,
         `outcome` VARCHAR(48) NOT NULL,
         `attribution` VARCHAR(32) NOT NULL,
         `confidence` VARCHAR(24) NOT NULL,
         `provenance` VARCHAR(40) NOT NULL,
         `map_version` VARCHAR(48) NOT NULL,
         `id_seller` INT UNSIGNED NULL DEFAULT NULL,
         `seller_involved` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
         `observed_at` DATETIME NOT NULL,
         `recorded_at` DATETIME NOT NULL,
         `recorded_by_actor_type` VARCHAR(16) NOT NULL DEFAULT \'system\',
         `recorded_by_actor_id` INT UNSIGNED NOT NULL DEFAULT 0,
         `fingerprint` CHAR(40) NOT NULL,
         PRIMARY KEY (`id_ts_order_outcome`),
         UNIQUE KEY `uq_ts_order_outcome_fingerprint` (`fingerprint`),
         KEY `idx_ts_order_outcome_order` (`id_order`, `scope`),
         KEY `idx_ts_order_outcome_fact` (`outcome`, `confidence`),
         KEY `idx_ts_order_outcome_seller` (`id_seller`, `seller_involved`),
         KEY `idx_ts_order_outcome_observed` (`observed_at`)';

    try {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($exists) || $exists === []) {
            if (!$db->execute('CREATE TABLE IF NOT EXISTS `' . $table . '` (' . $definition
                . ') ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4')) {
                $module->addUpgradeError('Upgrade 1.15.0: ' . $table . ' could not be created.');

                return false;
            }

            $journal->recordCreated('table', $table);
            $logger->info('Upgrade 1.15.0: created ' . $table);
        } else {
            $journal->recordAdopted('table', $table);
            $logger->info('Upgrade 1.15.0: ' . $table . ' already present, left alone');
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.15.0: ' . $e->getMessage());

        return false;
    }

    /* The unique index is the whole idempotency guarantee. If an older
       installation somehow carries the table without it, re-observation would
       silently duplicate every fact, so this is verified rather than assumed. */
    $indexes = (array) $db->executeS('SHOW INDEX FROM `' . $table
        . '` WHERE `Key_name` = \'uq_ts_order_outcome_fingerprint\'');

    if ($indexes === []) {
        $module->addUpgradeError('Upgrade 1.15.0: the fingerprint uniqueness index is '
            . 'missing from ' . $table . '. Without it the outcome log cannot be idempotent.');

        return false;
    }

    /* The read-only mapping screen. TabInstaller adopts an existing tab rather
       than duplicating it, so this is safe to run again. */
    $tabs = new TabInstaller($module->name);

    if (!$tabs->install($journal)) {
        foreach ($tabs->getErrors() as $error) {
            $logger->error('Upgrade 1.15.0 tab installation: ' . $error);
        }

        /* A missing tab is a visibility failure, not a data failure. The log
           and its guarantees are already in place, so the upgrade is not
           failed over it — it is reported. */
        $logger->error('Upgrade 1.15.0: the order outcomes tab could not be installed');
    }

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P17-B.1 — the append-only order outcome log; no order read, none backfilled')) {
            $module->addUpgradeError('Upgrade 1.15.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.15.0 complete — schema ' . $targetSchema
        . ', module ' . $moduleVersion . ', 0 orders read and 0 rows seeded');

    return true;
}
