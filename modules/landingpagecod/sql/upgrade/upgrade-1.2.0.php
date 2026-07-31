<?php
/**
 * Upgrade 1.2.0: Add AI providers configuration tables.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_0($module)
{
    $sql = [];

    $sql[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'landingpagecod_ai_provider` (
        `id_provider`     INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
        `provider_key`    VARCHAR(50) NOT NULL,
        `display_name`    VARCHAR(100) NOT NULL,
        `api_key_enc`     TEXT DEFAULT NULL,
        `model`           VARCHAR(100) DEFAULT NULL,
        `endpoint`        VARCHAR(255) DEFAULT NULL,
        `is_active`       TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
        `is_default`      TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
        `extra_settings`  TEXT DEFAULT NULL,
        `date_add`        DATETIME NOT NULL,
        `date_upd`        DATETIME NOT NULL,
        PRIMARY KEY (`id_provider`),
        UNIQUE KEY `provider_key` (`provider_key`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';

    $sql[] = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'landingpagecod_ai_log` (
        `id_log`          INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
        `id_product`      INT(10) UNSIGNED NOT NULL,
        `provider_key`    VARCHAR(50) NOT NULL,
        `model`           VARCHAR(100) DEFAULT NULL,
        `gen_type`        VARCHAR(20) NOT NULL,
        `tokens_in`       INT(10) UNSIGNED DEFAULT 0,
        `tokens_out`      INT(10) UNSIGNED DEFAULT 0,
        `success`         TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
        `error_message`   TEXT DEFAULT NULL,
        `duration_ms`     INT(10) UNSIGNED DEFAULT 0,
        `date_add`        DATETIME NOT NULL,
        PRIMARY KEY (`id_log`),
        KEY `id_product` (`id_product`),
        KEY `provider_key` (`provider_key`)
    ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';

    foreach ($sql as $query) {
        if (!Db::getInstance()->execute($query)) {
            return false;
        }
    }

    Configuration::updateValue('LANDINGPAGECOD_AI_ENABLED', 0);
    Configuration::updateValue('LANDINGPAGECOD_AI_DEFAULT', 'gemini');
    Configuration::updateValue('LANDINGPAGECOD_AI_REGION', 'maroc');
    Configuration::updateValue('LANDINGPAGECOD_AI_LANGS', 'fr,ar');

    return true;
}
