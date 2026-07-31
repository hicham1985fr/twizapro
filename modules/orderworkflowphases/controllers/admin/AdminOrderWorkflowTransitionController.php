<?php
/**
 * AdminOrderWorkflowTransition - AJAX endpoint for chevron-click transitions.
 *
 * Integration flow:
 * ┌──────────────────────────────────────────────────────────────────┐
 * │  JS click  →  POST /AdminOrderWorkflowTransition                │
 * │                │                                                 │
 * │     ┌──────────┴──────────┐                                      │
 * │     │  1. CSRF check      │                                      │
 * │     │  2. Employee auth   │                                      │
 * │     │  3. Role permission │                                      │
 * │     │  4. Sequential rule │                                      │
 * │     │  5. Resolve state   │                                      │
 * │     └──────────┬──────────┘                                      │
 * │                │                                                 │
 * │     OrderHistory::changeIdOrderState()  ← native PS method       │
 * │                │                                                 │
 * │     ┌──────────┴──────────────────────────────────────┐          │
 * │     │  PS fires ALL hooks automatically:              │          │
 * │     │  • actionOrderStatusUpdate    → OWP enforcement │          │
 * │     │  • actionOrderStatusPostUpdate → OWP logging    │          │
 * │     │  • actionOrderStatusUpdate    → WhatsApp module │          │
 * │     │  • actionOrderStatusUpdate    → Email module    │          │
 * │     │  • (any other registered module)                │          │
 * │     └─────────────────────────────────────────────────┘          │
 * │                │                                                 │
 * │     JSON response → JS reloads page                              │
 * └──────────────────────────────────────────────────────────────────┘
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowPhase.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowPhaseMapping.php';
require_once _PS_MODULE_DIR_ . 'orderworkflowphases/classes/OrderWorkflowEmployeePhase.php';

class AdminOrderWorkflowTransitionController extends ModuleAdminController
{
    /** @var bool Disable default rendering — this is a pure AJAX endpoint */
    public $ajax = true;

    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();
    }

    /**
     * Entry point: called by the JS confirm button.
     * Expects POST with JSON body: {id_order, id_phase_from, id_phase_to}
     */
    public function ajaxProcessTransition()
    {
        // ── 0. Read input ──
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);

        if (!$data || !isset($data['id_order'], $data['id_phase_from'], $data['id_phase_to'])) {
            $this->jsonError('Missing parameters.', 400);
            return;
        }

        $idOrder   = (int) $data['id_order'];
        $phaseFrom = (int) $data['id_phase_from'];
        $phaseTo   = (int) $data['id_phase_to'];

        // ── 1. CSRF validation ──
        // PrestaShop admin controllers include a token in every admin link.
        // The JS sends the request to an admin URL that already contains the token.
        // ModuleAdminController validates it automatically before reaching this method.
        // If the token is invalid, PS returns a 403 before we get here.

        // ── 2. Employee authentication ──
        if (!isset($this->context->employee) || !$this->context->employee->id) {
            $this->jsonError('Session expired. Please reconnect.', 401);
            return;
        }

        $idEmployee = (int) $this->context->employee->id;
        $idProfile  = (int) $this->context->employee->id_profile;
        $isSuperAdmin = ($idProfile === 1);

        // ── 3. Order existence ──
        $order = new Order($idOrder);
        if (!Validate::isLoadedObject($order)) {
            $this->jsonError('Order not found.', 404);
            return;
        }

        // ── 4. Resolve current phase from order's actual state ──
        $currentOrderState = (int) $order->current_state;
        $actualCurrentPhase = (int) Db::getInstance()->getValue(
            "SELECT id_phase FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping`
             WHERE id_order_state = " . $currentOrderState
        );

        // Verify the "from" phase matches reality (stale page guard)
        if ($actualCurrentPhase && $phaseFrom && $actualCurrentPhase !== $phaseFrom) {
            $this->jsonError(
                'The order phase has changed since the page was loaded. Please refresh.',
                409
            );
            return;
        }

        // ── 5. Sequential rule: target must be exactly position + 1 ──
        $currentPosition = (int) Db::getInstance()->getValue(
            "SELECT position FROM `" . _DB_PREFIX_ . "order_workflow_phase` WHERE id_phase = " . $actualCurrentPhase
        );
        $targetPosition = (int) Db::getInstance()->getValue(
            "SELECT position FROM `" . _DB_PREFIX_ . "order_workflow_phase` WHERE id_phase = " . $phaseTo . " AND active = 1"
        );

        if (!$targetPosition) {
            $this->jsonError('Target phase not found or inactive.', 422);
            return;
        }

        if ($targetPosition !== $currentPosition + 1) {
            $this->jsonError(
                sprintf(
                    'Sequential transition only. Current position: %d, target: %d (expected: %d).',
                    $currentPosition, $targetPosition, $currentPosition + 1
                ),
                403
            );
            return;
        }

        // ── 6. Role permission check (skip for SuperAdmin) ──
        if (!$isSuperAdmin && Configuration::get('OWP_ENFORCE_PERMISSIONS')) {
            $hasPermission = (int) Db::getInstance()->getValue(
                "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "order_workflow_role_phase`
                 WHERE id_profile = " . $idProfile . "
                 AND id_phase = " . $phaseTo . "
                 AND can_change_state = 1"
            );

            if (!$hasPermission) {
                $idLang = (int) $this->context->language->id;
                $phaseName = Db::getInstance()->getValue(
                    "SELECT name FROM `" . _DB_PREFIX_ . "order_workflow_phase_lang`
                     WHERE id_phase = " . $phaseTo . " AND id_lang = " . $idLang
                );
                $this->jsonError(
                    sprintf('Your role does not have permission to access phase "%s".', $phaseName ?: '#' . $phaseTo),
                    403
                );
                return;
            }
        }

        // ── 7. Resolve target order_state_id ──
        // Priority: role='start' state in target phase, then first mapped state.
        $targetStateId = (int) Db::getInstance()->getValue(
            "SELECT id_order_state FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping`
             WHERE id_phase = " . $phaseTo . " AND role = 'start'"
        );

        if (!$targetStateId) {
            // Fallback: pick the first mapped state in this phase
            $targetStateId = (int) Db::getInstance()->getValue(
                "SELECT id_order_state FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping`
                 WHERE id_phase = " . $phaseTo . "
                 ORDER BY id_order_state ASC"
            );
        }

        if (!$targetStateId) {
            $this->jsonError('No status mapped for target phase. Configure the mapping.', 422);
            return;
        }

        // Prevent no-op: already in this state
        if ($targetStateId === $currentOrderState) {
            $this->jsonError('The order is already in this status.', 409);
            return;
        }

        // ── 8. Execute state change via native PrestaShop method ──
        // This single call triggers the ENTIRE PrestaShop hook chain:
        //   actionOrderStatusUpdate    → enforcement, WhatsApp, stock, emails
        //   actionOrderStatusPostUpdate → OWP audit logging
        //   actionObjectOrderUpdate     → any listener
        // We do NOT need to call any OWP engine method directly.
        try {
            $history = new OrderHistory();
            $history->id_order = $idOrder;
            $history->id_employee = $idEmployee;
            $history->changeIdOrderState($targetStateId, $order, true);

            // If PS's hook chain threw (our enforcement hook for example), we won't reach here.
            // Add the history entry to DB.
            $history->addWithemail(true);

            // Log success
            PrestaShopLogger::addLog(
                sprintf(
                    'OWP Transition: Order #%d moved to state %d (phase #%d → #%d) by employee #%d',
                    $idOrder, $targetStateId, $phaseFrom, $phaseTo, $idEmployee
                ),
                1, null, 'Order', $idOrder
            );

            $this->jsonSuccess('Transition completed successfully.');

        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                sprintf('OWP Transition ERROR: Order #%d — %s', $idOrder, $e->getMessage()),
                3, null, 'Order', $idOrder
            );
            $this->jsonError('Error during transition: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Default AJAX dispatch: route to ajaxProcessTransition
     */
    public function initContent()
    {
        // If accessed via AJAX POST with action=transition
        if (Tools::isSubmit('ajax') || $this->ajax) {
            $this->ajaxProcessTransition();
            return;
        }
        parent::initContent();
    }

    // ── JSON helpers ──

    private function jsonSuccess($message)
    {
        header('Content-Type: application/json; charset=utf-8');
        die(json_encode([
            'success' => true,
            'message' => $message,
        ]));
    }

    private function jsonError($message, $httpCode = 400)
    {
        // Note: PS admin AJAX doesn't reliably pass HTTP status codes through,
        // so we always return 200 with success:false for the JS to parse.
        header('Content-Type: application/json; charset=utf-8');
        die(json_encode([
            'success' => false,
            'message' => $message,
            'code'    => $httpCode,
        ]));
    }
}
