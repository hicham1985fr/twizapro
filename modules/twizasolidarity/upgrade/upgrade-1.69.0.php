<?php
/**
 * TWIZA Solidarity — 1.68.0 → 1.69.0 (a point's weekly hours, proposed by its partner —
 * ADR-322).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 61 — ONE TABLE: the week an exposant or exploitant proposes    │
 * │  for its point; an employee applies it to ts_sales_point_hours or      │
 * │  declines it. Reviewed with the point's counts and restocks.           │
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
function upgrade_module_1_69_0($module): bool
{
    $moduleVersion = '1.69.0';
    $targetSchema = '61';

    $db = Db::getInstance();
    $logger = new Logger();
    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    foreach (['ts_point_hours_request'] as $table) {
        if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
            $module->addUpgradeError('twizasolidarity 1.69.0: the definition of ' . $table . ' is missing from install.sql.');

            return false;
        }

        try {
            if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $m[0]), ';'))) {
                $module->addUpgradeError('twizasolidarity 1.69.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.69.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }
    }

    try {
        $tabs = new \Twiza\Solidarity\Infrastructure\Installation\TabInstaller($module->name);

        if (!$tabs->install(new \Twiza\Solidarity\Infrastructure\Installation\InstallJournal())) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.69.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.69.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.69.0: a point\'s partner proposes its weekly hours; TWIZA applies them (ADR-322).');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'A point\'s weekly hours, proposed by its partner')) {
        $logger->error('twizasolidarity 1.69.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
