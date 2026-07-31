<?php
/**
 * OrderStatusEnforcementSubscriber
 * Intercepts order status update requests BEFORE the CQRS handler processes them.
 * This is the ONLY reliable way to block status changes in PrestaShop 8.x
 * because Hook::exec() swallows exceptions in production mode.
 *
 * v2.1.0 – Context-aware warning messages per role and scenario
 */

namespace OrderWorkflowPhases\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Db;
use Configuration;
use Context;
use Tools;

class OrderStatusEnforcementSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => ['onKernelController', 100],
        ];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();

        // Only intercept POST requests to the order status update route
        $routeName = $request->attributes->get('_route');

        if ($routeName !== 'admin_orders_update_status' || $request->getMethod() !== 'POST') {
            return;
        }

        // Check if enforcement is enabled
        $enforcePermissions = (int) Configuration::get('OWP_ENFORCE_PERMISSIONS');
        $enforceWorkflow = (int) Configuration::get('OWP_ENFORCE_WORKFLOW');

        if (!$enforcePermissions && !$enforceWorkflow) {
            return;
        }

        // Get order ID from route
        $orderId = (int) $request->attributes->get('orderId');
        if (!$orderId) {
            return;
        }

        // Get new status from form data
        $formData = $request->request->all();
        $newStateId = 0;

        // PS 8.x sends form data as update_order_status[new_order_status_id]
        if (isset($formData['update_order_status']['new_order_status_id'])) {
            $newStateId = (int) $formData['update_order_status']['new_order_status_id'];
        }

        if (!$newStateId) {
            return;
        }

        // Get employee info
        $context = Context::getContext();
        if (!isset($context->employee) || !$context->employee->id) {
            return;
        }

        $idEmployee = (int) $context->employee->id;
        $idProfile = (int) Db::getInstance()->getValue(
            "SELECT id_profile FROM `" . _DB_PREFIX_ . "employee` WHERE id_employee = " . (int) $idEmployee
        );
        $idLang = (int) $context->language->id;

        // SuperAdmin always allowed
        if ($idProfile === 1) {
            return;
        }

        // ---- Gather context info ----
        $profileName = (string) Db::getInstance()->getValue(
            "SELECT name FROM `" . _DB_PREFIX_ . "profile_lang`
             WHERE id_profile = " . (int) $idProfile . " AND id_lang = " . (int) $idLang
        ) ?: ('Role #' . $idProfile);

        $employeeName = trim($context->employee->firstname . ' ' . $context->employee->lastname);

        // Current order state
        $oldStateId = (int) Db::getInstance()->getValue(
            "SELECT current_state FROM `" . _DB_PREFIX_ . "orders` WHERE id_order = " . (int) $orderId
        );

        $oldStateName = (string) Db::getInstance()->getValue(
            "SELECT name FROM `" . _DB_PREFIX_ . "order_state_lang`
             WHERE id_order_state = " . (int) $oldStateId . " AND id_lang = " . (int) $idLang
        ) ?: ('État #' . $oldStateId);

        $newStateName = (string) Db::getInstance()->getValue(
            "SELECT name FROM `" . _DB_PREFIX_ . "order_state_lang`
             WHERE id_order_state = " . (int) $newStateId . " AND id_lang = " . (int) $idLang
        ) ?: ('État #' . $newStateId);

        // Phase info
        $currentPhaseId = (int) Db::getInstance()->getValue(
            "SELECT id_phase FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping`
             WHERE id_order_state = " . (int) $oldStateId
        );
        $targetPhaseId = (int) Db::getInstance()->getValue(
            "SELECT id_phase FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping`
             WHERE id_order_state = " . (int) $newStateId
        );

        $currentPhaseName = '';
        $currentPhasePosition = 0;
        $targetPhaseName = '';
        $targetPhasePosition = 0;

        if ($currentPhaseId) {
            $currentPhaseRow = Db::getInstance()->getRow(
                "SELECT pl.name, p.position FROM `" . _DB_PREFIX_ . "order_workflow_phase` p
                 JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON p.id_phase = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
                 WHERE p.id_phase = " . (int) $currentPhaseId
            );
            if ($currentPhaseRow) {
                $currentPhaseName = $currentPhaseRow['name'];
                $currentPhasePosition = (int) $currentPhaseRow['position'];
            }
        }

        if ($targetPhaseId) {
            $targetPhaseRow = Db::getInstance()->getRow(
                "SELECT pl.name, p.position FROM `" . _DB_PREFIX_ . "order_workflow_phase` p
                 JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON p.id_phase = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
                 WHERE p.id_phase = " . (int) $targetPhaseId
            );
            if ($targetPhaseRow) {
                $targetPhaseName = $targetPhaseRow['name'];
                $targetPhasePosition = (int) $targetPhaseRow['position'];
            }
        }

        // Check if current state is terminal
        $isCurrentTerminal = false;
        if ($currentPhaseId) {
            $isCurrentTerminal = (bool) Db::getInstance()->getValue(
                "SELECT is_terminal FROM `" . _DB_PREFIX_ . "order_workflow_phase_mapping`
                 WHERE id_order_state = " . (int) $oldStateId
            );
        }

        // Get allowed phases for this role
        $allowedPhases = Db::getInstance()->executeS(
            "SELECT rp.id_phase, pl.name
             FROM `" . _DB_PREFIX_ . "order_workflow_role_phase` rp
             JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON rp.id_phase = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
             WHERE rp.id_profile = " . (int) $idProfile . " AND rp.can_change_state = 1
             ORDER BY rp.id_phase"
        );
        $allowedPhaseNames = $allowedPhases ? array_column($allowedPhases, 'name') : [];
        $allowedPhaseIds = $allowedPhases ? array_column($allowedPhases, 'id_phase') : [];

        $blocked = false;
        $reason = '';

        // ================================================================
        // CHECK 1: Terminal state – order is already in a final state
        // ================================================================
        if ($isCurrentTerminal) {
            $blocked = true;
            $reason = sprintf(
                '⛔ Commande #%d — Cette commande est dans un état final « %s » (phase : %s). '
                . 'Aucun changement de statut n\'est autorisé sur une commande terminée.',
                $orderId,
                $oldStateName,
                $currentPhaseName ?: 'N/A'
            );
        }

        // ================================================================
        // CHECK 2: Permission check – role allowed for target phase?
        // ================================================================
        if (!$blocked && $enforcePermissions && $targetPhaseId) {
            $tableExists = Db::getInstance()->executeS(
                "SHOW TABLES LIKE '" . _DB_PREFIX_ . "order_workflow_role_phase'"
            );

            if ($tableExists) {
                $hasPermission = (int) Db::getInstance()->getValue(
                    "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "order_workflow_role_phase`
                     WHERE id_profile = " . (int) $idProfile . "
                     AND id_phase = " . (int) $targetPhaseId . "
                     AND can_change_state = 1"
                );

                if (!$hasPermission) {
                    $blocked = true;

                    $allowedList = !empty($allowedPhaseNames)
                        ? implode(', ', array_map(function ($n) { return '« ' . $n . ' »'; }, $allowedPhaseNames))
                        : 'aucune';

                    $reason = sprintf(
                        '🔒 Accès refusé — %s (%s), vous n\'avez pas la permission de modifier les statuts dans la phase « %s ». '
                        . 'Votre rôle « %s » est autorisé uniquement sur : %s. '
                        . 'Changement demandé : « %s » → « %s ».',
                        $employeeName,
                        $profileName,
                        $targetPhaseName ?: ('Phase #' . $targetPhaseId),
                        $profileName,
                        $allowedList,
                        $oldStateName,
                        $newStateName
                    );
                }
            }
        }

        // ================================================================
        // CHECK 3: Workflow transition – is the phase transition allowed?
        // ================================================================
        if (!$blocked && $enforceWorkflow && $currentPhaseId && $targetPhaseId && $currentPhaseId != $targetPhaseId) {
            $totalRules = (int) Db::getInstance()->getValue(
                "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "order_workflow_transition_rule`"
            );

            if ($totalRules > 0) {
                $transitionAllowed = (int) Db::getInstance()->getValue(
                    "SELECT COUNT(*) FROM `" . _DB_PREFIX_ . "order_workflow_transition_rule`
                     WHERE id_phase_from = " . (int) $currentPhaseId . "
                     AND id_phase_to = " . (int) $targetPhaseId . "
                     AND active = 1"
                );

                if (!$transitionAllowed) {
                    $blocked = true;

                    // Determine the type of violation
                    if ($targetPhasePosition < $currentPhasePosition) {
                        // --- Backward transition (regression) ---
                        $reason = sprintf(
                            '⏪ Retour en arrière interdit — Commande #%d : vous essayez de revenir de la phase « %s » (étape %d) '
                            . 'vers « %s » (étape %d). Le workflow ne permet pas de revenir en arrière. '
                            . 'Changement demandé : « %s » → « %s ».',
                            $orderId,
                            $currentPhaseName,
                            $currentPhasePosition,
                            $targetPhaseName,
                            $targetPhasePosition,
                            $oldStateName,
                            $newStateName
                        );
                    } elseif ($targetPhasePosition > $currentPhasePosition + 1) {
                        // --- Skipping phases ---
                        // Find the expected next phase
                        $nextPhase = Db::getInstance()->getRow(
                            "SELECT pl.name, p.position FROM `" . _DB_PREFIX_ . "order_workflow_transition_rule` tr
                             JOIN `" . _DB_PREFIX_ . "order_workflow_phase` p ON tr.id_phase_to = p.id_phase
                             JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON p.id_phase = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
                             WHERE tr.id_phase_from = " . (int) $currentPhaseId . " AND tr.active = 1
                             ORDER BY p.position ASC LIMIT 1"
                        );
                        $expectedPhaseName = $nextPhase ? $nextPhase['name'] : '?';

                        $reason = sprintf(
                            '⏩ Saut de phase interdit — Commande #%d : vous essayez de passer directement de « %s » (étape %d) '
                            . 'à « %s » (étape %d), en sautant des étapes intermédiaires. '
                            . 'La prochaine phase autorisée est « %s ». '
                            . 'Changement demandé : « %s » → « %s ».',
                            $orderId,
                            $currentPhaseName,
                            $currentPhasePosition,
                            $targetPhaseName,
                            $targetPhasePosition,
                            $expectedPhaseName,
                            $oldStateName,
                            $newStateName
                        );
                    } else {
                        // --- Generic disallowed transition (same position level or adjacent but no rule) ---
                        // Find which transitions ARE allowed from the current phase
                        $allowedTransitions = Db::getInstance()->executeS(
                            "SELECT pl.name FROM `" . _DB_PREFIX_ . "order_workflow_transition_rule` tr
                             JOIN `" . _DB_PREFIX_ . "order_workflow_phase_lang` pl ON tr.id_phase_to = pl.id_phase AND pl.id_lang = " . (int) $idLang . "
                             WHERE tr.id_phase_from = " . (int) $currentPhaseId . " AND tr.active = 1"
                        );
                        $allowedTransList = $allowedTransitions
                            ? implode(', ', array_map(function ($r) { return '« ' . $r['name'] . ' »'; }, $allowedTransitions))
                            : 'aucune';

                        $reason = sprintf(
                            '🚫 Transition non autorisée — Commande #%d : le passage de la phase « %s » vers « %s » n\'est pas permis. '
                            . 'Depuis « %s », les transitions possibles sont : %s. '
                            . 'Changement demandé : « %s » → « %s ».',
                            $orderId,
                            $currentPhaseName,
                            $targetPhaseName,
                            $currentPhaseName,
                            $allowedTransList,
                            $oldStateName,
                            $newStateName
                        );
                    }
                }
            }
        }

        // ================================================================
        // CHECK 4: State not mapped to any phase
        // ================================================================
        if (!$blocked && !$targetPhaseId && $newStateId) {
            // The target state is not in any phase – warn but allow SuperAdmin only logic is above
            // For non-admins with enforcement, block unmapped states
            if ($enforceWorkflow || $enforcePermissions) {
                $blocked = true;
                $reason = sprintf(
                    '⚠️ Statut non reconnu — Commande #%d : le statut « %s » n\'est associé à aucune phase du workflow. '
                    . 'Contactez l\'administrateur pour configurer ce statut.',
                    $orderId,
                    $newStateName
                );
            }
        }

        // ================================================================
        // BLOCK: redirect with flash message
        // ================================================================
        if ($blocked) {
            // Log the block
            \PrestaShopLogger::addLog(
                'OWP BLOCKED (EventSubscriber): Order #' . $orderId
                . ' | Employee: ' . $employeeName . ' (' . $profileName . ')'
                . ' | ' . strip_tags($reason),
                2, null, 'Order', $orderId
            );

            // Add flash error message
            $session = $request->getSession();
            if ($session) {
                $flashBag = $session->getFlashBag();
                $flashBag->add('error', $reason);
            }

            // Redirect back to order page (prevents the status change entirely)
            $adminUrl = $context->link->getAdminLink('AdminOrders', true, [
                'route' => 'admin_orders_view',
                'orderId' => $orderId,
            ]);

            $event->setController(function () use ($adminUrl) {
                return new RedirectResponse($adminUrl);
            });
        }
    }
}
