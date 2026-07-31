<?php
/**
 * OrderWorkflowEmployeePhase v2.0.0
 * Role-based (Profile) permissions: each PrestaShop profile/role is assigned phases.
 * Employees with that role can only change order states belonging to their assigned phases.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderWorkflowEmployeePhase extends ObjectModel
{
    public $id_profile;
    public $id_phase;
    public $can_change_state;
    public $date_add;
    public $date_upd;

    public static $definition = [
        'table' => 'order_workflow_role_phase',
        'primary' => 'id_role_phase',
        'fields' => [
            'id_profile'       => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'id_phase'         => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt', 'required' => true],
            'can_change_state' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'date_add'         => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd'         => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];

    /**
     * Get permission for a specific profile on a specific phase
     */
    public static function getRolePermission($idProfile, $idPhase)
    {
        return Db::getInstance()->getRow(
            "SELECT * FROM `" . _DB_PREFIX_ . "order_workflow_role_phase`
             WHERE `id_profile` = " . (int) $idProfile . " AND `id_phase` = " . (int) $idPhase
        );
    }

    /**
     * Get permission for an employee (via their profile)
     */
    public static function getPermissionByEmployee($idEmployee, $idPhase)
    {
        $idProfile = self::getEmployeeProfile($idEmployee);
        if (!$idProfile) {
            return false;
        }
        return self::getRolePermission($idProfile, $idPhase);
    }

    /**
     * Get employee's profile id
     */
    public static function getEmployeeProfile($idEmployee)
    {
        return (int) Db::getInstance()->getValue(
            "SELECT `id_profile` FROM `" . _DB_PREFIX_ . "employee`
             WHERE `id_employee` = " . (int) $idEmployee
        );
    }

    /**
     * Save role-phase permission
     */
    public static function saveRolePermission($idProfile, $idPhase, $canChangeState = 1)
    {
        $existing = self::getRolePermission($idProfile, $idPhase);
        $now = date('Y-m-d H:i:s');
        if ($existing) {
            return Db::getInstance()->update('order_workflow_role_phase', [
                'can_change_state' => (int) $canChangeState,
                'date_upd' => $now,
            ], "id_role_phase = " . (int) $existing['id_role_phase']);
        }
        return Db::getInstance()->insert('order_workflow_role_phase', [
            'id_profile' => (int) $idProfile,
            'id_phase' => (int) $idPhase,
            'can_change_state' => (int) $canChangeState,
            'date_add' => $now,
            'date_upd' => $now,
        ]);
    }

    /**
     * Delete role-phase permission
     */
    public static function deleteRolePermission($idProfile, $idPhase)
    {
        return Db::getInstance()->execute(
            "DELETE FROM `" . _DB_PREFIX_ . "order_workflow_role_phase`
             WHERE `id_profile` = " . (int) $idProfile . " AND `id_phase` = " . (int) $idPhase
        );
    }

    /**
     * Get all phases assigned to a profile
     */
    public static function getPhasesByProfile($idProfile)
    {
        return Db::getInstance()->executeS(
            "SELECT rp.*, pl.name AS phase_name, p.color, p.icon
             FROM `" . _DB_PREFIX_ . "order_workflow_role_phase` rp
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_phase` p ON rp.id_phase = p.id_phase
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON rp.id_phase = pl.id_phase
                AND pl.id_lang = " . (int) Configuration::get('PS_LANG_DEFAULT') . "
             WHERE rp.id_profile = " . (int) $idProfile . "
             AND rp.can_change_state = 1"
        );
    }

    /**
     * Check if an employee (via profile) can change states in a given phase
     */
    public static function canRoleChangePhase($idProfile, $idPhase)
    {
        if ((int) $idProfile === 1) {
            return true; // SuperAdmin always allowed
        }
        $perm = self::getRolePermission($idProfile, $idPhase);
        return $perm && (int) $perm['can_change_state'] === 1;
    }

    /**
     * Get all allowed order state IDs for an employee (via their profile's assigned phases)
     */
    public static function getAllowedStatesByEmployee($idEmployee)
    {
        $idProfile = self::getEmployeeProfile($idEmployee);
        if ((int) $idProfile === 1) {
            return null; // SuperAdmin: all states allowed
        }
        return Db::getInstance()->executeS(
            "SELECT DISTINCT m.id_order_state
             FROM `" . _DB_PREFIX_ . "order_workflow_role_phase` rp
             INNER JOIN `" . _DB_PREFIX_ . "order_workflow_phase_mapping` m ON rp.id_phase = m.id_phase
             WHERE rp.id_profile = " . (int) $idProfile . "
             AND rp.can_change_state = 1"
        );
    }

    /**
     * Build permission matrix: roles × phases
     */
    public static function getPermissionMatrix($idLang = 0)
    {
        if (!$idLang) {
            $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        }

        // Get all profiles/roles (except SuperAdmin which always has full access)
        $profiles = Db::getInstance()->executeS(
            "SELECT p.id_profile, pl.name
             FROM `" . _DB_PREFIX_ . "profile` p
             LEFT JOIN `" . _DB_PREFIX_ . "profile_lang` pl ON p.id_profile = pl.id_profile AND pl.id_lang = " . (int) $idLang . "
             ORDER BY p.id_profile ASC"
        );

        // Get all active phases
        $phases = Db::getInstance()->executeS(
            "SELECT p.id_phase, pl.name, p.color, p.icon, p.position
             FROM `" . _DB_PREFIX_ . "order_workflow_phase` p
             LEFT JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON p.id_phase = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
             WHERE p.active = 1 ORDER BY p.position ASC"
        );

        // Get all role-phase permissions
        $allPerms = Db::getInstance()->executeS(
            "SELECT * FROM `" . _DB_PREFIX_ . "order_workflow_role_phase`"
        );
        $matrix = [];
        if ($allPerms) {
            foreach ($allPerms as $p) {
                $matrix[$p['id_profile'] . '_' . $p['id_phase']] = $p;
            }
        }

        // Get mapped states per phase (to show in tooltip)
        $statesPerPhase = [];
        $mappings = Db::getInstance()->executeS(
            "SELECT m.id_phase, m.id_order_state, osl.name AS state_name
             FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping` m
             LEFT JOIN `" . _DB_PREFIX_ . "order_state_lang` osl ON m.id_order_state = osl.id_order_state AND osl.id_lang = " . (int) $idLang . "
             ORDER BY m.id_phase ASC"
        );
        if ($mappings) {
            foreach ($mappings as $m) {
                $statesPerPhase[(int) $m['id_phase']][] = $m['state_name'];
            }
        }

        return [
            'profiles' => $profiles,
            'phases' => $phases,
            'matrix' => $matrix,
            'states_per_phase' => $statesPerPhase,
        ];
    }
}
