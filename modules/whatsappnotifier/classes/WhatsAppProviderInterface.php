<?php
/**
 * WhatsApp Provider Interface
 *
 * This interface defines the contract that all WhatsApp providers must implement.
 * It ensures a consistent API across different provider implementations.
 *
 * @author    Your Company
 * @copyright 2025
 * @license   MIT
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

interface WhatsAppProviderInterface
{
    /**
     * Send a WhatsApp message to a phone number
     *
     * @param string $phone   The recipient's phone number (with country code)
     * @param string $message The message content to send
     *
     * @return bool True if message was sent successfully, false otherwise
     *
     * @throws Exception If there's a critical error during sending
     */
    public function sendMessage(string $phone, string $message): bool;

    /**
     * Validate provider configuration
     *
     * This method should verify that all required configuration values
     * are set and valid before attempting to send messages.
     *
     * @return bool True if configuration is valid, false otherwise
     */
    public function validateConfiguration(): bool;

    /**
     * Get the provider name
     *
     * @return string The human-readable name of the provider
     */
    public function getName(): string;
}
