<?php
/**
 * TWIZA Universe — what kind of place a locality is (ADR-331).
 *
 * The finest level of the ladder: below a city or a commune, the douar, the
 * village, the ksar or the quarter a craft comes from. A univers may be drawn
 * on one — « Tapis d'un douar d'Azilal » — when a city is too wide.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Geography\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class LocalityKind
{
    public const DOUAR = 'douar';
    public const VILLAGE = 'village';
    public const KSAR = 'ksar';
    public const QUARTER = 'quarter';
    public const OTHER = 'other';

    /** @return array<string, string> value => label (an English source the screen translates) */
    public static function labels(): array
    {
        return [
            self::DOUAR => 'Douar',
            self::VILLAGE => 'Village',
            self::KSAR => 'Ksar',
            self::QUARTER => 'Quarter',
            self::OTHER => 'Other place',
        ];
    }

    public static function isValid(string $kind): bool
    {
        return isset(self::labels()[$kind]);
    }
}
