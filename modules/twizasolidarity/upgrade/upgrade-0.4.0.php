<?php
/**
 * TWIZA Solidarity — upgrade 0.3.0 → 0.4.0  (schema 2 → 3).
 *
 * Adds sales points, weekly opening hours and storage locations.
 *
 * Guarantees, identical in shape to the 0.3.0 migration:
 *   - ADDITIVE ONLY. It creates tables. No DROP, no TRUNCATE, no ALTER, no
 *     destructive UPDATE, and it modifies no P2 record.
 *   - IDEMPOTENT. Every statement is CREATE TABLE IF NOT EXISTS; the tab
 *     installer adopts by class_name; the version record is idempotent.
 *   - Schema version 3 is recorded ONLY after every step has succeeded.
 *   - On failure it rolls back only the tables THIS attempt created; a table it
 *     adopted is never dropped.
 *   - Every failure is logged and surfaced as a module error.
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\SchemaInstaller;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 *
 * @return bool
 */
function upgrade_module_0_4_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 0.3.0 -> 0.4.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '3';
    $moduleVersion = '0.4.0';

    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];
    $preExisting = [];

    foreach ($newTables as $table) {
        if ($schemaInstaller->tableExists($table)) {
            $preExisting[$table] = true;
            $journal->recordAdopted(InstallJournal::KIND_TABLE, $table);
        }
    }

    $createdTables = [];

    $rollback = static function () use (&$createdTables, $schemaInstaller, $logger, $module) {
        foreach (array_reverse($createdTables) as $table) {
            $schemaInstaller->dropCreatedTable($table);
        }

        $logger->error('Upgrade 0.4.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-3 tables ─────────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 0.4.0 failed at schema creation');

        foreach ($newTables as $table) {
            if (!isset($preExisting[$table]) && $schemaInstaller->tableExists($table)) {
                $createdTables[] = $table;
            }
        }
        $rollback();

        return false;
    }

    foreach ($newTables as $table) {
        if (!isset($preExisting[$table]) && $schemaInstaller->tableExists($table)) {
            $createdTables[] = $table;
        }
    }

    /* Verify the end state rather than trusting the statements. */
    foreach ($newTables as $table) {
        if (!$schemaInstaller->tableExists($table)) {
            $module->addUpgradeError(sprintf('Upgrade 0.4.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 0.4.0 missing table after creation', ['table' => $table]);
            $rollback();

            return false;
        }
    }

    /* ── Step 2: install the sales-points child tab ─────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 0.4.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 0.4.0: tab installation threw: ' . $e->getMessage());
        $logger->error('Upgrade 0.4.0 tab installation threw', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 3: register the new configuration key ─────────────────────── */

    try {
        $installer = $module->getInstaller();

        if (!$installer->getConfigurationInstaller()->install($journal, $moduleVersion, $targetSchema)) {
            foreach ($installer->getConfigurationInstaller()->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 0.4.0 failed while writing configuration');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 0.4.0: configuration step threw: ' . $e->getMessage());
        $logger->error('Upgrade 0.4.0 configuration step threw', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 4: record schema 3 — ONLY now that every step succeeded ───── */

    if (!$versions->record($targetSchema, $moduleVersion, 'upgrade 0.3.0 -> 0.4.0')) {
        $module->addUpgradeError('Upgrade 0.4.0: the schema version could not be recorded.');
        $logger->error('Upgrade 0.4.0 could not record schema version');
        $rollback();

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 0.3.0 -> 0.4.0 completed', [
        'schema_version' => $targetSchema,
        'tables_created' => count($createdTables),
    ]);

    return true;
}
