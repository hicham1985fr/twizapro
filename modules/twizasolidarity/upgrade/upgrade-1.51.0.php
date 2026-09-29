<?php
/**
 * TWIZA Solidarity — 1.50.0 → 1.51.0 (what the seven roles share — ADR-300).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SCHEMA 45 → 46. THREE TABLES. NOTHING SENT ANYWHERE.                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The owner chose the first three shared functions on 2026-09-29:
 *
 *   ts_partner_thread          a conversation with TWIZA — a message, or a
 *                              problem reported with its category
 *   ts_partner_thread_message  what was said in it, append-only
 *   ts_partner_notice_seen     until when each person read the news
 *
 * The news itself is not stored: it is read from what already happened —
 * a decision on a proposal, a request to supply, goods received, a reply.
 *
 * IDEMPOTENT: tables are looked for before they are made.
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
function upgrade_module_1_51_0($module): bool
{
    $moduleVersion = '1.51.0';
    $targetSchema = '46';

    $db = Db::getInstance();
    $logger = new Logger();
    $p = _DB_PREFIX_;

    $sql = (string) file_get_contents(_PS_MODULE_DIR_ . 'twizasolidarity/sql/install.sql');

    foreach (['ts_partner_thread', 'ts_partner_thread_message', 'ts_partner_notice_seen'] as $table) {
        if (!preg_match('~CREATE TABLE IF NOT EXISTS `PREFIX_' . $table . '` \(.*?\) ENGINE=ENGINE_TYPE DEFAULT CHARSET=utf8mb4;~s', $sql, $m)) {
            $module->addUpgradeError('twizasolidarity 1.51.0: the definition of ' . $table . ' is missing from install.sql.');

            return false;
        }

        $statement = str_replace(['PREFIX_', 'ENGINE_TYPE'], [$p, _MYSQL_ENGINE_], $m[0]);

        try {
            if (!$db->execute(rtrim($statement, ';'))) {
                $module->addUpgradeError('twizasolidarity 1.51.0: ' . $table . ' could not be created.');

                return false;
            }
        } catch (\Throwable $e) {
            $module->addUpgradeError('twizasolidarity 1.51.0: ' . $table . ' — ' . $e->getMessage());

            return false;
        }

        $present = $db->executeS('SHOW TABLES LIKE \'' . pSQL($p . $table) . '\'');

        if (!is_array($present) || $present === []) {
            $module->addUpgradeError('twizasolidarity 1.51.0: ' . $table . ' is absent after creation.');

            return false;
        }
    }

    /* The guard that makes a double submit one message, checked by name. */
    $index = $db->executeS('SHOW INDEX FROM `' . $p . 'ts_partner_thread_message` WHERE `Key_name` = \'uq_ts_partner_thread_message_client\'');

    if (!is_array($index) || $index === []) {
        $module->addUpgradeError('twizasolidarity 1.51.0: ts_partner_thread_message has no uq_ts_partner_thread_message_client.');

        return false;
    }

    /* The screen TWIZA answers from. install() adopts every tab that exists
       and creates the one that does not. */
    try {
        $tabs = new \Twiza\Solidarity\Infrastructure\Installation\TabInstaller($module->name);

        if (!$tabs->install(new \Twiza\Solidarity\Infrastructure\Installation\InstallJournal())) {
            foreach ($tabs->getErrors() as $error) {
                $module->addUpgradeError('twizasolidarity 1.51.0: ' . $error);
            }

            return false;
        }
    } catch (\Throwable $e) {
        $module->addUpgradeError('twizasolidarity 1.51.0: tab installation threw ' . $e->getMessage());

        return false;
    }

    $logger->info('twizasolidarity 1.51.0: what the seven partner roles share (ADR-300) — messages,'
        . ' reported problems and the news, in the partner space and on one TWIZA screen. Nothing is sent.');

    $versions = new SchemaVersionRepository();

    if (!$versions->hasVersion($targetSchema)
        && !$versions->record($targetSchema, $moduleVersion, 'Partner messages, reported problems and news — shared by every role')) {
        $logger->error('twizasolidarity 1.51.0: the schema version could not be recorded.');

        return false;
    }

    Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
    Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);

    return true;
}
