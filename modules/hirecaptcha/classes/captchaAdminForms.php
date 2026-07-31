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

class HiCaptchaAdminForms
{
    public $module;
    public $name;
    public $context;

    public function __construct($module)
    {
        $this->module = $module;
        $this->name = $module->name;
        $this->context = Context::getContext();
    }

    public function renderSettingsForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('reCAPTCHA Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'text',
                        'label' => $this->l('Site Key (V2 Checkbox)'),
                        'name' => 'site_key_2_checkbox',
                        'form_group_class' => 'site_key_2_checkbox' . (($this->module->recaptcha_version == 3 || $this->module->recaptcha_type == 2) ? ' hi-module-hide' : ''),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Secret Key (V2 Checkbox)'),
                        'name' => 'secret_key_2_checkbox',
                        'form_group_class' => 'site_key_2_checkbox' . (($this->module->recaptcha_version == 3 || $this->module->recaptcha_type == 2) ? ' hi-module-hide' : ''),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Site Key (V2 Invisible)'),
                        'name' => 'site_key_2_invisible',
                        'form_group_class' => 'site_key_2_invisible' . (($this->module->recaptcha_version == 3 || $this->module->recaptcha_type == 1) ? ' hi-module-hide' : ''),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Secret Key (V2 Invisible)'),
                        'name' => 'secret_key_2_invisible',
                        'form_group_class' => 'site_key_2_invisible' . (($this->module->recaptcha_version == 3 || $this->module->recaptcha_type == 1) ? ' hi-module-hide' : ''),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Site Key (V3)'),
                        'name' => 'site_key_3',
                        'form_group_class' => 'site_key_3' . ($this->module->recaptcha_version == 2 ? ' hi-module-hide' : ''),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Secret Key (V3)'),
                        'name' => 'secret_key_3',
                        'form_group_class' => 'site_key_3' . ($this->module->recaptcha_version == 2 ? ' hi-module-hide' : ''),
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('reCAPTCHA version'),
                        'name' => 'recaptcha_version',
                        'values' => [
                            [
                                'id' => 'recaptcha_version_3',
                                'value' => 3,
                                'label' => $this->l('reCAPTCHA v3'),
                            ],
                            [
                                'id' => 'recaptcha_version_2',
                                'value' => 2,
                                'label' => $this->l('reCAPTCHA v2'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('reCAPTCHA type'),
                        'name' => 'recaptcha_type',
                        'class' => 'btn btn-default',
                        'form_group_class' => 'recaptcha-type' . ($this->module->recaptcha_version == 3 ? ' hi-module-hide' : ''),
                        'values' => [
                            [
                                'id' => 'recaptcha_type_checkbox',
                                'value' => 1,
                                'label' => $this->l('"I\'m not a robot" Checkbox'),
                            ],
                            [
                                'id' => 'recaptcha_type_invisible',
                                'value' => 2,
                                'label' => $this->l('Invisible reCAPTCHA badge'),
                            ],
                        ],
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('The color theme of the widget'),
                        'name' => 'recaptcha_theme',
                        'values' => [
                            [
                                'id' => 'recaptcha_theme_light',
                                'value' => 'light',
                                'label' => $this->l('Light'),
                            ],
                            [
                                'id' => 'recaptcha_them_dark',
                                'value' => 'dark',
                                'label' => $this->l('Dark'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('The size of the widget'),
                        'name' => 'recaptcha_size',
                        'values' => [
                            [
                                'id' => 'recaptcha_size_normal',
                                'value' => 'normal',
                                'label' => $this->l('Normal'),
                            ],
                            [
                                'id' => 'recaptcha_size_compact',
                                'value' => 'compact',
                                'label' => $this->l('Compact'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-size' . (($this->module->recaptcha_version != 2 || $this->module->recaptcha_type == 2) ? ' hi-module-hide' : ''),
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('reCAPTCHA language'),
                        'name' => 'recaptcha_language',
                        'values' => [
                            [
                                'id' => 'recaptcha_language_shop',
                                'value' => 1,
                                'label' => $this->l('Shop language'),
                            ],
                            [
                                'id' => 'recaptcha_language_browser',
                                'value' => 2,
                                'label' => $this->l('Browser language'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                    ],
                    [
                        'type' => 'slider',
                        'label' => $this->l('Minimum reCAPTCHA score required to pass the validation (V3 only)'),
                        'name' => 'recaptcha_min_score',
                        'desc' => $this->l('0.0 is very likely a bot. - 1.0 is very likely a good interaction'),
                        'form_group_class' => 'recaptcha_min_score' . ($this->module->recaptcha_version != 3 ? ' hi-module-hide' : ''),
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable Logs'),
                        'name' => 'recaptcha_log',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_log_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_log_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'desc' => $this->l('This will log all failed attempts'),
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Clean Database when module uninstalled'),
                        'name' => 'clean_db',
                        'is_bool' => true,
                        'desc' => $this->l('Not recommended, use this only when you’re not going to use the module'),
                        'values' => [
                            [
                                'id' => 'clean_db_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'clean_db_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submit_settings_form',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=generel_settings';
        $helper->module = $this->module;
        $helper->tpl_vars = [
            'fields_value' => [
                'clean_db' => $this->module->clean_db,
                'site_key' => $this->module->site_key,
                'secret_key' => $this->module->secret_key,
                'recaptcha_version' => $this->module->recaptcha_version,
                'recaptcha_type' => $this->module->recaptcha_type,
                'recaptcha_theme' => $this->module->recaptcha_theme,
                'recaptcha_size' => ($this->module->recaptcha_size == 'invisible' ? 'normal' : $this->module->recaptcha_size),
                'recaptcha_language' => $this->module->recaptcha_language,
                'recaptcha_min_score' => $this->module->recaptcha_min_score,
                'recaptcha_log' => $this->module->recaptcha_log,

                'site_key_2_checkbox' => $this->module->site_key_2_checkbox,
                'secret_key_2_checkbox' => $this->module->secret_key_2_checkbox,
                'site_key_2_invisible' => $this->module->site_key_2_invisible,
                'secret_key_2_invisible' => $this->module->secret_key_2_invisible,
                'site_key_3' => $this->module->site_key_3,
                'secret_key_3' => $this->module->secret_key_3,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderContactFormSettings()
    {
        $contactDefaultSelectors = $this->module->getDefaultContactFormSelectors();

        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Contact Form Settings'),
                    'icon' => 'icon-support',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable reCAPTCHA for Contact Us form'),
                        'name' => 'recaptcha_contact',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_contact_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_contact_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'doc' => 'enableContactFormCaptcha',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('invisible reCAPTCHA position for Contact Us form'),
                        'name' => 'recaptcha_position_contact_us',
                        'values' => [
                            [
                                'id' => 'recaptcha_position_contact_us_left',
                                'value' => 'bottomleft',
                                'label' => $this->l('Left'),
                            ],
                            [
                                'id' => 'recaptcha_position_contact_us_right',
                                'value' => 'bottomright',
                                'label' => $this->l('Right'),
                            ],
                            [
                                'id' => 'recaptcha_position_contact_us_inline',
                                'value' => 'inline',
                                'label' => $this->l('Inline'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-invisible-position' . ($this->module->recaptcha_version == 2 && $this->module->recaptcha_type != 2 ? ' hi-module-hide' : ''),
                        'doc' => 'invisibleCaptchaPosition',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Contact Form Selector'),
                        'name' => 'contactFormSelector',
                        'doc' => 'contactFormSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $contactDefaultSelectors['HGR_RECAPTCHA_CONTACT_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Contact Form Placeholder'),
                        'name' => 'contactFormPlaceholder',
                        'doc' => 'contactFormPlaceholder',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $contactDefaultSelectors['HGR_RECAPTCHA_CONTACT_PLACEHOLDER'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Contact Form Button Selector'),
                        'name' => 'contactFormButtonSelector',
                        'doc' => 'contactFormButtonSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $contactDefaultSelectors['HGR_RECAPTCHA_CONTACT_BUTTON_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submitContactFormSettings',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=contactForm';
        $helper->module = $this->module;
        $helper->tpl_vars = [
            'fields_value' => [
                'recaptcha_contact' => $this->module->recaptcha_contact,
                'recaptcha_position_contact_us' => $this->module->recaptcha_position_contact_us,
                'contactFormSelector' => $this->module->contactFormSelector,
                'contactFormPlaceholder' => $this->module->contactFormPlaceholder,
                'contactFormButtonSelector' => $this->module->contactFormButtonSelector,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderRegistrationFormSettings()
    {
        $registrationDefaultSelectors = $this->module->getDefaultRegistrationFormSelectors();

        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Contact Form Settings'),
                    'icon' => 'icon-support',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable reCAPTCHA for registration form'),
                        'name' => 'recaptcha_auth',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_auth_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_auth_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'doc' => 'enableRegistrationFormCaptcha',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('invisible reCAPTCHA position for Registration form'),
                        'name' => 'recaptcha_position_registration',
                        'values' => [
                            [
                                'id' => 'recaptcha_position_registration_left',
                                'value' => 'bottomleft',
                                'label' => $this->l('Left'),
                            ],
                            [
                                'id' => 'recaptcha_position_registration_right',
                                'value' => 'bottomright',
                                'label' => $this->l('Right'),
                            ],
                            [
                                'id' => 'recaptcha_position_registration_inline',
                                'value' => 'inline',
                                'label' => $this->l('Inline'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-invisible-position' . ($this->module->recaptcha_version == 2 && $this->module->recaptcha_type != 2 ? ' hi-module-hide' : ''),
                        'doc' => 'invisibleCaptchaPosition',
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable reCAPTCHA for checkout registration form'),
                        'name' => 'recaptcha_auth_checkout',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_auth_checkout_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_auth_checkout_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'doc' => 'enableCheckoutRegistrationFormCaptcha',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('invisible reCAPTCHA position for Checkout Registration form'),
                        'name' => 'recaptcha_position_registration_checkout',
                        'values' => [
                            [
                                'id' => 'recaptcha_position_registration_checkout_left',
                                'value' => 'bottomleft',
                                'label' => $this->l('Left'),
                            ],
                            [
                                'id' => 'recaptcha_position_registration_checkout_right',
                                'value' => 'bottomright',
                                'label' => $this->l('Right'),
                            ],
                            [
                                'id' => 'recaptcha_position_registration_checkout_inline',
                                'value' => 'inline',
                                'label' => $this->l('Inline'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-invisible-position' . ($this->module->recaptcha_version == 2 && $this->module->recaptcha_type != 2 ? ' hi-module-hide' : ''),
                        'doc' => 'invisibleCaptchaPosition',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Registration Form Selector'),
                        'name' => 'registrationFormSelector',
                        'doc' => 'registrationFormSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $registrationDefaultSelectors['HGR_RECAPTCHA_REGISTRATION_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Registration Form Button Selector'),
                        'name' => 'registrationFormButtonSelector',
                        'doc' => 'registrationFormButtonSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $registrationDefaultSelectors['HGR_RECAPTCHA_REGISTRATION_BUTTON_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submitRegistrationFormSettings',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=registrationForm';
        $helper->module = $this->module;
        $helper->tpl_vars = [
            'fields_value' => [
                'recaptcha_auth' => $this->module->recaptcha_auth,
                'recaptcha_auth_checkout' => $this->module->recaptcha_auth_checkout,
                'recaptcha_position_registration' => $this->module->recaptcha_position_registration,
                'recaptcha_position_registration_checkout' => $this->module->recaptcha_position_registration_checkout,
                'registrationFormSelector' => $this->module->registrationFormSelector,
                'registrationFormButtonSelector' => $this->module->registrationFormButtonSelector,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderNewsletterFormSettings()
    {
        $newsletterDefaultSelectors = $this->module->getDefaultNewsletterFormSelectors();

        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Newsletter Form Settings'),
                    'icon' => 'icon-support',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable reCAPTCHA for Newsletter Subscription form'),
                        'name' => 'recaptcha_newsletter',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_newsletter_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_newsletter_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'doc' => 'enableNewsletterFormCaptcha',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('invisible reCAPTCHA position for Newsletter Subscription form'),
                        'name' => 'recaptcha_position_newsletter',
                        'values' => [
                            [
                                'id' => 'recaptcha_position_newsletter_left',
                                'value' => 'bottomleft',
                                'label' => $this->l('Left'),
                            ],
                            [
                                'id' => 'recaptcha_position_newsletter_right',
                                'value' => 'bottomright',
                                'label' => $this->l('Right'),
                            ],
                            [
                                'id' => 'recaptcha_position_newsletter_inline',
                                'value' => 'inline',
                                'label' => $this->l('Inline'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-invisible-position' . ($this->module->recaptcha_version == 2 && $this->module->recaptcha_type != 2 ? ' hi-module-hide' : ''),
                        'doc' => 'invisibleCaptchaPosition',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Newsletter Form Selector'),
                        'name' => 'newsletterFormSelector',
                        'doc' => 'newsletterFormSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Newsletter Form Placeholder'),
                        'name' => 'newsletterFormPlaceholder',
                        'doc' => 'newsletterFormPlaceholder',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_PLACEHOLDER'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Newsletter Form Button Selector'),
                        'name' => 'newsletterFormButtonSelector',
                        'doc' => 'newsletterFormButtonSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $newsletterDefaultSelectors['HGR_RECAPTCHA_NEWSLETTER_BUTTON_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submitNewsletterFormSettings',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=newsletterForm';
        $helper->module = $this->module;
        $helper->tpl_vars = [
            'fields_value' => [
                'recaptcha_newsletter' => $this->module->recaptcha_newsletter,
                'recaptcha_position_newsletter' => $this->module->recaptcha_position_newsletter,
                'newsletterFormSelector' => $this->module->newsletterFormSelector,
                'newsletterFormPlaceholder' => $this->module->newsletterFormPlaceholder,
                'newsletterFormButtonSelector' => $this->module->newsletterFormButtonSelector,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderLoginFormSettings()
    {
        $loginDefaultSelectors = $this->module->getDefaultLoginFormSelectors();

        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Login Form Settings'),
                    'icon' => 'icon-support',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable reCAPTCHA for Login form'),
                        'name' => 'recaptcha_login',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_login_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_login_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'doc' => 'enableLoginFormCaptcha',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('invisible reCAPTCHA position for Login form'),
                        'name' => 'recaptcha_position_login',
                        'values' => [
                            [
                                'id' => 'recaptcha_position_login_left',
                                'value' => 'bottomleft',
                                'label' => $this->l('Left'),
                            ],
                            [
                                'id' => 'recaptcha_position_login_right',
                                'value' => 'bottomright',
                                'label' => $this->l('Right'),
                            ],
                            [
                                'id' => 'recaptcha_position_login_inline',
                                'value' => 'inline',
                                'label' => $this->l('Inline'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-invisible-position' . ($this->module->recaptcha_version == 2 && $this->module->recaptcha_type != 2 ? ' hi-module-hide' : ''),
                        'doc' => 'invisibleCaptchaPosition',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Login Form Selector'),
                        'name' => 'loginFormSelector',
                        'doc' => 'loginFormSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Login Form Placeholder'),
                        'name' => 'loginFormPlaceholder',
                        'doc' => 'loginFormPlaceholder',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_PLACEHOLDER'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Login Form Button Selector'),
                        'name' => 'loginFormButtonSelector',
                        'doc' => 'loginFormButtonSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $loginDefaultSelectors['HGR_RECAPTCHA_LOGIN_BUTTON_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submitLoginFormSettings',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=loginForm';
        $helper->module = $this->module;
        $helper->tpl_vars = [
            'fields_value' => [
                'recaptcha_login' => $this->module->recaptcha_login,
                'recaptcha_position_login' => $this->module->recaptcha_position_login,
                'loginFormSelector' => $this->module->loginFormSelector,
                'loginFormPlaceholder' => $this->module->loginFormPlaceholder,
                'loginFormButtonSelector' => $this->module->loginFormButtonSelector,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderPasswordResetFormSettings()
    {
        $passwordResetDefaultSelectors = $this->module->getDefaultPasswordResetFormSelectors();

        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Password Reset Form Settings'),
                    'icon' => 'icon-support',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable reCAPTCHA for Password Reset form'),
                        'name' => 'recaptcha_passsword',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_passsword_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_passsword_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'doc' => 'enablePasswordResetFormCaptcha',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('invisible reCAPTCHA position for Password Reset form'),
                        'name' => 'recaptcha_position_password',
                        'values' => [
                            [
                                'id' => 'recaptcha_position_password_left',
                                'value' => 'bottomleft',
                                'label' => $this->l('Left'),
                            ],
                            [
                                'id' => 'recaptcha_position_password_right',
                                'value' => 'bottomright',
                                'label' => $this->l('Right'),
                            ],
                            [
                                'id' => 'recaptcha_position_password_inline',
                                'value' => 'inline',
                                'label' => $this->l('Inline'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-invisible-position' . ($this->module->recaptcha_version == 2 && $this->module->recaptcha_type != 2 ? ' hi-module-hide' : ''),
                        'doc' => 'invisibleCaptchaPosition',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Password Reset Form Selector'),
                        'name' => 'passwordResetFormSelector',
                        'doc' => 'passwordResetFormSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Password Reset Form Placeholder'),
                        'name' => 'passwordResetFormPlaceholder',
                        'doc' => 'passwordResetFormPlaceholder',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_PLACEHOLDER'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Password Reset Form Button Selector'),
                        'name' => 'passwordResetFormButtonSelector',
                        'doc' => 'passwordResetFormButtonSelector',
                        'suffix' => $this->module->renderLink('#', $this->l('Reset'), '_self', 'hi-recaptcha-reset-selector', [
                            'default-selector' => $passwordResetDefaultSelectors['HGR_RECAPTCHA_PASSWORD_RESET_BUTTON_SELECTOR'],
                        ]),
                        'form_group_class' => 'hi-recaptcha-selector-form-input',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submitPasswordResetFormSettings',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=passwordResetForm';
        $helper->module = $this->module;
        $helper->tpl_vars = [
            'fields_value' => [
                'recaptcha_passsword' => $this->module->recaptcha_passsword,
                'recaptcha_position_password' => $this->module->recaptcha_position_password,
                'passwordResetFormSelector' => $this->module->passwordResetFormSelector,
                'passwordResetFormPlaceholder' => $this->module->passwordResetFormPlaceholder,
                'passwordResetFormButtonSelector' => $this->module->passwordResetFormButtonSelector,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderMailAlertFormSettings()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Mail Alert Form Settings'),
                    'icon' => 'icon-support',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable reCAPTCHA for Mail Alert form'),
                        'name' => 'recaptcha_mailalert',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_mailalert_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_mailalert_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'doc' => 'enableMailAlertFormCaptcha',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('invisible reCAPTCHA position for Mail Alert form'),
                        'name' => 'recaptcha_position_mailalert',
                        'values' => [
                            [
                                'id' => 'recaptcha_position_mailalert_left',
                                'value' => 'bottomleft',
                                'label' => $this->l('Left'),
                            ],
                            [
                                'id' => 'recaptcha_position_mailalert_right',
                                'value' => 'bottomright',
                                'label' => $this->l('Right'),
                            ],
                            [
                                'id' => 'recaptcha_position_mailalert_inline',
                                'value' => 'inline',
                                'label' => $this->l('Inline'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-invisible-position' . ($this->module->recaptcha_version == 2 && $this->module->recaptcha_type != 2 ? ' hi-module-hide' : ''),
                        'doc' => 'invisibleCaptchaPosition',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submitMailAlertFormSettings',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=mailAlertForm';
        $helper->module = $this->module;
        $helper->tpl_vars = [
            'fields_value' => [
                'recaptcha_mailalert' => $this->module->recaptcha_mailalert,
                'recaptcha_position_mailalert' => $this->module->recaptcha_position_mailalert,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderProductCommentFormSettings()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Product Comment Form Settings'),
                    'icon' => 'icon-support',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable reCAPTCHA for Product Comment form'),
                        'name' => 'recaptcha_productcomment',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_productcomment_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_productcomment_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'doc' => 'enableProductCommentFormCaptcha',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('invisible reCAPTCHA position for Product Comment form'),
                        'name' => 'recaptcha_position_productcomment',
                        'values' => [
                            [
                                'id' => 'recaptcha_position_productcomment_left',
                                'value' => 'bottomleft',
                                'label' => $this->l('Left'),
                            ],
                            [
                                'id' => 'recaptcha_position_productcomment_right',
                                'value' => 'bottomright',
                                'label' => $this->l('Right'),
                            ],
                            [
                                'id' => 'recaptcha_position_productcomment_inline',
                                'value' => 'inline',
                                'label' => $this->l('Inline'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-invisible-position' . ($this->module->recaptcha_version == 2 && $this->module->recaptcha_type != 2 ? ' hi-module-hide' : ''),
                        'doc' => 'invisibleCaptchaPosition',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submitProductCommentFormSettings',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=productCommentForm';
        $helper->module = $this->module;
        $helper->tpl_vars = [
            'fields_value' => [
                'recaptcha_productcomment' => $this->module->recaptcha_productcomment,
                'recaptcha_position_productcomment' => $this->module->recaptcha_position_productcomment,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderAdminLoginFormSettings()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Admin Login Form Settings'),
                    'icon' => 'icon-support',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable reCAPTCHA for Admin Login form'),
                        'name' => 'recaptcha_admin',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'recaptcha_admin_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'recaptcha_admin_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'doc' => 'enableAdminLoginFormCaptcha',
                    ],
                    [
                        'type' => 'radio',
                        'label' => $this->l('invisible reCAPTCHA position for Admin Login form'),
                        'name' => 'recaptcha_position_admin',
                        'values' => [
                            [
                                'id' => 'recaptcha_position_admin_left',
                                'value' => 'bottomleft',
                                'label' => $this->l('Left'),
                            ],
                            [
                                'id' => 'recaptcha_position_admin_right',
                                'value' => 'bottomright',
                                'label' => $this->l('Right'),
                            ],
                            [
                                'id' => 'recaptcha_position_admin_inline',
                                'value' => 'inline',
                                'label' => $this->l('Inline'),
                            ],
                        ],
                        'class' => 'btn btn-default',
                        'form_group_class' => 'hi-recaptcha-invisible-position' . ($this->module->recaptcha_version == 2 && $this->module->recaptcha_type != 2 ? ' hi-module-hide' : ''),
                        'doc' => 'invisibleCaptchaPosition',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submitAdminLoginFormSettings',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=adminLoginForm';
        $helper->module = $this->module;
        $helper->tpl_vars = [
            'fields_value' => [
                'recaptcha_admin' => $this->module->recaptcha_admin,
                'recaptcha_position_admin' => $this->module->recaptcha_position_admin,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderWhitelistForm()
    {
        $countries = Country::getCountries($this->context->language->id, false, false, false);
        $countries_options = [];
        foreach ($countries as $country) {
            array_push($countries_options, [
                'id' => $country['id_country'],
                'name' => $country['name'],
            ]);
        }
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Whitelist Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Disable reCAPTCHA for logged in customers'),
                        'name' => 'disable_recaptcha_logged',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'disable_recaptcha_logged_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'disable_recaptcha_logged_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type' => 'textarea',
                        'label' => $this->l('Whitelist IPs'),
                        'name' => 'whitelist_ips',
                        'desc' => $this->l('reCAPTCHA will be disabled for these IP addresses. One address per line'),
                        'rows' => 11,
                    ],
                    [
                        'type' => 'select',
                        'label' => $this->l('Disable reCAPTCHA for selected countries'),
                        'multiple' => true,
                        'name' => 'recaptcha_countries',
                        'id' => 'recaptcha_countries',
                        'options' => [
                            'query' => $countries_options,
                            'id' => 'id',
                            'name' => 'name',
                        ],
                        'doc' => 'disableSelectedCountries',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submit_whitelist_form',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitWhitelistSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->module = $this->module;
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=whitelist_settings';
        $helper->tpl_vars = [
            'fields_value' => [
                'disable_recaptcha_logged' => $this->module->disable_recaptcha_logged,
                'whitelist_ips' => $this->module->whitelist_ips,
                'recaptcha_countries[]' => $this->module->recaptcha_countries,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderBlockForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Ban IP Addresses'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'textarea',
                        'label' => $this->l('Block access for these IP Addresses'),
                        'name' => 'block_ips',
                        'desc' => $this->l('One IP address per line'),
                        'rows' => 11,
                        'doc' => 'blockIPs',
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submit_block_ips_form',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitBlockIPsSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->module = $this->module;
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=block_ips';
        $helper->tpl_vars = [
            'fields_value' => [
                'block_ips' => $this->module->block_ips,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderEmailValidationForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Email Validation Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Ban all known spam and disposable email providers'),
                        'name' => 'ban_spam_emails',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'ban_spam_emails_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'ban_spam_emails_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'desc' => $this->module->renderSpamEmailsDesc(),
                    ],
                    [
                        'type' => 'textarea',
                        'label' => $this->l('Ban Email Addresses'),
                        'name' => 'ban_emails',
                        'desc' => $this->l('One email address per line'),
                        'rows' => 11,
                    ],
                    [
                        'type' => 'textarea',
                        'label' => $this->l('Ban Email Domains'),
                        'name' => 'ban_email_domains',
                        'desc' => $this->l('One domain per line, example: mail.ru'),
                        'rows' => 11,
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submit_email_validation_form',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitEmailValidationSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=email_validation';
        $helper->tpl_vars = [
            'fields_value' => [
                'ban_spam_emails' => $this->module->ban_spam_emails,
                'ban_emails' => $this->module->ban_emails,
                'ban_email_domains' => $this->module->ban_email_domains,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderEmailVerificationForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Email Verification Settings'),
                    'icon' => 'icon-cogs',
                ],
                'desc' => $this->l('Cron URL for reminders: ') . $this->module->getReminderCronURL(),
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable email verification'),
                        'name' => 'email_verification',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'email_verification_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'email_verification_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Restrict access to checkout page when email address is not verified'),
                        'name' => 'restrict_email_verification',
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'restrict_email_verification_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'restrict_email_verification_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'desc' => $this->l('If disabled, customers will be able to place orders without verification'),
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('send reminder email after X days'),
                        'name' => 'reminder_days',
                        'desc' => $this->l('Enter 0 to disable'),
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'name' => 'submit_email_verification_form',
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->submit_action = 'submitEmailVerificationSettings';
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->context->link->getAdminLink(
            'AdminModules',
            false
        ) . '&configure=' . $this->name . '&tab_module=' . $this->module->tab . '&module_name=' . $this->name . '&' . $this->name . '=email_verification';
        $helper->tpl_vars = [
            'fields_value' => [
                'email_verification' => $this->module->email_verification,
                'restrict_email_verification' => $this->module->restrict_email_verification,
                'reminder_days' => $this->module->reminder_days,
            ],
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function renderVerificationList($filters = [], $pageItems = 50, $pageNumber = 1)
    {
        if (!(int) $pageItems) {
            $pageItems = 50;
        }
        if (!(int) $pageNumber) {
            $pageNumber = 1;
        }

        $fieldsList = [
            'email' => [
                'title' => $this->l('Customer Email'),
                'type' => 'text',
                'search' => true,
            ],
            'verified' => [
                'title' => $this->l('Verified'),
                'type' => 'select',
                'search' => true,
                'filter_key' => 'verificationStatus',
                'list' => [
                    1 => $this->l('Yes'),
                    0 => $this->l('No'),
                ],
            ],
            'reminded' => [
                'title' => $this->l('Reminded'),
                'type' => 'select',
                'search' => true,
                'filter_key' => 'reminderStatus',
                'list' => [
                    1 => $this->l('Yes'),
                    0 => $this->l('No'),
                ],
            ],
            'send_reminder' => [
                'title' => $this->l('Actions'),
                'type' => 'text',
                'search' => false,
            ],
            'date_add' => [
                'title' => $this->l('Date'),
                'type' => 'text',
                'search' => false,
            ],
        ];
        $helper = new HelperList();
        $helper->shopLinkType = '';
        $helper->simple_header = false;
        $helper->no_link = true;
        $helper->identifier = 'id_hiemailverification';
        $helper->show_toolbar = false;
        $helper->title = $this->l('Customers');
        $helper->table = 'hiemailverification';
        $helper->module = $this->module;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name . '&' . $this->name . '=email_verification';
        // This is not used, it's just here to display toolbar for badge.
        $helper->toolbar_btn['import'] = [
            'href' => '#',
            'desc' => $this->l('Import Existing Customers'),
        ];
        $customers = $this->module->filterRegistrations($filters, $pageNumber, $pageItems);
        $helper->listTotal = $customers['total'];

        return $helper->generateList($customers['result'], $fieldsList);
    }

    public function renderLogsList($pageNumber = 1, $pageItems = 50)
    {
        if (!(int) $pageItems) {
            $pageItems = 50;
        }
        if (!(int) $pageNumber) {
            $pageNumber = 1;
        }

        $fields_list = [
            'form' => [
                'title' => $this->l('Form'),
                'width' => 140,
                'type' => 'text',
                'search' => false,
            ],
            'email' => [
                'title' => $this->l('Email'),
                'width' => 140,
                'type' => 'text',
                'search' => false,
            ],
            'browser' => [
                'title' => $this->l('Browser'),
                'width' => 140,
                'type' => 'text',
                'search' => false,
            ],
            'os' => [
                'title' => $this->l('OS'),
                'width' => 140,
                'type' => 'text',
                'search' => false,
            ],
            'ip' => [
                'title' => $this->l('IP'),
                'width' => 140,
                'type' => 'text',
                'search' => false,
            ],
            'error' => [
                'title' => $this->l('Error'),
                'width' => 140,
                'type' => 'text',
                'search' => false,
            ],
            'date_add' => [
                'title' => $this->l('Date'),
                'width' => 140,
                'type' => 'text',
                'search' => false,
            ],
        ];
        $helper = new HelperList();
        $helper->shopLinkType = '';
        $helper->simple_header = false;
        $helper->no_link = true;
        $helper->identifier = 'id_hirecaptchalog';
        $helper->show_toolbar = false;
        $helper->title = $this->l('Failed verification logs');
        $helper->table = 'hirecaptchalog';
        $helper->module = $this->module;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name . '&' . $this->name . '=logs';
        $helper->toolbar_btn['delete'] = [
            'href' => '#',
            'desc' => $this->l('Clear Logs'),
        ];

        $logs = $this->module->getLogs($pageNumber, $pageItems);
        $helper->listTotal = $logs['total'];

        return $helper->generateList($logs['result'], $fields_list);
    }

    public function l($string)
    {
        return $this->module->l($string);
    }
}
