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
 * @version   1.5.3
 *
 * @website   https://hipresta.com
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

include_once dirname(__FILE__) . '/classes/HiPrestaModule.php';
include_once dirname(__FILE__) . '/classes/captchaAdminForms.php';

class HiRecaptcha extends Module
{
    public $psv;
    public $errors = [];
    public $success = [];

    public $secure_key;

    public $clean_db;
    public $site_key_3;
    public $secret_key_3;
    public $site_key_2_checkbox;
    public $secret_key_2_checkbox;
    public $site_key_2_invisible;
    public $secret_key_2_invisible;
    public $site_key;
    public $secret_key;
    public $recaptcha_version;
    public $recaptcha_type;
    public $recaptcha_theme;
    public $recaptcha_size;
    public $recaptcha_language;
    public $recaptcha_log;

    public $disable_recaptcha_logged;
    public $whitelist_ips;
    public $whitelist_ips_array = [];
    public $recaptcha_countries = [];

    public $block_ips;
    public $block_ips_array = [];

    public $ban_spam_emails;
    public $ban_emails;
    public $ban_emails_array = [];
    public $ban_email_domains;
    public $ban_email_domains_array = [];

    public $email_verification;
    public $restrict_email_verification;

    public $recaptcha_contact;
    public $recaptcha_position_contact_us;
    public $contactFormPlaceholder;
    public $contactFormSelector;
    public $contactFormButtonSelector;

    public $recaptcha_auth;
    public $recaptcha_auth_checkout;
    public $recaptcha_position_registration;
    public $recaptcha_position_registration_checkout;
    public $registrationFormSelector;
    public $registrationFormButtonSelector;

    public $recaptcha_newsletter;
    public $recaptcha_position_newsletter;
    public $newsletterFormSelector;
    public $newsletterFormPlaceholder;
    public $newsletterFormButtonSelector;

    public $recaptcha_login;
    public $recaptcha_position_login;
    public $loginFormSelector;
    public $loginFormPlaceholder;
    public $loginFormButtonSelector;

    public $recaptcha_passsword;
    public $recaptcha_position_password;
    public $passwordResetFormSelector;
    public $passwordResetFormPlaceholder;
    public $passwordResetFormButtonSelector;

    public $recaptcha_mailalert;
    public $recaptcha_position_mailalert;

    public $recaptcha_productcomment;
    public $recaptcha_position_productcomment;

    public $recaptcha_admin;
    public $recaptcha_position_admin;

    public $recaptcha_min_score;

    public $reminder_days;

    public $adminForms;
    public $hiPrestaClass;

    private $dbFile;

    public function __construct()
    {
        $this->name = 'hirecaptcha';
        $this->tab = 'front_office_features';
        $this->version = '1.5.3';
        $this->author = 'hipresta';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->module_key = '40ad72457db375db9825a4944c4f736f';
        parent::__construct();
        $this->globalVars();
        $this->displayName = $this->l('Google reCAPTCHA and Security Tools');
        $this->description = $this->l('Integrate Google reCAPTCHA to your store forms, ban IP address and spam emails. Also you can ask customers to confirm their email addresses.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall?');
        $this->hiPrestaClass = new HiPrestaHGRModule($this);
        $this->adminForms = new HiCaptchaAdminForms($this);
        $this->dbFile = _PS_MODULE_DIR_ . $this->name . '/libs/GeoLite2-database/GeoLite2-City.mmdb';

        $this->ps_versions_compliancy = ['min' => '1.6', 'max' => _PS_VERSION_];
    }

    public function install()
    {
        if (Shop::isFeatureActive()) {
            Shop::setContext(Shop::CONTEXT_ALL);
        }
        if (!parent::install()
            || !$this->registerHook('displayHeader')
            || !$this->registerHook('displayBanner')
            || !$this->registerHook('displayCustomerAccountForm')
            || !$this->registerHook('actionSubmitAccountBefore')
            || !$this->registerHook('actionBeforeSubmitAccount')
            || !$this->registerHook('actionCustomerAccountAdd')
            || !$this->registerHook('actionAdminLoginControllerSetMedia')
            || !$this->registerHook('actionDeleteGDPRCustomer')
            || !$this->registerHook('actionObjectCustomerDeleteAfter')
            || !$this->registerHook('displayAdminLogin')
            || !$this->registerHook('actionNewsletterRegistrationBefore')
            || !$this->registerHook('additionalCustomerFormFields')
            || !$this->registerHook('validateCustomerFormFields')
            || !$this->registerHook('displayHiRecaptcha')
            || !Configuration::updateValue('CLEAN_HGR', false)
            || !$this->installDB()
            || !$this->hiPrestaClass->createTabs('AdminHiRecaptcha', 'AdminHiRecaptcha', 'CONTROLLER_TABS_HIRECAPTCHA', 0)
        ) {
            $this->hiPrestaClass->createEmailLangFiles();

            return false;
        }
        $this->proceedDb();

        return true;
    }

    public function installDB()
    {
        $res = (bool) Db::getInstance()->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'hiemailverification` (
                `id_hiemailverification` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `id_customer` int(10) NOT NULL,
                `verified` TINYINT  NOT NULL,
                `reminded` TINYINT  NOT NULL DEFAULT 0,
                `date_add` DATETIME,
                PRIMARY KEY (`id_hiemailverification`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=UTF8;
        ');

        $res &= (bool) Db::getInstance()->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'hirecaptchalog` (
                `id_hirecaptchalog` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `id_form` varchar(50) NOT NULL,
                `email` varchar(255) NOT NULL,
                `id_web_browser` int(10) NOT NULL,
                `id_operating_system` int(10) NOT NULL,
                `ip` varchar(255) NOT NULL,
                `error` varchar(255) NOT NULL,
                `date_add` DATETIME,
                PRIMARY KEY (`id_hirecaptchalog`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=UTF8;
        ');

        return $res;
    }

    public function uninstall()
    {
        if (!parent::uninstall()) {
            return false;
        }
        if (Configuration::get('CLEAN_HGR')) {
            $this->proceedDb(true);
        }
        $this->hiPrestaClass->deleteTabs('CONTROLLER_TABS_HIRECAPTCHA');

        return true;
    }

    private function proceedDb($drop = false)
    {
        $contactDefaultSelectors = $this->getDefaultContactFormSelectors();
        $registrationDefaultSelectors = $this->getDefaultRegistrationFormSelectors();
        $newsletterDefaultSelectors = $this->getDefaultNewsletterFormSelectors();
        $loginDefaultSelectors = $this->getDefaultLoginFormSelectors();
        $passwordResetDefaultSelectors = $this->getDefaultPasswordResetFormSelectors();

        $configurations = [
            'CLEAN_HGR' => false,
            'HGR_RECAPTCHA_VERSION' => 2,
            'HGR_RECAPTCHA_TYPE' => 1,
            'HGR_RECAPTCHA_THEME' => 'light',
            'HGR_RECAPTCHA_SIZE' => 'normal',
            'HGR_RECAPTCHA_CONTACT' => true,
            'HGR_RECAPTCHA_AUTH' => true,
            // since 1.2.7
            'HGR_RECAPTCHA_AUTH_CHECKOUT' => false,
            'HGR_RECAPTCHA_NEWSLETTER' => true,
            'HGR_DISABLE_FOR_LOGGED_CUSTOMERS' => true,
            'HGR_RECAPTCHA_LOGIN' => false,
            'HGR_RECAPTCHA_PASSWORD' => false,
            'HGR_RECAPTCHA_MAILALERT' => false,
            'HGR_RECAPTCHA_PRODUCTCOMMENT' => false,
            'HGR_RECAPTCHA_ADMIN' => false,
            'HGR_RECAPTCHA_LANGUAGE' => 1,
            'HGR_BAN_SPAM_EMAILS' => true,
            'HGR_EMAIL_VERIFICATION' => false,
            'HGR_RESTRICT_EMAIL_VERIFICATION' => false,

            'HGR_POSITION_CONTACT_US' => 'bottomright',
            'HGR_POSITION_REGISTRATION' => 'bottomright',
            'HGR_POSITION_REGISTRATION_CHECKOUT' => 'bottomright',
            'HGR_POSITION_NEWSLETTER' => 'bottomright',
            'HGR_POSITION_LOGIN' => 'bottomright',
            'HGR_POSITION_PASSWORD' => 'bottomright',
            'HGR_POSITION_MAILALERT' => 'bottomright',
            'HGR_POSITION_PRODUCTCOMMENT' => 'bottomright',
            'HGR_POSITION_ADMIN' => 'bottomright',

            'HGR_MIN_SCORE' => 0.5,
            'HGR_REMINDER_DAYS' => 0,
            'HGR_LOG' => false,

            'HGR_SITE_KEY_3' => '',
            'HGR_SECRET_KEY_3' => '',
            'HGR_SITE_KEY_2_CHECKBOX' => '',
            'HGR_SECRET_KEY_2_CHECKBOX' => '',
            'HGR_SITE_KEY_2_INVISIBLE' => '',
            'HGR_SECRET_KEY_2_INVISIBLE' => '',

            'HGR_RECAPTCHA_BLOCK_IPS' => '',
            'HGR_BAN_EMAILS' => '',

            // since 1.5.0
            'HGR_RECAPTCHA_CONTACT_SELECTOR' => $contactDefaultSelectors['HGR_RECAPTCHA_CONTACT_SELECTOR'],
            'HGR_RECAPTCHA_CONTACT_PLACEHOLDER' => $contactDefaultSelectors['HGR_RECAPTCHA_CONTACT_PLACEHOLDER'],
            'HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR' => $contactDefaultSelectors['HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR'],

            'HGR_RECAPTCHA_REGISTRATION_SELECTOR' => $registrationDefaultSelectors['HGR_RECAPTCHA_REGISTRATION_SELECTOR'],
            'HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR' => $registrationDefaultSelectors['HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR'],

            'HGR_RECAPTCHA_NEWSLETTER_SELECTOR' => $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_SELECTOR'],
            'HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER' => $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER'],
            'HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR' => $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR'],

            'HGR_RECAPTCHA_LOGIN_SELECTOR' => $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_SELECTOR'],
            'HGR_RECAPTCHA_LOGIN_PLACEHOLDER' => $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_PLACEHOLDER'],
            'HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR' => $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR'],

            'HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR' => $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR'],
            'HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER' => $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER'],
            'HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR' => $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR'],
        ];
        if (!$drop) {
            foreach ($configurations as $configName => $configValue) {
                Configuration::updateValue($configName, $configValue);
            }
        } else {
            foreach ($configurations as $configName => $configValue) {
                Configuration::deleteByName($configName);
            }

            $dbTables = [
                'hiemailverification',
                'hirecaptchalog',
            ];
            foreach ($dbTables as $table) {
                Db::getInstance()->Execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . bqSQL($table) . '`');
            }
        }
    }

    private function globalVars()
    {
        $this->psv = (float) Tools::substr(_PS_VERSION_, 0, 3);
        $this->secure_key = $this->hashKey($this->name);
        $this->clean_db = (bool) Configuration::get('CLEAN_HGR');
        $this->recaptcha_version = (int) Configuration::get('HGR_RECAPTCHA_VERSION');
        $this->recaptcha_type = (int) Configuration::get('HGR_RECAPTCHA_TYPE');

        $this->site_key_3 = Configuration::get('HGR_SITE_KEY_3');
        $this->secret_key_3 = Configuration::get('HGR_SECRET_KEY_3');

        $this->site_key_2_checkbox = Configuration::get('HGR_SITE_KEY_2_CHECKBOX');
        $this->secret_key_2_checkbox = Configuration::get('HGR_SECRET_KEY_2_CHECKBOX');

        $this->site_key_2_invisible = Configuration::get('HGR_SITE_KEY_2_INVISIBLE');
        $this->secret_key_2_invisible = Configuration::get('HGR_SECRET_KEY_2_INVISIBLE');

        if ($this->recaptcha_version == 3) {
            $this->site_key = $this->site_key_3;
            $this->secret_key = $this->secret_key_3;
        } else {
            if ($this->recaptcha_type == 1) {
                $this->site_key = $this->site_key_2_checkbox;
                $this->secret_key = $this->secret_key_2_checkbox;
            } else {
                $this->site_key = $this->site_key_2_invisible;
                $this->secret_key = $this->secret_key_2_invisible;
            }
        }

        $this->recaptcha_theme = Configuration::get('HGR_RECAPTCHA_THEME');
        if ($this->recaptcha_type == 2 && $this->recaptcha_version == 2) {
            $this->recaptcha_size = 'invisible';
        } else {
            $this->recaptcha_size = Configuration::get('HGR_RECAPTCHA_SIZE');
        }
        $this->disable_recaptcha_logged = (bool) Configuration::get('HGR_DISABLE_FOR_LOGGED_CUSTOMERS');
        $this->whitelist_ips = trim(Configuration::get('HGR_RECAPTCHA_WHITELIST_IPS'));
        if ($this->whitelist_ips) {
            $this->whitelist_ips_array = preg_split('/\r\n|[\r\n]/', $this->whitelist_ips);
        }

        $this->block_ips = trim(Configuration::get('HGR_RECAPTCHA_BLOCK_IPS'));
        if ($this->block_ips) {
            $this->block_ips_array = preg_split('/\r\n|[\r\n]/', $this->block_ips);
        }

        $this->ban_emails = trim(Configuration::get('HGR_BAN_EMAILS'));
        if ($this->ban_emails) {
            $this->ban_emails_array = preg_split('/\r\n|[\r\n]/', $this->ban_emails);
        }

        $this->ban_email_domains = trim(Configuration::get('HGR_BAN_EMAIL_DOMAINS'));
        if ($this->ban_email_domains) {
            $this->ban_email_domains_array = preg_split('/\r\n|[\r\n]/', $this->ban_email_domains);
        }

        if ($this->disable_recaptcha_logged && $this->context->customer && $this->context->customer->isLogged()) {
            $this->recaptcha_contact = false;
            $this->recaptcha_newsletter = false;
            $this->recaptcha_mailalert = false;
            $this->recaptcha_productcomment = false;
        } else {
            $this->recaptcha_contact = (bool) Configuration::get('HGR_RECAPTCHA_CONTACT');
            $this->recaptcha_newsletter = (bool) Configuration::get('HGR_RECAPTCHA_NEWSLETTER');
            $this->recaptcha_mailalert = (bool) Configuration::get('HGR_RECAPTCHA_MAILALERT');
            $this->recaptcha_productcomment = (bool) Configuration::get('HGR_RECAPTCHA_PRODUCTCOMMENT');
        }

        $this->recaptcha_auth = (bool) Configuration::get('HGR_RECAPTCHA_AUTH');
        $this->recaptcha_auth_checkout = (bool) Configuration::get('HGR_RECAPTCHA_AUTH_CHECKOUT');
        $this->recaptcha_login = (bool) Configuration::get('HGR_RECAPTCHA_LOGIN');
        $this->recaptcha_passsword = (bool) Configuration::get('HGR_RECAPTCHA_PASSWORD');
        $this->recaptcha_admin = (bool) Configuration::get('HGR_RECAPTCHA_ADMIN');
        $this->recaptcha_countries = json_decode(Configuration::get('HGR_RECAPTCHA_COUNTRIES'));
        $this->recaptcha_language = (int) Configuration::get('HGR_RECAPTCHA_LANGUAGE');

        if ($this->isIPWhitelisted()) {
            $this->recaptcha_contact = false;
            $this->recaptcha_newsletter = false;
            $this->recaptcha_auth = false;
            $this->recaptcha_auth_checkout = false;
            $this->recaptcha_login = false;
            $this->recaptcha_passsword = false;
            $this->recaptcha_mailalert = false;
            $this->recaptcha_productcomment = false;
            $this->recaptcha_admin = false;
        }

        $this->ban_spam_emails = (bool) Configuration::get('HGR_BAN_SPAM_EMAILS');
        $this->email_verification = (bool) Configuration::get('HGR_EMAIL_VERIFICATION');
        $this->restrict_email_verification = (bool) Configuration::get('HGR_RESTRICT_EMAIL_VERIFICATION');
        $this->recaptcha_log = (bool) Configuration::get('HGR_LOG');

        $this->recaptcha_position_contact_us = Configuration::get('HGR_POSITION_CONTACT_US');
        $this->recaptcha_position_registration = Configuration::get('HGR_POSITION_REGISTRATION');
        $this->recaptcha_position_registration_checkout = Configuration::get('HGR_POSITION_REGISTRATION_CHECKOUT');
        $this->recaptcha_position_newsletter = Configuration::get('HGR_POSITION_NEWSLETTER');
        $this->recaptcha_position_login = Configuration::get('HGR_POSITION_LOGIN');
        $this->recaptcha_position_password = Configuration::get('HGR_POSITION_PASSWORD');
        $this->recaptcha_position_mailalert = Configuration::get('HGR_POSITION_MAILALERT');
        $this->recaptcha_position_productcomment = Configuration::get('HGR_POSITION_PRODUCTCOMMENT');
        $this->recaptcha_position_admin = Configuration::get('HGR_POSITION_ADMIN');

        $this->recaptcha_min_score = Configuration::get('HGR_MIN_SCORE');
        $this->reminder_days = (int) Configuration::get('HGR_REMINDER_DAYS');

        $contactDefaultSelectors = $this->getDefaultContactFormSelectors();
        $this->contactFormPlaceholder = Configuration::get('HGR_RECAPTCHA_CONTACT_PLACEHOLDER') ?: $contactDefaultSelectors['HGR_RECAPTCHA_CONTACT_PLACEHOLDER'];
        $this->contactFormSelector = Configuration::get('HGR_RECAPTCHA_CONTACT_SELECTOR') ?: $contactDefaultSelectors['HGR_RECAPTCHA_CONTACT_SELECTOR'];
        $this->contactFormButtonSelector = Configuration::get('HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR') ?: $contactDefaultSelectors['HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR'];

        $registrationDefaultSelectors = $this->getDefaultRegistrationFormSelectors();
        $this->registrationFormSelector = Configuration::get('HGR_RECAPTCHA_REGISTRATION_SELECTOR') ?: $registrationDefaultSelectors['HGR_RECAPTCHA_REGISTRATION_SELECTOR'];
        $this->registrationFormButtonSelector = Configuration::get('HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR') ?: $registrationDefaultSelectors['HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR'];

        $newsletterDefaultSelectors = $this->getDefaultNewsletterFormSelectors();
        $this->newsletterFormPlaceholder = Configuration::get('HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER') ?: $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER'];
        $this->newsletterFormSelector = Configuration::get('HGR_RECAPTCHA_NEWSLETTER_SELECTOR') ?: $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_SELECTOR'];
        $this->newsletterFormButtonSelector = Configuration::get('HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR') ?: $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR'];

        $loginDefaultSelectors = $this->getDefaultLoginFormSelectors();
        $this->loginFormPlaceholder = Configuration::get('HGR_RECAPTCHA_LOGIN_PLACEHOLDER') ?: $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_PLACEHOLDER'];
        $this->loginFormSelector = Configuration::get('HGR_RECAPTCHA_LOGIN_SELECTOR') ?: $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_SELECTOR'];
        $this->loginFormButtonSelector = Configuration::get('HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR') ?: $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR'];

        $passwordResetDefaultSelectors = $this->getDefaultPasswordResetFormSelectors();
        $this->passwordResetFormPlaceholder = Configuration::get('HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER') ?: $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER'];
        $this->passwordResetFormSelector = Configuration::get('HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR') ?: $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR'];
        $this->passwordResetFormButtonSelector = Configuration::get('HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR') ?: $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR'];

        $this->demoVars();
    }

    private function hashKey($key)
    {
        if ($this->psv < 1.7) {
            return Tools::encrypt($key);
        }

        return Tools::hash($key);
    }

    public function getDefaultContactFormSelectors($type = null)
    {
        if ($this->psv < 1.7) {
            $selectors = [
                'HGR_RECAPTCHA_CONTACT_PLACEHOLDER' => '.contact-form-box fieldset > div > div:first',
                'HGR_RECAPTCHA_CONTACT_SELECTOR' => '.contact-form-box',
                'HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR' => '[name="submitMessage"]',
            ];
        } else {
            $selectors = [
                'HGR_RECAPTCHA_CONTACT_PLACEHOLDER' => '.contact-form .form-fields',
                'HGR_RECAPTCHA_CONTACT_SELECTOR' => '.contact-form form',
                'HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR' => '[name="submitMessage"]',
            ];
        }

        if ($type && isset($selectors[$type])) {
            return $selectors[$type];
        }

        return $selectors;
    }

    public function getDefaultRegistrationFormSelectors($type = null)
    {
        if ($this->psv < 1.7) {
            $selectors = [
                'HGR_RECAPTCHA_REGISTRATION_SELECTOR' => '#account-creation_form',
                'HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR' => '#account-creation_form #submitAccount',
            ];
        } else {
            $selectors = [
                'HGR_RECAPTCHA_REGISTRATION_SELECTOR' => '#customer-form',
                'HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR' => '[data-link-action="save-customer"], [data-link-action="register-new-customer"]',
            ];
        }

        if ($type && isset($selectors[$type])) {
            return $selectors[$type];
        }

        return $selectors;
    }

    public function getDefaultNewsletterFormSelectors($type = null)
    {
        if ($this->psv < 1.7) {
            $selectors = [
                'HGR_RECAPTCHA_NEWSLETTER_SELECTOR' => '#newsletter_block_left form',
                'HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER' => '#newsletter_block_left form .form-group',
                'HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR' => '[name="submitNewsletter"]',
            ];
        } else {
            $selectors = [
                'HGR_RECAPTCHA_NEWSLETTER_SELECTOR' => '.block_newsletter form',
                'HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER' => '.block_newsletter form > div > div:first',
                'HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR' => '[name="submitNewsletter"]',
            ];
        }

        if ($type && isset($selectors[$type])) {
            return $selectors[$type];
        }

        return $selectors;
    }

    public function getDefaultLoginFormSelectors($type = null)
    {
        if ($this->psv < 1.7) {
            $selectors = [
                'HGR_RECAPTCHA_LOGIN_SELECTOR' => '#login_form',
                'HGR_RECAPTCHA_LOGIN_PLACEHOLDER' => '#login_form .lost_password',
                'HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR' => '#SubmitLogin',
            ];
        } else {
            $selectors = [
                'HGR_RECAPTCHA_LOGIN_SELECTOR' => '#login-form',
                'HGR_RECAPTCHA_LOGIN_PLACEHOLDER' => '#login-form > div .forgot-password',
                'HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR' => '#submit-login',
            ];
        }

        if ($type && isset($selectors[$type])) {
            return $selectors[$type];
        }

        return $selectors;
    }

    public function getDefaultPasswordResetFormSelectors($type = null)
    {
        if ($this->psv < 1.7) {
            $selectors = [
                'HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR' => '#form_forgotpassword',
                'HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER' => '#form_forgotpassword fieldset',
                'HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR' => '.forgotten-password button[name="submit"]',
            ];
        } else {
            $selectors = [
                'HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR' => '.forgotten-password',
                'HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER' => '.forgotten-password .form-fields',
                'HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR' => '.forgotten-password button[name="submit"]',
            ];
        }

        if ($type && isset($selectors[$type])) {
            return $selectors[$type];
        }

        return $selectors;
    }

    public function demoVars()
    {
        if (Tools::getValue('hirecaptchatype_demo') == 'invisible') {
            $this->recaptcha_size = 'invisible';
            $this->site_key = '6LcfU_gUAAAAAMT7zmXgsf0hYzbAdsCcoJ0Psq6n';
            $this->secret_key = '6LcfU_gUAAAAALm7yXmPEe8kAuxzfEKlojLUOQXR';

            $this->recaptcha_position_contact_us = 'inline';
            $this->recaptcha_position_registration = 'inline';
            $this->recaptcha_position_registration_checkout = 'inline';
            $this->recaptcha_position_newsletter = 'inline';
            $this->recaptcha_position_login = 'inline';
            $this->recaptcha_position_password = 'inline';
            $this->recaptcha_position_mailalert = 'inline';
            $this->recaptcha_position_productcomment = 'inline';
            $this->recaptcha_position_admin = 'inline';
        } elseif (Tools::getValue('hirecaptchatype_demo') == 'invisible_right') {
            $this->recaptcha_size = 'invisible';
            $this->site_key = '6LcfU_gUAAAAAMT7zmXgsf0hYzbAdsCcoJ0Psq6n';
            $this->secret_key = '6LcfU_gUAAAAALm7yXmPEe8kAuxzfEKlojLUOQXR';

            $this->recaptcha_position_contact_us = 'bottomright';
            $this->recaptcha_position_registration = 'bottomright';
            $this->recaptcha_position_registration_checkout = 'bottomright';
            $this->recaptcha_position_newsletter = 'bottomright';
            $this->recaptcha_position_login = 'bottomright';
            $this->recaptcha_position_password = 'bottomright';
            $this->recaptcha_position_mailalert = 'bottomright';
            $this->recaptcha_position_productcomment = 'bottomright';
            $this->recaptcha_position_admin = 'bottomright';
        } elseif (Tools::getValue('hirecaptchatype_demo') == 'invisible_left') {
            $this->recaptcha_size = 'invisible';
            $this->site_key = '6LcfU_gUAAAAAMT7zmXgsf0hYzbAdsCcoJ0Psq6n';
            $this->secret_key = '6LcfU_gUAAAAALm7yXmPEe8kAuxzfEKlojLUOQXR';

            $this->recaptcha_position_contact_us = 'bottomleft';
            $this->recaptcha_position_registration = 'bottomleft';
            $this->recaptcha_position_registration_checkout = 'bottomleft';
            $this->recaptcha_position_newsletter = 'bottomleft';
            $this->recaptcha_position_login = 'bottomleft';
            $this->recaptcha_position_password = 'bottomleft';
            $this->recaptcha_position_mailalert = 'bottomleft';
            $this->recaptcha_position_productcomment = 'bottomleft';
            $this->recaptcha_position_admin = 'bottomleft';
        }

        if (Tools::getValue('hirecaptchacolor_demo') == 'dark') {
            $this->recaptcha_theme = 'dark';
        }
    }

    public function getFormNameByID($id_form)
    {
        switch ($id_form) {
            case 1:
                return $this->l('Contact Us');
            case 2:
                return $this->l('Registration');
            case 3:
                return $this->l('Newsletter');
            case 4:
                return $this->l('Login');
            case 5:
                return $this->l('Password Reset');
            case 6:
                return $this->l('Mail Alert');
            case 7:
                return $this->l('Product Comment');
            case 8:
                return $this->l('Admin Login');
            default:
                return $id_form;
        }
    }

    public function isIPWhitelisted()
    {
        if (defined('_PS_ADMIN_DIR_')) {
            return false;
        }

        if (in_array(Tools::getRemoteAddr(), $this->whitelist_ips_array)) {
            return true;
        }

        $dbFile = _PS_MODULE_DIR_ . $this->name . '/libs/GeoLite2-database/GeoLite2-City.mmdb';
        if ($this->recaptcha_countries && file_exists($dbFile)) {
            $reader = new GeoIp2\Database\Reader($dbFile);

            try {
                $record = $reader->city(Tools::getRemoteAddr());

                $data = [
                    'countryIsoCode' => $record->country->isoCode,
                    'countryName' => $record->country->name,
                ];
            } catch (GeoIp2\Exception\AddressNotFoundException $e) {
                $data = [];
            }

            if (!empty($data['countryIsoCode'])) {
                $idCountry = Country::getByIso($data['countryIsoCode']);
                if ($idCountry && in_array($idCountry, $this->recaptcha_countries)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function ipMatchesPattern($ip, $pattern) {
        // Convert wildcard '*' to regex pattern
        $regex = str_replace(['.', '*'], ['\.', '.*'], $pattern);
        return preg_match('/^' . $regex . '$/', $ip);
    }

    public function isIPBlocked()
    {
        $ipAddress = Tools::getRemoteAddr();
        foreach ($this->block_ips_array as $blockedIP) {
            if ($this->ipMatchesPattern($ipAddress, $blockedIP)) {
                return true;
            }
        }
        return false;
    }

    public function renderMenuTabs()
    {
        $tabs = [
            'generel_settings' => [
                'title' => $this->l('reCAPTCHA Settings'),
                'iconImage' => 'recaptcha-settings.webp',
            ],
            'contactForm' => [
                'title' => $this->l('Contact Form'),
                'subtitle' => $this->l('Block unwanted messages'),
                'iconImage' => 'contact-form.webp',
                'optionEnabled' => $this->recaptcha_contact,
            ],
            'registrationForm' => [
                'title' => $this->l('Registration Form'),
                'subtitle' => $this->l('Block spam registrations'),
                'iconImage' => 'registration.webp',
                'optionEnabled' => $this->recaptcha_auth,
            ],
            'newsletterForm' => [
                'title' => $this->l('Newsletter Subscription Form'),
                'subtitle' => $this->l('Eliminate unwanted subscriptions'),
                'iconImage' => 'newsletter.webp',
                'optionEnabled' => $this->recaptcha_newsletter,
            ],
            'loginForm' => [
                'title' => $this->l('Login Form'),
                'subtitle' => $this->l('Safeguard user accounts'),
                'iconImage' => 'login.webp',
                'optionEnabled' => $this->recaptcha_login,
            ],
            'passwordResetForm' => [
                'title' => $this->l('Password Reset Form'),
                'subtitle' => $this->l('Reject unapproved requests'),
                'iconImage' => 'password-reset.webp',
                'optionEnabled' => $this->recaptcha_passsword,
            ],
            'mailAlertForm' => [
                'title' => $this->l('Mail Alert Form'),
                'subtitle' => $this->l('Measure real demand, minus spam'),
                'iconImage' => 'mail-alert.webp',
                'optionEnabled' => $this->recaptcha_mailalert,
            ],
            'productCommentForm' => [
                'title' => $this->l('Product Comment Form'),
                'subtitle' => $this->l('Filter out spam comments'),
                'iconImage' => 'product-comment.webp',
                'optionEnabled' => $this->recaptcha_productcomment,
            ],
            'adminLoginForm' => [
                'title' => $this->l('Admin Login Form'),
                'subtitle' => $this->l('Protect you business'),
                'iconImage' => 'admin-login.webp',
                'optionEnabled' => $this->recaptcha_admin,
            ],
            'whitelist_settings' => [
                'title' => $this->l('Whitelist Settings'),
                'subtitle' => 'Turn off reCAPTCHA for trusted users',
                'iconImage' => 'whitelist.webp',
            ],
            'block_ips' => [
                'title' => $this->l('Ban IP Addresses'),
                'subtitle' => $this->l('Block unwanted IP addresses'),
                'iconImage' => 'ban-ip.webp',
            ],
            'email_validation' => [
                'title' => $this->l('Ban Email Addresses'),
                'subtitle' => $this->l('Block unwanted email addresses'),
                'iconImage' => 'ban-email.webp',
            ],
            'email_verification' => [
                'title' => $this->l('Email Verification'),
                'subtitle' => $this->l('Require customers to verify their email address'),
                'iconImage' => 'email-verification.webp',
            ],
            'logs' => [
                'title' => $this->l('Logs'),
                'subtitle' => $this->l('See all failed attempts'),
                'iconImage' => 'logs.webp',
            ],
            'rateMe' => [
                'title' => $this->l('Leave a review'),
                'subtitle' => $this->l('Help us make the module even better'),
                'iconImage' => 'review.webp',
                'url' => $this->getRateUrl(),
            ],
            'contactUs' => [
                'title' => $this->l('Contact Us'),
                'subtitle' => $this->l('Need Help? We\'re here'),
                'iconImage' => 'support.webp',
                'url' => $this->getContactUrl(),
            ],
            'version' => [
                'title' => $this->l('Version'),
                'subtitle' => $this->l('View the changelog'),
                'iconImage' => 'changelog.webp',
            ],
            'documentation' => [
                'title' => $this->l('Documentation'),
                'subtitle' => $this->l('See how to generate Site and Secret keys'),
                'iconImage' => 'documentation.webp',
            ],
        ];
        $recommendations = $this->getModuleRecommendations();
        if ($recommendations) {
            $tabs['more_module'] = [
                'title' => $this->l('More Modules'),
                'iconImage' => 'more-modules.webp',
            ];
        }
        $this->context->smarty->assign([
            'psv' => $this->psv,
            'tabs' => $tabs,
            'module_version' => $this->version,
            'module_url' => $this->hiPrestaClass->getModuleUrl(),
            'module_tab_key' => $this->name,
            'active_tab' => Tools::getValue($this->name),
            'moduleDir' => _MODULE_DIR_ . $this->name . '/',
        ]);

        return $this->display(__FILE__, 'views/templates/admin/menu_tabs.tpl');
    }

    public function getModuleRecommendations()
    {
        $recommendations = '';
        if (file_exists(__DIR__ . '/libs/hi-modules/modules.json')) {
            $recommendations = Tools::file_get_contents(__DIR__ . '/libs/hi-modules/modules.json');
            if ($recommendations) {
                $recommendations = json_decode($recommendations, true);
            }
        }

        return $recommendations ? $recommendations : [];
    }

    public function renderModuleAdvertisingForm()
    {
        $recommendations = $this->getModuleRecommendations();
        $this->context->smarty->assign('modules', $recommendations);

        return $this->display(__FILE__, 'views/templates/admin/moduleadvertising.tpl');
    }

    public function getRateUrl()
    {
        $langIsoCode = $this->context->language->iso_code;
        $psLanguages = ['en', 'fr', 'es', 'de', 'it', 'nl', 'pl', 'pt', 'ru'];

        if (in_array($langIsoCode, $psLanguages)) {
            return 'https://addons.prestashop.com/' . $this->context->language->iso_code . '/ratings.php';
        }

        return 'https://addons.prestashop.com/en/ratings.php';
    }

    public function getContactUrl()
    {
        $langIsoCode = $this->context->language->iso_code;
        $psLanguages = ['en', 'fr', 'es', 'de', 'it', 'nl', 'pl', 'pt', 'ru'];

        if (in_array($langIsoCode, $psLanguages)) {
            return 'https://addons.prestashop.com/' . $this->context->language->iso_code . '/contact-us?id_product=45673';
        }

        return 'https://addons.prestashop.com/en/contact-us?id_product=45673';
    }

    public function renderVersionForm()
    {
        $changelog = '';
        if (file_exists(dirname(__FILE__) . '/changelog.txt')) {
            $changelog = Tools::file_get_contents(dirname(__FILE__) . '/changelog.txt');
        }
        $this->context->smarty->assign('changelog', $changelog);

        return $this->display(__FILE__, 'views/templates/admin/version.tpl');
    }

    public function renderDocumentationForm()
    {
        return $this->display(__FILE__, 'views/templates/admin/documentation.tpl');
    }

    public function renderDocumentation()
    {
        $this->context->smarty->assign([
            'moduleAssetsDir' => _MODULE_DIR_ . $this->name . '/views/img/',
            'contactLink' => $this->getContactUrl(),
        ]);

        return $this->display(__FILE__, 'libs/hi-modules-doc/doc.tpl');
    }

    public function renderShopGroupError()
    {
        $this->context->smarty->assign(
            [
                'psv' => $this->psv,
            ]
        );

        return $this->display(__FILE__, 'views/templates/admin/shop_group_error.tpl');
    }

    public function renderModuleAdminVariables()
    {
        $this->context->smarty->assign(
            [
                'psv' => $this->psv,
                'id_lang' => $this->context->language->id,
                'hirecaptcha_secure_key' => $this->secure_key,
                'hirecaptcha_admin_controller' => $this->context->link->getAdminLink('AdminHiRecaptcha'),
            ]
        );

        return $this->display(__FILE__, 'views/templates/admin/variables.tpl');
    }

    public function renderDisplayForm($content)
    {
        $this->context->smarty->assign(
            [
                'psv' => $this->psv,
                'errors' => $this->errors,
                'success' => $this->success,
                'content' => $content,
            ]
        );

        return $this->display(__FILE__, 'views/templates/admin/display_form.tpl');
    }

    public function renderSpamEmailsDesc()
    {
        $this->context->smarty->assign('spamDomainsDir', _MODULE_DIR_ . $this->name . '/libs/spamDomains.txt');

        return $this->display(__FILE__, 'views/templates/admin/spam-emails-desc.tpl');
    }

    public function postProcess()
    {
        if (Tools::isSubmit('submit_settings_form')) {
            Configuration::updateValue('CLEAN_HGR', (bool) Tools::getValue('clean_db'));
            Configuration::updateValue('HGR_SITE_KEY_3', Tools::getValue('site_key_3'));
            Configuration::updateValue('HGR_SECRET_KEY_3', Tools::getValue('secret_key_3'));
            Configuration::updateValue('HGR_SITE_KEY_2_CHECKBOX', Tools::getValue('site_key_2_checkbox'));
            Configuration::updateValue('HGR_SECRET_KEY_2_CHECKBOX', Tools::getValue('secret_key_2_checkbox'));
            Configuration::updateValue('HGR_SITE_KEY_2_INVISIBLE', Tools::getValue('site_key_2_invisible'));
            Configuration::updateValue('HGR_SECRET_KEY_2_INVISIBLE', Tools::getValue('secret_key_2_invisible'));

            Configuration::updateValue('HGR_RECAPTCHA_VERSION', Tools::getValue('recaptcha_version'));
            Configuration::updateValue('HGR_RECAPTCHA_TYPE', Tools::getValue('recaptcha_type'));
            Configuration::updateValue('HGR_RECAPTCHA_THEME', Tools::getValue('recaptcha_theme'));
            Configuration::updateValue('HGR_RECAPTCHA_SIZE', Tools::getValue('recaptcha_size'));
            Configuration::updateValue('HGR_RECAPTCHA_LANGUAGE', (int) Tools::getValue('recaptcha_language'));
            Configuration::updateValue('HGR_LOG', (bool) Tools::getValue('recaptcha_log'));
            Configuration::updateValue('HGR_MIN_SCORE', Tools::getValue('recaptcha_min_score'));

            $this->success[] = $this->l('Successfully Saved');
        } elseif (Tools::isSubmit('submit_whitelist_form')) {
            Configuration::updateValue('HGR_DISABLE_FOR_LOGGED_CUSTOMERS', (bool) Tools::getValue('disable_recaptcha_logged'));
            Configuration::updateValue('HGR_RECAPTCHA_WHITELIST_IPS', Tools::getValue('whitelist_ips'));
            Configuration::updateValue('HGR_RECAPTCHA_COUNTRIES', json_encode(Tools::getValue('recaptcha_countries')));

            $this->success[] = $this->l('Successfully Saved');
        } elseif (Tools::isSubmit('submit_block_ips_form')) {
            Configuration::updateValue('HGR_RECAPTCHA_BLOCK_IPS', Tools::getValue('block_ips'));

            $this->success[] = $this->l('Successfully Saved');
        } elseif (Tools::isSubmit('submit_email_validation_form')) {
            Configuration::updateValue('HGR_BAN_SPAM_EMAILS', Tools::getValue('ban_spam_emails'));
            Configuration::updateValue('HGR_BAN_EMAILS', Tools::getValue('ban_emails'));
            Configuration::updateValue('HGR_BAN_EMAIL_DOMAINS', Tools::getValue('ban_email_domains'));

            $this->success[] = $this->l('Successfully Saved');
        } elseif (Tools::isSubmit('submit_email_verification_form')) {
            Configuration::updateValue('HGR_EMAIL_VERIFICATION', Tools::getValue('email_verification'));
            Configuration::updateValue('HGR_RESTRICT_EMAIL_VERIFICATION', Tools::getValue('restrict_email_verification'));
            Configuration::updateValue('HGR_REMINDER_DAYS', (int) Tools::getValue('reminder_days'));

            $this->success[] = $this->l('Successfully Saved');
        } elseif (Tools::isSubmit('submitContactFormSettings')) {
            $contactFormSelector = trim(Tools::getValue('contactFormSelector'));
            $contactFormButtonSelector = trim(Tools::getValue('contactFormButtonSelector'));
            $contactFormPlaceholder = trim(Tools::getValue('contactFormPlaceholder'));
            if (!$contactFormSelector) {
                $this->errors[] = $this->l('Contact Form Selector can\'t be empty');
            } elseif (!$contactFormPlaceholder) {
                $this->errors[] = $this->l('Contact Form Placeholder can\'t be empty');
            } elseif (!$contactFormButtonSelector) {
                $this->errors[] = $this->l('Contact Form Button Selector can\'t be empty');
            } else {
                Configuration::updateValue('HGR_RECAPTCHA_CONTACT', (bool) Tools::getValue('recaptcha_contact'));
                Configuration::updateValue('HGR_POSITION_CONTACT_US', Tools::getValue('recaptcha_position_contact_us', 'bottomright'));
                Configuration::updateValue('HGR_RECAPTCHA_CONTACT_SELECTOR', $contactFormSelector);
                Configuration::updateValue('HGR_RECAPTCHA_CONTACT_PLACEHOLDER', $contactFormPlaceholder);
                Configuration::updateValue('HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR', $contactFormButtonSelector);

                $this->success[] = $this->l('Successfully Saved');
            }
        } elseif (Tools::isSubmit('submitRegistrationFormSettings')) {
            $registrationFormSelector = trim(Tools::getValue('registrationFormSelector'));
            $registrationFormButtonSelector = trim(Tools::getValue('registrationFormButtonSelector'));

            if (!$registrationFormSelector) {
                $this->errors[] = $this->l('Registration Form Selector can\'t be empty');
            } elseif (!$registrationFormButtonSelector) {
                $this->errors[] = $this->l('Registration Form Button Selector can\'t be empty');
            } else {
                Configuration::updateValue('HGR_RECAPTCHA_AUTH', (bool) Tools::getValue('recaptcha_auth'));
                Configuration::updateValue('HGR_RECAPTCHA_AUTH_CHECKOUT', (bool) Tools::getValue('recaptcha_auth_checkout'));
                Configuration::updateValue('HGR_POSITION_REGISTRATION', Tools::getValue('recaptcha_position_registration', 'bottomright'));
                Configuration::updateValue('HGR_POSITION_REGISTRATION_CHECKOUT', Tools::getValue('recaptcha_position_registration_checkout', 'bottomright'));
                Configuration::updateValue('HGR_RECAPTCHA_REGISTRATION_SELECTOR', $registrationFormSelector);
                Configuration::updateValue('HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR', $registrationFormButtonSelector);

                $this->success[] = $this->l('Successfully Saved');
            }
        } elseif (Tools::isSubmit('submitNewsletterFormSettings')) {
            $newsletterFormSelector = trim(Tools::getValue('newsletterFormSelector'));
            $newsletterFormButtonSelector = trim(Tools::getValue('newsletterFormButtonSelector'));
            $newsletterFormPlaceholder = trim(Tools::getValue('newsletterFormPlaceholder'));
            if (!$newsletterFormSelector) {
                $this->errors[] = $this->l('Newsletter Form Selector can\'t be empty');
            } elseif (!$newsletterFormPlaceholder) {
                $this->errors[] = $this->l('Newsletter Form Placeholder can\'t be empty');
            } elseif (!$newsletterFormButtonSelector) {
                $this->errors[] = $this->l('Newsletter Form Button Selector can\'t be empty');
            } else {
                Configuration::updateValue('HGR_RECAPTCHA_NEWSLETTER', (bool) Tools::getValue('recaptcha_newsletter'));
                Configuration::updateValue('HGR_POSITION_NEWSLETTER', Tools::getValue('recaptcha_position_newsletter', 'bottomright'));
                Configuration::updateValue('HGR_RECAPTCHA_NEWSLETTER_SELECTOR', $newsletterFormSelector);
                Configuration::updateValue('HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER', $newsletterFormPlaceholder);
                Configuration::updateValue('HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR', $newsletterFormButtonSelector);

                $this->success[] = $this->l('Successfully Saved');
            }
        } elseif (Tools::isSubmit('submitLoginFormSettings')) {
            $loginFormSelector = trim(Tools::getValue('loginFormSelector'));
            $loginFormButtonSelector = trim(Tools::getValue('loginFormButtonSelector'));
            $loginFormPlaceholder = trim(Tools::getValue('loginFormPlaceholder'));
            if (!$loginFormSelector) {
                $this->errors[] = $this->l('Login Form Selector can\'t be empty');
            } elseif (!$loginFormPlaceholder) {
                $this->errors[] = $this->l('Login Form Placeholder can\'t be empty');
            } elseif (!$loginFormButtonSelector) {
                $this->errors[] = $this->l('Login Form Button Selector can\'t be empty');
            } else {
                Configuration::updateValue('HGR_RECAPTCHA_LOGIN', (bool) Tools::getValue('recaptcha_login'));
                Configuration::updateValue('HGR_POSITION_LOGIN', Tools::getValue('recaptcha_position_login', 'bottomright'));
                Configuration::updateValue('HGR_RECAPTCHA_LOGIN_SELECTOR', $loginFormSelector);
                Configuration::updateValue('HGR_RECAPTCHA_LOGIN_PLACEHOLDER', $loginFormPlaceholder);
                Configuration::updateValue('HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR', $loginFormButtonSelector);

                $this->success[] = $this->l('Successfully Saved');
            }
        } elseif (Tools::isSubmit('submitPasswordResetFormSettings')) {
            $passwordResetFormSelector = trim(Tools::getValue('passwordResetFormSelector'));
            $passwordResetFormButtonSelector = trim(Tools::getValue('passwordResetFormButtonSelector'));
            $passwordResetFormPlaceholder = trim(Tools::getValue('passwordResetFormPlaceholder'));
            if (!$passwordResetFormSelector) {
                $this->errors[] = $this->l('Password Reset Form Selector can\'t be empty');
            } elseif (!$passwordResetFormPlaceholder) {
                $this->errors[] = $this->l('Password Reset Form Placeholder can\'t be empty');
            } elseif (!$passwordResetFormButtonSelector) {
                $this->errors[] = $this->l('Password Reset Form Button Selector can\'t be empty');
            } else {
                Configuration::updateValue('HGR_RECAPTCHA_PASSWORD', (bool) Tools::getValue('recaptcha_passsword'));
                Configuration::updateValue('HGR_POSITION_PASSWORD', Tools::getValue('recaptcha_position_password', 'bottomright'));
                Configuration::updateValue('HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR', $passwordResetFormSelector);
                Configuration::updateValue('HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER', $passwordResetFormPlaceholder);
                Configuration::updateValue('HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR', $passwordResetFormButtonSelector);

                $this->success[] = $this->l('Successfully Saved');
            }
        } elseif (Tools::isSubmit('submitMailAlertFormSettings')) {
            Configuration::updateValue('HGR_RECAPTCHA_MAILALERT', (bool) Tools::getValue('recaptcha_mailalert'));
            Configuration::updateValue('HGR_POSITION_MAILALERT', Tools::getValue('recaptcha_position_mailalert', 'bottomright'));

            $this->success[] = $this->l('Successfully Saved');
        } elseif (Tools::isSubmit('submitProductCommentFormSettings')) {
            Configuration::updateValue('HGR_RECAPTCHA_PRODUCTCOMMENT', (bool) Tools::getValue('recaptcha_productcomment'));
            Configuration::updateValue('HGR_POSITION_PRODUCTCOMMENT', Tools::getValue('recaptcha_position_productcomment', 'bottomright'));

            $this->success[] = $this->l('Successfully Saved');
        } elseif (Tools::isSubmit('submitAdminLoginFormSettings')) {
            Configuration::updateValue('HGR_RECAPTCHA_ADMIN', (bool) Tools::getValue('recaptcha_admin'));
            Configuration::updateValue('HGR_POSITION_ADMIN', Tools::getValue('recaptcha_position_admin', 'bottomright'));

            $this->success[] = $this->l('Successfully Saved');
        }
    }

    public function renderLink($link, $title, $target = '_self', $class = false, $dataAttributes = [])
    {
        $this->context->smarty->assign([
            'link' => $link,
            'title' => $title,
            'target' => $target,
            'class' => $class,
            'dataAttributes' => $dataAttributes,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/link.tpl');
    }

    public function renderInstructions()
    {
        return $this->display(__FILE__, 'views/templates/admin/instructions.tpl');
    }

    public function displayForm()
    {
        $html = '';
        $content = '';
        if (!$this->hiPrestaClass->isSelectedShopGroup()) {
            $html .= $this->renderMenuTabs();
            switch (Tools::getValue($this->name)) {
                case 'generel_settings':
                    $content .= $this->adminForms->renderSettingsForm();
                    break;
                case 'contactForm':
                    $content .= $this->adminForms->renderContactFormSettings();
                    break;
                case 'registrationForm':
                    $content .= $this->adminForms->renderRegistrationFormSettings();
                    break;
                case 'newsletterForm':
                    $content .= $this->adminForms->renderNewsletterFormSettings();
                    break;
                case 'loginForm':
                    $content .= $this->adminForms->renderLoginFormSettings();
                    break;
                case 'passwordResetForm':
                    $content .= $this->adminForms->renderPasswordResetFormSettings();
                    break;
                case 'mailAlertForm':
                    $content .= $this->adminForms->renderMailAlertFormSettings();
                    break;
                case 'productCommentForm':
                    $content .= $this->adminForms->renderProductCommentFormSettings();
                    break;
                case 'adminLoginForm':
                    $content .= $this->adminForms->renderAdminLoginFormSettings();
                    break;
                case 'whitelist_settings':
                    $content .= $this->adminForms->renderWhitelistForm();
                    break;
                case 'block_ips':
                    $content .= $this->adminForms->renderBlockForm();
                    break;
                case 'email_validation':
                    $content .= $this->adminForms->renderEmailValidationForm();
                    break;
                case 'email_verification':
                    $content .= $this->adminForms->renderEmailVerificationForm();
                    $content .= $this->adminForms->renderVerificationList();
                    break;
                case 'logs':
                    $content .= $this->adminForms->renderLogsList();
                    break;
                case 'instructions':
                    $content .= $this->renderInstructions();
                    break;
                case 'version':
                    $content .= $this->renderVersionForm();
                    break;
                case 'documentation':
                    $content .= $this->renderDocumentationForm();
                    break;
                case 'more_module':
                    $content .= $this->renderModuleAdvertisingForm();
                    break;
                default:
                    $content .= $this->adminForms->renderSettingsForm();
                    break;
            }
            $html .= $this->renderDisplayForm($content);
        } else {
            $html .= $this->renderShopGroupError();
        }

        $html .= $this->renderDocumentation();

        $html .= $this->renderModuleAdminVariables();

        $this->context->controller->addCSS($this->_path . 'libs/select2/select2.min.css', 'all');
        $this->context->controller->addCSS($this->_path . 'libs/select2/select2-bootstrap.min.css', 'all');
        $this->context->controller->addJS($this->_path . 'libs/select2/select2.min.js');

        $this->context->controller->addCSS($this->_path . 'libs/magnific-popup/magnific-popup.css', 'all');
        $this->context->controller->addJS($this->_path . 'libs/magnific-popup/jquery.magnific-popup.min.js');

        $this->context->controller->addCSS($this->_path . 'libs/hi-modules-doc/doc.css', 'all');
        $this->context->controller->addJS($this->_path . 'libs/hi-modules-doc/doc.js');

        $this->context->controller->addCSS($this->_path . 'libs/hi-modules-table/table.css', 'all');
        $this->context->controller->addJS($this->_path . 'libs/hi-modules-table/table.js');

        $this->context->controller->addCSS($this->_path . 'views/css/admin.css', 'all');
        $this->context->controller->addJS($this->_path . 'views/js/admin.js');

        return $html;
    }

    public function getContent()
    {
        $this->hiPrestaClass->createEmailLangFiles();

        if (Tools::isSubmit('submit_settings_form')
            || Tools::isSubmit('submit_whitelist_form')
            || Tools::isSubmit('submit_block_ips_form')
            || Tools::isSubmit('submit_email_validation_form')
            || Tools::isSubmit('submit_email_verification_form')
            || Tools::isSubmit('submitContactFormSettings')
            || Tools::isSubmit('submitRegistrationFormSettings')
            || Tools::isSubmit('submitNewsletterFormSettings')
            || Tools::isSubmit('submitLoginFormSettings')
            || Tools::isSubmit('submitPasswordResetFormSettings')
            || Tools::isSubmit('submitMailAlertFormSettings')
            || Tools::isSubmit('submitProductCommentFormSettings')
            || Tools::isSubmit('submitAdminLoginFormSettings')) {
            $this->postProcess();
        }
        $this->globalVars();

        if ($this->recaptcha_countries && !file_exists($this->dbFile)) {
            $this->errors[] = $this->l('You\'ve selected to disable reCAPTCHA for certain countries but the MaxMind Database file for country detection is missing. You can click on \'What\'s this?\' link below \'Disable reCAPTCHA for selected countries\' option for more details on how to download the database');
        }

        return $this->displayForm();
    }

    public function getSpamDomains()
    {
        if (!file_exists(dirname(__FILE__) . '/libs/spamDomains.txt')) {
            return [];
        }

        $domains = Tools::file_get_contents(dirname(__FILE__) . '/libs/spamDomains.txt');

        return preg_split('/\r\n|[\r\n]/', $domains);
    }

    public function isBlacklisted($email)
    {
        $parts = explode('@', $email);
        $domain = end($parts);

        if (in_array($email, $this->ban_emails_array)) {
            return true;
        }

        foreach ($this->allDomainSuffixes($domain) as $domainSuffix) {
            if ($this->ban_spam_emails && in_array($domainSuffix, $this->getSpamDomains())) {
                return true;
            }

            if (in_array($domainSuffix, $this->ban_email_domains_array)) {
                return true;
            }
        }

        return false;
    }

    public function allDomainSuffixes($domain)
    {
        $components = explode('.', $domain);

        $return = [];

        foreach ($components as $i => $component) {
            array_push($return, implode('.', array_slice($components, $i)));
        }

        return $return;
    }

    public function validateRecaptcha($response, $id_form)
    {
        $secretKey = $this->secret_key;
        $remoteIp = $_SERVER['REMOTE_ADDR'];

        $reCaptchaValidationUrl = Tools::file_get_contents("https://www.google.com/recaptcha/api/siteverify?secret=$secretKey&response=$response&remoteip=$remoteIp");
        $result = json_decode($reCaptchaValidationUrl, true);

        if ($result['success'] != 1) {
            $this->addCaptchaLog($id_form, $result);

            return false;
        } else {
            if ($this->recaptcha_version == 3 && (!isset($result['score']) || (float) $result['score'] < $this->recaptcha_min_score)) {
                $result['error-codes'] = ['Validation score: ' . $result['score'] . ', required: ' . $this->recaptcha_min_score];
                $this->addCaptchaLog($id_form, $result);

                return false;
            }

            return true;
        }
    }

    public function addCaptchaLog($id_form, $response)
    {
        if (!$this->recaptcha_log) {
            return true;
        }

        if ($id_form == 1) {
            $email = Tools::getValue('from');
        } else {
            $email = Tools::getValue('email');
        }

        $error = '';
        if (isset($response['error-codes']) && is_array($response['error-codes']) && $response['error-codes']) {
            foreach ($response['error-codes'] as $error_code) {
                $error .= $error_code;
            }
        }

        $browser = $this->getBrowser($_SERVER['HTTP_USER_AGENT']);
        $os = $this->getOs($_SERVER['HTTP_USER_AGENT']);

        return Db::getInstance()->insert('hirecaptchalog', [
            'id_form' => pSQL($id_form),
            'email' => pSQL($email),
            'id_web_browser' => pSQL($browser),
            'id_operating_system' => pSQL($os),
            'ip' => pSQL(Tools::getRemoteAddr()),
            'error' => pSQL($error),
            'date_add' => date('Y-m-d H:i:s'),
        ]);
    }

    public function validateContactForm()
    {
        if (!$this->recaptcha_contact) {
            return true;
        } else {
            if (!$this->validateRecaptcha(Tools::getValue('g-recaptcha-response-contact', Tools::getValue('g-recaptcha-response')), 1)) {
                return false;
            } else {
                return true;
            }
        }
    }

    public function validateAuthForm()
    {
        // if (!$this->enableRegistrationFormCaptcha() || Tools::getIsset('opc_id_customer')) {
        if (!$this->enableRegistrationFormCaptcha()) {
            return true;
        } else {
            if (!$this->validateRecaptcha(Tools::getValue('g-recaptcha-response-registration', Tools::getValue('g-recaptcha-response')), 2)) {
                return false;
            } else {
                return true;
            }
        }
    }

    public function validateNewsletterForm()
    {
        if (!$this->recaptcha_newsletter) {
            return true;
        } else {
            if (!$this->validateRecaptcha(Tools::getValue('g-recaptcha-response-newsletter', Tools::getValue('g-recaptcha-response')), 3)) {
                return false;
            } else {
                return true;
            }
        }
    }

    public function validateLoginForm()
    {
        if (Dispatcher::getInstance()->getController() != 'authentication') {
            return true;
        }

        if (!$this->recaptcha_login) {
            return true;
        } else {
            if (!$this->validateRecaptcha(Tools::getValue('g-recaptcha-response-login', Tools::getValue('g-recaptcha-response')), 4)) {
                return false;
            } else {
                return true;
            }
        }
    }

    public function validatePasswordForm()
    {
        if (!$this->recaptcha_passsword) {
            return true;
        } else {
            if (!$this->validateRecaptcha(Tools::getValue('g-recaptcha-response-password', Tools::getValue('g-recaptcha-response')), 5)) {
                return false;
            } else {
                return true;
            }
        }
    }

    public function validateMailalertForm()
    {
        if (!$this->recaptcha_mailalert) {
            return true;
        } else {
            if (!$this->validateRecaptcha(Tools::getValue('g-recaptcha-response-mailalert', Tools::getValue('g-recaptcha-response')), 6)) {
                return false;
            } else {
                return true;
            }
        }
    }

    public function validateProductcommentForm()
    {
        if (!$this->recaptcha_productcomment) {
            return true;
        } else {
            if (!$this->validateRecaptcha(Tools::getValue('g-recaptcha-response-productcomment', Tools::getValue('g-recaptcha-response')), 7)) {
                return false;
            } else {
                return true;
            }
        }
    }

    public function validateAdminForm()
    {
        if (!$this->recaptcha_admin) {
            return true;
        } else {
            if (!$this->validateRecaptcha(Tools::getValue('g-recaptcha-response-admin', Tools::getValue('g-recaptcha-response')), 8)) {
                return false;
            } else {
                return true;
            }
        }
    }

    public function getRegistrations($not_verified = false)
    {
        return Db::getInstance()->executeS(
            '
            SELECT ev.`id_hiemailverification`, ev.`id_customer`, ev.`verified`, ev.`reminded`, ev.`date_add`, c.`email`
            FROM `' . _DB_PREFIX_ . 'hiemailverification` ev
            LEFT JOIN `' . _DB_PREFIX_ . 'customer` c
                ON (ev.`id_customer` = c.`id_customer`)
            ' . ($not_verified ? ' WHERE ev.`verified` = 0' : '') .
            ' ORDER BY date_add DESC'
        );
    }

    public function filterRegistrations($filters = [], $pageNumber = 1, $pageItems = 50)
    {
        $searchEmail = false;
        $searchVerifiedStatus = false;
        $searchReminderStatus = false;
        if (isset($filters['hiemailverificationFilter_email'])) {
            $searchEmail = $filters['hiemailverificationFilter_email'];
        }
        if (isset($filters['hiemailverificationFilter_verificationStatus'])) {
            $searchVerifiedStatus = $filters['hiemailverificationFilter_verificationStatus'];
        }
        if (isset($filters['hiemailverificationFilter_reminderStatus'])) {
            $searchReminderStatus = $filters['hiemailverificationFilter_reminderStatus'];
        }

        $query = new DbQuery();
        $query
            ->select('ev.`id_hiemailverification`, ev.`id_customer`, ev.`verified`, ev.`reminded`, ev.`date_add`')
            ->select('c.`email`')
            ->from('hiemailverification', 'ev')
            ->leftJoin('customer', 'c', 'c.`id_customer` = ev.`id_customer`')
            ->build();

        if ($searchEmail) {
            $query->where('c.`email` like "%' . pSQL($searchEmail) . '%"');
        }

        if ($searchVerifiedStatus !== false) {
            $query->where('ev.`verified` = ' . (int) $searchVerifiedStatus);
        }

        if ($searchReminderStatus !== false) {
            $query->where('ev.`reminded` = ' . (int) $searchReminderStatus);
        }

        $res = Db::getInstance()->executeS($query);
        $total = 0;
        if ($res) {
            $total = count($res);
        }

        $query->limit((int) $pageItems, (int) (($pageNumber - 1) * $pageItems));
        $query->orderBy('ev.id_hiemailverification DESC');

        return [
            'total' => $total,
            'result' => Db::getInstance()->executeS($query),
        ];
    }

    public function getTotalRegistrations()
    {
        return (int) Db::getInstance()->getValue('SELECT count(`id_hiemailverification`) FROM `' . _DB_PREFIX_ . 'hiemailverification`');
    }

    public function getRegistrationsForReminder()
    {
        if (!$this->reminder_days) {
            return [];
        }

        return Db::getInstance()->executeS('
            SELECT ev.`id_hiemailverification`, ev.`id_customer`, ev.`verified`, ev.`date_add`, c.`email`
            FROM `' . _DB_PREFIX_ . 'hiemailverification` ev
            LEFT JOIN `' . _DB_PREFIX_ . 'customer` c
                ON (ev.`id_customer` = c.`id_customer`)
            WHERE ev.`verified` = 0
            AND ev.`reminded` = 0
            AND ev.`date_add` < DATE(NOW() - INTERVAL ' . (int) $this->reminder_days . ' DAY) + INTERVAL 0 SECOND
        ');
    }

    public function getCustomerByIdVerification($id_hiemailverification)
    {
        if (!(int) $id_hiemailverification) {
            return [];
        }

        return Db::getInstance()->getRow('
            SELECT ev.`id_hiemailverification`, ev.`id_customer`, ev.`verified`, ev.`date_add`
            FROM `' . _DB_PREFIX_ . 'hiemailverification` ev
            WHERE ev.`id_hiemailverification` = ' . (int) $id_hiemailverification . '
        ');
    }

    public function getExistingCustomers()
    {
        return Db::getInstance()->executeS('
            SELECT c.`id_customer`, c.`date_add`, c.`email`
            FROM `' . _DB_PREFIX_ . 'customer` c
            LEFT JOIN `' . _DB_PREFIX_ . 'hiemailverification` ev
                ON (ev.`id_customer` = c.`id_customer`)
            WHERE ev.`id_customer` is null
        ');
    }

    public function getLogs($pageNumber = 1, $pageItems = 50)
    {
        if (!$pageNumber) {
            $pageNumber = 1;
        }
        if (!$pageItems) {
            $pageItems = 50;
        }

        $logs = Db::getInstance()->executeS('
            SELECT l.`id_hirecaptchalog`, l.`id_form`, l.`email`, l.`ip`, l.`error`, l.`date_add`, wb.`name` browser, os.`name` os
            FROM `' . _DB_PREFIX_ . 'hirecaptchalog` l
            LEFT JOIN `' . _DB_PREFIX_ . 'web_browser` wb
                ON (l.`id_web_browser` = wb.`id_web_browser`)
            LEFT JOIN `' . _DB_PREFIX_ . 'operating_system` os
                ON (l.`id_operating_system` = os.`id_operating_system`)
            LIMIT ' . (int) $pageItems . ' OFFSET ' . (int) (($pageNumber - 1) * $pageItems)
        );

        if (!is_array($logs) || !$logs) {
            $logs = [];
        }

        foreach ($logs as $key => $log) {
            $logs[$key]['form'] = $this->getFormNameByID($log['id_form']);
        }

        // get total logs count
        $logsCount = Db::getInstance()->getValue('
            SELECT count(l.`id_hirecaptchalog`)
            FROM `' . _DB_PREFIX_ . 'hirecaptchalog` l
        ');

        return [
            'total' => $logsCount,
            'result' => $logs,
        ];
    }

    public function clearLogs()
    {
        return Db::getInstance()->delete('hirecaptchalog');
    }

    public function addCustomerForEmailVerification($id_customer)
    {
        return Db::getInstance()->insert('hiemailverification', [
            'id_customer' => (int) $id_customer,
            'verified' => 0,
            'date_add' => date('Y-m-d H:i:s'),
        ]);
    }

    public function isCustomerVerified($id_customer)
    {
        $verified = Db::getInstance()->getValue('
            SELECT `verified`
            FROM `' . _DB_PREFIX_ . 'hiemailverification`
            WHERE `id_customer` = ' . (int) $id_customer);

        // $verified === false - means customer registered without module.
        if ($verified || $verified === false) {
            return true;
        }

        return false;
    }

    public function createVerificationURL($email)
    {
        return $this->context->link->getModuleLink($this->name, 'verification', ['secure_key' => $this->secure_key, 'verification_code' => md5($email)]);
    }

    public function getReminderCronURL()
    {
        return $this->context->link->getModuleLink($this->name, 'reminder', ['secure_key' => $this->secure_key]);
    }

    public function sendVerificationEmail($id_customer)
    {
        $customer = new Customer($id_customer);
        $templates_vars = [
            '{firstname}' => $customer->firstname,
            '{lastname}' => $customer->lastname,
            '{veerification_url}' => $this->createVerificationURL($customer->email),
        ];

        return Mail::Send(
            $this->context->language->id,
            'hirecaptcha-email-verification',
            $this->l('Account registration confirmation'),
            $templates_vars,
            $customer->email,
            null,
            null,
            null,
            null,
            null,
            _PS_MODULE_DIR_ . $this->name . '/mails/'
        );
    }

    public function sendReminderEmail($id_customer)
    {
        $customer = new Customer($id_customer);

        $idLang = $this->context->language->id;
        if (isset($customer->id_lang) && $customer->id_lang) {
            $idLang = $customer->id_lang;
        }

        if (!Validate::isLoadedObject($customer)) {
            return false;
        }

        $lang = new Language($idLang);

        $templates_vars = [
            '{firstname}' => $customer->firstname,
            '{lastname}' => $customer->lastname,
            '{veerification_url}' => $this->createVerificationURL($customer->email),
        ];

        return Mail::Send(
            $idLang,
            'hirecaptcha-email-reminder',
            $this->l('You didn\'t confirm your email address', false, $lang->locale),
            $templates_vars,
            $customer->email,
            null,
            null,
            null,
            null,
            null,
            _PS_MODULE_DIR_ . $this->name . '/mails/'
        );
    }

    public function setReminded($id_hiemailverification)
    {
        return Db::getInstance()->update('hiemailverification', ['reminded' => 1], 'id_hiemailverification = ' . (int) $id_hiemailverification);
    }

    public function verifyAccount($code)
    {
        // if (!$this->context->customer->isLogged()) {
        //     return false;
        // }
        $customers = Db::getInstance()->ExecuteS('
            SELECT id_customer
            FROM `' . _DB_PREFIX_ . 'customer`
            WHERE md5(email) = \'' . pSQL($code) . '\'
        ');

        if (!$customers || !is_array($customers)) {
            return false;
        }

        // since the same email address can be assiegned to multiple guest accounts
        $cutomersIds = [];
        foreach ($customers as $customer) {
            array_push($cutomersIds, $customer['id_customer']);
        }

        return Db::getInstance()->execute('
            UPDATE ' . _DB_PREFIX_ . 'hiemailverification 
            SET verified = 1
            WHERE id_customer IN (' . implode(',', $cutomersIds) . ')');
    }

    public function updateAccountStatus($id_hiemailverification, $status)
    {
        return Db::getInstance()->execute('
            UPDATE ' . _DB_PREFIX_ . 'hiemailverification 
            SET verified = ' . (int) $status . '
            WHERE id_hiemailverification =' . (int) $id_hiemailverification);
    }

    public function checkEmailVerification()
    {
        if ($this->isCustomerVerified($this->context->customer->id) || Dispatcher::getInstance()->getController() == 'verification') {
            return;
        }

        return $this->display(__FILE__, 'email-verification-notification.tpl');
    }

    public function restrictOrderPageAccess()
    {
        if (!$this->restrict_email_verification || (!$this->context->customer->isLogged() && !$this->context->customer->email)) {
            return;
        }

        if ($this->isCustomerVerified($this->context->customer->id)) {
            return;
        }

        if (Dispatcher::getInstance()->getController() != 'order' && Dispatcher::getInstance()->getController() != 'orderopc') {
            return;
        }

        Tools::redirect($this->context->link->getModuleLink($this->name, 'verification', ['secure_key' => $this->secure_key, 'verification_required' => 1]));
    }

    public function getBrowser($userAgent)
    {
        $browserArray = [
            'Chrome' => 'Chrome/',
            'Safari' => 'Safari',
            'Safari iPad' => 'iPad',
            'Firefox' => 'Firefox/',
            'Opera' => 'Opera',
            'IE 11' => 'Trident',
            'IE 10' => 'MSIE 10',
            'IE 9' => 'MSIE 9',
            'IE 8' => 'MSIE 8',
            'IE 7' => 'MSIE 7',
            'IE 6' => 'MSIE 6',
        ];
        foreach ($browserArray as $k => $value) {
            if (strstr($userAgent, $value)) {
                $result = Db::getInstance(_PS_USE_SQL_SLAVE_)->getRow('
                SELECT `id_web_browser`
                FROM `' . _DB_PREFIX_ . 'web_browser` wb
                WHERE wb.`name` = \'' . pSQL($k) . '\'');

                return $result['id_web_browser'];
            }
        }

        return null;
    }

    public function getOs($userAgent)
    {
        $osArray = [
            'Windows 10' => 'Windows NT 10',
            'Windows 8.1' => 'Windows NT 6.3',
            'Windows 8' => 'Windows NT 6.2',
            'Windows 7' => 'Windows NT 6.1',
            'Windows Vista' => 'Windows NT 6.0',
            'Windows XP' => 'Windows NT 5',
            'MacOsX' => 'Mac OS X',
            'Android' => 'Android',
            'Linux' => 'X11',
        ];

        foreach ($osArray as $k => $value) {
            if (strstr($userAgent, $value)) {
                $result = Db::getInstance(_PS_USE_SQL_SLAVE_)->getRow('
                SELECT `id_operating_system`
                FROM `' . _DB_PREFIX_ . 'operating_system` os
                WHERE os.`name` = \'' . pSQL($k) . '\'');

                return $result['id_operating_system'];
            }
        }

        return null;
    }

    // since 1.4.3
    public function hookActionNewsletterRegistrationBefore($params)
    {
        if ($params['action'] == '0') {
            if (!$this->validateNewsletterForm()) {
                $params['hookError'] = $this->getVerificationString();
            } elseif ($this->isBlacklisted($params['email'])) {
                $params['hookError'] = $this->getContactBlacklistedString();
            }
        }

        return true;
    }

    public function hookDisplayHeader()
    {
        if ($this->isIPBlocked()) {
            header('HTTP/1.0 403 Forbidden');
            exit;
        }

        $this->restrictOrderPageAccess();

        $enableContactPageCaptcha = false;
        if (Dispatcher::getInstance()->getController() == 'contact' && $this->recaptcha_contact) {
            $enableContactPageCaptcha = true;
        }

        // Media::addJsDef([
        //     'hirEnableMailalert' => $this->recaptcha_mailalert,
        //     'recaptcha_position_contact_us' => $this->recaptcha_position_contact_us,
        //     'recaptcha_position_registration' => ($this->isCheckoutPage() ? $this->recaptcha_position_registration_checkout : $this->recaptcha_position_registration),
        //     'recaptcha_position_newsletter' => $this->recaptcha_position_newsletter,
        //     'recaptcha_position_login' => $this->recaptcha_position_login,
        //     'recaptcha_position_password' => $this->recaptcha_position_password,
        //     'recaptcha_position_mailalert' => $this->recaptcha_position_mailalert,
        //     'recaptcha_position_productcomment' => $this->recaptcha_position_productcomment,
        // ]);
        $this->context->controller->addJS($this->_path . 'views/js/front.js');

        if ($this->email_verification && ($this->context->customer->isLogged() || $this->context->customer->email)) {
            $this->context->controller->addJS($this->_path . 'views/js/verification.js');
        }

        $this->context->smarty->assign([
            'langISO' => $this->recaptcha_language == 1 ? $this->context->language->iso_code : '',
            'hirVersion' => $this->recaptcha_version,
            // 'psv' => $this->psv,
            // 'hiRecaptchaSiteKey' => $this->site_key,
            // 'hirecaptchaTheme' => $this->recaptcha_theme,
            // 'hirecaptchaSize' => $this->recaptcha_version == 3 ? 'invisible' : $this->recaptcha_size,
            // 'hirecaptchaContact' => $this->recaptcha_contact,
            // 'hirEnableContactPageCaptcha' => $enableContactPageCaptcha,
            // 'hirEnableAuthPageCaptcha' => $this->enableRegistrationFormCaptcha(),
            // 'hirEnableNewsletter' => $this->recaptcha_newsletter,
            // 'hirEnableLogin' => $this->recaptcha_login,
            // 'hirEnablePassword' => $this->recaptcha_passsword,
            // 'hirEnableMailalert' => $this->recaptcha_mailalert,
            // 'hirEnableProductcomment' => $this->recaptcha_productcomment,
            // 'hi_recaptcha_Controller' => $this->context->link->getModuleLink($this->name, 'validate'),
            // 'hi_recaptcha_verification_controller' => $this->context->link->getModuleLink($this->name, 'verification'),
            // 'hi_recaptcha_secure_key' => $this->secure_key,
        ]);

        $settings = [
            'psv' => $this->psv,
            'siteKey' => $this->site_key,
            'theme' => $this->recaptcha_theme,
            'size' => $this->recaptcha_version == 3 ? 'invisible' : $this->recaptcha_size,
            'version' => $this->recaptcha_version,

            'contact' => $enableContactPageCaptcha,
            'contactPosition' => $this->recaptcha_position_contact_us,
            'contactFormSelector' => $this->contactFormSelector,
            'contactFormPlaceholder' => $this->contactFormPlaceholder,
            'contactFormButtonSelector' => $this->contactFormButtonSelector,

            'registration' => $this->enableRegistrationFormCaptcha(),
            'registrationPosition' => ($this->isCheckoutPage() ? $this->recaptcha_position_registration_checkout : $this->recaptcha_position_registration),
            'registrationFormSelector' => $this->registrationFormSelector,
            'registrationFormButtonSelector' => $this->registrationFormButtonSelector,

            'newsletter' => $this->recaptcha_newsletter,
            'newsletterPosition' => $this->recaptcha_position_newsletter,
            'newsletterFormSelector' => $this->newsletterFormSelector,
            'newsletterFormPlaceholder' => $this->newsletterFormPlaceholder,
            'newsletterFormButtonSelector' => $this->newsletterFormButtonSelector,

            'login' => $this->recaptcha_login,
            'loginPosition' => $this->recaptcha_position_login,
            'loginFormSelector' => $this->loginFormSelector,
            'loginFormPlaceholder' => $this->loginFormPlaceholder,
            'loginFormButtonSelector' => $this->loginFormButtonSelector,

            'passwordReset' => $this->recaptcha_passsword,
            'passwordResetPosition' => $this->recaptcha_position_password,
            'passwordResetFormSelector' => $this->passwordResetFormSelector,
            'passwordResetFormPlaceholder' => $this->passwordResetFormPlaceholder,
            'passwordResetFormButtonSelector' => $this->passwordResetFormButtonSelector,

            'mailAlert' => $this->recaptcha_mailalert,
            'mailAlertPosition' => $this->recaptcha_position_mailalert,

            'productComment' => $this->recaptcha_productcomment,
            'productCommentPosition' => $this->recaptcha_position_productcomment,

            'validationUrl' => $this->context->link->getModuleLink($this->name, 'validate'),
            'verifictionUrl' => $this->context->link->getModuleLink($this->name, 'verification'),
            'key' => $this->secure_key,
        ];

        Media::addJsDef([
            'hiRecaptchaSettings' => $settings,
        ]);

        return $this->display(__FILE__, 'header.tpl');
    }

    public function hookActionAdminLoginControllerSetMedia($params)
    {
        if ($this->recaptcha_admin) {
            if ($this->recaptcha_version == 2) {
                $script = 'https://www.google.com/recaptcha/api.js?onload=hirecaptchaOnloadCallback&render=explicit&hl=' . $this->context->language->iso_code;
            } else {
                $script = 'https://www.google.com/recaptcha/api.js?onload=hirecaptchaOnloadCallback3&render=explicit&hl=' . $this->context->language->iso_code;
            }

            Media::addJsDef([
                'psv' => $this->psv,
                'hiRecaptchaSiteKey' => $this->site_key,
                'hirecaptchaTheme' => $this->recaptcha_theme,
                'hirecaptchaSize' => $this->recaptcha_version == 3 ? 'invisible' : $this->recaptcha_size,
                'hirVersion' => $this->recaptcha_version,
                'hi_recaptcha_controller' => $this->context->link->getModuleLink($this->name, 'validate'),
                'hi_recaptcha_secure_key' => $this->secure_key,
                'recaptcha_position_admin' => $this->recaptcha_position_admin,
            ]);

            $this->context->controller->addJS($script);
        }
    }

    public function hookDisplayAdminLogin($params)
    {
        if ($this->recaptcha_admin) {
            $this->context->smarty->assign('path', $this->_path);

            return $this->display(__FILE__, 'admin-login.tpl');
        }
    }

    public function hookDisplayBanner($params)
    {
        if (Tools::getIsset('account_verified')) {
            $this->context->smarty->assign([
                'account_verified' => Tools::getValue('account_verified'),
            ]);

            return $this->display(__FILE__, 'account-verified.tpl');
        }
        if ($this->email_verification && ($this->context->customer->isLogged() || $this->context->customer->email)) {
            return $this->checkEmailVerification();
        }
    }

    public function isCheckoutPage()
    {
        $checkoutPages = ['order', 'orderopc'];

        if (in_array(Dispatcher::getInstance()->getController(), $checkoutPages)) {
            return true;
        }

        // PS 1.6 OPC
        if (Tools::getIsset('opc_id_customer')) {
            return true;
        }

        return false;
    }

    public function isNonSupportedCheckoutPage()
    {
        $checkoutPages = ['orderopc'];

        if (in_array(Dispatcher::getInstance()->getController(), $checkoutPages)) {
            return true;
        }

        return false;
    }

    public function isRegistrationPage()
    {
        $registrationPages = [
            'authentication', // PS 1.6, 1.7
            'registration', // PS 8
        ];

        // PS 1.6 OPC
        if (Tools::getIsset('opc_id_customer')) {
            return false;
        }

        if (in_array(Dispatcher::getInstance()->getController(), $registrationPages)) {
            return true;
        }

        return false;
    }

    public function enableRegistrationFormCaptcha()
    {
        if (($this->recaptcha_auth && $this->isRegistrationPage()) || ($this->recaptcha_auth_checkout && $this->isCheckoutPage())) {
            return true;
        }

        return false;
    }

    public function hookDisplayCustomerAccountForm($params)
    {
        // we have a separate option to enable reCAPTCHA for checkout registration form
        if ($this->enableRegistrationFormCaptcha()) {
            $this->context->smarty->assign([
                'psv' => $this->psv,
                'isCheckoutPage' => $this->isCheckoutPage(),
            ]);

            return $this->display(__FILE__, 'customerAccountForm.tpl');
        }
    }

    public function hookAdditionalCustomerFormFields($params)
    {
        if (!$this->enableRegistrationFormCaptcha() || !$this->isCheckoutPage()) {
            return;
        }

        return [
            (new FormField())->setName('hi_recaptcha_validation')->setType('hidden')->setLabel(''),
        ];
    }

    // Use this only for PS 1.7+ checkout registration form
    public function hookValidateCustomerFormFields($params)
    {
        if (!$this->isCheckoutPage()) {
            return true;
        }

        if (!$this->validateAuthForm()) {
            $this->context->controller->errors[] = $this->l('Please verify you are not a robot.');

            return $params['fields'][0]->addError($this->l('Please verify you are not a robot.'));
        }

        if ($this->isBlacklisted(Tools::getValue('email'))) {
            $this->context->controller->errors[] = $this->l('You can\'t register using this email address.');

            return $params['fields'][0]->addError($this->l('You can\'t register using this email address.'));
        }

        return true;
    }

    // keep this only for PS 1.6 or Registration page in PS 1.7+
    public function hookActionSubmitAccountBefore($params)
    {
        if ($this->psv >= 1.7 && $this->isCheckoutPage()) {
            return true;
        }

        if (!$this->validateAuthForm()) {
            $this->context->controller->errors[] = $this->l('Please verify you are not a robot.');

            return false;
        }

        if ($this->isBlacklisted(Tools::getValue('email'))) {
            $this->context->controller->errors[] = $this->l('You can\'t register using this email address.');

            return false;
        }

        return true;
    }

    // keep this only for PS 1.6 or Registration page in PS 1.7+
    public function hookActionBeforeSubmitAccount($params)
    {
        if ($this->psv >= 1.7 && $this->isCheckoutPage()) {
            return true;
        }

        if (!$this->validateAuthForm()) {
            $this->context->controller->errors[] = Tools::displayError('Please verify you are not a robot.');

            return false;
        }

        if ($this->isBlacklisted(Tools::getValue('email'))) {
            $this->context->controller->errors[] = $this->l('You can\'t register using this email address.');

            return false;
        }

        return true;
    }

    public function hookActionCustomerAccountAdd($params)
    {
        if ($this->email_verification) {
            $customer = $params['newCustomer'];
            // check if email address already exists (Guest checkout)
            $result = Db::getInstance()->getRow('
                SELECT *
                FROM `' . _DB_PREFIX_ . 'hiemailverification`
                WHERE `id_customer` = ' . (int) $customer->id);

            if (!$result) {
                $this->addCustomerForEmailVerification($customer->id);
                $this->sendVerificationEmail($customer->id);
            }
        }
    }

    public function hookActionObjectCustomerDeleteAfter($params)
    {
        Db::getInstance()->delete('hiemailverification', 'id_customer = ' . (int) $params['object']->id);
    }

    public function hookActionDeleteGDPRCustomer($customer)
    {
        if (!empty($customer['email']) && Validate::isEmail($customer['email'])) {
            $sql = 'DELETE FROM ' . _DB_PREFIX_ . "hirecaptchalog WHERE email = '" . pSQL($customer['email']) . "'";
            if (Db::getInstance()->execute($sql)) {
                return json_encode(true);
            }

            return json_encode($this->l('Unable to delete customer details using email'));
        }
    }

    public function getVerificationString()
    {
        return $this->l('Please verify you are not a robot.');
    }

    public function getContactBlacklistedString()
    {
        return $this->l('You can\'t contact us using this email address.');
    }

    public function hookDisplayHiRecaptcha($params)
    {
        $idForm = isset($params['idForm']) ? $params['idForm'] : null;

        if (!$idForm) {
            return;
        }

        $this->context->smarty->assign([
            'idForm' => $idForm,
        ]);

        return $this->display(__FILE__, 'custom-recaptcha.tpl');
    }

    public function validateCustomRecaptcha()
    {
        $token = Tools::getValue('recaptcha');
        if (empty($token)) {
            return false;
        }

        $response = $token['token'];
        $idForm = $token['idForm'];

        if (!$this->validateRecaptcha($response, $idForm)) {
            return false;
        } else {
            return true;
        }
    }
}
