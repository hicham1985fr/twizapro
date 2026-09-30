<?php
/**
 * TWIZA Solidarity — 1.58.0 → 1.59.0 (who makes an intermediary's products,
 * per offer, with proof of provenance — ADR-309).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 53 — `ts_offer_maker_declaration`, and three columns on the     │
 * │  offer: `maker_name`, `production_type`, `maker_verified_at`, written  │
 * │  by the employee who approves a declaration. Nothing is sent.          │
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
function upgrade_module_1_59_0($module): bool
{
    $moduleVersion = '1.59.0';
    $targetSchema = '53';

    $db = Db::getInstance();
    $logger = new Logger();
    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_ts_offer_maker_declaration` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
        $module->addUpgradeError('twizasolidarity 1.59.0: the definition of ts_offer_maker_declaration is missing from install.sql.');

        return false;
    }

    try {
        if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $m[0]), ';'))) {
            $module->addUpgradeError('twizasolidarity 1.59.0: ts_offer_maker_declaration could not be created.');

            return false;
        }

        $table = _DB_PREFIX_ . 'ts_cooperative_product_offer';
        $after = 'notes_internal';

        foreach (['maker_name' => 'VARCHAR(160)', 'production_type' => 'VARCHAR(16)', 'maker_verified_at' => 'DATETIME'] as $column => $type) {
            $has = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

            if ((!is_array($has) || $has === [])
                && !$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $type . ' NULL DEFAULT NULL AFTER `' . $after . '`')) {
                $module->addUpgradeError('twizasolidarity 1.59.0: ts_cooperative_product_offer.' . $column . ' could not be added.');

                return false;
            }

            $after = $column;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.59.0: ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.59.0: an intermediary declares who makes each product, with proof; an employee records it on the offer (ADR-309).');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'Who makes an intermediary product, per offer, with proof')) {
        $logger->error('twizasolidarity 1.59.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
