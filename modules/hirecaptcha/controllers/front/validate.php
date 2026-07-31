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

class HiRecaptchaValidateModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        parent::initContent();

        if (Tools::getValue('secure_key') != $this->module->secure_key) {
            Tools::redirect($this->context->link->getPageLink('index'));
        }

        if (Tools::getValue('action') == 'validateMailAlert') {
            if (!$this->module->validateMailalertForm()) {
                exit(json_encode(
                    [
                        'error' => true,
                        'message' => $this->module->l('Please verify you are not a robot.', 'validate'),
                    ]
                ));
            } elseif ($this->module->isBlacklisted(Tools::getValue('email'))) {
                exit(json_encode(
                    [
                        'error' => true,
                        'message' => $this->module->l('You can\'t subscribe using this email address', 'validate'),
                    ]
                ));
            } else {
                exit(json_encode(
                    [
                        'error' => false,
                    ]
                ));
            }
        } elseif (Tools::getValue('action') == 'validateProductcomment') {
            if (!$this->module->validateProductcommentForm()) {
                exit(json_encode(
                    [
                        'error' => true,
                        'message' => $this->module->l('Please verify you are not a robot.', 'validate'),
                    ]
                ));
            } else {
                exit(json_encode(
                    [
                        'error' => false,
                    ]
                ));
            }
        }

        Tools::redirect($this->context->link->getPageLink('index'));
    }
}
