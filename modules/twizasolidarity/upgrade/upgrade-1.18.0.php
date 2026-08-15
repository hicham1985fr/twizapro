<?php
/**
 * TWIZA Solidarity — schema 27 → 28 (P17-D2, assignment-time snapshot capture).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FOUR NULLABLE COLUMNS. NO TABLE. NO BACKFILL. NO ROW REWRITTEN.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY COLUMNS AND NOT AN EVENT TABLE
 *
 * An assignment row already IS one decision, already append-only, already
 * superseded rather than edited, and already carries three snapshot columns of
 * exactly this kind (`purchase_price_snapshot`, `currency_iso_snapshot`,
 * `supply_mode_snapshot`). A separate table would add an orphan class, a second
 * write to keep atomic, and a join to every read — to store facts that belong
 * to precisely one row and can never outlive it (ADR-252).
 *
 * WHY EVERY COLUMN IS NULLABLE
 *
 * NULL means "not observed". The 0 assignment rows that exist today predate
 * this evidence and will read NULL forever, because current offer values are
 * not historical evidence and nothing here invents one. `capacity_quantity`
 * may also be NULL on a brand-new assignment: the source column is nullable
 * and this store's only offer leaves it empty.
 *
 * A DEFAULT OF 0 WOULD HAVE BEEN THE QUIET DISASTER: every unassigned past and
 * every unfilled offer would have read as a measured capacity of none.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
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
function upgrade_module_1_18_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.18.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '28';
    $moduleVersion = '1.18.0';
    $table = _DB_PREFIX_ . 'ts_order_line_assignment';

    /* The table must already exist: this migration adds evidence to a
       structure P17-D0 created. Creating it here would hide a broken upgrade
       chain behind a success. */
    $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

    if (!is_array($exists) || $exists === []) {
        $module->addUpgradeError('Upgrade 1.18.0: ' . $table
            . ' does not exist. Schema 27 must be applied first.');

        return false;
    }

    /* Every column NULLABLE with no default. NULL is the honest value for an
       assignment recorded before this evidence existed. */
    $columns = [
        'capacity_quantity_snapshot' => 'INT UNSIGNED NULL DEFAULT NULL',
        'capacity_period_snapshot' => 'VARCHAR(8) NULL DEFAULT NULL',
        'preparation_days_min_snapshot' => 'INT UNSIGNED NULL DEFAULT NULL',
        'preparation_days_max_snapshot' => 'INT UNSIGNED NULL DEFAULT NULL',
    ];

    foreach ($columns as $column => $definition) {
        try {
            /* Idempotent by inspection rather than by IF NOT EXISTS, which
               MariaDB supports but which would also silently accept a column
               of the wrong type left by a half-applied run. */
            $found = (array) $db->executeS('SHOW COLUMNS FROM `' . $table
                . '` LIKE \'' . pSQL($column) . '\'');

            if ($found !== []) {
                $journal->recordAdopted('column', $table . '.' . $column);
                $logger->info('Upgrade 1.18.0: ' . $column . ' already present, left alone');

                continue;
            }

            if (!$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` '
                . $definition)) {
                $module->addUpgradeError('Upgrade 1.18.0: ' . $column
                    . ' could not be added to ' . $table . '.');

                return false;
            }

            $journal->recordCreated('column', $table . '.' . $column);
            $logger->info('Upgrade 1.18.0: added ' . $column);
        } catch (\Throwable $e) {
            $module->addUpgradeError('Upgrade 1.18.0: ' . $e->getMessage());

            return false;
        }
    }

    /* Verified, not assumed: a column that ended up NOT NULL would give every
       historical assignment a capacity of zero the first time anything read
       it, and the migration would still have reported success. */
    foreach (array_keys($columns) as $column) {
        $found = (array) $db->executeS('SHOW COLUMNS FROM `' . $table
            . '` LIKE \'' . pSQL($column) . '\'');

        if ($found === []) {
            $module->addUpgradeError('Upgrade 1.18.0: ' . $column . ' is missing after the upgrade.');

            return false;
        }

        if (strtoupper((string) $found[0]['Null']) !== 'YES') {
            $module->addUpgradeError('Upgrade 1.18.0: ' . $column . ' is NOT NULL. '
                . 'Unobserved evidence would be indistinguishable from a measured zero.');

            return false;
        }

        if ($found[0]['Default'] !== null && (string) $found[0]['Default'] !== '') {
            $module->addUpgradeError('Upgrade 1.18.0: ' . $column . ' carries a default of '
                . (string) $found[0]['Default'] . '. A snapshot must default to nothing.');

            return false;
        }
    }

    /* The active-line guarantee is P17-D0's, and adding columns must not have
       disturbed it. Checked because this migration touches that exact table. */
    foreach (['uq_ts_assignment_active_line', 'uq_ts_assignment_fingerprint'] as $index) {
        $found = (array) $db->executeS('SHOW INDEX FROM `' . $table
            . '` WHERE `Key_name` = \'' . pSQL($index) . '\'');

        if ($found === []) {
            $module->addUpgradeError('Upgrade 1.18.0: index ' . $index . ' is missing from '
                . $table . '. Assignment would no longer be safe under concurrency.');

            return false;
        }
    }

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P17-D2 — assignment-time capacity and lead-time evidence; nothing backfilled')) {
            $module->addUpgradeError('Upgrade 1.18.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.18.0 complete');

    return true;
}
