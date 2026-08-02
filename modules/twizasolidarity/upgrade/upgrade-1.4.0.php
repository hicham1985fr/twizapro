<?php
/**
 * TWIZA Solidarity — schema 13 → 14 (P14, stock coexistence).
 *
 * Additive and idempotent. Creates ONE empty table and records schema version
 * 14 last. Nothing is dropped, altered or deleted, and no P1–P13 table or row
 * is touched.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT DOES NOT TOUCH `stock_available`.                                   │
 * │                                                                         │
 * │  Not one row, not one column, not one quantity. P5 promised that        │
 * │  (ADR-061), P7A restated it (ADR-097), and P14 keeps it. The table it   │
 * │  creates records what the two systems SAID; it does not make either of  │
 * │  them say something else (ADR-186).                                     │
 * │                                                                         │
 * │  AND IT MEASURES NOTHING RETROSPECTIVELY. A snapshot is taken by an     │
 * │  operator asking for one, not by a migration running while nobody is    │
 * │  looking.                                                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It also seeds the coexistence mode at `observe` — the only implemented mode,
 * and the one that changes nothing. That is a Configuration key, not a data
 * change: no stock figure moves either way.
 *
 * \@license Proprietary
 */
declare(strict_types=1);

use Twiza\Solidarity\Domain\Coexistence\CoexistenceMode;
use Twiza\Solidarity\Domain\Coexistence\StockAvailableCoexistencePolicy;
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
function upgrade_module_1_4_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.4.0 -> 1.4.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '14';
    $moduleVersion = '1.4.0';

    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];

    if ($newTables === []) {
        $module->addUpgradeError('Upgrade 1.4.0: schema 14 declares no tables, which cannot be right.');
        $logger->error('Upgrade 1.4.0 found no tables declared for schema 14');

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

        $logger->error('Upgrade 1.4.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-14 table ────────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 1.4.0 failed at schema creation');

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
            $module->addUpgradeError(sprintf('Upgrade 1.4.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 1.4.0 missing table after creation', ['table' => $table]);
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
            $logger->error('Upgrade 1.4.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.4.0: tab installation threw ' . $e->getMessage());
        $logger->error('Upgrade 1.4.0 tab exception', ['message' => $e->getMessage()]);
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
                    $logger->error('Upgrade 1.4.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.4.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 4: record the version, LAST ───────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P14 — stock coexistence and divergence measurement')) {
            $module->addUpgradeError('Upgrade 1.4.0: the schema version could not be recorded.');
            $logger->error('Upgrade 1.4.0 failed to record the schema version');
            $rollback();

            return false;
        }
    }

    /* Seed the coexistence mode at `observe` — the only implemented mode, and
       the one that changes nothing. Only when it is absent: a shop that has
       already chosen must not be overwritten by an upgrade. */
    if (!\Configuration::hasKey(StockAvailableCoexistencePolicy::CONFIG_MODE)
        || \Configuration::get(StockAvailableCoexistencePolicy::CONFIG_MODE) === false
        || (string) \Configuration::get(StockAvailableCoexistencePolicy::CONFIG_MODE) === '') {
        \Configuration::updateValue(StockAvailableCoexistencePolicy::CONFIG_MODE,
            CoexistenceMode::default());
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.4.0 -> 1.4.0 complete', [
        'created' => implode(',', $createdTables),
        'adopted' => implode(',', array_keys($preExisting)),
    ]);

    return true;
}
