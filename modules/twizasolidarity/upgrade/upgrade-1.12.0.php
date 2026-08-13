<?php
/**
 * TWIZA Solidarity — schema 21 → 22 (P17-B, the real allocation opportunity record).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE NEW TABLES. NOTHING IS BACKFILLED, AND NOTHING EXISTING IS      │
 * │  READ, WRITTEN OR MOVED.                                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NO BACKFILL, WHEN 602 REAL ORDERS ALREADY EXIST
 *
 * A pre-P17-B order has no record of which cooperatives were eligible at the
 * moment it was placed, and it cannot be reconstructed: offers, cooperative
 * statuses and stock have all moved since. Deriving a candidate pool from
 * today's rows would invent a past, and P17-C's entire argument is that
 * fairness recomputed from mutable rows is not evidence.
 *
 * So fairness history starts when observation starts (ADR-227). Analysing the
 * historical orders is a separate, governed decision — not a silent migration
 * step that manufactures seller assignments nobody ever made.
 *
 * THE OBSERVER IS INSTALLED SWITCHED OFF. `TS_ALLOCATION_OBSERVATION_MODE`
 * defaults to `off`, so upgrading changes no behaviour at all until somebody
 * deliberately turns it on.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Domain\Allocation\ObservationMode;
use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Persistence\AllocationOpportunityRepository;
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
function upgrade_module_1_12_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.12.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '22';
    $moduleVersion = '1.12.0';

    $opportunity = _DB_PREFIX_ . AllocationOpportunityRepository::TABLE;
    $candidate = _DB_PREFIX_ . AllocationOpportunityRepository::TABLE_CANDIDATE;
    $shadow = _DB_PREFIX_ . AllocationOpportunityRepository::TABLE_SHADOW;

    /* ── Step 0: an opportunity points at an offer and a cooperative ───── */

    foreach ([_DB_PREFIX_ . 'ts_cooperative' => 'cooperatives',
              _DB_PREFIX_ . 'ts_cooperative_product_offer' => 'cooperative offers'] as $required => $label) {
        if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($required) . '\'')) {
            $module->addUpgradeError('Upgrade 1.12.0: ' . $required . ' is missing. '
                . 'A candidate is a cooperative with an offer; ' . $label . ' must exist first.');

            return false;
        }
    }

    /* ── Step 1: the three tables, each only when absent ───────────────── */

    $ddl = [
        $opportunity => 'CREATE TABLE IF NOT EXISTS `' . $opportunity . '` (
              `id_ts_allocation_opportunity` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `source_type` VARCHAR(24) NOT NULL,
              `id_order` INT UNSIGNED NULL DEFAULT NULL,
              `id_order_detail` INT UNSIGNED NULL DEFAULT NULL,
              `id_cart` INT UNSIGNED NULL DEFAULT NULL,
              `id_product` INT UNSIGNED NOT NULL,
              `id_product_attribute` INT UNSIGNED NOT NULL DEFAULT 0,
              `requested_quantity` INT UNSIGNED NOT NULL DEFAULT 1,
              `line_value_tax_excl` DECIMAL(20,6) NOT NULL DEFAULT 0.000000,
              `currency_iso` VARCHAR(3) NOT NULL DEFAULT \'MAD\',
              `customer_id_country` INT UNSIGNED NULL DEFAULT NULL,
              `customer_id_state` INT UNSIGNED NULL DEFAULT NULL,
              `customer_postcode` VARCHAR(16) NULL DEFAULT NULL,
              `customer_region_resolved` INT UNSIGNED NULL DEFAULT NULL,
              `locality_resolution` VARCHAR(24) NOT NULL DEFAULT \'unresolved\',
              `candidate_count` INT UNSIGNED NOT NULL DEFAULT 0,
              `eligible_count` INT UNSIGNED NOT NULL DEFAULT 0,
              `serveable_count` INT UNSIGNED NOT NULL DEFAULT 0,
              `observation_mode` VARCHAR(16) NOT NULL,
              `observation_policy_version` VARCHAR(48) NOT NULL,
              `eligibility_policy_version` VARCHAR(48) NOT NULL,
              `integration_version` VARCHAR(48) NOT NULL,
              `stage` VARCHAR(24) NOT NULL DEFAULT \'demand_seen\',
              `demand_seen_at` DATETIME NOT NULL,
              `confirmed_at` DATETIME NULL DEFAULT NULL,
              `cancelled_at` DATETIME NULL DEFAULT NULL,
              `delivered_at` DATETIME NULL DEFAULT NULL,
              `outcome_order_state` INT UNSIGNED NULL DEFAULT NULL,
              `operation_key` VARCHAR(64) NOT NULL,
              `created_at` DATETIME NOT NULL,
              PRIMARY KEY (`id_ts_allocation_opportunity`),
              UNIQUE KEY `uq_ts_opportunity_operation` (`operation_key`),
              KEY `idx_ts_opportunity_order` (`id_order`, `id_order_detail`),
              KEY `idx_ts_opportunity_product` (`id_product`, `id_product_attribute`),
              KEY `idx_ts_opportunity_stage` (`stage`, `demand_seen_at`),
              KEY `idx_ts_opportunity_seen` (`demand_seen_at`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

        $candidate => 'CREATE TABLE IF NOT EXISTS `' . $candidate . '` (
              `id_ts_allocation_candidate` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_ts_allocation_opportunity` INT UNSIGNED NOT NULL,
              `id_ts_cooperative` INT UNSIGNED NOT NULL,
              `id_ts_cooperative_product_offer` INT UNSIGNED NOT NULL,
              `is_eligible` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
              `eligibility_reason` VARCHAR(48) NULL DEFAULT NULL,
              `outcome` VARCHAR(32) NOT NULL,
              `outcome_reason` VARCHAR(48) NULL DEFAULT NULL,
              `snapshot_purchase_price` DECIMAL(20,6) NULL DEFAULT NULL,
              `snapshot_supply_mode` VARCHAR(24) NULL DEFAULT NULL,
              `snapshot_minimum_quantity` INT UNSIGNED NULL DEFAULT NULL,
              `snapshot_maximum_quantity` INT UNSIGNED NULL DEFAULT NULL,
              `snapshot_preparation_days_min` INT UNSIGNED NULL DEFAULT NULL,
              `snapshot_preparation_days_max` INT UNSIGNED NULL DEFAULT NULL,
              `snapshot_declared_capacity` INT UNSIGNED NULL DEFAULT NULL,
              `snapshot_capacity_period` VARCHAR(16) NULL DEFAULT NULL,
              `snapshot_sellable_stock` INT UNSIGNED NULL DEFAULT NULL,
              `snapshot_seller_region` INT UNSIGNED NULL DEFAULT NULL,
              `locality_fact` VARCHAR(24) NOT NULL DEFAULT \'unresolved\',
              `prior_opportunity_count` INT UNSIGNED NOT NULL DEFAULT 0,
              `prior_serveable_count` INT UNSIGNED NOT NULL DEFAULT 0,
              `enumeration_order` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
              `created_at` DATETIME NOT NULL,
              PRIMARY KEY (`id_ts_allocation_candidate`),
              UNIQUE KEY `uq_ts_candidate_offer` (`id_ts_allocation_opportunity`, `id_ts_cooperative_product_offer`),
              KEY `idx_ts_candidate_cooperative` (`id_ts_cooperative`, `is_eligible`),
              KEY `idx_ts_candidate_outcome` (`outcome`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

        $shadow => 'CREATE TABLE IF NOT EXISTS `' . $shadow . '` (
              `id_ts_allocation_shadow` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_ts_allocation_opportunity` INT UNSIGNED NOT NULL,
              `policy_id` VARCHAR(48) NOT NULL,
              `policy_version` VARCHAR(48) NOT NULL,
              `policy_parameters` VARCHAR(255) NULL DEFAULT NULL,
              `would_select_id_ts_cooperative` INT UNSIGNED NULL DEFAULT NULL,
              `outcome` VARCHAR(32) NOT NULL,
              `explanation` VARCHAR(255) NULL DEFAULT NULL,
              `created_at` DATETIME NOT NULL,
              PRIMARY KEY (`id_ts_allocation_shadow`),
              UNIQUE KEY `uq_ts_shadow_policy` (`id_ts_allocation_opportunity`, `policy_id`),
              KEY `idx_ts_shadow_policy` (`policy_id`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',
    ];

    foreach ($ddl as $table => $statement) {
        try {
            $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

            if (!is_array($exists) || $exists === []) {
                if (!$db->execute($statement)) {
                    $module->addUpgradeError('Upgrade 1.12.0: ' . $table . ' could not be created.');

                    return false;
                }
            }

            if (!$db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'')) {
                $module->addUpgradeError('Upgrade 1.12.0: ' . $table . ' is missing after creation.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('Upgrade 1.12.0: creating ' . $table . ' threw ' . $e->getMessage());

            return false;
        }
    }

    /* ── Step 2: the idempotency guarantee is the DATABASE'S ───────────── */

    try {
        foreach ([[$opportunity, 'uq_ts_opportunity_operation', 'one opportunity per source event'],
                  [$candidate, 'uq_ts_candidate_offer', 'one candidate row per offer per opportunity'],
                  [$shadow, 'uq_ts_shadow_policy', 'one shadow result per policy per opportunity']] as $check) {
            [$table, $index, $rule] = $check;
            $rows = $db->executeS(
                'SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'' . pSQL($index) . '\'');

            if (!is_array($rows) || $rows === []) {
                $module->addUpgradeError('Upgrade 1.12.0: the index enforcing "' . $rule . '" is missing.');

                return false;
            }

            if ((int) $rows[0]['Non_unique'] !== 0) {
                $module->addUpgradeError('Upgrade 1.12.0: the index enforcing "' . $rule
                    . '" exists but is not unique.');

                return false;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.12.0: verifying the idempotency guards threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 3: NO BACKFILL ───────────────────────────────────────────── */

    /* There is deliberately no step that walks `ps_orders`. 602 real orders
       keep zero opportunities, which is the truth: nobody recorded who was
       eligible when they were placed, and nobody can now (ADR-227). */

    /* ── Step 4: the observer is installed OFF ─────────────────────────── */

    if (\Configuration::get('TS_ALLOCATION_OBSERVATION_MODE') === false) {
        \Configuration::updateValue('TS_ALLOCATION_OBSERVATION_MODE', ObservationMode::OFF);
    }

    if (\Configuration::get('TS_ALLOCATION_SHADOW_POLICIES') === false) {
        \Configuration::updateValue('TS_ALLOCATION_SHADOW_POLICIES', '0');
    }

    /* ── Step 5: tabs (idempotent) ─────────────────────────────────────── */

    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install($journal)) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError($error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.12.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    /* ── Step 6: hooks ─────────────────────────────────────────────────── */

    /* P17-B adds ONE hook — the order's state changing, which is how the
       shop tells us an opportunity was confirmed or cancelled. It reads;
       it never writes an order. */
    foreach (['actionValidateOrder', 'displayProductAdditionalInfo',
              'actionQuickOrderBeforeValidateOrder', 'displayCustomerAccount',
              'actionOrderStatusPostUpdate'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook)) {
                if (!$module->registerHook($hook)) {
                    $logger->error('Upgrade 1.12.0 could not register a hook', ['hook' => $hook]);
                }
            }
        } catch (\Throwable $e) {
            $logger->error('Upgrade 1.12.0 hook registration threw', ['hook' => $hook]);
        }
    }

    /* ── Step 7: record the version, LAST ──────────────────────────────── */

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P17-B — the real allocation opportunity record; observation only, no assignment')) {
            $module->addUpgradeError('Upgrade 1.12.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.12.0 complete', ['schema' => $targetSchema]);

    return true;
}
