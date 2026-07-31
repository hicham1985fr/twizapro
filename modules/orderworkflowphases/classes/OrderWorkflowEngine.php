<?php
/**
 * OrderWorkflowEngine v2.0.0
 *
 * Core engine for:
 * - Phase start/end/terminal validation
 * - Automatic phase transitions
 * - Employee permission checks
 * - Lifecycle tracking
 * - Audit logging
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderWorkflowEngine
{
    private $idOrder;
    private $idEmployee;
    private $isSuperAdmin;
    private $lastResult = [];

    public function __construct($idOrder, $idEmployee = 0)
    {
        $this->idOrder = (int) $idOrder;
        $this->idEmployee = (int) $idEmployee;
        $this->isSuperAdmin = $this->checkSuperAdmin($idEmployee);
    }

    private function checkSuperAdmin($idEmployee)
    {
        if (!$idEmployee) {
            return true;
        }
        $profileId = (int) Db::getInstance()->getValue(
            'SELECT `id_profile` FROM `' . _DB_PREFIX_ . 'employee` WHERE `id_employee` = ' . (int) $idEmployee
        );
        return $profileId === 1;
    }

    public function getLastResult()
    {
        return $this->lastResult;
    }

    /**
     * Main entry point. Called on every order status change.
     *
     * @param int $newStateId  Target PrestaShop order state
     * @param int $oldStateId  Previous order state
     * @return array ['allowed'=>bool, 'reason'=>string, 'action'=>string]
     */
    public function processStatusChange($newStateId, $oldStateId = 0)
    {
        $newStateId = (int) $newStateId;
        $oldStateId = (int) $oldStateId;

        $this->lastResult = [
            'allowed' => true,
            'reason' => '',
            'action' => 'none',
            'id_phase_from' => 0,
            'id_phase_to' => 0,
        ];

        $currentPhaseId = OrderWorkflowLog::getCurrentPhase($this->idOrder);
        $this->lastResult['id_phase_from'] = $currentPhaseId ? (int) $currentPhaseId : 0;

        // 1) Check if order is terminated
        if ($currentPhaseId && $this->isOrderTerminated()) {
            $this->lastResult['allowed'] = false;
            $this->lastResult['reason'] = 'Order lifecycle is terminated. No further transitions allowed.';
            $this->lastResult['action'] = 'blocked_terminal';
            $this->logAction('denied', $currentPhaseId, 0, $oldStateId, $newStateId, 'Blocked: lifecycle terminated');
            return $this->lastResult;
        }

        // 2) Employee permission check
        if (Configuration::get('OWP_ENFORCE_PERMISSIONS') && !$this->isSuperAdmin && $this->idEmployee) {
            $permCheck = $this->checkEmployeePermission($currentPhaseId, $newStateId);
            if (!$permCheck['allowed']) {
                $this->lastResult['allowed'] = false;
                $this->lastResult['reason'] = $permCheck['reason'];
                $this->lastResult['action'] = 'blocked_permission';
                $this->logAction('denied', $currentPhaseId, 0, $oldStateId, $newStateId, 'Permission denied: ' . $permCheck['reason']);
                return $this->lastResult;
            }
        }

        // 3) Resolve mapping for the new state
        $mapping = $this->getStateMappingDetails($newStateId);
        if (!$mapping) {
            $this->lastResult['action'] = 'unmapped_state';
            return $this->lastResult;
        }

        $targetPhaseId = (int) $mapping['id_phase'];
        $role = $mapping['role'] ?: 'normal';
        $isTerminal = (int) $mapping['is_terminal'];
        $nextPhaseId = $mapping['next_phase_id'] ? (int) $mapping['next_phase_id'] : 0;

        $this->lastResult['id_phase_to'] = $targetPhaseId;

        // 4) Validate transition
        if (Configuration::get('OWP_ENFORCE_WORKFLOW')) {
            $v = $this->validateTransition($currentPhaseId, $targetPhaseId, $newStateId, $role);
            if (!$v['allowed']) {
                $this->lastResult['allowed'] = false;
                $this->lastResult['reason'] = $v['reason'];
                $this->lastResult['action'] = 'blocked_validation';
                $this->logAction('denied', $currentPhaseId, $targetPhaseId, $oldStateId, $newStateId, 'Validation: ' . $v['reason']);
                return $this->lastResult;
            }
        }

        // 5) Apply lifecycle logic
        switch ($role) {
            case 'start':
                $this->handlePhaseStart($targetPhaseId, $newStateId, $oldStateId, $currentPhaseId);
                $this->lastResult['action'] = 'phase_start';
                break;

            case 'end':
                if ($isTerminal) {
                    $this->handlePhaseTerminal($targetPhaseId, $newStateId, $oldStateId, $currentPhaseId);
                    $this->lastResult['action'] = 'phase_terminal';
                } elseif ($nextPhaseId) {
                    $this->handlePhaseEndWithTransition($currentPhaseId ?: $targetPhaseId, $targetPhaseId, $nextPhaseId, $newStateId, $oldStateId);
                    $this->lastResult['action'] = 'phase_transition';
                    $this->lastResult['id_phase_to'] = $nextPhaseId;
                } else {
                    $this->handlePhaseEndStop($targetPhaseId, $newStateId, $oldStateId, $currentPhaseId);
                    $this->lastResult['action'] = 'phase_end_stop';
                }
                break;

            default:
                $this->handleNormalState($targetPhaseId, $newStateId, $oldStateId, $currentPhaseId);
                $this->lastResult['action'] = 'normal';
                break;
        }

        return $this->lastResult;
    }

    // =========================================================================
    // VALIDATION
    // =========================================================================

    private function validateTransition($currentPhaseId, $targetPhaseId, $newStateId, $role)
    {
        if (!$currentPhaseId) {
            if ($role === 'start' || $role === 'normal') {
                return ['allowed' => true, 'reason' => ''];
            }
            return ['allowed' => false, 'reason' => 'No active phase. Only start states can initiate workflow.'];
        }

        if ($targetPhaseId == $currentPhaseId) {
            return ['allowed' => true, 'reason' => ''];
        }

        if (Configuration::get('OWP_ENABLE_VALIDATION')) {
            if (!OrderWorkflowHelper::isTransitionAllowed($currentPhaseId, $targetPhaseId)) {
                return [
                    'allowed' => false,
                    'reason' => sprintf('Transition from phase %d to %d is not allowed.', $currentPhaseId, $targetPhaseId),
                ];
            }
        }

        return ['allowed' => true, 'reason' => ''];
    }

    // =========================================================================
    // LIFECYCLE HANDLERS
    // =========================================================================

    private function handlePhaseStart($phaseId, $newStateId, $oldStateId, $prevPhaseId)
    {
        if ($prevPhaseId && $prevPhaseId != $phaseId) {
            $this->updateLifecycle($prevPhaseId, 'completed', 0, $oldStateId);
        }
        $this->updateLifecycle($phaseId, 'active', $newStateId, 0);
        $this->logAction('start', $prevPhaseId, $phaseId, $oldStateId, $newStateId, null);
    }

    private function handlePhaseEndWithTransition($currentPhaseId, $endPhaseId, $nextPhaseId, $newStateId, $oldStateId)
    {
        $this->updateLifecycle($currentPhaseId, 'completed', 0, $newStateId);
        $this->logAction('end', $currentPhaseId, $endPhaseId, $oldStateId, $newStateId, null);

        $this->updateLifecycle($nextPhaseId, 'active', $newStateId, 0);
        $this->logAction('transition', $endPhaseId, $nextPhaseId, $oldStateId, $newStateId, 'Auto-transition from end state');
    }

    private function handlePhaseTerminal($phaseId, $newStateId, $oldStateId, $currentPhaseId)
    {
        $effective = $currentPhaseId ?: $phaseId;
        $this->updateLifecycle($effective, 'terminated', 0, $newStateId);
        $this->logAction('terminal', $currentPhaseId, $phaseId, $oldStateId, $newStateId, 'Lifecycle terminated');
    }

    private function handlePhaseEndStop($phaseId, $newStateId, $oldStateId, $currentPhaseId)
    {
        $effective = $currentPhaseId ?: $phaseId;
        $this->updateLifecycle($effective, 'completed', 0, $newStateId);
        $this->logAction('end', $currentPhaseId, $phaseId, $oldStateId, $newStateId, 'Phase ended - awaiting manual action');
    }

    private function handleNormalState($phaseId, $newStateId, $oldStateId, $currentPhaseId)
    {
        if ($currentPhaseId != $phaseId) {
            if ($currentPhaseId) {
                $this->updateLifecycle($currentPhaseId, 'completed', 0, $oldStateId);
            }
            $this->updateLifecycle($phaseId, 'active', $newStateId, 0);
        }
        $this->logAction('transition', $currentPhaseId, $phaseId, $oldStateId, $newStateId, null);
    }

    // =========================================================================
    // EMPLOYEE PERMISSIONS
    // =========================================================================

    private function checkEmployeePermission($currentPhaseId, $newStateId)
    {
        if (!$this->idEmployee || $this->isSuperAdmin) {
            return ['allowed' => true, 'reason' => ''];
        }

        // Get employee's profile/role
        $idProfile = OrderWorkflowEmployeePhase::getEmployeeProfile($this->idEmployee);
        if ((int) $idProfile === 1) {
            return ['allowed' => true, 'reason' => '']; // SuperAdmin
        }

        // Find which phase the target state belongs to
        $targetPhaseId = OrderWorkflowPhaseMapping::getPhaseByOrderStatus($newStateId);
        if (!$targetPhaseId) {
            return ['allowed' => true, 'reason' => '']; // Unmapped state: allow
        }

        // Check if this role can change states in the target phase
        if (!OrderWorkflowEmployeePhase::canRoleChangePhase($idProfile, $targetPhaseId)) {
            return [
                'allowed' => false,
                'reason' => sprintf(
                    'Role #%d does not have permission to change states in phase #%d.',
                    $idProfile, $targetPhaseId
                ),
            ];
        }

        return ['allowed' => true, 'reason' => ''];
    }

    public static function canEmployeeViewOrder($idEmployee, $idOrder)
    {
        if (!Configuration::get('OWP_ENFORCE_PERMISSIONS')) {
            return true;
        }
        $idProfile = OrderWorkflowEmployeePhase::getEmployeeProfile($idEmployee);
        if ((int) $idProfile === 1) {
            return true; // SuperAdmin
        }
        // In role-based system, all roles can view all orders
        // Permission only restricts state changes
        return true;
    }

    // =========================================================================
    // LIFECYCLE TABLE HELPERS
    // =========================================================================

    public function isOrderTerminated()
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_workflow_order_lifecycle`
             WHERE `id_order` = ' . (int) $this->idOrder . ' AND `phase_status` = \'terminated\''
        ) > 0;
    }

    private function updateLifecycle($idPhase, $status, $startState = 0, $endState = 0)
    {
        $existing = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'order_workflow_order_lifecycle`
             WHERE `id_order` = ' . (int) $this->idOrder . ' AND `id_phase` = ' . (int) $idPhase
        );

        $now = date('Y-m-d H:i:s');
        if ($existing) {
            $sets = ['`phase_status` = \'' . pSQL($status) . '\'', '`date_upd` = \'' . pSQL($now) . '\''];
            if ($startState) {
                $sets[] = '`id_state_start` = ' . (int) $startState;
                $sets[] = '`started_at` = \'' . pSQL($now) . '\'';
            }
            if ($endState) {
                $sets[] = '`id_state_end` = ' . (int) $endState;
                $sets[] = '`ended_at` = \'' . pSQL($now) . '\'';
            }
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'order_workflow_order_lifecycle` SET ' . implode(', ', $sets) .
                ' WHERE `id_lifecycle` = ' . (int) $existing['id_lifecycle']
            );
        } else {
            Db::getInstance()->insert('order_workflow_order_lifecycle', [
                'id_order' => (int) $this->idOrder,
                'id_phase' => (int) $idPhase,
                'phase_status' => pSQL($status),
                'started_at' => ($status === 'active') ? $now : null,
                'ended_at' => in_array($status, ['completed', 'terminated']) ? $now : null,
                'id_state_start' => (int) $startState,
                'id_state_end' => (int) $endState,
                'date_add' => $now,
                'date_upd' => $now,
            ]);
        }
    }

    // =========================================================================
    // LOGGING
    // =========================================================================

    private function logAction($actionType, $phaseFrom, $phaseTo, $stateFrom, $stateTo, $note = null)
    {
        if ($actionType === 'denied' && !Configuration::get('OWP_LOG_DENIED')) {
            return;
        }

        $log = new OrderWorkflowLog();
        $log->id_order = $this->idOrder;
        $log->id_phase = $phaseTo ? (int) $phaseTo : 0;
        $log->id_phase_from = $phaseFrom ? (int) $phaseFrom : 0;
        $log->id_order_state = (int) $stateTo;
        $log->id_employee = $this->idEmployee;
        $log->note = $note;
        $log->action_type = $actionType;
        $log->id_state_from = (int) $stateFrom;
        $log->id_state_to = (int) $stateTo;
        $log->date_add = date('Y-m-d H:i:s');
        $log->save();
    }

    // =========================================================================
    // STATE MAPPING LOOKUP
    // =========================================================================

    private function getStateMappingDetails($idOrderState)
    {
        return Db::getInstance()->getRow(
            'SELECT m.*, p.position, p.is_final, p.is_error
             FROM `' . _DB_PREFIX_ . 'order_workflow_phase_mapping` m
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase` p ON m.id_phase = p.id_phase
             WHERE m.id_order_state = ' . (int) $idOrderState
        );
    }

    // =========================================================================
    // STATIC DATA RETRIEVAL
    // =========================================================================

    public static function getOrderLifecycle($idOrder)
    {
        $idLang = (int) Context::getContext()->language->id ?: (int) Configuration::get('PS_LANG_DEFAULT');
        return Db::getInstance()->executeS(
            'SELECT lc.*, pl.name AS phase_name, p.color, p.icon, p.position, p.is_final, p.is_error
             FROM `' . _DB_PREFIX_ . 'order_workflow_order_lifecycle` lc
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase` p ON lc.id_phase = p.id_phase
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pl ON lc.id_phase = pl.id_phase AND pl.id_lang = ' . (int) $idLang . '
             WHERE lc.id_order = ' . (int) $idOrder . ' ORDER BY p.position ASC'
        );
    }

    public static function getAuditLog($idOrder)
    {
        $idLang = (int) Context::getContext()->language->id ?: (int) Configuration::get('PS_LANG_DEFAULT');

        // Read from PrestaShop native order_history for complete status change log
        $nativeHistory = Db::getInstance()->executeS(
            'SELECT oh.id_order_history, oh.id_order, oh.id_order_state, oh.id_employee,
                    oh.date_add,
                    osl.name AS state_to_name,
                    CONCAT(e.firstname, \' \', e.lastname) AS employee_name,
                    ep.name AS employee_profile
             FROM `' . _DB_PREFIX_ . 'order_history` oh
             LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` osl
                ON oh.id_order_state = osl.id_order_state AND osl.id_lang = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON oh.id_employee = e.id_employee
             LEFT JOIN `' . _DB_PREFIX_ . 'profile_lang` ep ON e.id_profile = ep.id_profile AND ep.id_lang = ' . (int) $idLang . '
             WHERE oh.id_order = ' . (int) $idOrder . '
             ORDER BY oh.date_add DESC, oh.id_order_history DESC'
        );

        if (!$nativeHistory) {
            return [];
        }

        // Build log with from→to state info
        $result = [];
        $count = count($nativeHistory);
        for ($i = 0; $i < $count; $i++) {
            $row = $nativeHistory[$i];
            // The "previous" state is the next row (since sorted DESC)
            $prevStateName = ($i + 1 < $count) ? $nativeHistory[$i + 1]['state_to_name'] : null;
            $prevStateId = ($i + 1 < $count) ? (int) $nativeHistory[$i + 1]['id_order_state'] : 0;

            $result[] = [
                'date_add' => $row['date_add'],
                'employee_name' => $row['employee_name'],
                'employee_profile' => $row['employee_profile'],
                'id_state_from' => $prevStateId,
                'state_from_name' => $prevStateName,
                'id_state_to' => (int) $row['id_order_state'],
                'state_to_name' => $row['state_to_name'],
                'action_type' => 'transition',
                'note' => null,
            ];
        }

        return $result;
    }

    public static function buildProgressBar($idOrder, $idLang)
    {
        // Get all active non-error phases sorted by position
        $phases = Db::getInstance()->executeS(
            'SELECT p.id_phase, pl.name, p.color, p.icon, p.position, p.is_final, p.is_error
             FROM `' . _DB_PREFIX_ . 'order_workflow_phase` p
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pl ON p.id_phase = pl.id_phase AND pl.id_lang = ' . (int) $idLang . '
             WHERE p.active = 1 AND p.is_error = 0 ORDER BY p.position ASC'
        );

        if (!$phases) {
            return ['steps' => [], 'is_terminated' => false, 'error_phase' => null, 'current_phase_id' => 0];
        }

        // Get order's current state
        $currentOrderState = (int) Db::getInstance()->getValue(
            'SELECT current_state FROM `' . _DB_PREFIX_ . 'orders` WHERE id_order = ' . (int) $idOrder
        );

        // Find which phase the current state maps to
        $currentMapping = Db::getInstance()->getRow(
            'SELECT m.id_phase, m.role, m.is_terminal
             FROM `' . _DB_PREFIX_ . 'order_workflow_phase_mapping` m
             WHERE m.id_order_state = ' . (int) $currentOrderState
        );

        $currentPhaseId = $currentMapping ? (int) $currentMapping['id_phase'] : 0;
        $isTerminated = $currentMapping ? (int) $currentMapping['is_terminal'] : false;

        // Get current phase's position
        $currentPosition = 0;
        if ($currentPhaseId) {
            foreach ($phases as $phase) {
                if ((int) $phase['id_phase'] === $currentPhaseId) {
                    $currentPosition = (int) $phase['position'];
                    break;
                }
            }
        }

        // If no mapping found, try to find from order history
        if (!$currentPhaseId) {
            $lastMappedState = Db::getInstance()->getRow(
                'SELECT m.id_phase, p.position
                 FROM `' . _DB_PREFIX_ . 'order_history` oh
                 INNER JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_mapping` m ON oh.id_order_state = m.id_order_state
                 INNER JOIN `' . _DB_PREFIX_ . 'order_workflow_phase` p ON m.id_phase = p.id_phase
                 WHERE oh.id_order = ' . (int) $idOrder . '
                 ORDER BY oh.date_add DESC, oh.id_order_history DESC'
            );
            if ($lastMappedState) {
                $currentPhaseId = (int) $lastMappedState['id_phase'];
                $currentPosition = (int) $lastMappedState['position'];
            }
        }

        // Check for error phase
        $errorPhase = null;
        if ($currentPhaseId) {
            $err = Db::getInstance()->getRow(
                'SELECT p.id_phase, pl.name, p.color, p.icon FROM `' . _DB_PREFIX_ . 'order_workflow_phase` p
                 LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pl ON p.id_phase = pl.id_phase AND pl.id_lang = ' . (int) $idLang . '
                 WHERE p.id_phase = ' . (int) $currentPhaseId . ' AND p.is_error = 1'
            );
            if ($err) {
                $errorPhase = $err;
            }
        }

        // Build steps: phases before current = completed, current = current, after = pending
        $steps = [];
        foreach ($phases as $phase) {
            $pid = (int) $phase['id_phase'];
            $pos = (int) $phase['position'];

            $status = 'pending';
            if ($currentPosition > 0) {
                if ($pos < $currentPosition) {
                    $status = 'completed';
                } elseif ($pos == $currentPosition) {
                    $status = 'current';
                }
            }

            if ($isTerminated && $pid == $currentPhaseId) {
                $status = 'terminated';
            }

            $steps[] = [
                'id_phase' => $pid,
                'name' => $phase['name'],
                'color' => $phase['color'],
                'icon' => $phase['icon'],
                'position' => $pos,
                'is_final' => $phase['is_final'],
                'status' => $status,
                'started_at' => null,
                'ended_at' => null,
            ];
        }

        return [
            'steps' => $steps,
            'is_terminated' => $isTerminated,
            'error_phase' => $errorPhase,
            'current_phase_id' => $currentPhaseId,
        ];
    }
}
