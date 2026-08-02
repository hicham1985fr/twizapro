<?php
/**
 * TWIZA Solidarity — schema 12 → 13 (P13, the reverse path).
 *
 * Additive and idempotent. Creates seven empty tables and records schema
 * version 13 last. Nothing is dropped, altered or deleted, and no P1–P12
 * table or row is touched.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS MIGRATION REVERSES NOTHING.                                       │
 * │                                                                         │
 * │  Seven empty tables. No cancellation case, no authorization, no return, │
 * │  no inspection, no reversal. No stock movement, no batch, no            │
 * │  `stock_available` row, no product, no hook.                            │
 * │                                                                         │
 * │  AND IT CANCELS NOTHING RETROSPECTIVELY. There are no orders in the     │
 * │  TWIZA workflow to reverse — but even if there were, deciding that an   │
 * │  order should be undone is something a person does with their name on   │
 * │  it, not something a migration does while nobody is looking (ADR-172).  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It also activates three ledger movement types that shipped as reserved
 * names in P5 — `customer_return_in`, `return_quarantine_in`,
 * `return_damaged_in`. That is a CODE change, not a data change: no movement
 * of any type is written here.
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
function upgrade_module_1_3_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.2.0 -> 1.3.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '13';
    $moduleVersion = '1.3.0';

    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];

    if ($newTables === []) {
        $module->addUpgradeError('Upgrade 1.3.0: schema 13 declares no tables, which cannot be right.');
        $logger->error('Upgrade 1.3.0 found no tables declared for schema 13');

        return false;
    }

    $preExisting = [];

    foreach ($newTables as $table) {
        if ($schemaInstaller->tableExists($table)) {
            /* Adopted, not created. The rollback must never drop it — an
               upgrade that deletes a table it did not make is worse than an
               upgrade that fails. */
            $preExisting[$table] = true;
            $journal->recordAdopted(InstallJournal::KIND_TABLE, $table);
        }
    }

    $createdTables = [];

    $rollback = static function () use (&$createdTables, $schemaInstaller, $logger, $module) {
        foreach (array_reverse($createdTables) as $table) {
            $schemaInstaller->dropCreatedTable($table);
        }

        $logger->error('Upgrade 1.3.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-13 tables ────────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 1.3.0 failed at schema creation');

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
       "No error was returned" and "the table is there" are different claims. */
    foreach ($newTables as $table) {
        if (!$schemaInstaller->tableExists($table)) {
            $module->addUpgradeError(sprintf('Upgrade 1.3.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 1.3.0 missing table after creation', ['table' => $table]);
            $rollback();

            return false;
        }
    }

    /* ── Step 2: tabs (idempotent) ──────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 1.3.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.3.0: tab installation threw ' . $e->getMessage());
        $logger->error('Upgrade 1.3.0 tab exception', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 3: hooks ──────────────────────────────────────────────────── */

    /* P13 adds NO new hook — least of all one on an order status. Reversing
       stock or money because a status string changed is exactly what ADR-183
       forbids: a status can be clicked back, and goods cannot. The three
       accepted in P8.5 are re-asserted so a shop that somehow lost one is
       repaired, and so that a fresh install and an upgraded shop end in the
       same state. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.3.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.3.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 4: record the version, LAST ───────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P13 — order cancellation, customer returns and financial reversal')) {
            $module->addUpgradeError('Upgrade 1.3.0: the schema version could not be recorded.');
            $logger->error('Upgrade 1.3.0 failed to record the schema version');
            $rollback();

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.2.0 -> 1.3.0 complete', [
        'created' => implode(',', $createdTables),
        'adopted' => implode(',', array_keys($preExisting)),
    ]);

    return true;
}
