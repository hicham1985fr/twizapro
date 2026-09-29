<?php
/**
 * TWIZA Solidarity — what a partner may declare about itself (ADR-301).
 *
 * One today: the conflict of interest Profils Twiza.xlsx asks a référenceur
 * to declare (« déclarer les conflits d'intérêts »). Open to every role — a
 * producer related to a TWIZA employee has the same thing to say.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\PartnerSpace;

final class DeclarationType
{
    public const CONFLICT_OF_INTEREST = 'conflict_of_interest';

    /** @return string[] */
    public static function all(): array
    {
        return [self::CONFLICT_OF_INTEREST];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::CONFLICT_OF_INTEREST => 'Conflict of interest',
        ];
    }
}
