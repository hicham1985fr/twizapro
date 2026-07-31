<?php
/**
 * Generic HTTP Provider
 *
 * A flexible WhatsApp provider that allows custom HTTP endpoint configuration.
 * Supports custom headers and payload mapping for integration with any HTTP-based WhatsApp API.
 *
 * @author    Your Company
 * @copyright 2025
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__DIR__) . '/WhatsAppProviderInterface.php';

class GenericHTTPProvider implements WhatsAppProviderInterface
{
    /**
     * @var string API endpoint URL
     */
    private string $apiUrl;

    /**
     * @var array Custom HTTP headers
     */
    private array $headers;

    /**
     * @var array Payload field mapping
     */
    private array $payloadMapping;

    /**
     * @var int Request timeout in seconds
     */
    private const TIMEOUT = 30;

    /**
     * Constructor
     */
    public function __construct()
    {
        $this->apiUrl = Configuration::get('GENERIC_API_URL');
        
        // Parse headers from JSON
        $headersJson = Configuration::get('GENERIC_HEADERS');
        $this->headers = $this->parseJson($headersJson, []);

        // Parse payload mapping from JSON
        $mappingJson = Configuration::get('GENERIC_PAYLOAD_MAPPING');
        $this->payloadMapping = $this->parseJson($mappingJson, [
            'phone' => '{phone}',
            'message' => '{message}',
        ]);
    }

    /**
     * {@inheritdoc}
     *
     * Throws on every failure path (consistent with WasenderAPIProvider) so the
     * caller can record the send as failed instead of mistakenly marking it sent.
     *
     * @throws Exception On invalid configuration, connection error or HTTP >= 400.
     */
    public function sendMessage(string $phone, string $message): bool
    {
        if (!$this->validateConfiguration()) {
            PrestaShopLogger::addLog(
                'Generic Provider: Invalid configuration',
                3,
                null,
                'WhatsAppNotifier'
            );
            throw new Exception('Invalid configuration: check Generic API URL and payload mapping.');
        }

        $payload = $this->buildPayload($phone, $message);
        $headers = $this->buildHeaders();

        // makeRequest throws on connection / HTTP errors
        $response = $this->makeRequest($payload, $headers);

        // Log response only in debug mode (may contain customer data)
        if (WhatsAppNotifier::isDebugLog()) {
            PrestaShopLogger::addLog(
                'Generic Provider: Response - ' . $response,
                1,
                null,
                'WhatsAppNotifier'
            );
        }

        // Success: any 2xx response (makeRequest already rejected >= 400).
        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function validateConfiguration(): bool
    {
        if (empty($this->apiUrl) || !filter_var($this->apiUrl, FILTER_VALIDATE_URL)) {
            return false;
        }

        if (empty($this->payloadMapping)) {
            return false;
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return 'Generic HTTP Provider';
    }

    /**
     * Build payload from mapping
     *
     * @param string $phone
     * @param string $message
     *
     * @return array
     */
    private function buildPayload(string $phone, string $message): array
    {
        $payload = [];

        foreach ($this->payloadMapping as $key => $template) {
            // Replace placeholders
            $value = str_replace(
                ['{phone}', '{message}'],
                [$phone, $message],
                $template
            );

            // Support nested keys using dot notation (e.g., "data.phone")
            $this->setNestedValue($payload, $key, $value);
        }

        return $payload;
    }

    /**
     * Build HTTP headers array
     *
     * @return array
     */
    private function buildHeaders(): array
    {
        $headers = ['Content-Type: application/json'];

        foreach ($this->headers as $key => $value) {
            $headers[] = $key . ': ' . $value;
        }

        return $headers;
    }

    /**
     * Make HTTP request using cURL
     *
     * @param array $payload
     * @param array $headers
     *
     * @return string Response body on HTTP 2xx.
     *
     * @throws Exception On missing cURL, connection error or HTTP >= 400.
     */
    private function makeRequest(array $payload, array $headers): string
    {
        if (!function_exists('curl_init')) {
            throw new Exception('cURL extension is not available on this server.');
        }

        $jsonPayload = json_encode($payload);

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL            => $this->apiUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST          => true,
            CURLOPT_POSTFIELDS    => $jsonPayload,
            CURLOPT_HTTPHEADER    => $headers,
            CURLOPT_TIMEOUT       => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response  = curl_exec($ch);
        $httpCode  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        // Full details (payload/response) only in debug mode.
        if (WhatsAppNotifier::isDebugLog()) {
            PrestaShopLogger::addLog(
                'Generic Provider: HTTP=' . $httpCode .
                ' | URL=' . $this->apiUrl .
                ' | Payload=' . $jsonPayload .
                ' | Response=' . $response .
                ' | Error=' . $curlError,
                1,
                null,
                'WhatsAppNotifier'
            );
        }

        if ($curlError) {
            PrestaShopLogger::addLog(
                'Generic Provider: connection error',
                3,
                null,
                'WhatsAppNotifier'
            );
            throw new Exception('cURL error: ' . $curlError);
        }

        if ($httpCode >= 400) {
            PrestaShopLogger::addLog(
                'Generic Provider: HTTP error ' . $httpCode,
                3,
                null,
                'WhatsAppNotifier'
            );
            throw new Exception('HTTP ' . $httpCode . ': ' . $response);
        }

        return (string) $response;
    }

    /**
     * Parse JSON string safely
     *
     * @param string $json
     * @param mixed  $default
     *
     * @return mixed
     */
    private function parseJson(string $json, $default)
    {
        if (empty($json)) {
            return $default;
        }

        $decoded = json_decode($json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            PrestaShopLogger::addLog(
                'Generic Provider: JSON parse error - ' . json_last_error_msg(),
                2,
                null,
                'WhatsAppNotifier'
            );
            return $default;
        }

        return $decoded;
    }

    /**
     * Set nested array value using dot notation
     *
     * @param array  &$array
     * @param string $key
     * @param mixed  $value
     *
     * @return void
     */
    private function setNestedValue(array &$array, string $key, $value): void
    {
        $keys = explode('.', $key);
        $current = &$array;

        foreach ($keys as $i => $k) {
            if ($i === count($keys) - 1) {
                $current[$k] = $value;
            } else {
                if (!isset($current[$k]) || !is_array($current[$k])) {
                    $current[$k] = [];
                }
                $current = &$current[$k];
            }
        }
    }
}
