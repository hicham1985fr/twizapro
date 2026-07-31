<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderWorkflowPhaseMapping extends ObjectModel
{
    public $id_phase;
    public $id_order_state;
    public $role;
    public $is_terminal;
    public $next_phase_id;
    public $date_add;

    public static $definition = [
        'table' => 'order_workflow_phase_mapping',
        'primary' => 'id_mapping',
        'fields' => [
            'id_phase'       => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'id_order_state' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'role'           => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 10],
            'is_terminal'    => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'next_phase_id'  => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'date_add'       => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];

    public static function getPhaseByOrderStatus($idOrderState)
    {
        $result = Db::getInstance()->getValue(
            'SELECT `id_phase` FROM `' . _DB_PREFIX_ . 'order_workflow_phase_mapping`
             WHERE `id_order_state` = ' . (int) $idOrderState
        );
        return $result ? (int) $result : false;
    }

    public static function getAllMappings()
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        return Db::getInstance()->executeS(
            'SELECT m.*, osl.name AS status_name, pl.name AS phase_name, p.color AS phase_color, npl.name AS next_phase_name
             FROM `' . _DB_PREFIX_ . 'order_workflow_phase_mapping` m
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl ON m.id_order_state = osl.id_order_state AND osl.id_lang = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pl ON m.id_phase = pl.id_phase AND pl.id_lang = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase` p ON m.id_phase = p.id_phase
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` npl ON m.next_phase_id = npl.id_phase AND npl.id_lang = ' . (int) $idLang . '
             ORDER BY p.position ASC, m.role ASC'
        );
    }

    public static function saveMapping($idPhase, $idOrderState, $role = 'normal', $isTerminal = false, $nextPhaseId = 0)
    {
        Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'order_workflow_phase_mapping` WHERE `id_order_state` = ' . (int) $idOrderState
        );
        $mapping = new self();
        $mapping->id_phase = (int) $idPhase;
        $mapping->id_order_state = (int) $idOrderState;
        $mapping->role = in_array($role, ['start', 'end', 'normal']) ? $role : 'normal';
        $mapping->is_terminal = (int) $isTerminal;
        $mapping->next_phase_id = (int) $nextPhaseId ?: null;
        $mapping->date_add = date('Y-m-d H:i:s');
        return $mapping->save();
    }
}
