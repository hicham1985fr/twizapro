<?php
/**
 * TWIZA Solidarity — schema 34 → 35 (which machines exist).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CREATES `ts_kiosk_device`.                                            │
 * │                                                                        │
 * │  `ts_cart_context.kiosk_device_id` has existed since P8, and a         │
 * │  diagnostic has called a kiosk context without one an ERROR for just   │
 * │  as long. Nothing ever said which devices EXIST, so the column held    │
 * │  whatever string the caller typed and « which machine sold that? »     │
 * │  had no answer better than that string.                                │
 * │                                                                        │
 * │  `SalesPointRepository::salesPointUsage()` named this table in a       │
 * │  COMMENTED-OUT line from P3 onwards. Fifteen phases later it is real,  │
 * │  and the comment markers come off in the same commit.                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IT BACKFILLS: NOTHING.
 *
 * No context on this shop names a device — measured, not assumed, and the
 * migration measures it again before finishing. Inventing a device row for a
 * key that appeared from somewhere would produce a registry whose earliest
 * entries cannot be told apart from commissioned machines, which is the same
 * objection 1.23.0 raised against guessing partner kinds.
 *
 * WHAT IT CHANGES FOR EXISTING BEHAVIOUR
 *
 * A kiosk quote now has to name a machine that is registered, in service, and
 * standing at the sales point the goods would come from. Nothing is broken by
 * this because nothing has ever quoted on a kiosk: `pos_counter` was the
 * first channel to carry a plan at all, last week.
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
function upgrade_module_1_26_0($module): bool
{
    $targetSchema = '35';
    $moduleVersion = '1.26.0';

    $db = Db::getInstance();
    $logger = new Logger();
    $table = _DB_PREFIX_ . 'ts_kiosk_device';

    try {
        $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($exists) || $exists === []) {
            $created = $db->execute(
                'CREATE TABLE IF NOT EXISTS `' . $table . '` (
                  `id_ts_kiosk_device` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `id_ts_sales_point` INT UNSIGNED NOT NULL,
                  `device_key` VARCHAR(64) NOT NULL,
                  `label` VARCHAR(128) NOT NULL,
                  `device_status` VARCHAR(24) NOT NULL DEFAULT \'draft\',
                  `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                  `last_seen_at` DATETIME NULL DEFAULT NULL,
                  `created_at` DATETIME NOT NULL,
                  `updated_at` DATETIME NOT NULL,
                  PRIMARY KEY (`id_ts_kiosk_device`),
                  UNIQUE KEY `uq_ts_kiosk_device_key` (`device_key`),
                  KEY `idx_ts_kiosk_device_point` (`id_ts_sales_point`),
                  KEY `idx_ts_kiosk_device_status` (`device_status`, `active`)
                ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4'
            );

            if (!$created) {
                $module->addUpgradeError('twizasolidarity 1.26.0: ts_kiosk_device could not be created.');
                $logger->error('twizasolidarity 1.26.0: ts_kiosk_device could not be created.');

                return false;
            }
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.26.0: creating ts_kiosk_device threw ' . $e->getMessage());
        $logger->error('twizasolidarity 1.26.0: creating ts_kiosk_device threw ' . $e->getMessage());

        return false;
    }

    /* Verified, not assumed. An upgrade that returns true over a table that
       was not made produces a module whose next kiosk quote fatals. */
    $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

    if (!is_array($present) || $present === []) {
        $module->addUpgradeError('twizasolidarity 1.26.0: ts_kiosk_device is absent after creation.');

        return false;
    }

    /* ── WHAT THE NEW GATE WOULD NOW REFUSE ──
       Reported, never repaired. If contexts already name device keys, each of
       them is about to become unquotable until somebody registers the
       machine — and the operator should hear that from the upgrade log rather
       than from a dark kiosk. */
    $orphans = (int) $db->getValue(
        'SELECT COUNT(DISTINCT `kiosk_device_id`) FROM `' . _DB_PREFIX_ . 'ts_cart_context`
          WHERE `kiosk_device_id` IS NOT NULL AND `kiosk_device_id` <> \'\''
    );

    $logger->info('twizasolidarity 1.26.0: kiosk device registry created; '
        . $orphans . ' device key(s) already appear on cart contexts and are not registered.');

    /* Recorded LAST, so a half-applied upgrade never claims to be complete. */
    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Kiosk device registry — the column came fifteen phases before it')) {
        $logger->error('twizasolidarity 1.26.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
