<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderWorkflowPhase extends ObjectModel
{
    public $position;
    public $color;
    public $icon;
    public $active;
    public $is_final;
    public $is_error;
    public $requires_assignment;
    public $name;
    public $description;
    public $date_add;
    public $date_upd;

    public static $definition = [
        'table' => 'order_workflow_phase',
        'primary' => 'id_phase',
        'multilang' => true,
        'fields' => [
            'position'            => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'color'               => ['type' => self::TYPE_STRING, 'validate' => 'isColor', 'size' => 7],
            'icon'                => ['type' => self::TYPE_STRING, 'validate' => 'isGenericName', 'size' => 64],
            'active'              => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'is_final'            => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'is_error'            => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'requires_assignment' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'date_add'            => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd'            => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'name'        => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName', 'required' => true, 'size' => 128],
            'description' => ['type' => self::TYPE_HTML, 'lang' => true, 'validate' => 'isCleanHtml'],
        ],
    ];

    public static function getAllPhases($idLang, $activeOnly = false)
    {
        $sql = new DbQuery();
        $sql->select('p.*, pl.name, pl.description');
        $sql->from('order_workflow_phase', 'p');
        $sql->leftJoin('order_workflow_phase_lang', 'pl', 'p.id_phase = pl.id_phase AND pl.id_lang = ' . (int) $idLang);
        if ($activeOnly) {
            $sql->where('p.active = 1');
        }
        $sql->orderBy('p.position ASC');
        return Db::getInstance()->executeS($sql);
    }

    public static function getPhasesCount()
    {
        return (int) Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_workflow_phase` WHERE active = 1');
    }

    public static function getNextPosition()
    {
        return (int) Db::getInstance()->getValue('SELECT MAX(position) FROM `' . _DB_PREFIX_ . 'order_workflow_phase`') + 1;
    }
}
