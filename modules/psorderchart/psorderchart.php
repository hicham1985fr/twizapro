<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class PsOrderChart extends Module
{
    public function __construct()
    {
        $this->name = 'psorderchart';
        $this->tab = 'administration';
        $this->version = '1.1.0';
        $this->author = 'Ali Bouhtak';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = array('min' => '1.7', 'max' => _PS_VERSION_);
        $this->displayName = $this->l('PS Order Chart');
        $this->description = $this->l('Back Office dashboard showing native PS orders distribution by status and date.');

        parent::__construct();

        $this->confirmUninstall = $this->l('Are you sure you want to uninstall?');
    }

    public function install()
    {
        if (
            !parent::install() ||
            !$this->registerHook('actionAdminControllerSetMedia') ||
            !Configuration::updateValue('PSORDERCHART_ENABLED', 1) ||
            !Configuration::updateValue('PSORDERCHART_TH_SCALING_VOL', 1.0) ||
            !Configuration::updateValue('PSORDERCHART_TH_SCALING_GROWTH', 25.0) ||
            !Configuration::updateValue('PSORDERCHART_TH_UNDER_VOL', 0.2) ||
            !Configuration::updateValue('PSORDERCHART_TH_DECLINE_RATIO', 0.5)
        ) {
            return false;
        }

        if (!$this->installTab()) {
            return false;
        }

        return true;
    }

    public function uninstall()
    {
        $this->uninstallTab();

        if (
            !parent::uninstall() ||
            !Configuration::deleteByName('PSORDERCHART_ENABLED') ||
            !Configuration::deleteByName('PSORDERCHART_SHOW_DAYS')
        ) {
            return false;
        }

        return true;
    }

    protected function installTab()
    {
        $parentCandidates = array('AdminParentOrders', 'AdminOrders', 'AdminSell', 'AdminParentSell');
        $id_parent = 0;
        foreach ($parentCandidates as $candidate) {
            $tmp = (int) Tab::getIdFromClassName($candidate);
            if ($tmp > 0) {
                $id_parent = $tmp;
                break;
            }
        }

        $tab = new Tab();
        $tab->active = 1;
        $tab->class_name = 'AdminPsOrderChartDashboard';
        $tab->name = array();
        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[$lang['id_lang']] = $this->l('Évolution des sts. (PS)');
        }
        $tab->id_parent = $id_parent;
        $tab->module = $this->name;

        return (bool) $tab->add();
    }

    protected function uninstallTab()
    {
        $id_tab = (int) Tab::getIdFromClassName('AdminPsOrderChartDashboard');
        if ($id_tab) {
            $tab = new Tab($id_tab);
            $tab->delete();
        }
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitPsOrderChart')) {
            $enabled = Tools::getValue('PSORDERCHART_ENABLED');

            Configuration::updateValue('PSORDERCHART_ENABLED', $enabled);
            Configuration::updateValue('PSORDERCHART_TH_SCALING_VOL', (float) Tools::getValue('PSORDERCHART_TH_SCALING_VOL'));
            Configuration::updateValue('PSORDERCHART_TH_SCALING_GROWTH', (float) Tools::getValue('PSORDERCHART_TH_SCALING_GROWTH'));
            Configuration::updateValue('PSORDERCHART_TH_UNDER_VOL', (float) Tools::getValue('PSORDERCHART_TH_UNDER_VOL'));
            Configuration::updateValue('PSORDERCHART_TH_DECLINE_RATIO', (float) Tools::getValue('PSORDERCHART_TH_DECLINE_RATIO'));

            $output .= $this->displayConfirmation($this->l('Settings updated'));
        }

        return $output . $this->renderForm();
    }

    protected function renderForm()
    {
        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = $this->context->language->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);

        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitPsOrderChart';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = array(
            'fields_value' => $this->getConfigFormValues(),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        );

        return $helper->generateForm(array($this->getConfigForm()));
    }

    protected function getConfigForm()
    {
        return array(
            'form' => array(
                'legend' => array(
                    'title' => $this->l('PS Order Chart Settings'),
                    'icon' => 'icon-cogs',
                ),
                'input' => array(
                    array(
                        'type' => 'switch',
                        'label' => $this->l('Enable PS Order Chart'),
                        'name' => 'PSORDERCHART_ENABLED',
                        'is_bool' => true,
                        'desc' => $this->l('Enable or disable the PS order chart display'),
                        'values' => array(
                            array('id' => 'active_on', 'value' => 1, 'label' => $this->l('Enabled')),
                            array('id' => 'active_off', 'value' => 0, 'label' => $this->l('Disabled')),
                        ),
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Seuil Scaling (Vol)'),
                        'name' => 'PSORDERCHART_TH_SCALING_VOL',
                        'desc' => $this->l('Volume minimum (cmd/j) pour être considéré "À scaler" (défaut: 1.0)'),
                        'suffix' => 'cmd/j',
                        'size' => 10,
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Seuil Scaling (Croissance)'),
                        'name' => 'PSORDERCHART_TH_SCALING_GROWTH',
                        'desc' => $this->l('Croissance minimum (%) pour être considéré "À scaler" (défaut: 25.0)'),
                        'suffix' => '%',
                        'size' => 10,
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Seuil Sous-performance'),
                        'name' => 'PSORDERCHART_TH_UNDER_VOL',
                        'desc' => $this->l('Volume maximum (cmd/j) pour être considéré "Sous-performant" (défaut: 0.2)'),
                        'suffix' => 'cmd/j',
                        'size' => 10,
                    ),
                    array(
                        'type' => 'text',
                        'label' => $this->l('Ratio Déclin'),
                        'name' => 'PSORDERCHART_TH_DECLINE_RATIO',
                        'desc' => $this->l('Ratio vs référence sous lequel un produit est "En déclin" (défaut: 0.5 pour 50%)'),
                        'size' => 10,
                    ),
                ),
                'submit' => array(
                    'title' => $this->l('Save'),
                    'name' => 'submitPsOrderChart',
                ),
            ),
        );
    }

    protected function getConfigFormValues()
    {
        return array(
            'PSORDERCHART_ENABLED' => Configuration::get('PSORDERCHART_ENABLED', 1),
            'PSORDERCHART_TH_SCALING_VOL' => Configuration::get('PSORDERCHART_TH_SCALING_VOL', 1.0),
            'PSORDERCHART_TH_SCALING_GROWTH' => Configuration::get('PSORDERCHART_TH_SCALING_GROWTH', 25.0),
            'PSORDERCHART_TH_UNDER_VOL' => Configuration::get('PSORDERCHART_TH_UNDER_VOL', 0.2),
            'PSORDERCHART_TH_DECLINE_RATIO' => Configuration::get('PSORDERCHART_TH_DECLINE_RATIO', 0.5),
        );
    }

    public function hookActionAdminControllerSetMedia()
    {
        if (!isset($this->context->controller) || !isset($this->context->controller->controller_name)) {
            return;
        }

        if ($this->context->controller->controller_name !== 'AdminPsOrderChartDashboard') {
            return;
        }

        $cssRel     = 'views/css/admin/psorderchart-admin.css';
        $jsRel      = 'views/js/admin/psorderchart-dashboard.js';
        $kpiCssRel  = 'views/css/admin/psorderchart-kpi.css';
        $kpiJsRel   = 'views/js/admin/psorderchart-kpi.js';
        $radarCssRel = 'views/css/admin/psorderchart-radar.css';
        $radarJsRel  = 'views/js/admin/psorderchart-radar.js';

        $cssFs      = _PS_MODULE_DIR_ . $this->name . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cssRel);
        $jsFs       = _PS_MODULE_DIR_ . $this->name . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $jsRel);
        $kpiCssFs   = _PS_MODULE_DIR_ . $this->name . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $kpiCssRel);
        $kpiJsFs    = _PS_MODULE_DIR_ . $this->name . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $kpiJsRel);
        $radarCssFs = _PS_MODULE_DIR_ . $this->name . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $radarCssRel);
        $radarJsFs  = _PS_MODULE_DIR_ . $this->name . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $radarJsRel);

        $cssV      = is_file($cssFs)      ? (int) filemtime($cssFs)      : time();
        $jsV       = is_file($jsFs)       ? (int) filemtime($jsFs)       : time();
        $kpiCssV   = is_file($kpiCssFs)   ? (int) filemtime($kpiCssFs)   : time();
        $kpiJsV    = is_file($kpiJsFs)    ? (int) filemtime($kpiJsFs)    : time();
        $radarCssV = is_file($radarCssFs) ? (int) filemtime($radarCssFs) : time();
        $radarJsV  = is_file($radarJsFs)  ? (int) filemtime($radarJsFs)  : time();

        $this->context->controller->addCSS($this->_path . $cssRel     . '?v=' . $cssV);
        $this->context->controller->addCSS($this->_path . $kpiCssRel  . '?v=' . $kpiCssV);
        $this->context->controller->addCSS($this->_path . $radarCssRel . '?v=' . $radarCssV);
        $this->context->controller->addJS($this->_path  . $jsRel      . '?v=' . $jsV);
        $this->context->controller->addJS($this->_path  . $kpiJsRel   . '?v=' . $kpiJsV);
        $this->context->controller->addJS($this->_path  . $radarJsRel . '?v=' . $radarJsV);
    }
}
