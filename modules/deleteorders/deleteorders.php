<?php
/**
 * Delete Orders – Permanent Order Deletion Tool
 *
 * Adds a "Delete Order" button on the order detail page and a
 * "Delete permanently" bulk action on the Orders list.
 * Cascades through all related tables and restores stock.
 *
 * @author  Ali Bouhtak
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class DeleteOrders extends Module
{
    public function __construct()
    {
        $this->name          = 'deleteorders';
        $this->tab           = 'administration';
        $this->version       = '1.0.0';
        $this->author        = 'Ali Bouhtak';
        $this->need_instance = 0;
        $this->bootstrap     = true;

        parent::__construct();

        $this->displayName = $this->l('Delete Orders');
        $this->description = $this->l('Permanently delete orders and all related data from the back-office.');

        $this->ps_versions_compliancy = [
            'min' => '1.7.0.0',
            'max' => _PS_VERSION_,
        ];
    }

    /* ══════════════════════════ Install / Uninstall ══════════════════════════ */

    public function install()
    {
        return parent::install()
            && $this->installTab()
            && $this->registerHook('displayAdminOrder')
            && $this->registerHook('actionAdminControllerSetMedia');
    }

    public function uninstall()
    {
        return $this->uninstallTab() && parent::uninstall();
    }

    /* ══════════════════════════ Tab (hidden admin controller) ══════════════════════════ */

    private function installTab()
    {
        if (Tab::getIdFromClassName('AdminDeleteOrders')) {
            return true;
        }

        $tab                = new Tab();
        $tab->active        = 1;
        $tab->class_name    = 'AdminDeleteOrders';
        $tab->id_parent     = -1; // hidden from the BO menu
        $tab->module        = $this->name;

        foreach (Language::getLanguages(true) as $lang) {
            $tab->name[$lang['id_lang']] = 'Delete Orders';
        }

        return $tab->add();
    }

    private function uninstallTab()
    {
        $id_tab = Tab::getIdFromClassName('AdminDeleteOrders');
        if ($id_tab) {
            $tab = new Tab($id_tab);
            return $tab->delete();
        }
        return true;
    }

    /* ══════════════════════════ Hooks ══════════════════════════ */

    /**
     * Load JS + CSS on all AdminOrders pages (list & detail).
     */
    public function hookActionAdminControllerSetMedia($params)
    {
        if (Tools::getValue('controller') !== 'AdminOrders') {
            return;
        }

        $this->context->controller->addJS($this->_path . 'views/js/deleteorders.js');
        $this->context->controller->addCSS($this->_path . 'views/css/deleteorders.css');

        Media::addJsDef([
            'deleteorders_config' => [
                'ajax_url'       => $this->context->link->getAdminLink('AdminDeleteOrders'),
                'orders_list_url'=> $this->context->link->getAdminLink('AdminOrders'),
                'token'          => Tools::getAdminTokenLite('AdminDeleteOrders'),
                'i18n'           => [
                    'bulk_action_label' => $this->l('Delete permanently'),
                    'bulk_confirm'      => $this->l('Are you sure you want to permanently delete the selected orders? This action cannot be undone.'),
                    'no_selection'      => $this->l('Please select at least one order.'),
                    'error_generic'     => $this->l('An error occurred while deleting. Please try again or contact your administrator.'),
                    'deleting'          => $this->l('Deleting...'),
                    'bulk_success'      => $this->l('order(s) deleted successfully.'),
                    'bulk_failed'       => $this->l('could not be deleted.'),
                ],
            ],
        ]);
    }

    /**
     * Render the "Delete Order" panel + modal on the order detail page.
     */
    public function hookDisplayAdminOrder($params)
    {
        $id_order = (int) Tools::getValue('id_order');
        if ($id_order < 1) {
            return '';
        }

        $order = new Order($id_order);
        if (!Validate::isLoadedObject($order)) {
            return '';
        }

        /* Customer data */
        $customer_name            = '';
        $customer_email           = '';
        $can_delete_customer      = false;
        $customer_has_other_orders = false;

        $customer = new Customer($order->id_customer);
        if (Validate::isLoadedObject($customer)) {
            $customer_name  = $customer->firstname . ' ' . $customer->lastname;
            $customer_email = $customer->email;

            $other_count = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'orders`
                 WHERE `id_customer` = ' . (int) $customer->id . '
                   AND `id_order` != ' . $id_order
            );

            $customer_has_other_orders = ($other_count > 0);
            $can_delete_customer       = !$customer_has_other_orders;
        }

        /* Invoice check */
        $has_invoice = (bool) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_invoice`
             WHERE `id_order` = ' . $id_order
        );

        /* Order status check (paid / shipped warning) */
        $paid_states = [
            (int) Configuration::get('PS_OS_PAYMENT'),
            (int) Configuration::get('PS_OS_SHIPPING'),
            (int) Configuration::get('PS_OS_DELIVERED'),
        ];
        $is_sensitive = in_array((int) $order->current_state, array_filter($paid_states));

        $this->context->smarty->assign([
            /* Order data */
            'do_id_order'                  => $id_order,
            'do_order_reference'           => $order->reference,
            'do_has_invoice'               => $has_invoice,
            'do_is_sensitive'              => $is_sensitive,
            /* Customer data */
            'do_customer_name'             => $customer_name,
            'do_customer_email'            => $customer_email,
            'do_can_delete_customer'       => $can_delete_customer,
            'do_customer_has_other_orders' => $customer_has_other_orders,
            /* URLs (also available via JS config, kept for clarity) */
            'do_ajax_url'                  => $this->context->link->getAdminLink('AdminDeleteOrders'),
            'do_orders_list_url'           => $this->context->link->getAdminLink('AdminOrders'),
            /* Translated strings for the template */
            'do_l_danger_zone'             => $this->l('Danger Zone'),
            'do_l_delete_order'            => $this->l('Delete Order'),
            'do_l_modal_title'             => $this->l('Permanently Delete Order'),
            'do_l_modal_body'              => $this->l('This action is irreversible. The following will be permanently deleted:'),
            'do_l_item_records'            => $this->l('All order records (invoices, payments, history, messages)'),
            'do_l_item_cart'               => $this->l('The originating cart'),
            'do_l_item_stock'              => $this->l('Stock quantities will be automatically restored'),
            'do_l_delete_customer'         => $this->l('Also delete the customer account'),
            'do_l_customer_has_orders'     => $this->l('This customer has other orders and cannot be deleted.'),
            'do_l_cancel'                  => $this->l('Cancel'),
            'do_l_confirm_delete'          => $this->l('Delete Permanently'),
            'do_l_error_generic'           => $this->l('An error occurred while deleting this order. Please try again or contact your administrator.'),
            'do_l_invoice_warning'         => $this->l('An invoice was already issued for this order. Make sure the customer has been notified before deleting.'),
            'do_l_sensitive_warning'       => $this->l('This order is in a paid or shipped state. Please verify before deleting.'),
            'do_l_deleting'                => $this->l('Deleting...'),
        ]);

        return $this->display(__FILE__, 'views/templates/hook/delete_button.tpl');
    }
}
