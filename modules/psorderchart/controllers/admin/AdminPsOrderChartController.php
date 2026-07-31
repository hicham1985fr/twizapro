<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'psorderchart/classes/PsOrderChartService.php';
require_once _PS_MODULE_DIR_ . 'psorderchart/classes/PsOrderChartModel.php';

class AdminPsOrderChartController extends ModuleAdminController
{
    public function __construct()
    {
        $this->table = 'psorderchart_data';
        $this->className = 'PsOrderChartModel';
        $this->lang = false;
        $this->addRowAction('view');
        $this->addRowAction('delete');

        $this->fields_list = array(
            'id_psorderchart' => array(
                'title' => $this->l('ID'),
                'align' => 'center',
                'class' => 'fixed-width-xs',
            ),
            'id_customer' => array(
                'title' => $this->l('Customer ID'),
                'align' => 'center',
            ),
            'chart_type' => array(
                'title' => $this->l('Chart Type'),
            ),
            'date_add' => array(
                'title' => $this->l('Date'),
                'type' => 'datetime',
                'align' => 'center',
            ),
        );

        parent::__construct();
    }

    public function initPageHeaderToolbar()
    {
        parent::initPageHeaderToolbar();
    }

    public function renderView()
    {
        if (!($obj = $this->loadObject(true))) {
            return;
        }

        $chartData = json_decode($obj->chart_data, true);

        // Get customer info
        $customer = null;
        if ($obj->id_customer) {
            $customer = new Customer($obj->id_customer);
        }

        $this->tpl_view_vars = array(
            'id_psorderchart' => $obj->id,
            'id_customer' => $obj->id_customer,
            'chart_type' => $obj->chart_type,
            'chart_data' => $chartData,
            'date_add' => $obj->date_add,
            'customer' => $customer,
            'export_url' => $this->context->link->getAdminLink('AdminPsOrderChart') . '&id_psorderchart=' . (int)$obj->id . '&export=1',
        );

        return parent::renderView();
    }

    public function initContent()
    {
        if (Tools::getValue('export')) {
            $this->exportCsv();
            return;
        }

        parent::initContent();
    }

    protected function exportCsv()
    {
        $id = (int) Tools::getValue('id_psorderchart');
        if (!$id) {
            return;
        }

        $obj = new PsOrderChartModel($id);
        if (!Validate::isLoadedObject($obj)) {
            return;
        }

        $chartData = json_decode($obj->chart_data, true);
        if (!$chartData) {
            return;
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="psorderchart-' . $id . '.csv"');

        $output = fopen('php://output', 'w');
        fputs($output, "\xEF\xBB\xBF");

        if (is_array($chartData) && !empty($chartData)) {
            $firstRow = reset($chartData);
            if (is_array($firstRow)) {
                fputcsv($output, array_keys($firstRow), ';');
                foreach ($chartData as $row) {
                    fputcsv($output, $row, ';');
                }
            }
        }

        fclose($output);
        exit;
    }
}
