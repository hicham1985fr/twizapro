<?php
/**
 * TWIZA Solidarity — cooperative validation rules.
 *
 * Pure domain logic: no database, no PrestaShop, no I/O. The caller supplies the
 * facts; this class decides legality and returns every problem at once so a form
 * can show them together.
 *
 * Deliberately absent, and enforced absent by `forbiddenFields()`:
 * ownership mode, purchase price, production capacity, product linkage,
 * settlement data, bank details, document uploads. Those belong to P4+.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\Cooperative;

use Twiza\Solidarity\Domain\Geography\GeographyValidator;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CooperativeValidator
{
    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9_-]{1,31}$/';
    public const LEGAL_NAME_MAX = 255;

    /**
     * Fields this entity must never carry in P2. Asserted by the test suite
     * against the real table columns, so scope creep fails a test rather than
     * quietly shipping.
     *
     * @return string[]
     */
    public static function forbiddenFields(): array
    {
        return [
            'ownership_mode', 'ownership_model',
            'purchase_price', 'acquisition_price', 'price',
            'production_capacity', 'capacity',
            'id_product', 'product_id',
            'settlement', 'commission',
            'iban', 'bank_account', 'bank_name', 'rib', 'swift',
            'document_path', 'document', 'attachment',
            'cin', 'national_id',
            'password', 'passwd', 'token', 'secret',
        ];
    }

    /**
     * Validate a cooperative payload.
     *
     * @param array<string, mixed> $data          submitted values
     * @param array<int, string>   $namesByLang   display_name per id_lang
     * @param int                  $defaultLangId store default language
     * @param array<string, mixed> $context       existence facts supplied by the caller:
     *                                            - region_exists (bool)
     *                                            - province_region_id (int|null)
     *                                            - city_region_id (int|null)
     *                                            - city_province_id (int|null)
     *                                            - code_taken_by (int|null) id owning the code, if any
     *                                            - id (int) the record being edited, 0 when new
     *
     * @return string[]
     */
    public static function validate(array $data, array $namesByLang, int $defaultLangId, array $context): array
    {
        $errors = [];

        /* ── code ── */
        $code = isset($data['code']) ? trim((string) $data['code']) : '';
        if ($code === '') {
            $errors[] = 'A cooperative code is required.';
        } elseif (preg_match(self::CODE_PATTERN, $code) !== 1) {
            $errors[] = 'The code must be 2 to 32 characters: A-Z, 0-9, dash or underscore, starting with a letter or digit.';
        } else {
            $takenBy = isset($context['code_taken_by']) ? (int) $context['code_taken_by'] : 0;
            $currentId = isset($context['id']) ? (int) $context['id'] : 0;
            if ($takenBy > 0 && $takenBy !== $currentId) {
                $errors[] = 'This code is already used by another cooperative.';
            }
        }

        /* ── legal name ── */
        $legalName = isset($data['legal_name']) ? trim((string) $data['legal_name']) : '';
        if ($legalName === '') {
            $errors[] = 'The legal name is required.';
        } elseif (mb_strlen($legalName) > self::LEGAL_NAME_MAX) {
            $errors[] = 'The legal name is too long.';
        }

        /* ── display name in the default language ── */
        if (!GeographyValidator::hasDefaultLanguageName($namesByLang, $defaultLangId)) {
            $errors[] = 'A display name is required for the store default language.';
        }

        /* ── status and verification ── */
        $status = isset($data['status']) ? (string) $data['status'] : '';
        if (!CooperativeStatus::isValid($status)) {
            $errors[] = 'Unknown status.';
        }

        $verification = isset($data['verification_status']) ? (string) $data['verification_status'] : '';
        if (!VerificationStatus::isValid($verification)) {
            $errors[] = 'Unknown verification status.';
        }

        /* A kind the code does not know would be stored and then resolve to
           the neutral label forever, silently. Refuse it at the form. */
        /* ABSENT IS NOT INVALID. A caller that says nothing about the kind is
           saying nobody has declared one, which is exactly UNSPECIFIED. Only a
           value the vocabulary does not know is refused. */
        $kind = isset($data['partner_kind']) && $data['partner_kind'] !== ''
            ? (string) $data['partner_kind']
            : PartnerKind::UNSPECIFIED;
        if (!PartnerKind::isValid($kind)) {
            $errors[] = 'Unknown partner kind.';
        }

        /* ── active only in an activatable status ── */
        $active = !empty($data['active']);
        if ($active && CooperativeStatus::isValid($status) && !CooperativeStatus::canBeActive($status)) {
            $errors[] = 'Only an approved cooperative can be active.';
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
        ) as $coordError) {
            $errors[] = $coordError;
        }

        /* ── external link ── */
        if (!ExternalLink::isValidPair($data['external_source'] ?? null, $data['external_id'] ?? null)) {
            $errors[] = 'An external id requires an external source.';
        }

        /* ── email, when supplied ── */
        $email = isset($data['email']) ? trim((string) $data['email']) : '';
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'The email address is not valid.';
        }

        /* ── website, when supplied ── */
        $website = isset($data['website']) ? trim((string) $data['website']) : '';
        if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
            $errors[] = 'The website URL is not valid.';
        }

        return $errors;
    }

    /**
     * Guard against scope creep: refuse any payload key that looks like a
     * forbidden P4+ concern.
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
