<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class PsOrderChartModel extends ObjectModel
{
    public $id_customer;
    public $chart_type;
    public $chart_data;
    public $date_add;
    public $date_upd;

    public static $definition = array(
        'table' => 'psorderchart_data',
        'primary' => 'id_psorderchart',
        'fields' => array(
            'id_customer' => array('type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true),
            'chart_type' => array('type' => self::TYPE_STRING, 'validate' => 'isString', 'size' => 64),
            'chart_data' => array('type' => self::TYPE_HTML, 'validate' => 'isString'),
            'date_add' => array('type' => self::TYPE_DATE, 'validate' => 'isDateFormat'),
            'date_upd' => array('type' => self::TYPE_DATE, 'validate' => 'isDateFormat'),
        ),
    );

    public static function getChartsByCustomer($id_customer, $chart_type = null, $limit = 10)
    {
        $sql = 'SELECT * FROM ' . _DB_PREFIX_ . 'psorderchart_data WHERE id_customer = ' . (int) $id_customer;
        if ($chart_type) {
            $sql .= ' AND chart_type = "' . pSQL($chart_type) . '"';
        }
        $sql .= ' ORDER BY date_add DESC LIMIT ' . (int) $limit;
        return Db::getInstance()->executeS($sql);
    }

    public static function saveChartData($id_customer, $chart_type, $data)
    {
        $chartData = json_encode($data);

        $existing = Db::getInstance()->getRow(
            'SELECT id_psorderchart FROM ' . _DB_PREFIX_ . 'psorderchart_data WHERE id_customer = ' . (int) $id_customer . ' AND chart_type = "' . pSQL($chart_type) . '"'
        );

        if ($existing) {
            return Db::getInstance()->update(
                'psorderchart_data',
                array(
                    'chart_data' => pSQL($chartData),
                    'date_upd' => date('Y-m-d H:i:s'),
                ),
                'id_customer = ' . (int) $id_customer . ' AND chart_type = "' . pSQL($chart_type) . '"'
            );
        } else {
            return Db::getInstance()->insert(
                'psorderchart_data',
                array(
                    'id_customer' => (int) $id_customer,
                    'chart_type' => pSQL($chart_type),
                    'chart_data' => pSQL($chartData),
                    'date_add' => date('Y-m-d H:i:s'),
                    'date_upd' => date('Y-m-d H:i:s'),
                )
            );
        }
    }

    public static function getChartDataByType($id_customer, $chart_type)
    {
        $result = Db::getInstance()->getRow(
            'SELECT chart_data FROM ' . _DB_PREFIX_ . 'psorderchart_data WHERE id_customer = ' . (int) $id_customer . ' AND chart_type = "' . pSQL($chart_type) . '" ORDER BY date_add DESC'
        );

        if ($result && $result['chart_data']) {
            return json_decode($result['chart_data'], true);
        }

        return array();
    }
}
