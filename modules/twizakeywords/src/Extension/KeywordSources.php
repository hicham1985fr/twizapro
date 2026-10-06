<?php
/**
 * TWIZA Keywords — the source providers other modules registered, asked once
 * per request.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO ANSWER IS NOT AN EMPTY ANSWER (the rule twizauniverse's Partners   │
 * │  set). Read « the univers module is off » as « no product is in any    │
 * │  univers » and the engine takes every univers word out of every        │
 * │  product. So the engine plans NOTHING unless every module registered   │
 * │  on the hook answered.                                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Keywords\Extension;

use Twiza\Keywords\Domain\SourceType;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class KeywordSources
{
    public const HOOK = 'actionTwizaKeywordSources';

    /** @var KeywordSourceProvider[]|null */
    private static $providers = null;

    /** @var bool */
    private static $complete = false;

    /** @return KeywordSourceProvider[] */
    public static function all(): array
    {
        if (self::$providers !== null) {
            return self::$providers;
        }

        self::$providers = [];
        $failed = false;

        try {
            $answers = \Hook::exec(self::HOOK, [], null, true);
        } catch (\Throwable $e) {
            $answers = [];
            $failed = true;
        }

        $answered = 0;

        foreach (is_array($answers) ? $answers : [] as $answer) {
            $mine = false;

            foreach (is_array($answer) ? $answer : [$answer] as $provider) {
                if ($provider instanceof KeywordSourceProvider) {
                    self::$providers[] = $provider;
                    $mine = true;
                }
            }

            $answered += $mine ? 1 : 0;
        }

        self::$complete = !$failed && $answered >= self::registered();

        return self::$providers;
    }

    /** Every module registered on the hook answered (none registered is complete too). */
    public static function complete(): bool
    {
        self::all();

        return self::$complete;
    }

    /** @return array<string, string> type => name, for every provided kind */
    public static function types(int $idLang): array
    {
        $out = [];

        foreach (self::all() as $provider) {
            try {
                foreach ($provider->types($idLang) as $type => $name) {
                    if (SourceType::isValidProvided((string) $type) && !isset($out[$type])) {
                        $out[(string) $type] = (string) $name;
                    }
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return $out;
    }

    /** @return array<int, string> */
    public static function sources(string $type, int $idLang): array
    {
        $provider = self::providerOf($type, $idLang);

        try {
            return $provider ? $provider->sources($type, $idLang) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * id_product => [source key], for one provided kind. NULL when it cannot
     * be answered: the engine must not read that as « no member ».
     *
     * @param int[]      $sourceIds
     * @param int[]|null $productIds
     *
     * @return array<int, string[]>|null
     */
    public static function members(string $type, array $sourceIds, ?array $productIds): ?array
    {
        $provider = self::providerOf($type, 0);

        if ($provider === null) {
            return null;
        }

        try {
            $out = [];

            foreach ($provider->members($type, $sourceIds, $productIds) as $idProduct => $ids) {
                foreach ((array) $ids as $id) {
                    $out[(int) $idProduct][] = SourceType::key($type, (int) $id);
                }
            }

            return $out;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** For the tests, and for a process that registered a provider late. */
    public static function reset(?array $providers = null, bool $complete = true): void
    {
        self::$providers = $providers;
        self::$complete = $providers !== null && $complete;
    }

    private static function providerOf(string $type, int $idLang): ?KeywordSourceProvider
    {
        foreach (self::all() as $provider) {
            try {
                if (isset($provider->types($idLang > 0 ? $idLang : (int) \Configuration::get('PS_LANG_DEFAULT'))[$type])) {
                    return $provider;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    /** How many modules are registered on the hook, enabled or not. */
    private static function registered(): int
    {
        try {
            $idHook = (int) \Hook::getIdByName(self::HOOK);

            return $idHook > 0
                ? (int) \Db::getInstance()->getValue('SELECT COUNT(DISTINCT `id_module`) FROM `' . _DB_PREFIX_
                    . 'hook_module` WHERE `id_hook` = ' . $idHook)
                : 0;
        } catch (\Throwable $e) {
            return PHP_INT_MAX;
        }
    }
}
