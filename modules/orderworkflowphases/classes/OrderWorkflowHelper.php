<?php
/**
 * OrderWorkflowHelper - Utility functions for the workflow system
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class OrderWorkflowHelper
{
    /**
     * Build timeline data structure for rendering
     *
     * @param array    $phases         All active phases
     * @param array    $logs           Order's workflow logs
     * @param int|null $currentPhaseId Current phase ID
     *
     * @return array
     */
    public static function buildTimeline($phases, $logs, $currentPhaseId)
    {
        $timeline = [];
        $completedPhases = [];
        $logsByPhase = [];

        // Index logs by phase
        foreach ($logs as $log) {
            $logsByPhase[$log['id_phase']][] = $log;
            $completedPhases[$log['id_phase']] = true;
        }

        foreach ($phases as $phase) {
            $phaseId = (int) $phase['id_phase'];
            $status = 'pending';

            if ($phaseId == $currentPhaseId) {
                $status = 'current';
            } elseif (isset($completedPhases[$phaseId])) {
                // If this phase was visited and is before current, it's completed
                $status = 'completed';
                // Unless it's the current one, already handled above
            }

            // Check if it's an error/final phase
            if ($status === 'current' && !empty($phase['is_error'])) {
                $status = 'error';
            }

            $phaseLogs = isset($logsByPhase[$phaseId]) ? $logsByPhase[$phaseId] : [];
            $enteredAt = !empty($phaseLogs) ? $phaseLogs[0]['date_add'] : null;

            // Calculate duration in phase
            $duration = null;
            if ($enteredAt) {
                $exitedAt = null;
                // Find the next log after this phase
                foreach ($logs as $i => $log) {
                    if ((int) $log['id_phase'] === $phaseId) {
                        // Find next different phase log
                        for ($j = $i + 1; $j < count($logs); $j++) {
                            if ((int) $logs[$j]['id_phase'] !== $phaseId) {
                                $exitedAt = $logs[$j]['date_add'];
                                break;
                            }
                        }
                        break;
                    }
                }

                if ($exitedAt) {
                    $duration = self::formatDuration(
                        strtotime($exitedAt) - strtotime($enteredAt)
                    );
                } elseif ($status === 'current') {
                    $duration = self::formatDuration(
                        time() - strtotime($enteredAt)
                    );
                }
            }

            $timeline[] = [
                'id_phase' => $phaseId,
                'name' => $phase['name'],
                'description' => isset($phase['description']) ? $phase['description'] : '',
                'color' => $phase['color'],
                'icon' => $phase['icon'],
                'position' => $phase['position'],
                'is_final' => !empty($phase['is_final']),
                'is_error' => !empty($phase['is_error']),
                'status' => $status,
                'entered_at' => $enteredAt,
                'duration' => $duration,
                'logs' => $phaseLogs,
                'employee' => !empty($phaseLogs) ? $phaseLogs[0]['employee_name'] : null,
            ];
        }

        return $timeline;
    }

    /**
     * Format a duration in seconds to human-readable string
     *
     * @param int $seconds
     *
     * @return string
     */
    public static function formatDuration($seconds)
    {
        if ($seconds < 60) {
            return $seconds . 's';
        } elseif ($seconds < 3600) {
            return round($seconds / 60) . 'm';
        } elseif ($seconds < 86400) {
            $hours = floor($seconds / 3600);
            $mins = round(($seconds % 3600) / 60);
            return $hours . 'h ' . $mins . 'm';
        } else {
            $days = floor($seconds / 86400);
            $hours = round(($seconds % 86400) / 3600);
            return $days . 'd ' . $hours . 'h';
        }
    }

    /**
     * Check if a phase transition is allowed
     *
     * @param int $fromPhaseId
     * @param int $toPhaseId
     *
     * @return bool
     */
    public static function isTransitionAllowed($fromPhaseId, $toPhaseId)
    {
        // Check if there are ANY rules defined
        $rulesCount = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_workflow_transition_rule`
             WHERE `active` = 1'
        );

        // If no rules defined, allow all transitions
        if ($rulesCount === 0) {
            return true;
        }

        // Check if this specific transition is allowed
        $allowed = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_workflow_transition_rule`
             WHERE `id_phase_from` = ' . (int) $fromPhaseId . '
             AND `id_phase_to` = ' . (int) $toPhaseId . '
             AND `active` = 1'
        );

        return $allowed > 0;
    }

    /**
     * Get allowed next phases from a given phase
     *
     * @param int $fromPhaseId
     * @param int $idLang
     *
     * @return array
     */
    public static function getNextAllowedPhases($fromPhaseId, $idLang)
    {
        // Check if rules exist
        $rulesCount = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_workflow_transition_rule`
             WHERE `active` = 1'
        );

        if ($rulesCount === 0) {
            // Return all phases except current
            return Db::getInstance()->executeS(
                'SELECT p.*, pl.name, pl.description
                 FROM `' . _DB_PREFIX_ . 'order_workflow_phase` p
                 LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pl
                    ON p.id_phase = pl.id_phase AND pl.id_lang = ' . (int) $idLang . '
                 WHERE p.active = 1 AND p.id_phase != ' . (int) $fromPhaseId . '
                 ORDER BY p.position ASC'
            );
        }

        return Db::getInstance()->executeS(
            'SELECT p.*, pl.name, pl.description
             FROM `' . _DB_PREFIX_ . 'order_workflow_transition_rule` r
             INNER JOIN `' . _DB_PREFIX_ . 'order_workflow_phase` p ON r.id_phase_to = p.id_phase
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pl
                ON p.id_phase = pl.id_phase AND pl.id_lang = ' . (int) $idLang . '
             WHERE r.id_phase_from = ' . (int) $fromPhaseId . '
             AND r.active = 1 AND p.active = 1
             ORDER BY p.position ASC'
        );
    }

    /**
     * Get all transition rules
     *
     * @return array
     */
    public static function getAllTransitionRules()
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');

        return Db::getInstance()->executeS(
            'SELECT r.*, pfl.name AS from_name, ptl.name AS to_name
             FROM `' . _DB_PREFIX_ . 'order_workflow_transition_rule` r
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pfl
                ON r.id_phase_from = pfl.id_phase AND pfl.id_lang = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` ptl
                ON r.id_phase_to = ptl.id_phase AND ptl.id_lang = ' . (int) $idLang . '
             ORDER BY r.id_phase_from ASC, r.id_phase_to ASC'
        );
    }

    /**
     * Save a transition rule
     *
     * @param int $fromPhaseId
     * @param int $toPhaseId
     *
     * @return bool
     */
    public static function saveTransitionRule($fromPhaseId, $toPhaseId)
    {
        return Db::getInstance()->insert('order_workflow_transition_rule', [
            'id_phase_from' => (int) $fromPhaseId,
            'id_phase_to' => (int) $toPhaseId,
            'active' => 1,
        ], false, true, Db::INSERT_IGNORE);
    }

    /**
     * Delete a transition rule
     *
     * @param int $idRule
     *
     * @return bool
     */
    public static function deleteTransitionRule($idRule)
    {
        return Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'order_workflow_transition_rule`
             WHERE `id_rule` = ' . (int) $idRule
        );
    }

    /**
     * Get recent activity for dashboard
     *
     * @param int $limit
     *
     * @return array
     */
    public static function getRecentActivity($limit = 20)
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');

        return Db::getInstance()->executeS(
            'SELECT l.*, pl.name AS phase_name, p.color, p.icon,
                    pfl.name AS phase_from_name,
                    CONCAT(e.firstname, \' \', e.lastname) AS employee_name,
                    o.reference AS order_reference
             FROM `' . _DB_PREFIX_ . 'order_workflow_log` l
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase` p ON l.id_phase = p.id_phase
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pl
                ON l.id_phase = pl.id_phase AND pl.id_lang = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'order_workflow_phase_lang` pfl
                ON l.id_phase_from = pfl.id_phase AND pfl.id_lang = ' . (int) $idLang . '
             LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON l.id_employee = e.id_employee
             LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON l.id_order = o.id_order
             ORDER BY l.date_add DESC
             LIMIT ' . (int) $limit
        );
    }

    /**
     * Render Quick Links navigation bar for admin controllers
     *
     * @param string $activeController Current controller class name
     * @return string HTML
     */
    public static function renderQuickLinks($activeController = '')
    {
        $link = Context::getContext()->link;

        $items = [
            [
                'controller' => 'AdminOrderWorkflowDashboard',
                'label' => 'Dashboard',
                'icon' => 'icon-dashboard',
            ],
            [
                'controller' => 'AdminOrderWorkflowPhases',
                'label' => 'Phases',
                'icon' => 'icon-list',
            ],
            [
                'controller' => 'AdminOrderWorkflowMappings',
                'label' => 'Status Mappings',
                'icon' => 'icon-exchange',
            ],
            [
                'controller' => 'AdminOrderWorkflowPermissions',
                'label' => 'Permissions',
                'icon' => 'icon-lock',
            ],
            [
                'controller' => 'AdminOrderWorkflowLogs',
                'label' => 'Audit Logs',
                'icon' => 'icon-file-text',
            ],
        ];

        $html = '<div class="panel owp-quicklinks" style="margin-bottom:15px;padding:12px 15px;background:#f8f9fa;border-left:4px solid #2c3e50;">';
        $html .= '<div style="display:flex;align-items:center;flex-wrap:wrap;gap:8px;">';
        $html .= '<span style="font-weight:600;color:#2c3e50;margin-right:8px;"><i class="icon-th-large"></i> Workflow:</span>';

        foreach ($items as $item) {
            $url = $link->getAdminLink($item['controller']);
            $isActive = ($activeController === $item['controller']);
            $btnClass = $isActive ? 'btn btn-primary' : 'btn btn-default';
            $style = $isActive
                ? 'font-weight:600;box-shadow:0 2px 4px rgba(0,0,0,0.15);'
                : 'border-color:#ccc;';

            $html .= '<a href="' . htmlspecialchars($url) . '" class="' . $btnClass . ' btn-sm" style="' . $style . '">';
            $html .= '<i class="' . htmlspecialchars($item['icon']) . '"></i> ';
            $html .= htmlspecialchars($item['label']);
            $html .= '</a>';
        }

        $html .= '</div></div>';

        return $html;
    }
}
