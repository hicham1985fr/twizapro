<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowPhase.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowEmployeePhase.php';

class AdminOrderWorkflowPermissionsController extends ModuleAdminController
{
    private $_renderedContent = '';

    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        parent::__construct();
    }

    public function initContent()
    {
        parent::initContent();
        $idLang = (int) $this->context->language->id;

        // Save matrix form
        if (Tools::isSubmit('submitRolePermissions')) {
            $perms = Tools::getValue('role_perms', []);
            
            // Get all profiles and phases to know the full matrix
            $matrixData = OrderWorkflowEmployeePhase::getPermissionMatrix($idLang);
            
            foreach ($matrixData['profiles'] as $profile) {
                $profileId = (int) $profile['id_profile'];
                if ($profileId === 1) continue; // Skip SuperAdmin
                
                foreach ($matrixData['phases'] as $phase) {
                    $phaseId = (int) $phase['id_phase'];
                    $key = $profileId . '_' . $phaseId;
                    
                    if (isset($perms[$key])) {
                        // Checkbox checked: save permission
                        OrderWorkflowEmployeePhase::saveRolePermission($profileId, $phaseId, 1);
                    } else {
                        // Checkbox unchecked: remove permission
                        OrderWorkflowEmployeePhase::deleteRolePermission($profileId, $phaseId);
                    }
                }
            }
            $this->confirmations[] = $this->l('Role permissions saved successfully.');
        }

        $matrixData = OrderWorkflowEmployeePhase::getPermissionMatrix($idLang);
        $this->context->smarty->assign([
            'owp_profiles' => $matrixData['profiles'],
            'owp_phases' => $matrixData['phases'],
            'owp_matrix' => $matrixData['matrix'],
            'owp_states_per_phase' => $matrixData['states_per_phase'],
            'owp_enforce' => (int) Configuration::get('OWP_ENFORCE_PERMISSIONS'),
            'owp_link' => $this->context->link->getAdminLink('AdminOrderWorkflowPermissions'),
        ]);

        $tpl = _PS_MODULE_DIR_ . 'orderworkflowphases/views/templates/admin/permissions.tpl';
        $this->_renderedContent = $this->context->smarty->fetch($tpl);
        $this->context->smarty->assign('content', $this->_renderedContent);
    }

    public function renderView()
    {
        return OrderWorkflowHelper::renderQuickLinks('AdminOrderWorkflowPermissions') . $this->_renderedContent;
    }
}
