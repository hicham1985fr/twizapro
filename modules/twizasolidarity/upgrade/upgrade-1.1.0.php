<?php
/**
 * TWIZA Solidarity — schema 10 → 11 (P11, replenishment and supply planning).
 *
 * Additive and idempotent. Creates six empty tables and records schema
 * version 11 last. Nothing is dropped, altered or deleted, and no P1–P10
 * table or row is touched.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS MIGRATION ORDERS NOTHING AND STOCKS NOTHING.                      │
 * │                                                                         │
 * │  Six empty tables. No policy, no need, no request, no shipment, no      │
 * │  batch, no movement, no `stock_available` row, no hook.                 │
 * │                                                                         │
 * │  IT INFERS NO POLICY EITHER. It would be easy to look at 69 products    │
 * │  and generate a reorder point for each — and every one of those numbers │
 * │  would be invented. A threshold is somebody's judgement about how much   │
 * │  of a thing a shop should keep, and nobody has made those judgements    │
 * │  yet (ADR-141).                                                         │
 * └────────────────────────────────────────────────────────────────────────┘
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
function upgrade_module_1_1_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.0.0 -> 1.1.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '11';
    $moduleVersion = '1.1.0';

    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];

    if ($newTables === []) {
        $module->addUpgradeError('Upgrade 1.1.0: schema 11 declares no tables, which cannot be right.');
        $logger->error('Upgrade 1.1.0 found no tables declared for schema 11');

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

        $logger->error('Upgrade 1.1.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-9 tables ─────────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 1.1.0 failed at schema creation');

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
            $module->addUpgradeError(sprintf('Upgrade 1.1.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 1.1.0 missing table after creation', ['table' => $table]);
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
            $logger->error('Upgrade 1.1.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.1.0: tab installation threw ' . $e->getMessage());
        $logger->error('Upgrade 1.1.0 tab exception', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 3: hooks ──────────────────────────────────────────────────── */

    /* P11 adds NO new hook. The three accepted in P8.5 are re-asserted here so
       that an environment which somehow lost one is repaired, and so that a
       fresh install and an upgraded shop end in the same state — the
       divergence P8 shipped and P8.5 fixed. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.1.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.1.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 4: record the version, LAST ───────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion, 'P11 — replenishment requests and stock supply planning')) {
            $module->addUpgradeError('Upgrade 1.1.0: the schema version could not be recorded.');
            $logger->error('Upgrade 1.1.0 failed to record the schema version');
            $rollback();

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.0.0 -> 1.1.0 complete', [
        'created' => implode(',', $createdTables),
        'adopted' => implode(',', array_keys($preExisting)),
    ]);

    return true;
}
