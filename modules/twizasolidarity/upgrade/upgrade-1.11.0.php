<?php
/**
 * TWIZA Solidarity — schema 20 → 21 (SSP-5, cooperative product proposals).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE NEW TABLE. NO EXISTING ROW IS READ, WRITTEN OR MOVED, AND NOT ONE │
 * │  `ps_product` STATEMENT APPEARS ANYWHERE IN THIS FILE.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The module has never written to `ps_product` and does not start here. A
 * proposal is a request; a TWIZA employee creates or selects the canonical
 * product by hand and links it (D1, ADR-207). This migration creates the place
 * that request is recorded and nothing else.
 *
 * WHY THE GENERATED COLUMN HASHES A NAME
 *
 * "One open proposal per cooperative per product idea" has no id to key on —
 * the product does not exist yet, which is the entire reason the table exists.
 * The nearest honest key is the cooperative plus the proposed name, normalised.
 * MySQL has no partial unique index, so the column carries that hash while the
 * proposal is open and NULL once it is terminal, and a UNIQUE index ignores
 * NULLs. Any number of rejected or withdrawn proposals for the same name
 * coexist, which is what keeping evidence means.
 *
 * IT CREATES NO PROPOSAL, exactly as 1.9.0 created no revision.
 *
 * \@license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Persistence\ProductProposalRepository;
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
function upgrade_module_1_11_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.11.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '21';
    $moduleVersion = '1.11.0';
    $table = _DB_PREFIX_ . ProductProposalRepository::TABLE;
    $offers = _DB_PREFIX_ . 'ts_cooperative_product_offer';
    $cooperatives = _DB_PREFIX_ . 'ts_cooperative';

    /* ── Step 0: what a proposal points at must already exist ──────────── */

    foreach ([$cooperatives => 'cooperatives', $offers => 'cooperative offers'] as $required => $label) {
        if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($required) . '\'')) {
            $module->addUpgradeError('Upgrade 1.11.0: ' . $required . ' is missing. '
                . 'A proposal belongs to a cooperative and becomes an offer; '
                . $label . ' must exist first.');
            $logger->error('Upgrade 1.11.0 found no ' . $label . ' table');

            return false;
        }
    }

    /* ── Step 1: the table, only when absent ───────────────────────────── */

    try {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($exists) || $exists === []) {
            $created = $db->execute(
                'CREATE TABLE IF NOT EXISTS `' . $table . '` (
                  `id_ts_product_proposal` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `code` VARCHAR(32) NOT NULL,
                  `id_ts_cooperative` INT UNSIGNED NOT NULL,
                  `status` VARCHAR(24) NOT NULL DEFAULT \'draft\',
                  `proposed_name` VARCHAR(128) NOT NULL DEFAULT \'\',
                  `proposed_description` TEXT NULL DEFAULT NULL,
                  `proposed_category_hint` VARCHAR(128) NULL DEFAULT NULL,
                  `cooperative_reference` VARCHAR(64) NULL DEFAULT NULL,
                  `requested_purchase_price` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
                  `currency_iso` CHAR(3) NOT NULL DEFAULT \'MAD\',
                  `preparation_days_min` INT UNSIGNED NOT NULL DEFAULT 0,
                  `preparation_days_max` INT UNSIGNED NOT NULL DEFAULT 0,
                  `production_capacity_quantity` INT UNSIGNED NULL DEFAULT NULL,
                  `production_capacity_period` VARCHAR(8) NULL DEFAULT NULL,
                  `default_supply_mode` VARCHAR(16) NOT NULL DEFAULT \'consignment\',
                  `created_by_customer` INT UNSIGNED NOT NULL,
                  `submitted_by_customer` INT UNSIGNED NULL DEFAULT NULL,
                  `submitted_at` DATETIME NULL DEFAULT NULL,
                  `withdrawn_at` DATETIME NULL DEFAULT NULL,
                  `reviewed_by_employee` INT UNSIGNED NULL DEFAULT NULL,
                  `reviewed_at` DATETIME NULL DEFAULT NULL,
                  `review_reason` VARCHAR(255) NOT NULL DEFAULT \'\',
                  `resulting_id_product` INT UNSIGNED NULL DEFAULT NULL,
                  `resulting_id_ts_cooperative_product_offer` INT UNSIGNED NULL DEFAULT NULL,
                  `materialized_by_employee` INT UNSIGNED NULL DEFAULT NULL,
                  `materialized_at` DATETIME NULL DEFAULT NULL,
                  `created_at` DATETIME NOT NULL,
                  `updated_at` DATETIME NOT NULL,
                  `open_proposal_key` CHAR(64)
                      GENERATED ALWAYS AS (
                          IF(`status` IN (\'draft\',\'submitted\',\'under_review\',\'changes_requested\',\'approved\'),
                             SHA2(CONCAT(`id_ts_cooperative`, \'|\', LOWER(TRIM(`proposed_name`))), 256),
                             NULL)
                      ) STORED,
                  PRIMARY KEY (`id_ts_product_proposal`),
                  UNIQUE KEY `uq_ts_proposal_code` (`code`),
                  UNIQUE KEY `uq_ts_proposal_open` (`open_proposal_key`),
                  UNIQUE KEY `uq_ts_proposal_resulting_product` (`resulting_id_product`),
                  KEY `idx_ts_proposal_cooperative` (`id_ts_cooperative`, `status`),
                  KEY `idx_ts_proposal_status` (`status`),
                  KEY `idx_ts_proposal_offer` (`resulting_id_ts_cooperative_product_offer`),
                  KEY `idx_ts_proposal_created` (`created_at`)
                ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4');

            if (!$created) {
                $module->addUpgradeError('Upgrade 1.11.0: the proposal table could not be created.');
                $logger->error('Upgrade 1.11.0 failed creating the proposal table');

                return false;
            }
        }

        if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
            $module->addUpgradeError('Upgrade 1.11.0: the proposal table is missing after creation.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.11.0: creating the proposal table threw ' . $e->getMessage());
        $logger->error('Upgrade 1.11.0 table exception', ['message' => $e->getMessage()]);

        return false;
    }

    /* ── Step 2: the guarantees are the DATABASE'S, so verify them ─────── */

    try {
        $column = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'open_proposal_key\'');

        if (!is_array($column) || $column === []) {
            $module->addUpgradeError('Upgrade 1.11.0: the open-proposal generated column is missing.');

            return false;
        }

        foreach (['uq_ts_proposal_open' => 'one open proposal per cooperative per name',
                  'uq_ts_proposal_resulting_product' => 'one proposal per materialised product'] as $index => $rule) {
            $rows = $db->executeS(
                'SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'' . pSQL($index) . '\'');

            if (!is_array($rows) || $rows === []) {
                $module->addUpgradeError('Upgrade 1.11.0: the index enforcing "' . $rule . '" is missing.');

                return false;
            }

            if ((int) $rows[0]['Non_unique'] !== 0) {
                $module->addUpgradeError('Upgrade 1.11.0: the index enforcing "' . $rule
                    . '" exists but is not unique.');

                return false;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.11.0: verifying the proposal guards threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 3: no backfill, and nothing catalogue-side ───────────────── */

    /* There is deliberately no step that walks the catalogue, the offers or
       anything else. Every existing offer keeps zero proposals, which is the
       truth: they were arranged with a TWIZA contact, not proposed through
       this surface. */

    /* ── Step 4: tabs (idempotent) ─────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }
            $logger->error('Upgrade 1.11.0 failed while installing tabs');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.11.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 5: hooks ─────────────────────────────────────────────────── */

    /* SSP-5 adds NO hook and NO tab. The cooperative surface is the front
       controller SSP-2 shipped; the review surface is the Cooperative offers
       tab that has existed since P4. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder', 'displayCustomerAccount'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.11.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.11.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 6: record the version, LAST ──────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'SSP-5 — cooperative product proposals; materialisation stays a manual employee act')) {
            $module->addUpgradeError('Upgrade 1.11.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.11.0 complete', ['schema' => $targetSchema]);

    return true;
}
