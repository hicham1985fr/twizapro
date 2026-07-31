<?php
/**
 * WhatsApp Notifier Module for PrestaShop 8
 *
 * @author    Station A corporation
 * @developer Hamami Hicham
 * @copyright 2025-2026
 * @license   MIT
 * @version   3.0.2
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/WhatsAppProviderInterface.php';
require_once __DIR__ . '/classes/providers/WasenderAPIProvider.php';
require_once __DIR__ . '/classes/providers/GenericHTTPProvider.php';
require_once __DIR__ . '/classes/ProviderFactory.php';
require_once __DIR__ . '/classes/OrderStateTemplateManager.php';
require_once __DIR__ . '/classes/TemplateResolver.php';
require_once __DIR__ . '/classes/ConversationManager.php';
require_once __DIR__ . '/classes/WebhookHandler.php';

class WhatsAppNotifier extends Module
{
    /**
     * @var array Module configuration keys
     */
    private const CONFIG_KEYS = [
        'WHATSAPP_ENABLED',
        'WHATSAPP_PROVIDER',
        'WHATSAPP_REPLACE_EMAIL',
        'WASENDER_API_URL',
        'WASENDER_TOKEN',
        'GENERIC_API_URL',
        'GENERIC_HEADERS',
        'GENERIC_PAYLOAD_MAPPING',
        'WHATSAPP_DEFAULT_TEMPLATE',
        'WHATSAPP_WEBHOOK_URL',
        'WHATSAPP_WEBHOOK_SECRET',
        'WHATSAPP_DEBUG_LOG',
    ];

    /**
     * Whether verbose/sensitive debug logging is enabled.
     *
     * When disabled (default) the module must NOT log message payloads,
     * phone numbers, customer messages, API tokens or provider responses.
     *
     * @return bool
     */
    public static function isDebugLog(): bool
    {
        return (bool) Configuration::get('WHATSAPP_DEBUG_LOG');
    }

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->name = 'whatsappnotifier';
        $this->tab = 'administration';
        $this->version = '3.0.2';
        $this->author = 'Station A corporation';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => _PS_VERSION_];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('WhatsApp Order Notifier');
        $this->description = $this->l('Send WhatsApp notifications to customers when order status changes.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall this module?');
    }

    /**
     * Install module
     *
     * @return bool
     */
    public function install(): bool
    {
        if (!parent::install()) {
            return false;
        }

        // Create database table for order state templates
        if (!$this->createDatabaseTables()) {
            return false;
        }

        // Register hooks
        $hooks = [
            'actionOrderStatusPostUpdate',
            'actionEmailSendBefore',
            'displayAdminOrderLeft',
            'displayAdminOrderSide',
        ];
        foreach ($hooks as $hook) {
            if (!$this->registerHook($hook)) {
                return false;
            }
        }

        // Set default configuration
        $this->setDefaultConfiguration();

        return true;
    }

    /**
     * Uninstall module
     *
     * @return bool
     */
    public function uninstall(): bool
    {
        // Delete configuration
        $this->deleteConfiguration();

        // Drop database tables
        $this->dropDatabaseTables();

        return parent::uninstall();
    }

    /**
     * Create database tables
     *
     * @return bool
     */
    private function createDatabaseTables(): bool
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'whatsapp_order_state_template` (
            `id_whatsapp_template` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_order_state` INT(11) UNSIGNED NOT NULL,
            `id_shop` INT(11) UNSIGNED NOT NULL,
            `enabled` TINYINT(1) NOT NULL DEFAULT 0,
            `message_template` TEXT,
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_whatsapp_template`),
            UNIQUE KEY `unique_state_shop` (`id_order_state`, `id_shop`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';

        
        // Conversation table for chat feature
        $sql2 = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'whatsapp_conversation` (
            `id_conversation` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_order` INT(11) UNSIGNED NOT NULL,
            `id_customer` INT(11) UNSIGNED NOT NULL,
            `phone_number` VARCHAR(20) NOT NULL,
            `message_text` TEXT NOT NULL,
            `direction` ENUM(\'outgoing\',\'incoming\') NOT NULL,
            `status` ENUM(\'pending\',\'sent\',\'delivered\',\'read\',\'failed\') DEFAULT \'pending\',
            `sender_type` ENUM(\'admin\',\'customer\',\'system\') NOT NULL,
            `id_employee` INT(11) UNSIGNED NULL,
            `message_id` VARCHAR(255) NULL,
            `error_message` TEXT NULL,
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_conversation`),
            INDEX `idx_order` (`id_order`),
            INDEX `idx_phone` (`phone_number`),
            INDEX `idx_date` (`date_add`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;';

        return Db::getInstance()->execute($sql) && Db::getInstance()->execute($sql2);
    }

    /**
     * Drop database tables
     *
     * @return bool
     */
    private function dropDatabaseTables(): bool
    {
        $sql  = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'whatsapp_order_state_template`';
        $sql2 = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'whatsapp_conversation`';

        return Db::getInstance()->execute($sql) && Db::getInstance()->execute($sql2);
    }

    /**
     * Set default configuration
     *
     * @return void
     */
    private function setDefaultConfiguration(): void
    {
        Configuration::updateValue('WHATSAPP_ENABLED', 0);
        Configuration::updateValue('WHATSAPP_PROVIDER', 'wasender');
        Configuration::updateValue('WHATSAPP_REPLACE_EMAIL', 0);
        Configuration::updateValue('WASENDER_API_URL', 'https://api.wasender.com/api/v1/send');
        Configuration::updateValue('WASENDER_TOKEN', '');
        Configuration::updateValue('GENERIC_API_URL', '');
        Configuration::updateValue('GENERIC_HEADERS', '');
        Configuration::updateValue('GENERIC_PAYLOAD_MAPPING', '');
        
        $defaultTemplate = 'Hello {customer_name}, your order {order_reference} status has been updated to: {order_status}.';
        Configuration::updateValue('WHATSAPP_DEFAULT_TEMPLATE', $defaultTemplate);

        // Inbound webhook is fail-closed: until a secret is set, webhook
        // requests are rejected (see WebhookHandler::validateSignature).
        Configuration::updateValue('WHATSAPP_WEBHOOK_SECRET', '');
        // Verbose/sensitive logging is OFF by default.
        Configuration::updateValue('WHATSAPP_DEBUG_LOG', 0);
    }

    /**
     * Delete configuration
     *
     * @return void
     */
    private function deleteConfiguration(): void
    {
        foreach (self::CONFIG_KEYS as $key) {
            Configuration::deleteByName($key);
        }
    }

    /**
     * Module configuration page
     *
     * @return string
     */
    public function getContent(): string
    {
        $output = '';

        // Handle form submission
        if (Tools::isSubmit('submitWhatsAppConfig')) {
            $output .= $this->processConfiguration();
        }

        // Handle order state template submission
        if (Tools::isSubmit('submitOrderStateTemplate')) {
            $output .= $this->processOrderStateTemplate();
        }

        // Handle test API
        if (Tools::isSubmit('testWhatsAppAPI')) {
            $output .= $this->processTestAPI();
        }

        // Handle webhook test
        if (Tools::isSubmit('testWebhook')) {
            $output .= $this->processWebhookTest();
        }

        // Display configuration forms
        $output .= $this->renderConfigurationForm();
        $output .= $this->renderTestAPIForm();
        $output .= $this->renderWebhookForm();
        $output .= $this->renderOrderStateTemplatesForm();

        return $output;
    }

    /**
     * Process main configuration form
     *
     * @return string
     */
    private function processConfiguration(): string
    {
        $errors = [];

        // Validate and save configuration
        $enabled = (int) Tools::getValue('WHATSAPP_ENABLED');
        $provider = Tools::getValue('WHATSAPP_PROVIDER');
        $replaceEmail = (int) Tools::getValue('WHATSAPP_REPLACE_EMAIL');
        $defaultTemplate = Tools::getValue('WHATSAPP_DEFAULT_TEMPLATE');

        Configuration::updateValue('WHATSAPP_ENABLED', $enabled);
        Configuration::updateValue('WHATSAPP_PROVIDER', $provider);
        Configuration::updateValue('WHATSAPP_REPLACE_EMAIL', $replaceEmail);
        Configuration::updateValue('WHATSAPP_DEFAULT_TEMPLATE', $defaultTemplate);

        // Inbound webhook secret (fail-closed when empty) + debug logging flag
        Configuration::updateValue('WHATSAPP_WEBHOOK_SECRET', trim((string) Tools::getValue('WHATSAPP_WEBHOOK_SECRET')));
        Configuration::updateValue('WHATSAPP_DEBUG_LOG', (int) Tools::getValue('WHATSAPP_DEBUG_LOG'));

        // Outbound (external) webhook URL — empty disables it; validate when set.
        $externalWebhookUrl = trim((string) Tools::getValue('WHATSAPP_WEBHOOK_URL'));
        if ($externalWebhookUrl !== '' && !filter_var($externalWebhookUrl, FILTER_VALIDATE_URL)) {
            $errors[] = $this->l('Invalid External Webhook URL');
        } else {
            Configuration::updateValue('WHATSAPP_WEBHOOK_URL', $externalWebhookUrl);
        }

        // Provider-specific configuration
        if ($provider === 'wasender') {
            $apiUrl = Tools::getValue('WASENDER_API_URL');
            $token = Tools::getValue('WASENDER_TOKEN');

            if (empty($apiUrl) || !filter_var($apiUrl, FILTER_VALIDATE_URL)) {
                $errors[] = $this->l('Invalid Wasender API URL');
            }

            Configuration::updateValue('WASENDER_API_URL', $apiUrl);
            Configuration::updateValue('WASENDER_TOKEN', $token);
        } elseif ($provider === 'generic') {
            $apiUrl = Tools::getValue('GENERIC_API_URL');
            $headers = Tools::getValue('GENERIC_HEADERS');
            $payloadMapping = Tools::getValue('GENERIC_PAYLOAD_MAPPING');

            if (empty($apiUrl) || !filter_var($apiUrl, FILTER_VALIDATE_URL)) {
                $errors[] = $this->l('Invalid Generic API URL');
            }

            Configuration::updateValue('GENERIC_API_URL', $apiUrl);
            Configuration::updateValue('GENERIC_HEADERS', $headers);
            Configuration::updateValue('GENERIC_PAYLOAD_MAPPING', $payloadMapping);
        }

        if (!empty($errors)) {
            return $this->displayError(implode('<br>', $errors));
        }

        return $this->displayConfirmation($this->l('Settings updated successfully'));
    }

    /**
     * Process order state template form
     *
     * @return string
     */
    private function processOrderStateTemplate(): string
    {
        $idOrderState = (int) Tools::getValue('id_order_state');
        $enabled = (int) Tools::getValue('enabled');
        $messageTemplate = Tools::getValue('message_template');
        $idShop = (int) Context::getContext()->shop->id;

        $manager = new OrderStateTemplateManager();
        
        try {
            $manager->saveTemplate($idOrderState, $idShop, $enabled, $messageTemplate);
            return $this->displayConfirmation($this->l('Order state template saved successfully'));
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'WhatsApp Notifier: Error saving template - ' . $e->getMessage(),
                3,
                null,
                'OrderState',
                $idOrderState
            );
            return $this->displayError($this->l('Error saving template: ') . $e->getMessage());
        }
    }

    /**
     * Render main configuration form
     *
     * @return string
     */
    private function renderConfigurationForm(): string
    {
        $fieldsForm = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Global WhatsApp Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Enable WhatsApp Notifications'),
                        'name' => 'WHATSAPP_ENABLED',
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'select',
                        'label' => $this->l('WhatsApp Provider'),
                        'name' => 'WHATSAPP_PROVIDER',
                        'required' => true,
                        'options' => [
                            'query' => [
                                ['id' => 'wasender', 'name' => 'Wasender API'],
                                ['id' => 'generic', 'name' => 'Generic HTTP Provider'],
                            ],
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Replace Email Notifications'),
                        'name' => 'WHATSAPP_REPLACE_EMAIL',
                        'desc' => $this->l('If enabled, email notifications will be disabled. If disabled, both WhatsApp and email will be sent.'),
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'replace_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'replace_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'textarea',
                        'label' => $this->l('Default Message Template'),
                        'name' => 'WHATSAPP_DEFAULT_TEMPLATE',
                        'desc' => $this->l('Available variables: {customer_name}, {customer_firstname}, {customer_lastname}, {customer_phone}, {order_reference}, {order_id}, {order_status}, {order_total}, {order_date}, {shop_name}, {product_list}, {product_name}'),
                        'rows' => 5,
                        'cols' => 60,
                    ],
                    // Wasender provider fields
                    [
                        'type' => 'text',
                        'label' => $this->l('Wasender API URL'),
                        'name' => 'WASENDER_API_URL',
                        'size' => 60,
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Wasender Token'),
                        'name' => 'WASENDER_TOKEN',
                        'size' => 60,
                    ],
                    // Generic provider fields
                    [
                        'type' => 'text',
                        'label' => $this->l('Generic API URL'),
                        'name' => 'GENERIC_API_URL',
                        'size' => 60,
                    ],
                    [
                        'type' => 'textarea',
                        'label' => $this->l('Generic API Headers (JSON)'),
                        'name' => 'GENERIC_HEADERS',
                        'desc' => $this->l('Example: {"Authorization": "Bearer token", "Content-Type": "application/json"}'),
                        'rows' => 3,
                        'cols' => 60,
                    ],
                    [
                        'type' => 'textarea',
                        'label' => $this->l('Generic Payload Mapping (JSON)'),
                        'name' => 'GENERIC_PAYLOAD_MAPPING',
                        'desc' => $this->l('Example: {"to": "{phone}", "body": "{message}"}'),
                        'rows' => 3,
                        'cols' => 60,
                    ],
                    // Webhook integration
                    [
                        'type' => 'text',
                        'label' => $this->l('External Webhook URL (Optional)'),
                        'name' => 'WHATSAPP_WEBHOOK_URL',
                        'desc' => $this->l('Send webhook events to external URL (Zapier, Make.com, n8n, etc.). Leave empty to disable.'),
                        'size' => 60,
                    ],
                    // Inbound webhook security
                    [
                        'type' => 'text',
                        'label' => $this->l('Inbound Webhook Secret'),
                        'name' => 'WHATSAPP_WEBHOOK_SECRET',
                        'desc' => $this->l('Required to receive customer replies. Inbound webhook requests are REJECTED while this is empty. Paste the same secret/signature value configured in your WhatsApp provider (e.g. Wasender X-Webhook-Signature).'),
                        'size' => 60,
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Debug Logging'),
                        'name' => 'WHATSAPP_DEBUG_LOG',
                        'desc' => $this->l('When enabled, full payloads, phone numbers, messages and provider responses are written to PrestaShop logs. Keep OFF in production.'),
                        'is_bool' => true,
                        'values' => [
                            ['id' => 'debug_on', 'value' => 1, 'label' => $this->l('Yes')],
                            ['id' => 'debug_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                    'class' => 'btn btn-default pull-right',
                ],
            ],
        ];

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitWhatsAppConfig';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = [
            'fields_value' => $this->getConfigFieldsValues(),
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        ];

        return $helper->generateForm([$fieldsForm]);
    }

    /**
     * Get configuration fields values
     *
     * @return array
     */
    private function getConfigFieldsValues(): array
    {
        $values = [];
        foreach (self::CONFIG_KEYS as $key) {
            $values[$key] = Tools::getValue($key, Configuration::get($key));
        }
        return $values;
    }

    /**
     * Render order state templates form
     *
     * @return string
     */
    private function renderOrderStateTemplatesForm(): string
    {
        $orderStates = OrderState::getOrderStates($this->context->language->id);
        $manager = new OrderStateTemplateManager();
        $idShop = (int) Context::getContext()->shop->id;

        $html = '<div class="panel"><div class="panel-heading">';
        $html .= '<i class="icon-list"></i> ' . $this->l('Order State Message Templates');
        $html .= '</div><div class="panel-body">';

        $html .= '<p class="help-block">' . $this->l('Configure WhatsApp message templates for each order state. If no template is defined, the default template will be used.') . '</p>';
        $html .= '<p class="help-block"><strong>' . $this->l('Available variables:') . '</strong> {customer_name}, {customer_firstname}, {customer_lastname}, {customer_phone}, {order_reference}, {order_id}, {order_status}, {order_total}, {order_date}, {shop_name}, {product_list}, {product_name}</p>';

        $html .= '<table class="table table-striped">';
        $html .= '<thead><tr>';
        $html .= '<th>' . $this->l('Order State') . '</th>';
        $html .= '<th>' . $this->l('Enabled') . '</th>';
        $html .= '<th>' . $this->l('Message Template') . '</th>';
        $html .= '<th>' . $this->l('Action') . '</th>';
        $html .= '</tr></thead><tbody>';

        foreach ($orderStates as $state) {
            $template = $manager->getTemplate((int) $state['id_order_state'], $idShop);
            
            $html .= '<tr>';
            $html .= '<td><span class="label" style="background-color: ' . Tools::safeOutput($state['color']) . ';">' 
                . Tools::safeOutput($state['name']) . '</span></td>';
            
            $formId = 'form_state_' . (int) $state['id_order_state'];
            $html .= '<form id="' . $formId . '" method="post" action="' . $this->context->link->getAdminLink('AdminModules', false)
                . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name . '">';
            
            // Add CSRF token
            $html .= '<input type="hidden" name="token" value="' . Tools::getAdminTokenLite('AdminModules') . '">';
            $html .= '<input type="hidden" name="id_order_state" value="' . (int) $state['id_order_state'] . '">';
            $html .= '<input type="hidden" name="submitOrderStateTemplate" value="1">';
            
            $html .= '<td><input type="checkbox" name="enabled" value="1" ' 
                . ($template && $template['enabled'] ? 'checked' : '') . '></td>';
            
            $html .= '<td><textarea name="message_template" class="form-control" rows="2" cols="40" placeholder="' 
                . $this->l('Use default template if empty') . '">' 
                . Tools::safeOutput($template ? $template['message_template'] : '') . '</textarea></td>';
            
            $html .= '<td><button type="submit" class="btn btn-default btn-sm">' . $this->l('Save') . '</button></td>';
            
            $html .= '</form></tr>';
        }

        $html .= '</tbody></table></div></div>';

        return $html;
    }

    /**
     * Hook: Order status post update
     *
     * @param array $params
     * @return void
     */
    public function hookActionOrderStatusPostUpdate(array $params): void
    {
        // Check if module is enabled
        if (!Configuration::get('WHATSAPP_ENABLED')) {
            return;
        }

        try {
            $newOrderStatus = $params['newOrderStatus'];
            $order = new Order((int) $params['id_order']);

            if (!Validate::isLoadedObject($order)) {
                throw new Exception('Order not found');
            }

            // Note: when "Replace Email Notifications" is enabled, the native
            // order-status email is suppressed in hookActionEmailSendBefore().

            // Get customer and phone
            $customer = new Customer((int) $order->id_customer);
            if (!Validate::isLoadedObject($customer)) {
                throw new Exception('Customer not found');
            }

            // Get customer address for phone
            $address = new Address((int) $order->id_address_delivery);
            $phone = $this->formatPhoneNumber($address->phone_mobile ?: $address->phone, $address);

            if (empty($phone)) {
                PrestaShopLogger::addLog(
                    'WhatsApp Notifier: No phone number for customer ' . $customer->id,
                    2,
                    null,
                    'Order',
                    $order->id
                );
                return;
            }

            // Get template and check if enabled for this state
            $idShop = (int) Context::getContext()->shop->id;
            $templateManager = new OrderStateTemplateManager();
            $stateTemplate = $templateManager->getTemplate((int) $newOrderStatus->id, $idShop);

            // Only send if a template row exists AND its checkbox is enabled
            if (!$stateTemplate || !$stateTemplate['enabled']) {
                return;
            }

            // Resolve message template
            $templateResolver = new TemplateResolver();
            $message = $templateResolver->resolve(
                $order,
                $customer,
                $newOrderStatus,
                $stateTemplate ? $stateTemplate['message_template'] : null
            );

            // Get provider and send message
            $provider = ProviderFactory::create(Configuration::get('WHATSAPP_PROVIDER'));
            $result = $provider->sendMessage($phone, $message);

            // Trigger webhook
            $this->triggerWebhook($order, $customer, $newOrderStatus, $phone, $message, $result);

            if ($result) {
                // Log to conversation table
                $conversationManager = new ConversationManager();
                $conversationManager->saveMessage(
                    $order->id,
                    (int) $order->id_customer,
                    $phone,
                    $message,
                    'outgoing',
                    'system',
                    null,
                    null,
                    'sent'
                );

                PrestaShopLogger::addLog(
                    'WhatsApp Notifier: Message sent successfully for order ' . $order->reference,
                    1,
                    null,
                    'Order',
                    $order->id
                );
            } else {
                throw new Exception('Failed to send WhatsApp message');
            }
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'WhatsApp Notifier Error: ' . $e->getMessage(),
                3,
                $e->getCode(),
                'Order',
                isset($order) ? $order->id : null
            );
        }
    }

    /**
     * Hook: Suppress the native order-status email when WhatsApp replaces it.
     *
     * Returning false from this hook cancels the email inside Mail::send().
     * The decision is fully self-contained (config + order/state data), so it
     * does not depend on the ordering of actionOrderStatusPostUpdate.
     *
     * The email is suppressed ONLY when ALL of these hold, otherwise the email
     * is left untouched (fail-safe = customer still gets notified):
     *   - notifications enabled AND "replace email" enabled
     *   - the email is the status email for the order's CURRENT state
     *     (its template matches the order state's template — never order_conf, etc.)
     *   - a WhatsApp template is enabled for that state (so WhatsApp will fire)
     *   - the delivery address has a usable phone number
     *
     * @param array $params
     *
     * @return bool  false to cancel the email, true to let it through
     */
    public function hookActionEmailSendBefore(array $params): bool
    {
        // Only act when replacement is explicitly turned on.
        if (!Configuration::get('WHATSAPP_ENABLED') || !Configuration::get('WHATSAPP_REPLACE_EMAIL')) {
            return true;
        }

        $template = isset($params['template']) ? (string) $params['template'] : '';
        if ($template === '') {
            return true;
        }

        // Map the email to an order via the {id_order} template variable.
        $vars = (isset($params['templateVars']) && is_array($params['templateVars'])) ? $params['templateVars'] : [];
        $idOrder = isset($vars['{id_order}']) ? (int) $vars['{id_order}'] : 0;
        if ($idOrder <= 0) {
            return true;
        }

        try {
            $order = new Order($idOrder);
            if (!Validate::isLoadedObject($order)) {
                return true;
            }

            // Confirm this is the status email for the order's current state.
            $orderState = new OrderState((int) $order->current_state, (int) $order->id_lang);
            if (!Validate::isLoadedObject($orderState)) {
                return true;
            }
            $stateTemplate = is_array($orderState->template)
                ? (string) ($orderState->template[(int) $order->id_lang] ?? '')
                : (string) $orderState->template;
            if ($stateTemplate === '' || $stateTemplate !== $template) {
                // Different email (order confirmation, account, etc.) — never touch it.
                return true;
            }

            // Only replace when WhatsApp is actually configured to fire for this state.
            $idShop = (int) $order->id_shop;
            $templateManager = new OrderStateTemplateManager();
            $stateRow = $templateManager->getTemplate((int) $order->current_state, $idShop);
            if (!$stateRow || empty($stateRow['enabled'])) {
                return true;
            }

            // Avoid a "nothing sent" situation: require a usable phone number.
            $address = new Address((int) $order->id_address_delivery);
            $phone = '';
            if (Validate::isLoadedObject($address)) {
                $phone = $this->formatPhoneNumber($address->phone_mobile ?: $address->phone, $address);
            }
            if (empty($phone)) {
                return true;
            }

            // All conditions met → cancel the email; WhatsApp handles the notification.
            if (self::isDebugLog()) {
                PrestaShopLogger::addLog(
                    'WhatsApp Notifier: Suppressed status email for order ' . $order->reference
                    . ' (replaced by WhatsApp)',
                    1,
                    null,
                    'Order',
                    $order->id
                );
            }

            return false;
        } catch (Exception $e) {
            // On any doubt, let the email through.
            return true;
        }
    }

    /**
     * Format phone number with country code
     *
     * @param string $phone Raw phone number
     * @param Address|null $address Customer address (to detect country)
     * @return string Formatted phone number with country code
     */
    public function formatPhoneNumber(string $phone, Address $address = null): string
    {
        // Detect leading + before stripping non-digits
        $hasPlus    = (substr($phone, 0, 1) === '+');
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);

        // Already international: digits already include the country code.
        // Return digits-only; the provider's sanitizePhone() will prepend +.
        if ($hasPlus || $this->hasCountryCode($cleanPhone)) {
            return $cleanPhone;
        }

        // Try to detect country from phone number pattern first (more reliable)
        $detectedCode = $this->detectCountryFromPhone($cleanPhone);
        
        if ($detectedCode) {
            // Phone pattern matched a known country
            $phone = $detectedCode . ltrim($cleanPhone, '0');
            if (self::isDebugLog()) {
                PrestaShopLogger::addLog(
                    'WhatsApp Notifier: Detected country from phone pattern: ' . $detectedCode,
                    1,
                    null,
                    'WhatsAppNotifier'
                );
            }
            return $phone;
        }

        // Fallback: Get country code from address
        $countryCode = $this->getCountryPhoneCode($address);
        
        // Add country code and remove leading zero
        $phone = $countryCode . ltrim($cleanPhone, '0');

        return $phone;
    }

    /**
     * Detect country from phone number pattern
     * This is more reliable than using address country
     *
     * @param string $phone Clean phone number (digits only)
     * @return string|null Country code if detected, null otherwise
     */
    private function detectCountryFromPhone(string $phone): ?string
    {
        // Remove leading zeros
        $phone = ltrim($phone, '0');
        
        // Phone number patterns by country
        // Format: [prefix => [country_code, description]]
        $patterns = [
            // Morocco - 9 digits starting with 5, 6, or 7
            'morocco' => [
                'code' => '212',
                'patterns' => ['/^[567]\d{8}$/'], // 5xxxxxxxx, 6xxxxxxxx, 7xxxxxxxx
            ],
            
            // Saudi Arabia - 9 digits starting with 5
            'saudi' => [
                'code' => '966',
                'patterns' => ['/^5\d{8}$/'], // 5xxxxxxxx
            ],
            
            // UAE - 9 digits starting with 5
            'uae' => [
                'code' => '971',
                'patterns' => ['/^5\d{8}$/'], // 5xxxxxxxx
            ],
            
            // Egypt - 10 digits starting with 1
            'egypt' => [
                'code' => '20',
                'patterns' => ['/^1\d{9}$/'], // 1xxxxxxxxx
            ],
            
            // France - 9 digits starting with 6 or 7
            'france' => [
                'code' => '33',
                'patterns' => ['/^[67]\d{8}$/'], // 6xxxxxxxx, 7xxxxxxxx
            ],
            
            // Spain - 9 digits starting with 6 or 7
            'spain' => [
                'code' => '34',
                'patterns' => ['/^[67]\d{8}$/'], // 6xxxxxxxx, 7xxxxxxxx
            ],
            
            // UK - 10 digits starting with 7
            'uk' => [
                'code' => '44',
                'patterns' => ['/^7\d{9}$/'], // 7xxxxxxxxx
            ],
            
            // Germany - 10-11 digits starting with 1
            'germany' => [
                'code' => '49',
                'patterns' => ['/^1\d{9,10}$/'], // 1xxxxxxxxx or 1xxxxxxxxxx
            ],
            
            // Turkey - 10 digits starting with 5
            'turkey' => [
                'code' => '90',
                'patterns' => ['/^5\d{9}$/'], // 5xxxxxxxxx
            ],
            
            // Algeria - 9 digits starting with 5, 6, or 7
            'algeria' => [
                'code' => '213',
                'patterns' => ['/^[567]\d{8}$/'], // 5xxxxxxxx, 6xxxxxxxx, 7xxxxxxxx
            ],
            
            // Tunisia - 8 digits
            'tunisia' => [
                'code' => '216',
                'patterns' => ['/^\d{8}$/'], // xxxxxxxx
            ],
        ];

        // Check each pattern
        foreach ($patterns as $country => $data) {
            foreach ($data['patterns'] as $pattern) {
                if (preg_match($pattern, $phone)) {
                    return $data['code'];
                }
            }
        }

        return null;
    }

    /**
     * Check if phone number already has a country code
     *
     * @param string $phone
     * @return bool
     */
    private function hasCountryCode(string $phone): bool
    {
        // Common country codes (3-4 digits at start)
        $countryCodes = [
            '212', '213', '216', '218', '220', '221', '222', '223', '224', '225', // Africa
            '226', '227', '228', '229', '230', '231', '232', '233', '234', '235',
            '236', '237', '238', '239', '240', '241', '242', '243', '244', '245',
            '246', '248', '249', '250', '251', '252', '253', '254', '255', '256',
            '257', '258', '260', '261', '262', '263', '264', '265', '266', '267',
            '268', '269', '290', '291',
            '20',  // Egypt
            '27',  // South Africa
            '30',  // Greece
            '31',  // Netherlands
            '32',  // Belgium
            '33',  // France
            '34',  // Spain
            '351', // Portugal
            '352', // Luxembourg
            '353', // Ireland
            '354', // Iceland
            '355', // Albania
            '356', // Malta
            '357', // Cyprus
            '358', // Finland
            '359', // Bulgaria
            '36',  // Hungary
            '370', '371', '372', '373', '374', '375', '376', '377', '378', '380',
            '381', '382', '383', '385', '386', '387', '389',
            '39',  // Italy
            '40',  // Romania
            '41',  // Switzerland
            '420', '421', '423',
            '43',  // Austria
            '44',  // UK
            '45',  // Denmark
            '46',  // Sweden
            '47',  // Norway
            '48',  // Poland
            '49',  // Germany
            '90',  // Turkey
            '91',  // India
            '92',  // Pakistan
            '93',  // Afghanistan
            '94',  // Sri Lanka
            '95',  // Myanmar
            '960', '961', '962', '963', '964', '965', '966', '967', '968', '970', // Middle East
            '971', '972', '973', '974', '975', '976', '977',
            '98',  // Iran
            '1',   // USA/Canada
            '52',  // Mexico
            '54',  // Argentina
            '55',  // Brazil
            '56',  // Chile
            '57',  // Colombia
            '58',  // Venezuela
            '60',  // Malaysia
            '61',  // Australia
            '62',  // Indonesia
            '63',  // Philippines
            '64',  // New Zealand
            '65',  // Singapore
            '66',  // Thailand
            '81',  // Japan
            '82',  // South Korea
            '84',  // Vietnam
            '86',  // China
        ];

        foreach ($countryCodes as $code) {
            if (strpos($phone, $code) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get phone country code from address or use default
     *
     * @param Address|null $address
     * @return string Country phone code (e.g., '212' for Morocco)
     */
    private function getCountryPhoneCode(Address $address = null): string
    {
        // Default country code (Morocco)
        $defaultCode = '212';

        // If no address provided, return default
        if (!$address || !Validate::isLoadedObject($address)) {
            return $defaultCode;
        }

        // Get country from address
        try {
            $country = new Country((int) $address->id_country);
            if (!Validate::isLoadedObject($country)) {
                return $defaultCode;
            }

            $isoCode = strtoupper($country->iso_code);
            
            // Map ISO country codes to phone country codes
            $phoneCodeMap = [
                // Africa
                'MA' => '212', // Morocco / Maroc / المغرب
                'DZ' => '213', // Algeria / Algérie / الجزائر
                'TN' => '216', // Tunisia / Tunisie / تونس
                'LY' => '218', // Libya / Libye / ليبيا
                'EG' => '20',  // Egypt / Égypte / مصر
                'SD' => '249', // Sudan / Soudan / السودان
                'ZA' => '27',  // South Africa / Afrique du Sud
                'NG' => '234', // Nigeria
                'KE' => '254', // Kenya
                'GH' => '233', // Ghana
                'ET' => '251', // Ethiopia
                'TZ' => '255', // Tanzania
                'UG' => '256', // Uganda
                'SN' => '221', // Senegal / Sénégal
                'CM' => '237', // Cameroon / Cameroun
                'CI' => '225', // Côte d'Ivoire
                
                // Middle East / Moyen-Orient / الشرق الأوسط
                'SA' => '966', // Saudi Arabia / Arabie Saoudite / السعودية
                'AE' => '971', // UAE / EAU / الإمارات
                'QA' => '974', // Qatar / قطر
                'KW' => '965', // Kuwait / Koweït / الكويت
                'BH' => '973', // Bahrain / Bahreïn / البحرين
                'OM' => '968', // Oman / Omane / عمان
                'YE' => '967', // Yemen / Yémen / اليمن
                'JO' => '962', // Jordan / Jordanie / الأردن
                'LB' => '961', // Lebanon / Liban / لبنان
                'SY' => '963', // Syria / Syrie / سوريا
                'IQ' => '964', // Iraq / Irak / العراق
                'PS' => '970', // Palestine / فلسطين
                'IL' => '972', // Israel / Israël
                'TR' => '90',  // Turkey / Turquie / تركيا
                'IR' => '98',  // Iran / إيران
                
                // Europe
                'FR' => '33',  // France
                'ES' => '34',  // Spain / Espagne / إسبانيا
                'IT' => '39',  // Italy / Italie / إيطاليا
                'DE' => '49',  // Germany / Allemagne / ألمانيا
                'GB' => '44',  // United Kingdom / Royaume-Uni / بريطانيا
                'CH' => '41',  // Switzerland / Suisse / سويسرا
                'BE' => '32',  // Belgium / Belgique / بلجيكا
                'NL' => '31',  // Netherlands / Pays-Bas / هولندا
                'PT' => '351', // Portugal / البرتغال
                'GR' => '30',  // Greece / Grèce / اليونان
                'SE' => '46',  // Sweden / Suède / السويد
                'NO' => '47',  // Norway / Norvège / النرويج
                'DK' => '45',  // Denmark / Danemark / الدنمارك
                'FI' => '358', // Finland / Finlande / فنلندا
                'PL' => '48',  // Poland / Pologne / بولندا
                'AT' => '43',  // Austria / Autriche / النمسا
                'IE' => '353', // Ireland / Irlande / أيرلندا
                'RO' => '40',  // Romania / Roumanie / رومانيا
                
                // Americas
                'US' => '1',   // United States / États-Unis / الولايات المتحدة
                'CA' => '1',   // Canada / كندا
                'MX' => '52',  // Mexico / Mexique / المكسيك
                'BR' => '55',  // Brazil / Brésil / البرازيل
                'AR' => '54',  // Argentina / Argentine / الأرجنتين
                'CL' => '56',  // Chile / Chili / تشيلي
                'CO' => '57',  // Colombia / Colombie / كولومبيا
                
                // Asia
                'CN' => '86',  // China / Chine / الصين
                'JP' => '81',  // Japan / Japon / اليابان
                'KR' => '82',  // South Korea / Corée du Sud / كوريا الجنوبية
                'IN' => '91',  // India / Inde / الهند
                'PK' => '92',  // Pakistan / باكستان
                'BD' => '880', // Bangladesh / بنغلاديش
                'TH' => '66',  // Thailand / Thaïlande / تايلاند
                'VN' => '84',  // Vietnam / Viêt Nam / فيتنام
                'PH' => '63',  // Philippines / الفلبين
                'MY' => '60',  // Malaysia / Malaisie / ماليزيا
                'SG' => '65',  // Singapore / Singapour / سنغافورة
                'ID' => '62',  // Indonesia / Indonésie / إندونيسيا
                
                // Oceania
                'AU' => '61',  // Australia / Australie / أستراليا
                'NZ' => '64',  // New Zealand / Nouvelle-Zélande / نيوزيلندا
            ];

            return $phoneCodeMap[$isoCode] ?? $defaultCode;
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'WhatsApp Notifier: Error getting country code - ' . $e->getMessage(),
                2,
                null,
                'WhatsAppNotifier'
            );
            return $defaultCode;
        }
    }

    /**
     * Render Test API Form
     *
     * @return string
     */
    private function renderTestAPIForm(): string
    {
        $html = '<div class="panel"><div class="panel-heading">';
        $html .= '<i class="icon-mobile"></i> ' . $this->l('Test WhatsApp API');
        $html .= '</div><div class="panel-body">';

        $html .= '<p class="help-block">' . $this->l('Send a test message to verify your WhatsApp API configuration.') . '</p>';

        $html .= '<form method="post" action="' . $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name . '">';
        
        $html .= '<input type="hidden" name="token" value="' . Tools::getAdminTokenLite('AdminModules') . '">';
        $html .= '<input type="hidden" name="testWhatsAppAPI" value="1">';

        $html .= '<div class="form-group">';
        $html .= '<label>' . $this->l('Phone Number') . '</label>';
        $html .= '<input type="text" name="test_phone" class="form-control" placeholder="+212612345678 or 0612345678" required>';
        $html .= '<p class="help-block">' . $this->l('Enter phone number with country code (e.g., +212612345678) or local format (0612345678)') . '</p>';
        $html .= '</div>';

        $html .= '<div class="form-group">';
        $html .= '<label>' . $this->l('Test Message') . '</label>';
        $html .= '<textarea name="test_message" class="form-control" rows="3" required>Hello! This is a test message from WhatsApp Notifier module.</textarea>';
        $html .= '</div>';

        $html .= '<button type="submit" class="btn btn-primary"><i class="icon-mobile"></i> ' . $this->l('Send Test Message') . '</button>';
        $html .= '</form>';

        $html .= '</div></div>';

        return $html;
    }

    /**
     * Process Test API
     *
     * @return string
     */
    private function processTestAPI(): string
    {
        $testPhone = Tools::getValue('test_phone');
        $testMessage = Tools::getValue('test_message');

        if (empty($testPhone) || empty($testMessage)) {
            return $this->displayError($this->l('Phone number and message are required for testing.'));
        }

        try {
            // Format phone number
            $phone = $this->formatPhoneNumber($testPhone, null);

            // Get provider
            $providerName = Configuration::get('WHATSAPP_PROVIDER');
            if (empty($providerName)) {
                throw new Exception('WhatsApp provider not configured');
            }

            $provider = ProviderFactory::create($providerName);

            // Send test message
            $result = $provider->sendMessage($phone, $testMessage);

            if ($result) {
                PrestaShopLogger::addLog(
                    'WhatsApp Notifier: Test message sent successfully to ' . $phone,
                    1,
                    null,
                    'WhatsAppNotifier'
                );
                return $this->displayConfirmation(
                    $this->l('Test message sent successfully!') . '<br>' .
                    $this->l('Phone:') . ' ' . $phone . '<br>' .
                    $this->l('Check your WhatsApp to confirm delivery.')
                );
            } else {
                // sendMessage returned false without throwing — pull details from logs
                throw new Exception(
                    'API returned failure. Provider: ' . $providerName .
                    ' | Phone: ' . $phone .
                    ' | Check Logs (Advanced Parameters → Logs, filter: WhatsAppNotifier) for full details.'
                );
            }
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'WhatsApp Notifier: Test message failed - ' . $e->getMessage(),
                3,
                null,
                'WhatsAppNotifier'
            );
            return $this->displayError(
                $this->l('Failed to send test message:') . ' ' . $e->getMessage()
            );
        }
    }

    /**
     * Render Webhook Form
     *
     * @return string
     */
    private function renderWebhookForm(): string
    {
        $webhookUrl = $this->context->link->getModuleLink(
            $this->name,
            'webhook',
            [],
            true
        );

        $html = '<div class="panel"><div class="panel-heading">';
        $html .= '<i class="icon-link"></i> ' . $this->l('Webhook Integration');
        $html .= '</div><div class="panel-body">';

        $html .= '<p class="help-block">' . $this->l('Use webhooks to integrate WhatsApp notifications with external systems (Zapier, Make.com, n8n, etc.)') . '</p>';

        $html .= '<div class="alert alert-info">';
        $html .= '<strong>' . $this->l('Webhook URL:') . '</strong><br>';
        $html .= '<code style="background: #f5f5f5; padding: 10px; display: block; margin-top: 10px; word-break: break-all;">' . $webhookUrl . '</code>';
        $html .= '<button type="button" class="btn btn-default btn-sm" style="margin-top: 10px;" onclick="navigator.clipboard.writeText(\'' . $webhookUrl . '\'); alert(\'' . $this->l('Webhook URL copied!') . '\');">';
        $html .= '<i class="icon-copy"></i> ' . $this->l('Copy URL');
        $html .= '</button>';
        $html .= '</div>';

        $html .= '<h4>' . $this->l('Webhook Events') . '</h4>';
        $html .= '<p>' . $this->l('The webhook will be triggered on these events:') . '</p>';
        $html .= '<ul>';
        $html .= '<li><strong>order.status_changed</strong> - ' . $this->l('When order status changes') . '</li>';
        $html .= '<li><strong>whatsapp.message_sent</strong> - ' . $this->l('When WhatsApp message is sent successfully') . '</li>';
        $html .= '<li><strong>whatsapp.message_failed</strong> - ' . $this->l('When WhatsApp message fails') . '</li>';
        $html .= '</ul>';

        $html .= '<h4>' . $this->l('Webhook Payload Example') . '</h4>';
        $html .= '<pre style="background: #f5f5f5; padding: 15px; border-radius: 4px; overflow-x: auto;">';
        $html .= htmlspecialchars(json_encode([
            'event' => 'whatsapp.message_sent',
            'timestamp' => date('Y-m-d H:i:s'),
            'data' => [
                'order_id' => 12345,
                'order_reference' => 'ABCDEFGH',
                'customer_name' => 'John Doe',
                'customer_phone' => '212612345678',
                'order_status' => 'Shipped',
                'message' => 'Your order ABCDEFGH has been shipped!',
                'success' => true
            ]
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $html .= '</pre>';

        // Test webhook form
        $html .= '<h4>' . $this->l('Test Webhook') . '</h4>';
        $html .= '<form method="post" action="' . $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name . '">';
        
        $html .= '<input type="hidden" name="token" value="' . Tools::getAdminTokenLite('AdminModules') . '">';
        $html .= '<input type="hidden" name="testWebhook" value="1">';

        $html .= '<div class="form-group">';
        $html .= '<label>' . $this->l('External Webhook URL (Optional)') . '</label>';
        $html .= '<input type="url" name="external_webhook_url" class="form-control" placeholder="https://your-server.com/webhook">';
        $html .= '<p class="help-block">' . $this->l('Enter an external URL to test webhook delivery (e.g., webhook.site, Zapier, Make.com)') . '</p>';
        $html .= '</div>';

        $html .= '<button type="submit" class="btn btn-primary"><i class="icon-send"></i> ' . $this->l('Send Test Webhook') . '</button>';
        $html .= '</form>';

        $html .= '</div></div>';

        return $html;
    }

    /**
     * Process Webhook Test
     *
     * @return string
     */
    private function processWebhookTest(): string
    {
        $externalUrl = Tools::getValue('external_webhook_url');

        $testPayload = [
            'event' => 'webhook.test',
            'timestamp' => date('Y-m-d H:i:s'),
            'data' => [
                'message' => 'This is a test webhook from WhatsApp Notifier',
                'module_version' => $this->version,
                'shop_name' => Configuration::get('PS_SHOP_NAME'),
            ]
        ];

        try {
            if (!empty($externalUrl)) {
                // Send to external URL
                $result = $this->sendWebhook($externalUrl, $testPayload);
                
                if ($result) {
                    return $this->displayConfirmation(
                        $this->l('Test webhook sent successfully to:') . ' ' . $externalUrl
                    );
                } else {
                    throw new Exception('Failed to send webhook to external URL');
                }
            } else {
                // Just show payload
                return $this->displayConfirmation(
                    $this->l('Test webhook payload:') . '<br><pre>' . 
                    htmlspecialchars(json_encode($testPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . 
                    '</pre>'
                );
            }
        } catch (Exception $e) {
            return $this->displayError(
                $this->l('Webhook test failed:') . ' ' . $e->getMessage()
            );
        }
    }

    /**
     * Send webhook to external URL
     *
     * @param string $url Webhook URL
     * @param array $payload Webhook payload
     * @return bool
     */
    private function sendWebhook(string $url, array $payload): bool
    {
        try {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'User-Agent: PrestaShop-WhatsApp-Notifier/' . $this->version
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode >= 200 && $httpCode < 300) {
                PrestaShopLogger::addLog(
                    'WhatsApp Notifier: Webhook sent successfully to ' . $url,
                    1,
                    null,
                    'WhatsAppNotifier'
                );
                return true;
            } else {
                throw new Exception('HTTP ' . $httpCode . ': ' . $response);
            }
        } catch (Exception $e) {
            PrestaShopLogger::addLog(
                'WhatsApp Notifier: Webhook failed - ' . $e->getMessage(),
                2,
                null,
                'WhatsAppNotifier'
            );
            return false;
        }
    }

    /**
     * Trigger webhook on order status change
     *
     * @param Order $order
     * @param Customer $customer
     * @param OrderState $orderState
     * @param string $phone
     * @param string $message
     * @param bool $success
     */
    private function triggerWebhook(
        Order $order,
        Customer $customer,
        OrderState $orderState,
        string $phone,
        string $message,
        bool $success
    ): void {
        $webhookUrl = Configuration::get('WHATSAPP_WEBHOOK_URL');
        
        if (empty($webhookUrl)) {
            return; // No webhook configured
        }

        $payload = [
            'event' => $success ? 'whatsapp.message_sent' : 'whatsapp.message_failed',
            'timestamp' => date('Y-m-d H:i:s'),
            'data' => [
                'order_id' => (int) $order->id,
                'order_reference' => $order->reference,
                'customer_id' => (int) $customer->id,
                'customer_name' => $customer->firstname . ' ' . $customer->lastname,
                'customer_email' => $customer->email,
                'customer_phone' => $phone,
                'order_status_id' => (int) $orderState->id,
                'order_status' => $orderState->name[$this->context->language->id],
                'order_total' => $order->total_paid,
                'order_currency' => $order->id_currency,
                'message' => $message,
                'success' => $success,
                'shop_id' => (int) $this->context->shop->id,
                'shop_name' => Configuration::get('PS_SHOP_NAME'),
            ]
        ];

        $this->sendWebhook($webhookUrl, $payload);
    }
    /**
     * Hook: Display WhatsApp chat in order page
     *
     * @param array $params
     *
     * @return string
     */
    public function hookDisplayAdminOrderLeft(array $params): string
    {
        if (!isset($params['id_order'])) {
            return '';
        }

        $idOrder = (int) $params['id_order'];
        $order = new Order($idOrder);

        if (!Validate::isLoadedObject($order)) {
            return '';
        }

        $customer = new Customer((int) $order->id_customer);
        $address  = new Address((int) $order->id_address_delivery);
        $phone    = $this->formatPhoneNumber(
            $address->phone_mobile ?: $address->phone,
            $address
        );

        $conversationManager = new ConversationManager();
        $messages = $conversationManager->getConversation($idOrder);
        $stats    = $conversationManager->getConversationStats($idOrder);

        // Mark as read when admin views
        $conversationManager->markConversationAsRead($idOrder);

        $this->context->smarty->assign([
            'id_order'       => $idOrder,
            'customer_name'  => $customer->firstname . ' ' . $customer->lastname,
            'customer_phone' => $phone ? ('+' . ltrim($phone, '+')) : '',
            'messages'       => $messages,
            'stats'          => $stats,
            'module_dir'     => $this->_path,
            'ajax_url'       => $this->context->link->getModuleLink($this->name, 'ajax'),
            'admin_token'    => $this->generateChatToken((int) $this->context->employee->id),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/chat_box.tpl');
    }

    /**
     * Hook: PrestaShop 8 Symfony order page — side panel
     */
    public function hookDisplayAdminOrderSide(array $params): string
    {
        return $this->hookDisplayAdminOrderLeft($params);
    }

    /**
     * Hook: Load CSS/JS assets in admin pages
     */
    public function hookActionAdminControllerSetMedia()
    {
        // Only load on order pages
        $controller = Tools::getValue('controller');
        $route = Tools::getValue('_route');

        $isOrderPage = ($controller === 'AdminOrders' && Tools::getValue('vieworder'))
            || strpos($route ?? '', 'admin_orders_view') !== false
            || (isset($_SERVER['REQUEST_URI']) && preg_match('/\/sell\/orders\/\d+/', $_SERVER['REQUEST_URI']));

        if ($isOrderPage) {
            $this->context->controller->addCSS($this->_path . 'views/css/chat.css');
            $this->context->controller->addJS($this->_path . 'views/js/chat.js');
        }
    }

    /**
     * Get or generate a persistent secret key for chat authentication.
     */
    public static function getChatSecret(): string
    {
        $secret = Configuration::get('WHATSAPP_MODULE_SECRET');
        if (empty($secret)) {
            $secret = bin2hex(random_bytes(32));
            Configuration::updateValue('WHATSAPP_MODULE_SECRET', $secret);
        }
        return $secret;
    }

    /**
     * Generate a secure HMAC token for admin chat access.
     * Format: {id_employee}:{hmac_signature}
     */
    public function generateChatToken(int $idEmployee): string
    {
        $secret    = self::getChatSecret();
        $signature = hash_hmac('sha256', (string) $idEmployee, $secret);
        return $idEmployee . ':' . $signature;
    }
}
