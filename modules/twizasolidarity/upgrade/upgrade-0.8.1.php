<?php
/**
 * TWIZA Solidarity — schema 7 → 8 (P8.5, token transport evidence).
 *
 * Additive and idempotent. Adds two columns and two indexes to tables that
 * already exist. Creates no table, drops nothing, and alters no existing
 * column's type or nullability.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHY A COLUMN AND NOT A NOTE.                                           │
 * │                                                                         │
 * │  P8.5 makes the POST field authoritative and keeps the cookie only as a │
 * │  deprecated fallback (ADR-112, ADR-113). Retiring the fallback means    │
 * │  being able to answer "is anything still using it?" — and that is a     │
 * │  question you can only answer with a typed, indexed column. A free-text │
 * │  note would make it a grep, and a grep is not a diagnostic.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The default is `post` on `ts_order_context` and `none` on the failure table,
 * because those are the truthful values for the rows that already exist: at
 * the moment this runs both tables are empty on this install, and on any
 * install where they are not, every existing binding predates the POST
 * transport and would be `legacy_cookie` — so the migration BACK-FILLS it
 * rather than letting the default lie.
 *
 * @license Proprietary
 */

declare(strict_types=1);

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
function upgrade_module_0_8_1($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 0.8.0 -> 0.8.1 starting');

    $db = \Db::getInstance();
    $versions = new SchemaVersionRepository();

    $targetSchema = '8';
    $moduleVersion = '0.8.1';

    /* table => [column => definition] */
    $columns = [
        'ts_order_context' => [
            'token_transport' => "VARCHAR(16) NOT NULL DEFAULT 'post'",
        ],
        'ts_order_context_failure' => [
            'token_transport' => "VARCHAR(16) NOT NULL DEFAULT 'none'",
        ],
    ];

    $indexes = [
        'ts_order_context' => ['idx_ts_order_context_transport' => '`token_transport`'],
        'ts_order_context_failure' => ['idx_ts_ocf_transport' => '`token_transport`'],
    ];

    $added = [];

    /* Everything below checks the CURRENT state before acting, so a re-run
       after an interruption is a no-op rather than an error. An interrupted
       migration WILL be re-run. */
    foreach ($columns as $table => $definitions) {
        $full = _DB_PREFIX_ . $table;

        if (!upgrade_0_8_1_table_exists($db, $full)) {
            $module->addUpgradeError(sprintf('Upgrade 0.8.1: table "%s" is missing; schema 7 did not complete.', $table));
            $logger->error('Upgrade 0.8.1 found a missing schema-7 table', ['table' => $table]);

            return false;
        }

        foreach ($definitions as $column => $definition) {
            if (upgrade_0_8_1_column_exists($db, $full, $column)) {
                continue;
            }

            if (!$db->execute('ALTER TABLE `' . $full . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                $module->addUpgradeError(sprintf('Upgrade 0.8.1: could not add "%s" to "%s".', $column, $table));
                $logger->error('Upgrade 0.8.1 failed to add a column', ['table' => $table, 'column' => $column]);
                upgrade_0_8_1_rollback($db, $added, $logger);

                return false;
            }

            $added[] = [$full, $column];
        }
    }

    /* Verify the END STATE rather than trusting that the statements ran. */
    foreach ($columns as $table => $definitions) {
        foreach (array_keys($definitions) as $column) {
            if (!upgrade_0_8_1_column_exists($db, _DB_PREFIX_ . $table, $column)) {
                $module->addUpgradeError(sprintf('Upgrade 0.8.1: "%s" is still missing from "%s".', $column, $table));
                upgrade_0_8_1_rollback($db, $added, $logger);

                return false;
            }
        }
    }

    /* ── Back-fill, so the default does not lie ─────────────────────────── */

    /* Any binding that already exists was made before the POST transport
       existed, so it came through the cookie. Saying `post` would misreport
       history and make the retirement metric wrong in the safe direction —
       which is the worst direction for a metric whose whole job is to say
       when the fallback can be removed. */
    $db->execute(
        'UPDATE `' . _DB_PREFIX_ . 'ts_order_context`
         SET `token_transport` = \'legacy_cookie\'
         WHERE `attached_at` < \'' . pSQL(date('Y-m-d H:i:s')) . '\''
    );

    /* ── Indexes. Non-fatal: the column is what matters ─────────────────── */

    foreach ($indexes as $table => $definitions) {
        foreach ($definitions as $name => $spec) {
            if (upgrade_0_8_1_index_exists($db, _DB_PREFIX_ . $table, $name)) {
                continue;
            }

            if (!$db->execute('ALTER TABLE `' . _DB_PREFIX_ . $table . '` ADD INDEX `' . $name . '` (' . $spec . ')')) {
                /* A missing index costs speed, not correctness, and rolling
                   the whole migration back over one would be out of
                   proportion. */
                $logger->error('Upgrade 0.8.1 could not add an index', ['table' => $table, 'index' => $name]);
            }
        }
    }

    /* ── The contract entry point needs its display hook ────────────────── */

    /* `displayProductAdditionalInfo` is a core PrestaShop hook. Registering it
       does NOT change any product page: the handler returns an empty string
       unless TS_CONTRACT_ENTRY_POINT is switched on, and it is off by default
       (ADR-114).

       Registered in the same change that implements the handler — P8 did the
       opposite and spent a window advertising a listener that did not exist.

       Non-fatal: a module that is installed but not listening is a diagnosable
       state, not a broken migration. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 0.8.1 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 0.8.1 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Record the version, LAST ───────────────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion, 'P8.5 — per-submission plan binding and token transport evidence')) {
            $module->addUpgradeError('Upgrade 0.8.1: the schema version could not be recorded.');
            upgrade_0_8_1_rollback($db, $added, $logger);

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 0.8.0 -> 0.8.1 complete', ['added' => count($added)]);

    return true;
}

/**
 * Drop only the columns THIS run added.
 *
 * A column that was already there is left alone: dropping it would destroy
 * data on the strength of a guess about how it got there.
 *
 * @param array<int, array{0:string, 1:string}> $added
 */
function upgrade_0_8_1_rollback(\Db $db, array $added, Logger $logger): void
{
    foreach (array_reverse($added) as [$table, $column]) {
        $db->execute('ALTER TABLE `' . $table . '` DROP COLUMN `' . $column . '`');
    }

    $logger->error('Upgrade 0.8.1 rolled back', ['dropped' => count($added)]);
}

function upgrade_0_8_1_table_exists(\Db $db, string $table): bool
{
    $rows = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

    return is_array($rows) && $rows !== [];
}

function upgrade_0_8_1_column_exists(\Db $db, string $table, string $column): bool
{
    $rows = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

    return is_array($rows) && $rows !== [];
}

function upgrade_0_8_1_index_exists(\Db $db, string $table, string $index): bool
{
    $rows = $db->executeS('SHOW INDEX FROM `' . $table . '` WHERE Key_name = \'' . pSQL($index) . '\'');

    return is_array($rows) && $rows !== [];
}
