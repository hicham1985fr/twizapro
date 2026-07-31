<?php
/**
 * WhatsApp Alarm — Admin Configuration Controller
 *
 * Displays the module settings page and handles form submission.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminWhatsAppAlarmController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();
        $this->meta_title = $this->l('WhatsApp Alarm Settings');
    }

    // ── Render ────────────────────────────────────────────────────────────

    public function initContent(): void
    {
        // Build the cron URL to display in the UI
        $secureKey  = (string) Configuration::get(WhatsAppAlarm::CFG_SECURE_KEY);
        $shopDomain = Tools::getShopDomainSsl(true);
        $adminDir   = defined('_PS_ADMIN_DIR_') ? basename(_PS_ADMIN_DIR_) : 'adminstationa';
        $cronUrl    = $shopDomain . '/modules/whatsappalarm/cron/check_orders.php?secure_key=' . urlencode($secureKey);

        // Build all-order-states list for checkbox selection
        $orderStates = OrderState::getOrderStates((int) $this->context->language->id);

        // Available template variables for the help block
        $templateVars = [
            '{order_id}',
            '{order_reference}',
            '{customer_name}',
            '{product_name}',
            '{order_total}',
            '{currency}',
            '{payment_method}',
            '{order_link}',
            '{minutes}',
            '{count}',
        ];

        $this->context->smarty->assign([
            'form_action'    => $this->context->link->getAdminLink('AdminWhatsAppAlarm'),
            'token'          => Tools::getAdminTokenLite('AdminWhatsAppAlarm'),
            'cron_url'       => $cronUrl,
            'admin_dir'      => $adminDir,
            'cfg'            => $this->getAllConfig(),
            'order_states'   => $orderStates,
            'template_vars'  => $templateVars,
            'wasender_ok'    => $this->wasenderConfigured(),
            'alarm_errors'   => $this->errors,
            'alarm_confirms' => $this->confirmations,
        ]);

        // Fetch template BEFORE parent::initContent() so $this->content is
        // already set when the parent assigns it to the Smarty layout.
        $this->content = $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'whatsappalarm/views/templates/admin/configure.tpl'
        );

        parent::initContent();
    }

    // ── Form handling ─────────────────────────────────────────────────────

    public function postProcess(): void
    {
        if (!Tools::isSubmit('submitAlarmConfig')) {
            return;
        }

        // CSRF guard
        if (Tools::getValue('token') !== Tools::getAdminTokenLite('AdminWhatsAppAlarm')) {
            $this->errors[] = $this->l('Security token mismatch. Please refresh and try again.');
            return;
        }

        // ── Team phones: one per line, sanitise ──────────────────────────
        $rawPhones = Tools::getValue('team_phones', '');
        $phones    = array_values(array_filter(
            array_map('trim', explode("\n", str_replace("\r", '', $rawPhones)))
        ));

        // ── Monitored order states ────────────────────────────────────────
        $stateIds = array_map('intval', (array) Tools::getValue('stale_states', []));

        // ── Thresholds (enforce L1 < L2) ─────────────────────────────────
        $l1 = max(1, (int) Tools::getValue('threshold_l1', 20));
        $l2 = (int) Tools::getValue('threshold_l2', 45);
        if ($l2 <= $l1) {
            $l2 = $l1 + 1;
        }

        // ── Persist ───────────────────────────────────────────────────────
        Configuration::updateValue(WhatsAppAlarm::CFG_API_URL,
            rtrim(trim(Tools::getValue('api_url', 'https://api.wasender.com/api/v1/send')), '/'));
        Configuration::updateValue(WhatsAppAlarm::CFG_API_TOKEN,
            trim(Tools::getValue('api_token', '')));
        Configuration::updateValue(WhatsAppAlarm::CFG_ENABLED_NEW_ORDER,
            (int)(bool) Tools::getValue('enabled_new_order'));
        Configuration::updateValue(WhatsAppAlarm::CFG_ENABLED_STALE,
            (int)(bool) Tools::getValue('enabled_stale'));
        Configuration::updateValue(WhatsAppAlarm::CFG_ENABLED_SUMMARY,
            (int)(bool) Tools::getValue('enabled_summary'));
        Configuration::updateValue(WhatsAppAlarm::CFG_TEAM_PHONES,
            json_encode($phones));
        Configuration::updateValue(WhatsAppAlarm::CFG_STALE_STATES,
            json_encode($stateIds));
        Configuration::updateValue(WhatsAppAlarm::CFG_THRESHOLD_L1, $l1);
        Configuration::updateValue(WhatsAppAlarm::CFG_THRESHOLD_L2, $l2);
        Configuration::updateValue(WhatsAppAlarm::CFG_SUMMARY_INTERVAL,
            max(5, (int) Tools::getValue('summary_interval', 30)));
        Configuration::updateValue(WhatsAppAlarm::CFG_MSG_NEW_ORDER,
            Tools::getValue('msg_new_order'));
        Configuration::updateValue(WhatsAppAlarm::CFG_MSG_STALE_L1,
            Tools::getValue('msg_stale_l1'));
        Configuration::updateValue(WhatsAppAlarm::CFG_MSG_STALE_L2,
            Tools::getValue('msg_stale_l2'));
        Configuration::updateValue(WhatsAppAlarm::CFG_MSG_SUMMARY,
            Tools::getValue('msg_summary'));

        $this->confirmations[] = $this->l('Settings saved successfully.');
    }

    // ── Private helpers ───────────────────────────────────────────────────

    /** Return all config values formatted for the template */
    private function getAllConfig(): array
    {
        $phones = json_decode(Configuration::get(WhatsAppAlarm::CFG_TEAM_PHONES), true) ?: [];

        return [
            'api_url'           => Configuration::get(WhatsAppAlarm::CFG_API_URL),
            'api_token'         => Configuration::get(WhatsAppAlarm::CFG_API_TOKEN),
            'enabled_new_order' => (bool) Configuration::get(WhatsAppAlarm::CFG_ENABLED_NEW_ORDER),
            'enabled_stale'     => (bool) Configuration::get(WhatsAppAlarm::CFG_ENABLED_STALE),
            'enabled_summary'   => (bool) Configuration::get(WhatsAppAlarm::CFG_ENABLED_SUMMARY),
            'team_phones'       => implode("\n", $phones),
            'stale_states'      => json_decode(Configuration::get(WhatsAppAlarm::CFG_STALE_STATES), true) ?: [],
            'threshold_l1'      => (int) Configuration::get(WhatsAppAlarm::CFG_THRESHOLD_L1),
            'threshold_l2'      => (int) Configuration::get(WhatsAppAlarm::CFG_THRESHOLD_L2),
            'summary_interval'  => (int) Configuration::get(WhatsAppAlarm::CFG_SUMMARY_INTERVAL),
            'msg_new_order'     => Configuration::get(WhatsAppAlarm::CFG_MSG_NEW_ORDER),
            'msg_stale_l1'      => Configuration::get(WhatsAppAlarm::CFG_MSG_STALE_L1),
            'msg_stale_l2'      => Configuration::get(WhatsAppAlarm::CFG_MSG_STALE_L2),
            'msg_summary'       => Configuration::get(WhatsAppAlarm::CFG_MSG_SUMMARY),
        ];
    }

    /** Check whether the alarm module's own API credentials are present */
    private function wasenderConfigured(): bool
    {
        $token  = (string) Configuration::get(WhatsAppAlarm::CFG_API_TOKEN);
        $apiUrl = (string) Configuration::get(WhatsAppAlarm::CFG_API_URL);
        return !empty($token) && !empty($apiUrl);
    }
}
