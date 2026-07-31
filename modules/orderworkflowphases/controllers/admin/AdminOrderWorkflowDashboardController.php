<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowPhase.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowPhaseMapping.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowLog.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowHelper.php';

class AdminOrderWorkflowDashboardController extends ModuleAdminController
{
    private $_renderedContent = '';

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        parent::__construct();
    }

    public function initContent()
    {
        parent::initContent();
        $idLang = (int) $this->context->language->id;

        $phases = OrderWorkflowPhase::getAllPhases($idLang, true);
        $phaseDist = OrderWorkflowLog::getPhaseDistribution();
        $avgTime = OrderWorkflowLog::getAveragePhaseTime();
        $recent = OrderWorkflowHelper::getRecentActivity(15);
        $mappings = count(OrderWorkflowPhaseMapping::getAllMappings());
        $denied = OrderWorkflowLog::getDeniedCount();
        $totalOrders = (int)Db::getInstance()->getValue("SELECT COUNT(DISTINCT id_order) FROM `"._DB_PREFIX_."order_workflow_log` WHERE action_type IS NULL OR action_type != 'denied'");
        $totalEvents = (int)Db::getInstance()->getValue('SELECT COUNT(*) FROM `'._DB_PREFIX_.'order_workflow_log`');
        $terminated = (int)Db::getInstance()->getValue("SELECT COUNT(DISTINCT id_order) FROM `"._DB_PREFIX_."order_workflow_order_lifecycle` WHERE phase_status = 'terminated'");

        $this->context->smarty->assign([
            'owp_phases' => $phases,
            'owp_phase_distribution' => $phaseDist,
            'owp_avg_phase_time' => $avgTime,
            'owp_recent_activity' => $recent,
            'owp_total_tracked_orders' => $totalOrders,
            'owp_total_transitions' => $totalEvents,
            'owp_phase_count' => count($phases),
            'owp_mapping_count' => $mappings,
            'owp_denied_count' => $denied,
            'owp_terminated_orders' => $terminated,
            'owp_enforce_workflow' => (int) Configuration::get('OWP_ENFORCE_WORKFLOW'),
            'owp_enforce_permissions' => (int) Configuration::get('OWP_ENFORCE_PERMISSIONS'),
            'owp_link_phases' => $this->context->link->getAdminLink('AdminOrderWorkflowPhases'),
            'owp_link_mappings' => $this->context->link->getAdminLink('AdminOrderWorkflowMappings'),
            'owp_link_permissions' => $this->context->link->getAdminLink('AdminOrderWorkflowPermissions'),
            'owp_link_logs' => $this->context->link->getAdminLink('AdminOrderWorkflowLogs'),
        ]);

        $tpl = _PS_MODULE_DIR_ . 'orderworkflowphases/views/templates/admin/dashboard.tpl';
        $this->_renderedContent = $this->context->smarty->fetch($tpl);
        $this->context->smarty->assign('content', $this->_renderedContent);
    }

    public function renderView()
    {
        return OrderWorkflowHelper::renderQuickLinks('AdminOrderWorkflowDashboard') . $this->_renderedContent;
    }
}
