<?php
/**
 * TWIZA Solidarity — 1.51.0 → 1.52.0 (profile, documents, activity — ADR-301).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 46 → 47. TWO TABLES, THREE COLUMNS, ONE PRIVATE DIRECTORY.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The owner chose functions 6, 7 and 8 of the shared partner space on
 * 2026-09-29, and decided two things with them:
 *
 *   · the account TWIZA pays a partner into is STORED — proposed by the
 *     partner, approved by an employee, shown masked (amends ADR-161);
 *   · members of one partner see each other's names.
 *
 *   ts_cooperative.bank_holder / bank_name / bank_rib   reviewed fields
 *   ts_partner_declaration    what a partner declares about itself, append-only
 *   ts_partner_document       what TWIZA gives it to read
 *   var/twiza-partner-documents/   the files — refused by the web server
 *
 * IDEMPOTENT: tables, columns and the directory are looked for first.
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
function upgrade_module_1_52_0($module): bool
{
    $moduleVersion = '1.52.0';
    $targetSchema = '47';

    $db = Db::getInstance();
    $logger = new Logger();
    $p = _DB_PREFIX_;

    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    foreach (['ts_partner_declaration', 'ts_partner_document'] as $table) {
        if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
            $module->addUpgradeError('twizasolidarity 1.52.0: the definition of ' . $table . ' is missing from install.sql.');

            return false;
        }

        try {
            if (!$db->execute(rtrim(str_replace(['PREFIX_', 'ENGINE_TYPE'], [$p, _MYSQL_ENGINE_], $m[0]), ';'))) {
                $module->addUpgradeError('twizasolidarity 1.52.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.52.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }
    }

    $after = 'activated_at';

    foreach (['bank_holder' => 'VARCHAR(128)', 'bank_name' => 'VARCHAR(128)', 'bank_rib' => 'VARCHAR(24)'] as $column => $type) {
        $has = $db->executeS('SHOW COLUMNS FROM `' . $p . 'ts_cooperative` LIKE \'' . pSQL($column) . '\'');

        if (!is_array($has) || $has === []) {
            try {
                if (!$db->execute('ALTER TABLE `' . $p . 'ts_cooperative` ADD COLUMN `' . $column . '` ' . $type
                    . ' NULL DEFAULT NULL AFTER `' . $after . '`')) {
                    $module->addUpgradeError('twizasolidarity 1.52.0: ts_cooperative.' . $column . ' could not be added.');

                    return false;
                }
            } catch (\Throwable $e) {
                $module->addUpgradeError('twizasolidarity 1.52.0: ts_cooperative.' . $column . ' — ' . $e->getMessage());

                return false;
            }
        }

        $after = $column;
    }

    /* The files' home, refused by the web server twice: var/ already denies
       everything, and this directory says so again, so moving it cannot open
       it by accident. */
    $store = \Twiza\Solidarity\Infrastructure\Persistence\PartnerDocumentRepository::storageDirectory();

    if (!is_dir($store) && !@mkdir($store, 0750, true) && !is_dir($store)) {
        $module->addUpgradeError('twizasolidarity 1.52.0: ' . $store . ' could not be created.');

        return false;
    }

    @file_put_contents($store . '/.htaccess', "Require all denied\nDeny from all\n");
    @file_put_contents($store . '/index.php', "<?php\nheader('HTTP/1.1 403 Forbidden');\nexit;\n");

    try {
        $tabs = new \Twiza\Solidarity\Infrastructure\Installation\TabInstaller($module->name);

        if (!$tabs->install(new \Twiza\Solidarity\Infrastructure\Installation\InstallJournal())) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.52.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.52.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.52.0: partner profile (reviewed bank details — ADR-301), documents'
        . ' delivered through the space, and its activity log.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'Partner profile with reviewed bank details, documents, declarations')) {
        $logger->error('twizasolidarity 1.52.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
