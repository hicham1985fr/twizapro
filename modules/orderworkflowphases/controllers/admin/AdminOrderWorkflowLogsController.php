<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowLog.php';

class AdminOrderWorkflowLogsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'order_workflow_log';
        $this->className = 'OrderWorkflowLog';
        $this->identifier = 'id_log';
        $this->_defaultOrderBy = 'date_add';
        $this->_defaultOrderWay = 'DESC';
        $this->list_no_link = true;
        $this->allow_export = true;
        parent::__construct();

        $this->addRowAction('delete');
        $idLang = (int) $this->context->language->id;

        $this->_select = 'pl.name AS phase_name, pfl.name AS phase_from_name, p.color AS phase_color,
            CONCAT(e.firstname, \' \', e.lastname) AS employee_name,
            osfl.name AS state_from_name, ostl.name AS state_to_name';
        $this->_join = '
            LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase` p ON a.id_phase = p.id_phase
            LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pl ON a.id_phase = pl.id_phase AND pl.id_lang = ' . $idLang . '
            LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pfl ON a.id_phase_from = pfl.id_phase AND pfl.id_lang = ' . $idLang . '
            LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON a.id_employee = e.id_employee
            LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osfl ON a.id_state_from = osfl.id_order_state AND osfl.id_lang = ' . $idLang . '
            LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` ostl ON a.id_state_to = ostl.id_order_state AND ostl.id_lang = ' . $idLang;

        $this->fields_list = [
            'id_log' => ['title' => 'ID', 'align' => 'center', 'class' => 'fixed-width-xs'],
            'id_order' => ['title' => $this->l('Order'), 'align' => 'center', 'class' => 'fixed-width-sm', 'callback' => 'renderOrderLink'],
            'action_type' => ['title' => $this->l('Action'), 'align' => 'center', 'callback' => 'renderAction', 'filter_key' => 'a!action_type'],
            'phase_from_name' => ['title' => $this->l('From Phase'), 'havingFilter' => true],
            'phase_name' => ['title' => $this->l('To Phase'), 'havingFilter' => true, 'callback' => 'renderPhase'],
            'state_from_name' => ['title' => $this->l('From State'), 'havingFilter' => true],
            'state_to_name' => ['title' => $this->l('To State'), 'havingFilter' => true],
            'employee_name' => ['title' => $this->l('Employee'), 'havingFilter' => true],
            'date_add' => ['title' => $this->l('Date'), 'type' => 'datetime', 'filter_key' => 'a!date_add'],
        ];
    }

    public function renderList()
    {
        return OrderWorkflowHelper::renderQuickLinks('AdminOrderWorkflowLogs') . parent::renderList();
    }

    public function renderOrderLink($val)
    {
        $url = $this->context->link->getAdminLink('AdminOrders', true, [], ['id_order' => (int)$val, 'vieworder' => 1]);
        return '<a href="' . htmlspecialchars($url) . '">#' . (int)$val . '</a>';
    }

    public function renderPhase($val, $row)
    {
        if (!$val) return '<span class="text-muted">-</span>';
        $c = isset($row['phase_color']) ? htmlspecialchars($row['phase_color']) : '#999';
        return '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' . $c . ';margin-right:5px"></span>' . htmlspecialchars($val);
    }

    public function renderAction($val)
    {
        $map = ['transition'=>'primary','start'=>'success','end'=>'warning','terminal'=>'danger','denied'=>'danger','manual'=>'info','system'=>'default'];
        $cls = isset($map[$val]) ? $map[$val] : 'default';
        $style = $val === 'denied' ? ' style="background:#c0392b"' : '';
        return '<span class="label label-' . $cls . '"' . $style . '>' . strtoupper(htmlspecialchars($val ?: 'transition')) . '</span>';
    }
}
