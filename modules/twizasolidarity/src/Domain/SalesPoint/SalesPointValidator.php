<?php
/**
 * TWIZA Solidarity — sales point and storage location validation.
 *
 * Pure domain logic: no database, no PrestaShop, no I/O. The caller supplies the
 * existence facts; this class decides legality and returns every problem at once.
 *
 * Deliberately absent, and enforced absent by `forbiddenFields()`:
 * stock quantities, product links, cooperative links, batches, prices, payment
 * or customer-account settings. A sales point in P3 is a *place*, not an
 * inventory record.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\SalesPoint;

use Twiza\Solidarity\Domain\Geography\GeographyValidator;

if (!defined('_PS_VERSION_')) {
    exit;
}

class SalesPointValidator
{
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9_-]{1,31}$/';
    public const LEGAL_NAME_MAX = 255;

    /**
     * Fields a sales point or storage location must never carry in P3.
     * Asserted by the test suite against the real table columns.
     *
     * @return string[]
     */
    public static function forbiddenFields(): array
    {
        return [
            'quantity', 'qty', 'qty_on_hand', 'qty_reserved', 'stock', 'stock_quantity',
            'id_product', 'product_id', 'id_product_attribute',
            'id_ts_cooperative', 'cooperative_id',
            'id_ts_stock_batch', 'batch_id',
            'price', 'purchase_price', 'acquisition_price',
            'ownership_mode', 'ownership_model',
            'id_carrier', 'payment_method', 'id_customer',
            'password', 'passwd', 'token', 'secret',
        ];
    }

    /**
     * Validate a sales point payload.
     *
     * @param array<string, mixed> $data
     * @param array<int, string>   $namesByLang
     * @param array<string, mixed> $context region_exists, province_region_id,
     *                                      city_region_id, city_province_id,
     *                                      code_taken_by, id
     *
     * @return string[]
     */
    public static function validate(array $data, array $namesByLang, int $defaultLangId, array $context): array
    {
        $errors = [];

        /* ── code ── */
        $code = isset($data['code']) ? trim((string) $data['code']) : '';
        if ($code === '') {
            $errors[] = 'A sales point code is required.';
        } elseif (preg_match(self::CODE_PATTERN, $code) !== 1) {
            $errors[] = 'The code must be 2 to 32 characters: A-Z, 0-9, dash or underscore, starting with a letter or digit.';
        } else {
            $takenBy = isset($context['code_taken_by']) ? (int) $context['code_taken_by'] : 0;
            $currentId = isset($context['id']) ? (int) $context['id'] : 0;
            if ($takenBy > 0 && $takenBy !== $currentId) {
                $errors[] = 'This code is already used by another sales point.';
            }
        }

        /* ── name in the default language ── */
        if (!GeographyValidator::hasDefaultLanguageName($namesByLang, $defaultLangId)) {
            $errors[] = 'A name is required for the store default language.';
        }

        /* ── type ── */
        if (!PointType::isValid($data['point_type'] ?? null)) {
            $errors[] = 'Unknown sales point type.';
        }

        /* ── status ── */
        $status = isset($data['status']) ? (string) $data['status'] : '';
        if (!SalesPointStatus::isValid($status)) {
            $errors[] = 'Unknown status.';
        }

        /* ── the activation invariant ── */
        $active = !empty($data['active']);
        if ($active && SalesPointStatus::isValid($status) && !SalesPointStatus::canBeActive($status)) {
            $errors[] = 'Only a sales point whose status is "active" may be active.';
        }

        /* ── capabilities ── */
        foreach (Capabilities::validate(Capabilities::fromArray($data)) as $error) {
            $errors[] = $error;
        }

        /* ── legal name length ── */
        $legalName = isset($data['legal_name']) ? trim((string) $data['legal_name']) : '';
        if ($legalName !== '' && mb_strlen($legalName) > self::LEGAL_NAME_MAX) {
            $errors[] = 'The legal name is too long.';
        }

        /* ── geography ── */
        $idRegion = isset($data['id_ts_geo_region']) ? (int) $data['id_ts_geo_region'] : 0;
        if ($idRegion <= 0) {
            $errors[] = 'A region is required.';
        } elseif (empty($context['region_exists'])) {
            $errors[] = 'The selected region does not exist.';
        }

        $idProvince = isset($data['id_ts_geo_province']) ? (int) $data['id_ts_geo_province'] : 0;
        if ($idProvince > 0) {
            $provinceRegionId = isset($context['province_region_id']) ? (int) $context['province_region_id'] : 0;
            if ($provinceRegionId <= 0) {
                $errors[] = 'The selected province does not exist.';
            } elseif ($idRegion > 0 && $provinceRegionId !== $idRegion) {
                $errors[] = 'The selected province does not belong to the selected region.';
            }
        }

        $idCity = isset($data['id_ts_geo_city']) ? (int) $data['id_ts_geo_city'] : 0;
        if ($idCity > 0) {
            $cityRegionId = isset($context['city_region_id']) ? (int) $context['city_region_id'] : 0;
            if ($cityRegionId <= 0) {
                $errors[] = 'The selected city does not exist.';
            } else {
                if ($idRegion > 0 && $cityRegionId !== $idRegion) {
                    $errors[] = 'The selected city does not belong to the selected region.';
                }
                $cityProvinceId = isset($context['city_province_id']) ? (int) $context['city_province_id'] : 0;
                if ($idProvince > 0 && $cityProvinceId > 0 && $cityProvinceId !== $idProvince) {
                    $errors[] = 'The selected city does not belong to the selected province.';
                }
            }
        }

        /* ── coordinates ── */
        foreach (GeographyValidator::validateCoordinates(
            $data['latitude'] ?? null,
            $data['longitude'] ?? null
        ) as $error) {
            $errors[] = $error;
        }

        /* ── timezone ── */
        $timezone = isset($data['timezone']) ? trim((string) $data['timezone']) : '';
        if ($timezone === '') {
            $errors[] = 'A timezone is required.';
        } elseif (!in_array($timezone, timezone_identifiers_list(), true)) {
            $errors[] = 'The timezone is not a recognised identifier.';
        }

        /* ── contact, when supplied ── */
        $email = isset($data['email']) ? trim((string) $data['email']) : '';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'The email address is not valid.';
        }

        return $errors;
    }

    /**
     * Validate a storage location payload.
     *
     * @param array<string, mixed> $data
     * @param array<int, string>   $namesByLang
     * @param array<string, mixed> $context point_can_store_stock (bool),
     *                                      point_is_archived (bool),
     *                                      code_taken_by (int), id (int)
     *
     * @return string[]
     */
    public static function validateLocation(array $data, array $namesByLang, int $defaultLangId, array $context): array
    {
        $errors = [];

        $code = isset($data['code']) ? trim((string) $data['code']) : '';
        if ($code === '') {
            $errors[] = 'A storage location code is required.';
        } elseif (preg_match(self::CODE_PATTERN, $code) !== 1) {
            $errors[] = 'The code must be 2 to 32 characters: A-Z, 0-9, dash or underscore, starting with a letter or digit.';
        } else {
            $takenBy = isset($context['code_taken_by']) ? (int) $context['code_taken_by'] : 0;
            $currentId = isset($context['id']) ? (int) $context['id'] : 0;
            if ($takenBy > 0 && $takenBy !== $currentId) {
                $errors[] = 'This code is already used by another storage location at this sales point.';
            }
        }

        if (!GeographyValidator::hasDefaultLanguageName($namesByLang, $defaultLangId)) {
            $errors[] = 'A name is required for the store default language.';
        }

        if (!LocationType::isValid($data['location_type'] ?? null)) {
            $errors[] = 'Unknown storage location type.';
        }

        if (empty($context['point_can_store_stock'])) {
            $errors[] = 'This sales point cannot store stock, so it cannot have storage locations.';
        }

        /* A new ACTIVE location may not be attached to an archived point. */
        $active = !empty($data['active']);
        $isNew = (int) ($context['id'] ?? 0) === 0;
        if ($active && $isNew && !empty($context['point_is_archived'])) {
            $errors[] = 'An archived sales point cannot receive a new active storage location.';
        }

        return $errors;
    }

    /**
     * Guard against scope creep.
     *
     * @param array<string, mixed> $data
     *
     * @return string[] the offending keys
     */
    public static function detectForbiddenFields(array $data): array
    {
        $found = [];

        foreach (array_keys($data) as $key) {
            $normalised = strtolower((string) $key);
            foreach (self::forbiddenFields() as $forbidden) {
                if ($normalised === $forbidden) {
                    $found[] = (string) $key;
                    break;
                }
            }
        }

        return $found;
    }
}
