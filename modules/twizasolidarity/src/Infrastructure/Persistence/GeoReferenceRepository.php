<?php
/**
 * TWIZA Solidarity — the geographic reference, read once and shared.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE QUERY SET PER REQUEST. NOT ONE PER ADDRESS, AND CERTAINLY NOT ONE │
 * │  PER CANDIDATE.                                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * §22 names the failure mode exactly: address → postcode query → city query →
 * province query → region query, per candidate, inside `actionValidateOrder`.
 * The observer already walks every order line and every offer on it, so a
 * per-lookup query would multiply through both loops on the checkout path of a
 * live shop.
 *
 * Morocco has 12 regions, ~75 provinces and a few thousand localities. The
 * whole reference is small enough to hold in memory for the length of one
 * request, so it is loaded once into flat maps and every subsequent question
 * is an array lookup. `forgetCache()` exists because a test and an import both
 * need to see their own writes.
 *
 * WRITES LIVE HERE TOO, AND ONLY FOR IMPORT
 *
 * `import*()` is reached from the CLI importer and from tests. Nothing on a
 * request path calls it, and the resolver holds no method that can write —
 * which is §16's "the resolver is read-only" made structural rather than
 * remembered.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Geography\GeoAliasScope;
use Twiza\Solidarity\Domain\Geography\GeoNormaliser;
use Twiza\Solidarity\Domain\Geography\PostcodeFormat;

final class GeoReferenceRepository
{
    public const TABLE_ALIAS = 'ts_geo_alias';
    public const TABLE_POSTCODE = 'ts_geo_postcode';

    public const SOURCE_IMPORT = 'import';
    public const SOURCE_MANUAL = 'manual';

    /**
     * Request-local, and static so the observer's several collaborators share
     * one load rather than each building their own.
     *
     * @var array<string, mixed>|null
     */
    private static $cache;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /** After an import, after a test fixture — anything that changed the reference. */
    public static function forgetCache(): void
    {
        self::$cache = null;
    }

    /* ═════════════════════════ reading ═════════════════════════ */

    /**
     * Every map the resolver needs, built in five queries.
     *
     * @return array{
     *   postcodes: array<string, array{region:int, province:int|null, city:int|null, ambiguous:bool}>,
     *   cities: array<string, int[]>,
     *   provinces: array<string, int[]>,
     *   regions: array<string, int[]>,
     *   aliases: array<string, array<string, int>>,
     *   city_index: array<int, array{region:int, province:int|null}>,
     *   province_index: array<int, array{region:int}>,
     *   region_ids: int[],
     *   loaded: bool
     * }
     */
    public function maps(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $maps = [
            'postcodes' => [],
            'cities' => [],
            'provinces' => [],
            'regions' => [],
            'aliases' => [GeoAliasScope::CITY => [], GeoAliasScope::PROVINCE => [], GeoAliasScope::REGION => []],
            'city_index' => [],
            'province_index' => [],
            'region_ids' => [],
            'loaded' => false,
        ];

        try {
            $maps = $this->loadRegions($maps);
            $maps = $this->loadProvinces($maps);
            $maps = $this->loadCities($maps);
            $maps = $this->loadAliases($maps);
            $maps = $this->loadPostcodes($maps);
            $maps['loaded'] = true;
        } catch (\Throwable $e) {
            /* A reference that cannot be read produces `unresolved`, never a
               half-populated map that would resolve some addresses and not
               others for reasons nobody could reconstruct. */
            $maps['loaded'] = false;
        }

        self::$cache = $maps;

        return $maps;
    }

    /**
     * @param array<string, mixed> $maps
     *
     * @return array<string, mixed>
     */
    private function loadRegions(array $maps): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT r.`id_ts_geo_region` AS `id`, r.`code`, l.`name`
               FROM `' . _DB_PREFIX_ . GeographyRepository::TABLE_REGION . '` r
               LEFT JOIN `' . _DB_PREFIX_ . GeographyRepository::TABLE_REGION_LANG . '` l
                   ON l.`id_ts_geo_region` = r.`id_ts_geo_region`
              WHERE r.`active` = 1');

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $maps['region_ids'][$id] = $id;

            foreach ([(string) $row['code'], (string) ($row['name'] ?? '')] as $candidate) {
                $key = GeoNormaliser::normalise($candidate);

                if ($key === '' || GeoNormaliser::isPlaceholder($key)) {
                    continue;
                }

                $maps['regions'][$key][$id] = $id;
            }
        }

        return $maps;
    }

    /**
     * @param array<string, mixed> $maps
     *
     * @return array<string, mixed>
     */
    private function loadProvinces(array $maps): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT p.`id_ts_geo_province` AS `id`, p.`id_ts_geo_region` AS `region`, p.`code`, l.`name`
               FROM `' . _DB_PREFIX_ . GeographyRepository::TABLE_PROVINCE . '` p
               LEFT JOIN `' . _DB_PREFIX_ . GeographyRepository::TABLE_PROVINCE_LANG . '` l
                   ON l.`id_ts_geo_province` = p.`id_ts_geo_province`
              WHERE p.`active` = 1');

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $maps['province_index'][$id] = ['region' => (int) $row['region']];

            foreach ([(string) $row['code'], (string) ($row['name'] ?? '')] as $candidate) {
                $key = GeoNormaliser::normalise($candidate);

                if ($key === '' || GeoNormaliser::isPlaceholder($key)) {
                    continue;
                }

                $maps['provinces'][$key][$id] = $id;
            }
        }

        return $maps;
    }

    /**
     * @param array<string, mixed> $maps
     *
     * @return array<string, mixed>
     */
    private function loadCities(array $maps): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT c.`id_ts_geo_city` AS `id`, c.`id_ts_geo_region` AS `region`,
                    c.`id_ts_geo_province` AS `province`, c.`code`, l.`name`
               FROM `' . _DB_PREFIX_ . GeographyRepository::TABLE_CITY . '` c
               LEFT JOIN `' . _DB_PREFIX_ . GeographyRepository::TABLE_CITY_LANG . '` l
                   ON l.`id_ts_geo_city` = c.`id_ts_geo_city`
              WHERE c.`active` = 1');

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $maps['city_index'][$id] = [
                'region' => (int) $row['region'],
                'province' => $row['province'] === null ? null : (int) $row['province'],
            ];

            foreach ([(string) $row['code'], (string) ($row['name'] ?? '')] as $candidate) {
                $key = GeoNormaliser::normalise($candidate);

                if ($key === '' || GeoNormaliser::isPlaceholder($key)) {
                    continue;
                }

                $maps['cities'][$key][$id] = $id;
            }
        }

        return $maps;
    }

    /**
     * @param array<string, mixed> $maps
     *
     * @return array<string, mixed>
     */
    private function loadAliases(array $maps): array
    {
        if (!$this->tableExists(self::TABLE_ALIAS)) {
            return $maps;
        }

        $rows = (array) $this->db->executeS(
            'SELECT `scope`, `id_target`, `alias_normalised`
               FROM `' . _DB_PREFIX_ . self::TABLE_ALIAS . '`');

        foreach ($rows as $row) {
            $scope = (string) $row['scope'];

            if (!GeoAliasScope::isValid($scope)) {
                continue;
            }

            $maps['aliases'][$scope][(string) $row['alias_normalised']] = (int) $row['id_target'];
        }

        return $maps;
    }

    /**
     * @param array<string, mixed> $maps
     *
     * @return array<string, mixed>
     */
    private function loadPostcodes(array $maps): array
    {
        if (!$this->tableExists(self::TABLE_POSTCODE)) {
            return $maps;
        }

        $rows = (array) $this->db->executeS(
            'SELECT `postcode`, `id_ts_geo_region`, `id_ts_geo_province`, `id_ts_geo_city`, `is_ambiguous`
               FROM `' . _DB_PREFIX_ . self::TABLE_POSTCODE . '`');

        foreach ($rows as $row) {
            $maps['postcodes'][(string) $row['postcode']] = [
                'region' => (int) $row['id_ts_geo_region'],
                'province' => $row['id_ts_geo_province'] === null ? null : (int) $row['id_ts_geo_province'],
                'city' => $row['id_ts_geo_city'] === null ? null : (int) $row['id_ts_geo_city'],
                'ambiguous' => (int) $row['is_ambiguous'] === 1,
            ];
        }

        return $maps;
    }

    /* ═════════════════════════ counting ═════════════════════════ */

    /** @return array<string, int> */
    public function counts(): array
    {
        $out = [];

        foreach ([
            'regions' => GeographyRepository::TABLE_REGION,
            'provinces' => GeographyRepository::TABLE_PROVINCE,
            'cities' => GeographyRepository::TABLE_CITY,
            'aliases' => self::TABLE_ALIAS,
            'postcodes' => self::TABLE_POSTCODE,
        ] as $label => $table) {
            $out[$label] = $this->tableExists($table)
                ? (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . $table . '`')
                : 0;
        }

        return $out;
    }

    /**
     * Is there enough reference data to resolve anything at all?
     *
     * The honest question for §28: with no province and no city, the resolver
     * is correct and useless, and a coverage report that did not say so would
     * be reporting the dataset's absence as the resolver's failure.
     */
    public function hasSubRegionalReference(): bool
    {
        $counts = $this->counts();

        return $counts['provinces'] > 0 || $counts['cities'] > 0 || $counts['postcodes'] > 0;
    }

    public function tableExists(string $table): bool
    {
        try {
            $rows = $this->db->executeS(
                'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

            return is_array($rows) && $rows !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }

    /* ═════════════════════════ import ═════════════════════════ */

    /**
     * One alias, with every quality gate of §8 applied before it is stored.
     *
     * The gates are here rather than in the CLI on purpose: a future BO screen
     * or a test fixture must not be able to create an alias the importer would
     * have refused.
     *
     * @return array{stored: bool, reason: string}
     */
    public function storeAlias(string $scope, int $idTarget, string $raw, string $source): array
    {
        if (!GeoAliasScope::isValid($scope)) {
            return ['stored' => false, 'reason' => 'unknown_scope'];
        }

        $normalised = GeoNormaliser::normalise($raw);

        if ($normalised === '' || GeoNormaliser::isPlaceholder($normalised)) {
            return ['stored' => false, 'reason' => 'alias_not_meaningful'];
        }

        if (!$this->targetExists($scope, $idTarget)) {
            return ['stored' => false, 'reason' => 'target_missing'];
        }

        /* §8 — "aliases must map to exactly one canonical geography target".
           Checked here AND enforced by a unique index, because an import that
           silently replaced an existing mapping would change how historical
           addresses resolve without anybody deciding to. */
        $existing = $this->db->executeS(
            'SELECT `id_target` FROM `' . _DB_PREFIX_ . self::TABLE_ALIAS . '`
              WHERE `scope` = \'' . pSQL($scope) . '\'
                AND `alias_normalised` = \'' . pSQL($normalised) . '\'');

        if (is_array($existing) && $existing !== []) {
            return (int) $existing[0]['id_target'] === $idTarget
                ? ['stored' => false, 'reason' => 'already_present']
                : ['stored' => false, 'reason' => 'alias_collision'];
        }

        $now = date('Y-m-d H:i:s');

        $ok = $this->db->insert(self::TABLE_ALIAS, [
            'scope' => pSQL($scope),
            'id_target' => $idTarget,
            'alias_normalised' => pSQL($normalised),
            'alias_raw' => pSQL(trim($raw)),
            'script' => pSQL(GeoNormaliser::script($raw)),
            'source' => pSQL($source),
            'created_at' => $now,
        ]);

        self::forgetCache();

        return ['stored' => (bool) $ok, 'reason' => $ok ? '' : 'insert_failed'];
    }

    /**
     * One postcode mapping, with the hierarchy verified before it is stored.
     *
     * §6/§12: a postcode that names a city must name that city's province and
     * region too, or the strongest signal in the resolver would carry a
     * contradiction. `is_ambiguous` is how a postcode covering several
     * localities is expressed honestly: region kept, city dropped (§9).
     *
     * @return array{stored: bool, reason: string}
     */
    public function storePostcode(
        string $postcode,
        int $idRegion,
        ?int $idProvince,
        ?int $idCity,
        bool $ambiguous,
        string $source
    ): array {
        $normalised = PostcodeFormat::normalise($postcode);

        if ($normalised === null) {
            return ['stored' => false, 'reason' => 'postcode_malformed'];
        }

        if (PostcodeFormat::isPlaceholder($normalised)) {
            /* Mapping `00000` would resolve four fifths of this shop's
               addresses to one region on the strength of a default value. */
            return ['stored' => false, 'reason' => 'postcode_is_software_placeholder'];
        }

        $hierarchy = $this->verifyHierarchy($idRegion, $idProvince, $idCity);

        if ($hierarchy !== '') {
            return ['stored' => false, 'reason' => $hierarchy];
        }

        if ($ambiguous && $idCity !== null) {
            return ['stored' => false, 'reason' => 'ambiguous_postcode_cannot_name_a_city'];
        }

        $existing = $this->db->executeS(
            'SELECT `id_ts_geo_region` FROM `' . _DB_PREFIX_ . self::TABLE_POSTCODE . '`
              WHERE `postcode` = \'' . pSQL($normalised) . '\'');

        if (is_array($existing) && $existing !== []) {
            return ['stored' => false, 'reason' => 'already_present'];
        }

        $ok = $this->db->insert(self::TABLE_POSTCODE, [
            'postcode' => pSQL($normalised),
            'id_ts_geo_region' => $idRegion,
            'id_ts_geo_province' => $idProvince,
            'id_ts_geo_city' => $idCity,
            'is_ambiguous' => $ambiguous ? 1 : 0,
            'source' => pSQL($source),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        self::forgetCache();

        return ['stored' => (bool) $ok, 'reason' => $ok ? '' : 'insert_failed'];
    }

    /**
     * §6 — no orphan, no cross-parent, no circular relationship.
     *
     * @return string empty when the chain is sound, otherwise the reason
     */
    public function verifyHierarchy(int $idRegion, ?int $idProvince, ?int $idCity): string
    {
        $maps = $this->maps();

        if (!isset($maps['region_ids'][$idRegion])) {
            return 'region_missing';
        }

        if ($idProvince !== null) {
            if (!isset($maps['province_index'][$idProvince])) {
                return 'province_missing';
            }

            if ($maps['province_index'][$idProvince]['region'] !== $idRegion) {
                return 'province_belongs_to_another_region';
            }
        }

        if ($idCity !== null) {
            if (!isset($maps['city_index'][$idCity])) {
                return 'city_missing';
            }

            if ($maps['city_index'][$idCity]['region'] !== $idRegion) {
                return 'city_belongs_to_another_region';
            }

            $cityProvince = $maps['city_index'][$idCity]['province'];

            if ($idProvince !== null && $cityProvince !== null && $cityProvince !== $idProvince) {
                return 'city_belongs_to_another_province';
            }
        }

        return '';
    }

    private function targetExists(string $scope, int $idTarget): bool
    {
        $maps = $this->maps();

        switch ($scope) {
            case GeoAliasScope::CITY:
                return isset($maps['city_index'][$idTarget]);
            case GeoAliasScope::PROVINCE:
                return isset($maps['province_index'][$idTarget]);
            case GeoAliasScope::REGION:
                return isset($maps['region_ids'][$idTarget]);
            default:
                return false;
        }
    }

    /**
     * Resolve a code to its id, so an import file can name `MA-06` rather than
     * a database id that differs between installations.
     */
    public function idByCode(string $scope, string $code): int
    {
        $tables = [
            GeoAliasScope::REGION => [GeographyRepository::TABLE_REGION, 'id_ts_geo_region'],
            GeoAliasScope::PROVINCE => [GeographyRepository::TABLE_PROVINCE, 'id_ts_geo_province'],
            GeoAliasScope::CITY => [GeographyRepository::TABLE_CITY, 'id_ts_geo_city'],
        ];

        if (!isset($tables[$scope])) {
            return 0;
        }

        [$table, $column] = $tables[$scope];

        $rows = (array) $this->db->executeS(
            'SELECT `' . $column . '` AS `id` FROM `' . _DB_PREFIX_ . $table . '`
              WHERE `code` = \'' . pSQL(trim($code)) . '\'');

        return $rows === [] ? 0 : (int) $rows[0]['id'];
    }
}
