<?php
/**
 * TWIZA Solidarity — 1.53.0 → 1.54.0 (« who makes it? » on a proposal).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 48 — ONE NULLABLE COLUMN, NO TABLE.                            │
 * │                                                                        │
 * │  `ts_product_proposal.proposed_maker_name`. A revendeur or an          │
 * │  agrégateur supplies what others make, and until now its proposal      │
 * │  could not say who: the maker was recorded once per PARTNER            │
 * │  (`ts_cooperative.actual_producer_name`), which cannot name the two    │
 * │  workshops one revendeur buys from. It is required when such a         │
 * │  partner SUBMITS, and stays empty for a partner that makes what it     │
 * │  proposes. Existing proposals are not touched.                         │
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
function upgrade_module_1_54_0($module): bool
{
    $moduleVersion = '1.54.0';
    $targetSchema = '48';

    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'ts_product_proposal';
    $has = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'proposed_maker_name\'');

    if (!is_array($has) || $has === []) {
        try {
            if (!$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `proposed_maker_name` VARCHAR(160) NULL DEFAULT NULL'
                . ' AFTER `cooperative_reference`')) {
                $module->addUpgradeError('twizasolidarity 1.54.0: ts_product_proposal.proposed_maker_name could not be added.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.54.0: ts_product_proposal.proposed_maker_name — ' . $e->getMessage());

            return false;
        }

        $has = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'proposed_maker_name\'');

        if (!is_array($has) || $has === []) {
            $module->addUpgradeError('twizasolidarity 1.54.0: ts_product_proposal.proposed_maker_name is absent after ALTER.');

            return false;
        }
    }

    (new Logger())->info('twizasolidarity 1.54.0: a proposal from a revendeur or an agrégateur names who makes the product.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'A product proposal names its maker')) {
        (new Logger())->error('twizasolidarity 1.54.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
