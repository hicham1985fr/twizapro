<?php
/**
 * TWIZA Solidarity — 1.44.0 → 1.45.0 (CPS §16-2: the tag flags get a screen,
 * and R8 stops being a rule only a developer could use).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 41 → 42. TWO NEW TABLES, BOTH EMPTY ON PURPOSE.                 │
 * │                                                                        │
 * │  Not one tag, product or category is read or written. 41 478 product-tag │
 * │  links stay exactly as they are: this migration creates the place where  │
 * │  a decision is recorded, and records none.                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THE CPS ASKED FOR, AND WHAT IS HONEST TO BUILD
 *
 * §16-2: « gestion back-office des tags avec visible_front / searchable /
 * inheritable / language ». Measured on this shop, those are not four equal
 * things — 35 templates were read and NOT ONE renders a product tag, so
 * `visible_front` would be a switch wired to nothing; `searchable` is true by
 * construction; and `language` is already `ps_tag.id_lang`, written in all
 * three languages for every managed word (13 826 links each, identical).
 *
 * So ONE flag is stored, `inheritable`, and the screen reports the other three
 * with the reason. Four columns would have been faithful to the letter and a
 * lie in three places.
 *
 * AND R8, WHICH WAS THE REAL GAP
 *
 * « Possibilité d'exclure un tag hérité au niveau produit » has been in
 * `bin/taxonomy/inherit.php` since phase 6, reading `$V['inherit_exclude']` —
 * a hardcoded array that has always been empty. The rule was implemented and
 * unreachable: only somebody editing a PHP file could exercise it. The old
 * array is still read, so an exclusion written by hand before today keeps
 * working; the table is the half that makes « au niveau produit » true.
 *
 * ABSENCE IS THE DEFAULT IN BOTH TABLES. 487 words are managed and 314 are
 * live; a row per word would be 487 rows saying « nothing decided ». Their size
 * is the number of decisions taken, which is the only number worth reading.
 *
 * IDEMPOTENT: a second run finds both tables and writes nothing.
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
function upgrade_module_1_45_0($module): bool
{
    $targetSchema = '42';
    $moduleVersion = '1.45.0';

    $db = Db::getInstance();
    $logger = new Logger();

    /* Literals since 1.76.0: the repository left with the keywords for
       twizakeywords, and a past upgrade must not depend on a class that may
       not exist any more. */
    $word = _DB_PREFIX_ . 'ts_taxonomy_word';
    $exclusion = _DB_PREFIX_ . 'ts_taxonomy_exclusion';

    $statements = [
        $word => 'CREATE TABLE IF NOT EXISTS `' . $word . '` (
              `id_ts_taxonomy_word` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `word` VARCHAR(128) NOT NULL,
              `inheritable` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
              `policy_version` VARCHAR(32) NOT NULL DEFAULT \'\',
              `note_internal` VARCHAR(255) NOT NULL DEFAULT \'\',
              `decided_by_employee` INT UNSIGNED NOT NULL,
              `decided_at` DATETIME NOT NULL,
              `created_at` DATETIME NOT NULL,
              `updated_at` DATETIME NOT NULL,
              PRIMARY KEY (`id_ts_taxonomy_word`),
              UNIQUE KEY `uq_ts_taxonomy_word` (`word`),
              KEY `idx_ts_taxonomy_word_inheritable` (`inheritable`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',

        $exclusion => 'CREATE TABLE IF NOT EXISTS `' . $exclusion . '` (
              `id_ts_taxonomy_exclusion` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_product` INT UNSIGNED NOT NULL,
              `word` VARCHAR(128) NOT NULL,
              `reason` VARCHAR(255) NOT NULL DEFAULT \'\',
              `policy_version` VARCHAR(32) NOT NULL DEFAULT \'\',
              `excluded_by_employee` INT UNSIGNED NOT NULL,
              `excluded_at` DATETIME NOT NULL,
              `revoked_by_employee` INT UNSIGNED NULL DEFAULT NULL,
              `revoked_at` DATETIME NULL DEFAULT NULL,
              `revoke_reason` VARCHAR(255) NOT NULL DEFAULT \'\',
              `created_at` DATETIME NOT NULL,
              `live_product_key` INT UNSIGNED
                  GENERATED ALWAYS AS (IF(`revoked_at` IS NULL, `id_product`, NULL)) STORED,
              PRIMARY KEY (`id_ts_taxonomy_exclusion`),
              UNIQUE KEY `uq_ts_taxonomy_exclusion` (`live_product_key`, `word`),
              KEY `idx_ts_taxonomy_exclusion_word` (`word`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4',
    ];

    foreach ($statements as $table => $sql) {
        try {
            $exists = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

            if (is_array($exists) && $exists !== []) {
                continue;
            }

            if (!$db->execute($sql)) {
                $module->addUpgradeError('twizasolidarity 1.45.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.45.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }
    }

    /* Looked at, because `CREATE TABLE IF NOT EXISTS` returns true for a
       statement the engine silently declined (1.35.0's lesson). */
    foreach (array_keys($statements) as $table) {
        $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');

        if (!is_array($present) || $present === []) {
            $module->addUpgradeError('twizasolidarity 1.45.0: ' . $table . ' is absent after creation.');

            return false;
        }
    }

    /* The unique key on the exclusion is what makes a double click harmless.
       Checked by name: the table would pass every check above without it and
       fail the first time two employees refused the same word. */
    $generated = $db->executeS(
        'SHOW COLUMNS FROM `' . $exclusion . '` LIKE \'live_product_key\'');

    if (!is_array($generated) || $generated === []) {
        $module->addUpgradeError(
            'twizasolidarity 1.45.0: ts_taxonomy_exclusion has no live_product_key, so a'
            . ' revoked exclusion would still block the word from being refused again.');

        return false;
    }

    $unique = $db->executeS(
        'SHOW INDEX FROM `' . $exclusion . '` WHERE `Key_name` = \'uq_ts_taxonomy_exclusion\'');

    if (!is_array($unique) || $unique === []) {
        $module->addUpgradeError(
            'twizasolidarity 1.45.0: ts_taxonomy_exclusion has no uniqueness guard,'
            . ' so one product could refuse the same word twice.');

        return false;
    }

    /* And nothing was seeded. A word with no row is inheritable; a decision is
       something a person takes. */
    $seeded = (int) $db->getValue('SELECT COUNT(*) FROM `' . $word . '`')
        + (int) $db->getValue('SELECT COUNT(*) FROM `' . $exclusion . '`');

    if ($seeded > 0) {
        $logger->error('twizasolidarity 1.45.0: ' . $seeded . ' decision row(s) present'
            . ' — this migration wrote none.');
    }

    $logger->info('twizasolidarity 1.45.0: CPS §16-2 — ts_taxonomy_word (the one flag with'
        . ' teeth, `inheritable`) and ts_taxonomy_exclusion (R8, per product). Both empty:'
        . ' absence is the default. No tag, product or category was read or written, and'
        . ' `bin/taxonomy/inherit.php` now applies both alongside the vocabulary array it'
        . ' has always read.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'CPS 16-2 — the inheritable flag and the per-product exclusion of rule R8')) {
        $logger->error('twizasolidarity 1.45.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
