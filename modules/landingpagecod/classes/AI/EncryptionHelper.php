<?php
/**
 * Symmetric encryption for API keys (AES-256-CBC).
 * Uses PrestaShop's _COOKIE_KEY_ as the encryption key derivation seed.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class EncryptionHelper
{
    const CIPHER = 'aes-256-cbc';

    private static function getKey()
    {
        return hash('sha256', _COOKIE_KEY_ . '|landingpagecod-ai|', true);
    }

    public static function encrypt($plaintext)
    {
        if ($plaintext === null || $plaintext === '') {
            return '';
        }
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length(self::CIPHER));
        $cipher = openssl_encrypt((string) $plaintext, self::CIPHER, self::getKey(), OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            return '';
        }
        return base64_encode($iv . $cipher);
    }

    public static function decrypt($encoded)
    {
        if ($encoded === null || $encoded === '') {
            return '';
        }
        $raw = base64_decode((string) $encoded, true);
        if ($raw === false) {
            return '';
        }
        $ivLen = openssl_cipher_iv_length(self::CIPHER);
        if (strlen($raw) <= $ivLen) {
            return '';
        }
        $iv = substr($raw, 0, $ivLen);
        $cipher = substr($raw, $ivLen);
        $plain = openssl_decrypt($cipher, self::CIPHER, self::getKey(), OPENSSL_RAW_DATA, $iv);
        return $plain === false ? '' : $plain;
    }

    /**
     * Mask an API key for display: keeps first 4 + last 4 chars.
     */
    public static function mask($key)
    {
        if (empty($key) || !is_string($key)) {
            return '';
        }
        $len = strlen($key);
        if ($len <= 8) {
            return str_repeat('•', $len);
        }
        return substr($key, 0, 4) . str_repeat('•', max(8, $len - 8)) . substr($key, -4);
    }
}
