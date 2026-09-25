<?php
/**
 * TWIZA Solidarity — 1.34.0 → 1.35.0 (badges: the tables, and nothing else).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 38 → 39. FOUR NEW TABLES, NO EXISTING TABLE TOUCHED.           │
 * │                                                                        │
 * │  Not one column is added to `product`, `category` or `ts_cooperative`, │
 * │  and not one row of the 199 cooperatives, 915 offers or 1 651 orders   │
 * │  is read or written. A badge is a link table and a catalogue; it has   │
 * │  no business editing the things it describes.                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * AND IT SEEDS NOTHING. A migration that installed « handmade », « verified
 * cooperative » and « seasonal » would be this module deciding what TWIZA
 * says about its own catalogue, which is not a schema change. The examples
 * in the brief are named as examples; the demo seeder can create them where
 * demo data belongs.
 *
 * `ts_badge_attestation` carries a GENERATED column, which MariaDB supports
 * from 5.2 and this shop runs 11.8. The pattern is ADR-211's: a partial
 * unique index built out of a generated column, because MySQL has none.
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
function upgrade_module_1_35_0($module): bool
{
    $targetSchema = '39';
    $moduleVersion = '1.35.0';

    $db = Db::getInstance();
    $logger = new Logger();

    $badge = _DB_PREFIX_ . 'ts_badge';
    $badgeLang = _DB_PREFIX_ . 'ts_badge_lang';
    $assignment = _DB_PREFIX_ . 'ts_badge_assignment';
    $attestation = _DB_PREFIX_ . 'ts_badge_attestation';

    $statements = [
        $badge => 'CREATE TABLE IF NOT EXISTS `' . $badge . '` (
              `id_ts_badge` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `code` VARCHAR(48) NOT NULL,
              `entity_scope` INT UNSIGNED NOT NULL DEFAULT 0,
              `semantics` VARCHAR(16) NOT NULL DEFAULT \'descriptive\',
              `display_tone` VARCHAR(24) NOT NULL DEFAULT \'neutral\',
              `display_icon` VARCHAR(32) NOT NULL DEFAULT \'\',
              `position` INT UNSIGNED NOT NULL DEFAULT 0,
              `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
              `created_by_employee` INT UNSIGNED NULL DEFAULT NULL,
              `updated_by_employee` INT UNSIGNED NULL DEFAULT NULL,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              PRIMARY KEY (`id_ts_badge`),
              UNIQUE KEY `uq_ts_badge_code` (`code`),
              KEY `idx_ts_badge_active` (`active`, `position`),
              KEY `idx_ts_badge_semantics` (`semantics`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

        $badgeLang => 'CREATE TABLE IF NOT EXISTS `' . $badgeLang . '` (
              `id_ts_badge` INT UNSIGNED NOT NULL,
              `id_lang` INT UNSIGNED NOT NULL,
              `name` VARCHAR(64) NOT NULL,
              `short_description` VARCHAR(255) NOT NULL DEFAULT \'\',
              PRIMARY KEY (`id_ts_badge`, `id_lang`),
              KEY `idx_ts_badge_lang_name` (`id_lang`, `name`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

        $assignment => 'CREATE TABLE IF NOT EXISTS `' . $assignment . '` (
              `id_ts_badge_assignment` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_ts_badge` INT UNSIGNED NOT NULL,
              `entity_type` VARCHAR(16) NOT NULL,
              `entity_id` INT UNSIGNED NOT NULL,
              `note_internal` VARCHAR(255) NOT NULL DEFAULT \'\',
              `assigned_by_employee` INT UNSIGNED NOT NULL,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              PRIMARY KEY (`id_ts_badge_assignment`),
              UNIQUE KEY `uq_ts_badge_assignment` (`id_ts_badge`, `entity_type`, `entity_id`),
              KEY `idx_ts_badge_assignment_entity` (`entity_type`, `entity_id`),
              KEY `idx_ts_badge_assignment_badge` (`id_ts_badge`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

        $attestation => 'CREATE TABLE IF NOT EXISTS `' . $attestation . '` (
              `id_ts_badge_attestation` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_ts_badge_assignment` INT UNSIGNED NOT NULL,
              `basis` VARCHAR(255) NOT NULL,
              `evidence_reference` VARCHAR(128) NOT NULL DEFAULT \'\',
              `approved_by_employee` INT UNSIGNED NOT NULL,
              `approved_at` DATETIME NOT NULL,
              `expires_at` DATETIME NULL DEFAULT NULL,
              `withdrawn_by_employee` INT UNSIGNED NULL DEFAULT NULL,
              `withdrawn_at` DATETIME NULL DEFAULT NULL,
              `withdrawn_reason` VARCHAR(255) NOT NULL DEFAULT \'\',
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              `live_assignment_key` INT UNSIGNED
                  GENERATED ALWAYS AS (IF(`withdrawn_at` IS NULL, `id_ts_badge_assignment`, NULL)) STORED,
              PRIMARY KEY (`id_ts_badge_attestation`),
              UNIQUE KEY `uq_ts_badge_attestation_live` (`live_assignment_key`),
              KEY `idx_ts_badge_attestation_assignment` (`id_ts_badge_assignment`),
              KEY `idx_ts_badge_attestation_expiry` (`expires_at`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',
    ];

    foreach ($statements as $table => $sql) {
        try {
            $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

            if (is_array($exists) && $exists !== []) {
                continue;
            }

            if (!$db->execute($sql)) {
                $module->addUpgradeError('twizasolidarity 1.35.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.35.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }
    }

    /* ── Verified by looking, not by the absence of an error ──
       `CREATE TABLE IF NOT EXISTS` returns true for a statement the engine
       silently declined, and a migration that reports success while the
       table is missing is the worst of the three outcomes. */
    foreach (array_keys($statements) as $table) {
        $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($present) || $present === []) {
            $module->addUpgradeError('twizasolidarity 1.35.0: ' . $table . ' is absent after creation.');

            return false;
        }
    }

    /* And the generated column, which is the one thing here an older engine
       would have refused. Checked by name: a table that exists without it
       would pass every check above and fail on the first withdrawal. */
    $generated = $db->executeS(
        'SHOW COLUMNS FROM `' . $attestation . '` LIKE \'live_assignment_key\'');

    if (!is_array($generated) || $generated === []) {
        $module->addUpgradeError(
            'twizasolidarity 1.35.0: ts_badge_attestation has no live_assignment_key,'
            . ' so one assignment could carry two live attestations.');

        return false;
    }

    $logger->info('twizasolidarity 1.35.0: badges — a catalogue, its translations,'
        . ' assignments to products, cooperatives and categories, and the attestation'
        . ' a CLAIM needs before any customer sees it. No badge is seeded and no'
        . ' existing row is touched.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Badges — descriptive ones publish on assignment, claims wait for an attestation')) {
        $logger->error('twizasolidarity 1.35.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
