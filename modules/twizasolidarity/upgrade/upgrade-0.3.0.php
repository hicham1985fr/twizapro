<?php
/**
 * TWIZA Solidarity — upgrade 0.2.0 → 0.3.0  (schema 1 → 2).
 *
 * PrestaShop runs this automatically when it detects the version bump.
 *
 * Guarantees:
 *   - ADDITIVE ONLY. It creates tables. It never drops or alters one, never
 *     drops a column, and issues no destructive UPDATE or DELETE.
 *   - IDEMPOTENT. Every statement is CREATE TABLE IF NOT EXISTS, and the region
 *     seeder skips any region whose code already exists. Re-running changes
 *     nothing.
 *   - It does NOT recreate the technical registry (ts_schema_version) — the
 *     IF NOT EXISTS guard adopts the existing one.
 *   - Schema version 2 is recorded ONLY after every step has succeeded.
 *   - On failure before completion, it rolls back only the tables THIS upgrade
 *     created, leaving any structure it adopted untouched.
 *   - Every failure is logged and reported.
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\RegionSeeder;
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
function upgrade_module_0_3_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 0.2.0 -> 0.3.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '2';
    $moduleVersion = '0.3.0';

    /* Which of the v2 tables already exist? Those are adopted, not created, and
       must survive a rollback — they may hold data from an earlier attempt. */
    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];
    $preExisting = [];

    foreach ($newTables as $table) {
        if ($schemaInstaller->tableExists($table)) {
            $preExisting[$table] = true;
            $journal->recordAdopted(InstallJournal::KIND_TABLE, $table);
        }
    }

    $createdTables = [];

    /**
     * Undo only what THIS upgrade created.
     */
    $rollback = static function () use (&$createdTables, $schemaInstaller, $logger, $module) {
        foreach (array_reverse($createdTables) as $table) {
            $schemaInstaller->dropCreatedTable($table);
        }

        $logger->error('Upgrade 0.3.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-2 tables ─────────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 0.3.0 failed at schema creation');

        /* Record what appeared before undoing it. */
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
            $module->addUpgradeError(sprintf('Upgrade 0.3.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 0.3.0 missing table after creation', ['table' => $table]);
            $rollback();

            return false;
        }
    }

    /* ── Step 2: seed the 12 Moroccan regions ───────────────────────────── */

    try {
        $seeder = new RegionSeeder();
        $result = $seeder->seed();

        if ($seeder->getErrors() !== []) {
            foreach ($seeder->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 0.3.0 failed while seeding regions');
            $rollback();

            return false;
        }

        $logger->info('Regions seeded', [
            'created' => $result['created'],
            'already_present' => $result['skipped'],
        ]);
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 0.3.0: region seeding threw: ' . $e->getMessage());
        $logger->error('Upgrade 0.3.0 region seeding threw', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 3: install the two child tabs ─────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 0.3.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 0.3.0: tab installation threw: ' . $e->getMessage());
        $logger->error('Upgrade 0.3.0 tab installation threw', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 4: record schema 2 — ONLY now that every step has succeeded ── */

    if (!$versions->record($targetSchema, $moduleVersion, 'upgrade 0.2.0 -> 0.3.0')) {
        $module->addUpgradeError('Upgrade 0.3.0: the schema version could not be recorded.');
        $logger->error('Upgrade 0.3.0 could not record schema version');
        $rollback();

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 0.2.0 -> 0.3.0 completed', [
        'schema_version' => $targetSchema,
        'tables_created' => count($createdTables),
    ]);

    return true;
}
