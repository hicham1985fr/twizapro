<?php
/**
 * TWIZA Solidarity — 1.57.0 → 1.58.0 (an agrégateur's network of producers —
 * ADR-308).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 52 — `ts_partner_network`, and `purpose` on the producer file. │
 * │                                                                        │
 * │  The agrégateur sends the same producer file a référenceur sends; an   │
 * │  employee verifies the producer and, accepting, LINKS it to the        │
 * │  network. Existing files are référenceurs', so `purpose` defaults to   │
 * │  « referral ». No allocation: the allocator stays off. Nothing sent.   │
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
function upgrade_module_1_58_0($module): bool
{
    $moduleVersion = '1.58.0';
    $targetSchema = '52';

    $db = Db::getInstance();
    $logger = new Logger();
    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_ts_partner_network` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
        $module->addUpgradeError('twizasolidarity 1.58.0: the definition of ts_partner_network is missing from install.sql.');

        return false;
    }

    try {
        if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $m[0]), ';'))) {
            $module->addUpgradeError('twizasolidarity 1.58.0: ts_partner_network could not be created.');

            return false;
        }

        $table = _DB_PREFIX_ . 'ts_referral_submission';
        $has = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'purpose\'');

        if ((!is_array($has) || $has === [])
            && !$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `purpose` VARCHAR(16) NOT NULL DEFAULT \'referral\' AFTER `status`')) {
            $module->addUpgradeError('twizasolidarity 1.58.0: ts_referral_submission.purpose could not be added.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.58.0: ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.58.0: an agrégateur\'s producers, each verified by TWIZA before it is linked'
        . ' (ADR-308). No allocation; nothing is sent.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'An agrégateur\'s network of producers')) {
        $logger->error('twizasolidarity 1.58.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
