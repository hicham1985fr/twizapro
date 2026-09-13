<?php
/**
 * TWIZA Solidarity — schema 35 → 36 (the drawer, and what goes into it).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CREATES `ts_till_session` AND `ts_till_movement`.                     │
 * │                                                                        │
 * │  POS-CASH-1 measured the position this closes: nine counter sales      │
 * │  exist, every one of them carries a row in `order_payment` asserting   │
 * │  the full amount was received, and NOTHING in the module verified it.  │
 * │  The claim was made by an argument to `validateOrder()` and owned by   │
 * │  nobody.                                                               │
 * │                                                                        │
 * │  Owner decision D-1, 2026-09-13: TWIZA owns the claim.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IT BACKFILLS: NOTHING, AND THE NINE SALES STAY UNATTACHED.
 *
 * Inventing a session for them would date a drawer to a day nobody opened
 * one, count money nobody counted, and name an employee as responsible for a
 * float that never existed. The Z report is designed to say how many sales had
 * no session rather than to pretend none did — see `TillPolicy::
 * sessionIsMandatory()`, which is false, which is why those nine remain legal.
 *
 * WHAT IT CHANGES FOR EXISTING BEHAVIOUR: NOTHING YET.
 *
 * The tables are created and nothing writes to them in this migration. A sale
 * still completes exactly as before. The session is ADVISORY (owner decision
 * D-2), so the counter does not stop the first morning somebody forgets.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_27_0($module): bool
{
    $targetSchema = '36';
    $moduleVersion = '1.27.0';

    $db = Db::getInstance();
    $logger = new Logger();

    $sessions = _DB_PREFIX_ . 'ts_till_session';
    $movements = _DB_PREFIX_ . 'ts_till_movement';

    try {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($sessions) . '\'');

        if (!is_array($exists) || $exists === []) {
            /* ── ONE OPEN SESSION PER POINT, ENFORCED BY THE INDEX ──
               `open_point_key` is NULL on a closed session and carries the
               sales point id while open, under a UNIQUE index. So a second
               open drawer at one counter is refused by MySQL rather than by
               a check somebody can forget to call — the same shape
               `ts_sales_point_user.active_pair_key` uses for the same
               reason. */
            $created = $db->execute(
                'CREATE TABLE IF NOT EXISTS `' . $sessions . '` (
                  `id_ts_till_session` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `id_ts_sales_point` INT UNSIGNED NOT NULL,
                  `session_status` VARCHAR(16) NOT NULL DEFAULT \'open\',
                  `opening_float` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
                  `opened_by_employee` INT UNSIGNED NOT NULL,
                  `opened_at` DATETIME NOT NULL,
                  `counted_amount` DECIMAL(20,6) NULL DEFAULT NULL,
                  `expected_amount` DECIMAL(20,6) NULL DEFAULT NULL,
                  `difference` DECIMAL(20,6) NULL DEFAULT NULL,
                  `difference_reason` VARCHAR(255) NULL DEFAULT NULL,
                  `closed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
                  `closed_at` DATETIME NULL DEFAULT NULL,
                  `open_point_key` VARCHAR(32) NULL DEFAULT NULL,
                  `operation_key` VARCHAR(64) NOT NULL,
                  `created_at` DATETIME NOT NULL,
                  `updated_at` DATETIME NOT NULL,
                  PRIMARY KEY (`id_ts_till_session`),
                  UNIQUE KEY `uq_ts_till_open_point` (`open_point_key`),
                  UNIQUE KEY `uq_ts_till_operation` (`operation_key`),
                  KEY `idx_ts_till_point` (`id_ts_sales_point`),
                  KEY `idx_ts_till_status` (`session_status`),
                  KEY `idx_ts_till_opened` (`opened_at`)
                ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
            );

            if (!$created) {
                $module->addUpgradeError('twizasolidarity 1.27.0: ts_till_session could not be created.');

                return false;
            }
        }

        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($movements) . '\'');

        if (!is_array($exists) || $exists === []) {
            /* `tender_amount` and `change_amount` are NULLABLE: a sale rung
               before the screen asked for a tender has neither, and writing
               0.000000 would claim a customer handed over nothing and got
               nothing back. Absent and zero stay distinct here for the same
               reason they do on a production capacity. */
            $created = $db->execute(
                'CREATE TABLE IF NOT EXISTS `' . $movements . '` (
                  `id_ts_till_movement` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `id_ts_till_session` INT UNSIGNED NOT NULL,
                  `movement_type` VARCHAR(16) NOT NULL,
                  `amount` DECIMAL(20,6) NOT NULL,
                  `tender_amount` DECIMAL(20,6) NULL DEFAULT NULL,
                  `change_amount` DECIMAL(20,6) NULL DEFAULT NULL,
                  `payment_method` VARCHAR(32) NOT NULL DEFAULT \'cash\',
                  `id_order` INT UNSIGNED NULL DEFAULT NULL,
                  `recorded_by_employee` INT UNSIGNED NOT NULL,
                  `occurred_at` DATETIME NOT NULL,
                  `note` VARCHAR(255) NULL DEFAULT NULL,
                  `operation_key` VARCHAR(64) NOT NULL,
                  `created_at` DATETIME NOT NULL,
                  PRIMARY KEY (`id_ts_till_movement`),
                  UNIQUE KEY `uq_ts_till_movement_operation` (`operation_key`),
                  KEY `idx_ts_till_movement_session` (`id_ts_till_session`),
                  KEY `idx_ts_till_movement_order` (`id_order`),
                  KEY `idx_ts_till_movement_type` (`movement_type`)
                ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
            );

            if (!$created) {
                $module->addUpgradeError('twizasolidarity 1.27.0: ts_till_movement could not be created.');

                return false;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.27.0: ' . $e->getMessage());

        return false;
    }

    /* Verified, not assumed. */
    foreach ([$sessions, $movements] as $table) {
        $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($present) || $present === []) {
            $module->addUpgradeError('twizasolidarity 1.27.0: ' . $table . ' is absent after creation.');

            return false;
        }
    }

    /* ── WHAT THE REPORT WILL SHOW AS UNATTACHED ──
       Counted and logged, never backfilled. An operator opening the first Z
       report should already know the number rather than discover it. */
    $unattached = (int) $db->getValue(
        'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders` o
           JOIN `' . _DB_PREFIX_ . 'ts_cart_context` c ON c.`id_cart` = o.`id_cart`
          WHERE c.`sales_channel` = \'pos_counter\''
    );

    $logger->info('twizasolidarity 1.27.0: till tables created; ' . $unattached
        . ' counter sale(s) predate the drawer and stay unattached by design.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Till sessions and movements — TWIZA owns the money claim it was already making')) {
        $logger->error('twizasolidarity 1.27.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
