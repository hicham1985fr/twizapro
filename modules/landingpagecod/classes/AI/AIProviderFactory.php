<?php
/**
 * AIProviderFactory — instantiates providers by key from saved config.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/AIConfig.php';
require_once dirname(__FILE__) . '/Providers/GeminiProvider.php';

class AIProviderFactory
{
    /**
     * Map of provider_key => className.
     * Add new providers here.
     */
    public static function getRegistry()
    {
        return [
            'gemini' => 'GeminiProvider',
            // 'openai'   => 'OpenAIProvider',
            // 'claude'   => 'ClaudeProvider',
            // 'groq'     => 'GroqProvider',
            // 'deepseek' => 'DeepSeekProvider',
        ];
    }

    /**
     * Instantiate a provider with its saved config.
     * @return AIProviderInterface|null
     */
    public static function make($providerKey)
    {
        $registry = self::getRegistry();
        if (!isset($registry[$providerKey])) {
            return null;
        }
        $config = AIConfig::getProvider($providerKey);
        $apiKey = $config ? $config['api_key'] : null;
        $model = $config ? $config['model'] : null;
        $endpoint = $config ? $config['endpoint'] : null;
        $className = $registry[$providerKey];
        return new $className($apiKey, $model, $endpoint);
    }

    /**
     * Get the default configured provider, ready to use.
     * @return AIProviderInterface|null
     */
    public static function makeDefault()
    {
        $config = AIConfig::getDefaultProvider();
        if (!$config) {
            return null;
        }
        return self::make($config['provider_key']);
    }

    /**
     * Make a provider instance for testing, without saving config.
     */
    public static function makeForTest($providerKey, $apiKey, $model = null, $endpoint = null)
    {
        $registry = self::getRegistry();
        if (!isset($registry[$providerKey])) {
            return null;
        }
        $className = $registry[$providerKey];
        return new $className($apiKey, $model, $endpoint);
    }
}
