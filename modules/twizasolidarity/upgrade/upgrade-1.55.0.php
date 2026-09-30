<?php
/**
 * TWIZA Solidarity — 1.54.0 → 1.55.0 (a référenceur sends a producer's file —
 * ADR-305).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 49 — ONE TABLE, `ts_referral_submission`.                      │
 * │                                                                        │
 * │  Until now a référenceur could only READ the partners TWIZA had        │
 * │  recorded as its referrals. It now sends the file itself; an employee │
 * │  accepts it (linking the partner it created), refuses it with a       │
 * │  reason, or finds it already known. Nothing is sent outward.          │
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
function upgrade_module_1_55_0($module): bool
{
    $moduleVersion = '1.55.0';
    $targetSchema = '49';

    $db = Db::getInstance();
    $logger = new Logger();
    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_ts_referral_submission` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
        $module->addUpgradeError('twizasolidarity 1.55.0: the definition of ts_referral_submission is missing from install.sql.');

        return false;
    }

    try {
        if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $m[0]), ';'))) {
            $module->addUpgradeError('twizasolidarity 1.55.0: ts_referral_submission could not be created.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.55.0: ts_referral_submission — ' . $e->getMessage());

        return false;
    }

    try {
        $tabs = new \Twiza\Solidarity\Infrastructure\Installation\TabInstaller($module->name);

        if (!$tabs->install(new \Twiza\Solidarity\Infrastructure\Installation\InstallJournal())) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.55.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.55.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.55.0: a référenceur sends a producer\'s file; TWIZA accepts, refuses or finds it'
        . ' already known (ADR-305). Nothing is sent.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'A référenceur sends a producer\'s file')) {
        $logger->error('twizasolidarity 1.55.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
