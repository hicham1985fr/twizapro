<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'psorderchart/classes/PsOrderChartService.php';
require_once _PS_MODULE_DIR_ . 'psorderchart/classes/PsOrderChartModel.php';

class PsOrderChartChartModuleFrontController extends ModuleFrontController
{
    public $php_self = 'module-psorderchart-chart';
    public $auth = true;
    public $authRedirection = true;
    public $ssl = true;

    public function initContent()
    {
        parent::initContent();

        Tools::redirect('index.php');

        if (!$this->context->customer->isLogged()) {
            Tools::redirect('index.php?controller=authentication&back=module-psorderchart-chart');
        }

        $id_customer = $this->context->customer->id;
        $days = Configuration::get('PSORDERCHART_SHOW_DAYS', 30);
        $chart_type = Tools::getValue('type', 'status');

        $orders_stats = PsOrderChartService::getCustomerOrderStats($id_customer, $days);
        $orders_by_status = PsOrderChartService::getOrdersByStatus($id_customer, $days);
        $orders_by_date = PsOrderChartService::getOrdersByDate($id_customer, $days);
        $orders_by_month = PsOrderChartService::getOrdersByMonth($id_customer, 12);
        $customer_summary = PsOrderChartService::getCustomerSummary($id_customer, $days);

        PsOrderChartModel::saveChartData($id_customer, 'status', $orders_by_status);
        PsOrderChartModel::saveChartData($id_customer, 'daily', $orders_by_date);
        PsOrderChartModel::saveChartData($id_customer, 'monthly', $orders_by_month);

        $this->context->smarty->assign(array(
            'orders_stats' => $orders_stats,
            'orders_by_status' => $orders_by_status,
            'orders_by_date' => $orders_by_date,
            'orders_by_month' => $orders_by_month,
            'customer_summary' => $customer_summary,
            'chart_type' => $chart_type,
            'days' => $days,
            'customer' => $this->context->customer,
            'currency' => $this->context->currency,
            'chart_data_json' => array(
                'status' => json_encode($orders_by_status),
                'daily' => json_encode($orders_by_date),
                'monthly' => json_encode($orders_by_month)
            )
        ));

        $this->setTemplate('module:psorderchart/views/templates/front/chart.tpl');
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = array(
            'title' => $this->l('My Account'),
            'url' => $this->context->link->getPageLink('my-account')
        );
        $breadcrumb['links'][] = array(
            'title' => $this->l('PS Order Chart'),
            'url' => false
        );
        return $breadcrumb;
    }

    public function getLayout()
    {
        $layout = parent::getLayout();
        $layout['layout']['head']['meta_title'] = $this->l('PS Order Chart') . ' - ' . $this->context->shop->name;
        return $layout;
    }
}
