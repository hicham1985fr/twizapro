<?php
/**
 * TWIZA Solidarity — sales point integrity checks (P3).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. SELECT statements only. Nothing repairs anything, │
 * │  and no caller is offered an auto-fix.                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Kept separate from IntegrityRepository so each file stays legible; both are
 * consumed by DiagnosticsService and follow the same result shape.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\SalesPoint\Capabilities;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

class SalesPointIntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    public const FIXTURE_PREFIX = 'TEST-';

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * All sales-point checks.
     *
     * Returns an empty array when the schema-3 tables are absent, so the health
     * page keeps working on an installation that has not upgraded yet.
     *
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(int $defaultLangId, int $defaultSalesPointId): array
    {
        /* Schema conformance runs FIRST and unconditionally. These checks exist
           to catch a schema that contradicts the architecture, so guarding them
           behind "the schema looks normal" would disable them in exactly the
           case they are for. */
        $checks = $this->schemaConformanceChecks();

        if (!$this->tableExists('ts_sales_point')) {
            return $checks;
        }

        return array_merge($checks, [
            $this->pointsWithoutDefaultTranslation($defaultLangId),
            $this->pointsWithMissingRegion(),
            $this->pointsWithMissingProvince(),
            $this->pointsWithMissingCity(),
            $this->pointsWithGeographyMismatch(),
            $this->activePointsWithNonActiveStatus(),
            $this->archivedPointsStillActive(),
            $this->fulfilWithoutStorage(),
            $this->receiveWithoutStorage(),
            $this->storageCapableWithoutLocation(),
            $this->duplicateLocationCodes(),
            $this->locationsWithMissingPoint(),
            $this->activeLocationsUnderArchivedPoint(),
            $this->invalidOpeningHours(),
            $this->defaultPointMissing($defaultSalesPointId),
            $this->defaultPointInactive($defaultSalesPointId),
            $this->defaultPointCannotFulfil($defaultSalesPointId),
            $this->testFixtureRecords(),
            $this->orphanTranslations(),
        ]);
    }

    /* ═══════════════════════ Schema conformance ═══════════════════════ */

    /**
     * Four checks that the *schema* still matches the architecture.
     *
     * Each operational concern has exactly one authoritative representation
     * (ADR-040). A second, contradicting representation is not a data problem —
     * it is a structural one, and it would silently outrank the correct source
     * the moment something read it. These four look for that.
     *
     * There is deliberately **no** "point type disagrees with capabilities"
     * check. The type is descriptive; a shop that cannot sell in store is an
     * unusual sales point, not a broken one (ADR-034).
     *
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function schemaConformanceChecks(): array
    {
        return [
            $this->obsoleteDefaultColumn(),
            $this->obsoleteSellableColumn(),
            $this->hoursTableMissing(),
            $this->hoursJsonColumn(),
        ];
    }

    /** A persisted default-fulfilment boolean would contradict the config key. */
    private function obsoleteDefaultColumn(): array
    {
        $found = $this->columnsMatching('ts_sales_point', [
            'is_default_fulfilment', 'is_default_fulfillment', 'is_default',
            'default_fulfilment', 'default_fulfillment',
        ]);

        return $this->staticResult(
            'schema_obsolete_default_column',
            self::SEVERITY_ERROR,
            count($found),
            implode(', ', $found)
        );
    }

    /** A persisted sellability boolean would contradict LocationType. */
    private function obsoleteSellableColumn(): array
    {
        $found = $this->columnsMatching('ts_storage_location', ['is_sellable', 'sellable']);

        return $this->staticResult(
            'schema_obsolete_sellable_column',
            self::SEVERITY_ERROR,
            count($found),
            implode(', ', $found)
        );
    }

    /** The relational hours table is the authoritative schedule. */
    private function hoursTableMissing(): array
    {
        return $this->staticResult(
            'schema_hours_table_missing',
            self::SEVERITY_ERROR,
            $this->tableExists('ts_sales_point_hours') ? 0 : 1,
            $this->tableExists('ts_sales_point_hours') ? '' : _DB_PREFIX_ . 'ts_sales_point_hours'
        );
    }

    /**
     * A serialised schedule anywhere would be a second source of truth.
     *
     * Looks for a schedule-shaped column on either table, and for any JSON
     * column on the hours table — the hours table stores TIME and TINYINT and
     * has no reason to hold a document.
     */
    private function hoursJsonColumn(): array
    {
        $found = [];

        foreach ($this->columnsMatching('ts_sales_point', ['opening_hours', 'hours_json', 'schedule']) as $column) {
            $found[] = 'ts_sales_point.' . $column;
        }

        if ($this->tableExists('ts_sales_point_hours')) {
            foreach ($this->db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . 'ts_sales_point_hours`') ?: [] as $row) {
                if (preg_match('/^(json|text|longtext|mediumtext)/i', (string) $row['Type'])) {
                    $found[] = 'ts_sales_point_hours.' . $row['Field'] . ' (' . $row['Type'] . ')';
                }
            }
        }

        return $this->staticResult(
            'schema_hours_json_column',
            self::SEVERITY_ERROR,
            count($found),
            implode(', ', $found)
        );
    }

    /**
     * Column names on a table that match any of the given names exactly.
     *
     * Exact rather than substring: `id_ts_sales_point_hours` contains "hours"
     * and is the perfectly correct primary key of the hours table.
     *
     * @param string[] $names
     *
     * @return string[]
     */
    private function columnsMatching(string $table, array $names): array
    {
        if (!$this->tableExists($table)) {
            return [];
        }

        $found = [];
        $wanted = array_map('strtolower', $names);

        foreach ($this->db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . $table . '`') ?: [] as $row) {
            if (in_array(strtolower((string) $row['Field']), $wanted, true)) {
                $found[] = (string) $row['Field'];
            }
        }

        return $found;
    }

    private function tableExists(string $table): bool
    {
        return (bool) $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\''
        );
    }

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    private function result(string $key, string $severity, string $countSql, string $sampleSql): array
    {
        $count = (int) $this->db->getValue($countSql);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS($sampleSql . ' LIMIT ' . self::SAMPLE_LIMIT);
            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(
                    static function (array $row) {
                        return (string) reset($row);
                    },
                    $rows
                ));
            }
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsSalesPoints',
        ];
    }

    /** A result computed without SQL, for the configuration-only checks. */
    private function staticResult(string $key, string $severity, int $count, string $sample): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsSalesPoints',
        ];
    }

    /* ═══════════════════════ Translation and geography ═══════════════════════ */

    private function pointsWithoutDefaultTranslation(int $defaultLangId): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                     ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point`
                     AND spl.`id_lang` = ' . (int) $defaultLangId . '
                 WHERE spl.`id_ts_sales_point` IS NULL
                    OR TRIM(COALESCE(spl.`name`, \'\')) = \'\'';

        return $this->result(
            'sales_point_missing_default_translation',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    private function pointsWithMissingRegion(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_region` r
                     ON r.`id_ts_geo_region` = sp.`id_ts_geo_region`
                 WHERE r.`id_ts_geo_region` IS NULL';

        return $this->result(
            'sales_point_missing_region',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    private function pointsWithMissingProvince(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_province` p
                     ON p.`id_ts_geo_province` = sp.`id_ts_geo_province`
                 WHERE sp.`id_ts_geo_province` IS NOT NULL
                   AND p.`id_ts_geo_province` IS NULL';

        return $this->result(
            'sales_point_missing_province',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    private function pointsWithMissingCity(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city` c
                     ON c.`id_ts_geo_city` = sp.`id_ts_geo_city`
                 WHERE sp.`id_ts_geo_city` IS NOT NULL
                   AND c.`id_ts_geo_city` IS NULL';

        return $this->result(
            'sales_point_missing_city',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    private function pointsWithGeographyMismatch(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_province` p
                     ON p.`id_ts_geo_province` = sp.`id_ts_geo_province`
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city` c
                     ON c.`id_ts_geo_city` = sp.`id_ts_geo_city`
                 WHERE (p.`id_ts_geo_province` IS NOT NULL AND p.`id_ts_geo_region` <> sp.`id_ts_geo_region`)
                    OR (c.`id_ts_geo_city` IS NOT NULL AND c.`id_ts_geo_region` <> sp.`id_ts_geo_region`)
                    OR (p.`id_ts_geo_province` IS NOT NULL AND c.`id_ts_geo_city` IS NOT NULL
                        AND c.`id_ts_geo_province` IS NOT NULL
                        AND c.`id_ts_geo_province` <> p.`id_ts_geo_province`)';

        return $this->result(
            'sales_point_geography_mismatch',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    /* ═══════════════════════ State invariants ═══════════════════════ */

    private function activePointsWithNonActiveStatus(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 WHERE sp.`active` = 1
                   AND sp.`status` <> \'' . pSQL(SalesPointStatus::ACTIVE) . '\'';

        return $this->result(
            'sales_point_active_without_active_status',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    private function archivedPointsStillActive(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 WHERE sp.`status` = \'' . pSQL(SalesPointStatus::ARCHIVED) . '\'
                   AND sp.`active` = 1';

        return $this->result(
            'sales_point_archived_still_active',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    /* ═══════════════════════ Capability invariants ═══════════════════════ */

    private function fulfilWithoutStorage(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 WHERE sp.`' . bqSQL(Capabilities::CAN_FULFILL_ORDERS) . '` = 1
                   AND sp.`' . bqSQL(Capabilities::CAN_STORE_STOCK) . '` = 0';

        return $this->result(
            'sales_point_fulfil_without_storage',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    private function receiveWithoutStorage(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 WHERE sp.`' . bqSQL(Capabilities::CAN_RECEIVE_STOCK) . '` = 1
                   AND sp.`' . bqSQL(Capabilities::CAN_STORE_STOCK) . '` = 0';

        return $this->result(
            'sales_point_receive_without_storage',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    private function storageCapableWithoutLocation(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
                 WHERE sp.`' . bqSQL(Capabilities::CAN_STORE_STOCK) . '` = 1
                   AND sp.`status` <> \'' . pSQL(SalesPointStatus::ARCHIVED) . '\'
                   AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_storage_location` sl
                                    WHERE sl.`id_ts_sales_point` = sp.`id_ts_sales_point`)';

        return $this->result(
            'sales_point_storage_without_location',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT sp.`code` ' . $from
        );
    }

    /* ═══════════════════════ Storage locations ═══════════════════════ */

    private function duplicateLocationCodes(): array
    {
        $inner = 'SELECT `id_ts_sales_point`, `code`, COUNT(*) n
                  FROM `' . _DB_PREFIX_ . 'ts_storage_location`
                  GROUP BY `id_ts_sales_point`, `code`
                  HAVING n > 1';

        return $this->result(
            'storage_location_duplicate_code',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) FROM (' . $inner . ') d',
            'SELECT CONCAT(d.`id_ts_sales_point`, \':\', d.`code`) FROM (' . $inner . ') d'
        );
    }

    private function locationsWithMissingPoint(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_storage_location` sl
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                     ON sp.`id_ts_sales_point` = sl.`id_ts_sales_point`
                 WHERE sp.`id_ts_sales_point` IS NULL';

        return $this->result(
            'storage_location_missing_point',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT sl.`code` ' . $from
        );
    }

    private function activeLocationsUnderArchivedPoint(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_storage_location` sl
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                     ON sp.`id_ts_sales_point` = sl.`id_ts_sales_point`
                 WHERE sl.`active` = 1
                   AND sp.`status` = \'' . pSQL(SalesPointStatus::ARCHIVED) . '\'';

        return $this->result(
            'storage_location_active_under_archived_point',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT CONCAT(sp.`code`, \':\', sl.`code`) ' . $from
        );
    }

    /* ═══════════════════════ Opening hours ═══════════════════════ */

    private function invalidOpeningHours(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_sales_point_hours` h
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point` sp
                     ON sp.`id_ts_sales_point` = h.`id_ts_sales_point`
                 WHERE h.`weekday` < 1 OR h.`weekday` > 7
                    OR (h.`is_closed` = 1 AND (h.`opens_at` IS NOT NULL OR h.`closes_at` IS NOT NULL))
                    OR (h.`is_closed` = 0 AND (h.`opens_at` IS NULL OR h.`closes_at` IS NULL))
                    OR (h.`is_closed` = 0 AND h.`opens_at` IS NOT NULL AND h.`closes_at` IS NOT NULL
                        AND h.`closes_at` <= h.`opens_at`)
                    OR sp.`id_ts_sales_point` IS NULL';

        return $this->result(
            'sales_point_invalid_hours',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT CONCAT(COALESCE(sp.`code`, \'?\'), \':day\', h.`weekday`) ' . $from
        );
    }

    /* ═══════════════════════ Default fulfilment ═══════════════════════ */

    private function defaultPointMissing(int $defaultId): array
    {
        if ($defaultId <= 0) {
            return $this->staticResult('default_fulfilment_missing', self::SEVERITY_ERROR, 0, '');
        }

        $exists = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_sales_point`
             WHERE `id_ts_sales_point` = ' . (int) $defaultId
        );

        return $this->staticResult(
            'default_fulfilment_missing',
            self::SEVERITY_ERROR,
            $exists === 0 ? 1 : 0,
            $exists === 0 ? ('#' . $defaultId) : ''
        );
    }

    private function defaultPointInactive(int $defaultId): array
    {
        if ($defaultId <= 0) {
            return $this->staticResult('default_fulfilment_inactive', self::SEVERITY_ERROR, 0, '');
        }

        $row = $this->db->getRow(
            'SELECT `code`, `active`, `status` FROM `' . _DB_PREFIX_ . 'ts_sales_point`
             WHERE `id_ts_sales_point` = ' . (int) $defaultId
        );

        if (!$row) {
            return $this->staticResult('default_fulfilment_inactive', self::SEVERITY_ERROR, 0, '');
        }

        $bad = ((int) $row['active'] !== 1 || (string) $row['status'] !== SalesPointStatus::ACTIVE);

        return $this->staticResult(
            'default_fulfilment_inactive',
            self::SEVERITY_ERROR,
            $bad ? 1 : 0,
            $bad ? (string) $row['code'] : ''
        );
    }

    private function defaultPointCannotFulfil(int $defaultId): array
    {
        if ($defaultId <= 0) {
            return $this->staticResult('default_fulfilment_cannot_fulfil', self::SEVERITY_ERROR, 0, '');
        }

        $row = $this->db->getRow(
            'SELECT `code`, `' . bqSQL(Capabilities::CAN_FULFILL_ORDERS) . '` AS can_fulfil
             FROM `' . _DB_PREFIX_ . 'ts_sales_point`
             WHERE `id_ts_sales_point` = ' . (int) $defaultId
        );

        if (!$row) {
            return $this->staticResult('default_fulfilment_cannot_fulfil', self::SEVERITY_ERROR, 0, '');
        }

        $bad = (int) $row['can_fulfil'] !== 1;

        return $this->staticResult(
            'default_fulfilment_cannot_fulfil',
            self::SEVERITY_ERROR,
            $bad ? 1 : 0,
            $bad ? (string) $row['code'] : ''
        );
    }

    /* ═══════════════════════ Baseline cleanliness ═══════════════════════ */

    private function testFixtureRecords(): array
    {
        $marker = pSQL(self::FIXTURE_PREFIX);

        $union = 'SELECT CONCAT(\'sales_point:\', `code`) AS ref
                  FROM `' . _DB_PREFIX_ . 'ts_sales_point` WHERE `code` LIKE \'' . $marker . '%\'
                  UNION ALL
                  SELECT CONCAT(\'storage_location:\', `code`)
                  FROM `' . _DB_PREFIX_ . 'ts_storage_location` WHERE `code` LIKE \'' . $marker . '%\'';

        return $this->result(
            'sales_point_test_fixture_records',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) FROM (' . $union . ') f',
            'SELECT f.`ref` FROM (' . $union . ') f'
        );
    }

    private function orphanTranslations(): array
    {
        $parts = [];

        foreach ([
            ['ts_sales_point_lang', 'ts_sales_point', 'id_ts_sales_point'],
            ['ts_storage_location_lang', 'ts_storage_location', 'id_ts_storage_location'],
        ] as [$langTable, $table, $key]) {
            $parts[] = 'SELECT CONCAT(\'' . $table . ':\', l.`' . $key . '`) AS ref
                        FROM `' . _DB_PREFIX_ . $langTable . '` l
                        LEFT JOIN `' . _DB_PREFIX_ . $table . '` p ON p.`' . $key . '` = l.`' . $key . '`
                        WHERE p.`' . $key . '` IS NULL';
        }

        $union = implode(' UNION ALL ', $parts);

        return $this->result(
            'sales_point_orphan_translations',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) FROM (' . $union . ') o',
            'SELECT o.`ref` FROM (' . $union . ') o'
        );
    }
}
