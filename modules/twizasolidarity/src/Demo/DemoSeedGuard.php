<?php
/**
 * TWIZA Solidarity — the gate the demo seeder cannot talk its way past.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS ENVIRONMENT IS DEVELOPMENT BY DECLARATION, NOT BY DETECTION.     │
 * │                                                                        │
 * │  `_PS_MODE_DEV_` is false here, deliberately and permanently, so it    │
 * │  says nothing about which shop this is. There is no technical marker   │
 * │  distinguishing this installation from a production one, which means   │
 * │  a seeder that tries to WORK OUT where it is running will always be    │
 * │  guessing.                                                             │
 * │                                                                        │
 * │  So the marker is created rather than inferred: an explicit opt-in     │
 * │  that names the database it was granted for. A dump restored anywhere  │
 * │  else carries the opt-in with it and the database name no longer       │
 * │  matches, so the copy refuses.                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Two conditions, both required, neither inferable from the other:
 *
 *   1. `TS_DEMO_SEED_ENABLED` holds the token — somebody typed it on purpose
 *   2. `TS_DEMO_SEED_DATABASE` holds the name of THIS database
 *
 * Granting is a separate, deliberate act (`--allow`), and it records the
 * database it saw at the time. Revoking (`--forbid`) clears both.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo;

final class DemoSeedGuard
{
    /** The token the opt-in must hold, and the mark every demo row carries. */
    public const TOKEN = 'TWIZA-DEMO-2026';

    public const KEY_ENABLED = 'TS_DEMO_SEED_ENABLED';
    public const KEY_DATABASE = 'TS_DEMO_SEED_DATABASE';

    /**
     * Why the seeder may not run — or '' when it may.
     *
     * Returns a REASON rather than a boolean, because « refused » and « why »
     * are read by a person at a terminal who has to do something about it.
     */
    public static function refusal(): string
    {
        if (\PHP_SAPI !== 'cli') {
            return 'The demo seeder is CLI-only. Nothing about it belongs in a request.';
        }

        $enabled = (string) \Configuration::get(self::KEY_ENABLED);

        if ($enabled !== self::TOKEN) {
            return 'This installation has not been declared a demo environment.'
                . ' Run `php cli/demo-seed.php --allow` if it is one.';
        }

        $granted = (string) \Configuration::get(self::KEY_DATABASE);
        $current = self::database();

        if ($granted === '') {
            return 'The opt-in names no database, so it cannot be trusted.'
                . ' Re-grant it with `--allow`.';
        }

        if ($granted !== $current) {
            /* The opt-in travelled with a dump. It is not a licence for
               wherever the dump landed. */
            return 'The opt-in was granted for database "' . $granted
                . '" and this is "' . $current . '". Refusing.';
        }

        return '';
    }

    /** Record the opt-in, naming the database it is granted for. */
    public static function allow(): array
    {
        $database = self::database();

        \Configuration::updateValue(self::KEY_ENABLED, self::TOKEN);
        \Configuration::updateValue(self::KEY_DATABASE, $database);

        return ['token' => self::TOKEN, 'database' => $database];
    }

    /** Withdraw it. The demo DATA is untouched — this only closes the door. */
    public static function forbid(): void
    {
        \Configuration::updateValue(self::KEY_ENABLED, '');
        \Configuration::updateValue(self::KEY_DATABASE, '');
    }

    /** @return array<string, string> what the gate currently sees */
    public static function state(): array
    {
        return [
            'enabled' => (string) \Configuration::get(self::KEY_ENABLED),
            'granted_for' => (string) \Configuration::get(self::KEY_DATABASE),
            'database' => self::database(),
            'refusal' => self::refusal(),
        ];
    }

    private static function database(): string
    {
        return \defined('_DB_NAME_') ? (string) \_DB_NAME_ : '';
    }
}
