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

class ContactformOverride extends Contactform
{
    public function sendMessage()
    {
        $hirecaptcha = Module::getInstanceByName('hirecaptcha');
        if ($hirecaptcha && $hirecaptcha->active) {
            if (!$hirecaptcha->validateContactForm(Tools::getValue('response'))) {
                $this->context->controller->errors[] = $hirecaptcha->getVerificationString();
            }
            if ($hirecaptcha->isBlacklisted(Tools::getValue('from'))) {
                $this->context->controller->errors[] = $hirecaptcha->getContactBlacklistedString();
            }
            if (!$this->context->controller->errors) {
                parent::sendMessage();
            }
        } else {
            parent::sendMessage();
        }
    }
}
