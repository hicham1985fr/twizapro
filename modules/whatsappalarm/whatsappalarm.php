<?php
/**
 * WhatsApp Alarm — Confirmation Team Alert System
 *
 * Companion module to whatsappnotifier.
 * Sends WhatsApp alerts to staff/team phone numbers (NOT customers) when:
 *   1. A new order is placed (instant hook-based alert)
 *   2. An order has been sitting in a pending state too long (cron-based)
 *   3. A periodic summary of pending orders count (cron-based)
 *
 * @author  Ali Bouhtak
 * @version 1.0.0
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/WhatsAppAlarmSender.php';

class WhatsAppAlarm extends Module
{
    // ── Configuration key constants ───────────────────────────────────────
    const CFG_API_URL            = 'WAALARM_API_URL';
    const CFG_API_TOKEN          = 'WAALARM_API_TOKEN';
    const CFG_ENABLED_NEW_ORDER  = 'WAALARM_ENABLED_NEW_ORDER';
    const CFG_ENABLED_STALE      = 'WAALARM_ENABLED_STALE';
    const CFG_ENABLED_SUMMARY    = 'WAALARM_ENABLED_SUMMARY';
    const CFG_TEAM_PHONES        = 'WAALARM_TEAM_PHONES';       // JSON array
    const CFG_STALE_STATES       = 'WAALARM_STALE_STATES';      // JSON array of id_order_state ints
    const CFG_THRESHOLD_L1       = 'WAALARM_THRESHOLD_L1';      // minutes
    const CFG_THRESHOLD_L2       = 'WAALARM_THRESHOLD_L2';      // minutes
    const CFG_SUMMARY_INTERVAL   = 'WAALARM_SUMMARY_INTERVAL';  // minutes
    const CFG_SECURE_KEY         = 'WAALARM_SECURE_KEY';
    const CFG_MSG_NEW_ORDER      = 'WAALARM_MSG_NEW_ORDER';
    const CFG_MSG_STALE_L1       = 'WAALARM_MSG_STALE_L1';
    const CFG_MSG_STALE_L2       = 'WAALARM_MSG_STALE_L2';
    const CFG_MSG_SUMMARY        = 'WAALARM_MSG_SUMMARY';

    public function __construct()
    {
        $this->name    = 'whatsappalarm';
        $this->tab     = 'administration';
        $this->version = '1.0.0';
        $this->author  = 'Ali Bouhtak';
        $this->need_instance   = 0;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName    = $this->l('Alarm System - Whatsapp');
        $this->description    = $this->l('Instant and stale-order WhatsApp alerts for the order confirmation team.');
        $this->confirmUninstall = $this->l('This will remove all alarm configuration. Continue?');
    }

    // ── Lifecycle ─────────────────────────────────────────────────────────

    public function install(): bool
    {
        return parent::install()
            && $this->installDatabase()
            && $this->installTab()
            && $this->registerHook('actionValidateOrder')
            && $this->setDefaults();
    }

    public function uninstall(): bool
    {
        $this->uninstallTab();
        $this->dropDatabase();
        $this->deleteAllConfig();
        return parent::uninstall();
    }

    // ── Installation helpers ──────────────────────────────────────────────

    private function installDatabase(): bool
    {
        $sql = file_get_contents(__DIR__ . '/sql/install.sql');
        $sql = str_replace('{prefix}', _DB_PREFIX_, $sql);
        return (bool) Db::getInstance()->execute($sql);
    }

    private function dropDatabase(): bool
    {
        return (bool) Db::getInstance()->execute(
            'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'whatsapp_alarm_alert`'
        );
    }

    private function installTab(): bool
    {
        $tab = new Tab();
        $tab->active     = 1;
        $tab->class_name = 'AdminWhatsAppAlarm';
        $tab->module     = $this->name;
        $tab->id_parent  = (int) Tab::getIdFromClassName('AdminParentOrders');

        foreach (Language::getLanguages(false) as $lang) {
            $tab->name[$lang['id_lang']] = 'WhatsApp Alarm';
        }

        return $tab->add();
    }

    private function uninstallTab(): void
    {
        $id = (int) Tab::getIdFromClassName('AdminWhatsAppAlarm');
        if ($id) {
            (new Tab($id))->delete();
        }
    }

    private function setDefaults(): bool
    {
        // Use COD / bank-wire / cheque states as default monitored states.
        // These are the most common "awaiting confirmation" states.
        $defaultStates = array_filter([
            (int) Configuration::get('PS_OS_COD_VALIDATION'),
            (int) Configuration::get('PS_OS_BANKWIRE'),
            (int) Configuration::get('PS_OS_CHEQUE'),
        ]);

        Configuration::updateValue(self::CFG_API_URL,   'https://api.wasender.com/api/v1/send');
        Configuration::updateValue(self::CFG_API_TOKEN, '');
        Configuration::updateValue(self::CFG_ENABLED_NEW_ORDER, 1);
        Configuration::updateValue(self::CFG_ENABLED_STALE,     1);
        Configuration::updateValue(self::CFG_ENABLED_SUMMARY,   1);
        Configuration::updateValue(self::CFG_TEAM_PHONES,       json_encode([]));
        Configuration::updateValue(self::CFG_STALE_STATES,      json_encode(array_values($defaultStates)));
        Configuration::updateValue(self::CFG_THRESHOLD_L1,      20);
        Configuration::updateValue(self::CFG_THRESHOLD_L2,      45);
        Configuration::updateValue(self::CFG_SUMMARY_INTERVAL,  30);
        Configuration::updateValue(
            self::CFG_SECURE_KEY,
            md5(_COOKIE_KEY_ . Configuration::get('PS_SHOP_NAME'))
        );

        // Default message templates
        Configuration::updateValue(
            self::CFG_MSG_NEW_ORDER,
            "NEW ORDER #{order_id}\n" .
            "Ref: {order_reference}\n" .
            "Customer: {customer_name}\n" .
            "Product: {product_name}\n" .
            "Total: {order_total} {currency}\n" .
            "Payment: {payment_method}\n" .
            "View order: {order_link}"
        );
        Configuration::updateValue(
            self::CFG_MSG_STALE_L1,
            "WARNING: Order #{order_id} ({order_reference}) has been waiting {minutes} minutes without action.\n" .
            "Product: {product_name}\n" .
            "View order: {order_link}"
        );
        Configuration::updateValue(
            self::CFG_MSG_STALE_L2,
            "URGENT: Order #{order_id} ({order_reference}) has been waiting {minutes} minutes — immediate action required!\n" .
            "Product: {product_name}\n" .
            "View order: {order_link}"
        );
        Configuration::updateValue(
            self::CFG_MSG_SUMMARY,
            "Pending orders summary: {count} order(s) currently awaiting confirmation."
        );

        return true;
    }

    private function deleteAllConfig(): void
    {
        foreach ([
            self::CFG_API_URL,           self::CFG_API_TOKEN,
            self::CFG_ENABLED_NEW_ORDER, self::CFG_ENABLED_STALE,
            self::CFG_ENABLED_SUMMARY,   self::CFG_TEAM_PHONES,
            self::CFG_STALE_STATES,      self::CFG_THRESHOLD_L1,
            self::CFG_THRESHOLD_L2,      self::CFG_SUMMARY_INTERVAL,
            self::CFG_SECURE_KEY,        self::CFG_MSG_NEW_ORDER,
            self::CFG_MSG_STALE_L1,      self::CFG_MSG_STALE_L2,
            self::CFG_MSG_SUMMARY,
        ] as $key) {
            Configuration::deleteByName($key);
        }
    }

    // ── Admin config redirect ─────────────────────────────────────────────

    public function getContent(): string
    {
        Tools::redirectAdmin(
            $this->context->link->getAdminLink('AdminWhatsAppAlarm')
        );
        return '';
    }

    // ── Hook: instant new-order alert ─────────────────────────────────────

    /**
     * Fires when a new order is validated by the customer.
     * Sends an immediate WhatsApp message to every configured team phone.
     */
    public function hookActionValidateOrder(array $params): void
    {
        if (!(int) Configuration::get(self::CFG_ENABLED_NEW_ORDER)) {
            return;
        }

        $phones = json_decode(Configuration::get(self::CFG_TEAM_PHONES), true) ?: [];
        if (empty($phones)) {
            return;
        }

        $sender = new WhatsAppAlarmSender();
        if (!$sender->isConfigured()) {
            PrestaShopLogger::addLog(
                '[WhatsAppAlarm] Wasender API not configured — skipping new-order alert.',
                2,
                null,
                'WhatsAppAlarm'
            );
            return;
        }

        /** @var Order    $order    */
        $order    = $params['order'];
        /** @var Customer $customer */
        $customer = $params['customer'];
        /** @var Currency $currency */
        $currency = $params['currency'];

        // Get first product name from the order cart
        $productName = $this->getFirstProductName((int) $order->id);

        // Build admin link to the order
        $orderLink = $this->buildOrderAdminLink((int) $order->id);

        $message = $this->buildMessage(
            (string) Configuration::get(self::CFG_MSG_NEW_ORDER),
            [
                '{order_id}'        => (int) $order->id,
                '{order_reference}' => $order->reference,
                '{customer_name}'   => $customer->firstname . ' ' . $customer->lastname,
                '{product_name}'    => $productName,
                '{order_total}'     => number_format((float) $order->total_paid, 2),
                '{currency}'        => $currency->iso_code,
                '{payment_method}'  => $order->payment,
                '{order_link}'      => $orderLink,
                // stale-only vars — replace with empty so template has no dangling placeholders
                '{minutes}'         => '',
                '{count}'           => '',
            ]
        );

        $sender->sendToTeam($phones, $message);

        // Record in dedup table — INSERT IGNORE is atomic and idempotent
        Db::getInstance()->execute(
            'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'whatsapp_alarm_alert`
             (`id_order`, `alert_type`, `sent_at`, `phones_sent_to`, `message_preview`)
             VALUES (
                 ' . (int) $order->id . ',
                 "new_order",
                 NOW(),
                 "' . pSQL(json_encode($phones)) . '",
                 "' . pSQL(mb_substr($message, 0, 499)) . '"
             )'
        );

        PrestaShopLogger::addLog(
            '[WhatsAppAlarm] New-order alert sent for order #' . $order->id . ' to ' . count($phones) . ' phone(s).',
            1,
            null,
            'WhatsAppAlarm'
        );
    }

    // ── Public utility methods (used by cron script too) ──────────────────

    /**
     * Replace {variable} placeholders in a message template.
     *
     * @param  string               $template
     * @param  array<string,scalar> $vars
     * @return string
     */
    public function buildMessage(string $template, array $vars): string
    {
        return str_replace(array_keys($vars), array_values($vars), $template);
    }

    /**
     * Return the name of the first product in an order.
     * Falls back to "–" if the order has no products.
     */
    public function getFirstProductName(int $idOrder): string
    {
        $name = Db::getInstance()->getValue(
            'SELECT `product_name`
             FROM `' . _DB_PREFIX_ . 'order_detail`
             WHERE `id_order` = ' . (int) $idOrder . '
             ORDER BY `id_order_detail` ASC'
        );

        return $name ?: '–';
    }

    /**
     * Build a direct admin link to the order detail page.
     * The team member must already be logged into the back-office for the
     * link to work without being redirected to login first.
     *
     * We cannot pre-generate the session token, so we construct the URL
     * without it — PS will ask for login if the session has expired.
     */
    public function buildOrderAdminLink(int $idOrder): string
    {
        // Detect admin folder name from the defined constant
        $adminDir = defined('_PS_ADMIN_DIR_')
            ? basename(_PS_ADMIN_DIR_)
            : 'adminstationa';

        $shopUrl = Tools::getShopDomainSsl(true);

        return $shopUrl . '/' . $adminDir
            . '/index.php?controller=AdminOrders&id_order=' . $idOrder . '&vieworder';
    }
}
