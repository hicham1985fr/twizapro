<?php
/**
 * Wasender API Provider
 *
 * Sends WhatsApp messages via the Wasender HTTP API.
 *
 * Auth   : Bearer token in Authorization header.
 * Payload: { "to": "+212...", "text": "..." }
 *
 * On every failure the method throws an Exception so that the caller's
 * catch-block can surface the real error to the admin / logs.
 * (GenericHTTPProvider follows the same pattern.)
 *
 * @author    Your Company
 * @copyright 2025
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__DIR__) . '/WhatsAppProviderInterface.php';

class WasenderAPIProvider implements WhatsAppProviderInterface
{
    /** @var string */
    private string $apiUrl;

    /** @var string */
    private string $token;

    /** @var int  cURL connect + read timeout in seconds */
    private const TIMEOUT = 30;

    /**
     * Status values that count as "message accepted" from Wasender.
     * Extend the list if your Wasender plan returns other success tokens.
     *
     * @var string[]
     */
    private const SUCCESS_STATUSES = ['success', 'sent', 'ok', 'delivered', 'queued'];

    public function __construct()
    {
        $this->apiUrl = Configuration::get('WASENDER_API_URL');
        $this->token  = Configuration::get('WASENDER_TOKEN');
    }

    // ────────────────────────────────────────────────────────────────────
    // WhatsAppProviderInterface
    // ────────────────────────────────────────────────────────────────────

    /**
     * Send a single WhatsApp message.
     *
     * @param string $phone   E.164 number (with or without leading +)
     * @param string $message Plain-text body
     *
     * @return bool  true on success
     *
     * @throws Exception  On every failure path — message describes the problem.
     */
    public function sendMessage(string $phone, string $message): bool
    {
        if (!$this->validateConfiguration()) {
            throw new Exception('Invalid configuration: check Wasender API URL and Token.');
        }

        $payload = [
            'to'   => $this->sanitizePhone($phone),
            'text' => $message,
        ];

        // makeRequest throws on connection / HTTP errors
        $response     = $this->makeRequest($payload);
        $responseData = json_decode($response, true);

        if (WhatsAppNotifier::isDebugLog()) {
            PrestaShopLogger::addLog(
                'Wasender Provider: Response — ' . $response,
                1, null, 'WhatsAppNotifier'
            );
        }

        // ── explicit success ──────────────────────────────────────
        if (isset($responseData['status'])
            && in_array(strtolower((string) $responseData['status']), self::SUCCESS_STATUSES, true)
        ) {
            return true;
        }

        if (isset($responseData['success']) && $responseData['success'] === true) {
            return true;
        }

        // ── HTTP 200 but no recognised success key and no error key
        //    → treat as success (uncomment in production once you have
        //      confirmed the exact response shape from your Wasender plan)
        // if (!isset($responseData['error']) && !isset($responseData['status'])) {
        //     return true;
        // }

        // ── everything else is a failure ─────────────────────────
        $errorMessage = $responseData['error']
            ?? $responseData['message']
            ?? $responseData['reason']
            ?? ('Unknown error. Raw response: ' . $response);

        throw new Exception($errorMessage);
    }

    /**
     * @return bool
     */
    public function validateConfiguration(): bool
    {
        if (empty($this->apiUrl) || !filter_var($this->apiUrl, FILTER_VALIDATE_URL)) {
            return false;
        }

        return !empty($this->token);
    }

    /**
     * @return string
     */
    public function getName(): string
    {
        return 'Wasender API';
    }

    // ────────────────────────────────────────────────────────────────────
    // HTTP transport
    // ────────────────────────────────────────────────────────────────────

    /**
     * Execute the POST request via cURL.
     *
     * @param array $payload  Will be JSON-encoded.
     *
     * @return string  Raw response body on HTTP 2xx.
     *
     * @throws Exception  On cURL error or HTTP >= 400.
     */
    private function makeRequest(array $payload): string
    {
        if (!function_exists('curl_init')) {
            throw new Exception('cURL extension is not available on this server.');
        }

        $jsonPayload = json_encode($payload);

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL             => $this->apiUrl,
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_POST            => true,
            CURLOPT_POSTFIELDS      => $jsonPayload,
            CURLOPT_HTTPHEADER      => [
                'Authorization: Bearer ' . $this->token,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT         => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT  => 10,
            CURLOPT_SSL_VERIFYPEER  => true,
            CURLOPT_SSL_VERIFYHOST  => 2,
        ]);

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        // ── full-detail log (debug only — contains phone + message) ───
        if (WhatsAppNotifier::isDebugLog()) {
            PrestaShopLogger::addLog(
                'Wasender Provider: HTTP=' . $httpCode
                . ' | URL='      . $this->apiUrl
                . ' | Payload='  . $jsonPayload
                . ' | Response=' . $response
                . ' | cURL_err=' . $curlError,
                1, null, 'WhatsAppNotifier'
            );
        }

        if ($curlError) {
            // Non-sensitive failure marker (no payload/response).
            PrestaShopLogger::addLog(
                'Wasender Provider: connection error',
                3, null, 'WhatsAppNotifier'
            );
            throw new Exception('cURL error: ' . $curlError);
        }

        if ($httpCode >= 400) {
            PrestaShopLogger::addLog(
                'Wasender Provider: HTTP error ' . $httpCode,
                3, null, 'WhatsAppNotifier'
            );
            throw new Exception('HTTP ' . $httpCode . ': ' . $response);
        }

        return (string) $response;
    }

    // ────────────────────────────────────────────────────────────────────
    // Helpers
    // ────────────────────────────────────────────────────────────────────

    /**
     * Strip everything except digits and a leading +, then ensure leading +.
     *
     * @param string $phone
     *
     * @return string  E.164-style number
     */
    private function sanitizePhone(string $phone): string
    {
        $phone = preg_replace('/[^0-9+]/', '', $phone);

        if (substr($phone, 0, 1) !== '+') {
            $phone = '+' . $phone;
        }

        return $phone;
    }
}
