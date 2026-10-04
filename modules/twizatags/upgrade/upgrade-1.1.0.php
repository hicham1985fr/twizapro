<?php
/**
 * TWIZA Tags — 1.0.0 → 1.1.0 (ADR-328 §5: seasonal collections).
 *
 * One table, `ts_tag_season`, created if it is not there. No row is written:
 * which collection is seasonal, and when, is the owner's decision, made on
 * the main-tags screen. IDEMPOTENT.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_1_0($module): bool
{
    $sql = (string) @file_get_contents(dirname(__DIR__) . '/sql/install.sql');
    $at = strpos($sql, 'CREATE TABLE IF NOT EXISTS `PREFIX_ts_tag_season`');

    if ($at === false) {
        $module->addUpgradeError('twizatags 1.1.0: sql/install.sql has no ts_tag_season.');

        return false;
    }

    $statement = substr($sql, $at, (int) strpos($sql, ';', $at) - $at);
    $statement = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $statement);

    if (!Db::getInstance()->execute($statement)) {
        $module->addUpgradeError('twizatags 1.1.0: ' . Db::getInstance()->getMsgError());

        return false;
    }

    return true;
}
