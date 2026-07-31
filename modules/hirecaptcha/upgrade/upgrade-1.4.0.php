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

function upgrade_module_1_4_0($module)
{
    $siteKey = Configuration::get('HGR_SITE_KEY');
    $secretKey = Configuration::get('HGR_SECRET_KEY');

    $version = (int) Configuration::get('HGR_RECAPTCHA_VERSION');
    $type = (int) Configuration::get('HGR_RECAPTCHA_TYPE');

    if ($version == 3) {
        Configuration::updateValue('HGR_SITE_KEY_3', $siteKey);
        Configuration::updateValue('HGR_SECRET_KEY_3', $secretKey);
    } else {
        if ($type == 1) {
            Configuration::updateValue('HGR_SITE_KEY_2_CHECKBOX', $siteKey);
            Configuration::updateValue('HGR_SECRET_KEY_2_CHECKBOX', $secretKey);
        } else {
            Configuration::updateValue('HGR_SITE_KEY_2_INVISIBLE', $siteKey);
            Configuration::updateValue('HGR_SECRET_KEY_2_INVISIBLE', $secretKey);
        }
    }

    Configuration::deleteByName('HGR_SITE_KEY');
    Configuration::deleteByName('HGR_SECRET_KEY');

    return true;
}
