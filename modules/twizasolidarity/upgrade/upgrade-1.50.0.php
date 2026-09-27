<?php
/**
 * TWIZA Solidarity — 1.49.0 → 1.50.0 (commission, recorded — ADR-292).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 44 → 45. TWO TABLES, TWO COLUMNS. NO BALANCE, NO PAYOUT.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The owner unfroze SSP_BOUNDARIES §3 on 2026-09-27 (« نعم ») and accepted the
 * eight recommendations of PARTNER_PROFILES_DESIGN §12 as a whole:
 *
 *   ts_commission_agreement   the terms, frozen at signature
 *   ts_commission_accrual     what is owed under them, append-only
 *   ts_cooperative.activated_at          written once; generates the
 *                                        référenceur's bonus
 *   ts_settlement_statement.commission_amount
 *                                        the commission as its own category
 *                                        on a statement, beside gross and
 *                                        adjustments — never mixed into them
 *
 * « No seller balance » and « no withdrawal workflow » stand, word for word.
 *
 * IDEMPOTENT: tables and columns are looked for before they are made.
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
function upgrade_module_1_50_0($module): bool
{
    $moduleVersion = '1.50.0';
    $targetSchema = '45';

    $db = Db::getInstance();
    $logger = new Logger();
    $p = _DB_PREFIX_;

    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    foreach (['ts_commission_agreement', 'ts_commission_accrual'] as $table) {
        if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
            $module->addUpgradeError('twizasolidarity 1.50.0: the definition of ' . $table . ' is missing from install.sql.');

            return false;
        }

        $statement = str_replace(['PREFIX_', 'ENGINE_TYPE'], [$p, _MYSQL_ENGINE_], $m[0]);

        try {
            if (!$db->execute(rtrim($statement, ';'))) {
                $module->addUpgradeError('twizasolidarity 1.50.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.50.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }

        $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($p . $table) . '\'');

        if (!is_array($present) || $present === []) {
            $module->addUpgradeError('twizasolidarity 1.50.0: ' . $table . ' is absent after creation.');

            return false;
        }
    }

    /* The two guards that make « once » and « one signed agreement per scope »
       true in the database, checked by name. */
    foreach (['ts_commission_accrual' => 'uq_ts_commission_accrual_operation',
              'ts_commission_agreement' => 'uq_ts_commission_agreement_active'] as $table => $key) {
        $index = $db->executeS('SHOW INDEX FROM `' . $p . $table . '` WHERE `Key_name` = \'' . $key . '\'');

        if (!is_array($index) || $index === []) {
            $module->addUpgradeError('twizasolidarity 1.50.0: ' . $table . ' has no ' . $key . '.');

            return false;
        }
    }

    $columns = [
        $p . 'ts_cooperative' => ['activated_at' =>
            'ALTER TABLE `' . $p . 'ts_cooperative` ADD COLUMN `activated_at` DATETIME NULL DEFAULT NULL AFTER `referred_at`'],
        $p . 'ts_settlement_statement' => ['commission_amount' =>
            'ALTER TABLE `' . $p . 'ts_settlement_statement` ADD COLUMN `commission_amount` DECIMAL(20,6) NOT NULL DEFAULT 0.000000 AFTER `gross_amount`'],
    ];

    foreach ($columns as $table => $definitions) {
        foreach ($definitions as $column => $alter) {
            $has = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'' . pSQL($column) . '\'');

            if (is_array($has) && $has !== []) {
                continue;
            }

            try {
                if (!$db->execute($alter)) {
                    $module->addUpgradeError('twizasolidarity 1.50.0: ' . $table . '.' . $column . ' could not be added.');

                    return false;
                }
            } catch (\Throwable $e) {
                $module->addUpgradeError('twizasolidarity 1.50.0: ' . $table . '.' . $column . ' — ' . $e->getMessage());

                return false;
            }
        }
    }

    /* The screen. install() adopts every tab that exists and creates the one
       that does not. */
    try {
        $tabs = new \Twiza\Solidarity\Infrastructure\Installation\TabInstaller($module->name);

        if (!$tabs->install(new \Twiza\Solidarity\Infrastructure\Installation\InstallJournal())) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.50.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.50.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.50.0: commission recorded, not paid (ADR-292) — agreements,'
        . ' append-only accruals, activated_at, statement commission_amount. No agreement exists yet:'
        . ' nothing accrues until one is signed.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'Commission recorded only — agreements and append-only accruals')) {
        $logger->error('twizasolidarity 1.50.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
