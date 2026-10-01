<?php
/**
 * TWIZA Solidarity — 1.65.0 → 1.66.0 (a producer's speciality, declared then checked —
 * ADR-318).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 58 — ONE TABLE: a producer proposes to add or remove a         │
 * │  catalogue category; an employee approves it into ts_cooperative_      │
 * │  category, the list that counts. No tab: it is reviewed with profiles. │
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
function upgrade_module_1_66_0($module): bool
{
    $moduleVersion = '1.66.0';
    $targetSchema = '58';

    $db = Db::getInstance();
    $logger = new Logger();
    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    foreach (['ts_speciality_declaration'] as $table) {
        if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
            $module->addUpgradeError('twizasolidarity 1.66.0: the definition of ' . $table . ' is missing from install.sql.');

            return false;
        }

        try {
            if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $m[0]), ';'))) {
                $module->addUpgradeError('twizasolidarity 1.66.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.66.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }
    }

    try {
        $tabs = new \Twiza\Solidarity\Infrastructure\Installation\TabInstaller($module->name);

        if (!$tabs->install(new \Twiza\Solidarity\Infrastructure\Installation\InstallJournal())) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.66.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.66.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.66.0: a producer declares its specialities by catalogue category; TWIZA approves them;'
        . ' a product put out outside them is warned about (ADR-318). Nothing is sent.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'A producer\'s speciality, declared then checked')) {
        $logger->error('twizasolidarity 1.66.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
