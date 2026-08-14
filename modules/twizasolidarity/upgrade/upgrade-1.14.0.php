<?php
/**
 * TWIZA Solidarity — schema 23 → 24 (P17-B.2, the geography resolver).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO EMPTY TABLES AND SEVEN NULLABLE COLUMNS. NO PROVINCE, NO CITY, NO │
 * │  POSTCODE AND NO ALIAS IS SEEDED BY THIS MIGRATION.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NOTHING IS SEEDED
 *
 * §5 and §33 are explicit: national reference data must not be written from
 * memory. No authoritative Moroccan province/city/postcode dataset exists in
 * this repository — the search is recorded in `P17B2_GEOGRAPHY_RESOLVER.md` —
 * so this migration builds the place the data will live and stops there. A
 * seeded list that looked right would be indistinguishable from an accepted
 * one six months from now, and every address resolved through it would carry
 * that uncertainty silently (ADR-238).
 *
 * The twelve regions are untouched. They were accepted at P2, they are
 * referenced by the real cooperative, and this migration has no business
 * revisiting them.
 *
 * WHY THE OBSERVATION COLUMNS ARE NULLABLE
 *
 * §20: historical opportunity rows must not be rewritten. NULL in
 * `locality_source` means "observed before a resolver existed" — a fact about
 * the observation, recorded by saying nothing rather than by inventing a
 * value. On this installation there are zero opportunity rows, so nothing is
 * even at risk; the columns are nullable because the RULE is nullable, not
 * because the current count made it convenient.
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
function upgrade_module_1_14_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.14.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '24';
    $moduleVersion = '1.14.0';

    /* ── Step 0: an alias and a postcode both point INTO the region model ── */

    foreach (['ts_geo_region', 'ts_geo_province', 'ts_geo_city'] as $required) {
        $full = _DB_PREFIX_ . $required;

        if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
            $module->addUpgradeError('Upgrade 1.14.0: ' . $full . ' is missing. '
                . 'An alias and a postcode mapping are meaningless without the model they point at.');

            return false;
        }
    }

    /* ── Step 1: the two reference tables, each only when absent ─────────── */

    $tables = [
        'ts_geo_alias' =>
            '`id_ts_geo_alias` INT UNSIGNED NOT NULL AUTO_INCREMENT,
             `scope` VARCHAR(16) NOT NULL,
             `id_target` INT UNSIGNED NOT NULL,
             `alias_normalised` VARCHAR(128) NOT NULL,
             `alias_raw` VARCHAR(128) NOT NULL,
             `script` VARCHAR(8) NOT NULL DEFAULT \'latin\',
             `source` VARCHAR(32) NOT NULL,
             `created_at` DATETIME NOT NULL,
             PRIMARY KEY (`id_ts_geo_alias`),
             UNIQUE KEY `uq_ts_geo_alias_key` (`scope`, `alias_normalised`),
             KEY `idx_ts_geo_alias_target` (`scope`, `id_target`)',

        'ts_geo_postcode' =>
            '`id_ts_geo_postcode` INT UNSIGNED NOT NULL AUTO_INCREMENT,
             `postcode` VARCHAR(8) NOT NULL,
             `id_ts_geo_region` INT UNSIGNED NOT NULL,
             `id_ts_geo_province` INT UNSIGNED NULL DEFAULT NULL,
             `id_ts_geo_city` INT UNSIGNED NULL DEFAULT NULL,
             `is_ambiguous` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
             `source` VARCHAR(32) NOT NULL,
             `created_at` DATETIME NOT NULL,
             PRIMARY KEY (`id_ts_geo_postcode`),
             UNIQUE KEY `uq_ts_geo_postcode` (`postcode`),
             KEY `idx_ts_geo_postcode_region` (`id_ts_geo_region`),
             KEY `idx_ts_geo_postcode_city` (`id_ts_geo_city`)',
    ];

    foreach ($tables as $name => $definition) {
        $full = _DB_PREFIX_ . $name;

        try {
            $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'');

            if (!is_array($exists) || $exists === []) {
                if (!$db->execute('CREATE TABLE IF NOT EXISTS `' . $full . '` (' . $definition
                    . ') ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4')) {
                    $module->addUpgradeError('Upgrade 1.14.0: ' . $name . ' could not be created.');

                    return false;
                }
            }

            if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'')) {
                $module->addUpgradeError('Upgrade 1.14.0: ' . $name . ' is missing after creation.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('Upgrade 1.14.0: creating ' . $name . ' threw ' . $e->getMessage());

            return false;
        }
    }

    /* ── Step 2: additive, nullable observation columns ─────────────────── */

    $opportunity = _DB_PREFIX_ . 'ts_allocation_opportunity';

    if ($db->executeS('SHOW TABLES LIKE \'' . pSQL($opportunity) . '\'')) {
        $columns = [
            'customer_province_resolved' => 'INT UNSIGNED NULL DEFAULT NULL',
            'customer_city_resolved' => 'INT UNSIGNED NULL DEFAULT NULL',
            'customer_country_supported' => 'TINYINT(1) UNSIGNED NULL DEFAULT NULL',
            'locality_source' => 'VARCHAR(24) NULL DEFAULT NULL',
            'locality_reason' => 'VARCHAR(64) NULL DEFAULT NULL',
            'locality_ambiguous' => 'TINYINT(1) UNSIGNED NULL DEFAULT NULL',
            'locality_resolver_version' => 'VARCHAR(48) NULL DEFAULT NULL',
        ];

        foreach ($columns as $column => $definition) {
            try {
                $present = $db->executeS('SHOW COLUMNS FROM `' . $opportunity . '`
                    LIKE \'' . pSQL($column) . '\'');

                if (is_array($present) && $present !== []) {
                    continue;
                }

                if (!$db->execute('ALTER TABLE `' . $opportunity . '`
                    ADD COLUMN `' . $column . '` ' . $definition)) {
                    $module->addUpgradeError('Upgrade 1.14.0: column ' . $column . ' could not be added.');

                    return false;
                }
            } catch (\Throwable $e) {
                $module->addUpgradeError('Upgrade 1.14.0: adding ' . $column . ' threw ' . $e->getMessage());

                return false;
            }
        }
    }

    /* ── Step 3: the guarantees are the DATABASE'S, so verify them ──────── */

    try {
        $guards = [
            'ts_geo_alias' => ['uq_ts_geo_alias_key' => 'one alias maps to exactly one target'],
            'ts_geo_postcode' => ['uq_ts_geo_postcode' => 'one mapping per postcode'],
        ];

        foreach ($guards as $table => $indexes) {
            foreach ($indexes as $index => $rule) {
                $rows = $db->executeS('SHOW INDEX FROM `' . _DB_PREFIX_ . $table . '`
                    WHERE `Key_name` = \'' . pSQL($index) . '\'');

                if (!is_array($rows) || $rows === []) {
                    $module->addUpgradeError('Upgrade 1.14.0: the index enforcing "' . $rule . '" is missing.');

                    return false;
                }

                if ((int) $rows[0]['Non_unique'] !== 0) {
                    $module->addUpgradeError('Upgrade 1.14.0: the index enforcing "' . $rule
                        . '" exists but is not unique.');

                    return false;
                }
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.14.0: verifying the guards threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 4: NO SEED, NO BACKFILL ───────────────────────────────────── */

    /* Deliberately empty, and the emptiness is the decision.

       No province, no city, no postcode and no alias is written, because none
       exists in this repository to write (§33). No historical opportunity is
       rewritten, because observation records what was known WHEN it was
       recorded (§20, ADR-241). The twelve P2 regions are not revisited. */

    /* ── Step 5: tabs (idempotent) ──────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.14.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 6: hooks — P17-B.2 adds none ──────────────────────────────── */

    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder', 'displayCustomerAccount',
              'actionOrderStatusPostUpdate'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
                $logger->error('Upgrade 1.14.0 could not register a hook', ['hook' => $hook]);
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.14.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 7: record the version, LAST ───────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P17-B.2 — geography alias and postcode reference, and locality provenance on observations')) {
            $module->addUpgradeError('Upgrade 1.14.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.14.0 complete', ['schema' => $targetSchema]);

    return true;
}
