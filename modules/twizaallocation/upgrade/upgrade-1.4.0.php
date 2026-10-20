<?php
/**
 * TWIZA Allocation — 1.3.0 → 1.4.0 (publishing and activating policies, ADR-344 step 6).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE COLUMN. NOTHING IS PUBLISHED OR ACTIVATED.                         │
 * │                                                                         │
 * │  ts_allocation_policy_activation gets `deactivation_reason`, so taking  │
 * │  a version out of force says why, as putting it in force already does.  │
 * │  SOLIDARITY_V1 stays the default policy's active version.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IDEMPOTENT: the column is added only when absent.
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
function upgrade_module_1_4_0($module): bool
{
    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'ts_allocation_policy_activation';
    $exists = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'deactivation_reason\'');

    if (!$exists && !$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `deactivation_reason` TEXT NULL AFTER `deactivated_at`')) {
        $module->addUpgradeError('twizaallocation 1.4.0: deactivation_reason could not be added: ' . $db->getMsgError());

        return false;
    }

    return true;
}
