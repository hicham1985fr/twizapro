<?php
/**
 * TWIZA Solidarity — integrity checks.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. Every method issues SELECT statements only.        │
 * │  Nothing here repairs, updates, deletes or creates anything, and no     │
 * │  caller is offered an "auto-fix" (P2.11).                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Each check returns a count plus a small sample, so the back office can say
 * "7 problems, here are the first few" without loading an unbounded result set.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Cooperative\ExternalLink;

if (!defined('_PS_VERSION_')) {
    exit;
}

class IntegrityRepository
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    /**
     * Marker identifying disposable verification records. Mirrors
     * FixtureCleaner::FIXTURE_PREFIX; duplicated as a literal here so this
     * read-only class has no dependency on the maintenance namespace.
     */
    public const FIXTURE_PREFIX = 'TEST-';

    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    private function legacyTableExists(): bool
    {
        return (bool) $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . 'cooperative') . '\''
        );
    }

    /**
     * Run every check.
     *
     * @param int      $defaultLangId        store default language
     * @param string[] $protectedRegionCodes  seeded region codes, never reported as deletable
     *
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(int $defaultLangId, array $protectedRegionCodes = []): array
    {
        return [
            $this->cooperativesWithoutDefaultTranslation($defaultLangId),
            $this->cooperativesWithMissingRegion(),
            $this->provincesWithMissingRegion(),
            $this->citiesInconsistentWithProvince(),
            $this->cooperativesWithInconsistentProvince(),
            $this->cooperativesWithInconsistentCity(),
            $this->activeCooperativesOnInactiveGeography(),
            $this->duplicateExternalLinks(),
            $this->brokenLegacyLinks(),
            $this->unknownExternalSources(),
            $this->duplicateRegionCodes(),
            $this->duplicateCooperativeCodes(),
            /* ── added in P2.5 ── */
            $this->testFixtureRecords(),
            $this->unusedNonSeededRegions($protectedRegionCodes),
            $this->disabledGeographyUnderActiveCooperatives(),
            $this->archivedCooperativesStillActive(),
            $this->externalIdWithoutSource(),
            $this->orphanTranslations(),
        ];
    }

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    private function result(string $key, string $severity, string $countSql, string $sampleSql, string $target): array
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
            'target' => $target,
        ];
    }

    /* ═══════════════════════ Translation completeness ═══════════════════════ */

    private function cooperativesWithoutDefaultTranslation(int $defaultLangId): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                     ON cl.`id_ts_cooperative` = c.`id_ts_cooperative`
                     AND cl.`id_lang` = ' . (int) $defaultLangId . '
                 WHERE cl.`id_ts_cooperative` IS NULL
                    OR TRIM(COALESCE(cl.`display_name`, \'\')) = \'\'';

        return $this->result(
            'cooperative_missing_default_translation',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT c.`code` ' . $from,
            'AdminTsCooperatives'
        );
    }

    /* ═══════════════════════ Geography consistency ═══════════════════════ */

    private function cooperativesWithMissingRegion(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_region` r
                     ON r.`id_ts_geo_region` = c.`id_ts_geo_region`
                 WHERE r.`id_ts_geo_region` IS NULL';

        return $this->result(
            'cooperative_missing_region',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT c.`code` ' . $from,
            'AdminTsCooperatives'
        );
    }

    private function provincesWithMissingRegion(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_geo_province` p
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_region` r
                     ON r.`id_ts_geo_region` = p.`id_ts_geo_region`
                 WHERE r.`id_ts_geo_region` IS NULL';

        return $this->result(
            'province_missing_region',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT p.`code` ' . $from,
            'AdminTwizaGeography'
        );
    }

    private function citiesInconsistentWithProvince(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_geo_city` c
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_geo_province` p
                     ON p.`id_ts_geo_province` = c.`id_ts_geo_province`
                 WHERE c.`id_ts_geo_province` IS NOT NULL
                   AND p.`id_ts_geo_region` <> c.`id_ts_geo_region`';

        return $this->result(
            'city_province_region_mismatch',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT COALESCE(c.`code`, CONCAT(\'#\', c.`id_ts_geo_city`)) ' . $from,
            'AdminTwizaGeography'
        );
    }

    private function cooperativesWithInconsistentProvince(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_geo_province` p
                     ON p.`id_ts_geo_province` = c.`id_ts_geo_province`
                 WHERE c.`id_ts_geo_province` IS NOT NULL
                   AND p.`id_ts_geo_region` <> c.`id_ts_geo_region`';

        return $this->result(
            'cooperative_province_region_mismatch',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT c.`code` ' . $from,
            'AdminTsCooperatives'
        );
    }

    private function cooperativesWithInconsistentCity(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                 INNER JOIN `' . _DB_PREFIX_ . 'ts_geo_city` ct
                     ON ct.`id_ts_geo_city` = c.`id_ts_geo_city`
                 WHERE c.`id_ts_geo_city` IS NOT NULL
                   AND ct.`id_ts_geo_region` <> c.`id_ts_geo_region`';

        return $this->result(
            'cooperative_city_region_mismatch',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT c.`code` ' . $from,
            'AdminTsCooperatives'
        );
    }

    private function activeCooperativesOnInactiveGeography(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_region` r
                     ON r.`id_ts_geo_region` = c.`id_ts_geo_region`
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_province` p
                     ON p.`id_ts_geo_province` = c.`id_ts_geo_province`
                 LEFT JOIN `' . _DB_PREFIX_ . 'ts_geo_city` ct
                     ON ct.`id_ts_geo_city` = c.`id_ts_geo_city`
                 WHERE c.`active` = 1
                   AND (r.`active` = 0
                        OR (p.`id_ts_geo_province` IS NOT NULL AND p.`active` = 0)
                        OR (ct.`id_ts_geo_city` IS NOT NULL AND ct.`active` = 0))';

        return $this->result(
            'active_cooperative_inactive_geography',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT c.`code` ' . $from,
            'AdminTsCooperatives'
        );
    }

    /* ═══════════════════════ External links ═══════════════════════ */

    private function duplicateExternalLinks(): array
    {
        $inner = 'SELECT `external_source`, `external_id`, COUNT(*) n
                  FROM `' . _DB_PREFIX_ . 'ts_cooperative`
                  WHERE `external_source` IS NOT NULL AND `external_id` IS NOT NULL
                  GROUP BY `external_source`, `external_id`
                  HAVING n > 1';

        return $this->result(
            'external_link_duplicate',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) FROM (' . $inner . ') d',
            'SELECT CONCAT(d.`external_source`, \'#\', d.`external_id`) FROM (' . $inner . ') d',
            'AdminTsCooperatives'
        );
    }

    private function brokenLegacyLinks(): array
    {
        if (!$this->legacyTableExists()) {
            /* The legacy module's tables are gone entirely — and since the
               directory was migrated into this module, that is the finished
               state rather than a fault.

               This branch used to report every pointer as dangling, which was
               right while cooperativemaker was a module that might have been
               damaged. It was retired deliberately, after its 195 cooperatives
               were brought across, so `external_source` and `external_id` are
               now a historical record of where each one came from. Reporting
               195 broken links for a completed migration would bury the one
               that might genuinely need attention.

               ADR-025 still holds: the pointer was never a foreign key, which
               is precisely why removing the other side of it breaks nothing. */
            $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                     WHERE 1 = 0';
        } else {
            $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                     LEFT JOIN `' . _DB_PREFIX_ . 'cooperative` lc
                         ON lc.`id_cooperative` = c.`external_id`
                     WHERE c.`external_source` = \'' . pSQL(ExternalLink::SOURCE_COOPERATIVEMAKER) . '\'
                       AND c.`external_id` IS NOT NULL
                       AND lc.`id_cooperative` IS NULL';
        }

        return $this->result(
            'external_link_broken',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT c.`code` ' . $from,
            'AdminTsCooperatives'
        );
    }

    private function unknownExternalSources(): array
    {
        $known = array_map(
            static function (string $source) {
                return '\'' . pSQL($source) . '\'';
            },
            ExternalLink::knownSources()
        );

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                 WHERE c.`external_source` IS NOT NULL
                   AND c.`external_source` NOT IN (' . implode(',', $known) . ')';

        return $this->result(
            'external_source_unknown',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT CONCAT(c.`code`, \' -> \', c.`external_source`) ' . $from,
            'AdminTsCooperatives'
        );
    }

    /* ═══════════════════════ Code uniqueness ═══════════════════════ */

    private function duplicateRegionCodes(): array
    {
        $inner = 'SELECT `code`, COUNT(*) n FROM `' . _DB_PREFIX_ . 'ts_geo_region`
                  GROUP BY `code` HAVING n > 1';

        return $this->result(
            'region_code_duplicate',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) FROM (' . $inner . ') d',
            'SELECT d.`code` FROM (' . $inner . ') d',
            'AdminTwizaGeography'
        );
    }

    private function duplicateCooperativeCodes(): array
    {
        $inner = 'SELECT `code`, COUNT(*) n FROM `' . _DB_PREFIX_ . 'ts_cooperative`
                  GROUP BY `code` HAVING n > 1';

        return $this->result(
            'cooperative_code_duplicate',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) FROM (' . $inner . ') d',
            'SELECT d.`code` FROM (' . $inner . ') d',
            'AdminTsCooperatives'
        );
    }

    /* ═══════════════════════ P2.5 additions ═══════════════════════ */

    /**
     * Records still carrying the `TEST-` fixture marker.
     *
     * This is the baseline-cleanliness check: a production database must report
     * zero. It scans cooperatives, provinces and cities in one pass.
     */
    private function testFixtureRecords(): array
    {
        $marker = pSQL(self::FIXTURE_PREFIX);

        $union = 'SELECT CONCAT(\'cooperative:\', `code`) AS ref
                  FROM `' . _DB_PREFIX_ . 'ts_cooperative` WHERE `code` LIKE \'' . $marker . '%\'
                  UNION ALL
                  SELECT CONCAT(\'province:\', `code`)
                  FROM `' . _DB_PREFIX_ . 'ts_geo_province` WHERE `code` LIKE \'' . $marker . '%\'
                  UNION ALL
                  SELECT CONCAT(\'city:\', `code`)
                  FROM `' . _DB_PREFIX_ . 'ts_geo_city` WHERE `code` LIKE \'' . $marker . '%\'';

        return $this->result(
            'test_fixture_records',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) FROM (' . $union . ') f',
            'SELECT f.`ref` FROM (' . $union . ') f',
            'AdminTwizaGeography'
        );
    }

    /**
     * Regions that are neither seeded reference data nor referenced by anything.
     *
     * Informational: such a region is a candidate for guarded deletion, not a
     * fault. Reported so leftovers get noticed instead of accumulating.
     *
     * @param string[] $protectedCodes
     */
    private function unusedNonSeededRegions(array $protectedCodes): array
    {
        $exclusion = '';

        if ($protectedCodes !== []) {
            $quoted = array_map(
                static function (string $code) {
                    return '\'' . pSQL($code) . '\'';
                },
                $protectedCodes
            );
            $exclusion = ' AND r.`code` NOT IN (' . implode(',', $quoted) . ')';
        }

        $from = 'FROM `' . _DB_PREFIX_ . 'ts_geo_region` r
                 WHERE NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_geo_province` p
                                    WHERE p.`id_ts_geo_region` = r.`id_ts_geo_region`)
                   AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_geo_city` c
                                    WHERE c.`id_ts_geo_region` = r.`id_ts_geo_region`)
                   AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_cooperative` co
                                    WHERE co.`id_ts_geo_region` = r.`id_ts_geo_region`)' . $exclusion;

        return $this->result(
            'region_unused_non_seeded',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT r.`code` ' . $from,
            'AdminTwizaGeography'
        );
    }

    /**
     * Disabled provinces or cities still referenced by an ACTIVE cooperative.
     *
     * Distinct from "active cooperative on disabled geography": this one is
     * reported from the geography side, so it points at the record that needs
     * re-enabling rather than at the cooperative.
     */
    private function disabledGeographyUnderActiveCooperatives(): array
    {
        $union = 'SELECT CONCAT(\'province:\', p.`code`) AS ref
                  FROM `' . _DB_PREFIX_ . 'ts_geo_province` p
                  INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                      ON c.`id_ts_geo_province` = p.`id_ts_geo_province`
                  WHERE p.`active` = 0 AND c.`active` = 1
                  UNION
                  SELECT CONCAT(\'city:\', COALESCE(ci.`code`, CONCAT(\'#\', ci.`id_ts_geo_city`)))
                  FROM `' . _DB_PREFIX_ . 'ts_geo_city` ci
                  INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c2
                      ON c2.`id_ts_geo_city` = ci.`id_ts_geo_city`
                  WHERE ci.`active` = 0 AND c2.`active` = 1';

        return $this->result(
            'disabled_geography_active_cooperative',
            self::SEVERITY_WARNING,
            'SELECT COUNT(*) FROM (' . $union . ') d',
            'SELECT d.`ref` FROM (' . $union . ') d',
            'AdminTwizaGeography'
        );
    }

    /**
     * Archived cooperatives that are somehow still active.
     *
     * `archive()` forces `active = 0`, so this can only arise from direct
     * database editing. It is an error because later phases read `active` to
     * decide whether a cooperative may supply stock.
     */
    private function archivedCooperativesStillActive(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                 WHERE c.`status` = \'archived\'
                   AND c.`active` = 1';

        return $this->result(
            'archived_cooperative_still_active',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT c.`code` ' . $from,
            'AdminTsCooperatives'
        );
    }

    /**
     * An external id with no external source — the invariant `ExternalLink`
     * enforces on save, re-checked here in case a row was edited directly.
     */
    private function externalIdWithoutSource(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                 WHERE c.`external_id` IS NOT NULL
                   AND (c.`external_source` IS NULL OR TRIM(c.`external_source`) = \'\')';

        return $this->result(
            'external_id_without_source',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT c.`code` ' . $from,
            'AdminTsCooperatives'
        );
    }

    /**
     * Translation rows whose parent record is gone.
     *
     * Guarded deletion removes translations inside the same transaction, so this
     * must stay at zero. A non-zero count means a parent row was deleted outside
     * the repository.
     */
    private function orphanTranslations(): array
    {
        $parts = [];

        foreach ([
            ['ts_geo_region_lang', 'ts_geo_region', 'id_ts_geo_region'],
            ['ts_geo_province_lang', 'ts_geo_province', 'id_ts_geo_province'],
            ['ts_geo_city_lang', 'ts_geo_city', 'id_ts_geo_city'],
            ['ts_cooperative_lang', 'ts_cooperative', 'id_ts_cooperative'],
        ] as [$langTable, $table, $key]) {
            $parts[] = 'SELECT CONCAT(\'' . $table . ':\', l.`' . $key . '`) AS ref
                        FROM `' . _DB_PREFIX_ . $langTable . '` l
                        LEFT JOIN `' . _DB_PREFIX_ . $table . '` p ON p.`' . $key . '` = l.`' . $key . '`
                        WHERE p.`' . $key . '` IS NULL';
        }

        $union = implode(' UNION ALL ', $parts);

        return $this->result(
            'orphan_translation_rows',
            self::SEVERITY_ERROR,
            'SELECT COUNT(*) FROM (' . $union . ') o',
            'SELECT o.`ref` FROM (' . $union . ') o',
            'AdminTwizaGeography'
        );
    }

    /* ═══════════════════════ Legacy review support ═══════════════════════ */

    /**
     * Read-only snapshot of cooperativemaker's data, for the manual linking
     * review. Never modifies the legacy tables (P2.5).
     *
     * @return array<int, array<string, mixed>>
     */
    public function legacyCooperatives(int $frLangId, int $arLangId): array
    {
        if (!$this->legacyTableExists()) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT c.`id_cooperative`, c.`id_territoire`, c.`active`, c.`position`,
                    MAX(CASE WHEN l.`id_lang` = ' . (int) $frLangId . ' THEN l.`name` END) AS name_fr,
                    MAX(CASE WHEN l.`id_lang` = ' . (int) $arLangId . ' THEN l.`name` END) AS name_ar,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'cooperative_product` cp
                       WHERE cp.`id_cooperative` = c.`id_cooperative`) AS product_links,
                    (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative` tc
                       WHERE tc.`external_source` = \'' . pSQL(ExternalLink::SOURCE_COOPERATIVEMAKER) . '\'
                         AND tc.`external_id` = c.`id_cooperative`) AS linked
             FROM `' . _DB_PREFIX_ . 'cooperative` c
             LEFT JOIN `' . _DB_PREFIX_ . 'cooperative_lang` l ON l.`id_cooperative` = c.`id_cooperative`
             GROUP BY c.`id_cooperative`
             ORDER BY c.`position` ASC, c.`id_cooperative` ASC'
        );

        return is_array($rows) ? $rows : [];
    }
}
