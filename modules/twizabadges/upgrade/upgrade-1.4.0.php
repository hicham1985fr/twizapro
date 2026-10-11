<?php
/**
 * TWIZA Badges — 1.3.0 → 1.4.0 (owner, 2026-10-11: a partner asks for a badge
 * from its space, choosing it from a list the administration keeps, and
 * fills the boxes that badge asks for).
 *
 * One column (`requestable`, off: nothing is requestable until an employee
 * says so) and four tables, created by the same file a fresh install runs.
 * IDEMPOTENT: the column only when missing, the tables IF NOT EXISTS.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_4_0($module): bool
{
    $db = Db::getInstance();
    $table = bqSQL(_DB_PREFIX_ . 'ts_badge');
    $exists = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'requestable\'');

    if ((!is_array($exists) || $exists === [])
        && !$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `requestable` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `preference_category`')) {
        return false;
    }

    $sql = (string) @file_get_contents(dirname(__DIR__) . '/sql/install.sql');
    $sql = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sql);

    foreach (preg_split('/;\s*[\r\n]+/', $sql) as $statement) {
        $statement = trim($statement);

        if ($statement === '' || stripos($statement, 'CREATE TABLE IF NOT EXISTS') === false) {
            continue;
        }

        if (!$db->execute($statement)) {
            return false;
        }
    }

    return true;
}
