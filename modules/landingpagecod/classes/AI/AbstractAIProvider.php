<?php
/**
 * AbstractAIProvider — shared HTTP/parsing logic.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/AIProviderInterface.php';

abstract class AbstractAIProvider implements AIProviderInterface
{
    /** @var string Decrypted API key */
    protected $apiKey;

    /** @var string Selected model */
    protected $model;

    /** @var string Optional custom endpoint */
    protected $endpoint;

    /** @var int HTTP timeout in seconds */
    protected $timeout = 60;

    public function __construct($apiKey = null, $model = null, $endpoint = null)
    {
        $this->apiKey = (string) $apiKey;
        $this->model = (string) $model ?: $this->getDefaultModel();
        $this->endpoint = $endpoint;
    }

    /**
     * Default model when none specified.
     */
    abstract protected function getDefaultModel();

    /**
     * Make a POST request returning [success, status, body, error].
     */
    protected function httpPost($url, array $headers, $body)
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => is_string($body) ? $body : json_encode($body),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'success' => ($response !== false && $status >= 200 && $status < 300),
            'status'  => $status,
            'body'    => $response,
            'error'   => $err ?: null,
        ];
    }

    /**
     * Return the first JSON object found in the text (for AI responses with markdown).
     */
    protected function extractJson($text)
    {
        if (!is_string($text)) {
            return null;
        }
        // Try direct decode first
        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }
        // Strip markdown ```json ... ``` blocks
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/i', $text, $m)) {
            $decoded = json_decode(trim($m[1]), true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        // Find first { ... } block
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $candidate = substr($text, $start, $end - $start + 1);
            $decoded = json_decode($candidate, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        return null;
    }

    public function testConnection()
    {
        try {
            $r = $this->chat(
                'You are a helpful assistant.',
                'Reply with the single word "OK".',
                ['max_tokens' => 5, 'temperature' => 0]
            );
            if (!empty($r['success']) && !empty($r['text'])) {
                return ['success' => true, 'message' => 'Connection OK. Response: ' . trim($r['text'])];
            }
            return ['success' => false, 'message' => $r['error'] ?: 'Unknown error'];
        } catch (\Throwable $t) {
            return ['success' => false, 'message' => $t->getMessage()];
        }
    }
}
