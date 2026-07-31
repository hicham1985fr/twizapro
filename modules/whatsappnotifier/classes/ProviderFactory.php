<?php
/**
 * Provider Factory
 *
 * Factory class responsible for creating WhatsApp provider instances.
 * This class implements the Factory pattern to decouple provider instantiation
 * from the rest of the application.
 *
 * @author    Your Company
 * @copyright 2025
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/WhatsAppProviderInterface.php';
require_once __DIR__ . '/providers/WasenderAPIProvider.php';
require_once __DIR__ . '/providers/GenericHTTPProvider.php';

class ProviderFactory
{
    /**
     * Available providers registry
     *
     * @var array
     */
    private static array $providers = [
        'wasender' => WasenderAPIProvider::class,
        'generic' => GenericHTTPProvider::class,
    ];

    /**
     * Create a provider instance
     *
     * @param string $providerName Provider identifier
     *
     * @return WhatsAppProviderInterface
     *
     * @throws Exception If provider is not found or invalid
     */
    public static function create(string $providerName): WhatsAppProviderInterface
    {
        if (!isset(self::$providers[$providerName])) {
            throw new Exception('Unknown WhatsApp provider: ' . $providerName);
        }

        $className = self::$providers[$providerName];

        if (!class_exists($className)) {
            throw new Exception('Provider class not found: ' . $className);
        }

        $provider = new $className();

        if (!$provider instanceof WhatsAppProviderInterface) {
            throw new Exception('Provider must implement WhatsAppProviderInterface');
        }

        return $provider;
    }

    /**
     * Get list of available providers
     *
     * @return array Array of provider identifiers and names
     */
    public static function getAvailableProviders(): array
    {
        $providers = [];

        foreach (self::$providers as $id => $className) {
            try {
                $provider = new $className();
                $providers[$id] = $provider->getName();
            } catch (Exception $e) {
                PrestaShopLogger::addLog(
                    'ProviderFactory: Error loading provider ' . $id . ' - ' . $e->getMessage(),
                    2,
                    null,
                    'WhatsAppNotifier'
                );
            }
        }

        return $providers;
    }

    /**
     * Check if a provider exists
     *
     * @param string $providerName
     *
     * @return bool
     */
    public static function exists(string $providerName): bool
    {
        return isset(self::$providers[$providerName]);
    }

    /**
     * Register a new provider
     *
     * This method allows dynamic provider registration, enabling third-party
     * modules or custom implementations to add new providers at runtime.
     *
     * @param string $identifier Provider identifier (e.g., 'twilio', 'custom')
     * @param string $className  Fully qualified class name
     *
     * @return bool True if registered successfully
     *
     * @throws Exception If provider already exists or class is invalid
     */
    public static function register(string $identifier, string $className): bool
    {
        if (isset(self::$providers[$identifier])) {
            throw new Exception('Provider already registered: ' . $identifier);
        }

        if (!class_exists($className)) {
            throw new Exception('Provider class not found: ' . $className);
        }

        // Verify that the class implements the interface
        $reflection = new ReflectionClass($className);
        if (!$reflection->implementsInterface(WhatsAppProviderInterface::class)) {
            throw new Exception('Provider class must implement WhatsAppProviderInterface');
        }

        self::$providers[$identifier] = $className;

        return true;
    }
}
