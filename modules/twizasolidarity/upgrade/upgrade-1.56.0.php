<?php
/**
 * TWIZA Solidarity — 1.55.0 → 1.56.0 (a supplier answers a supply request —
 * ADR-306).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 50 — ONE TABLE, `ts_assignment_response`.                      │
 * │                                                                        │
 * │  A supplier says « I will supply it », « by another date » or « I     │
 * │  cannot, because… ». The answer is a document; an employee applies it │
 * │  to the assignment (accepted / declined). SSP-6 stays closed on the   │
 * │  order chain. Nothing is sent outward.                                │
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
function upgrade_module_1_56_0($module): bool
{
    $moduleVersion = '1.56.0';
    $targetSchema = '50';

    $db = Db::getInstance();
    $logger = new Logger();
    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_ts_assignment_response` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
        $module->addUpgradeError('twizasolidarity 1.56.0: the definition of ts_assignment_response is missing from install.sql.');

        return false;
    }

    try {
        if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $m[0]), ';'))) {
            $module->addUpgradeError('twizasolidarity 1.56.0: ts_assignment_response could not be created.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.56.0: ts_assignment_response — ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.56.0: a supplier answers a supply request; an employee applies the answer (ADR-306). Nothing is sent.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'A supplier answers a supply request')) {
        $logger->error('twizasolidarity 1.56.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
