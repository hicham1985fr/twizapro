<?php
/**
 * TWIZA Solidarity — schema 19 → 20 (SSP-4, price-history provenance).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE NULLABLE COLUMN AND ONE INDEX. NO ROW IS READ, WRITTEN OR MOVED.  │
 * │                                                                         │
 * │  Every existing price-history row keeps `id_ts_offer_revision` NULL,    │
 * │  and that is the truth: those prices were set through the back-office   │
 * │  form, before revisions existed. Backfilling a revision id onto them    │
 * │  would be provenance nobody could check (ADR-219).                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A SCHEMA BUMP AT ALL
 *
 * SSP-3B deferred this column because it had no consumer: nothing there wrote
 * a price. SSP-4 is the first phase that turns a cooperative's proposal into an
 * operational price, so the link it records is now a fact worth keeping rather
 * than speculative coupling.
 *
 * WHAT IT DOES NOT DO
 *
 * It does not widen `ActorType`, and it does not change who the actor is. The
 * price becomes operational because a named employee approved it, so
 * `changed_by_employee` stays exactly as truthful as it was. This column
 * answers a different question: which proposal did that approval act on.
 *
 * \@license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRepository;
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
function upgrade_module_1_10_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.10.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '20';
    $moduleVersion = '1.10.0';
    $table = _DB_PREFIX_ . OfferRepository::TABLE_PRICE_HISTORY;
    $column = 'id_ts_offer_revision';
    $index = 'idx_ts_price_history_revision';

    /* ── Step 0: the table must exist ──────────────────────────────────── */

    if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
        $module->addUpgradeError('Upgrade 1.10.0: ' . $table . ' is missing. '
            . 'Run the earlier upgrades first.');
        $logger->error('Upgrade 1.10.0 found no price history table');

        return false;
    }

    /* ── Step 1: how many rows are here, so Step 4 can prove none moved ── */

    $before = (int) $db->getValue('SELECT COUNT(*) FROM `' . $table . '`');

    /* ── Step 2: the column, only when absent ──────────────────────────── */

    try {
        $columns = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

        if (!is_array($columns) || $columns === []) {
            $added = $db->execute(
                'ALTER TABLE `' . $table . '`
                 ADD COLUMN `' . $column . '` INT UNSIGNED NULL DEFAULT NULL
                 AFTER `changed_by_employee`');

            if (!$added) {
                $module->addUpgradeError('Upgrade 1.10.0: the provenance column could not be added.');
                $logger->error('Upgrade 1.10.0 failed adding the provenance column');

                return false;
            }
        }

        /* Verify the END STATE rather than trusting the statement. */
        $columns = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

        if (!is_array($columns) || $columns === []) {
            $module->addUpgradeError('Upgrade 1.10.0: the provenance column is missing after creation.');

            return false;
        }

        /* It must be NULLABLE. A NOT NULL column here would force a default on
           every historical row, which is the fabricated provenance this
           migration exists to avoid. */
        if (strtoupper((string) $columns[0]['Null']) !== 'YES') {
            $module->addUpgradeError('Upgrade 1.10.0: the provenance column is not nullable. '
                . 'Historical rows must be able to say "no revision".');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.10.0: adding the provenance column threw ' . $e->getMessage());
        $logger->error('Upgrade 1.10.0 column exception', ['message' => $e->getMessage()]);

        return false;
    }

    /* ── Step 3: the index, only when absent ───────────────────────────── */

    try {
        $existing = $db->executeS('SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'' . pSQL($index) . '\'');

        if (!is_array($existing) || $existing === []) {
            $created = $db->execute(
                'ALTER TABLE `' . $table . '` ADD KEY `' . $index . '` (`' . $column . '`)');

            if (!$created) {
                $module->addUpgradeError('Upgrade 1.10.0: the provenance index could not be created.');

                return false;
            }
        }

        $existing = $db->executeS('SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'' . pSQL($index) . '\'');

        if (!is_array($existing) || $existing === []) {
            $module->addUpgradeError('Upgrade 1.10.0: the provenance index is missing after creation.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.10.0: creating the provenance index threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 4: NO BACKFILL, and prove it ─────────────────────────────── */

    $after = (int) $db->getValue('SELECT COUNT(*) FROM `' . $table . '`');

    if ($after !== $before) {
        $module->addUpgradeError('Upgrade 1.10.0: the price history row count changed from '
            . $before . ' to ' . $after . '. This migration must move no row.');
        $logger->error('Upgrade 1.10.0 changed the price history row count');

        return false;
    }

    $withProvenance = (int) $db->getValue(
        'SELECT COUNT(*) FROM `' . $table . '` WHERE `' . $column . '` IS NOT NULL');

    if ($withProvenance > 0 && $before > 0) {
        /* Only reachable if something wrote provenance onto historical rows.
           Reported rather than repaired: a value invented here would be
           indistinguishable from one an approval actually recorded. */
        $logger->info('Upgrade 1.10.0 found rows already carrying provenance',
            ['rows' => $withProvenance]);
    }

    /* ── Step 5: tabs (idempotent) ─────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 1.10.0 failed while installing tabs');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.10.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 6: hooks ─────────────────────────────────────────────────── */

    /* SSP-4 adds NO hook and NO tab. The review surface extends the
       Cooperative Offers tab that has existed since P4. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder', 'displayCustomerAccount'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.10.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.10.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 7: record the version, LAST ──────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'SSP-4 — price-history provenance for the revision an operational price came from')) {
            $module->addUpgradeError('Upgrade 1.10.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.10.0 complete', ['schema' => $targetSchema, 'rows_untouched' => $before]);

    return true;
}
