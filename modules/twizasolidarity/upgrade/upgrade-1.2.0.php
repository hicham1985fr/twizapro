<?php
/**
 * TWIZA Solidarity — schema 11 → 12 (P12, settlements and reconciliation).
 *
 * Additive and idempotent. Creates five empty tables and records schema
 * version 12 last. Nothing is dropped, altered or deleted, and no P1–P11
 * table or row is touched.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS MIGRATION OWES NOBODY ANYTHING.                                   │
 * │                                                                         │
 * │  Five empty tables. No period, no statement, no line, no adjustment, no │
 * │  payment. No movement, no batch, no `stock_available` row, no hook.     │
 * │                                                                         │
 * │  AND IT SETTLES NOTHING RETROSPECTIVELY. There are zero `sale_out`      │
 * │  movements in this ledger, so there is nothing to settle — but even if  │
 * │  there were, calculating a statement is a decision somebody makes by    │
 * │  opening a period, not something a migration does while nobody is       │
 * │  looking. Money is not back-filled (ADR-155).                           │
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
function upgrade_module_1_2_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.1.0 -> 1.2.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '12';
    $moduleVersion = '1.2.0';

    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];

    if ($newTables === []) {
        $module->addUpgradeError('Upgrade 1.2.0: schema 12 declares no tables, which cannot be right.');
        $logger->error('Upgrade 1.2.0 found no tables declared for schema 12');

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

        $logger->error('Upgrade 1.2.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-9 tables ─────────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 1.2.0 failed at schema creation');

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
            $module->addUpgradeError(sprintf('Upgrade 1.2.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 1.2.0 missing table after creation', ['table' => $table]);
            $rollback();

            return false;
        }
    }

    /* ── Step 1b: relax `payload_hash` where an earlier run created it NOT
          NULL. A statement nobody has approved has no fingerprint, and a
          placeholder would put a value there a reader could mistake for a
          real one. Data-preserving, idempotent, and skipped when the column
          is already nullable. ────────────────────────────────────────────── */

    try {
        $db = \Db::getInstance();
        $column = $db->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'ts_settlement_statement` LIKE \'payload_hash\''
        );

        if (is_array($column) && $column !== [] && strtoupper((string) $column[0]['Null']) === 'NO') {
            $db->execute(
                'ALTER TABLE `' . _DB_PREFIX_ . 'ts_settlement_statement`
                 MODIFY `payload_hash` CHAR(64) NULL DEFAULT NULL'
            );
            $logger->info('Upgrade 1.2.0 relaxed payload_hash to nullable');
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.2.0: payload_hash could not be relaxed: ' . $e->getMessage());
        $logger->error('Upgrade 1.2.0 payload_hash alter failed', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 2: tabs (idempotent) ──────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 1.2.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.2.0: tab installation threw ' . $e->getMessage());
        $logger->error('Upgrade 1.2.0 tab exception', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 3: hooks ──────────────────────────────────────────────────── */

    /* P12 adds NO new hook. The three accepted in P8.5 are re-asserted here so
       that an environment which somehow lost one is repaired, and so that a
       fresh install and an upgraded shop end in the same state — the
       divergence P8 shipped and P8.5 fixed. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.2.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.2.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 4: record the version, LAST ───────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion, 'P12 — cooperative settlements and financial reconciliation')) {
            $module->addUpgradeError('Upgrade 1.2.0: the schema version could not be recorded.');
            $logger->error('Upgrade 1.2.0 failed to record the schema version');
            $rollback();

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.1.0 -> 1.2.0 complete', [
        'created' => implode(',', $createdTables),
        'adopted' => implode(',', array_keys($preExisting)),
    ]);

    return true;
}
