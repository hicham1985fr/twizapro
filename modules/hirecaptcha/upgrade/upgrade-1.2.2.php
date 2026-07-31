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

function upgrade_module_1_2_2($module)
{
    $module->registerHook('actionDeleteGDPRCustomer');
    $module->registerHook('actionObjectCustomerDeleteAfter');

    $module->hiPrestaClass->addTableColumn('hirecaptchalog', 'error', 'varchar(255)', 'ip');

    Configuration::updateValue('HGR_MIN_SCORE', 0.5);

    return true;
}
