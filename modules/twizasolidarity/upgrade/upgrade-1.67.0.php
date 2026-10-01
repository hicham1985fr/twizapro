<?php
/**
 * TWIZA Solidarity — 1.66.0 → 1.67.0 (an answer a producer gave by
 * telephone, recorded by an employee — ADR-320).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 59 — THREE COLUMNS on ts_supply_call_answer: who recorded it,  │
 * │  through what it was received, and when. Nullable: every answer a      │
 * │  producer wrote itself has none.                                       │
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
function upgrade_module_1_67_0($module): bool
{
    $moduleVersion = '1.67.0';
    $targetSchema = '59';
    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'ts_supply_call_answer';

    foreach ([
        'recorded_by_employee' => 'INT UNSIGNED NULL DEFAULT NULL AFTER `answered_by_customer`',
        'received_via' => 'VARCHAR(16) NULL DEFAULT NULL AFTER `recorded_by_employee`',
        'received_on' => 'DATE NULL DEFAULT NULL AFTER `received_via`',
    ] as $column => $definition) {
        $has = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . $column . '\'');

        if (is_array($has) && $has !== []) {
            continue;
        }

        try {
            if (!$db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition)) {
                $module->addUpgradeError('twizasolidarity 1.67.0: ts_supply_call_answer.' . $column . ' could not be added.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.67.0: ts_supply_call_answer.' . $column . ' — ' . $e->getMessage());

            return false;
        }
    }

    (new Logger())->info('twizasolidarity 1.67.0: an employee records a producer\'s answer received by telephone,'
        . ' WhatsApp or a visit, with the channel and the date (ADR-320).');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'An answer recorded for a producer by an employee')) {
        (new Logger())->error('twizasolidarity 1.67.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}