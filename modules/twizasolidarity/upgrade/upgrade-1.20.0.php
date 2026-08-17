<?php
/**
 * TWIZA Solidarity — schema 29 → 30 (P17-D6, sales-point authorization).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE NEW TABLE. NOT ONE ROW WRITTEN INTO IT.                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT COULD NOT BE REPRESENTED BEFORE
 *
 * "Employee #4 may operate sales point #272." Every `id_ts_sales_point`
 * column in the schema sits on an operational DOCUMENT — shipment, receiving
 * session, fulfilment, replenishment, return, storage location — and never on
 * a permission. `ReceivingSessionService::start()` therefore asked nothing
 * beyond `$employeeId > 0`.
 *
 * WHY NO AUTHORIZATION IS BACKFILLED
 *
 * There are 23 employees and one sales point, and nothing in the database
 * records which of them has ever worked there. Granting all 23 would invent 23
 * administrative acts that never happened, each carrying a `granted_by_employee`
 * that would be a lie; granting none is simply the truth about what is known.
 *
 * The consequence is deliberate and stated plainly: until an administrator
 * grants the first authorization, NOBODY may open a receiving session. Since
 * zero receiving sessions exist and zero shipments are inbound, that stops
 * nothing that was happening.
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
function upgrade_module_1_20_0($module)
{
    $logger = new Logger();
    $logger->info('Upgrade 1.20.0 starting');

    $versions = new SchemaVersionRepository();
    $journal = new InstallJournal();
    $db = \Db::getInstance();

    $targetSchema = '30';
    $moduleVersion = '1.20.0';
    $table = _DB_PREFIX_ . 'ts_sales_point_user';

    $existing = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');
    $alreadyThere = is_array($existing) && $existing !== [];

    if ($alreadyThere) {
        /* Idempotent: a repeated run adopts what is there rather than
           dropping and recreating it, which would take the grant history
           with it. */
        $journal->recordAdopted('table', $table);
        $logger->info('Upgrade 1.20.0: ' . $table . ' already exists, left alone');
    } else {
        $sql = 'CREATE TABLE `' . $table . '` (
            `id_ts_sales_point_user` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_employee` INT UNSIGNED NOT NULL,
            `id_ts_sales_point` INT UNSIGNED NOT NULL,
            `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
            `revoked_at` DATETIME NULL DEFAULT NULL,
            `revoked_by_employee` INT UNSIGNED NULL DEFAULT NULL,
            `revoke_reason` VARCHAR(255) NOT NULL DEFAULT \'\',
            `granted_by_employee` INT UNSIGNED NOT NULL,
            `granted_at` DATETIME NOT NULL,
            `note` VARCHAR(255) NOT NULL DEFAULT \'\',
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            `active_pair_key` VARCHAR(48)
                GENERATED ALWAYS AS (IF(`active` = 1 AND `revoked_at` IS NULL,
                    CONCAT(`id_employee`, \':\', `id_ts_sales_point`), NULL)) STORED,
            PRIMARY KEY (`id_ts_sales_point_user`),
            UNIQUE KEY `uq_ts_sales_point_user_active` (`active_pair_key`),
            KEY `idx_ts_sales_point_user_employee` (`id_employee`, `active`),
            KEY `idx_ts_sales_point_user_point` (`id_ts_sales_point`, `active`),
            KEY `idx_ts_sales_point_user_granted` (`granted_at`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        try {
            if (!$db->execute($sql)) {
                $module->addUpgradeError('Upgrade 1.20.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('Upgrade 1.20.0: ' . $e->getMessage());

            return false;
        }

        $journal->recordCreated('table', $table);
        $logger->info('Upgrade 1.20.0: ' . $table . ' created');
    }

    /* ── verified from INFORMATION_SCHEMA, not trusted from the CREATE ──
       A table that came out without its generated column, or without the
       unique index over it, would accept two live grants for the same pair —
       and the migration would still have reported success. */
    $expected = ['id_ts_sales_point_user', 'id_employee', 'id_ts_sales_point',
        'active', 'revoked_at', 'revoked_by_employee', 'revoke_reason',
        'granted_by_employee', 'granted_at', 'note', 'created_at', 'updated_at',
        'active_pair_key'];

    $found = [];

    foreach ((array) $db->executeS(
        'SELECT `COLUMN_NAME`, `GENERATION_EXPRESSION`
           FROM information_schema.`COLUMNS`
          WHERE `TABLE_SCHEMA` = DATABASE()
            AND `TABLE_NAME` = \'' . pSQL($table) . '\'') as $column) {
        $found[(string) $column['COLUMN_NAME']] = (string) $column['GENERATION_EXPRESSION'];
    }

    foreach ($expected as $column) {
        if (!array_key_exists($column, $found)) {
            $module->addUpgradeError('Upgrade 1.20.0: ' . $table . '.' . $column
                . ' is missing after the upgrade.');

            return false;
        }
    }

    /* The pair key must be COMPUTED. A plain column of the same name would be
       written by hand, and the day somebody forgot, two live grants would slip
       through the unique index unnoticed. */
    if (trim($found['active_pair_key']) === '') {
        $module->addUpgradeError('Upgrade 1.20.0: active_pair_key is not a generated column, '
            . 'so nothing would stop a second live grant for the same pair.');

        return false;
    }

    $unique = (int) $db->getValue(
        'SELECT COUNT(*) FROM information_schema.`STATISTICS`
          WHERE `TABLE_SCHEMA` = DATABASE()
            AND `TABLE_NAME` = \'' . pSQL($table) . '\'
            AND `INDEX_NAME` = \'uq_ts_sales_point_user_active\'
            AND `NON_UNIQUE` = 0');

    if ($unique < 1) {
        $module->addUpgradeError('Upgrade 1.20.0: the unique index over active_pair_key '
            . 'is missing, so one employee could hold two live grants for one point.');

        return false;
    }

    if (!$versions->hasVersion($targetSchema)) {
        if (!$versions->record($targetSchema, $moduleVersion,
            'P17-D6 — employee to sales-point authorization; no grant backfilled')) {
            $module->addUpgradeError('Upgrade 1.20.0: the schema version could not be recorded.');

            return false;
        }
    }

    \Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    \Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    $logger->info('Upgrade 1.20.0 complete');

    return true;
}
