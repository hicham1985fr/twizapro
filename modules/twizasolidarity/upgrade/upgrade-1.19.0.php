<?php
/**
 * TWIZA Solidarity — schema 28 → 29 (P17-D2.1, lead-time absence becomes NULL).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE TABLES, SIX COLUMNS, NOT ONE ROW REWRITTEN.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `preparation_days_min`/`max` were NOT NULL DEFAULT 0, so a cooperative that
 * never declared a preparation delay was stored identically to one promising
 * same-day work. This makes absence representable.
 *
 * WHY THE REVISION AND PROPOSAL TABLES TOO
 *
 * `ts_cooperative_product_offer_revision` and `ts_product_proposal` carry the
 * same pair, and both flow INTO the offer: a proposal becomes a revision
 * becomes an offer. Repairing only the offer would have left NOT NULL DEFAULT 0
 * columns upstream of it, and the first approved revision or proposal would
 * have written a zero straight back into the repaired column — the defect
 * restored through the front door.
 *
 * WHY NOTHING IS CONVERTED
 *
 * Under the old schema an explicit 0/0 and an undeclared pair were
 * observationally identical. Rewriting existing zeros to NULL would therefore
 * be a guess about intent, and rewriting them to "declared same-day" would be
 * the same guess in the other direction. Measured before writing: this
 * installation holds ONE offer, and its pair is 1/3 — a real declared range —
 * so the ambiguous population is EMPTY and the question is moot here. The
 * migration still refuses to touch data, because the next installation's
 * population may not be.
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
function upgrade_module_1_19_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.19.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '29';
    $moduleVersion = '1.19.0';

    /* THREE tables carry the pair, and all three must change together. A
       proposal becomes a revision becomes an offer; repairing only the offer
       would leave a NOT NULL DEFAULT 0 column upstream, and the first approved
       proposal would write a zero straight back into the repaired one. */
    $targets = [
        _DB_PREFIX_ . 'ts_cooperative_product_offer',
        _DB_PREFIX_ . 'ts_cooperative_product_offer_revision',
        _DB_PREFIX_ . 'ts_product_proposal',
    ];

    $columns = ['preparation_days_min', 'preparation_days_max'];

    foreach ($targets as $table) {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($exists) || $exists === []) {
            $module->addUpgradeError('Upgrade 1.19.0: ' . $table . ' does not exist.');

            return false;
        }

        foreach ($columns as $column) {
            try {
                $found = (array) $db->executeS('SHOW COLUMNS FROM `' . $table
                    . '` LIKE \'' . pSQL($column) . '\'');

                if ($found === []) {
                    $module->addUpgradeError('Upgrade 1.19.0: ' . $table . '.' . $column
                        . ' is missing.');

                    return false;
                }

                /* Idempotent: already nullable with no default is the target
                   state, so a repeated run does nothing at all. */
                if (strtoupper((string) $found[0]['Null']) === 'YES'
                    && $found[0]['Default'] === null) {
                    $journal->recordAdopted('column', $table . '.' . $column);
                    $logger->info('Upgrade 1.19.0: ' . $table . '.' . $column
                        . ' already nullable, left alone');

                    continue;
                }

                /* MODIFY, not a drop and re-add: the data stays exactly where
                   it is. Every existing value survives unchanged — a 1 stays
                   1, and a 0 stays 0 rather than becoming NULL. */
                if (!$db->execute('ALTER TABLE `' . $table . '` MODIFY COLUMN `' . $column
                    . '` INT UNSIGNED NULL DEFAULT NULL')) {
                    $module->addUpgradeError('Upgrade 1.19.0: ' . $table . '.' . $column
                        . ' could not be made nullable.');

                    return false;
                }

                $journal->recordAdopted('column', $table . '.' . $column);
                $logger->info('Upgrade 1.19.0: ' . $table . '.' . $column . ' is now nullable');
            } catch (\Throwable $e) {
                $module->addUpgradeError('Upgrade 1.19.0: ' . $e->getMessage());

                return false;
            }
        }
    }

    /* Verified from INFORMATION_SCHEMA rather than trusted from the ALTER: a
       column that ended up NOT NULL, or that kept DEFAULT 0, would make every
       future blank form field a same-day promise again — and the migration
       would still have reported success. */
    foreach ($targets as $table) {
        foreach ($columns as $column) {
            $meta = (array) $db->executeS(
                'SELECT `IS_NULLABLE`, `COLUMN_DEFAULT`, `DATA_TYPE`
                   FROM information_schema.`COLUMNS`
                  WHERE `TABLE_SCHEMA` = DATABASE()
                    AND `TABLE_NAME` = \'' . pSQL($table) . '\'
                    AND `COLUMN_NAME` = \'' . pSQL($column) . '\'');

            if ($meta === []) {
                $module->addUpgradeError('Upgrade 1.19.0: ' . $table . '.' . $column
                    . ' vanished during the upgrade.');

                return false;
            }

            if (strtoupper((string) $meta[0]['IS_NULLABLE']) !== 'YES') {
                $module->addUpgradeError('Upgrade 1.19.0: ' . $table . '.' . $column
                    . ' is still NOT NULL. Absence would remain indistinguishable from zero.');

                return false;
            }

            /* ┌──────────────────────────────────────────────────────────┐
               │  MariaDB REPORTS "NO DEFAULT" AS THE FOUR-CHARACTER      │
               │  STRING "NULL", NOT AS SQL NULL.                         │
               │                                                          │
               │  `SHOW COLUMNS` returns a real null here and             │
               │  `information_schema` returns the literal text, so a     │
               │  `!== null` test passes against one and fails against    │
               │  the other. The first draft of this check used `!==      │
               │  null`, declared a correctly-migrated column broken,     │
               │  returned false — and PrestaShop DISABLED THE MODULE on  │
               │  a live store because an upgrade had "failed".           │
               │                                                          │
               │  What matters is that no ZERO default survives.          │
               └──────────────────────────────────────────────────────────┘ */
            $default = $meta[0]['COLUMN_DEFAULT'];
            $hasNoDefault = $default === null
                || strtoupper(trim((string) $default)) === 'NULL'
                || trim((string) $default) === '';

            if (!$hasNoDefault) {
                $module->addUpgradeError('Upgrade 1.19.0: ' . $table . '.' . $column
                    . ' still carries a default of ' . (string) $default
                    . '. An omitted value must mean nothing, not zero.');

                return false;
            }

            if (strtolower((string) $meta[0]['DATA_TYPE']) !== 'int') {
                $module->addUpgradeError('Upgrade 1.19.0: ' . $table . '.' . $column
                    . ' changed type unexpectedly.');

                return false;
            }
        }
    }

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P17-D2.1 — lead-time absence is NULL; no existing value converted')) {
            $module->addUpgradeError('Upgrade 1.19.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.19.0 complete');

    return true;
}
