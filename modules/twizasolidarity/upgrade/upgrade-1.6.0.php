<?php
/**
 * TWIZA Solidarity — schema 15 → 16 (P16, publication recovery).
 *
 * Additive and idempotent. Creates ONE empty table, adds five nullable columns
 * to `ts_stock_publication`, and records schema version 16 last. Nothing is
 * dropped or deleted, and no P1–P15 row is touched.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT DOES NOT TOUCH `stock_available`, AND IT RECOVERS NOTHING.          │
 * │                                                                         │
 * │  P16 lets an operator finish a publication that stopped halfway. This   │
 * │  migration does not finish one. A recovery writes customer-facing       │
 * │  quantities, and nothing that writes those may happen while nobody is   │
 * │  looking — the same rule that stopped 1.5.0 from switching a shop into  │
 * │  advisory mode (ADR-190, ADR-197).                                      │
 * │                                                                         │
 * │  It also leaves the coexistence mode exactly where it found it.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE COLUMNS IT ADDS ARE NULLABLE ON PURPOSE. A publication written before
 * P16 has no `claimed_at`, and it never will — back-filling one would be
 * inventing a time nobody recorded. `PublicationRecoveryPolicy` reads a
 * missing claim time as "old enough to take over", which is the right answer
 * to a migration rather than a reason to refuse recovery forever.
 *
 * It seeds three Configuration keys and no data: the coexistence mode, only if
 * absent, at `observe`; the ceiling on how much one line may correct; and how
 * long a claim must stand before recovery may take it over. None of them moves
 * a stock figure either way.
 *
 * \@license Proprietary
 */
declare(strict_types=1);

use Twiza\Solidarity\Domain\Coexistence\CoexistenceMode;
use Twiza\Solidarity\Domain\Coexistence\StockAvailableCoexistencePolicy;
use Twiza\Solidarity\Domain\Coexistence\PublicationRecoveryPolicy;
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
function upgrade_module_1_6_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.6.0 -> 1.6.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '16';
    $moduleVersion = '1.6.0';

    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];

    if ($newTables === []) {
        $module->addUpgradeError('Upgrade 1.6.0: schema 16 declares no tables, which cannot be right.');
        $logger->error('Upgrade 1.6.0 found no tables declared for schema 16');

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

        $logger->error('Upgrade 1.6.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-16 table ────────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 1.6.0 failed at schema creation');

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
            $module->addUpgradeError(sprintf('Upgrade 1.6.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 1.6.0 missing table after creation', ['table' => $table]);
            $rollback();

            return false;
        }
    }

    /* ── Step 1b: the claim columns on `ts_stock_publication` ───────────────

          Five nullable columns, added only when absent, so the step is safe to
          run again. Nothing is back-filled: a publication written before P16
          has no claim time, and inventing one would put a value in the record
          that nobody observed.

          The claim needs a time on it before recovery can exist at all. Until
          P16 the claim said only THAT a run had started, never when — and
          "started" without "when" cannot distinguish a run happening right now
          from one whose process died twenty minutes ago (ADR-197). ────────── */

    try {
        $db = \Db::getInstance();

        $claimColumns = [
            'claimed_at' => 'DATETIME NULL DEFAULT NULL',
            'claim_token' => 'VARCHAR(64) NULL DEFAULT NULL',
            'recovery_count' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'last_recovered_at' => 'DATETIME NULL DEFAULT NULL',
            'recovered_by_employee' => 'INT UNSIGNED NULL DEFAULT NULL',
        ];

        foreach ($claimColumns as $column => $definition) {
            $existing = $db->executeS(
                'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'ts_stock_publication` LIKE \'' . pSQL($column) . '\''
            );

            if (is_array($existing) && $existing !== []) {
                continue;
            }

            if (!$db->execute('ALTER TABLE `' . _DB_PREFIX_ . 'ts_stock_publication`
                 ADD COLUMN `' . bqSQL($column) . '` ' . $definition)) {
                $module->addUpgradeError('Upgrade 1.6.0: column "' . $column . '" could not be added.');
                $logger->error('Upgrade 1.6.0 failed to add a claim column', ['column' => $column]);
                $rollback();

                return false;
            }

            $logger->info('Upgrade 1.6.0 added a claim column', ['column' => $column]);
        }

        /* Verify the END STATE rather than trusting that the statements ran.
           "No error was returned" and "the column is there" are different
           claims, and recovery reads every one of these. */
        foreach (array_keys($claimColumns) as $column) {
            $check = $db->executeS(
                'SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'ts_stock_publication` LIKE \'' . pSQL($column) . '\''
            );

            if (!is_array($check) || $check === []) {
                $module->addUpgradeError('Upgrade 1.6.0: expected column "' . $column . '" is missing.');
                $logger->error('Upgrade 1.6.0 missing column after alter', ['column' => $column]);
                $rollback();

                return false;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.6.0: the claim columns threw ' . $e->getMessage());
        $logger->error('Upgrade 1.6.0 claim column exception', ['message' => $e->getMessage()]);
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
            $logger->error('Upgrade 1.6.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.6.0: tab installation threw ' . $e->getMessage());
        $logger->error('Upgrade 1.6.0 tab exception', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 3: hooks ──────────────────────────────────────────────────── */

    /* P16 adds NO new hook either, and still not one on `actionUpdateQuantity`
       — which is the hook whose third-party listeners caused the interruption
       P16 recovers from. Answering that hook with more writing would be the
       wrong lesson to draw from it.

       P15 added NO new hook, and deliberately not one on `actionUpdateQuantity`.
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
                    $logger->error('Upgrade 1.6.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.6.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 4: record the version, LAST ───────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P16 — recovery of an interrupted publication')) {
            $module->addUpgradeError('Upgrade 1.6.0: the schema version could not be recorded.');
            $logger->error('Upgrade 1.6.0 failed to record the schema version');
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

    /* How long a claim must stand before recovery may take it over. Not a
       guess about how long an apply takes — a guess about how long one could
       still be running. Taking over a claim from a run that is merely slow is
       how two processes end up writing the same rows (ADR-197). */
    if (!\Configuration::hasKey(PublicationRecoveryPolicy::CONFIG_GRACE_SECONDS)
        || \Configuration::get(PublicationRecoveryPolicy::CONFIG_GRACE_SECONDS) === false
        || (string) \Configuration::get(PublicationRecoveryPolicy::CONFIG_GRACE_SECONDS) === '') {
        \Configuration::updateValue(PublicationRecoveryPolicy::CONFIG_GRACE_SECONDS,
            PublicationRecoveryPolicy::DEFAULT_GRACE_SECONDS);
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.6.0 -> 1.6.0 complete', [
        'created' => implode(',', $createdTables),
        'adopted' => implode(',', array_keys($preExisting)),
    ]);

    return true;
}
