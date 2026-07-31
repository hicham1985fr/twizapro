<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/../../classes/WebhookHandler.php';

class WhatsAppNotifierWebhookModuleFrontController extends ModuleFrontController
{
    /** @var bool Disable login requirement */
    public $auth = false;

    /** @var bool Enable SSL */
    public $ssl = true;

    /** @var bool Prevent template rendering */
    public $ajax = true;

    /** @var bool Prevent double execution */
    private static $processed = false;

    public function initContent()
    {
        // Only process once
        if (self::$processed) {
            return;
        }
        self::$processed = true;

        // Prevent any output buffering issues
        while (ob_get_level()) {
            ob_end_clean();
        }

        header('Content-Type: application/json');

        $rawBody = file_get_contents('php://input');

        if (WhatsAppNotifier::isDebugLog()) {
            PrestaShopLogger::addLog(
                'WhatsApp Webhook: Raw body length=' . strlen($rawBody),
                1, null, 'WhatsAppNotifier'
            );
        }

        if (empty($rawBody)) {
            http_response_code(400);
            die(json_encode(['error' => 'Empty body']));
        }

        $payload = json_decode($rawBody, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            die(json_encode(['error' => 'Invalid JSON: ' . json_last_error_msg()]));
        }

        $signature = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? null;

        // Never log the signature value itself — for some providers (e.g. Wasender)
        // it IS the shared secret. Log only its presence and the event name.
        if (WhatsAppNotifier::isDebugLog()) {
            PrestaShopLogger::addLog(
                'WhatsApp Webhook: signature=' . ($signature ? 'present' : 'NULL')
                . ', event=' . ($payload['event'] ?? 'unknown'),
                1, null, 'WhatsAppNotifier'
            );
        }

        $handler = new WebhookHandler();

        if (!$handler->validateSignature($rawBody, $signature)) {
            PrestaShopLogger::addLog(
                'WhatsApp Webhook: Invalid signature rejected',
                3, null, 'WhatsAppNotifier'
            );
            http_response_code(403);
            die(json_encode(['error' => 'Invalid signature']));
        }

        $result = $handler->processIncomingMessage($payload);

        if (WhatsAppNotifier::isDebugLog()) {
            PrestaShopLogger::addLog(
                'WhatsApp Webhook: Result=' . json_encode($result),
                1, null, 'WhatsAppNotifier'
            );
        }

        http_response_code($result['success'] ? 200 : 400);
        die(json_encode($result));
    }

    public function postProcess()
    {
        // Handled in initContent
    }
}
