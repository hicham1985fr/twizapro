<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowPhase.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowPhaseMapping.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowHelper.php';

class AdminOrderWorkflowMappingsController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'order_workflow_phase_mapping';
        $this->className = 'OrderWorkflowPhaseMapping';
        $this->identifier = 'id_mapping';
        parent::__construct();

        $this->addRowAction('delete');
        $this->_select = 'osl.name AS status_name, pl.name AS phase_name, p.color AS phase_color, a.role, a.is_terminal, npl.name AS next_phase_name';
        $this->_join = '
            LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl ON a.id_order_state = osl.id_order_state AND osl.id_lang = ' . (int) $this->context->language->id . '
            LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase` p ON a.id_phase = p.id_phase
            LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pl ON a.id_phase = pl.id_phase AND pl.id_lang = ' . (int) $this->context->language->id . '
            LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` npl ON a.next_phase_id = npl.id_phase AND npl.id_lang = ' . (int) $this->context->language->id;

        $this->fields_list = [
            'id_mapping' => ['title' => 'ID', 'align' => 'center', 'class' => 'fixed-width-xs'],
            'status_name' => ['title' => $this->l('Order Status'), 'havingFilter' => true],
            'phase_name' => ['title' => $this->l('Phase'), 'havingFilter' => true, 'callback' => 'renderPhaseCol'],
            'role' => ['title' => $this->l('Role'), 'align' => 'center', 'callback' => 'renderRoleCol'],
            'is_terminal' => ['title' => $this->l('Terminal'), 'type' => 'bool', 'align' => 'center', 'class' => 'fixed-width-sm'],
            'next_phase_name' => ['title' => $this->l('Next Phase'), 'havingFilter' => true],
        ];
    }

    public function renderPhaseCol($val, $row)
    {
        $c = isset($row['phase_color']) ? htmlspecialchars($row['phase_color']) : '#999';
        return '<span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' . $c . ';margin-right:5px;vertical-align:middle;"></span>' . htmlspecialchars($val);
    }

    public function renderRoleCol($val)
    {
        $map = ['start' => 'success', 'end' => 'danger', 'normal' => 'default'];
        $cls = isset($map[$val]) ? $map[$val] : 'default';
        return '<span class="label label-' . $cls . '">' . strtoupper(htmlspecialchars($val ?: 'normal')) . '</span>';
    }

    public function renderList()
    {
        $idLang = (int) $this->context->language->id;

        if (Tools::isSubmit('submitMapping')) {
            $idPhase = (int) Tools::getValue('id_phase');
            $idOrderState = (int) Tools::getValue('id_order_state');
            $role = Tools::getValue('mapping_role', 'normal');
            $isTerminal = (int) Tools::getValue('is_terminal', 0);
            $nextPhaseId = (int) Tools::getValue('next_phase_id', 0);

            if ($idPhase && $idOrderState) {
                if ($isTerminal && $nextPhaseId) {
                    $this->errors[] = $this->l('A state cannot be both terminal and have a next phase.');
                } else {
                    OrderWorkflowPhaseMapping::saveMapping($idPhase, $idOrderState, $role, $isTerminal, $nextPhaseId);
                    $this->confirmations[] = $this->l('Mapping saved.');
                }
            } else {
                $this->errors[] = $this->l('Select both a phase and a status.');
            }
        }

        if (Tools::isSubmit('submitTransitionRule')) {
            $from = (int) Tools::getValue('id_phase_from');
            $to = (int) Tools::getValue('id_phase_to');
            if ($from && $to && $from !== $to) {
                OrderWorkflowHelper::saveTransitionRule($from, $to);
                $this->confirmations[] = $this->l('Rule saved.');
            }
        }

        if (Tools::getValue('delete_rule')) {
            OrderWorkflowHelper::deleteTransitionRule((int) Tools::getValue('delete_rule'));
            $this->confirmations[] = $this->l('Rule deleted.');
        }

        $phases = OrderWorkflowPhase::getAllPhases($idLang, true);
        $allStates = OrderState::getOrderStates($idLang);
        $rules = OrderWorkflowHelper::getAllTransitionRules();

        return OrderWorkflowHelper::renderQuickLinks('AdminOrderWorkflowMappings') . $this->buildMappingForm($phases, $allStates) . parent::renderList() . $this->buildRulesPanel($phases, $rules);
    }

    private function buildMappingForm($phases, $allStates)
    {
        $pOpts = '<option value="">--</option>';
        foreach ($phases as $p) {
            $pOpts .= '<option value="' . (int) $p['id_phase'] . '">' . htmlspecialchars($p['name']) . '</option>';
        }
        $sOpts = '<option value="">--</option>';
        foreach ($allStates as $s) {
            $sOpts .= '<option value="' . (int) $s['id_order_state'] . '">' . htmlspecialchars($s['name']) . '</option>';
        }
        $action = $this->context->link->getAdminLink('AdminOrderWorkflowMappings');

        return '<div class="panel"><h3><i class="icon-exchange"></i> ' . $this->l('Create Status Mapping') . '</h3>
        <div class="alert alert-info"><strong>START</strong> = phase begins &nbsp;|&nbsp; <strong>END</strong> = phase ends (can auto-transition, terminate, or stop) &nbsp;|&nbsp; <strong>NORMAL</strong> = state within phase</div>
        <form method="post" action="' . htmlspecialchars($action) . '"><div class="row">
            <div class="col-lg-3"><div class="form-group"><label>Order Status</label><select name="id_order_state" class="form-control">' . $sOpts . '</select></div></div>
            <div class="col-lg-2"><div class="form-group"><label>Phase</label><select name="id_phase" class="form-control">' . $pOpts . '</select></div></div>
            <div class="col-lg-2"><div class="form-group"><label>Role</label><select name="mapping_role" id="owp_role" class="form-control" onchange="owpToggleEnd()"><option value="normal">NORMAL</option><option value="start">START</option><option value="end">END</option></select></div></div>
            <div class="col-lg-2 owp-ef" style="display:none"><div class="form-group"><label>Terminal?</label><select name="is_terminal" id="owp_term" class="form-control" onchange="owpToggleNp()"><option value="0">No</option><option value="1">Yes</option></select></div></div>
            <div class="col-lg-2 owp-ef owp-np" style="display:none"><div class="form-group"><label>Next Phase</label><select name="next_phase_id" class="form-control"><option value="0">-- None --</option>' . $pOpts . '</select></div></div>
        </div><button type="submit" name="submitMapping" class="btn btn-primary"><i class="icon-plus"></i> Add</button></form></div>
        <script>function owpToggleEnd(){var r=document.getElementById("owp_role").value;document.querySelectorAll(".owp-ef").forEach(function(e){e.style.display=r==="end"?"":"none"});owpToggleNp()}function owpToggleNp(){var t=document.getElementById("owp_term");document.querySelectorAll(".owp-np").forEach(function(e){e.style.display=t&&t.value==="0"?"":"none"})}</script>';
    }

    private function buildRulesPanel($phases, $rules)
    {
        $pOpts = '';
        foreach ($phases as $p) {
            $pOpts .= '<option value="' . (int) $p['id_phase'] . '">' . htmlspecialchars($p['name']) . '</option>';
        }
        $action = $this->context->link->getAdminLink('AdminOrderWorkflowMappings');
        $rows = '';
        foreach ($rules as $r) {
            $dUrl = $action . '&delete_rule=' . (int) $r['id_rule'];
            $rows .= '<tr><td>' . htmlspecialchars($r['from_name']) . '</td><td class="text-center"><i class="icon-arrow-right"></i></td><td>' . htmlspecialchars($r['to_name']) . '</td><td class="text-center"><a href="' . htmlspecialchars($dUrl) . '" class="btn btn-danger btn-xs" onclick="return confirm(\'Delete?\')"><i class="icon-trash"></i></a></td></tr>';
        }
        $tbl = $rows ? '<table class="table table-striped"><thead><tr><th>From</th><th></th><th>To</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table>' : '<div class="alert alert-info">No rules = all transitions allowed.</div>';

        return '<div class="panel"><h3><i class="icon-random"></i> Transition Rules</h3>
        <form method="post" action="' . htmlspecialchars($action) . '" class="form-inline" style="margin-bottom:15px">
            <select name="id_phase_from" class="form-control" style="margin-right:8px"><option value="">From</option>' . $pOpts . '</select>
            <i class="icon-arrow-right" style="margin:0 8px"></i>
            <select name="id_phase_to" class="form-control" style="margin-right:8px"><option value="">To</option>' . $pOpts . '</select>
            <button type="submit" name="submitTransitionRule" class="btn btn-default"><i class="icon-plus"></i> Add</button>
        </form>' . $tbl . '</div>';
    }
}
