<?php
/**
 * TWIZA Solidarity — schema 14 → 15 (P15, governed publication).
 *
 * Additive and idempotent. Creates TWO empty tables and records schema version
 * 15 last. Nothing is dropped, altered or deleted, and no P1–P14 table or row
 * is touched.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT DOES NOT TOUCH `stock_available`, AND IT DOES NOT TURN THE WRITE    │
 * │  ON.                                                                    │
 * │                                                                         │
 * │  P15 makes writing possible under `advisory`. This migration leaves     │
 * │  every shop exactly where it was — on `observe`, where nothing is       │
 * │  written — because a shop that upgrades overnight must not wake up      │
 * │  publishing quantities nobody approved. Advisory is chosen by an        │
 * │  operator, on the screen, deliberately (ADR-190).                       │
 * │                                                                         │
 * │  The two tables it creates are empty. They record what a publication    │
 * │  PROPOSES and what it DID; a migration proposes nothing and does        │
 * │  nothing, and no plan is created here.                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It seeds two Configuration keys and no data: the coexistence mode, only if
 * absent, at `observe`; and the ceiling on how much one line may correct.
 * Neither moves a stock figure either way.
 *
 * \@license Proprietary
 */
declare(strict_types=1);

use Twiza\Solidarity\Domain\Coexistence\CoexistenceMode;
use Twiza\Solidarity\Domain\Coexistence\StockAvailableCoexistencePolicy;
use Twiza\Solidarity\Domain\Coexistence\StockPublicationPolicy;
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
function upgrade_module_1_5_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.5.0 -> 1.5.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '15';
    $moduleVersion = '1.5.0';

    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];

    if ($newTables === []) {
        $module->addUpgradeError('Upgrade 1.5.0: schema 15 declares no tables, which cannot be right.');
        $logger->error('Upgrade 1.5.0 found no tables declared for schema 14');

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

        $logger->error('Upgrade 1.5.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-15 tables ────────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 1.5.0 failed at schema creation');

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
            $module->addUpgradeError(sprintf('Upgrade 1.5.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 1.5.0 missing table after creation', ['table' => $table]);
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
            $logger->error('Upgrade 1.5.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.5.0: tab installation threw ' . $e->getMessage());
        $logger->error('Upgrade 1.5.0 tab exception', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 3: hooks ──────────────────────────────────────────────────── */

    /* P15 adds NO new hook, and deliberately not one on `actionUpdateQuantity`.
       Listening to PrestaShop's own stock changes and answering them with
       TWIZA's would make the two systems chase each other — and P15 writes
       only what a person approved, which a hook by definition is not. The
       three accepted in P8.5 are re-asserted so a shop that somehow lost one
       is repaired, and so that a fresh install and an upgraded shop end in
       the same state. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.5.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.5.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 4: record the version, LAST ───────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P15 — governed publication of the sellable figure')) {
            $module->addUpgradeError('Upgrade 1.5.0: the schema version could not be recorded.');
            $logger->error('Upgrade 1.5.0 failed to record the schema version');
            $rollback();

            return false;
        }
    }

    /* Seed the coexistence mode at `observe` — still the default, still the
       mode that changes nothing. Only when it is absent: a shop that has
       already chosen must not be overwritten by an upgrade, and a shop on
       `observe` must certainly not be moved to `advisory` by one. */
    if (!\Configuration::hasKey(StockAvailableCoexistencePolicy::CONFIG_MODE)
        || \Configuration::get(StockAvailableCoexistencePolicy::CONFIG_MODE) === false
        || (string) \Configuration::get(StockAvailableCoexistencePolicy::CONFIG_MODE) === '') {
        \Configuration::updateValue(StockAvailableCoexistencePolicy::CONFIG_MODE,
            CoexistenceMode::default());
    }

    /* The ceiling on one line's correction. A tripwire rather than a safety
       property: a plan that wants to move five hundred units of one product is
       more likely a defect in the ledger than a genuine five hundred, and it
       should be looked at before it reaches a customer-facing figure. */
    if (!\Configuration::hasKey(StockPublicationPolicy::CONFIG_MAX_LINE_DELTA)
        || \Configuration::get(StockPublicationPolicy::CONFIG_MAX_LINE_DELTA) === false
        || (string) \Configuration::get(StockPublicationPolicy::CONFIG_MAX_LINE_DELTA) === '') {
        \Configuration::updateValue(StockPublicationPolicy::CONFIG_MAX_LINE_DELTA,
            StockPublicationPolicy::DEFAULT_MAX_LINE_DELTA);
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.5.0 -> 1.5.0 complete', [
        'created' => implode(',', $createdTables),
        'adopted' => implode(',', array_keys($preExisting)),
    ]);

    return true;
}
