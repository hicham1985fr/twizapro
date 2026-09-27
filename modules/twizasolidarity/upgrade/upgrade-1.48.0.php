<?php
/**
 * TWIZA Solidarity — 1.47.0 → 1.48.0 (the main tags get places to stand).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 42 → 43. ONE TABLE, ONE TAB, TWO CONFIGURATION KEYS.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The owner, 2026-09-27: a وسم (main tag) helps a visitor browse and filter —
 * « هدايا » shows everything that makes a gift — and it may stand on the home
 * page, in a rayon, a commercial family or a univers, opening its products
 * WITHIN that place. The eight Super Tags of CPS §5 are those tags, and they
 * already exist as the children of « Familles commerciales ».
 *
 *   ts_tag_placement   tag × place (0 = home), position, active
 *   AdminTsTags        the screen: tags, their doors, their products
 *   TS_TAG_ROOT_CATEGORY / TS_UNIVERSE_ROOT_CATEGORY
 *                      resolved here from link_rewrite, so no code carries
 *                      202 or 194
 *
 * THE DEFAULT DOORS. Every tag on the home page, and every tag in every
 * rayon, family and univers — except itself. That sounds like a lot and is
 * not: a tag holding nothing in a place is never drawn there
 * (TagRepository::stripFor), so « Luminaires » simply does not appear inside
 * « Terroir ». Seeding everywhere means the row is right on the first page
 * load; the screen switches any door off. Seeded only into an EMPTY table: a
 * second run, or a run after somebody has decided, writes nothing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Installation\InstallJournal;
use Twiza\Solidarity\Infrastructure\Installation\TabInstaller;
use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;
use Twiza\Solidarity\Infrastructure\Persistence\TagRepository;
use Twiza\Solidarity\Infrastructure\PrestaShop\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @param Module $module
 */
function upgrade_module_1_48_0($module): bool
{
    $moduleVersion = '1.48.0';
    $targetSchema = '43';

    $db = Db::getInstance();
    $logger = new Logger();
    $table = _DB_PREFIX_ . TagRepository::TABLE_PLACEMENT;

    $sql = 'CREATE TABLE IF NOT EXISTS `' . $table . '` (
          `id_ts_tag_placement` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `id_category_tag` INT UNSIGNED NOT NULL,
          `id_context` INT UNSIGNED NOT NULL DEFAULT 0,
          `position` INT UNSIGNED NOT NULL DEFAULT 0,
          `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
          `created_by_employee` INT UNSIGNED NOT NULL,
          `updated_by_employee` INT UNSIGNED NOT NULL,
          `created_at` DATETIME NOT NULL,
          `updated_at` DATETIME NOT NULL,
          PRIMARY KEY (`id_ts_tag_placement`),
          UNIQUE KEY `uq_ts_tag_placement` (`id_category_tag`, `id_context`),
          KEY `idx_ts_tag_placement_context` (`id_context`, `active`, `position`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

    try {
        if (!$db->execute($sql)) {
            $module->addUpgradeError('twizasolidarity 1.48.0: ts_tag_placement could not be created.');

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.48.0: ts_tag_placement — ' . $e->getMessage());

        return false;
    }

    /* Looked at, because `CREATE TABLE IF NOT EXISTS` returns true for a
       statement the engine silently declined (1.35.0's lesson). And the unique
       key checked by name: without it a double click places a tag twice. */
    $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($table) . '\'');
    $unique = $db->executeS('SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'uq_ts_tag_placement\'');

    if (!is_array($present) || $present === [] || !is_array($unique) || $unique === []) {
        $module->addUpgradeError('twizasolidarity 1.48.0: ts_tag_placement is absent or has no uniqueness guard.');

        return false;
    }

    /* The two branch roots, by their slug — the theme and this module carry
       no category id. */
    $bySlug = static function (string $slug) use ($db): int {
        return (int) $db->getValue(
            'SELECT `id_category` FROM `' . _DB_PREFIX_ . 'category_lang`
              WHERE `link_rewrite` = \'' . pSQL($slug) . '\' ORDER BY `id_lang`');
    };

    $tagRoot = $bySlug('familles-commerciales');
    $universeRoot = $bySlug('nos-univers');

    if ($tagRoot < 1) {
        $module->addUpgradeError('twizasolidarity 1.48.0: no « familles-commerciales » category — the tags have no branch.');

        return false;
    }

    Configuration::updateValue(TagRepository::CFG_TAG_ROOT, $tagRoot);
    Configuration::updateValue(TagRepository::CFG_UNIVERSE_ROOT, $universeRoot);

    /* The default doors, into an empty table only. */
    $seeded = 0;

    if ((int) $db->getValue('SELECT COUNT(*) FROM `' . $table . '`') === 0) {
        /* THE EIGHT OF CPS §5, by slug — the owner's list (2026-09-27). The
           branch also holds « Beauté & Soin » and « Produits du terroir »,
           filed there by the split of 186; they are tags the screen lists and
           can place, but nobody chose them as doors, so none is seeded. */
        $eight = ['tapis-textile', 'maison-deco', 'art-de-la-table', 'luminaires',
            'mode-accessoires', 'mobilier', 'cadeaux-coffrets', 'pieces-signature'];
        $tags = array_map('intval', array_column((array) $db->executeS(
            'SELECT c.`id_category` FROM `' . _DB_PREFIX_ . 'category` c
               JOIN `' . _DB_PREFIX_ . 'category_lang` cl
                    ON cl.`id_category` = c.`id_category` AND cl.`id_lang` = '
                    . (int) Configuration::get('PS_LANG_DEFAULT') . '
              WHERE c.`id_parent` = ' . $tagRoot . '
                AND cl.`link_rewrite` IN (\'' . implode('\', \'', $eight) . '\')
              GROUP BY c.`id_category`
              ORDER BY c.`position`, c.`id_category`'), 'id_category'));

        $home = (int) Configuration::get('PS_HOME_CATEGORY');
        $places = array_map('intval', array_column((array) $db->executeS(
            'SELECT `id_category` FROM `' . _DB_PREFIX_ . 'category`
              WHERE `active` = 1 AND `level_depth` >= 2
                AND `id_category` NOT IN (' . $home . ', ' . $tagRoot . ', ' . max(0, $universeRoot) . ')
              ORDER BY `nleft`'), 'id_category'));
        array_unshift($places, 0);

        $now = date('Y-m-d H:i:s');

        foreach ($places as $idContext) {
            foreach ($tags as $position => $idTag) {
                if ($idTag === $idContext) {
                    continue;
                }

                $seeded += $db->insert(TagRepository::TABLE_PLACEMENT, [
                    'id_category_tag' => $idTag,
                    'id_context' => $idContext,
                    'position' => $position,
                    'active' => 1,
                    /* 0 = the migration, not a person: nobody decided these yet. */
                    'created_by_employee' => 0,
                    'updated_by_employee' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]) ? 1 : 0;
            }
        }
    }

    /* The screen. install() adopts every tab that exists and creates the one
       that does not. */
    try {
        $tabs = new TabInstaller($module->name);

        if (!$tabs->install(new InstallJournal())) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.48.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.48.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.48.0: main tags — ts_tag_placement, branch ' . $tagRoot
        . ', univers ' . $universeRoot . ', ' . $seeded . ' default door(s); a door onto an empty'
        . ' shelf is never drawn.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion,
            'Main tags — where each one is offered as a door')) {
        $logger->error('twizasolidarity 1.48.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
