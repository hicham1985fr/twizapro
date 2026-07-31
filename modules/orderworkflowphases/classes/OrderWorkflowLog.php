<?php
/**
 * OrderWorkflowLog v2.0.0
 * Extended with action_type, id_state_from, id_state_to
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderWorkflowLog extends ObjectModel
{
    public $id_order;
    public $id_phase;
    public $id_phase_from;
    public $id_order_state;
    public $id_employee;
    public $note;
    public $action_type;
    public $id_state_from;
    public $id_state_to;
    public $date_add;

    public static $definition = [
        'table' => 'order_workflow_log',
        'primary' => 'id_log',
        'fields' => [
            'id_order'       => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'id_phase'       => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'id_phase_from'  => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'id_order_state' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'id_employee'    => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'note'           => ['type' => self::TYPE_HTML, 'validate' => 'isCleanHtml'],
            'action_type'    => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 20],
            'id_state_from'  => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'id_state_to'    => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'date_add'       => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];

    public static function getCurrentPhase($idOrder)
    {
        $result = Db::getInstance()->getValue(
            "SELECT `id_phase` FROM `" . _DB_PREFIX_ . "order_workflow_log`
             WHERE `id_order` = " . (int) $idOrder . "
             AND (`action_type` IS NULL OR `action_type` != 'denied')
             ORDER BY `date_add` DESC, `id_log` DESC"
        );
        return $result ? (int) $result : false;
    }

    public static function getOrderLogs($idOrder)
    {
        $idLang = (int) Context::getContext()->language->id ?: (int) Configuration::get('PS_LANG_DEFAULT');
        return Db::getInstance()->executeS(
            "SELECT l.*, pl.name AS phase_name, p.color, p.icon, p.is_final, p.is_error,
                    pfl.name AS phase_from_name,
                    CONCAT(e.firstname, ' ', e.lastname) AS employee_name,
                    osl.name AS order_state_name
             FROM `" . _DB_PREFIX_ . "order_workflow_log` l
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_phase` p ON l.id_phase = p.id_phase
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON l.id_phase = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pfl ON l.id_phase_from = pfl.id_phase AND pfl.id_lang = " . (int) $idLang . "
             LEFT JOIN `" . _DB_PREFIX_ . "employee` e ON l.id_employee = e.id_employee
             LEFT JOIN `" . _DB_PREFIX_ . "order_state_lang` osl ON l.id_order_state = osl.id_order_state AND osl.id_lang = " . (int) $idLang . "
             WHERE l.id_order = " . (int) $idOrder . " ORDER BY l.date_add ASC, l.id_log ASC"
        );
    }

    public static function getPhaseDistribution()
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        return Db::getInstance()->executeS(
            "SELECT p.id_phase, pl.name, p.color, p.icon, COUNT(DISTINCT sub.id_order) AS order_count
             FROM `" . _DB_PREFIX_ . "order_workflow_phase` p
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON p.id_phase = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
             LEFT JOIN (
                SELECT l1.id_order, l1.id_phase FROM `" . _DB_PREFIX_ . "order_workflow_log` l1
                INNER JOIN (SELECT id_order, MAX(id_log) AS max_id FROM `" . _DB_PREFIX_ . "order_workflow_log`
                    WHERE action_type IS NULL OR action_type != 'denied' GROUP BY id_order) l2 ON l1.id_log = l2.max_id
             ) sub ON p.id_phase = sub.id_phase
             WHERE p.active = 1 GROUP BY p.id_phase ORDER BY p.position ASC"
        );
    }

    public static function getAveragePhaseTime()
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        return Db::getInstance()->executeS(
            "SELECT p.id_phase, pl.name, p.color,
                    AVG(TIMESTAMPDIFF(HOUR, l.date_add, COALESCE(l_next.date_add, NOW()))) AS avg_hours
             FROM `" . _DB_PREFIX_ . "order_workflow_log` l
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_phase` p ON l.id_phase = p.id_phase
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON p.id_phase = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_log` l_next ON l.id_order = l_next.id_order AND l_next.id_log = (
                SELECT MIN(id_log) FROM `" . _DB_PREFIX_ . "order_workflow_log`
                WHERE id_order = l.id_order AND id_log > l.id_log AND (action_type IS NULL OR action_type != 'denied')
             )
             WHERE p.active = 1 AND (l.action_type IS NULL OR l.action_type != 'denied')
             GROUP BY p.id_phase ORDER BY p.position ASC"
        );
    }

    public static function getDeniedCount()
    {
        return (int) Db::getInstance()->getValue(
            "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "order_workflow_log` WHERE `action_type` = 'denied'"
        );
    }
}
