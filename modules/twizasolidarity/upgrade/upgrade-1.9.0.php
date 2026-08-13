<?php
/**
 * TWIZA Solidarity — schema 18 → 19 (SSP-3B, cooperative offer revisions).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE NEW TABLE. NOTHING EXISTING IS ALTERED, AND NOTHING IS BACKFILLED.│
 * │                                                                         │
 * │  Every existing offer keeps zero revisions, and that is the truth:     │
 * │  no revision has ever been proposed. Manufacturing one per offer to    │
 * │  make the shape tidy would be inventing history the review screen      │
 * │  would then present as evidence (ADR-213).                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE GENERATED COLUMN IS PART OF THE CREATE AND NOT AN ALTER
 *
 * Because the table is new. The 1.8.0 migration had to ALTER an existing table
 * and therefore had to refuse when the data already violated the rule it was
 * about to enforce. Here there is no data, so there is nothing to refuse —
 * which is the difference between adding a constraint and imposing one.
 *
 * IDEMPOTENT, AND VERIFIED BY END STATE
 *
 * `CREATE TABLE IF NOT EXISTS` is not enough on its own: a second run must
 * also leave the version registry, the tabs and the hooks exactly as it found
 * them. Every step below checks what is actually there rather than trusting
 * the statement it just ran, and the phase's evidence includes running this
 * twice and diffing.
 *
 * IT CREATES NO REVISION, exactly as 1.8.0 created no membership.
 *
 * \@license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Persistence\OfferRevisionRepository;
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
function upgrade_module_1_9_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.9.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '19';
    $moduleVersion = '1.9.0';
    $table = _DB_PREFIX_ . OfferRevisionRepository::TABLE;
    $offers = _DB_PREFIX_ . 'ts_cooperative_product_offer';

    /* ── Step 0: the offer table must exist ────────────────────────────── */

    /* A revision without offers to revise is a table with no meaning. If P4
       never ran, this migration is being applied to a shop that cannot use
       it, and saying so is more useful than creating an orphan. */
    if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($offers) . '\'')) {
        $module->addUpgradeError('Upgrade 1.9.0: ' . $offers . ' is missing. '
            . 'Cooperative offers must exist before revisions to them can.');
        $logger->error('Upgrade 1.9.0 found no offer table');

        return false;
    }

    /* ── Step 1: the table, only when absent ───────────────────────────── */

    try {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($exists) || $exists === []) {
            $created = $db->execute(
                'CREATE TABLE IF NOT EXISTS `' . $table . '` (
                  `id_ts_offer_revision` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `code` VARCHAR(32) NOT NULL,
                  `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,
                  `id_ts_cooperative` INT UNSIGNED NOT NULL,
                  `revision_status` VARCHAR(16) NOT NULL DEFAULT \'draft\',
                  `purchase_price` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
                  `minimum_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
                  `maximum_quantity` INT UNSIGNED NULL DEFAULT NULL,
                  `preparation_days_min` INT UNSIGNED NOT NULL DEFAULT 0,
                  `preparation_days_max` INT UNSIGNED NOT NULL DEFAULT 0,
                  `production_capacity_quantity` INT UNSIGNED NULL DEFAULT NULL,
                  `production_capacity_period` VARCHAR(8) NULL DEFAULT NULL,
                  `default_supply_mode` VARCHAR(16) NOT NULL DEFAULT \'consignment\',
                  `base_fingerprint` CHAR(64) NOT NULL,
                  `created_by_customer` INT UNSIGNED NOT NULL,
                  `submitted_by_customer` INT UNSIGNED NULL DEFAULT NULL,
                  `submitted_at` DATETIME NULL DEFAULT NULL,
                  `withdrawn_at` DATETIME NULL DEFAULT NULL,
                  `decided_by_employee` INT UNSIGNED NULL DEFAULT NULL,
                  `decided_at` DATETIME NULL DEFAULT NULL,
                  `decision_reason` VARCHAR(255) NOT NULL DEFAULT \'\',
                  `created_at` DATETIME NOT NULL,
                  `updated_at` DATETIME NOT NULL,
                  `pending_offer_key` INT UNSIGNED
                      GENERATED ALWAYS AS (IF(`revision_status` IN (\'draft\',\'submitted\'),
                                              `id_ts_cooperative_product_offer`, NULL)) STORED,
                  PRIMARY KEY (`id_ts_offer_revision`),
                  UNIQUE KEY `uq_ts_offer_revision_code` (`code`),
                  UNIQUE KEY `uq_ts_offer_revision_pending` (`pending_offer_key`),
                  KEY `idx_ts_offer_revision_offer` (`id_ts_cooperative_product_offer`, `revision_status`),
                  KEY `idx_ts_offer_revision_coop` (`id_ts_cooperative`, `revision_status`),
                  KEY `idx_ts_offer_revision_created` (`created_at`)
                ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4');

            if (!$created) {
                $module->addUpgradeError('Upgrade 1.9.0: the revision table could not be created.');
                $logger->error('Upgrade 1.9.0 failed creating the revision table');

                return false;
            }
        }

        /* Verify the END STATE, not the statement. */
        if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            $module->addUpgradeError('Upgrade 1.9.0: the revision table is missing after creation.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.9.0: creating the revision table threw ' . $e->getMessage());
        $logger->error('Upgrade 1.9.0 table exception', ['message' => $e->getMessage()]);

        return false;
    }

    /* ── Step 2: the one-pending guarantee is the DATABASE'S, so check it ── */

    /* The generated column and its unique index are the whole of D7. A table
       created without them would accept two pending revisions and nothing in
       PHP would notice until two reviewers disagreed. Assert both exist rather
       than assuming the CREATE included them — a shop restored from a dump
       taken mid-migration is exactly the case this catches. */
    try {
        $column = $db->executeS(
            'SHOW COLUMNS FROM `' . $table . '` LIKE \'pending_offer_key\'');

        if (!is_array($column) || $column === []) {
            $module->addUpgradeError('Upgrade 1.9.0: the pending-revision generated column is missing.');

            return false;
        }

        $index = $db->executeS(
            'SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'uq_ts_offer_revision_pending\'');

        if (!is_array($index) || $index === []) {
            $module->addUpgradeError('Upgrade 1.9.0: the pending-revision unique index is missing.');

            return false;
        }

        if ((int) $index[0]['Non_unique'] !== 0) {
            $module->addUpgradeError('Upgrade 1.9.0: the pending-revision index exists but is not unique.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.9.0: verifying the pending guard threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 3: no backfill, and it is worth saying out loud ──────────── */

    /* There is deliberately no step that walks existing offers. An offer with
       no revisions means no revision was ever proposed for it, and that is
       true of every offer on every shop today. */

    /* ── Step 4: tabs (idempotent) ─────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 1.9.0 failed while installing tabs');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.9.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 5: hooks ─────────────────────────────────────────────────── */

    /* SSP-3B adds NO hook. It extends the front controller SSP-2 already
       registered. The four accepted hooks are re-asserted so a shop that lost
       one is repaired, and none is added. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder', 'displayCustomerAccount'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.9.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.9.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 6: record the version, LAST ──────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'SSP-3B — cooperative offer revisions, one pending per offer enforced by the database')) {
            $module->addUpgradeError('Upgrade 1.9.0: the schema version could not be recorded.');

            return false;
        }
    }

    /* The coexistence mode is left exactly where it is found (ADR-190). */

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.9.0 complete', ['schema' => $targetSchema]);

    return true;
}
