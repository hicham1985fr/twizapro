<?php
/**
 * TWIZA Badges — 1.6.0 → 1.7.0 (2026-10-12): a badge may be issued by an
 * institution, and then hangs on the product's photo as a medal, once
 * verified, with the institution's short name on it.
 *
 * Two columns, both empty by default: no badge is institutional until an
 * employee marks it. Schema only — which badges are institutional is a
 * catalogue decision, made on the badges screen. IDEMPOTENT: each column is
 * added only when missing.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_7_0($module): bool
{
    $db = Db::getInstance();
    $columns = [
        'ts_badge' => ['institutional', 'TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `requestable`'],
        'ts_badge_lang' => ['institution', 'VARCHAR(24) NOT NULL DEFAULT \'\' AFTER `short_description`'],
    ];

    foreach ($columns as $table => [$name, $definition]) {
        $table = bqSQL(_DB_PREFIX_ . $table);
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
