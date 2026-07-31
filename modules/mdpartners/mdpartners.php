<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

include_once(dirname(__FILE__).'/classes/MdPartnersClass.php');

class MdPartners extends Module
{
    protected $templateFile;
    protected $domain;
    public $img_path;
    public function __construct()
    {
        $this->name = 'mdpartners';
        $this->tab = 'front_office_features';
        $this->version = '1.0.0';
        $this->author = 'MD Smart';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->domain = 'Modules.Mdpartners.Mdpartners';
        $this->displayName = $this->l('Partners bloc');
        $this->description = $this->l('Display Partners in home page');
        $this->confirmUninstall = $this->trans('Are you sure you want to uninstall?', array(), $this->domain);
        $this->ps_versions_compliancy = array('min' => '1.7', 'max' => _PS_VERSION_);
        $this->img_path = $this->_path.'views/img/';
        $this->templateFile = 'module:mdpartners/views/templates/hook/mdpartners.tpl';
    }

    /**
     * @see  CREATE TAB module in Dashboard
     */
    public function createTabs()
    {
        $idParent = (int) Tab::getIdFromClassName('AdminMdSmart');
        if (empty($idParent)) {
            $parent_tab = new Tab();
            $parent_tab->name = array();
            foreach (Language::getLanguages(true) as $lang) {
                $parent_tab->name[$lang['id_lang']] = $this->trans('Modules MD Smart', array(), $this->domain);
            }
            $parent_tab->class_name = 'AdminMdSmart';
            $parent_tab->id_parent = 0;
            $parent_tab->module = $this->name;
            $parent_tab->icon = 'library_books';
            $parent_tab->add();
        }

        $tab = new Tab();
        $tab->name = array();
        foreach (Language::getLanguages(true) as $lang) {
            $tab->name[$lang['id_lang']] = $this->trans('Partners', array(), $this->domain);
        }
        $tab->class_name = 'AdminMdPartners';
        $tab->id_parent = (int) Tab::getIdFromClassName('AdminMdSmart');
        $tab->module = $this->name;
        $tab->icon = 'library_books';
        $tab->add();

        return true;
    }

    /**
     * Remove Tabs module in Dashboard
     * @param $class_name string name Tab
     * @return bool
     * @throws
     * @throws
     */
    public function removeTabs($class_name)
    {
        if ($tab_id = (int)Tab::getIdFromClassName($class_name)) {
            $tab = new Tab($tab_id);
            $tab->delete();
        }
        return true;
    }

    /**
     * @see Module::install()
     */
    public function install()
    {
        include(dirname(__FILE__).'/sql/install.php');

        return parent::install()
            && $this->createTabs()
            && $this->registerHook('displayHome');

    }

    /**
     * @see Module::uninstall()
     */
    public function uninstall()
    {
        include(dirname(__FILE__).'/sql/uninstall.php');
        $this->removeTabs('AdminMdPartners');
        return parent::uninstall();
    }

    public function clearCache()
    {
        $this->_clearCache($this->templateFile);
    }

    public function hookDisplayHome()
    {
        if (!$this->isCached($this->templateFile, $this->getCacheId($this->name))) {
            $idLang = $this->context->language->id;
            $this->context->smarty->assign(array(
                'partners' => MdPartnersClass::getPartners($idLang),
                'uri' => $this->img_path,
            ));
        }
        return $this->fetch($this->templateFile, $this->getCacheId($this->name));
    }
}
