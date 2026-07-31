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

class AdminHiRecaptchaController extends ModuleAdminController
{
    public $secure_key;
    public $adminForms;

    public function __construct()
    {
        $this->secure_key = Tools::getValue('secure_key');
        parent::__construct();

        $this->adminForms = $this->module->adminForms;
    }

    public function init()
    {
        parent::init();

        if (!$this->ajax) {
            Tools::redirectAdmin($this->module->hiPrestaClass->getModuleUrl());
        }
    }

    protected function ajaxRender($value = null, $controller = null, $method = null)
    {
        if (method_exists(get_parent_class($this), 'ajaxRender')) {
            return parent::ajaxRender($value, $controller, $method);
        }

        if ($controller === null) {
            $controller = get_class($this);
        }

        if ($method === null) {
            $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
            $method = $bt[1]['function'];
        }

        /* @deprecated deprecated since 1.6.1.1 */
        Hook::exec('actionAjaxDieBefore', ['controller' => $controller, 'method' => $method, 'value' => $value]);

        /*
         * @deprecated deprecated since 1.6.1.1
         * use 'actionAjaxDie'.$controller.$method.'Before' instead
         */
        Hook::exec('actionBeforeAjaxDie' . $controller . $method, ['value' => $value]);
        Hook::exec('actionAjaxDie' . $controller . $method . 'Before', ['value' => $value]);
        header('Cache-Control: no-store, no-cache, must-revalidate, post-check=0, pre-check=0');

        echo $value;
    }

    protected function ajaxDie($value = null, $controller = null, $method = null)
    {
        if (ob_get_contents()) {
            ob_end_clean();
        }
        header('Content-Type: application/json');

        $this->ajaxRender($value, $controller, $method);
        exit;
    }

    public function displayAjaxRenderEmailVerificationList()
    {
        $this->ajaxDie(json_encode([
            'content' => $this->adminForms->renderVerificationList(Tools::getValue('filters'), Tools::getValue('pageItems'), Tools::getValue('pageNumber')),
            'filters' => (Tools::getValue('filters') || (int) Tools::getValue('pageNumber') > 0) ? true : false,
        ]));
    }

    public function displayAjaxUpdateEmailVerificationStatus()
    {
        $verified = (int) Tools::getValue('currentStatus') == 0 ? 1 : 0;
        $this->module->updateAccountStatus(Tools::getValue('idElement'), $verified);

        $this->ajaxDie(json_encode([
            'error' => false,
            'message' => $this->module->l('Status Successfully Updated'),
            'content' => $this->adminForms->renderVerificationList(Tools::getValue('filters'), Tools::getValue('pageItems'), Tools::getValue('pageNumber')),
            'filters' => (Tools::getValue('filters') || (int) Tools::getValue('pageNumber') > 0) ? true : false,
        ]));
    }

    public function displayAjaxEmailVerificationSendReminder()
    {
        $id_hiemailverification = (int) Tools::getValue('idElement');
        $customer = $this->module->getCustomerByIdVerification($id_hiemailverification);
        if (!empty($customer['id_customer'])) {
            if ($this->module->sendReminderEmail($customer['id_customer'])) {
                $this->module->setReminded($customer['id_hiemailverification']);
            } else {
                $this->ajaxDie(json_encode([
                    'error' => $this->module->l('We couldn\'t send the reminder, please try again.'),
                ]));
            }
        }

        $this->ajaxDie(json_encode([
            'error' => false,
            'message' => $this->module->l('Reminder successfully sent'),
            'content' => $this->adminForms->renderVerificationList(Tools::getValue('filters'), Tools::getValue('pageItems'), Tools::getValue('pageNumber')),
            'filters' => (Tools::getValue('filters') || (int) Tools::getValue('pageNumber') > 0) ? true : false,
        ]));
    }

    public function displayAjaxClearRecaptchaLogs()
    {
        $this->module->clearLogs();

        $this->ajaxDie(json_encode([
            'error' => false,
            'message' => $this->module->l('Logs Successfully Cleared'),
            'content' => $this->adminForms->renderLogsList(),
        ]));
    }

    public function displayAjaxImportExistingCustomers()
    {
        $existingCustomers = $this->module->getExistingCustomers();

        if (!is_array($existingCustomers) || !$existingCustomers) {
            $this->ajaxDie(json_encode([
                'error' => $this->module->l('There are no existing customers to import'),
            ]));
        }

        $importedCustomersCount = 0;
        foreach ($existingCustomers as $customer) {
            $res = Db::getInstance()->insert('hiemailverification', [
                'id_customer' => (int) $customer['id_customer'],
                'verified' => 0,
                'date_add' => pSQL($customer['date_add']),
            ]);

            if ($res) {
                ++$importedCustomersCount;
            }
        }

        $this->ajaxDie(json_encode([
            'error' => false,
            'message' => sprintf($this->module->l('Total %d Customers Successfully Imported'), $importedCustomersCount),
            'content' => $this->adminForms->renderVerificationList(),
        ]));
    }

    public function displayAjaxRenderRecaptchaLogsList()
    {
        $this->ajaxDie(json_encode([
            'content' => $this->adminForms->renderLogsList(Tools::getValue('pageNumber'), Tools::getValue('pageItems')),
            'filters' => (Tools::getValue('filters') || (int) Tools::getValue('pageNumber') > 0) ? true : false,
        ]));
    }
}
