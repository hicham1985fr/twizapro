<?php
/**
 * 2012 - 2025 HiPresta
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0).
 * It is also available through the world-wide-web at this URL: https://opensource.org/licenses/AFL-3.0
 *
 * @author    HiPresta <support@hipresta.com>
 * @copyright HiPresta 2025
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 *
 * @website   https://hipresta.com
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_2_1($module)
{
    $module->registerHook('displayBanner');
    $module->registerHook('actionCustomerAccountAdd');
    $module->registerHook('actionAdminLoginControllerSetMedia');

    Db::getInstance()->execute('
        CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'hiemailverification` (
            `id_hiemailverification` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_customer` int(10) NOT NULL,
            `verified` TINYINT  NOT NULL,
            PRIMARY KEY (`id_hiemailverification`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=UTF8;
    ');

    Db::getInstance()->execute('
        CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'hirecaptchalog` (
            `id_hirecaptchalog` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `id_form` int(10) NOT NULL,
            `email` varchar(255) NOT NULL,
            `id_web_browser` int(10) NOT NULL,
            `id_operating_system` int(10) NOT NULL,
            `ip` varchar(255) NOT NULL,
            date_add DATETIME NOT NULL,
            PRIMARY KEY (`id_hirecaptchalog`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=UTF8;
    ');

    $module->hiPrestaClass->createTabs('AdminHiRecaptcha', 'AdminHiRecaptcha', 'CONTROLLER_TABS_HIRECAPTCHA', 0);
    $module->hiPrestaClass->createEmailLangFiles();

    $module->uninstallOverrides();
    $module->installOverrides();

    return true;
}
