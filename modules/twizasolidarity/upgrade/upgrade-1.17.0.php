<?php
/**
 * TWIZA Solidarity — schema 26 → 27 (P17-D0, seller assignment attribution).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE EMPTY TABLE. NOT ONE HISTORICAL ORDER IS ASSIGNED A COOPERATIVE.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NOTHING IS BACKFILLED
 *
 * §27 forbids inferring a seller from a carrier, a status, a product, a sales
 * point, a warehouse or a note. Every one of those would be a guess wearing an
 * assignment's provenance fields — complete with an employee id that never
 * chose anything and an offer that was never consulted.
 *
 * The 602 existing orders stay unassigned. P17-D0 makes attribution truthful
 * from here forward; it does not invent a past.
 *
 * WHY THE PRESTASHOP TABLES ARE NOT TOUCHED
 *
 * No column is added to `orders`, `order_detail` or `order_history`, and no row
 * in any of them changes. The cooperative that owns a line lives beside the
 * line, never inside PrestaShop's own record of it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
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
function upgrade_module_1_17_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.17.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '27';
    $moduleVersion = '1.17.0';
    $table = _DB_PREFIX_ . 'ts_order_line_assignment';

    $definition =
        '`id_ts_order_line_assignment` INT UNSIGNED NOT NULL AUTO_INCREMENT,
         `id_order` INT UNSIGNED NOT NULL,
         `id_order_detail` INT UNSIGNED NOT NULL,
         `id_product` INT UNSIGNED NOT NULL,
         `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
         `id_ts_cooperative` INT UNSIGNED NOT NULL,
         `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,
         `purchase_price_snapshot` DECIMAL(20,6) NULL DEFAULT NULL,
         `currency_iso_snapshot` VARCHAR(3) NULL DEFAULT NULL,
         `supply_mode_snapshot` VARCHAR(32) NULL DEFAULT NULL,
         `assigned_quantity` INT UNSIGNED NOT NULL,
         `assignment_status` VARCHAR(24) NOT NULL,
         `eligibility_policy_version` VARCHAR(48) NOT NULL,
         `assignment_policy_version` VARCHAR(48) NOT NULL,
         `id_supersedes` INT UNSIGNED NULL DEFAULT NULL,
         `superseded_at` DATETIME NULL DEFAULT NULL,
         `superseded_by_actor_id` INT UNSIGNED NULL DEFAULT NULL,
         `created_by_actor_type` VARCHAR(16) NOT NULL DEFAULT \'employee\',
         `created_by_actor_id` INT UNSIGNED NOT NULL DEFAULT 0,
         `created_at` DATETIME NOT NULL,
         `updated_at` DATETIME NULL DEFAULT NULL,
         `active_line_key` INT UNSIGNED NULL DEFAULT NULL,
         `fingerprint` CHAR(40) NOT NULL,
         PRIMARY KEY (`id_ts_order_line_assignment`),
         UNIQUE KEY `uq_ts_assignment_active_line` (`active_line_key`),
         UNIQUE KEY `uq_ts_assignment_fingerprint` (`fingerprint`),
         KEY `idx_ts_assignment_line` (`id_order_detail`),
         KEY `idx_ts_assignment_order` (`id_order`),
         KEY `idx_ts_assignment_cooperative` (`id_ts_cooperative`, `assignment_status`),
         KEY `idx_ts_assignment_offer` (`id_ts_cooperative_product_offer`),
         KEY `idx_ts_assignment_supersedes` (`id_supersedes`)';

    try {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($exists) || $exists === []) {
            if (!$db->execute('CREATE TABLE IF NOT EXISTS `' . $table . '` (' . $definition
                . ') ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4')) {
                $module->addUpgradeError('Upgrade 1.17.0: ' . $table . ' could not be created.');

                return false;
            }

            $journal->recordCreated('table', $table);
            $logger->info('Upgrade 1.17.0: created ' . $table);
        } else {
            $journal->recordAdopted('table', $table);
            $logger->info('Upgrade 1.17.0: ' . $table . ' already present, left alone');
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.17.0: ' . $e->getMessage());

        return false;
    }

    /* The active-line index IS the one-assignment-per-line guarantee, and the
       only thing standing between two simultaneous employees and two live
       assignments. Verified rather than assumed. */
    foreach (['uq_ts_assignment_active_line', 'uq_ts_assignment_fingerprint'] as $index) {
        $found = (array) $db->executeS('SHOW INDEX FROM `' . $table
            . '` WHERE `Key_name` = \'' . pSQL($index) . '\'');

        if ($found === []) {
            $module->addUpgradeError('Upgrade 1.17.0: index ' . $index . ' is missing from '
                . $table . '. Without it assignment cannot be safe under concurrency.');

            return false;
        }
    }

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P17-D0 — order-line seller assignment; no historical order assigned')) {
            $module->addUpgradeError('Upgrade 1.17.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.17.0 complete — schema ' . $targetSchema
        . ', module ' . $moduleVersion . ', 0 historical orders assigned');

    return true;
}
