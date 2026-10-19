<?php
/**
 * TWIZA Solidarity — schema 31 → 32 (P17-E4, the operational allocation decision).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE NEW TABLE. NOTHING IS BACKFILLED, AND THE ALLOCATOR INSTALLS      │
 * │  SWITCHED OFF.                                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NO BACKFILL
 *
 * The zero existing order-line assignments were all made by hand, by an
 * employee, through the P17-D0 back-office surface. Writing decision rows for
 * them would claim the solidarity policy chose those cooperatives, and it did
 * not — it had never run. A provenance table whose earliest rows are invented
 * is worse than one that starts empty, because it cannot be told apart from
 * one that is true.
 *
 * WHY THE SWITCH IS OFF
 *
 * `TS_ALLOCATION_OPERATIONAL_ENABLED` defaults to '0' and the pilot scope
 * defaults to empty, so upgrading changes no behaviour whatsoever. Both locks
 * must be opened deliberately, and opening only the first still allocates
 * nothing (§36, §38). There is no path that promotes an observing or shadowing
 * module to an allocating one.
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
function upgrade_module_1_22_0($module): bool
{
    $targetSchema = '32';
    $moduleVersion = '1.22.0';

    $db = Db::getInstance();
    $logger = new Logger();
    $prefix = _DB_PREFIX_;
    $engine = defined('_MYSQL_ENGINE_') ? _MYSQL_ENGINE_ : 'InnoDB';

    $sql = 'CREATE TABLE IF NOT EXISTS `' . $prefix . 'ts_allocation_decision` (
        `id_ts_allocation_decision` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `id_ts_allocation_opportunity` INT UNSIGNED NOT NULL,
        `id_order` INT UNSIGNED NOT NULL,
        `id_order_detail` INT UNSIGNED NOT NULL,
        `id_ts_order_line_assignment` INT UNSIGNED NULL DEFAULT NULL,
        `selected_id_ts_cooperative` INT UNSIGNED NULL DEFAULT NULL,
        `selected_id_ts_cooperative_product_offer` INT UNSIGNED NULL DEFAULT NULL,
        `policy_id` VARCHAR(64) NOT NULL,
        `policy_version` VARCHAR(48) NOT NULL,
        `policy_parameters` VARCHAR(255) NULL DEFAULT NULL,
        `snapshot_fingerprint` VARCHAR(32) NOT NULL,
        `candidate_count` INT UNSIGNED NOT NULL,
        `eligible_count` INT UNSIGNED NOT NULL,
        `competitive` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
        `outcome` VARCHAR(32) NOT NULL,
        `explanation` VARCHAR(255) NULL DEFAULT NULL,
        `attempt` TINYINT UNSIGNED NOT NULL DEFAULT 1,
        `fulfilment_execution_mode_snapshot` VARCHAR(32) NULL DEFAULT NULL,
        `created_by_actor_type` VARCHAR(24) NOT NULL,
        `created_by_actor_id` INT UNSIGNED NOT NULL DEFAULT 0,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id_ts_allocation_decision`),
        UNIQUE KEY `uq_ts_decision_assignment` (`id_ts_order_line_assignment`),
        KEY `idx_ts_decision_opportunity` (`id_ts_allocation_opportunity`),
        KEY `idx_ts_decision_line` (`id_order_detail`),
        KEY `idx_ts_decision_outcome` (`outcome`),
        KEY `idx_ts_decision_cooperative` (`selected_id_ts_cooperative`, `outcome`),
        KEY `idx_ts_decision_policy` (`policy_id`)
    ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4;';

    if (!$db->execute($sql)) {
        $logger->error('twizasolidarity 1.22.0: ts_allocation_decision could not be created.');

        return false;
    }

    /* Both locks closed. An upgrade must never be the thing that starts
       allocating, and a missing row already resolves to off — these are
       written so the state is visible in the configuration inventory rather
       than merely absent. */
    /* ADR-343 — OperationalAllocationGate::safeDefaults(), in literals: the
       gate left for twizaallocation. */
    foreach (['TS_ALLOCATION_OPERATIONAL_ENABLED' => '0', 'TS_ALLOCATION_OPERATIONAL_PILOT' => '',
              'TS_ALLOCATION_OPERATIONAL_MODES' => 'twiza_stock'] as $key => $value) {
        if (Configuration::get($key) === false) {
            Configuration::updateValue($key, $value);
        }
    }

    /* Recorded LAST, so a half-applied upgrade never claims to be complete. */
    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'P17-E4 — the operational allocation decision record')) {
        $logger->error('twizasolidarity 1.22.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
