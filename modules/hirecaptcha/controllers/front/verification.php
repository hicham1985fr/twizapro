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

class HiRecaptchaVerificationModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        parent::initContent();

        if (Tools::getValue('secure_key') != $this->module->secure_key) {
            Tools::redirect($this->context->link->getPageLink('index'));
        }

        if (Tools::getValue('action') == 'sendVerificationEmail') {
            $error = false;
            if (!$this->module->email_verification
                || (!$this->context->customer->isLogged() && !$this->context->customer->email)
                || $this->module->isCustomerVerified($this->context->customer->id)
                || !$this->module->sendVerificationEmail($this->context->customer->id)
            ) {
                exit(json_encode(
                    [
                        'error' => true,
                        'message' => $this->module->l('Something went wrong, please refresh the page and try again.', 'verification'),
                    ]
                ));
            } else {
                exit(json_encode(
                    [
                        'error' => false,
                        'message' => $this->module->l('Verification email sent, please check your inbox.', 'verification'),
                    ]
                ));
            }
        } elseif (Tools::getValue('verification_code')) {
            $account_verified = (int) $this->module->verifyAccount(Tools::getValue('verification_code'));
            Tools::redirect($this->context->link->getPageLink('index', null, null, ['account_verified' => $account_verified]));
        } elseif (Tools::getValue('verification_required')) {
            if ($this->module->psv >= 1.7) {
                $this->setTemplate('module:' . $this->module->name . '/views/templates/front/verify17.tpl');
            } else {
                $this->setTemplate('verify.tpl');
            }
        } else {
            Tools::redirect($this->context->link->getPageLink('index'));
        }
    }
}
