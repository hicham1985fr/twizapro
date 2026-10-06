<?php
/**
 * TWIZA Universe — the partner providers, asked once per request.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO ANSWER IS NOT AN EMPTY ANSWER.                                     │
 * │                                                                        │
 * │  The membership rule takes out what it no longer finds. Read « the     │
 * │  partner module is off » as « there are no partners » and the next    │
 * │  hourly run empties every univers. So the supply is NULL — unknown —  │
 * │  unless every module registered on the hook answered, and at least    │
 * │  one did; the engine does not run on NULL. The same silence makes a    │
 * │  place undeletable (« partners_unanswered »), never deletable.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Extension;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class Partners
{
    public const HOOK = 'actionTwizaUniversePartners';

    /** The usage label of a place whose partners could not be counted. */
    public const UNANSWERED = 'partners_unanswered';

    /** @var PartnerProvider[]|null */
    private static $providers = null;

    /** @var bool */
    private static $complete = false;

    /** @var array<int, array<string, int|string>>|false|null null = not asked yet, false = no full answer */
    private static $supply = null;

    /** @var array<int, array<string, int>>|false|null */
    private static $partners = null;

    /** @return PartnerProvider[] */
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
                if ($provider instanceof PartnerProvider) {
                    self::$providers[] = $provider;
                    $mine = true;
                }
            }

            $answered += $mine ? 1 : 0;
        }

        self::$complete = !$failed && $answered >= self::registered();

        return self::$providers;
    }

    /** Every module registered on the hook — on or off — answered, and one at least. */
    public static function ready(): bool
    {
        return self::all() !== [] && self::$complete;
    }

    /**
     * The public supply of every provider, or NULL when it cannot be known.
     *
     * @return array<int, array{id_product: int, id_partner: int, partner: string, id_region: int, id_province: int, id_city: int}>|null
     */
    public static function supply(): ?array
    {
        if (self::$supply === null) {
            self::$supply = self::collect('supply', ['id_product', 'id_partner', 'partner', 'id_region', 'id_province', 'id_city']);
        }

        return self::$supply ?: (self::$supply === [] ? [] : null);
    }

    /**
     * Every public partner of every provider, or NULL when it cannot be known.
     *
     * @return array<int, array{id_partner: int, id_region: int, id_province: int, id_city: int}>|null
     */
    public static function partners(): ?array
    {
        if (self::$partners === null) {
            self::$partners = self::collect('partners', ['id_partner', 'id_region', 'id_province', 'id_city']);
        }

        return self::$partners ?: (self::$partners === [] ? [] : null);
    }

    /**
     * Does this row stand in one of these places? A partner has no locality,
     * so a locality holds none; the country holds every one.
     *
     * @param array{id_region: int, id_province: int, id_city: int}  $row
     * @param array<int, array{level: string, id_place: int}>         $places
     */
    public static function standsIn(array $row, array $places): bool
    {
        foreach ($places as $p) {
            $id = (int) $p['id_place'];

            switch ((string) $p['level']) {
                case 'country':
                    return true;
                case 'region':
                    if ($id > 0 && (int) $row['id_region'] === $id) {
                        return true;
                    }
                    break;
                case 'province':
                    if ($id > 0 && (int) $row['id_province'] === $id) {
                        return true;
                    }
                    break;
                case 'city':
                    if ($id > 0 && (int) $row['id_city'] === $id) {
                        return true;
                    }
                    break;
            }
        }

        return false;
    }

    /**
     * One question to every provider. FALSE (not NULL, which means « not
     * asked yet ») when it cannot be answered in full.
     *
     * @param string[] $keys
     *
     * @return array<int, array<string, int|string>>|false
     */
    private static function collect(string $method, array $keys)
    {
        if (!self::ready()) {
            return false;
        }

        $rows = [];

        foreach (self::all() as $provider) {
            try {
                foreach ($provider->{$method}() as $r) {
                    $row = [];

                    foreach ($keys as $k) {
                        $row[$k] = $k === 'partner' ? (string) $r[$k] : (int) $r[$k];
                    }

                    $rows[] = $row;
                }
            } catch (\Throwable $e) {
                return false;
            }
        }

        return $rows;
    }

    /**
     * What the providers keep in one place, summed by label. A place whose
     * partners could not be counted carries UNANSWERED = 1, which blocks its
     * deletion.
     *
     * @return array<string, int>
     */
    public static function usage(string $level, int $idPlace): array
    {
        $out = [];

        foreach (self::all() as $provider) {
            try {
                foreach ($provider->usage($level, $idPlace) as $label => $count) {
                    $out[(string) $label] = ($out[(string) $label] ?? 0) + (int) $count;
                }
            } catch (\Throwable $e) {
                $out[self::UNANSWERED] = 1;
            }
        }

        if (!self::$complete && self::registered() > 0) {
            $out[self::UNANSWERED] = 1;
        }

        return $out;
    }

    /** For the tests, and for a process that registered a provider late. */
    public static function reset(?array $providers = null, bool $complete = true): void
    {
        self::$providers = $providers;
        self::$complete = $providers !== null && $complete;
        self::$supply = null;
        self::$partners = null;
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
