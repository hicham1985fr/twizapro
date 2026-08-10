<?php
/**
 * TWIZA Solidarity — schema 17 → 18 (SSP-2, membership cardinality).
 *
 * One generated column and one unique index on `ts_cooperative_user`. No new
 * table, no data migration, no business row touched.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT ENFORCES A RULE; IT DOES NOT APPLY ONE RETROSPECTIVELY.             │
 * │                                                                         │
 * │  If a customer already holds two live memberships, this migration       │
 * │  REFUSES and says which — it does not pick one to revoke. Choosing      │
 * │  which of somebody's two accesses to withdraw is an operator's decision │
 * │  with a person on the other end of it, and a migration is the worst     │
 * │  possible place to take it (ADR-211).                                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A GENERATED COLUMN
 *
 * The rule is "at most one LIVE membership per customer, any number of revoked
 * ones". A partial unique index says that in one line and MySQL has none. The
 * generated column is the smallest thing that does: it holds the customer id
 * while the row is live and NULL once it is not, and a UNIQUE index ignores
 * NULLs. So the engine refuses a second live row and leaves the history alone.
 *
 * Verified against this installation's MariaDB 11.8 before it was written:
 * second active insert refused with 1062, two revoked rows accepted, and
 * reactivating a second row while one is live also refused.
 *
 * IT CREATES NO MEMBERSHIP, exactly as 1.7.0 created none.
 *
 * \@license Proprietary
 */
declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeUserRepository;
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
function upgrade_module_1_8_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.8.0 -> 1.8.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '18';
    $moduleVersion = '1.8.0';
    $table = _DB_PREFIX_ . CooperativeUserRepository::TABLE;
    $column = 'active_customer_key';
    $index = 'uq_ts_cooperative_user_active';

    /* ── Step 0: the table must exist ──────────────────────────────────── */

    if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
        $module->addUpgradeError('Upgrade 1.8.0: ' . $table . ' is missing. Run the 1.7.0 upgrade first.');
        $logger->error('Upgrade 1.8.0 found no cooperative user table');

        return false;
    }

    /* ── Step 1: refuse rather than repair ─────────────────────────────── */

    $conflicts = $db->executeS(
        'SELECT `id_customer`, COUNT(*) AS `n`
         FROM `' . $table . '`
         WHERE `active` = 1 AND `revoked_at` IS NULL
         GROUP BY `id_customer`
         HAVING COUNT(*) > 1'
    );

    if (is_array($conflicts) && $conflicts !== []) {
        $ids = implode(', ', array_map(static function (array $row): string {
            return (string) (int) $row['id_customer'];
        }, $conflicts));

        $module->addUpgradeError(
            'Upgrade 1.8.0: these customers already hold more than one active cooperative '
            . 'membership, and the new rule allows one: ' . $ids . '. Revoke the memberships '
            . 'that should not survive, in the Cooperative accounts tab, then upgrade again. '
            . 'This migration will not choose for you.');
        $logger->error('Upgrade 1.8.0 refused: ambiguous memberships exist', ['customers' => $ids]);

        return false;
    }

    /* ── Step 2: the generated column, only when absent ────────────────── */

    try {
        $columns = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

        if (!is_array($columns) || $columns === []) {
            $added = $db->execute(
                'ALTER TABLE `' . $table . '`
                 ADD COLUMN `' . $column . '` INT UNSIGNED
                 GENERATED ALWAYS AS (IF(`active` = 1 AND `revoked_at` IS NULL, `id_customer`, NULL)) STORED');

            if (!$added) {
                $module->addUpgradeError('Upgrade 1.8.0: the generated column could not be added.');
                $logger->error('Upgrade 1.8.0 failed adding the generated column');

                return false;
            }

        }

        /* Verify the END STATE rather than trusting the statement. */
        $columns = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

        if (!is_array($columns) || $columns === []) {
            $module->addUpgradeError('Upgrade 1.8.0: the generated column is missing after creation.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.8.0: adding the generated column threw ' . $e->getMessage());
        $logger->error('Upgrade 1.8.0 column exception', ['message' => $e->getMessage()]);

        return false;
    }

    /* ── Step 3: the unique index, only when absent ────────────────────── */

    try {
        $existing = $db->executeS('SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'' . pSQL($index) . '\'');

        if (!is_array($existing) || $existing === []) {
            $created = $db->execute(
                'ALTER TABLE `' . $table . '` ADD UNIQUE KEY `' . $index . '` (`' . $column . '`)');

            if (!$created) {
                $module->addUpgradeError('Upgrade 1.8.0: the unique index could not be created.');
                $logger->error('Upgrade 1.8.0 failed creating the unique index');

                return false;
            }

        }

        $existing = $db->executeS('SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'' . pSQL($index) . '\'');

        if (!is_array($existing) || $existing === []) {
            $module->addUpgradeError('Upgrade 1.8.0: the unique index is missing after creation.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.8.0: creating the unique index threw ' . $e->getMessage());
        $logger->error('Upgrade 1.8.0 index exception', ['message' => $e->getMessage()]);

        return false;
    }

    /* ── Step 4: tabs (idempotent) ─────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 1.8.0 failed while installing tabs');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.8.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 5: hooks ─────────────────────────────────────────────────── */

    /* SSP-2 adds ONE hook, and it is a display hook on the customer account
       page. It renders a link for a customer who has an active membership and
       nothing at all for everybody else — which is the whole of its behaviour.

       It registers no hook on stock, orders, carts or quantities. The three
       accepted in P8.5 are re-asserted so a shop that lost one is repaired. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder', 'displayCustomerAccount'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.8.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.8.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 6: record the version, LAST ──────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'SSP-2 — one active cooperative membership per customer, enforced by the database')) {
            $module->addUpgradeError('Upgrade 1.8.0: the schema version could not be recorded.');

            return false;
        }
    }

    /* No Configuration key is seeded, and the coexistence mode is left exactly
       where it is found (ADR-190). */

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.8.0 complete', ['schema' => $targetSchema]);

    return true;
}
