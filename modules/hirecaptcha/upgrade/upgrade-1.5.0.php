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

function upgrade_module_1_5_0($module)
{
    $module->registerHook('displayHiRecaptcha');
    $module->hiPrestaClass->changeTableColumnType('hirecaptchalog', 'id_form', 'varchar(50)');

    $contactFormDefaultSelectors = $module->getDefaultContactFormSelectors();
    Configuration::updateValue('HGR_RECAPTCHA_CONTACT_SELECTOR', $contactFormDefaultSelectors['HGR_RECAPTCHA_CONTACT_SELECTOR']);
    Configuration::updateValue('HGR_RECAPTCHA_CONTACT_PLACEHOLDER', $contactFormDefaultSelectors['HGR_RECAPTCHA_CONTACT_PLACEHOLDER']);
    Configuration::updateValue('HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR', $contactFormDefaultSelectors['HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR']);

    $registrationDefaultSelectors = $module->getDefaultRegistrationFormSelectors();
    Configuration::updateValue('HGR_RECAPTCHA_REGISTRATION_SELECTOR', $registrationDefaultSelectors['HGR_RECAPTCHA_REGISTRATION_SELECTOR']);
    Configuration::updateValue('HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR', $registrationDefaultSelectors['HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR']);

    $newsletterDefaultSelectors = $module->getDefaultNewsletterFormSelectors();
    Configuration::updateValue('HGR_RECAPTCHA_NEWSLETTER_SELECTOR', $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_SELECTOR']);
    Configuration::updateValue('HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER', $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER']);
    Configuration::updateValue('HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR', $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR']);

    $loginDefaultSelectors = $module->getDefaultLoginFormSelectors();
    Configuration::updateValue('HGR_RECAPTCHA_LOGIN_SELECTOR', $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_SELECTOR']);
    Configuration::updateValue('HGR_RECAPTCHA_LOGIN_PLACEHOLDER', $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_PLACEHOLDER']);
    Configuration::updateValue('HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR', $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR']);

    $passwordResetDefaultSelectors = $module->getDefaultPasswordResetFormSelectors();
    Configuration::updateValue('HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR', $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR']);
    Configuration::updateValue('HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER', $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER']);
    Configuration::updateValue('HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR', $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR']);

    return true;
}
