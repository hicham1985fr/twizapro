<?php
/**
 * Upgrade script to version 1.5.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_5_0($module)
{
    // Ensure transition rules table exists
    $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'order_workflow_transition_rule` (
        `id_rule` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
        `id_phase_from` INT(11) UNSIGNED NOT NULL,
        `id_phase_to` INT(11) UNSIGNED NOT NULL,
        `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
        PRIMARY KEY (`id_rule`),
        UNIQUE KEY `idx_transition` (`id_phase_from`, `id_phase_to`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';

    if (!Db::getInstance()->execute($sql)) {
        return false;
    }

    // Add missing columns if upgrading from earlier version
    $columns = Db::getInstance()->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'order_workflow_phase`');
    $columnNames = array_column($columns, 'Field');

    if (!in_array('is_error', $columnNames)) {
        Db::getInstance()->execute(
            'ALTER TABLE `' . _DB_PREFIX_ . 'order_workflow_phase`
             ADD `is_error` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `is_final`'
        );
    }

    // Register new hooks
    $module->registerHook('displayAdminOrderMain');
    $module->registerHook('displayAdminOrderSide');

    return true;
}
