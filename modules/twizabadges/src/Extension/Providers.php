<?php
/**
 * TWIZA Badges — the providers other modules registered, asked once per request.
 *
 * Every question is answered by every provider and merged: a holder type is
 * one provider's, a maker refusal is the first non-empty answer, and « may
 * draw » is false as soon as one provider says so. A provider that throws is
 * skipped — a badge is never worth a broken page.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Extension;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class Providers
{
    public const HOOK = 'actionTwizaBadgesProviders';

    /** @var HolderProvider[]|null */
    private static $providers = null;

    /** @return HolderProvider[] */
    public static function all(): array
    {
        if (self::$providers !== null) {
            return self::$providers;
        }

        self::$providers = [];

        try {
            $answers = \Hook::exec(self::HOOK, [], null, true);
        } catch (\Throwable $e) {
            $answers = [];
        }

        foreach (is_array($answers) ? $answers : [] as $answer) {
            foreach (is_array($answer) ? $answer : [$answer] as $provider) {
                if ($provider instanceof HolderProvider) {
                    self::$providers[] = $provider;
                }
            }
        }

        return self::$providers;
    }

    /** For the tests, and for a request that registered a provider late. */
    public static function reset(?array $providers = null): void
    {
        self::$providers = $providers;
    }

    /** @return array{table: string, key: string}|null */
    public static function holder(string $type): ?array
    {
        foreach (self::all() as $provider) {
            try {
                $types = $provider->holderTypes();
            } catch (\Throwable $e) {
                continue;
            }

            if (isset($types[$type]['table'], $types[$type]['key'])) {
                return ['table' => (string) $types[$type]['table'], 'key' => (string) $types[$type]['key']];
            }
        }

        return null;
    }

    /** @return array<int, string> */
    public static function labels(string $type, array $ids, int $idLang): array
    {
        foreach (self::all() as $provider) {
            try {
                if (isset($provider->holderTypes()[$type])) {
                    return $provider->labels($type, $ids, $idLang);
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return [];
    }

    /** @return array<int, bool> */
    public static function mayDrawMakerBadges(array $productIds): array
    {
        $out = [];

        foreach (self::all() as $provider) {
            try {
                foreach ($provider->mayDrawMakerBadges($productIds) as $id => $may) {
                    $out[(int) $id] = ($out[(int) $id] ?? true) && (bool) $may;
                }
            } catch (\Throwable $e) {
                continue;
            }
        }

        return $out;
    }

    public static function refuseMakerClaim(array $badge, string $entityType, int $entityId): string
    {
        foreach (self::all() as $provider) {
            try {
                $why = $provider->refuseMakerClaim($badge, $entityType, $entityId);
            } catch (\Throwable $e) {
                continue;
            }

            if ($why !== '') {
                return $why;
            }
        }

        return '';
    }
}
