<?php
/**
 * TWIZA Solidarity — 1.66.0 → 1.67.0 (an answer a producer gave by
 * telephone, recorded by an employee — ADR-320).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 60 — maker_partner_id on the maker declaration and on the      │
 * │  offer, and the declaration's proof columns made nullable: a network   │
 * │  producer TWIZA verified needs no invoice.                             │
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
function upgrade_module_1_68_0($module): bool
{
    $moduleVersion = '1.68.0';
    $targetSchema = '60';
    $db = Db::getInstance();
    $alters = [
        ['ts_offer_maker_declaration', 'maker_partner_id', 'ADD COLUMN `maker_partner_id` INT UNSIGNED NULL DEFAULT NULL AFTER `id_ts_cooperative_product_offer`'],
        ['ts_cooperative_product_offer', 'maker_partner_id', 'ADD COLUMN `maker_partner_id` INT UNSIGNED NULL DEFAULT NULL AFTER `maker_name`'],
    ];

    foreach ($alters as [$table, $column, $alter]) {
        $has = $db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . $table . '` LIKE \'' . $column . '\'');

        if ((!is_array($has) || $has === []) && !$db->execute('ALTER TABLE `' . _DB_PREFIX_ . $table . '` ' . $alter)) {
            $module->addUpgradeError('twizasolidarity 1.68.0: ' . $table . '.' . $column . ' could not be added.');

            return false;
        }
    }

    /* The proof becomes optional: re-declaring a column NULL is idempotent. */
    try {
        $db->execute('ALTER TABLE `' . _DB_PREFIX_ . 'ts_offer_maker_declaration`
            MODIFY `proof_stored_name` VARCHAR(64) NULL DEFAULT NULL,
            MODIFY `proof_original_name` VARCHAR(255) NULL DEFAULT NULL,
            MODIFY `proof_mime_type` VARCHAR(100) NULL DEFAULT NULL,
            MODIFY `proof_size_bytes` INT UNSIGNED NULL DEFAULT NULL,
            MODIFY `proof_sha256` CHAR(64) NULL DEFAULT NULL');
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.68.0: the proof columns could not be made optional — ' . $e->getMessage());

        return false;
    }

    (new Logger())->info('twizasolidarity 1.68.0: an agrégateur names the producer of its network that makes each offer;'
        . ' TWIZA records it (ADR-321).');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'An agrégateur names a producer of its network on each offer')) {
        (new Logger())->error('twizasolidarity 1.68.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}