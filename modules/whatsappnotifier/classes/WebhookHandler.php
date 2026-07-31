<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/ConversationManager.php';

class WebhookHandler
{
    private ConversationManager $conversationManager;

    public function __construct()
    {
        $this->conversationManager = new ConversationManager();
    }

    /**
     * Process incoming webhook payload from Wasender.
     *
     * Wasender format:
     * {
     *   "event": "messages.received",
     *   "timestamp": 1633456789,
     *   "data": {
     *     "messages": {
     *       "key": {
     *         "id": "3EB0X123456789",
     *         "fromMe": false,
     *         "remoteJid": "[email protected]"
     *       },
     *       "messageBody": "Hello",
     *       "message": { "conversation": "Hello" }
     *     }
     *   }
     * }
     */
    public function processIncomingMessage(array $payload): array
    {
        if (WhatsAppNotifier::isDebugLog()) {
            PrestaShopLogger::addLog(
                'WhatsApp Webhook received: ' . json_encode($payload),
                1, null, 'WhatsAppNotifier'
            );
        }

        // Handle Wasender test/ping events — always return 200
        $event = $payload['event'] ?? '';
        if (in_array($event, ['webhook.test', 'contacts.update', 'chats.update', 'connection.update'])) {
            return ['success' => true, 'skipped' => 'event type: ' . $event];
        }

        // Extract data from Wasender format
        $parsed = $this->parseWasenderPayload($payload);

        if (!$parsed) {
            // Fallback: try simple/generic format {from, text, id}
            $parsed = $this->parseGenericPayload($payload);
        }

        if (!$parsed) {
            PrestaShopLogger::addLog(
                'WhatsApp Webhook: Could not parse payload for event: ' . $event,
                3, null, 'WhatsAppNotifier'
            );
            return ['success' => false, 'error' => 'Unrecognized payload format'];
        }

        // Skip outgoing messages (fromMe)
        if ($parsed['from_me']) {
            return ['success' => true, 'skipped' => 'outgoing message'];
        }

        $phone      = $this->normalizePhone($parsed['phone']);
        $messageText = $parsed['text'];
        $messageId   = $parsed['message_id'];

        if (empty($phone) || empty($messageText)) {
            return ['success' => false, 'error' => 'Missing phone or text'];
        }

        // Find order by phone — try conversation history first, then address book
        $idOrder = $this->conversationManager->findRecentOrderByPhone($phone);

        if (!$idOrder) {
            $idOrder = $this->findOrderByAddressPhone($phone);
        }

        if (!$idOrder) {
            PrestaShopLogger::addLog(
                'WhatsApp Webhook: No order found for phone ' . $phone,
                2, null, 'WhatsAppNotifier'
            );
            return ['success' => false, 'error' => 'No order found for this phone'];
        }

        $order = new Order((int) $idOrder);
        if (!Validate::isLoadedObject($order)) {
            return ['success' => false, 'error' => 'Order not found'];
        }

        $saved = $this->conversationManager->saveMessage(
            $idOrder,
            (int) $order->id_customer,
            $phone,
            $messageText,
            'incoming',
            'customer',
            null,
            $messageId,
            'delivered'
        );

        if ($saved) {
            PrestaShopLogger::addLog(
                'WhatsApp Webhook: Message saved (id=' . $saved . ') for order #' . $idOrder,
                1, null, 'WhatsAppNotifier'
            );
            return ['success' => true, 'id' => $saved];
        }

        return ['success' => false, 'error' => 'Failed to save message'];
    }

    /**
     * Parse Wasender webhook payload
     */
    private function parseWasenderPayload(array $payload): ?array
    {
        // Check event type
        $event = $payload['event'] ?? '';
        if (!in_array($event, ['messages.received', 'messages.upsert', 'personal.message.received'])) {
            return null;
        }

        $messages = $payload['data']['messages'] ?? null;
        if (!$messages) {
            return null;
        }

        $key = $messages['key'] ?? [];

        // Wasender uses LID addressing mode — remoteJid may be LID format (not a real phone).
        // Priority: cleanedSenderPn > senderPn > remoteJid (only if @s.whatsapp.net)
        $phone = '';

        // Best source: cleanedSenderPn (pure digits)
        if (!empty($key['cleanedSenderPn'])) {
            $phone = preg_replace('/[^0-9]/', '', $key['cleanedSenderPn']);
        }

        // Fallback: senderPn (JID format with @s.whatsapp.net)
        if (empty($phone) && !empty($key['senderPn'])) {
            $phone = $this->extractPhoneFromJid($key['senderPn']);
        }

        // Last resort: remoteJid only if it's a real phone (not @lid)
        if (empty($phone)) {
            $remoteJid = $key['remoteJid'] ?? '';
            if (strpos($remoteJid, '@s.whatsapp.net') !== false) {
                $phone = $this->extractPhoneFromJid($remoteJid);
            }
        }

        // Message text
        $text = $messages['messageBody']
            ?? $messages['message']['conversation']
            ?? $messages['message']['extendedTextMessage']['text']
            ?? '';

        return [
            'phone'      => $phone,
            'text'       => $text,
            'message_id' => $key['id'] ?? null,
            'from_me'    => (bool) ($key['fromMe'] ?? false),
        ];
    }

    /**
     * Parse generic/simple webhook format: {from, text, id}
     */
    private function parseGenericPayload(array $payload): ?array
    {
        if (!isset($payload['from']) || !isset($payload['text'])) {
            return null;
        }

        return [
            'phone'      => $payload['from'],
            'text'       => $payload['text'],
            'message_id' => $payload['id'] ?? null,
            'from_me'    => false,
        ];
    }

    /**
     * Validate webhook signature.
     * Wasender sends the secret key directly in X-Webhook-Signature header.
     *
     * Fail-closed: inbound requests are rejected unless a secret is configured
     * AND a matching signature is supplied. Unsigned webhooks are never accepted.
     */
    public function validateSignature(string $rawBody, ?string $signature): bool
    {
        $secret = Configuration::get('WHATSAPP_WEBHOOK_SECRET');

        // Fail-closed: no secret configured → reject every inbound request.
        if (empty($secret)) {
            return false;
        }

        // Secret configured but no signature sent → reject (no unsigned webhooks).
        if (empty($signature)) {
            return false;
        }

        // Wasender: direct comparison of secret key
        if (hash_equals($secret, $signature)) {
            return true;
        }

        // Fallback: HMAC comparison for other providers
        $computed = hash_hmac('sha256', $rawBody, $secret);
        return hash_equals($computed, $signature);

    }

    /**
     * Extract phone number from JID format: "[email protected]" → "212661982932"
     */
    private function extractPhoneFromJid(string $jid): string
    {
        $jid = str_replace(['@s.whatsapp.net', '@lid', '@g.us'], '', $jid);
        return preg_replace('/[^0-9]/', '', $jid);
    }

    /**
     * Normalize phone: ensure digits only with leading +
     */
    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9+]/', '', $phone);
        if (!empty($phone) && substr($phone, 0, 1) !== '+') {
            $phone = '+' . $phone;
        }
        return $phone;
    }

    /**
     * Find most recent order by matching phone in address book
     */
    private function findOrderByAddressPhone(string $phone): ?int
    {
        $cleanPhone = preg_replace('/[^0-9]/', '', $phone);
        if (empty($cleanPhone)) {
            return null;
        }

        // Try matching with different formats
        $phoneVariants = [
            $cleanPhone,
            '0' . substr($cleanPhone, -9),   // local format: 0661...
            '+' . $cleanPhone,
        ];

        $conditions = [];
        foreach ($phoneVariants as $variant) {
            $conditions[] = 'a.phone_mobile LIKE \'%' . pSQL($variant) . '\'';
            $conditions[] = 'a.phone LIKE \'%' . pSQL($variant) . '\'';
        }

        $sql = new DbQuery();
        $sql->select('o.id_order');
        $sql->from('orders', 'o');
        $sql->innerJoin('address', 'a', 'a.id_address = o.id_address_delivery');
        $sql->where('(' . implode(' OR ', $conditions) . ')');
        $sql->orderBy('o.date_add DESC');

        $result = Db::getInstance()->getValue($sql);

        return $result ? (int) $result : null;
    }
}
