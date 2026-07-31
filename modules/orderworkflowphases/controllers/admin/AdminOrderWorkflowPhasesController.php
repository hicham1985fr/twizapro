<?php
/**
 * AdminOrderWorkflowPhases - CRUD for workflow phases
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowPhase.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowPhaseMapping.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowLog.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowHelper.php';

class AdminOrderWorkflowPhasesController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'order_workflow_phase';
        $this->className = 'OrderWorkflowPhase';
        $this->identifier = 'id_phase';
        $this->lang = true;
        $this->_defaultOrderBy = 'position';
        $this->_defaultOrderWay = 'ASC';
        $this->position_identifier = 'id_phase';
        $this->allow_export = true;

        parent::__construct();

        $this->addRowAction('edit');
        $this->addRowAction('delete');

        $this->bulk_actions = [
            'delete' => [
                'text' => $this->l('Delete selected'),
                'confirm' => $this->l('Delete selected phases?'),
                'icon' => 'icon-trash',
            ],
            'enableSelection' => [
                'text' => $this->l('Enable selection'),
                'icon' => 'icon-power-off text-success',
            ],
            'disableSelection' => [
                'text' => $this->l('Disable selection'),
                'icon' => 'icon-power-off text-danger',
            ],
        ];

        $this->fields_list = [
            'id_phase' => [
                'title' => $this->l('ID'),
                'align' => 'center',
                'class' => 'fixed-width-xs',
            ],
            'name' => [
                'title' => $this->l('Name'),
                'filter_key' => 'b!name',
            ],
            'position' => [
                'title' => $this->l('Position'),
                'filter_key' => 'a!position',
                'align' => 'center',
                'class' => 'fixed-width-sm',
                'position' => 'position',
            ],
            'color' => [
                'title' => $this->l('Color'),
                'align' => 'center',
                'class' => 'fixed-width-sm',
                'callback' => 'renderColor',
            ],
            'icon' => [
                'title' => $this->l('Icon'),
                'align' => 'center',
                'class' => 'fixed-width-sm',
                'callback' => 'renderIcon',
            ],
            'is_final' => [
                'title' => $this->l('Final'),
                'active' => 'is_final',
                'type' => 'bool',
                'align' => 'center',
                'class' => 'fixed-width-sm',
            ],
            'is_error' => [
                'title' => $this->l('Error'),
                'type' => 'bool',
                'align' => 'center',
                'class' => 'fixed-width-sm',
            ],
            'active' => [
                'title' => $this->l('Active'),
                'active' => 'status',
                'type' => 'bool',
                'align' => 'center',
                'class' => 'fixed-width-sm',
            ],
        ];
    }

    /**
     * Callback: Render color swatch
     */
    public function renderColor($value, $row)
    {
        return '<span style="display:inline-block;width:24px;height:24px;border-radius:4px;background:'
            . htmlspecialchars($value)
            . ';border:1px solid #ddd;" title="' . htmlspecialchars($value) . '"></span>';
    }

    /**
     * Callback: Render icon
     */
    public function renderIcon($value, $row)
    {
        return '<i class="' . htmlspecialchars($value) . '" style="font-size:18px;color:'
            . htmlspecialchars($row['color']) . '"></i>';
    }

    /**
     * Render add/edit form
     */
    public function renderForm()
    {
        $this->fields_form = [
            'legend' => [
                'title' => $this->l('Workflow Phase'),
                'icon' => 'icon-cog',
            ],
            'input' => [
                [
                    'type' => 'text',
                    'label' => $this->l('Name'),
                    'name' => 'name',
                    'lang' => true,
                    'required' => true,
                    'hint' => $this->l('Phase name displayed to admins and customers.'),
                ],
                [
                    'type' => 'textarea',
                    'label' => $this->l('Description'),
                    'name' => 'description',
                    'lang' => true,
                    'hint' => $this->l('Optional description of what this phase means.'),
                ],
                [
                    'type' => 'text',
                    'label' => $this->l('Position'),
                    'name' => 'position',
                    'class' => 'fixed-width-sm',
                    'hint' => $this->l('Display order of the phase in the timeline.'),
                ],
                [
                    'type' => 'color',
                    'label' => $this->l('Color'),
                    'name' => 'color',
                    'hint' => $this->l('Color used in timeline display.'),
                ],
                [
                    'type' => 'text',
                    'label' => $this->l('Icon'),
                    'name' => 'icon',
                    'hint' => $this->l('CSS icon class (e.g., icon-truck, icon-check). Uses PrestaShop icon font.'),
                    'desc' => $this->l('Common icons: icon-shopping-cart, icon-refresh, icon-check-circle, icon-archive, icon-truck, icon-home, icon-ban, icon-undo'),
                ],
                [
                    'type' => 'switch',
                    'label' => $this->l('Final Phase'),
                    'name' => 'is_final',
                    'is_bool' => true,
                    'hint' => $this->l('Mark as a terminal phase (e.g., Delivered, Cancelled).'),
                    'values' => [
                        ['id' => 'is_final_on', 'value' => 1, 'label' => $this->l('Yes')],
                        ['id' => 'is_final_off', 'value' => 0, 'label' => $this->l('No')],
                    ],
                ],
                [
                    'type' => 'switch',
                    'label' => $this->l('Error Phase'),
                    'name' => 'is_error',
                    'is_bool' => true,
                    'hint' => $this->l('Mark as an error/cancelled phase. Displayed with error styling.'),
                    'values' => [
                        ['id' => 'is_error_on', 'value' => 1, 'label' => $this->l('Yes')],
                        ['id' => 'is_error_off', 'value' => 0, 'label' => $this->l('No')],
                    ],
                ],
                [
                    'type' => 'switch',
                    'label' => $this->l('Active'),
                    'name' => 'active',
                    'is_bool' => true,
                    'values' => [
                        ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                        ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                    ],
                ],
            ],
            'submit' => [
                'title' => $this->l('Save'),
            ],
        ];

        return parent::renderForm();
    }

    /**
     * Set default position on add
     */
    public function processAdd()
    {
        if (!Tools::getValue('position')) {
            $_POST['position'] = OrderWorkflowPhase::getNextPosition();
        }

        return parent::processAdd();
    }

    /**
     * Handle position updates
     */
    public function renderList()
    {
        return OrderWorkflowHelper::renderQuickLinks('AdminOrderWorkflowPhases') . parent::renderList();
    }

    public function ajaxProcessUpdatePositions()
    {
        $way = (int) Tools::getValue('way');
        $idPhase = (int) Tools::getValue('id');
        $positions = Tools::getValue('order_workflow_phase');

        if (!is_array($positions)) {
            return;
        }

        foreach ($positions as $position => $value) {
            $pos = explode('_', $value);
            if (isset($pos[2])) {
                Db::getInstance()->execute(
                    'UPDATE `' . _DB_PREFIX_ . 'order_workflow_phase`
                     SET `position` = ' . (int) $position . '
                     WHERE `id_phase` = ' . (int) $pos[2]
                );
            }
        }
    }
}
