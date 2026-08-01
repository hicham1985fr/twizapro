<?php
/**
 * TWIZA Solidarity — schema 6 → 7 (P8, cart and order context).
 *
 * Additive and idempotent. Creates the four context tables and records schema
 * version 7 last. Nothing is dropped, altered or deleted, and no P1–P7 table
 * or row is touched.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS MIGRATION MOVES NO STOCK AND RESERVES NOTHING.                    │
 * │                                                                         │
 * │  It creates four empty tables. It writes no movement, no batch, no      │
 * │  `stock_available` row, and registers no hook that could. A context is  │
 * │  not a reservation (ADR-102), so there is nothing here to back-fill:    │
 * │  every order that already exists was placed before this contract did.   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The rollback drops ONLY tables this run created. A table that already
 * existed is adopted and recorded as adopted, and a failure leaves it exactly
 * where it was — dropping something we did not create would destroy data on
 * the strength of a guess about how it got there.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\SchemaInstaller;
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
function upgrade_module_0_8_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 0.7.1 -> 0.8.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '7';
    $moduleVersion = '0.8.0';

    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];

    if ($newTables === []) {
        $module->addUpgradeError('Upgrade 0.8.0: schema 7 declares no tables, which cannot be right.');
        $logger->error('Upgrade 0.8.0 found no tables declared for schema 7');

        return false;
    }

    $preExisting = [];

    foreach ($newTables as $table) {
        if ($schemaInstaller->tableExists($table)) {
            /* Adopted, not created. The rollback must never drop it. */
            $preExisting[$table] = true;
            $journal->recordAdopted(InstallJournal::KIND_TABLE, $table);
        }
    }

    $createdTables = [];

    $rollback = static function () use (&$createdTables, $schemaInstaller, $logger, $module) {
        foreach (array_reverse($createdTables) as $table) {
            $schemaInstaller->dropCreatedTable($table);
        }

        $logger->error('Upgrade 0.8.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-7 tables ─────────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 0.8.0 failed at schema creation');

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

    /* Verify the END STATE rather than trusting that the statements ran.
       "No error was returned" and "the table is there" are different claims,
       and only the second one is the one we need. */
    foreach ($newTables as $table) {
        if (!$schemaInstaller->tableExists($table)) {
            $module->addUpgradeError(sprintf('Upgrade 0.8.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 0.8.0 missing table after creation', ['table' => $table]);
            $rollback();

            return false;
        }
    }

    /* ── Step 2: install the tabs ───────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 0.8.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 0.8.0: tab installation threw ' . $e->getMessage());
        $logger->error('Upgrade 0.8.0 tab exception', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 3: register the attachment hook ───────────────────────────── */

    /* `actionValidateOrder` is a CORE PrestaShop hook, fired from inside
       PaymentModule::validateOrder(). Registering it changes nothing about
       how orders are created; it only asks to be told when one is (ADR-107).

       registerHook() is idempotent, so a re-run is harmless. A failure here
       is NOT fatal: the tables are sound, and a module that is installed but
       not listening is a diagnosable state rather than a broken upgrade. */
    try {
        if (!$module->isRegisteredInHook('actionValidateOrder')) {
            if (!$module->registerHook('actionValidateOrder')) {
                $logger->error('Upgrade 0.8.0 could not register actionValidateOrder');
            }
        }
    } catch (\Throwable $e) {
        $logger->error('Upgrade 0.8.0 hook registration threw', ['message' => $e->getMessage()]);
    }

    /* ── Step 4: record the version, LAST ───────────────────────────────── */

    /* Last, and only after everything above proved sound. A version recorded
       early is a version that lies about a half-finished migration, and the
       next upgrade would skip the work believing it was done. */
    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion, 'P8 — cart context and quick-order integration contract')) {
            $module->addUpgradeError('Upgrade 0.8.0: the schema version could not be recorded.');
            $logger->error('Upgrade 0.8.0 failed to record the schema version');
            $rollback();

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 0.7.1 -> 0.8.0 complete', [
        'created' => implode(',', $createdTables),
        'adopted' => implode(',', array_keys($preExisting)),
    ]);

    return true;
}
