<?php
/**
 * TWIZA Solidarity — 1.60.0 → 1.61.0 (a producer asks for an advance —
 * ADR-312).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 55 — ONE TABLE: an advance asked, decided, paid, deducted.     │
 * │  The money stays on the statement; no balance is stored. Nothing is    │
 * │  sent: the producer reads the decision in its space.                   │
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
function upgrade_module_1_61_0($module): bool
{
    $moduleVersion = '1.61.0';
    $targetSchema = '55';

    $db = Db::getInstance();
    $logger = new Logger();
    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    foreach (['ts_advance_request'] as $table) {
        if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
            $module->addUpgradeError('twizasolidarity 1.61.0: the definition of ' . $table . ' is missing from install.sql.');

            return false;
        }

        try {
            if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $m[0]), ';'))) {
                $module->addUpgradeError('twizasolidarity 1.61.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.61.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }
    }

    try {
        $tabs = new \Twiza\Solidarity\Infrastructure\Installation\TabInstaller($module->name);

        if (!$tabs->install(new \Twiza\Solidarity\Infrastructure\Installation\InstallJournal())) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.61.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.61.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.61.0: an artisan or a production unit asks for an advance against what TWIZA'
        . ' ordered; TWIZA decides, pays by hand and deducts it on a statement (ADR-312). Nothing is sent.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'A producer asks for an advance')) {
        $logger->error('twizasolidarity 1.61.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
