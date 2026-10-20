<?php
/**
 * TWIZA Allocation — 1.1.0 → 1.2.0 (TWIZA's factors get their screen, ADR-344 step 3).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE TABLE, TWO COLUMNS, ONE SCREEN. NO VALUE IS WRITTEN.              │
 * │                                                                         │
 * │  ts_allocation_factor_value_log (append-only), the optional bounds of  │
 * │  a numeric factor, and the « Facteurs de répartition » screen. No      │
 * │  factor exists yet: TWIZA names its own. The allocator still runs the  │
 * │  frozen V1 and stays OFF.                                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IDEMPOTENT: IF NOT EXISTS, columns added only when absent, the tab updated
 * in place.
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param TwizaAllocation $module
 */
function upgrade_module_1_2_0($module): bool
{
    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'ts_allocation_factor';

    foreach (['min_value' => 'AFTER `default_value`', 'max_value' => 'AFTER `min_value`'] as $column => $after) {
        $exists = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

        if (!$exists && !$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` DECIMAL(20,6) NULL DEFAULT NULL ' . $after)) {
            $module->addUpgradeError('twizaallocation 1.2.0: ' . $column . ' could not be added: ' . $db->getMsgError());

            return false;
        }
    }

    if (!$module->installTables() || !$module->installFactorsTab()) {
        $module->addUpgradeError('twizaallocation 1.2.0: ' . implode(' ', (array) $module->getErrors()));

        return false;
    }

    return true;
}
