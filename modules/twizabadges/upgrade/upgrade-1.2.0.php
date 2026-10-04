<?php
/**
 * TWIZA Badges — 1.1.0 → 1.2.0 (ADR-327 §4: a product's badge may require
 * the same badge on whoever supplies it).
 *
 * One column, `ts_badge.gates_suppliers`, default 0: every existing badge
 * gates nothing, so nothing changes until an employee ticks it on a badge.
 *
 * IDEMPOTENT: the column is added only when missing.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_2_0($module): bool
{
    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'ts_badge';
    $exists = $db->executeS('SHOW COLUMNS FROM `' . bqSQL($table) . '` LIKE \'gates_suppliers\'');

    if (is_array($exists) && $exists !== []) {
        return true;
    }

    return (bool) $db->execute('ALTER TABLE `' . bqSQL($table) . '`
        ADD COLUMN `gates_suppliers` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `asserts_maker`');
}
