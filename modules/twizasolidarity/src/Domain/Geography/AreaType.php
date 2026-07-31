<?php
/**
 * TWIZA Solidarity — administrative area type.
 *
 * Morocco distinguishes a *province* (largely rural) from a *préfecture*
 * (largely urban). Both sit at the same level under a region, so they share one
 * table and are told apart by this discriminator rather than by two near-identical
 * entities.
 *
 * Stored as VARCHAR rather than a SQL ENUM: adding a value to an ENUM requires an
 * ALTER TABLE, and this project's migrations are additive-only (ADR-021).
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\Geography;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class AreaType
{
    public const PROVINCE = 'province';
    public const PREFECTURE = 'prefecture';

    /** @return string[] */
    public static function all(): array
    {
        return [self::PROVINCE, self::PREFECTURE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::PROVINCE;
    }

    /**
     * Untranslated label keys. The admin layer runs these through the module's
     * translator so the domain stays free of presentation concerns.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::PROVINCE => 'Province',
            self::PREFECTURE => 'Prefecture',
        ];
    }
}
