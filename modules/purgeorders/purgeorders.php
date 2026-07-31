<?php
/**
 * Purge Orders – Standalone Permanent Order Deletion Tool
 *
 * Accessible only via Back-Office → Modules → Purge Orders → Configure.
 * No hooks on native order pages.
 *
 * @author  Ali Bouhtak
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class Purgeorders extends Module
{
    public function __construct()
    {
        $this->name          = 'purgeorders';
        $this->tab           = 'administration';
        $this->version       = '1.0.0';
        $this->author        = 'Ali Bouhtak';
        $this->need_instance = 0;
        $this->bootstrap     = true;

        parent::__construct();

        $this->displayName = $this->l('Purge Orders');
        $this->description = $this->l('Permanently delete orders and all related data from a dedicated back-office page.');

        $this->ps_versions_compliancy = [
            'min' => '1.7.0.0',
            'max' => _PS_VERSION_,
        ];
    }

    /* ══════════════════════════ Install / Uninstall ══════════════════════════ */

    public function install()
    {
        return parent::install() && $this->installTab();
    }

    public function uninstall()
    {
        return $this->uninstallTab() && parent::uninstall();
    }

    /* ══════════════════════════ Tab (hidden admin controller) ══════════════════════════ */

    private function installTab()
    {
        if (Tab::getIdFromClassName('AdminPurgeOrders')) {
            return true; // already exists
        }

        $tab             = new Tab();
        $tab->active     = 1;
        $tab->class_name = 'AdminPurgeOrders';
        $tab->id_parent  = -1; // hidden from every BO menu
        $tab->module     = $this->name;

        foreach (Language::getLanguages(true) as $lang) {
            $tab->name[$lang['id_lang']] = 'Purge Orders';
        }

        return $tab->add();
    }

    private function uninstallTab()
    {
        $id_tab = Tab::getIdFromClassName('AdminPurgeOrders');
        if ($id_tab) {
            $tab = new Tab($id_tab);
            return $tab->delete();
        }
        return true;
    }

    /* ══════════════════════════ Configuration entry-point ══════════════════════════ */

    /**
     * Called when the admin clicks "Configure" in the Modules list.
     * Redirects to the dedicated (hidden) AdminPurgeOrders controller.
     */
    public function getContent()
    {
        Tools::redirectAdmin(
            $this->context->link->getAdminLink('AdminPurgeOrders')
        );
    }
}
