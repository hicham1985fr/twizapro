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

class HiRecaptchaReminderModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        parent::initContent();

        if (Tools::getValue('secure_key') != $this->module->secure_key) {
            Tools::redirect($this->context->link->getPageLink('index'));
        }

        $customers = $this->module->getRegistrationsForReminder();

        if (is_array($customers) && $customers) {
            foreach ($customers as $customer) {
                if ($this->module->sendReminderEmail($customer['id_customer'])) {
                    $this->module->setReminded($customer['id_hiemailverification']);
                }
            }
        }

        exit;
    }
}
