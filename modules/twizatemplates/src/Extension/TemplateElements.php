<?php
/**
 * TWIZA Templates — the element providers other modules registered, asked
 * once per request.
 *
 * NO ANSWER IS NOT AN EMPTY ANSWER (the rule of twizauniverse's Partners and
 * twizakeywords' sources): a module registered on the hook that did not
 * answer makes the set INCOMPLETE, and the screen says so instead of showing
 * an empty list of badges as if there were none.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Extension;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TemplateElements
{
    public const HOOK = 'actionTwizaTemplateElements';

    /** @var array<string, TemplateElementProvider>|null */
    private static $providers = null;

    /** @var bool */
    private static $complete = false;

    /** @return array<string, TemplateElementProvider> keyed by key() */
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
                if ($provider instanceof TemplateElementProvider && preg_match('~^[a-z][a-z0-9_]{1,30}$~', $provider->key()) === 1) {
                    self::$providers[$provider->key()] = $provider;
                    $mine = true;
                }
            }

            $answered += $mine ? 1 : 0;
        }

        ksort(self::$providers);
        self::$complete = !$failed && $answered >= self::registered();

        return self::$providers;
    }

    public static function get(string $key): ?TemplateElementProvider
    {
        return self::all()[$key] ?? null;
    }

    /** Every module registered on the hook answered (none registered is complete too). */
    public static function complete(): bool
    {
        self::all();

        return self::$complete;
    }

    /** For tests: forget what was asked. */
    public static function reset(): void
    {
        self::$providers = null;
        self::$complete = false;
    }

    private static function registered(): int
    {
        $idHook = (int) \Hook::getIdByName(self::HOOK);

        if ($idHook < 1) {
            return 0;
        }

        return (int) \Db::getInstance()->getValue('SELECT COUNT(DISTINCT hm.`id_module`)
            FROM `' . _DB_PREFIX_ . 'hook_module` hm
            JOIN `' . _DB_PREFIX_ . 'module` m ON m.`id_module` = hm.`id_module` AND m.`active` = 1
            WHERE hm.`id_hook` = ' . $idHook);
    }
}
