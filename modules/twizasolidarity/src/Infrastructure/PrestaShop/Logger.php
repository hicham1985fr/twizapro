<?php
/**
 * TWIZA Solidarity — technical logger.
 *
 * A thin wrapper over PrestaShopLogger, not a logging framework.
 *
 * Destination : PrestaShop's own log table, `<prefix>log`
 *               (Back Office -> Advanced Parameters -> Logs).
 * Retention   : governed by PrestaShop itself; this module never purges the log
 *               table and never writes log files of its own.
 *
 * Never logged: credentials, customer personal data, request payloads.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

class Logger
{
    /** PrestaShopLogger severity levels. */
    public const SEVERITY_INFO = 1;
    public const SEVERITY_WARNING = 2;
    public const SEVERITY_ERROR = 3;
    public const SEVERITY_CRITICAL = 4;

    /** Configuration key holding the minimum level actually written. */
    public const CFG_LEVEL = 'TS_LOG_LEVEL';

    /**
     * Keys whose value must never reach the log, whatever the context.
     *
     * @var string[]
     */
    private const REDACTED_KEYS = [
        'password', 'passwd', 'pass', 'secret', 'token', 'api_key', 'apikey',
        'authorization', 'auth', 'credential', 'private_key', 'cookie_key',
        'database_password', 'email', 'phone', 'address', 'firstname', 'lastname',
    ];

    private const REDACTION = '[redacted]';

    /** @var string */
    private $channel;

    public function __construct(string $channel = 'TwizaSolidarity')
    {
        $this->channel = $channel;
    }

    public function info(string $message, array $context = []): void
    {
        $this->log(self::SEVERITY_INFO, $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->log(self::SEVERITY_WARNING, $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->log(self::SEVERITY_ERROR, $message, $context);
    }

    public function critical(string $message, array $context = []): void
    {
        $this->log(self::SEVERITY_CRITICAL, $message, $context);
    }

    /**
     * Write one entry, if its severity reaches the configured threshold.
     */
    public function log(int $severity, string $message, array $context = []): void
    {
        if ($severity < $this->minimumSeverity()) {
            return;
        }

        $line = '[' . $this->channel . '] ' . $this->scrubText($message);

        if ($context !== []) {
            $line .= ' | ' . $this->formatContext($context);
        }

        /* Hard cap: the log column is finite and a runaway message helps nobody. */
        if (strlen($line) > 900) {
            $line = substr($line, 0, 897) . '...';
        }

        if (class_exists('\PrestaShopLogger')) {
            \PrestaShopLogger::addLog($line, $severity, null, $this->channel, 0, true);
        }
    }

    /**
     * Minimum severity actually persisted. Defaults to WARNING when the
     * configuration key is missing — the module must log usefully even before
     * (and after) its configuration exists.
     */
    private function minimumSeverity(): int
    {
        if (!class_exists('\Configuration')) {
            return self::SEVERITY_WARNING;
        }

        $configured = \Configuration::get(self::CFG_LEVEL);

        if ($configured === false || $configured === null || $configured === '') {
            return self::SEVERITY_WARNING;
        }

        $value = (int) $configured;

        if ($value < self::SEVERITY_INFO || $value > self::SEVERITY_CRITICAL) {
            return self::SEVERITY_WARNING;
        }

        return $value;
    }

    /**
     * Flatten a context array to `key=value` pairs, redacting sensitive keys and
     * refusing to serialise nested structures (which is how payloads leak).
     */
    private function formatContext(array $context): string
    {
        $parts = [];

        foreach ($context as $key => $value) {
            $key = (string) $key;

            if ($this->isSensitiveKey($key)) {
                $parts[] = $key . '=' . self::REDACTION;
                continue;
            }

            if (is_array($value) || is_object($value)) {
                $parts[] = $key . '=[' . (is_array($value) ? 'array:' . count($value) : 'object') . ']';
                continue;
            }

            if (is_bool($value)) {
                $parts[] = $key . '=' . ($value ? 'true' : 'false');
                continue;
            }

            if ($value === null) {
                $parts[] = $key . '=null';
                continue;
            }

            $parts[] = $key . '=' . $this->scrubText((string) $value);
        }

        return implode(' ', $parts);
    }

    private function isSensitiveKey(string $key): bool
    {
        $normalised = strtolower($key);

        foreach (self::REDACTED_KEYS as $needle) {
            if (strpos($normalised, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Remove values that look like credentials even when they arrive inside a
     * free-text message rather than as a context key.
     */
    public function scrubText(string $text): string
    {
        $patterns = [
            /* key=value / key: value / key => value for sensitive names */
            '/\b(' . implode('|', self::REDACTED_KEYS) . ')\b\s*(=>|=|:)\s*("[^"]*"|\'[^\']*\'|\S+)/i',
            /* anything resembling a DSN with credentials */
            '/\b[a-z]+:\/\/[^\s:@\/]+:[^\s@\/]+@/i',
        ];

        $replacements = [
            '$1$2' . self::REDACTION,
            '[redacted-dsn]@',
        ];

        $result = preg_replace($patterns, $replacements, $text);

        return $result === null ? $text : $result;
    }
}
