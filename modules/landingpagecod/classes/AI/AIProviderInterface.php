<?php
/**
 * AI Provider Interface — contract for all AI providers.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

interface AIProviderInterface
{
    /**
     * Return provider's unique key (e.g. 'gemini', 'openai').
     */
    public function getKey();

    /**
     * Return human-readable name (e.g. 'Google Gemini').
     */
    public function getDisplayName();

    /**
     * Return list of supported model names.
     * @return array<string>
     */
    public function getAvailableModels();

    /**
     * Send a chat-style prompt and return the raw text response.
     *
     * @param string $systemPrompt System / instruction prompt.
     * @param string $userPrompt   User prompt.
     * @param array  $options      ['model' => '...', 'temperature' => 0.7, 'max_tokens' => 2000, 'json_mode' => true]
     * @return array ['success' => bool, 'text' => string, 'tokens_in' => int, 'tokens_out' => int, 'error' => string|null]
     */
    public function chat($systemPrompt, $userPrompt, array $options = []);

    /**
     * Quick connectivity test.
     * @return array ['success' => bool, 'message' => string]
     */
    public function testConnection();
}
