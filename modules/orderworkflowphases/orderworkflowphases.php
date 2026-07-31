<?php
/**
 * Order Workflow Phases Module v2.0.0
 *
 * Advanced order workflow system based on configurable phases.
 * Compatible with PrestaShop 1.7.x and 8.x
 *
 * @author  Custom Module Architect
 * @license MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

// PSR-4 autoloader for src/ namespace (no composer vendor needed)
spl_autoload_register(function ($class) {
    $prefix = 'OrderWorkflowPhases\\';
    $baseDir = dirname(__FILE__) . '/src/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

require_once dirname(__FILE__) . '/classes/OrderWorkflowPhase.php';
require_once dirname(__FILE__) . '/classes/OrderWorkflowPhaseMapping.php';
require_once dirname(__FILE__) . '/classes/OrderWorkflowLog.php';
require_once dirname(__FILE__) . '/classes/OrderWorkflowHelper.php';
require_once dirname(__FILE__) . '/classes/OrderWorkflowEngine.php';
require_once dirname(__FILE__) . '/classes/OrderWorkflowEmployeePhase.php';

class OrderWorkflowPhases extends Module
{
    const MODULE_VERSION = '2.0.0';
    const MIN_PS_VERSION = '1.7.0.0';

    /** @var bool Sentinel to prevent double-logging */
    private $_engineProcessed = false;
    /** @var array|null Engine result from pre-hook */
    private $_engineResult = null;

    public function __construct()
    {
        $this->name = 'orderworkflowphases';
        $this->tab = 'administration';
        $this->version = self::MODULE_VERSION;
        $this->author = 'Custom Module Architect';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => self::MIN_PS_VERSION,
            'max' => '8.99.99',
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Order Workflow Phases');
        $this->description = $this->l('Advanced order workflow system with full lifecycle engine, phase enforcement, employee permissions, progress bars, and audit logging.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall? All workflow phase data will be permanently deleted.');

        // Register EventSubscriber for Symfony kernel (intercepts status changes before CQRS)
        $this->registerEventSubscriber();
    }

    /**
     * Registers the OrderStatusEnforcementSubscriber into Symfony's event dispatcher.
     * This is done at runtime to avoid Symfony DI compilation issues.
     */
    private function registerEventSubscriber()
    {
        // Only register in admin context and when Symfony kernel is available
        if (!defined('_PS_ADMIN_DIR_') && !isset($_SERVER['REQUEST_URI'])) {
            return;
        }

        try {
            $sfContainer = null;

            // Try to get Symfony container from PrestaShop kernel
            if (class_exists('PrestaShop\\PrestaShop\\Adapter\\ContainerFinder')) {
                try {
                    $finder = new \PrestaShop\PrestaShop\Adapter\ContainerFinder(\Context::getContext());
                    $sfContainer = $finder->getContainer();
                } catch (\Exception $e) {
                    // Container not yet available
                }
            }

            if ($sfContainer && $sfContainer->has('event_dispatcher')) {
                $dispatcher = $sfContainer->get('event_dispatcher');
                $subscriber = new \OrderWorkflowPhases\EventSubscriber\OrderStatusEnforcementSubscriber();
                $dispatcher->addSubscriber($subscriber);
            }
        } catch (\Exception $e) {
            // Silently fail - the hook fallback will handle enforcement
        }
    }

    /**
     * Module installation
     */
    public function install()
    {
        if (!parent::install()) {
            return false;
        }

        // Install database tables
        if (!$this->installDatabase()) {
            return false;
        }

        // Install admin tabs
        if (!$this->installTabs()) {
            return false;
        }

        // Register hooks
        $hooks = [
            'actionOrderStatusPostUpdate',
            'actionOrderStatusUpdate',
            'displayAdminOrderMain',
            'displayAdminOrderSide',
            'displayAdminOrder',
            'displayOrderDetail',
            'displayBackOfficeHeader',
            'displayHeader',
            'actionAdminControllerSetMedia',
            // v2.0.0 hooks
            'displayAdminOrderTop',
            'displayAdminOrderTabLink',
            'displayAdminOrderTabContent',
        ];

        foreach ($hooks as $hook) {
            if (!$this->registerHook($hook)) {
                PrestaShopLogger::addLog(
                    'OrderWorkflowPhases: Could not register hook ' . $hook,
                    2
                );
            }
        }

        // Ensure module is linked to all shops (safety net)
        $shops = Shop::getShops(true, null, true);
        foreach ($shops as $idShop) {
            Db::getInstance()->execute(
                'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'module_shop` (`id_module`, `id_shop`, `enable_device`)
                 VALUES (' . (int) $this->id . ', ' . (int) $idShop . ', 7)'
            );
        }

        // Seed default phases
        $this->seedDefaultPhases();

        // Set default config
        Configuration::updateValue('OWP_ENABLE_CUSTOMER_VIEW', 1);
        Configuration::updateValue('OWP_ENABLE_NOTIFICATIONS', 1);
        Configuration::updateValue('OWP_ENABLE_VALIDATION', 1);
        Configuration::updateValue('OWP_TIMELINE_STYLE', 'horizontal');
        // v2 defaults
        Configuration::updateValue('OWP_ENFORCE_WORKFLOW', 1);
        Configuration::updateValue('OWP_ENFORCE_PERMISSIONS', 0);
        Configuration::updateValue('OWP_LOG_DENIED', 1);
        Configuration::updateValue('OWP_SHOW_PROGRESS_BAR', 1);
        Configuration::updateValue('OWP_SHOW_AUDIT_TAB', 1);

        return true;
    }

    /**
     * Module uninstallation
     */
    public function uninstall()
    {
        $this->uninstallDatabase();
        $this->uninstallTabs();

        $configs = [
            'OWP_ENABLE_CUSTOMER_VIEW', 'OWP_ENABLE_NOTIFICATIONS', 'OWP_ENABLE_VALIDATION',
            'OWP_TIMELINE_STYLE', 'OWP_ENFORCE_WORKFLOW', 'OWP_ENFORCE_PERMISSIONS',
            'OWP_LOG_DENIED', 'OWP_SHOW_PROGRESS_BAR', 'OWP_SHOW_AUDIT_TAB',
        ];
        foreach ($configs as $c) {
            Configuration::deleteByName($c);
        }

        return parent::uninstall();
    }

    /**
     * Install database tables
     */
    private function installDatabase()
    {
        $sqlFile = dirname(__FILE__) . '/sql/install.sql';
        if (!file_exists($sqlFile)) {
            return false;
        }

        $sql = file_get_contents($sqlFile);
        $sql = str_replace(['PREFIX_', 'ENGINE_TYPE'], [_DB_PREFIX_, _MYSQL_ENGINE_], $sql);

        $queries = preg_split('/;\s*[\r\n]+/', $sql);
        foreach ($queries as $query) {
            $query = trim($query);
            if (!empty($query)) {
                if (!Db::getInstance()->execute($query)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Uninstall database tables
     */
    private function uninstallDatabase()
    {
        $tables = [
            'order_workflow_phase',
            'order_workflow_phase_lang',
            'order_workflow_phase_mapping',
            'order_workflow_log',
            'order_workflow_transition_rule',
            'order_workflow_employee_phase',
            'order_workflow_role_phase',
            'order_workflow_order_lifecycle',
        ];
        foreach ($tables as $table) {
            Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . $table . '`');
        }
        return true;
    }

    /**
     * Install admin menu tabs
     */
    private function installTabs()
    {
        $parentTab = new Tab();
        $parentTab->active = 1;
        $parentTab->class_name = 'AdminOrderWorkflow';
        $parentTab->module = $this->name;
        $parentTab->id_parent = (int) Tab::getIdFromClassName('AdminParentOrders');

        $tabNames = [
            'AdminOrderWorkflow' => ['en' => 'Workflow Phases', 'fr' => 'Phases du Workflow', 'ar' => 'مراحل سير العمل'],
            'AdminOrderWorkflowPhases' => ['en' => 'Manage Phases', 'fr' => 'Gérer les phases', 'ar' => 'إدارة المراحل'],
            'AdminOrderWorkflowMappings' => ['en' => 'Status Mappings', 'fr' => 'Mappage des statuts', 'ar' => 'ربط الحالات'],
            'AdminOrderWorkflowPermissions' => ['en' => 'Phase Permissions', 'fr' => 'Permissions des phases', 'ar' => 'صلاحيات المراحل'],
            'AdminOrderWorkflowLogs' => ['en' => 'Workflow Logs', 'fr' => 'Journal du Workflow', 'ar' => 'سجل سير العمل'],
            'AdminOrderWorkflowDashboard' => ['en' => 'Workflow Dashboard', 'fr' => 'Tableau de bord', 'ar' => 'لوحة القيادة'],
        ];

        $languages = Language::getLanguages(false);
        foreach ($languages as $lang) {
            $iso = $lang['iso_code'];
            $parentTab->name[$lang['id_lang']] = isset($tabNames['AdminOrderWorkflow'][$iso])
                ? $tabNames['AdminOrderWorkflow'][$iso]
                : $tabNames['AdminOrderWorkflow']['en'];
        }

        if (!$parentTab->add()) {
            return false;
        }

        $subTabs = [
            'AdminOrderWorkflowPhases',
            'AdminOrderWorkflowMappings',
            'AdminOrderWorkflowPermissions',
            'AdminOrderWorkflowLogs',
            'AdminOrderWorkflowDashboard',
        ];

        foreach ($subTabs as $className) {
            $tab = new Tab();
            $tab->active = 1;
            $tab->class_name = $className;
            $tab->module = $this->name;
            $tab->id_parent = $parentTab->id;

            foreach ($languages as $lang) {
                $iso = $lang['iso_code'];
                $tab->name[$lang['id_lang']] = isset($tabNames[$className][$iso])
                    ? $tabNames[$className][$iso]
                    : $tabNames[$className]['en'];
            }

            if (!$tab->add()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Uninstall admin tabs
     */
    private function uninstallTabs()
    {
        $tabClasses = [
            'AdminOrderWorkflowPhases',
            'AdminOrderWorkflowMappings',
            'AdminOrderWorkflowPermissions',
            'AdminOrderWorkflowLogs',
            'AdminOrderWorkflowDashboard',
            'AdminOrderWorkflowTransition',
            'AdminOrderWorkflow',
        ];

        foreach ($tabClasses as $className) {
            $id = (int) Tab::getIdFromClassName($className);
            if ($id) {
                $tab = new Tab($id);
                $tab->delete();
            }
        }
    }

    /**
     * Seed default workflow phases
     */
    private function seedDefaultPhases()
    {
        $defaults = [
            ['position' => 1, 'color' => '#3498db', 'icon' => 'icon-shopping-cart', 'name' => 'Order Received', 'description' => 'The order has been received and is awaiting processing.'],
            ['position' => 2, 'color' => '#f39c12', 'icon' => 'icon-refresh', 'name' => 'Processing', 'description' => 'The order is being prepared and processed.'],
            ['position' => 3, 'color' => '#9b59b6', 'icon' => 'icon-check-circle', 'name' => 'Quality Check', 'description' => 'The order is undergoing quality verification.'],
            ['position' => 4, 'color' => '#e67e22', 'icon' => 'icon-archive', 'name' => 'Packing', 'description' => 'The order is being packed for shipment.'],
            ['position' => 5, 'color' => '#2ecc71', 'icon' => 'icon-truck', 'name' => 'Shipped', 'description' => 'The order has been shipped to the customer.'],
            ['position' => 6, 'color' => '#27ae60', 'icon' => 'icon-home', 'name' => 'Delivered', 'description' => 'The order has been delivered to the customer.'],
            ['position' => 7, 'color' => '#e74c3c', 'icon' => 'icon-ban', 'name' => 'Cancelled', 'description' => 'The order has been cancelled.'],
            ['position' => 8, 'color' => '#95a5a6', 'icon' => 'icon-undo', 'name' => 'Refunded', 'description' => 'The order has been refunded.'],
        ];

        $languages = Language::getLanguages(false);

        foreach ($defaults as $data) {
            $phase = new OrderWorkflowPhase();
            $phase->position = $data['position'];
            $phase->color = $data['color'];
            $phase->icon = $data['icon'];
            $phase->active = 1;
            $phase->is_final = in_array($data['position'], [6, 7, 8]) ? 1 : 0;
            $phase->is_error = in_array($data['position'], [7, 8]) ? 1 : 0;
            $phase->requires_assignment = 0;

            foreach ($languages as $lang) {
                $phase->name[$lang['id_lang']] = $data['name'];
                $phase->description[$lang['id_lang']] = $data['description'];
            }

            $phase->add();
        }
    }

    /**
     * Module configuration page
     */
    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitOrderWorkflowPhasesConfig')) {
            Configuration::updateValue('OWP_ENABLE_CUSTOMER_VIEW', (int) Tools::getValue('OWP_ENABLE_CUSTOMER_VIEW'));
            Configuration::updateValue('OWP_ENABLE_NOTIFICATIONS', (int) Tools::getValue('OWP_ENABLE_NOTIFICATIONS'));
            Configuration::updateValue('OWP_ENABLE_VALIDATION', (int) Tools::getValue('OWP_ENABLE_VALIDATION'));
            Configuration::updateValue('OWP_TIMELINE_STYLE', Tools::getValue('OWP_TIMELINE_STYLE'));
            Configuration::updateValue('OWP_ENFORCE_WORKFLOW', (int) Tools::getValue('OWP_ENFORCE_WORKFLOW'));
            Configuration::updateValue('OWP_ENFORCE_PERMISSIONS', (int) Tools::getValue('OWP_ENFORCE_PERMISSIONS'));
            Configuration::updateValue('OWP_LOG_DENIED', (int) Tools::getValue('OWP_LOG_DENIED'));
            Configuration::updateValue('OWP_SHOW_PROGRESS_BAR', (int) Tools::getValue('OWP_SHOW_PROGRESS_BAR'));
            Configuration::updateValue('OWP_SHOW_AUDIT_TAB', (int) Tools::getValue('OWP_SHOW_AUDIT_TAB'));
            $output .= $this->displayConfirmation($this->l('Settings updated successfully.'));
        }

        return $output . $this->renderConfigForm();
    }

    /**
     * Render configuration form
     */
    private function renderConfigForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Order Workflow Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'switch', 'label' => $this->l('Enable Customer View'), 'name' => 'OWP_ENABLE_CUSTOMER_VIEW',
                        'desc' => $this->l('Allow customers to see the workflow phase timeline on their order detail page.'), 'is_bool' => true,
                        'values' => [['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]],
                    ],
                    [
                        'type' => 'switch', 'label' => $this->l('Enable Notifications'), 'name' => 'OWP_ENABLE_NOTIFICATIONS',
                        'desc' => $this->l('Log phase transitions and enable notification hooks.'), 'is_bool' => true,
                        'values' => [['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]],
                    ],
                    [
                        'type' => 'switch', 'label' => $this->l('Enable Transition Validation'), 'name' => 'OWP_ENABLE_VALIDATION',
                        'desc' => $this->l('Enforce allowed phase transition rules.'), 'is_bool' => true,
                        'values' => [['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]],
                    ],
                    [
                        'type' => 'select', 'label' => $this->l('Timeline Style'), 'name' => 'OWP_TIMELINE_STYLE',
                        'desc' => $this->l('Choose how the workflow timeline is displayed.'),
                        'options' => [
                            'query' => [
                                ['id' => 'horizontal', 'name' => $this->l('Horizontal')],
                                ['id' => 'vertical', 'name' => $this->l('Vertical')],
                                ['id' => 'compact', 'name' => $this->l('Compact')],
                            ],
                            'id' => 'id', 'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'switch', 'label' => $this->l('Enforce Workflow (v2)'), 'name' => 'OWP_ENFORCE_WORKFLOW',
                        'desc' => $this->l('Block invalid state transitions based on phase start/end/terminal rules.'), 'is_bool' => true,
                        'values' => [['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]],
                    ],
                    [
                        'type' => 'switch', 'label' => $this->l('Enforce Employee Permissions'), 'name' => 'OWP_ENFORCE_PERMISSIONS',
                        'desc' => $this->l('Restrict employees to only view and change states in their assigned phases.'), 'is_bool' => true,
                        'values' => [['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]],
                    ],
                    [
                        'type' => 'switch', 'label' => $this->l('Log Denied Transitions'), 'name' => 'OWP_LOG_DENIED',
                        'desc' => $this->l('Record denied/blocked state changes in the audit log.'), 'is_bool' => true,
                        'values' => [['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]],
                    ],
                    [
                        'type' => 'switch', 'label' => $this->l('Show Progress Bar'), 'name' => 'OWP_SHOW_PROGRESS_BAR',
                        'desc' => $this->l('Display a horizontal progress bar at the top of each admin order page.'), 'is_bool' => true,
                        'values' => [['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]],
                    ],
                    [
                        'type' => 'switch', 'label' => $this->l('Show Audit Log Tab'), 'name' => 'OWP_SHOW_AUDIT_TAB',
                        'desc' => $this->l('Show a Workflow Audit tab inside each admin order page.'), 'is_bool' => true,
                        'values' => [['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')]],
                    ],
                ],
                'submit' => ['title' => $this->l('Save')],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG') ? Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG') : 0;
        $helper->title = $this->displayName;
        $helper->submit_action = 'submitOrderWorkflowPhasesConfig';

        $helper->fields_value = [
            'OWP_ENABLE_CUSTOMER_VIEW' => Configuration::get('OWP_ENABLE_CUSTOMER_VIEW'),
            'OWP_ENABLE_NOTIFICATIONS' => Configuration::get('OWP_ENABLE_NOTIFICATIONS'),
            'OWP_ENABLE_VALIDATION' => Configuration::get('OWP_ENABLE_VALIDATION'),
            'OWP_TIMELINE_STYLE' => Configuration::get('OWP_TIMELINE_STYLE'),
            'OWP_ENFORCE_WORKFLOW' => Configuration::get('OWP_ENFORCE_WORKFLOW'),
            'OWP_ENFORCE_PERMISSIONS' => Configuration::get('OWP_ENFORCE_PERMISSIONS'),
            'OWP_LOG_DENIED' => Configuration::get('OWP_LOG_DENIED'),
            'OWP_SHOW_PROGRESS_BAR' => Configuration::get('OWP_SHOW_PROGRESS_BAR'),
            'OWP_SHOW_AUDIT_TAB' => Configuration::get('OWP_SHOW_AUDIT_TAB'),
        ];

        $quickLinks = '<div class="panel">'
            . '<h3><i class="icon-link"></i> ' . $this->l('Quick Links') . '</h3>'
            . '<div class="row">'
            . '<div class="col-lg-2 col-md-4"><a class="btn btn-default btn-block" href="'
            . $this->context->link->getAdminLink('AdminOrderWorkflowPhases')
            . '"><i class="icon-list"></i> ' . $this->l('Phases') . '</a></div>'
            . '<div class="col-lg-2 col-md-4"><a class="btn btn-default btn-block" href="'
            . $this->context->link->getAdminLink('AdminOrderWorkflowMappings')
            . '"><i class="icon-exchange"></i> ' . $this->l('Mappings') . '</a></div>'
            . '<div class="col-lg-2 col-md-4"><a class="btn btn-default btn-block" href="'
            . $this->context->link->getAdminLink('AdminOrderWorkflowPermissions')
            . '"><i class="icon-lock"></i> ' . $this->l('Permissions') . '</a></div>'
            . '<div class="col-lg-2 col-md-4"><a class="btn btn-default btn-block" href="'
            . $this->context->link->getAdminLink('AdminOrderWorkflowLogs')
            . '"><i class="icon-file-text"></i> ' . $this->l('Logs') . '</a></div>'
            . '<div class="col-lg-2 col-md-4"><a class="btn btn-default btn-block" href="'
            . $this->context->link->getAdminLink('AdminOrderWorkflowDashboard')
            . '"><i class="icon-dashboard"></i> ' . $this->l('Dashboard') . '</a></div>'
            . '</div></div>';

        return $quickLinks . $helper->generateForm([$fields_form]);
    }

    // =========================================================================
    // HOOKS: WORKFLOW ENGINE (v2.0.0)
    // =========================================================================

    /**
     * Hook: actionOrderStatusUpdate (BEFORE status change)
     * Safety net: tries to block via exception (works in debug mode).
     * Primary enforcement is via JavaScript (removes unauthorized options from dropdown).
     * This hook works reliably in debug mode; in production PS may swallow exceptions.
     */
    public function hookActionOrderStatusUpdate($params)
    {
        if (!isset($params['newOrderStatus']) || !isset($params['id_order'])) {
            return;
        }

        $idOrder = (int) $params['id_order'];
        $newStateId = is_object($params['newOrderStatus']) ? (int) $params['newOrderStatus']->id : (int) $params['newOrderStatus'];
        if (!$newStateId) {
            return;
        }

        $enforcePermissions = (int) Configuration::get('OWP_ENFORCE_PERMISSIONS');
        $enforceWorkflow = (int) Configuration::get('OWP_ENFORCE_WORKFLOW');
        if (!$enforcePermissions && !$enforceWorkflow) {
            return;
        }

        $idEmployee = isset($this->context->employee->id) ? (int) $this->context->employee->id : 0;
        if (!$idEmployee) {
            return;
        }

        $idProfile = (int) Db::getInstance()->getValue(
            "SELECT id_profile FROM `" . _DB_PREFIX_ . "employee` WHERE id_employee = " . $idEmployee
        );
        if ($idProfile === 1) {
            return; // SuperAdmin always allowed
        }

        $idLang = (int) $this->context->language->id;
        $employeeName = trim($this->context->employee->firstname . ' ' . $this->context->employee->lastname);
        $profileName = (string) Db::getInstance()->getValue(
            "SELECT name FROM `" . _DB_PREFIX_ . "profile_lang`
             WHERE id_profile = " . (int) $idProfile . " AND id_lang = " . (int) $idLang
        ) ?: ('Role #' . $idProfile);

        $newStateName = (string) Db::getInstance()->getValue(
            "SELECT name FROM `" . _DB_PREFIX_ . "order_state_lang`
             WHERE id_order_state = " . (int) $newStateId . " AND id_lang = " . (int) $idLang
        ) ?: ('État #' . $newStateId);

        $oldStateId = (int) Db::getInstance()->getValue(
            "SELECT current_state FROM `" . _DB_PREFIX_ . "orders` WHERE id_order = " . $idOrder
        );
        $oldStateName = (string) Db::getInstance()->getValue(
            "SELECT name FROM `" . _DB_PREFIX_ . "order_state_lang`
             WHERE id_order_state = " . (int) $oldStateId . " AND id_lang = " . (int) $idLang
        ) ?: ('État #' . $oldStateId);

        // Permission check
        if ($enforcePermissions) {
            $targetPhaseId = (int) Db::getInstance()->getValue(
                "SELECT id_phase FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping`
                 WHERE id_order_state = " . (int) $newStateId
            );
            if ($targetPhaseId) {
                $allowed = (int) Db::getInstance()->getValue(
                    "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "order_workflow_role_phase`
                     WHERE id_profile = " . $idProfile . " AND id_phase = " . $targetPhaseId . " AND can_change_state = 1"
                );
                if (!$allowed) {
                    $phaseName = (string) Db::getInstance()->getValue(
                        "SELECT name FROM `" . _DB_PREFIX_ . "order_workflow_phase_lang`
                         WHERE id_phase = " . (int) $targetPhaseId . " AND id_lang = " . (int) $idLang
                    ) ?: ('Phase #' . $targetPhaseId);

                    $allowedPhases = Db::getInstance()->executeS(
                        "SELECT pl.name FROM `" . _DB_PREFIX_ . "order_workflow_role_phase` rp
                         JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON rp.id_phase = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
                         WHERE rp.id_profile = " . (int) $idProfile . " AND rp.can_change_state = 1"
                    );
                    $allowedList = $allowedPhases
                        ? implode(', ', array_map(function ($r) { return $r['name']; }, $allowedPhases))
                        : 'aucune';

                    $msg = sprintf(
                        'Accès refusé — %s (%s), vous ne pouvez pas modifier les statuts dans la phase « %s ». '
                        . 'Votre rôle est autorisé sur : %s. Demandé : « %s » → « %s ».',
                        $employeeName, $profileName, $phaseName, $allowedList, $oldStateName, $newStateName
                    );
                    PrestaShopLogger::addLog('OWP Hook BLOCKED: ' . $msg, 2, null, 'Order', $idOrder);
                    throw new \PrestaShopException($msg);
                }
            }
        }

        // Workflow transition check
        if ($enforceWorkflow) {
            $curPhase = (int) Db::getInstance()->getValue(
                "SELECT id_phase FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping` WHERE id_order_state = " . $oldStateId
            );
            $newPhase = (int) Db::getInstance()->getValue(
                "SELECT id_phase FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping` WHERE id_order_state = " . $newStateId
            );
            if ($curPhase && $newPhase && $curPhase != $newPhase) {
                $rules = (int) Db::getInstance()->getValue(
                    "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "order_workflow_transition_rule`"
                );
                if ($rules > 0) {
                    $ok = (int) Db::getInstance()->getValue(
                        "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "order_workflow_transition_rule`
                         WHERE id_phase_from = " . $curPhase . " AND id_phase_to = " . $newPhase . " AND active = 1"
                    );
                    if (!$ok) {
                        $curPhaseName = (string) Db::getInstance()->getValue(
                            "SELECT name FROM `" . _DB_PREFIX_ . "order_workflow_phase_lang`
                             WHERE id_phase = " . $curPhase . " AND id_lang = " . (int) $idLang
                        ) ?: ('Phase #' . $curPhase);
                        $newPhaseName = (string) Db::getInstance()->getValue(
                            "SELECT name FROM `" . _DB_PREFIX_ . "order_workflow_phase_lang`
                             WHERE id_phase = " . $newPhase . " AND id_lang = " . (int) $idLang
                        ) ?: ('Phase #' . $newPhase);

                        $curPos = (int) Db::getInstance()->getValue(
                            "SELECT position FROM `" . _DB_PREFIX_ . "order_workflow_phase` WHERE id_phase = " . $curPhase
                        );
                        $newPos = (int) Db::getInstance()->getValue(
                            "SELECT position FROM `" . _DB_PREFIX_ . "order_workflow_phase` WHERE id_phase = " . $newPhase
                        );

                        if ($newPos < $curPos) {
                            $msg = sprintf(
                                'Retour en arrière interdit — Commande #%d : passage de « %s » vers « %s » non autorisé. '
                                . 'Demandé : « %s » → « %s ».',
                                $idOrder, $curPhaseName, $newPhaseName, $oldStateName, $newStateName
                            );
                        } elseif ($newPos > $curPos + 1) {
                            $msg = sprintf(
                                'Saut de phase interdit — Commande #%d : passage direct de « %s » à « %s » non autorisé. '
                                . 'Demandé : « %s » → « %s ».',
                                $idOrder, $curPhaseName, $newPhaseName, $oldStateName, $newStateName
                            );
                        } else {
                            $msg = sprintf(
                                'Transition non autorisée — Commande #%d : « %s » vers « %s » non permis. '
                                . 'Demandé : « %s » → « %s ».',
                                $idOrder, $curPhaseName, $newPhaseName, $oldStateName, $newStateName
                            );
                        }
                        PrestaShopLogger::addLog('OWP Hook BLOCKED: ' . $msg, 2, null, 'Order', $idOrder);
                        throw new \PrestaShopException($msg);
                    }
                }
            }
        }
    }

    /**
     * Hook: actionOrderStatusPostUpdate (AFTER status change)
     * Processes the engine logic when enforcement is passive, or logs transition.
     */
    public function hookActionOrderStatusPostUpdate($params)
    {
        if (!isset($params['newOrderStatus']) || !isset($params['id_order'])) {
            return;
        }

        $idOrder = (int) $params['id_order'];
        $newStatusId = (int) $params['newOrderStatus']->id;
        $idEmployee = isset($this->context->employee->id) ? (int) $this->context->employee->id : 0;

        $oldStateId = 0;
        if (isset($params['oldOrderStatus']) && is_object($params['oldOrderStatus'])) {
            $oldStateId = (int) $params['oldOrderStatus']->id;
        }

        // If the engine already processed (enforcement mode), skip re-processing
        if ($this->_engineProcessed) {
            $this->_engineProcessed = false;
            $this->_engineResult = null;
            return;
        }

        // Passive mode: run engine for logging and lifecycle tracking only
        $engine = new OrderWorkflowEngine($idOrder, $idEmployee);
        $result = $engine->processStatusChange($newStatusId, $oldStateId);

        // Fire custom hooks
        if ($result['allowed'] && $result['action'] !== 'none' && $result['action'] !== 'unmapped_state') {
            Hook::exec('actionOrderWorkflowPhaseChanged', [
                'id_order' => $idOrder,
                'id_phase_from' => $result['id_phase_from'],
                'id_phase_to' => $result['id_phase_to'],
                'action' => $result['action'],
                'id_order_state' => $newStatusId,
            ]);
        }
    }

    // =========================================================================
    // HOOKS: ORDER PAGE UI (v2.0.0)
    // =========================================================================

    /**
     * Hook: displayAdminOrderTop (PS 1.7.7+ / 8.x)
     * Renders the phase progress bar at the top of admin order page
     * Also injects enforcement JS for filtering status dropdown
     */
    public function hookDisplayAdminOrderTop($params)
    {
        $output = '';

        // ── Load CSS/JS directly (Symfony pages don't execute displayBackOfficeHeader) ──
        $cssUrl = $this->_path . 'views/css/admin-workflow.css';
        $jsBootUrl = $this->_path . 'views/js/owp-boot.js';
        $output .= '<link rel="stylesheet" href="' . htmlspecialchars($cssUrl, ENT_QUOTES, 'UTF-8') . '?v=' . $this->version . '" />';
        $output .= '<script src="' . htmlspecialchars($jsBootUrl, ENT_QUOTES, 'UTF-8') . '?v=' . $this->version . '" defer></script>';

        // ── Debug flag: ?workflow_debug=1 reveals the native dropdown ──
        $debugMode = (int) Tools::getValue('workflow_debug', 0) === 1;

        // ── Determine allowed states for current employee ──
        $allowedStatesJson = 'null';
        $idProfile = 1; // default superadmin
        if (Configuration::get('OWP_ENFORCE_PERMISSIONS') && isset($this->context->employee->id)) {
            $idEmployee = (int) $this->context->employee->id;
            $idProfile = (int) Db::getInstance()->getValue(
                "SELECT id_profile FROM `" . _DB_PREFIX_ . "employee` WHERE id_employee = " . (int) $idEmployee
            );

            if ($idProfile !== 1) {
                $allowedStates = Db::getInstance()->executeS(
                    "SELECT DISTINCT m.id_order_state
                     FROM `" . _DB_PREFIX_ . "order_workflow_role_phase` rp
                     INNER JOIN `" . _DB_PREFIX_ . "order_workflow_phase_mapping` m ON rp.id_phase = m.id_phase
                     WHERE rp.id_profile = " . (int) $idProfile . "
                     AND rp.can_change_state = 1"
                );
                $ids = [];
                if ($allowedStates) {
                    foreach ($allowedStates as $s) {
                        $ids[] = (int) $s['id_order_state'];
                    }
                }
                $allowedStatesJson = json_encode($ids);
            }
        }

        // ── Hidden config div — JS reads data attributes instead of inline scripts ──
        $transitionUrl = '';
        $idOrder = $this->getOrderIdFromParams($params);
        if ($idOrder) {
            $transitionUrl = $this->context->link->getAdminLink('AdminOrderWorkflowTransition', true, [], ['ajax' => 1, 'action' => 'transition']);
        }

        $output .= '<div id="owp-config" '
            . 'data-debug-mode="' . ($debugMode ? '1' : '0') . '" '
            . 'data-allowed-states="' . htmlspecialchars($allowedStatesJson, ENT_QUOTES, 'UTF-8') . '" '
            . 'data-transition-url="' . htmlspecialchars($transitionUrl, ENT_QUOTES, 'UTF-8') . '" '
            . 'data-module-path="' . htmlspecialchars($this->_path, ENT_QUOTES, 'UTF-8') . '" '
            . 'style="display:none;"></div>';

        // ── Progress bar ──
        if (Configuration::get('OWP_SHOW_PROGRESS_BAR') && $idOrder) {
            $idLang = (int) $this->context->language->id;
            $progress = OrderWorkflowEngine::buildProgressBar($idOrder, $idLang);
            $this->context->smarty->assign(['owp_progress' => $progress, 'owp_order_id' => $idOrder]);
            $output .= $this->display(__FILE__, 'views/templates/hook/progress_bar.tpl');
        }

        return $output;
    }

    /**
     * Hook: displayAdminOrderTabLink
     * Adds "Workflow Audit" tab link in admin order page
     */
    public function hookDisplayAdminOrderTabLink($params)
    {
        if (!Configuration::get('OWP_SHOW_AUDIT_TAB')) {
            return '';
        }
        return '<li class="nav-item"><a class="nav-link" id="owpAuditTab" data-toggle="tab" data-bs-toggle="tab" href="#owpAuditPanel" role="tab"><i class="icon-list-alt"></i> ' . $this->l('Workflow Audit') . '</a></li>';
    }

    /**
     * Hook: displayAdminOrderTabContent
     * Renders the audit log inside the tab content
     */
    public function hookDisplayAdminOrderTabContent($params)
    {
        if (!Configuration::get('OWP_SHOW_AUDIT_TAB')) {
            return '';
        }

        $idOrder = $this->getOrderIdFromParams($params);
        if (!$idOrder) {
            return '';
        }

        $auditLog = OrderWorkflowEngine::getAuditLog($idOrder);

        $this->context->smarty->assign([
            'owp_audit_log' => $auditLog,
            'owp_order_id' => $idOrder,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/audit_log.tpl');
    }

    // =========================================================================
    // HOOKS: EXISTING v1.x HOOKS (preserved)
    // =========================================================================

    /**
     * Hook: displayAdminOrderMain (PS 1.7.7+ / 8.x)
     * Renders the timeline and phase change history in the main content area
     */
    public function hookDisplayAdminOrderMain($params)
    {
        return $this->renderAdminOrderTimeline($params);
    }

    /**
     * Hook: displayAdminOrderSide (PS 1.7.7+ / 8.x)
     */
    public function hookDisplayAdminOrderSide($params)
    {
        return $this->renderAdminOrderSidebar($params);
    }

    /**
     * Hook: displayAdminOrder (PS 1.7.0 - 1.7.6 legacy)
     * In PS 1.7.7+/8.x, displayAdminOrderTop handles the chevron bar.
     * This hook only fires for older PS versions.
     */
    public function hookDisplayAdminOrder($params)
    {
        // PS 1.7.7+ / 8.x uses displayAdminOrderTop — skip to avoid duplicates
        if (version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
            return '';
        }

        $output = '';
        if (Configuration::get('OWP_SHOW_PROGRESS_BAR')) {
            $idOrder = $this->getOrderIdFromParams($params);
            if ($idOrder) {
                $idLang = (int) $this->context->language->id;
                $progress = OrderWorkflowEngine::buildProgressBar($idOrder, $idLang);
                $this->context->smarty->assign(['owp_progress' => $progress, 'owp_order_id' => $idOrder]);
                $output .= $this->display(__FILE__, 'views/templates/hook/progress_bar.tpl');
            }
        }
        return $output;
    }

    /**
     * Hook: displayOrderDetail (front office)
     */
    public function hookDisplayOrderDetail($params)
    {
        if (!Configuration::get('OWP_ENABLE_CUSTOMER_VIEW')) {
            return '';
        }

        if (!isset($params['order'])) {
            return '';
        }

        $order = $params['order'];
        $idOrder = (int) $order->id;
        $idLang = (int) $this->context->language->id;

        $phases = OrderWorkflowPhase::getAllPhases($idLang, true);
        $logs = OrderWorkflowLog::getOrderLogs($idOrder);
        $currentPhaseId = OrderWorkflowLog::getCurrentPhase($idOrder);

        $timelineData = OrderWorkflowHelper::buildTimeline($phases, $logs, $currentPhaseId);
        $style = Configuration::get('OWP_TIMELINE_STYLE');

        $this->context->smarty->assign([
            'owp_phases' => $phases,
            'owp_timeline' => $timelineData,
            'owp_current_phase_id' => $currentPhaseId,
            'owp_style' => $style,
            'owp_order_id' => $idOrder,
            'owp_is_front' => true,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/timeline.tpl');
    }

    /**
     * Hook: displayBackOfficeHeader
     */
    public function hookDisplayBackOfficeHeader()
    {
        $controller = Tools::getValue('controller');
        $adminControllers = [
            'AdminOrders',
            'AdminOrderWorkflowPhases',
            'AdminOrderWorkflowMappings',
            'AdminOrderWorkflowPermissions',
            'AdminOrderWorkflowLogs',
            'AdminOrderWorkflowDashboard',
        ];

        if (in_array($controller, $adminControllers)) {
            $this->context->controller->addCSS($this->_path . 'views/css/admin-workflow.css');
            $this->context->controller->addJS($this->_path . 'views/js/admin-workflow.js');
        }

        // On order detail page (Symfony), load enforcement + transition JS
        $routeParams = $this->context->controller;
        $isOrderPage = (
            $controller === 'AdminOrders' && Tools::getValue('id_order')
        ) || (
            isset($_SERVER['REQUEST_URI']) && preg_match('/\/sell\/orders\/\d+/', $_SERVER['REQUEST_URI'])
        );

        if ($isOrderPage) {
            $this->context->controller->addCSS($this->_path . 'views/css/admin-workflow.css');
            $this->context->controller->addJS($this->_path . 'views/js/owp-boot.js');
        }

        // On order LIST page — inject grid filter inline
        $isOrderListPage = (
            isset($_SERVER['REQUEST_URI'])
            && preg_match('/\/sell\/orders\b(?!\/\d)/', $_SERVER['REQUEST_URI'])
        );

        if ($isOrderListPage) {
            $inlineOutput = '';

            // Disable status dropdown on order list — display as read-only badge
            $inlineOutput .= '<style>
                #order_grid_table .dropdown .dropdown-toggle { pointer-events: none; cursor: default; }
                #order_grid_table .dropdown .dropdown-toggle::after { display: none; }
                #order_grid_table .dropdown .dropdown-menu { display: none !important; }
            </style>';

            $this->injectOrderListFilter();
            if (!empty($this->owpGridFilterJs)) {
                $inlineOutput .= $this->owpGridFilterJs;
            }

            return $inlineOutput ?: null;
        }
    }

    /**
     * Inject JS on the orders list page to filter the status dropdown
     * based on the employee's allowed phases (same logic as order detail).
     *
     * Uses inline <script> injection via displayBackOfficeHeader because
     * Symfony pages don't reliably support addJS/Media::addJsDef.
     */
    private function injectOrderListFilter()
    {
        if (!Configuration::get('OWP_ENFORCE_PERMISSIONS')) {
            return;
        }

        if (!isset($this->context->employee->id)) {
            return;
        }

        $idEmployee = (int) $this->context->employee->id;
        $idProfile = (int) Db::getInstance()->getValue(
            'SELECT id_profile FROM `' . _DB_PREFIX_ . 'employee`
             WHERE id_employee = ' . $idEmployee
        );

        // SuperAdmin sees everything
        if ($idProfile === 1) {
            return;
        }

        // Get allowed state IDs for this role
        $allowedRows = Db::getInstance()->executeS(
            'SELECT DISTINCT m.id_order_state
             FROM `' . _DB_PREFIX_ . 'order_workflow_role_phase` rp
             INNER JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_mapping` m
                ON rp.id_phase = m.id_phase
             WHERE rp.id_profile = ' . (int) $idProfile . '
               AND rp.can_change_state = 1'
        );

        $allowedIds = [];
        if ($allowedRows) {
            foreach ($allowedRows as $row) {
                $allowedIds[] = (int) $row['id_order_state'];
            }
        }

        $allowedJson = json_encode($allowedIds);

        // Store for output in displayBackOfficeHeader
        $this->owpGridFilterJs = '<script src="' . htmlspecialchars($this->_path, ENT_QUOTES, 'UTF-8')
            . 'views/js/owp-grid-filter.js?v=' . $this->version . '"></script>'
            . '<script>window.owpGridAllowedStates=' . $allowedJson . ';</script>';
    }

    /**
     * Hook: displayHeader (front office)
     */
    public function hookDisplayHeader()
    {
        if (Configuration::get('OWP_ENABLE_CUSTOMER_VIEW')) {
            $this->context->controller->addCSS($this->_path . 'views/css/front-workflow.css');
        }
    }

    /**
     * Hook: actionAdminControllerSetMedia
     */
    public function hookActionAdminControllerSetMedia()
    {
        // Auto-register missing v2.0 hooks once (self-healing after file replace)
        if (!Configuration::get('OWP_HOOKS_V2_2_REGISTERED')) {
            $requiredHooks = [
                'displayAdminOrderTop',
                'displayAdminOrderTabLink',
                'displayAdminOrderTabContent',
                'displayAdminOrderMain',
                'displayAdminOrderSide',
                'displayAdminOrder',
                'actionOrderStatusUpdate',
                'actionOrderStatusPostUpdate',
            ];
            foreach ($requiredHooks as $hook) {
                if (!$this->isRegisteredInHook($hook)) {
                    $this->registerHook($hook);
                }
            }
            Configuration::updateValue('OWP_HOOKS_V2_2_REGISTERED', 1);
        }

        // Auto-register hidden Transition tab if missing
        if (!Tab::getIdFromClassName('AdminOrderWorkflowTransition')) {
            $parentId = (int) Tab::getIdFromClassName('AdminOrderWorkflow');
            if ($parentId) {
                $tab = new Tab();
                $tab->active = 1;
                $tab->class_name = 'AdminOrderWorkflowTransition';
                $tab->module = 'orderworkflowphases';
                $tab->id_parent = -1; // hidden: no menu entry
                foreach (Language::getLanguages(false) as $lang) {
                    $tab->name[$lang['id_lang']] = 'Workflow Transition AJAX';
                }
                $tab->add();
            }
        }

        // Auto-create role_phase table if missing (migration from employee-based to role-based)
        if (!Configuration::get('OWP_ROLE_PERMS_MIGRATED')) {
            $tableExists = Db::getInstance()->executeS(
                "SHOW TABLES LIKE '" . _DB_PREFIX_ . "order_workflow_role_phase'"
            );
            if (!$tableExists) {
                Db::getInstance()->execute(
                    "CREATE TABLE IF NOT EXISTS `" . _DB_PREFIX_ . "order_workflow_role_phase` (
                        `id_role_phase` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                        `id_profile` INT(11) UNSIGNED NOT NULL,
                        `id_phase` INT(11) UNSIGNED NOT NULL,
                        `can_change_state` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
                        `date_add` DATETIME NOT NULL,
                        `date_upd` DATETIME NOT NULL,
                        PRIMARY KEY (`id_role_phase`),
                        UNIQUE KEY `idx_profile_phase` (`id_profile`, `id_phase`),
                        KEY `idx_profile` (`id_profile`),
                        KEY `idx_phase` (`id_phase`)
                    ) ENGINE=" . _MYSQL_ENGINE_ . " DEFAULT CHARSET=utf8mb4"
                );
            }
            Configuration::updateValue('OWP_ROLE_PERMS_MIGRATED', 1);
        }
    }

    // =========================================================================
    // RENDER HELPERS
    // =========================================================================

    private function getOrderIdFromParams($params)
    {
        if (isset($params['id_order'])) {
            return (int) $params['id_order'];
        }
        if (Tools::getValue('id_order')) {
            return (int) Tools::getValue('id_order');
        }
        return 0;
    }

    private function renderAdminOrderTimeline($params)
    {
        $idOrder = $this->getOrderIdFromParams($params);
        if (!$idOrder) {
            return '';
        }

        $idLang = (int) $this->context->language->id;

        $phases = OrderWorkflowPhase::getAllPhases($idLang, true);
        $logs = OrderWorkflowLog::getOrderLogs($idOrder);
        $currentPhaseId = OrderWorkflowLog::getCurrentPhase($idOrder);

        $timelineData = OrderWorkflowHelper::buildTimeline($phases, $logs, $currentPhaseId);
        $style = Configuration::get('OWP_TIMELINE_STYLE');

        $this->context->smarty->assign([
            'owp_phases' => $phases,
            'owp_timeline' => $timelineData,
            'owp_current_phase_id' => $currentPhaseId,
            'owp_logs' => $logs,
            'owp_style' => $style,
            'owp_order_id' => $idOrder,
            'owp_is_front' => false,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/timeline.tpl');
    }

    private function renderAdminOrderSidebar($params)
    {
        $idOrder = $this->getOrderIdFromParams($params);
        if (!$idOrder) {
            return '';
        }

        $idLang = (int) $this->context->language->id;
        $currentPhaseId = OrderWorkflowLog::getCurrentPhase($idOrder);

        $currentPhase = null;
        $nextPhases = [];
        $isTerminated = false;

        if ($currentPhaseId) {
            $currentPhase = new OrderWorkflowPhase($currentPhaseId, $idLang);
            $nextPhases = OrderWorkflowHelper::getNextAllowedPhases($currentPhaseId, $idLang);

            // Check termination
            $engine = new OrderWorkflowEngine($idOrder);
            $isTerminated = $engine->isOrderTerminated();
        }

        $this->context->smarty->assign([
            'owp_current_phase' => $currentPhase,
            'owp_next_phases' => $nextPhases,
            'owp_order_id' => $idOrder,
            'owp_is_terminated' => $isTerminated,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/sidebar.tpl');
    }
}
