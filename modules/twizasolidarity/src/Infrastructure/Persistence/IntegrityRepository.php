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
     * @param int $defaultLangId store default language
     *
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(int $defaultLangId): array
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
            'AdminTsGeography'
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
            'AdminTsGeography'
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
            /* The legacy module's tables are gone entirely. Every link into it
               is dangling by definition — which is exactly the scenario ADR-025
               refuses to let become a foreign-key failure. */
            $from = 'FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                     WHERE c.`external_source` = \'' . pSQL(ExternalLink::SOURCE_COOPERATIVEMAKER) . '\'
                       AND c.`external_id` IS NOT NULL';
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
            'AdminTsGeography'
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
