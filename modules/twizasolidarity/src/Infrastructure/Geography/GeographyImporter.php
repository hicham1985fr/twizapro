<?php
/**
 * TWIZA Solidarity — the only door national reference data may enter through.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY ROW PASSES §6'S QUALITY GATES BEFORE IT IS WRITTEN, AND A FILE  │
 * │  THAT FAILS ANY GATE IMPORTS NOTHING AT ALL.                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY VALIDATE-THEN-WRITE RATHER THAN WRITE-AS-YOU-GO
 *
 * A half-imported province list is worse than none. The resolver would answer
 * confidently for the first two thousand localities and `unresolved` for the
 * rest, and the difference would look like a data-quality finding about
 * customers rather than an interrupted import. So the file is parsed and
 * checked in full first, and only a file that is entirely sound is applied.
 *
 * WHY CODES AND NOT IDS
 *
 * An import file names `MA-06`, never `6`. Database ids differ between
 * installations and between a restore and its original; a file keyed on them
 * would import silently and wrongly onto the wrong parent. §6: "do not use
 * display name alone as the durable identifier if a stable code exists".
 *
 * WHAT THIS CLASS WILL NOT DO
 *
 * It will not invent a dataset. It parses what an owner supplies and refuses
 * what does not validate; the twelve regions stay as P2 accepted them, and
 * nothing here writes a region at all.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Geography;

use Twiza\Solidarity\Domain\Geography\AreaType;
use Twiza\Solidarity\Domain\Geography\GeoAliasScope;
use Twiza\Solidarity\Domain\Geography\GeoNormaliser;
use Twiza\Solidarity\Domain\Geography\GeographyValidator;
use Twiza\Solidarity\Domain\Geography\PostcodeFormat;
use Twiza\Solidarity\Infrastructure\Persistence\GeographyRepository;
use Twiza\Solidarity\Infrastructure\Persistence\GeoReferenceRepository;

final class GeographyImporter
{
    public const KIND_PROVINCES = 'provinces';
    public const KIND_CITIES = 'cities';
    public const KIND_ALIASES = 'aliases';
    public const KIND_POSTCODES = 'postcodes';

    /**
     * The template IS the parser's expectation.
     *
     * A separate documentation file would drift; generating the template from
     * this constant means a template that imports cleanly is the only kind
     * that can be produced.
     *
     * @return array<string, string[]>
     */
    public static function headers(): array
    {
        return [
            self::KIND_PROVINCES => [
                'province_code', 'region_code', 'area_type', 'name_fr', 'name_ar', 'name_en', 'position',
            ],
            self::KIND_CITIES => [
                'city_code', 'region_code', 'province_code', 'name_fr', 'name_ar', 'name_en',
                'postal_code', 'position',
            ],
            self::KIND_ALIASES => [
                'scope', 'target_code', 'alias',
            ],
            self::KIND_POSTCODES => [
                'postcode', 'region_code', 'province_code', 'city_code', 'is_ambiguous',
            ],
        ];
    }

    /** @return string[] */
    public static function kinds(): array
    {
        return array_keys(self::headers());
    }

    /** @var \Db */
    private $db;

    /** @var GeographyRepository */
    private $geography;

    /** @var GeoReferenceRepository */
    private $reference;

    public function __construct(
        ?\Db $db = null,
        ?GeographyRepository $geography = null,
        ?GeoReferenceRepository $reference = null
    ) {
        $this->db = $db ?: \Db::getInstance();
        $this->geography = $geography ?: new GeographyRepository($this->db);
        $this->reference = $reference ?: new GeoReferenceRepository($this->db);
    }

    /**
     * Parse, validate in full, and apply only if nothing failed.
     *
     * @return array{kind: string, rows: int, applied: int, skipped: int, errors: string[], dry_run: bool}
     */
    public function import(string $kind, string $path, bool $dryRun = true): array
    {
        $result = ['kind' => $kind, 'rows' => 0, 'applied' => 0, 'skipped' => 0,
            'errors' => [], 'dry_run' => $dryRun];

        if (!in_array($kind, self::kinds(), true)) {
            $result['errors'][] = 'unknown_kind:' . $kind;

            return $result;
        }

        $parsed = $this->parse($kind, $path);
        $result['rows'] = count($parsed['rows']);
        $result['errors'] = $parsed['errors'];

        if ($result['errors'] !== []) {
            return $result;
        }

        $validated = $this->validate($kind, $parsed['rows']);
        $result['errors'] = $validated['errors'];

        if ($result['errors'] !== []) {
            return $result;
        }

        if ($dryRun) {
            return $result;
        }

        $applied = $this->apply($kind, $validated['rows']);
        $result['applied'] = $applied['applied'];
        $result['skipped'] = $applied['skipped'];
        $result['errors'] = $applied['errors'];

        GeoReferenceRepository::forgetCache();

        return $result;
    }

    /**
     * Write the canonical template for a kind, header row only.
     *
     * @return array{written: bool, path: string}
     */
    public function writeTemplate(string $kind, string $path): array
    {
        if (!in_array($kind, self::kinds(), true)) {
            return ['written' => false, 'path' => $path];
        }

        $header = implode(',', self::headers()[$kind]) . "\n";

        return ['written' => (bool) file_put_contents($path, $header), 'path' => $path];
    }

    /* ═════════════════════════ parse ═════════════════════════ */

    /**
     * @return array{rows: array<int, array<string, string>>, errors: string[]}
     */
    private function parse(string $kind, string $path): array
    {
        $rows = [];
        $errors = [];

        if (!is_file($path) || !is_readable($path)) {
            return ['rows' => [], 'errors' => ['file_unreadable:' . $path]];
        }

        $handle = fopen($path, 'r');

        if ($handle === false) {
            return ['rows' => [], 'errors' => ['file_unopenable:' . $path]];
        }

        $expected = self::headers()[$kind];
        $header = fgetcsv($handle);

        if ($header === false || $header === null) {
            fclose($handle);

            return ['rows' => [], 'errors' => ['file_empty']];
        }

        $header = array_map(static function ($value) {
            /* A byte-order mark on the first column would make `province_code`
               unequal to `province_code`, which is a confusing hour. */
            return strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $value)));
        }, $header);

        if ($header !== $expected) {
            fclose($handle);

            return ['rows' => [], 'errors' => [
                'header_mismatch:expected(' . implode(',', $expected) . ')'
                . ':got(' . implode(',', $header) . ')',
            ]];
        }

        $line = 1;

        while (($record = fgetcsv($handle)) !== false) {
            ++$line;

            if ($record === [null] || $record === []) {
                continue;
            }

            if (count($record) !== count($expected)) {
                $errors[] = 'line_' . $line . ':column_count_'
                    . count($record) . '_expected_' . count($expected);
                continue;
            }

            $rows[] = array_combine($expected, array_map(static function ($value) {
                return trim((string) $value);
            }, $record));
        }

        fclose($handle);

        return ['rows' => $rows, 'errors' => $errors];
    }

    /* ═════════════════════════ validate ═════════════════════════ */

    /**
     * @param array<int, array<string, string>> $rows
     *
     * @return array{rows: array<int, array<string, string>>, errors: string[]}
     */
    private function validate(string $kind, array $rows): array
    {
        switch ($kind) {
            case self::KIND_PROVINCES:
                return $this->validateProvinces($rows);
            case self::KIND_CITIES:
                return $this->validateCities($rows);
            case self::KIND_ALIASES:
                return $this->validateAliases($rows);
            case self::KIND_POSTCODES:
                return $this->validatePostcodes($rows);
            default:
                return ['rows' => [], 'errors' => ['unknown_kind']];
        }
    }

    /**
     * §6 — one region per province, a stable code, no duplicate, no orphan.
     *
     * @param array<int, array<string, string>> $rows
     *
     * @return array{rows: array<int, array<string, string>>, errors: string[]}
     */
    private function validateProvinces(array $rows): array
    {
        $errors = [];
        $seenCodes = [];
        $seenNames = [];

        foreach ($rows as $index => $row) {
            $where = 'province[' . ($index + 2) . ']';
            $code = strtoupper($row['province_code']);

            if (!preg_match(GeographyValidator::CODE_PATTERN, $code)) {
                $errors[] = $where . ':code_invalid:' . $code;
            }

            if (isset($seenCodes[$code])) {
                $errors[] = $where . ':duplicate_code:' . $code;
            }

            $seenCodes[$code] = true;

            $idRegion = $this->reference->idByCode(GeoAliasScope::REGION, $row['region_code']);

            if ($idRegion === 0) {
                /* "Each province belongs to exactly one region" is enforced by
                   the file naming exactly one, and by that one existing. */
                $errors[] = $where . ':region_unknown:' . $row['region_code'];
            }

            if ($row['area_type'] !== '' && !in_array($row['area_type'],
                [AreaType::PROVINCE, AreaType::PREFECTURE], true)) {
                $errors[] = $where . ':area_type_invalid:' . $row['area_type'];
            }

            if (trim($row['name_fr']) === '' && trim($row['name_ar']) === '') {
                $errors[] = $where . ':no_name_in_any_language';
            }

            /* §6 — "spelling variants do not become duplicate canonical
               entities". Two rows whose names normalise together inside the
               same region are one place written twice, and importing both
               would make every address in it permanently ambiguous. */
            foreach (['name_fr', 'name_ar'] as $field) {
                $key = GeoNormaliser::normalise($row[$field]);

                if ($key === '') {
                    continue;
                }

                $composite = $row['region_code'] . '|' . $key;

                if (isset($seenNames[$composite])) {
                    $errors[] = $where . ':name_collides_within_region:' . $row[$field];
                }

                $seenNames[$composite] = true;
            }
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * §6 — every city references a valid province, and its chain agrees.
     *
     * @param array<int, array<string, string>> $rows
     *
     * @return array{rows: array<int, array<string, string>>, errors: string[]}
     */
    private function validateCities(array $rows): array
    {
        $errors = [];
        $seenCodes = [];

        foreach ($rows as $index => $row) {
            $where = 'city[' . ($index + 2) . ']';
            $code = strtoupper($row['city_code']);

            if (!preg_match(GeographyValidator::CODE_PATTERN, $code)) {
                $errors[] = $where . ':code_invalid:' . $code;
            }

            if (isset($seenCodes[$code])) {
                $errors[] = $where . ':duplicate_code:' . $code;
            }

            $seenCodes[$code] = true;

            $idRegion = $this->reference->idByCode(GeoAliasScope::REGION, $row['region_code']);

            if ($idRegion === 0) {
                $errors[] = $where . ':region_unknown:' . $row['region_code'];
                continue;
            }

            $idProvince = null;

            if ($row['province_code'] !== '') {
                $idProvince = $this->reference->idByCode(GeoAliasScope::PROVINCE, $row['province_code']);

                if ($idProvince === 0) {
                    $errors[] = $where . ':province_unknown:' . $row['province_code'];
                    continue;
                }
            }

            /* The chain the resolver will trust, checked once here so it can
               be an array lookup later (§6: no orphan, no circular). */
            $chain = $this->reference->verifyHierarchy($idRegion, $idProvince, null);

            if ($chain !== '') {
                $errors[] = $where . ':' . $chain;
            }

            if (trim($row['name_fr']) === '' && trim($row['name_ar']) === '') {
                $errors[] = $where . ':no_name_in_any_language';
            }

            if ($row['postal_code'] !== '' && !PostcodeFormat::isWellFormed(
                PostcodeFormat::normalise($row['postal_code']))) {
                $errors[] = $where . ':postal_code_malformed:' . $row['postal_code'];
            }
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * §8 — one alias, one target. A collision fails the file.
     *
     * @param array<int, array<string, string>> $rows
     *
     * @return array{rows: array<int, array<string, string>>, errors: string[]}
     */
    private function validateAliases(array $rows): array
    {
        $errors = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            $where = 'alias[' . ($index + 2) . ']';
            $scope = strtolower($row['scope']);

            if (!GeoAliasScope::isValid($scope)) {
                $errors[] = $where . ':scope_invalid:' . $row['scope'];
                continue;
            }

            if ($this->reference->idByCode($scope, $row['target_code']) === 0) {
                $errors[] = $where . ':target_unknown:' . $scope . ':' . $row['target_code'];
            }

            $key = GeoNormaliser::normalise($row['alias']);

            if ($key === '' || GeoNormaliser::isPlaceholder($key)) {
                $errors[] = $where . ':alias_not_meaningful:' . $row['alias'];
                continue;
            }

            $composite = $scope . '|' . $key;

            if (isset($seen[$composite]) && $seen[$composite] !== $row['target_code']) {
                $errors[] = $where . ':alias_collision:' . $row['alias']
                    . ':' . $seen[$composite] . '_vs_' . $row['target_code'];
            }

            $seen[$composite] = $row['target_code'];
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * §9 — a postcode may not name a city it cannot narrow to.
     *
     * @param array<int, array<string, string>> $rows
     *
     * @return array{rows: array<int, array<string, string>>, errors: string[]}
     */
    private function validatePostcodes(array $rows): array
    {
        $errors = [];
        $seen = [];

        foreach ($rows as $index => $row) {
            $where = 'postcode[' . ($index + 2) . ']';
            $postcode = PostcodeFormat::normalise($row['postcode']);

            if ($postcode === null) {
                $errors[] = $where . ':malformed:' . $row['postcode'];
                continue;
            }

            if (PostcodeFormat::isPlaceholder($postcode)) {
                $errors[] = $where . ':software_placeholder:' . $postcode;
                continue;
            }

            if (isset($seen[$postcode])) {
                $errors[] = $where . ':duplicate_postcode:' . $postcode;
            }

            $seen[$postcode] = true;

            $idRegion = $this->reference->idByCode(GeoAliasScope::REGION, $row['region_code']);

            if ($idRegion === 0) {
                $errors[] = $where . ':region_unknown:' . $row['region_code'];
                continue;
            }

            $idProvince = $row['province_code'] === ''
                ? null : $this->reference->idByCode(GeoAliasScope::PROVINCE, $row['province_code']);
            $idCity = $row['city_code'] === ''
                ? null : $this->reference->idByCode(GeoAliasScope::CITY, $row['city_code']);

            if ($idProvince === 0) {
                $errors[] = $where . ':province_unknown:' . $row['province_code'];
                continue;
            }

            if ($idCity === 0) {
                $errors[] = $where . ':city_unknown:' . $row['city_code'];
                continue;
            }

            $ambiguous = in_array(strtolower($row['is_ambiguous']), ['1', 'true', 'yes'], true);

            if ($ambiguous && $idCity !== null) {
                $errors[] = $where . ':ambiguous_postcode_cannot_name_a_city';
            }

            $chain = $this->reference->verifyHierarchy($idRegion, $idProvince, $idCity);

            if ($chain !== '') {
                $errors[] = $where . ':' . $chain;
            }
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    /* ═════════════════════════ apply ═════════════════════════ */

    /**
     * @param array<int, array<string, string>> $rows
     *
     * @return array{applied: int, skipped: int, errors: string[]}
     */
    private function apply(string $kind, array $rows): array
    {
        $applied = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $row) {
            switch ($kind) {
                case self::KIND_PROVINCES:
                    $outcome = $this->applyProvince($row);
                    break;
                case self::KIND_CITIES:
                    $outcome = $this->applyCity($row);
                    break;
                case self::KIND_ALIASES:
                    $outcome = $this->reference->storeAlias(
                        strtolower($row['scope']),
                        $this->reference->idByCode(strtolower($row['scope']), $row['target_code']),
                        $row['alias'],
                        GeoReferenceRepository::SOURCE_IMPORT);
                    break;
                case self::KIND_POSTCODES:
                    $outcome = $this->applyPostcode($row);
                    break;
                default:
                    $outcome = ['stored' => false, 'reason' => 'unknown_kind'];
            }

            if ($outcome['stored']) {
                ++$applied;
                continue;
            }

            ++$skipped;

            if ($outcome['reason'] !== 'already_present') {
                $errors[] = $outcome['reason'];
            }
        }

        return ['applied' => $applied, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * @param array<string, string> $row
     *
     * @return array{stored: bool, reason: string}
     */
    private function applyProvince(array $row): array
    {
        $code = strtoupper($row['province_code']);

        if ($this->reference->idByCode(GeoAliasScope::PROVINCE, $code) > 0) {
            return ['stored' => false, 'reason' => 'already_present'];
        }

        $idRegion = $this->reference->idByCode(GeoAliasScope::REGION, $row['region_code']);
        $names = $this->namesByLang($row);
        $areaType = $row['area_type'] === '' ? AreaType::PROVINCE : $row['area_type'];

        $id = $this->geography->saveProvince(0, $idRegion, $code, $areaType, true,
            (int) ($row['position'] === '' ? 0 : $row['position']), $names);

        return ['stored' => $id > 0, 'reason' => $id > 0 ? '' : 'province_insert_failed'];
    }

    /**
     * @param array<string, string> $row
     *
     * @return array{stored: bool, reason: string}
     */
    private function applyCity(array $row): array
    {
        $code = strtoupper($row['city_code']);

        if ($this->reference->idByCode(GeoAliasScope::CITY, $code) > 0) {
            return ['stored' => false, 'reason' => 'already_present'];
        }

        $idRegion = $this->reference->idByCode(GeoAliasScope::REGION, $row['region_code']);
        $idProvince = $row['province_code'] === ''
            ? 0 : $this->reference->idByCode(GeoAliasScope::PROVINCE, $row['province_code']);

        $id = $this->geography->saveCity(0, $idRegion, $idProvince, true,
            (int) ($row['position'] === '' ? 0 : $row['position']),
            $this->namesByLang($row),
            [
                'code' => $code,
                'postal_code' => (string) PostcodeFormat::normalise($row['postal_code']),
                /* NO COORDINATES. §19 — this phase computes no distance, so a
                   latitude would be data collected for a purpose that does not
                   exist yet, and geocoding it would need the internet (§5). */
                'latitude' => null,
                'longitude' => null,
            ]);

        return ['stored' => $id > 0, 'reason' => $id > 0 ? '' : 'city_insert_failed'];
    }

    /**
     * @param array<string, string> $row
     *
     * @return array{stored: bool, reason: string}
     */
    private function applyPostcode(array $row): array
    {
        $idRegion = $this->reference->idByCode(GeoAliasScope::REGION, $row['region_code']);
        $idProvince = $row['province_code'] === ''
            ? null : $this->reference->idByCode(GeoAliasScope::PROVINCE, $row['province_code']);
        $idCity = $row['city_code'] === ''
            ? null : $this->reference->idByCode(GeoAliasScope::CITY, $row['city_code']);

        return $this->reference->storePostcode((string) $row['postcode'], $idRegion,
            $idProvince, $idCity,
            in_array(strtolower($row['is_ambiguous']), ['1', 'true', 'yes'], true),
            GeoReferenceRepository::SOURCE_IMPORT);
    }

    /**
     * Language columns to PrestaShop language ids, for the languages installed.
     *
     * @param array<string, string> $row
     *
     * @return array<int, string>
     */
    private function namesByLang(array $row): array
    {
        $names = [];

        $rows = (array) $this->db->executeS(
            'SELECT `id_lang`, `iso_code` FROM `' . _DB_PREFIX_ . 'lang` WHERE `active` = 1');

        foreach ($rows as $lang) {
            $column = 'name_' . strtolower((string) $lang['iso_code']);
            $value = isset($row[$column]) ? trim($row[$column]) : '';

            if ($value === '') {
                /* Fall back to any name the file did supply rather than
                   writing an empty translation the diagnostics would then
                   report as a missing default name. */
                foreach (['name_fr', 'name_ar', 'name_en'] as $fallback) {
                    if (isset($row[$fallback]) && trim($row[$fallback]) !== '') {
                        $value = trim($row[$fallback]);
                        break;
                    }
                }
            }

            if ($value !== '') {
                $names[(int) $lang['id_lang']] = $value;
            }
        }

        return $names;
    }
}
