<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'psorderchart/classes/PsOrderChartService.php';
require_once _PS_MODULE_DIR_ . 'psorderchart/classes/PsOrderChartModel.php';

class AdminPsOrderChartDashboardController extends ModuleAdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->bootstrap = true;
    }

    protected function safeJsonEncode($data, $fallback = '{}')
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            return $fallback;
        }
        return $encoded;
    }

    public function initContent()
    {
        if ($this->handleExport()) {
            return;
        }

        if (Tools::getValue('ajax') && Tools::getIsset('action')) {
            $this->handleAjax();
            return;
        }

        parent::initContent();

        $date_from = Tools::getValue('date_from', date('Y-m-d'));
        $date_to   = Tools::getValue('date_to',   date('Y-m-d'));
        $id_order_state = Tools::getValue('id_order_state', '');
        $id_lang = (int) $this->context->language->id;

        $thScalingVol    = (float) Configuration::get('PSORDERCHART_TH_SCALING_VOL',    1.0);
        $thScalingGrowth = (float) Configuration::get('PSORDERCHART_TH_SCALING_GROWTH', 25.0);
        $thUnderVol      = (float) Configuration::get('PSORDERCHART_TH_UNDER_VOL',      0.2);
        $thDeclineRatio  = (float) Configuration::get('PSORDERCHART_TH_DECLINE_RATIO',  0.5);

        $minOrders = (int) Tools::getValue('min_orders', 0);

        $dashboard = PsOrderChartService::getAdminDashboardData($date_from, $date_to, $id_order_state, $id_lang);
        $productData = PsOrderChartService::getAdminProductStats($date_from, $date_to, $id_order_state, $id_lang, null, $minOrders);
        $kpiData     = PsOrderChartService::getKpiDashboardData($date_from, $date_to);

        $dateFrom = isset($dashboard['filters']['date_from']) ? $dashboard['filters']['date_from'] : $date_from;
        $dateTo   = isset($dashboard['filters']['date_to'])   ? $dashboard['filters']['date_to']   : $date_to;

        $productStatusOptions = PsOrderChartService::getProductStatusOptions($id_lang);
        $idFeatureValue = (int) Tools::getValue('id_feature_value', 0);

        $ajaxUrl = $this->context->link->getAdminLink('AdminPsOrderChartDashboard');

        $this->context->smarty->assign(array(
            'orderchart_ajax_url'            => $ajaxUrl,
            'date_from'                      => pSQL($dateFrom),
            'date_to'                        => pSQL($dateTo),
            'dashboard'                      => $dashboard,
            'selected_state'                 => pSQL($id_order_state),
            'order_states'                   => OrderState::getOrderStates($id_lang),
            'status_options'                 => isset($dashboard['status_options']) ? $dashboard['status_options'] : array(),
            'product_status_options'         => $productStatusOptions,
            'selected_product_status'        => $idFeatureValue,
            'min_orders'                     => $minOrders,
            'th_scaling_vol'                 => $thScalingVol,
            'th_scaling_growth'              => $thScalingGrowth,
            'th_under_vol'                   => $thUnderVol,
            'th_decline_ratio'               => $thDeclineRatio,
            'orderchart_data_json'           => $this->safeJsonEncode($dashboard),
            'orderchart_product_data_json'   => $this->safeJsonEncode($productData),
            'orderchart_kpi_data_json'       => $this->safeJsonEncode($kpiData),
            'module_path'                    => _PS_MODULE_DIR_ . 'psorderchart/',
        ));

        $templatePath = _PS_MODULE_DIR_ . 'psorderchart/views/templates/admin/dashboard.tpl';

        if (file_exists($templatePath)) {
            $this->content = $this->context->smarty->fetch($templatePath);
        } else {
            $this->content = '<div class="alert alert-danger">Template not found: ' . htmlspecialchars($templatePath) . '</div>';
        }

        $this->context->smarty->assign('content', $this->content);
    }

    protected function handleExport()
    {
        if (!Tools::getValue('export')) {
            return false;
        }

        $exportTab = Tools::getValue('export_tab', 'orders');
        $date_from = Tools::getValue('date_from', date('Y-m-d'));
        $date_to   = Tools::getValue('date_to',   date('Y-m-d'));
        $id_order_state = Tools::getValue('id_order_state', '');
        $id_lang   = (int) $this->context->language->id;

        if ($exportTab === 'kpi') {
            $this->exportKpiCsv($date_from, $date_to);
        } else {
            $this->exportDashboardCsv($date_from, $date_to, $id_order_state, $id_lang);
        }

        return true;
    }

    protected function exportDashboardCsv($date_from, $date_to, $id_order_state, $id_lang)
    {
        $data = PsOrderChartService::getAdminDashboardData($date_from, $date_to, $id_order_state, $id_lang);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="psorderchart-export-' . date('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF");

        fputcsv($out, array('Groupe de statut', 'Nombre de commandes', 'Pourcentage'), ';');

        $distribution = isset($data['distribution']) ? $data['distribution'] : array();
        $total = isset($data['totals']['total_orders']) ? (int) $data['totals']['total_orders'] : 0;

        foreach ($distribution as $row) {
            $statusLabel = isset($row['name']) ? $row['name'] : '-';
            $count       = isset($row['count']) ? (int) $row['count'] : 0;
            $pct         = ($total > 0) ? round($count / $total * 100, 1) : 0;
            fputcsv($out, array($statusLabel, $count, $pct . '%'), ';');
        }

        if ($total > 0) {
            fputcsv($out, array(), ';');
            fputcsv($out, array('Total', $total, '100%'), ';');
        }

        fclose($out);
        exit;
    }

    protected function exportKpiCsv($date_from, $date_to)
    {
        $data = PsOrderChartService::getKpiDashboardData($date_from, $date_to);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="psorderchart-kpi-' . date('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF");

        fputcsv($out, array('Date', 'Total', 'En cours', 'Livrée', 'Annulée', 'Livraison annulée'), ';');

        $daily = isset($data['daily']) ? $data['daily'] : array();
        foreach ($daily as $row) {
            fputcsv($out, array(
                $row['day']               ?? '',
                $row['total']             ?? 0,
                $row['en_cours']          ?? 0,
                $row['livree']            ?? 0,
                $row['annulee']           ?? 0,
                $row['livraison_annulee'] ?? 0,
            ), ';');
        }

        fclose($out);
        exit;
    }

    protected function handleAjax()
    {
        $action = Tools::getValue('action');

        switch ($action) {
            case 'getDashboardData':
                $this->ajaxProcessGetDashboardData();
                break;
            case 'getProductStats':
                $this->ajaxProcessGetProductStats();
                break;
            case 'getKpiData':
                $this->ajaxProcessGetKpiData();
                break;
            case 'getAllTimeEvolutionData':
                $this->ajaxProcessGetAllTimeEvolutionData();
                break;
            case 'getProductTrends':
                $this->ajaxProcessGetProductTrends();
                break;
            default:
                $this->ajaxJsonResponse(false, null, 'Unknown action');
                break;
        }
    }

    protected function ajaxProcessGetDashboardData()
    {
        $date_from      = Tools::getValue('date_from', date('Y-m-d'));
        $date_to        = Tools::getValue('date_to',   date('Y-m-d'));
        $id_order_state = Tools::getValue('id_order_state', '');
        $id_lang        = (int) $this->context->language->id;

        $data = PsOrderChartService::getAdminDashboardData($date_from, $date_to, $id_order_state, $id_lang);
        $this->ajaxJsonResponse(true, $data);
    }

    protected function ajaxProcessGetProductStats()
    {
        $date_from      = Tools::getValue('date_from', date('Y-m-d'));
        $date_to        = Tools::getValue('date_to',   date('Y-m-d'));
        $id_order_state = Tools::getValue('id_order_state', '');
        $id_lang        = (int) $this->context->language->id;
        $id_feature_value = Tools::getValue('id_feature_value', null);
        $min_orders     = (int) Tools::getValue('min_orders', 0);

        $data = PsOrderChartService::getAdminProductStats($date_from, $date_to, $id_order_state, $id_lang, $id_feature_value, $min_orders);
        $this->ajaxJsonResponse(true, $data);
    }

    protected function ajaxProcessGetKpiData()
    {
        $date_from = Tools::getValue('date_from', date('Y-m-d'));
        $date_to   = Tools::getValue('date_to',   date('Y-m-d'));

        $data = PsOrderChartService::getKpiDashboardData($date_from, $date_to);
        $this->ajaxJsonResponse(true, $data);
    }

    protected function ajaxProcessGetAllTimeEvolutionData()
    {
        $data = PsOrderChartService::getAllTimeEvolutionData();
        $this->ajaxJsonResponse(true, $data);
    }

    protected function ajaxProcessGetProductTrends()
    {
        $rawIds     = Tools::getValue('product_ids', '');
        $weeks      = (int) Tools::getValue('weeks', 8);
        $dateTo     = Tools::getValue('date_to', date('Y-m-d'));
        $id_lang    = (int) $this->context->language->id;

        // Parse comma-separated product IDs
        $productIds = array();
        foreach (explode(',', (string) $rawIds) as $raw) {
            $id = (int) trim($raw);
            if ($id > 0) {
                $productIds[] = $id;
            }
        }

        $data = PsOrderChartService::getProductTrends($productIds, $weeks, $dateTo, $id_lang);
        $this->ajaxJsonResponse(true, $data);
    }

    protected function ajaxJsonResponse($success, $data = null, $error = '')
    {
        header('Content-Type: application/json; charset=utf-8');
        $response = array('success' => (bool) $success);
        if ($data !== null) {
            $response['data'] = $data;
        }
        if ($error !== '') {
            $response['error'] = $error;
        }
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

