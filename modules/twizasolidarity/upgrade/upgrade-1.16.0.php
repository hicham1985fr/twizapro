<?php
/**
 * TWIZA Solidarity — schema 25 → 26 (P17-B.1R, structured cancellation decisions).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE EMPTY TABLE. NOT ONE HISTORICAL CANCELLATION IS CLASSIFIED BY     │
 * │  THIS MIGRATION.                                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NOTHING IS BACKFILLED
 *
 * 156 historical orders sit in the four states this phase governs, and not one
 * of them records why. P17-B.1G established that the reason exists nowhere:
 * the workflow screen has no reason field, its log notes are machine-generated,
 * and no `reason` column in the database applies to an order cancellation.
 *
 * Inferring reasons for them would be inventing the very evidence this phase
 * exists to start collecting, and it would arrive stamped with a taxonomy
 * version that makes it look governed. They stay unclassified, visibly, and
 * `OutcomeDecisionRepository::eventsAwaitingDecision()` counts them.
 *
 * WHY THE PRESTASHOP TABLES ARE NOT TOUCHED
 *
 * No column is added to `orders`, `order_history` or `order_state`, and no row
 * in any of them changes. Responsibility never lands on a PrestaShop order row.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param \Module $module
 *
 * @return bool
 */
function upgrade_module_1_16_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.16.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '26';
    $moduleVersion = '1.16.0';

    $table = _DB_PREFIX_ . 'ts_order_outcome_decision';

    $definition =
        '`id_ts_order_outcome_decision` INT UNSIGNED NOT NULL AUTO_INCREMENT,
         `id_order` INT UNSIGNED NOT NULL,
         `id_order_history` INT UNSIGNED NOT NULL,
         `id_order_state` INT UNSIGNED NOT NULL,
         `reason_code` VARCHAR(48) NOT NULL,
         `responsible_party` VARCHAR(32) NOT NULL,
         `evidence_kind` VARCHAR(40) NOT NULL,
         `evidence_level` VARCHAR(24) NOT NULL,
         `note` TEXT NULL DEFAULT NULL,
         `taxonomy_version` VARCHAR(48) NOT NULL,
         `policy_version` VARCHAR(48) NOT NULL,
         `actor_type` VARCHAR(16) NOT NULL,
         `actor_id` INT UNSIGNED NOT NULL DEFAULT 0,
         `recorded_at` DATETIME NOT NULL,
         `fingerprint` CHAR(40) NOT NULL,
         PRIMARY KEY (`id_ts_order_outcome_decision`),
         UNIQUE KEY `uq_ts_outcome_decision_fingerprint` (`fingerprint`),
         KEY `idx_ts_outcome_decision_event` (`id_order_history`),
         KEY `idx_ts_outcome_decision_order` (`id_order`),
         KEY `idx_ts_outcome_decision_reason` (`reason_code`, `responsible_party`),
         KEY `idx_ts_outcome_decision_recorded` (`recorded_at`)';

    try {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($exists) || $exists === []) {
            if (!$db->execute('CREATE TABLE IF NOT EXISTS `' . $table . '` (' . $definition
                . ') ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4')) {
                $module->addUpgradeError('Upgrade 1.16.0: ' . $table . ' could not be created.');

                return false;
            }

            $journal->recordCreated('table', $table);
            $logger->info('Upgrade 1.16.0: created ' . $table);
        } else {
            $journal->recordAdopted('table', $table);
            $logger->info('Upgrade 1.16.0: ' . $table . ' already present, left alone');
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('Upgrade 1.16.0: ' . $e->getMessage());

        return false;
    }

    /* The unique index IS the idempotency guarantee. Verified rather than
       assumed: without it a replayed submission silently doubles the record. */
    $indexes = (array) $db->executeS('SHOW INDEX FROM `' . $table
        . '` WHERE `Key_name` = \'uq_ts_outcome_decision_fingerprint\'');

    if ($indexes === []) {
        $module->addUpgradeError('Upgrade 1.16.0: the fingerprint uniqueness index is '
            . 'missing from ' . $table . '. Without it the decision log cannot be idempotent.');

        return false;
    }

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P17-B.1R — structured cancellation decisions; no historical classification')) {
            $module->addUpgradeError('Upgrade 1.16.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.16.0 complete — schema ' . $targetSchema
        . ', module ' . $moduleVersion . ', 0 historical cancellations classified');

    return true;
}
