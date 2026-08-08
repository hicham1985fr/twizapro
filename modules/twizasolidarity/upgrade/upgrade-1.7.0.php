<?php
/**
 * TWIZA Solidarity — schema 16 → 17 (SSP-1, cooperative identity).
 *
 * Additive and idempotent. Creates TWO empty tables, registers one tab, and
 * records schema version 17 last. Nothing is dropped, nothing is back-filled,
 * and no P1–P19 or SSP-0 row is touched.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT CREATES NO MEMBERSHIP.                                              │
 * │                                                                         │
 * │  Both tables are created EMPTY and stay that way. A migration that      │
 * │  linked a customer to a cooperative — by matching an email, a name, a   │
 * │  phone number, or an order that once touched that cooperative's stock — │
 * │  would be granting access with nobody's signature on it. Every one of   │
 * │  those heuristics is plausible and every one is a way for the wrong     │
 * │  person to end up inside a cooperative's commercial terms.              │
 * │                                                                         │
 * │  Access is granted by an employee, one at a time, in the back office,   │
 * │  and `access_grant_without_employee` reports any row that arrived any   │
 * │  other way (ADR-210).                                                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IT ALSO WRITES NO BUSINESS DATA OF ANY KIND. No stock, no publication, no
 * settlement, no catalogue product, no configuration that changes a customer-
 * facing figure. The coexistence mode is left exactly where it is found, as in
 * 1.5.0 and 1.6.0 (ADR-190).
 *
 * ROLLBACK. The two tables are new and empty, so dropping them loses nothing.
 * The rollback drops only tables THIS run created — a table already present is
 * adopted and recorded, never dropped, because an upgrade that deletes
 * something it did not make is worse than one that fails.
 *
 * \@license Proprietary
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
function upgrade_module_1_7_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.7.0 -> 1.7.0 starting');

    $schemaInstaller = new SchemaInstaller(_PS_MODULE_DIR_ . 'twizasolidarity/sql');
    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();

    $targetSchema = '17';
    $moduleVersion = '1.7.0';

    $newTables = SchemaInstaller::TABLES_BY_SCHEMA_VERSION[$targetSchema] ?? [];

    if ($newTables === []) {
        $module->addUpgradeError('Upgrade 1.7.0: schema 17 declares no tables, which cannot be right.');
        $logger->error('Upgrade 1.7.0 found no tables declared for schema 17');

        return false;
    }

    $preExisting = [];

    foreach ($newTables as $table) {
        if ($schemaInstaller->tableExists($table)) {
            /* Adopted, not created. Never dropped by the rollback. */
            $preExisting[$table] = true;
            $journal->recordAdopted(InstallJournal::KIND_TABLE, $table);
        }
    }

    $createdTables = [];

    $rollback = static function () use (&$createdTables, $schemaInstaller, $logger, $module) {
        foreach (array_reverse($createdTables) as $table) {
            $schemaInstaller->dropCreatedTable($table);
        }

        $logger->error('Upgrade 1.7.0 rolled back', ['dropped' => implode(',', $createdTables)]);

        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
    };

    /* ── Step 1: create the schema-17 tables ───────────────────────────── */

    if (!$schemaInstaller->install($journal)) {
        foreach ($schemaInstaller->getErrors() as $error) {
            $module->addUpgradeError($error);
        }
        $logger->error('Upgrade 1.7.0 failed at schema creation');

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
            $module->addUpgradeError(sprintf('Upgrade 1.7.0: expected table "%s" is missing after creation.', $table));
            $logger->error('Upgrade 1.7.0 missing table after creation', ['table' => $table]);
            $rollback();

            return false;
        }
    }

    /* Both tables must be EMPTY after this migration. On a fresh upgrade they
       are; if one was adopted it may not be, and that is legitimate — a
       re-run of 1.7.0 on a shop that already has memberships must not treat
       them as an error. What would be an error is this migration having put
       rows there itself, and it has no INSERT to do so with. */

    /* ── Step 2: tabs (idempotent) ─────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 1.7.0 failed while installing tabs');
            $rollback();

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.7.0: tab installation threw ' . $e->getMessage());
        $logger->error('Upgrade 1.7.0 tab exception', ['message' => $e->getMessage()]);
        $rollback();

        return false;
    }

    /* ── Step 3: hooks ─────────────────────────────────────────────────── */

    /* SSP-1 adds NO hook, and deliberately none on any customer-session hook.
       There is no front-office surface in this phase: the context resolver
       exists so that the phases which do open one cannot open it unscoped.
       Registering a hook now would create a code path with no screen behind
       it, which is how an unreviewed entry point arrives.

       The three accepted in P8.5 are re-asserted so a shop that somehow lost
       one is repaired, and so a fresh install and an upgraded shop end in the
       same state. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.7.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.7.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 4: record the version, LAST ──────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'SSP-1 — cooperative identity, tenant authorization and audit foundation')) {
            $module->addUpgradeError('Upgrade 1.7.0: the schema version could not be recorded.');
            $logger->error('Upgrade 1.7.0 failed to record the schema version');
            $rollback();

            return false;
        }
    }

    /* NO Configuration key is seeded. SSP-1 has nothing to configure: the role
       vocabulary is a domain constant, the access policy takes no thresholds,
       and the audit trail has no retention setting to get wrong. A key that
       exists only to look thorough is a key somebody will eventually change. */

    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);
    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);

    $logger->info('Upgrade 1.7.0 complete', [
        'schema' => $targetSchema,
        'tables_created' => implode(',', $createdTables),
        'tables_adopted' => implode(',', array_keys($preExisting)),
    ]);

    return true;
}
