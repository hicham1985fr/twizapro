<?php
/**
 * TWIZA Solidarity — schema 22 → 23 (SSP-2B, the vendor foundation).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE SPARSE TABLES. NO COLUMN IS ADDED TO `ts_cooperative`, AND NO   │
 * │  DEFAULT IS WRITTEN FOR ANYBODY.                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NOTHING IS SEEDED
 *
 * Every capability's marketplace default lives in code. Writing a row per
 * capability per cooperative would put ~20 rows of no information into the
 * table and make "what is the default?" a question you need a database to
 * answer. An empty table is the correct initial state and means exactly what
 * it looks like: every cooperative is on marketplace terms (ADR-230).
 *
 * The existing cooperative keeps every permission SSP-2, SSP-3B and SSP-5
 * gave it, because those permissions are the defaults — not rows.
 *
 * \@license Proprietary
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
function upgrade_module_1_13_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.13.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '23';
    $moduleVersion = '1.13.0';
    $cooperatives = _DB_PREFIX_ . 'ts_cooperative';

    /* ── Step 0: a capability belongs to a cooperative ──────────────────── */

    if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($cooperatives) . '\'')) {
        $module->addUpgradeError('Upgrade 1.13.0: ' . $cooperatives . ' is missing. '
            . 'A capability, a specialisation and a profile change all belong to a cooperative.');

        return false;
    }

    /* ── Step 1: the three tables, each only when absent ────────────────── */

    $tables = [
        'ts_cooperative_capability' =>
            '`id_ts_cooperative_capability` INT UNSIGNED NOT NULL AUTO_INCREMENT,
             `id_ts_cooperative` INT UNSIGNED NOT NULL,
             `capability` VARCHAR(64) NOT NULL,
             `override_state` VARCHAR(16) NOT NULL,
             `granted_by_employee` INT UNSIGNED NOT NULL,
             `reason` VARCHAR(255) NULL DEFAULT NULL,
             `created_at` DATETIME NOT NULL,
             `updated_at` DATETIME NOT NULL,
             PRIMARY KEY (`id_ts_cooperative_capability`),
             UNIQUE KEY `uq_ts_capability_pair` (`id_ts_cooperative`, `capability`),
             KEY `idx_ts_capability_cooperative` (`id_ts_cooperative`),
             KEY `idx_ts_capability_key` (`capability`)',

        'ts_cooperative_category' =>
            '`id_ts_cooperative_category` INT UNSIGNED NOT NULL AUTO_INCREMENT,
             `id_ts_cooperative` INT UNSIGNED NOT NULL,
             `id_category` INT UNSIGNED NOT NULL,
             `declared_by_customer` INT UNSIGNED NULL DEFAULT NULL,
             `declared_by_employee` INT UNSIGNED NULL DEFAULT NULL,
             `created_at` DATETIME NOT NULL,
             PRIMARY KEY (`id_ts_cooperative_category`),
             UNIQUE KEY `uq_ts_coop_category` (`id_ts_cooperative`, `id_category`),
             KEY `idx_ts_coop_category_cat` (`id_category`)',

        'ts_cooperative_profile_change' =>
            '`id_ts_cooperative_profile_change` INT UNSIGNED NOT NULL AUTO_INCREMENT,
             `id_ts_cooperative` INT UNSIGNED NOT NULL,
             `field` VARCHAR(48) NOT NULL,
             `current_value` VARCHAR(255) NULL DEFAULT NULL,
             `proposed_value` VARCHAR(255) NULL DEFAULT NULL,
             `status` VARCHAR(16) NOT NULL DEFAULT \'pending\',
             `requested_by_customer` INT UNSIGNED NOT NULL,
             `requested_at` DATETIME NOT NULL,
             `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
             `reviewed_at` DATETIME NULL DEFAULT NULL,
             `review_reason` VARCHAR(255) NULL DEFAULT NULL,
             `pending_key` CHAR(64)
                 GENERATED ALWAYS AS (
                     IF(`status` = \'pending\',
                        SHA2(CONCAT(`id_ts_cooperative`, \'|\', `field`), 256),
                        NULL)
                 ) STORED,
             `created_at` DATETIME NOT NULL,
             PRIMARY KEY (`id_ts_cooperative_profile_change`),
             UNIQUE KEY `uq_ts_profile_change_pending` (`pending_key`),
             KEY `idx_ts_profile_change_coop` (`id_ts_cooperative`, `status`),
             KEY `idx_ts_profile_change_status` (`status`)',
    ];

    foreach ($tables as $name => $definition) {
        $full = _DB_PREFIX_ . $name;

        try {
            $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'');

            if (!is_array($exists) || $exists === []) {
                if (!$db->execute('CREATE TABLE IF NOT EXISTS `' . $full . '` (' . $definition
                    . ') ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4')) {
                    $module->addUpgradeError('Upgrade 1.13.0: ' . $name . ' could not be created.');

                    return false;
                }
            }

            if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                $module->addUpgradeError('Upgrade 1.13.0: ' . $name . ' is missing after creation.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('Upgrade 1.13.0: creating ' . $name . ' threw ' . $e->getMessage());

            return false;
        }
    }

    /* ── Step 2: the guarantees are the DATABASE'S, so verify them ──────── */

    try {
        $guards = [
            'ts_cooperative_capability' => ['uq_ts_capability_pair' => 'one override per capability per cooperative'],
            'ts_cooperative_category' => ['uq_ts_coop_category' => 'one specialisation row per category'],
            'ts_cooperative_profile_change' => ['uq_ts_profile_change_pending' => 'one pending change per field'],
        ];

        foreach ($guards as $table => $indexes) {
            foreach ($indexes as $index => $rule) {
                $rows = $db->executeS('SHOW INDEX FROM `' . _DB_PREFIX_ . $table . '`
                    WHERE `Key_name` = \'' . pSQL($index) . '\'');

                if (!is_array($rows) || $rows === []) {
                    $module->addUpgradeError('Upgrade 1.13.0: the index enforcing "' . $rule . '" is missing.');

                    return false;
                }

                if ((int) $rows[0]['Non_unique'] !== 0) {
                    $module->addUpgradeError('Upgrade 1.13.0: the index enforcing "' . $rule
                        . '" exists but is not unique.');

                    return false;
                }
            }
        }

        $column = $db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'ts_cooperative_profile_change`
            LIKE \'pending_key\'');

        if (!is_array($column) || $column === []) {
            $module->addUpgradeError('Upgrade 1.13.0: the pending-change generated column is missing.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.13.0: verifying the guards threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 3: NO SEED, NO BACKFILL ───────────────────────────────────── */

    /* Deliberately empty. Every capability default lives in code; a row here
       means a DEVIATION, and on the day of the upgrade there are none. The
       existing cooperative keeps everything SSP-2/3B/5 gave it, because those
       permissions are defaults rather than rows. */

    /* ── Step 4: tabs (idempotent) ──────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.13.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 5: hooks — SSP-2B adds none ───────────────────────────────── */

    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder', 'displayCustomerAccount',
              'actionOrderStatusPostUpdate'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
                $logger->error('Upgrade 1.13.0 could not register a hook', ['hook' => $hook]);
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.13.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 6: record the version, LAST ───────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'SSP-2B — vendor profile, sparse capability overrides and category specialisation')) {
            $module->addUpgradeError('Upgrade 1.13.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.13.0 complete', ['schema' => $targetSchema]);

    return true;
}
