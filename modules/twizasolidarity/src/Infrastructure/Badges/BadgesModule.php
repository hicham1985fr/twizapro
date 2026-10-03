<?php
/**
 * TWIZA Solidarity — is twizabadges here to ask? (ADR-327)
 *
 * Badges are another module's. Every place here that reads them — a
 * partner's page, its space, the demo seeder, the diagnostics — asks this
 * first, and shows no badge rather than breaking when that module is off.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Badges;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgesModule
{
    public const NAME = 'twizabadges';

    public static function available(): bool
    {
        try {
            return \Module::isEnabled(self::NAME)
                && class_exists('\\Twiza\\Badges\\Application\\BadgeDisplayService');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
