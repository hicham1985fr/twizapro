<?php
/**
 * TWIZA Solidarity — schema 30 → 31 (P17-D6.1, fulfilment execution mode).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE NULLABLE COLUMNS. NO DEFAULT. NOT ONE ROW BACKFILLED.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHERE THEY GO, AND WHY THOSE THREE
 *
 *   offer      the current commercial truth, governed by TWIZA review
 *   revision   the proposed change, so it travels the existing workflow
 *   assignment the immutable historical contract, taken at acceptance
 *
 * The same three places `default_supply_mode` already lives, because it is the
 * same kind of fact: an offer-level commercial term that is reviewed before it
 * takes effect and must not change what a past assignment meant.
 *
 * WHY NULLABLE AND WHY NO DEFAULT
 *
 * NULL means UNDECLARED, and that is the honest state of the one offer this
 * installation holds. A `DEFAULT 'twiza_stock'` would let the schema enrol
 * every future offer in an operational model nobody chose — the current
 * workflow happening to use TWIZA stock is an observation about today, not a
 * decision about that offer.
 *
 * WHY NOTHING IS BACKFILLED
 *
 * One offer, zero revisions, zero assignments. Writing `twiza_stock` into that
 * offer would be a guess dressed as data, and it would be indistinguishable
 * from a declaration the cooperative had agreed to. The offer stays UNKNOWN
 * until somebody decides.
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
function upgrade_module_1_21_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.21.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '31';
    $moduleVersion = '1.21.0';

    $targets = [
        _DB_PREFIX_ . 'ts_cooperative_product_offer' => 'fulfilment_execution_mode',
        _DB_PREFIX_ . 'ts_cooperative_product_offer_revision' => 'fulfilment_execution_mode',
        _DB_PREFIX_ . 'ts_order_line_assignment' => 'fulfilment_execution_mode_snapshot',
    ];

    foreach ($targets as $table => $column) {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($exists) || $exists === []) {
            $module->addUpgradeError('Upgrade 1.21.0: ' . $table . ' does not exist.');

            return false;
        }

        try {
            $found = (array) $db->executeS('SHOW COLUMNS FROM `' . $table
                . '` LIKE \'' . pSQL($column) . '\'');

            if ($found !== []) {
                /* Idempotent: a repeated run adopts the column rather than
                   dropping and re-adding it, which would take any declared
                   mode with it. */
                $journal->recordAdopted('column', $table . '.' . $column);
                $logger->info('Upgrade 1.21.0: ' . $table . '.' . $column . ' already exists');

                continue;
            }

            /* NULL DEFAULT NULL, deliberately. An undeclared mode must be
               representable, and the schema must not choose one. */
            if (!$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column
                . '` VARCHAR(32) NULL DEFAULT NULL')) {
                $module->addUpgradeError('Upgrade 1.21.0: ' . $table . '.' . $column
                    . ' could not be added.');

                return false;
            }

            $journal->recordCreated('column', $table . '.' . $column);
            $logger->info('Upgrade 1.21.0: ' . $table . '.' . $column . ' added');
        } catch (\Throwable $e) {
            $module->addUpgradeError('Upgrade 1.21.0: ' . $e->getMessage());

            return false;
        }
    }

    /* ── verified from INFORMATION_SCHEMA, not trusted from the ALTER ──
       A column that came out NOT NULL, or carrying a default, would make the
       next blank form field a silent declaration — and the migration would
       still have reported success. */
    foreach ($targets as $table => $column) {
        $meta = (array) $db->executeS(
            'SELECT `IS_NULLABLE`, `COLUMN_DEFAULT`, `DATA_TYPE`
               FROM information_schema.`COLUMNS`
              WHERE `TABLE_SCHEMA` = DATABASE()
                AND `TABLE_NAME` = \'' . pSQL($table) . '\'
                AND `COLUMN_NAME` = \'' . pSQL($column) . '\'');

        if ($meta === []) {
            $module->addUpgradeError('Upgrade 1.21.0: ' . $table . '.' . $column
                . ' vanished during the upgrade.');

            return false;
        }

        if (strtoupper((string) $meta[0]['IS_NULLABLE']) !== 'YES') {
            $module->addUpgradeError('Upgrade 1.21.0: ' . $table . '.' . $column
                . ' is NOT NULL, so an undeclared mode could not be represented.');

            return false;
        }

        /* MariaDB reports "no default" as the four-character string "NULL",
           not as SQL NULL — the defect that disabled this module on a live
           store during P17-D2.1. What matters is that no VALUE default
           survives to choose the business model. */
        $default = $meta[0]['COLUMN_DEFAULT'];
        $hasNoDefault = $default === null
            || strtoupper(trim((string) $default)) === 'NULL'
            || trim((string) $default) === '';

        if (!$hasNoDefault) {
            $module->addUpgradeError('Upgrade 1.21.0: ' . $table . '.' . $column
                . ' carries a default of ' . (string) $default
                . '. The schema must not choose the operating model.');

            return false;
        }
    }

    /* Nothing was declared for anybody. Asserted rather than assumed: a
       backfill slipped in by a later edit would be invisible otherwise. */
    $declared = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_
        . 'ts_cooperative_product_offer` WHERE `fulfilment_execution_mode` IS NOT NULL');

    if ($declared > 0) {
        $logger->warning('Upgrade 1.21.0: ' . $declared
            . ' offer(s) already carry a declared execution mode');
    }

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P17-D6.1 — fulfilment execution mode on offer, revision and assignment; nothing backfilled')) {
            $module->addUpgradeError('Upgrade 1.21.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.21.0 complete');

    return true;
}
