<?php
/**
 * Google Gemini provider — generativelanguage.googleapis.com
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/../AbstractAIProvider.php';

class GeminiProvider extends AbstractAIProvider
{
    public function getKey()
    {
        return 'gemini';
    }

    public function getDisplayName()
    {
        return 'Google Gemini';
    }

    public function getAvailableModels()
    {
        return [
            'gemini-2.5-flash',
            'gemini-2.5-flash-lite',
            'gemini-2.5-pro',
            'gemini-2.0-flash',
        ];
    }

    protected function getDefaultModel()
    {
        return 'gemini-2.5-flash';
    }

    public function chat($systemPrompt, $userPrompt, array $options = [])
    {
        if (empty($this->apiKey)) {
            return ['success' => false, 'text' => '', 'tokens_in' => 0, 'tokens_out' => 0, 'error' => 'API key not configured'];
        }

        $model = $options['model'] ?? $this->model;
        $temperature = isset($options['temperature']) ? (float) $options['temperature'] : 0.8;
        $maxTokens = isset($options['max_tokens']) ? (int) $options['max_tokens'] : 4096;
        $jsonMode = !empty($options['json_mode']);

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($model) . ':generateContent?key=' . rawurlencode($this->apiKey);

        $payload = [
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
            ],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxTokens,
            ],
        ];

        if (!empty($systemPrompt)) {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemPrompt]],
            ];
        }

        if ($jsonMode) {
            $payload['generationConfig']['responseMimeType'] = 'application/json';
        }

        $headers = ['Content-Type: application/json'];

        $resp = $this->httpPost($url, $headers, $payload);

        if (!$resp['success']) {
            $errMsg = 'HTTP ' . $resp['status'];
            if ($resp['error']) {
                $errMsg .= ': ' . $resp['error'];
            } elseif ($resp['body']) {
                $decoded = json_decode($resp['body'], true);
                if (isset($decoded['error']['message'])) {
                    $errMsg .= ': ' . $decoded['error']['message'];
                } else {
                    $errMsg .= ': ' . substr($resp['body'], 0, 200);
                }
            }
            return ['success' => false, 'text' => '', 'tokens_in' => 0, 'tokens_out' => 0, 'error' => $errMsg];
        }

        $data = json_decode($resp['body'], true);
        if (!is_array($data)) {
            return ['success' => false, 'text' => '', 'tokens_in' => 0, 'tokens_out' => 0, 'error' => 'Invalid JSON response'];
        }

        $text = '';
        if (isset($data['candidates'][0]['content']['parts'])) {
            foreach ($data['candidates'][0]['content']['parts'] as $part) {
                if (isset($part['text'])) {
                    $text .= $part['text'];
                }
            }
        }

        if ($text === '') {
            $reason = $data['candidates'][0]['finishReason'] ?? 'unknown';
            return ['success' => false, 'text' => '', 'tokens_in' => 0, 'tokens_out' => 0, 'error' => 'Empty response (reason: ' . $reason . ')'];
        }

        return [
            'success'   => true,
            'text'      => $text,
            'tokens_in' => (int) ($data['usageMetadata']['promptTokenCount'] ?? 0),
            'tokens_out'=> (int) ($data['usageMetadata']['candidatesTokenCount'] ?? 0),
            'error'     => null,
        ];
    }
}
