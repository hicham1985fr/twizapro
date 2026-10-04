<?php
/**
 * TWIZA Badges — 1.2.0 → 1.3.0 (ADR-327 §4: a badge may tip the allocation
 * towards its holder, within a near-tie band, for one category or for all).
 *
 * Two columns, both off by default: nothing is preferred until an employee
 * marks a badge. IDEMPOTENT: each column is added only when missing.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_3_0($module): bool
{
    $db = Db::getInstance();
    $table = bqSQL(_DB_PREFIX_ . 'ts_badge');
    $columns = [
        'allocation_preference' => 'TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `gates_suppliers`',
        'preference_category' => 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER `allocation_preference`',
    ];

    foreach ($columns as $name => $definition) {
        $exists = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($name) . '\'');

        if (is_array($exists) && $exists !== []) {
            continue;
        }

        if (!$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `' . bqSQL($name) . '` ' . $definition)) {
            return false;
        }
    }

    return true;
}
