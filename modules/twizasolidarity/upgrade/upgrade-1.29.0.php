<?php
/**
 * TWIZA Solidarity — schema 36 → 37 (a sale can be paid two ways).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  OWNER DECISION D-4, 2026-09-14: CASH, CARD, AND SALES PAID WITH BOTH. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IT CREATES
 *
 *   · `ts_till_tender` — one row per PART of a payment. « Mixed » is not a
 *     payment method, it is a count of these rows. The movement stays one row
 *     per sale carrying the sale's amount; these say how it was paid.
 *   · `ts_till_movement.cash_amount` — what of that sale actually entered the
 *     drawer. NULLABLE, and that matters: see below.
 *
 * WHY `cash_amount` IS NULLABLE AND IS NOT BACKFILLED TO THE AMOUNT
 *
 * `TillPolicy::expectedAmount()` added the full amount of every sale to the
 * drawer, which was right while every sale was cash and is wrong the moment a
 * card is accepted. The general rule is `cash tendered − change given`.
 *
 * Every movement written before this migration WAS cash, so backfilling
 * `cash_amount = amount` would be arithmetically correct — and it would also
 * be a CLAIM about rows nobody examined, written by a migration, indis-
 * tinguishable afterwards from a figure a counter computed. NULL says « this
 * row predates the distinction », the policy falls back to `amount` for it,
 * and the fallback is one readable line rather than 9 invented values.
 *
 * WHAT IT CHANGES FOR EXISTING BEHAVIOUR: NOTHING.
 *
 * The table is created empty and the column is added NULL. Every till figure
 * is identical the minute after this runs, which is the point: a migration
 * that moved a drawer's expectation would be a migration that changed money.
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
 * @param Module $module
 */
function upgrade_module_1_29_0($module): bool
{
    $targetSchema = '37';
    $moduleVersion = '1.29.0';

    $db = Db::getInstance();
    $logger = new Logger();

    $movements = _DB_PREFIX_ . 'ts_till_movement';
    $tenders = _DB_PREFIX_ . 'ts_till_tender';

    try {
        /* ── the column, added only when it is absent ── */
        $columns = $db->executeS('SHOW COLUMNS FROM `' . pSQL($movements) . '` LIKE \'cash_amount\'');

        if (!is_array($columns) || $columns === []) {
            $added = $db->execute(
                'ALTER TABLE `' . $movements . '`
                   ADD COLUMN `cash_amount` DECIMAL(20,6) NULL DEFAULT NULL AFTER `change_amount`'
            );

            if (!$added) {
                $module->addUpgradeError('twizasolidarity 1.29.0: cash_amount could not be added.');

                return false;
            }
        }

        /* ── AND `payment_method` BECOMES NULLABLE ──
           It was NOT NULL DEFAULT 'cash', which was true while every sale
           was one payment. A sale paid partly by card and partly in cash
           has NO single method — that is the whole modelling point of
           D-4 — and any value written there would be a word no single
           payment could ever be.

           So: the single method when there was one, and NULL when there
           were several. A reader wanting to know how a mixed sale was
           paid must go to `ts_till_tender`, which is where the answer
           actually is. Absent is not 'cash'. */
        $method = $db->executeS('SHOW COLUMNS FROM `' . pSQL($movements) . '` LIKE \'payment_method\'');

        if (is_array($method) && isset($method[0]['Null']) && $method[0]['Null'] === 'NO') {
            $relaxed = $db->execute(
                'ALTER TABLE `' . $movements . '`
                   MODIFY COLUMN `payment_method` VARCHAR(32) NULL DEFAULT NULL'
            );

            if (!$relaxed) {
                $module->addUpgradeError('twizasolidarity 1.29.0: payment_method could not be made nullable.');

                return false;
            }
        }

        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($tenders) . '\'');

        if (!is_array($exists) || $exists === []) {
            $created = $db->execute(
                'CREATE TABLE IF NOT EXISTS `' . $tenders . '` (
                  `id_ts_till_tender` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `id_ts_till_movement` INT UNSIGNED NOT NULL,
                  `payment_method` VARCHAR(32) NOT NULL,
                  `amount` DECIMAL(20,6) NOT NULL,
                  /* Typed by hand off the terminal\'s slip and UNVERIFIABLE by
                     this module — nothing here talks to a gateway. Evidence
                     for a person matching a sale against an end-of-day list,
                     never proof that money arrived. */
                  `reference` VARCHAR(64) NULL DEFAULT NULL,
                  `created_at` DATETIME NOT NULL,
                  PRIMARY KEY (`id_ts_till_tender`),
                  KEY `idx_ts_till_tender_movement` (`id_ts_till_movement`),
                  KEY `idx_ts_till_tender_method` (`payment_method`)
                ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
            );

            if (!$created) {
                $module->addUpgradeError('twizasolidarity 1.29.0: ts_till_tender could not be created.');

                return false;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.29.0: ' . $e->getMessage());

        return false;
    }

    /* Verified, not assumed. */
    $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($tenders) . '\'');

    if (!is_array($present) || $present === []) {
        $module->addUpgradeError('twizasolidarity 1.29.0: ts_till_tender is absent after creation.');

        return false;
    }

    $columns = $db->executeS('SHOW COLUMNS FROM `' . pSQL($movements) . '` LIKE \'cash_amount\'');

    if (!is_array($columns) || $columns === []) {
        $module->addUpgradeError('twizasolidarity 1.29.0: cash_amount is absent after the alter.');

        return false;
    }

    /* ── HOW MANY ROWS KEEP THE FALLBACK ──
       Counted and logged, never backfilled. See the header: these were all
       cash, and saying so with a NULL is honest where writing the figure
       would be a claim a migration made about rows nobody examined. */
    $legacy = (int) $db->getValue(
        'SELECT COUNT(*) FROM `' . $movements . '` WHERE `cash_amount` IS NULL');

    $logger->info('twizasolidarity 1.29.0: tenders table created; ' . $legacy
        . ' movement(s) keep a NULL cash_amount and fall back to their amount, which is what they were.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Till tenders — a sale may be paid two ways, and only the cash part reaches the drawer')) {
        $logger->error('twizasolidarity 1.29.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
