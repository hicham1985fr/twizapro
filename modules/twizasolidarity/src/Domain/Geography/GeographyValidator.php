<?php
/**
 * TWIZA Solidarity — geography validation rules.
 *
 * Pure domain logic: no database, no PrestaShop, no I/O. Callers supply the
 * facts (does this region exist? which region does this province belong to?)
 * and this class decides whether the combination is legal.
 *
 * That separation is what lets the rules be tested without a database.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\Geography;

if (!defined('_PS_VERSION_')) {
    exit;
}

class GeographyValidator
{
    /** Codes are stable identifiers, not display text: ASCII, upper, dash/underscore. */
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9_-]{1,31}$/';

    public const LAT_MIN = -90.0;
    public const LAT_MAX = 90.0;
    public const LNG_MIN = -180.0;
    public const LNG_MAX = 180.0;

    /**
     * @param string[] $errors collected, so a form can show every problem at once
     */
    public static function isValidCode(?string $code): bool
    {
        return $code !== null && preg_match(self::CODE_PATTERN, $code) === 1;
    }

    /**
     * A name must exist for the store's default language. Other languages may be
     * blank and fall back.
     *
     * @param array<int, string> $namesByLang
     */
    public static function hasDefaultLanguageName(array $namesByLang, int $defaultLangId): bool
    {
        if (!array_key_exists($defaultLangId, $namesByLang)) {
            return false;
        }

        return trim((string) $namesByLang[$defaultLangId]) !== '';
    }

    /**
     * Latitude/longitude are optional, but if present must be in range and must
     * come as a pair — a lone coordinate is meaningless.
     *
     * @return string[] error keys
     */
    public static function validateCoordinates($latitude, $longitude): array
    {
        $errors = [];

        $hasLat = $latitude !== null && $latitude !== '';
        $hasLng = $longitude !== null && $longitude !== '';

        if (!$hasLat && !$hasLng) {
            return $errors;
        }

        if ($hasLat !== $hasLng) {
            $errors[] = 'Latitude and longitude must be provided together.';

            return $errors;
        }

        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            $errors[] = 'Latitude and longitude must be numeric.';

            return $errors;
        }

        $lat = (float) $latitude;
        $lng = (float) $longitude;

        if ($lat < self::LAT_MIN || $lat > self::LAT_MAX) {
            $errors[] = 'Latitude must be between -90 and 90.';
        }

        if ($lng < self::LNG_MIN || $lng > self::LNG_MAX) {
            $errors[] = 'Longitude must be between -180 and 180.';
        }

        return $errors;
    }

    /**
     * A province must belong to an existing region.
     *
     * @param int      $idRegion              region chosen for the province
     * @param int[]    $existingRegionIds     ids that actually exist
     *
     * @return string[]
     */
    public static function validateProvince(int $idRegion, array $existingRegionIds): array
    {
        $errors = [];

        if ($idRegion <= 0) {
            $errors[] = 'A province must belong to a region.';

            return $errors;
        }

        if (!in_array($idRegion, array_map('intval', $existingRegionIds), true)) {
            $errors[] = 'The selected region does not exist.';
        }

        return $errors;
    }

    /**
     * City consistency — the rule that matters most.
     *
     * A city always belongs to a region. Its province is optional, but when one
     * is given, that province must sit inside the same region. Otherwise the
     * hierarchy silently contradicts itself and every later report built on it
     * is wrong.
     *
     * @param int      $idRegion            region chosen for the city
     * @param int|null $idProvince          optional province chosen for the city
     * @param int[]    $existingRegionIds
     * @param int|null $provinceRegionId    the region the chosen province belongs to, or null if the province does not exist
     *
     * @return string[]
     */
    public static function validateCity(
        int $idRegion,
        ?int $idProvince,
        array $existingRegionIds,
        ?int $provinceRegionId
    ): array {
        $errors = [];

        if ($idRegion <= 0) {
            $errors[] = 'A city must belong to a region.';

            return $errors;
        }

        if (!in_array($idRegion, array_map('intval', $existingRegionIds), true)) {
            $errors[] = 'The selected region does not exist.';

            return $errors;
        }

        if ($idProvince === null || $idProvince <= 0) {
            return $errors; // province is optional in V1
        }

        if ($provinceRegionId === null) {
            $errors[] = 'The selected province does not exist.';

            return $errors;
        }

        if ($provinceRegionId !== $idRegion) {
            $errors[] = 'The selected province does not belong to the selected region.';
        }

        return $errors;
    }
}
