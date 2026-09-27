<?php
/**
 * TWIZA Solidarity — 1.48.0 → 1.49.0 (the three partner roles that supply nothing).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 43 → 44. THREE COLUMNS, NO TABLE, NO MONEY.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Profils Twiza.xlsx names seven partner roles. Wave F built four; the
 * référenceur, the vendeur exposant and the exploitant were refused because
 * nothing in the module could READ them — they supply nothing, and their pay
 * is the commission the owner deferred (« ليس الآن », 2026-09-27).
 *
 * The owner asked on 2026-09-27 for the roles, and for each to have its own
 * space, without commission. What makes them readable is two facts the
 * reference file itself asks TWIZA to record:
 *
 *   ts_cooperative.referred_by_partner_id / referred_at
 *        « enregistrer l'origine du référencement » — the référenceur's space
 *        lists the partners it brought.
 *   ts_sales_point.operator_partner_id
 *        the partner who runs a point when TWIZA does not — the vendeur
 *        exposant's or the exploitant's space shows that point.
 *
 * No commission column, no balance, no payout: SSP_BOUNDARIES §3 stands.
 *
 * IDEMPOTENT: every column is looked for before it is added.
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
function upgrade_module_1_49_0($module): bool
{
    $moduleVersion = '1.49.0';
    $targetSchema = '44';

    $db = Db::getInstance();
    $logger = new Logger();
    $cooperative = _DB_PREFIX_ . 'ts_cooperative';
    $salesPoint = _DB_PREFIX_ . 'ts_sales_point';

    $columns = [
        $cooperative => [
            'referred_by_partner_id' =>
                'ALTER TABLE `' . $cooperative . '`
                   ADD COLUMN `referred_by_partner_id` INT UNSIGNED NULL DEFAULT NULL
                   AFTER `actual_producer_partner_id`,
                   ADD KEY `idx_ts_cooperative_referrer` (`referred_by_partner_id`)',
            'referred_at' =>
                'ALTER TABLE `' . $cooperative . '`
                   ADD COLUMN `referred_at` DATETIME NULL DEFAULT NULL
                   AFTER `referred_by_partner_id`',
        ],
        $salesPoint => [
            'operator_partner_id' =>
                'ALTER TABLE `' . $salesPoint . '`
                   ADD COLUMN `operator_partner_id` INT UNSIGNED NULL DEFAULT NULL
                   AFTER `active`,
                   ADD KEY `idx_ts_sales_point_operator` (`operator_partner_id`)',
        ],
    ];

    foreach ($columns as $table => $definitions) {
        foreach ($definitions as $column => $sql) {
            try {
                $has = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

                if (is_array($has) && $has !== []) {
                    continue;
                }

                if (!$db->execute($sql)) {
                    $module->addUpgradeError('twizasolidarity 1.49.0: ' . $table . '.' . $column . ' could not be added.');

                    return false;
                }
            } catch (\Throwable $e) {
                $module->addUpgradeError('twizasolidarity 1.49.0: ' . $table . '.' . $column . ' — ' . $e->getMessage());

                return false;
            }
        }
    }

    /* Looked at, not inferred from the absence of an error. */
    foreach ($columns as $table => $definitions) {
        foreach (array_keys($definitions) as $column) {
            $has = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

            if (!is_array($has) || $has === []) {
                $module->addUpgradeError('twizasolidarity 1.49.0: ' . $table . '.' . $column . ' is absent after ALTER.');

                return false;
            }
        }
    }

    $logger->info('twizasolidarity 1.49.0: référenceur, vendeur exposant and exploitant are'
        . ' partner kinds; referred_by_partner_id and operator_partner_id make them readable.'
        . ' No partner was reclassified and no point was reassigned: both columns start empty.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Partner roles that supply nothing — who referred whom, who runs which point')) {
        $logger->error('twizasolidarity 1.49.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
