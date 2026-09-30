<?php
/**
 * TWIZA Solidarity — 1.56.0 → 1.57.0 (a showroom partner's sales statement,
 * shelf count and restock request — ADR-307).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 51 — FOUR TABLES: a count and its lines, a restock request    │
 * │  and its lines. Documents only: the ledger is corrected, and a        │
 * │  replenishment raised, by an employee. Nothing is sent.               │
 * └────────────────────────────────────────────────────────────────────────┘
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
function upgrade_module_1_57_0($module): bool
{
    $moduleVersion = '1.57.0';
    $targetSchema = '51';

    $db = Db::getInstance();
    $logger = new Logger();
    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    foreach (['ts_point_count', 'ts_point_count_line', 'ts_point_restock', 'ts_point_restock_line'] as $table) {
        if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
            $module->addUpgradeError('twizasolidarity 1.57.0: the definition of ' . $table . ' is missing from install.sql.');

            return false;
        }

        try {
            if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $m[0]), ';'))) {
                $module->addUpgradeError('twizasolidarity 1.57.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.57.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }
    }

    try {
        $tabs = new \Twiza\Solidarity\Infrastructure\Installation\TabInstaller($module->name);

        if (!$tabs->install(new \Twiza\Solidarity\Infrastructure\Installation\InstallJournal())) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.57.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.57.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.57.0: a showroom partner reads its sales, counts its shelves and asks for'
        . ' restock; an employee checks and decides (ADR-307). Nothing is sent.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'A showroom partner counts its shelves and asks for restock')) {
        $logger->error('twizasolidarity 1.57.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
