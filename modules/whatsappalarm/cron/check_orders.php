<?php
/**
 * WhatsApp Alarm — Cron Script
 *
 * Handles two scheduled tasks:
 *   1. Stale-order alerts  (L1 warning, L2 escalation)
 *   2. Periodic pending-orders summary
 *
 * Call via HTTP every 5 minutes:
 *   https://yourdomain.com/modules/whatsappalarm/cron/check_orders.php?secure_key=XXXX
 *
 * The secure_key is displayed in the module admin panel.
 * It equals: md5(_COOKIE_KEY_ . PS_SHOP_NAME)
 */

// ── Bootstrap PrestaShop ───────────────────────────────────────────────────
if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', dirname(__FILE__, 4) . '/adminstationa');
}

require_once dirname(__FILE__, 4) . '/config/config.inc.php';

// ── Security: verify the secure key ───────────────────────────────────────
$expectedKey = md5(_COOKIE_KEY_ . Configuration::get('PS_SHOP_NAME'));
$providedKey = isset($_GET['secure_key']) ? $_GET['secure_key'] : '';

if (!hash_equals($expectedKey, $providedKey)) {
    header('HTTP/1.1 403 Forbidden');
    exit('Access denied.');
}

// ── Load module classes ────────────────────────────────────────────────────
require_once dirname(__FILE__, 2) . '/classes/WhatsAppAlarmSender.php';
require_once dirname(__FILE__, 2) . '/whatsappalarm.php';

/** @var WhatsAppAlarm $module */
$module = Module::getInstanceByName('whatsappalarm');

if (!$module || !$module->active) {
    exit('Module not active.');
}

$sender = new WhatsAppAlarmSender();

if (!$sender->isConfigured()) {
    exit('Wasender API not configured (WASENDER_TOKEN / WASENDER_API_URL missing in whatsappnotifier settings).');
}

$phones = json_decode(Configuration::get(WhatsAppAlarm::CFG_TEAM_PHONES), true) ?: [];

if (empty($phones)) {
    exit('No team phones configured. Add phone numbers in the WhatsApp Alarm settings.');
}

// ── Run log (printed at end) ───────────────────────────────────────────────
$log = [];

// ══════════════════════════════════════════════════════════════════════════
// TASK 1 — Stale-order alerts (L1 + L2)
// ══════════════════════════════════════════════════════════════════════════

if ((int) Configuration::get(WhatsAppAlarm::CFG_ENABLED_STALE)) {

    $monitoredStates = json_decode(Configuration::get(WhatsAppAlarm::CFG_STALE_STATES), true) ?: [];
    $threshL1        = (int) Configuration::get(WhatsAppAlarm::CFG_THRESHOLD_L1); // default 20 min
    $threshL2        = (int) Configuration::get(WhatsAppAlarm::CFG_THRESHOLD_L2); // default 45 min

    if (!empty($monitoredStates) && $threshL1 > 0 && $threshL2 > $threshL1) {

        $stateList = implode(',', array_map('intval', $monitoredStates));

        // ── Level 2 — Escalation ─────────────────────────────────────────
        //
        // Finds orders that:
        //   - Are currently in a monitored state
        //   - Have had NO status change for >= L2 minutes (measured from the
        //     most-recent order_history row — i.e. the last status transition)
        //   - Have NOT already received a stale_l2 alert (LEFT JOIN IS NULL)
        //
        $sqlL2 = '
            SELECT
                o.id_order,
                o.reference                                                         AS order_reference,
                oh_latest.id_order_state,
                TIMESTAMPDIFF(MINUTE, oh_latest.date_add, NOW())                    AS minutes_waiting
            FROM `' . _DB_PREFIX_ . 'orders` o
            INNER JOIN (
                /* Most-recent history row per order */
                SELECT oh.id_order, oh.id_order_state, oh.date_add
                FROM `' . _DB_PREFIX_ . 'order_history` oh
                INNER JOIN (
                    SELECT id_order, MAX(id_order_history) AS max_id
                    FROM `' . _DB_PREFIX_ . 'order_history`
                    GROUP BY id_order
                ) latest
                    ON oh.id_order          = latest.id_order
                   AND oh.id_order_history  = latest.max_id
            ) oh_latest ON o.id_order = oh_latest.id_order
            /* Exclude orders already escalated */
            LEFT JOIN `' . _DB_PREFIX_ . 'whatsapp_alarm_alert` alrt_l2
                ON alrt_l2.id_order    = o.id_order
               AND alrt_l2.alert_type  = "stale_l2"
            WHERE o.current_state IN (' . $stateList . ')
              AND TIMESTAMPDIFF(MINUTE, oh_latest.date_add, NOW()) >= ' . (int) $threshL2 . '
              AND alrt_l2.id_alarm_alert IS NULL
            ORDER BY minutes_waiting DESC
        ';

        $staleL2 = Db::getInstance()->executeS($sqlL2);

        foreach ($staleL2 as $row) {
            $idOrder     = (int) $row['id_order'];
            $productName = $module->getFirstProductName($idOrder);
            $orderLink   = $module->buildOrderAdminLink($idOrder);

            $msg = $module->buildMessage(
                (string) Configuration::get(WhatsAppAlarm::CFG_MSG_STALE_L2),
                [
                    '{order_id}'        => $idOrder,
                    '{order_reference}' => $row['order_reference'],
                    '{product_name}'    => $productName,
                    '{minutes}'         => (int) $row['minutes_waiting'],
                    '{order_link}'      => $orderLink,
                    // unused in stale templates but prevent dangling placeholders
                    '{customer_name}'   => '',
                    '{order_total}'     => '',
                    '{currency}'        => '',
                    '{payment_method}'  => '',
                    '{count}'           => '',
                ]
            );

            $sender->sendToTeam($phones, $msg);

            // Record — INSERT IGNORE so double-firing cron is safe
            Db::getInstance()->execute(
                'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'whatsapp_alarm_alert`
                 (`id_order`, `alert_type`, `sent_at`, `phones_sent_to`, `message_preview`)
                 VALUES (
                     ' . $idOrder . ',
                     "stale_l2",
                     NOW(),
                     "' . pSQL(json_encode($phones)) . '",
                     "' . pSQL(mb_substr($msg, 0, 499)) . '"
                 )'
            );

            $log[] = '[L2 ESCALATION] Order #' . $idOrder . ' (' . $row['order_reference']
                   . ') — ' . (int) $row['minutes_waiting'] . ' min waiting';
        }

        // ── Level 1 — Warning ────────────────────────────────────────────
        //
        // Same logic as L2, but:
        //   - Time range: >= L1 AND < L2
        //   - Also excludes orders that have already received L1 OR L2 alert
        //     (once L2 is sent, L1 is no longer relevant)
        //
        $sqlL1 = '
            SELECT
                o.id_order,
                o.reference                                                         AS order_reference,
                oh_latest.id_order_state,
                TIMESTAMPDIFF(MINUTE, oh_latest.date_add, NOW())                    AS minutes_waiting
            FROM `' . _DB_PREFIX_ . 'orders` o
            INNER JOIN (
                SELECT oh.id_order, oh.id_order_state, oh.date_add
                FROM `' . _DB_PREFIX_ . 'order_history` oh
                INNER JOIN (
                    SELECT id_order, MAX(id_order_history) AS max_id
                    FROM `' . _DB_PREFIX_ . 'order_history`
                    GROUP BY id_order
                ) latest
                    ON oh.id_order          = latest.id_order
                   AND oh.id_order_history  = latest.max_id
            ) oh_latest ON o.id_order = oh_latest.id_order
            /* Exclude orders already warned at L1 */
            LEFT JOIN `' . _DB_PREFIX_ . 'whatsapp_alarm_alert` alrt_l1
                ON alrt_l1.id_order    = o.id_order
               AND alrt_l1.alert_type  = "stale_l1"
            /* Exclude orders already escalated to L2 */
            LEFT JOIN `' . _DB_PREFIX_ . 'whatsapp_alarm_alert` alrt_l2
                ON alrt_l2.id_order    = o.id_order
               AND alrt_l2.alert_type  = "stale_l2"
            WHERE o.current_state IN (' . $stateList . ')
              AND TIMESTAMPDIFF(MINUTE, oh_latest.date_add, NOW()) >= ' . (int) $threshL1 . '
              AND TIMESTAMPDIFF(MINUTE, oh_latest.date_add, NOW()) <  ' . (int) $threshL2 . '
              AND alrt_l1.id_alarm_alert IS NULL
              AND alrt_l2.id_alarm_alert IS NULL
            ORDER BY minutes_waiting DESC
        ';

        $staleL1 = Db::getInstance()->executeS($sqlL1);

        foreach ($staleL1 as $row) {
            $idOrder     = (int) $row['id_order'];
            $productName = $module->getFirstProductName($idOrder);
            $orderLink   = $module->buildOrderAdminLink($idOrder);

            $msg = $module->buildMessage(
                (string) Configuration::get(WhatsAppAlarm::CFG_MSG_STALE_L1),
                [
                    '{order_id}'        => $idOrder,
                    '{order_reference}' => $row['order_reference'],
                    '{product_name}'    => $productName,
                    '{minutes}'         => (int) $row['minutes_waiting'],
                    '{order_link}'      => $orderLink,
                    '{customer_name}'   => '',
                    '{order_total}'     => '',
                    '{currency}'        => '',
                    '{payment_method}'  => '',
                    '{count}'           => '',
                ]
            );

            $sender->sendToTeam($phones, $msg);

            Db::getInstance()->execute(
                'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'whatsapp_alarm_alert`
                 (`id_order`, `alert_type`, `sent_at`, `phones_sent_to`, `message_preview`)
                 VALUES (
                     ' . $idOrder . ',
                     "stale_l1",
                     NOW(),
                     "' . pSQL(json_encode($phones)) . '",
                     "' . pSQL(mb_substr($msg, 0, 499)) . '"
                 )'
            );

            $log[] = '[L1 WARNING] Order #' . $idOrder . ' (' . $row['order_reference']
                   . ') — ' . (int) $row['minutes_waiting'] . ' min waiting';
        }

    } // end stale states / thresholds check

} // end WAALARM_ENABLED_STALE

// ══════════════════════════════════════════════════════════════════════════
// TASK 2 — Periodic pending-orders summary
// ══════════════════════════════════════════════════════════════════════════

if ((int) Configuration::get(WhatsAppAlarm::CFG_ENABLED_SUMMARY)) {

    $summaryInterval = (int) Configuration::get(WhatsAppAlarm::CFG_SUMMARY_INTERVAL); // minutes

    // Check when the last summary was sent
    $lastSummaryRaw = Db::getInstance()->getValue(
        'SELECT MAX(`sent_at`)
         FROM `' . _DB_PREFIX_ . 'whatsapp_alarm_alert`
         WHERE `alert_type` = "summary"'
    );

    $shouldSend = true;

    if ($lastSummaryRaw) {
        $minutesSinceLast = (int) floor((time() - (int) strtotime($lastSummaryRaw)) / 60);
        $shouldSend = ($minutesSinceLast >= $summaryInterval);
    }

    if ($shouldSend) {

        $monitoredStates = json_decode(Configuration::get(WhatsAppAlarm::CFG_STALE_STATES), true) ?: [];
        $stateList       = !empty($monitoredStates)
            ? implode(',', array_map('intval', $monitoredStates))
            : '0'; // fallback — "state 0" never exists, so count = 0

        $count = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*)
             FROM `' . _DB_PREFIX_ . 'orders`
             WHERE `current_state` IN (' . $stateList . ')'
        );

        $msg = $module->buildMessage(
            (string) Configuration::get(WhatsAppAlarm::CFG_MSG_SUMMARY),
            [
                '{count}'           => $count,
                '{order_id}'        => '',
                '{order_reference}' => '',
                '{customer_name}'   => '',
                '{product_name}'    => '',
                '{order_total}'     => '',
                '{currency}'        => '',
                '{payment_method}'  => '',
                '{minutes}'         => '',
                '{order_link}'      => '',
            ]
        );

        $sender->sendToTeam($phones, $msg);

        // Summary rows use id_order = 0. Multiple rows allowed (no UNIQUE constraint
        // violation because we use regular INSERT, not INSERT IGNORE, and id_order=0
        // with different sent_at timestamps are distinct history records).
        Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'whatsapp_alarm_alert`
             (`id_order`, `alert_type`, `sent_at`, `phones_sent_to`, `message_preview`)
             VALUES (
                 0,
                 "summary",
                 NOW(),
                 "' . pSQL(json_encode($phones)) . '",
                 "' . pSQL(mb_substr($msg, 0, 499)) . '"
             )'
        );

        $log[] = '[SUMMARY] Sent — ' . $count . ' pending order(s)';
    }

} // end WAALARM_ENABLED_SUMMARY

// ── Output (useful when testing from browser or curl) ─────────────────────
header('Content-Type: text/plain; charset=utf-8');

if (empty($log)) {
    echo 'OK — nothing to send.' . PHP_EOL;
} else {
    echo 'OK — ' . count($log) . ' action(s) taken:' . PHP_EOL;
    foreach ($log as $line) {
        echo '  ' . $line . PHP_EOL;
    }
}
