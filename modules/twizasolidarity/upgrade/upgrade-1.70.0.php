<?php
/**
 * TWIZA Solidarity — 1.69.0 → 1.70.0 (a main tag inherited from a rayon, with
 * manual exceptions — ADR-323).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 62 — THREE TABLES AND TWO HOOKS. NO RULE, NO EXCEPTION, NO     │
 * │  LINK: which rayon feeds which tag is the owner's decision.            │
 * │                                                                        │
 * │    ts_tag_rule              a tag inherits from a category's subtree   │
 * │    ts_tag_product_override  include / exclude, one live per pair       │
 * │    ts_tag_inherited         the links a rule holds — the only ones     │
 * │                             the engine ever takes back                 │
 * │                                                                        │
 * │    actionAfterUpdateProductFormHandler    the Symfony product page     │
 * │    actionAdminProductsControllerSaveAfter the legacy product page      │
 * │  — both fire after the categories are saved; each reconciles the one   │
 * │  product, and with no rule and no exception it changes nothing.        │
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
function upgrade_module_1_70_0($module): bool
{
    $moduleVersion = '1.70.0';
    $targetSchema = '62';

    $db = Db::getInstance();
    $logger = new Logger();
    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    foreach (['ts_tag_rule', 'ts_tag_product_override', 'ts_tag_inherited'] as $table) {
        if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
            $module->addUpgradeError('twizasolidarity 1.70.0: the definition of ' . $table . ' is missing from install.sql.');

            return false;
        }

        try {
            if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $m[0]), ';'))) {
                $module->addUpgradeError('twizasolidarity 1.70.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.70.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }

        /* Looked at: `CREATE TABLE IF NOT EXISTS` answers true for a
           statement the engine declined (1.35.0's lesson). */
        $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        if (!is_array($present) || $present === []) {
            $module->addUpgradeError('twizasolidarity 1.70.0: ' . $table . ' is absent after creation.');

            return false;
        }
    }

    /* The two uniqueness guards the engine leans on, checked by name: without
       them a double click records a rule twice, or two live exceptions
       disagree about one product. */
    foreach (['ts_tag_rule' => 'uq_ts_tag_rule', 'ts_tag_product_override' => 'uq_ts_tag_override_live',
        'ts_tag_inherited' => 'uq_ts_tag_inherited'] as $table => $key) {
        $index = $db->executeS('SHOW INDEX FROM `' . _DB_PREFIX_ . $table . '` WHERE `Key_name` = \'' . pSQL($key) . '\'');

        if (!is_array($index) || $index === []) {
            $module->addUpgradeError('twizasolidarity 1.70.0: ' . $table . ' has no ' . $key . '.');

            return false;
        }
    }

    foreach (['actionAfterUpdateProductFormHandler', 'actionAdminProductsControllerSaveAfter'] as $hook) {
        try {
            if (!$module->isRegisteredInHook($hook) && !$module->registerHook($hook)) {
                $module->addUpgradeError('twizasolidarity 1.70.0: the hook ' . $hook . ' could not be registered.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.70.0: the hook ' . $hook . ' threw ' . $e->getMessage());

            return false;
        }
    }

    $logger->info('twizasolidarity 1.70.0: a main tag may inherit from a rayon, with manual exceptions'
        . ' (ADR-323). No rule recorded: the owner decides which rayon feeds which tag.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'A main tag inherited from a rayon, with manual exceptions')) {
        $logger->error('twizasolidarity 1.70.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
