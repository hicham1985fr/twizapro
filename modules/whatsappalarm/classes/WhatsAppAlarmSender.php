<?php
/**
 * WhatsApp Alarm — Sender
 *
 * Self-contained cURL wrapper. Uses the alarm module's own API credentials
 * (WAALARM_API_TOKEN / WAALARM_API_URL) so that team notifications are sent
 * from a dedicated WhatsApp number, separate from the customer-facing one.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class WhatsAppAlarmSender
{
    /** @var string */
    private $apiUrl;

    /** @var string */
    private $token;

    private const TIMEOUT         = 20;
    private const CONNECT_TIMEOUT = 8;

    public function __construct()
    {
        // Use the alarm module's own credentials (set in its admin panel).
        $this->apiUrl = (string) Configuration::get('WAALARM_API_URL');
        $this->token  = (string) Configuration::get('WAALARM_API_TOKEN');
    }

    /**
     * Returns true when API credentials are present and well-formed.
     */
    public function isConfigured(): bool
    {
        return !empty($this->token)
            && !empty($this->apiUrl)
            && filter_var($this->apiUrl, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Send $message to every phone in $phones.
     * Phones must be in E.164 format: "+212612345678".
     *
     * @param  string[] $phones
     * @param  string   $message
     * @return array    Each entry: ['phone' => string, 'ok' => bool, 'error' => string|null]
     */
    public function sendToTeam(array $phones, string $message): array
    {
        $results = [];

        foreach ($phones as $phone) {
            $phone = $this->normalizePhone($phone);

            if (empty($phone)) {
                $results[] = ['phone' => $phone, 'ok' => false, 'error' => 'empty or invalid phone'];
                continue;
            }

            try {
                $this->post($phone, $message);
                $results[] = ['phone' => $phone, 'ok' => true, 'error' => null];
            } catch (Exception $e) {
                $results[] = ['phone' => $phone, 'ok' => false, 'error' => $e->getMessage()];
                PrestaShopLogger::addLog(
                    '[WhatsAppAlarm] Send failed to ' . $phone . ': ' . $e->getMessage(),
                    3,
                    null,
                    'WhatsAppAlarm'
                );
            }
        }

        return $results;
    }

    // ── Private helpers ───────────────────────────────────────────────────

    /**
     * Execute a single POST to the Wasender API.
     *
     * @throws Exception on cURL error or non-2xx / unsuccessful response
     */
    private function post(string $phone, string $text): void
    {
        $payload = json_encode(['to' => $phone, 'text' => $text]);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $this->apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->token,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            throw new Exception('cURL error: ' . $curlErr);
        }

        if ($httpCode >= 400) {
            throw new Exception('HTTP ' . $httpCode . ': ' . $response);
        }

        // Wasender returns {"success":true} or {"status":"sent|queued|ok|delivered"}
        $data = json_decode($response, true);

        $successFlag = isset($data['success']) && $data['success'] === true;
        $successStatus = isset($data['status'])
            && in_array(strtolower((string) $data['status']), ['success', 'sent', 'queued', 'ok', 'delivered']);

        if (!$successFlag && !$successStatus) {
            $errDetail = $data['error'] ?? $data['message'] ?? $data['reason'] ?? ('raw: ' . $response);
            throw new Exception((string) $errDetail);
        }
    }

    /**
     * Ensure a phone string is in E.164 format.
     * Strips spaces/dashes/parentheses; prepends "+" if missing.
     */
    private function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9+]/', '', trim($phone));

        if ($phone === '') {
            return '';
        }

        if ($phone[0] !== '+') {
            $phone = '+' . $phone;
        }

        // Must have at least 7 digits after "+"
        if (strlen($phone) < 8) {
            return '';
        }

        return $phone;
    }
}
