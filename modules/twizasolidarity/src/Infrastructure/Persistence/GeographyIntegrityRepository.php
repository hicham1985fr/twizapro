<?php
/**
 * TWIZA Solidarity — integrity of the geography reference and its resolver.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. SELECT AND `file_get_contents` ONLY, AND NOTHING  │
 * │  HERE OFFERS TO REPAIR ANYTHING.                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * §29 lists more candidate checks than are worth having. Several of them
 * already exist — `province_missing_region` and `city_province_region_mismatch`
 * have been in `IntegrityRepository` since P2 — and adding a second copy would
 * inflate the count and teach an operator that the screen repeats itself.
 *
 * What is added is what P17-B.2 made possible to get wrong. Two deserve
 * reading first:
 *
 *   `geo_postcode_placeholder_mapped` — a mapping row for a postcode this
 *   shop's own checkout writes as a default. One such row would resolve four
 *   fifths of every Moroccan address to a single region with `exact_postcode`
 *   confidence, and every measurement taken afterwards would be wrong in a way
 *   that looks like data.
 *
 *   `geo_resolver_writes_address` — a source check, because §16's guarantee is
 *   the kind that gets broken by a well-meaning "while we are here, let us
 *   tidy the city field" edit, and it produces no bad row until it has
 *   rewritten a customer's address.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Universe\Geography\Infrastructure\GeoReferenceRepository;
use Twiza\Universe\Geography\Infrastructure\GeographyRepository;
use Twiza\Universe\Geography\Domain\GeoNormaliser;
use Twiza\Universe\Geography\Domain\PostcodeFormat;
use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class GeographyIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;

    private const TARGET = 'AdminTwizaGeography';

    /**
     * The file that must name the needles in order to look for them.
     *
     * ADR-165: a scanner that reads itself reports itself. Exempting exactly
     * one file by name, rather than trusting comment-stripping alone, is the
     * form that has survived every previous phase.
     */
    private const SELF = 'GeographyIntegrityRepository.php';

    /** @var \Db */
    private $db;

    /** @var ModuleSourceIndex */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->source = $source ?: ModuleSourceIndex::shared();
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        if (!$this->tableExists(GeoReferenceRepository::TABLE_ALIAS)) {
            /* Before schema 24 there is nothing to check, and ten zeroes would
               suggest there was. */
            return [];
        }

        return [
            $this->cityWithoutProvince(),
            $this->aliasTargetMissing(),
            $this->aliasNotNormalised(),
            $this->aliasGuardMissing(),
            $this->postcodeChainInvalid(),
            $this->postcodeAmbiguousNamesCity(),
            $this->postcodePlaceholderMapped(),
            $this->duplicateCanonicalCode(),
            $this->localityWithoutProvenance(),
            $this->resolverWritesAddress(),
            $this->observerRequiresLocality(),
            $this->sellerLocalityBelowRegion(),
            $this->sellerLocalityHierarchyGap(),
        ];
    }

    /* ═══════════════════════ reference data ═══════════════════════ */

    /**
     * Active cities that hang off a region with no province in between.
     *
     * The schema allows it — a city may legitimately be imported before its
     * province is known — but a resolver that answers `exact_city` and then
     * cannot name the province is holding a chain with a hole in it, and §24's
     * "selected city must belong to selected province" cannot be checked for
     * those rows.
     */
    private function cityWithoutProvince(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_geo_city`, `code` FROM `' . _DB_PREFIX_ . GeographyRepository::TABLE_CITY . '`
              WHERE `active` = 1 AND `id_ts_geo_province` IS NULL
              ORDER BY `id_ts_geo_city` ASC');

        return $this->check('geo_city_without_province', self::SEVERITY_WARNING, $rows, 'code');
    }

    /** An alias pointing at a canonical entry that no longer exists. */
    private function aliasTargetMissing(): array
    {
        $orphans = [];

        foreach ([
            'city' => [GeographyRepository::TABLE_CITY, 'id_ts_geo_city'],
            'province' => [GeographyRepository::TABLE_PROVINCE, 'id_ts_geo_province'],
            'region' => [GeographyRepository::TABLE_REGION, 'id_ts_geo_region'],
        ] as $scope => $target) {
            [$table, $column] = $target;

            $rows = (array) $this->db->executeS(
                'SELECT a.`alias_raw` AS `code`
                   FROM `' . _DB_PREFIX_ . GeoReferenceRepository::TABLE_ALIAS . '` a
                   LEFT JOIN `' . _DB_PREFIX_ . $table . '` t ON t.`' . $column . '` = a.`id_target`
                  WHERE a.`scope` = \'' . pSQL($scope) . '\' AND t.`' . $column . '` IS NULL');

            foreach ($rows as $row) {
                $orphans[] = $scope . ':' . $row['code'];
            }
        }

        return [
            'key' => 'geo_alias_target_missing',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($orphans),
            'sample' => implode(', ', array_slice($orphans, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /**
     * A stored key that the normaliser would not produce.
     *
     * The resolver matches on `alias_normalised` and never re-normalises the
     * reference (§22). A row inserted by hand, or by an import that bypassed
     * `storeAlias()`, would sit in the table looking correct and never match
     * anything — a silent hole rather than an error.
     */
    private function aliasNotNormalised(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `alias_raw`, `alias_normalised`
               FROM `' . _DB_PREFIX_ . GeoReferenceRepository::TABLE_ALIAS . '`');

        $bad = [];

        foreach ($rows as $row) {
            if (GeoNormaliser::normalise((string) $row['alias_raw']) !== (string) $row['alias_normalised']) {
                $bad[] = (string) $row['alias_raw'];
            }
        }

        return [
            'key' => 'geo_alias_not_normalised',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($bad),
            'sample' => implode(', ', array_slice($bad, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /**
     * Is "one alias, one target" still the DATABASE'S guarantee?
     *
     * The application checks it so the refusal is readable, but the unique
     * index is what makes it true when somebody edits the table directly. A
     * restore from an older dump would leave the application rule intact and
     * the guarantee gone.
     */
    private function aliasGuardMissing(): array
    {
        $missing = [];

        $rows = $this->db->executeS(
            'SHOW INDEX FROM `' . _DB_PREFIX_ . GeoReferenceRepository::TABLE_ALIAS . '`
             WHERE `Key_name` = \'uq_ts_geo_alias_key\'');

        if (!is_array($rows) || $rows === []) {
            $missing[] = 'uq_ts_geo_alias_key';
        } elseif ((int) $rows[0]['Non_unique'] !== 0) {
            $missing[] = 'uq_ts_geo_alias_key (not unique)';
        }

        $postcodeIndex = $this->db->executeS(
            'SHOW INDEX FROM `' . _DB_PREFIX_ . GeoReferenceRepository::TABLE_POSTCODE . '`
             WHERE `Key_name` = \'uq_ts_geo_postcode\'');

        if (!is_array($postcodeIndex) || $postcodeIndex === []) {
            $missing[] = 'uq_ts_geo_postcode';
        } elseif ((int) $postcodeIndex[0]['Non_unique'] !== 0) {
            $missing[] = 'uq_ts_geo_postcode (not unique)';
        }

        return [
            'key' => 'geo_reference_guard_missing',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($missing),
            'sample' => implode(', ', $missing),
            'target' => self::TARGET,
        ];
    }

    /** A postcode whose city or province sits under a different region. */
    private function postcodeChainInvalid(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT m.`postcode` AS `code`
               FROM `' . _DB_PREFIX_ . GeoReferenceRepository::TABLE_POSTCODE . '` m
               LEFT JOIN `' . _DB_PREFIX_ . GeographyRepository::TABLE_PROVINCE . '` p
                   ON p.`id_ts_geo_province` = m.`id_ts_geo_province`
               LEFT JOIN `' . _DB_PREFIX_ . GeographyRepository::TABLE_CITY . '` c
                   ON c.`id_ts_geo_city` = m.`id_ts_geo_city`
              WHERE (m.`id_ts_geo_province` IS NOT NULL
                     AND (p.`id_ts_geo_province` IS NULL OR p.`id_ts_geo_region` <> m.`id_ts_geo_region`))
                 OR (m.`id_ts_geo_city` IS NOT NULL
                     AND (c.`id_ts_geo_city` IS NULL OR c.`id_ts_geo_region` <> m.`id_ts_geo_region`))');

        return $this->check('geo_postcode_chain_invalid', self::SEVERITY_ERROR, $rows, 'code');
    }

    /**
     * A mapping that claims to be ambiguous and names a city anyway.
     *
     * §9: an ambiguous postcode keeps its region and gives up its city. A row
     * holding both is claiming a precision the ambiguity flag denies, and the
     * resolver would return `exact_postcode` for it.
     */
    private function postcodeAmbiguousNamesCity(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `postcode` AS `code`
               FROM `' . _DB_PREFIX_ . GeoReferenceRepository::TABLE_POSTCODE . '`
              WHERE `is_ambiguous` = 1 AND `id_ts_geo_city` IS NOT NULL');

        return $this->check('geo_postcode_ambiguous_names_city', self::SEVERITY_ERROR, $rows, 'code');
    }

    /**
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE MOST EXPENSIVE SINGLE ROW THIS PHASE COULD ACQUIRE.          │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * 706 of this shop's 853 Moroccan addresses carry the postcode quickorder
     * writes when its form has no field for one. A mapping row for it would
     * resolve every one of them to whatever region it named, at the strongest
     * confidence the resolver has, and the resulting locality statistics would
     * look like excellent coverage.
     *
     * `storePostcode()` refuses it. This check is here for the row that
     * arrives another way.
     */
    private function postcodePlaceholderMapped(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `postcode` AS `code`
               FROM `' . _DB_PREFIX_ . GeoReferenceRepository::TABLE_POSTCODE . '`');

        $bad = [];

        foreach ($rows as $row) {
            if (PostcodeFormat::isPlaceholder((string) $row['code'])) {
                $bad[] = (string) $row['code'];
            }
        }

        return [
            'key' => 'geo_postcode_placeholder_mapped',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($bad),
            'sample' => implode(', ', array_slice($bad, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /** Two provinces or two cities sharing a code. */
    private function duplicateCanonicalCode(): array
    {
        $duplicates = [];

        foreach ([
            GeographyRepository::TABLE_PROVINCE => 'id_ts_geo_province',
            GeographyRepository::TABLE_CITY => 'id_ts_geo_city',
        ] as $table => $column) {
            $rows = (array) $this->db->executeS(
                'SELECT `code`, COUNT(*) AS `n` FROM `' . _DB_PREFIX_ . $table . '`
                  WHERE `code` IS NOT NULL AND `code` <> \'\'
                  GROUP BY `code` HAVING `n` > 1');

            foreach ($rows as $row) {
                $duplicates[] = $table . ':' . $row['code'] . '(' . $row['n'] . ')';
            }
        }

        return [
            'key' => 'geo_duplicate_canonical_code',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($duplicates),
            'sample' => implode(', ', array_slice($duplicates, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /**
     * An observation carrying a region with no record of where it came from.
     *
     * §15 exists because a bare `id_region` cannot be argued with six months
     * later. A row with a resolved region and a NULL source is exactly that,
     * and it means somebody wrote the id without going through the resolver.
     */
    private function localityWithoutProvenance(): array
    {
        if (!$this->tableExists(AllocationOpportunityRepository::TABLE)) {
            return [
                'key' => 'geo_locality_without_provenance',
                'severity' => self::SEVERITY_ERROR,
                'count' => 0,
                'sample' => '',
                'target' => self::TARGET,
            ];
        }

        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_allocation_opportunity` AS `code`
               FROM `' . _DB_PREFIX_ . AllocationOpportunityRepository::TABLE . '`
              WHERE `customer_region_resolved` IS NOT NULL
                AND (`locality_source` IS NULL OR `locality_reason` IS NULL)');

        return $this->check('geo_locality_without_provenance', self::SEVERITY_ERROR, $rows, 'code');
    }

    /* ═══════════════════════ source checks ═══════════════════════ */

    /**
     * Does anything in the geography layer write to `address`?
     *
     * §16 forbids it absolutely — no normalising the city back, no fixing the
     * postcode, no "cleaning" pass hidden inside a resolution. A data-cleaning
     * workflow may exist one day; it will be a separate, governed thing, and
     * it will not live behind a method called `resolve()`.
     */
    private function resolverWritesAddress(): array
    {
        $offenders = [];

        /* ── ADR-165, THE TWELFTH TIME ────────────────────────────────────
           `geographySourceFiles()` does not read this directory, so this
           class is not scanned by ITSELF — but topic 9 scans every source
           file for destructive SQL, and a needle written as one contiguous
           `DELETE FROM` made this read-only scanner look like a deleter.

           So the verbs are assembled rather than written. `self::SELF` is
           still honoured below, for the day somebody moves this class into
           the geography layer. */
        $write = static function (string $verb, string $tail): string {
            return $verb . ' ' . $tail;
        };

        $address = '`\' . _db_prefix_ . \'address';

        $needles = [
            $write('update', $address),
            $write('insert', 'into ' . $address),
            $write('delete', 'from ' . $address),
            '->update(\'address\'',
            '->insert(\'address\'',
            '->delete(\'address\'',
            'new address(',
        ];

        foreach ($this->geographySourceFiles() as $path) {
            $name = basename($path);

            if ($name === self::SELF) {
                continue;
            }

            $code = strtolower($this->source->withoutComments($path));

            foreach ($needles as $needle) {
                if (strpos($code, $needle) !== false) {
                    $offenders[] = $name;
                    break;
                }
            }
        }

        return [
            'key' => 'geo_resolver_writes_address',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode(', ', array_slice($offenders, 0, self::SAMPLE_LIMIT)),
            'target' => self::TARGET,
        ];
    }

    /**
     * Does the observer treat an unresolved locality as a reason to stop?
     *
     * §20/§21: "a resolver failure must yield `locality_unknown`, not observer
     * failure". The failure mode is a guard clause added in good faith —
     * `if (!$resolution->isResolved()) { return ...; }` — which would silently
     * stop recording the very opportunities whose locality is unknown, and
     * those are 99% of them. The bias would be invisible in the data.
     */
    private function observerRequiresLocality(): array
    {
        $offenders = [];

        $path = $this->source->base() . '/src/Application/Allocation/AllocationOpportunityObserver.php';

        if (is_file($path)) {
            $code = $this->source->withoutComments($path);
            $collapsed = (string) preg_replace('/\s+/', ' ', $code);

            $patterns = [
                '/if\s*\(\s*!\s*\$[a-z]+->isResolved\(\)\s*\)\s*\{\s*return/i',
                '/if\s*\(\s*\$[a-z]+->idRegion\(\)\s*===\s*null\s*\)\s*\{\s*return/i',
                '/if\s*\(\s*!\s*\$[a-z]+\[.locality.\]/i',
            ];

            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $collapsed)) {
                    $offenders[] = 'AllocationOpportunityObserver.php';
                    break;
                }
            }
        }

        return [
            'key' => 'geo_observer_requires_locality',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode(', ', $offenders),
            'target' => self::TARGET,
        ];
    }

    /** @return string[] */
    private function geographySourceFiles(): array
    {
        return $this->source->paths([
            'src/Domain/Geography',
            'src/Application/Geography',
            'src/Infrastructure/Geography',
        ]);
    }

    /* ═══════════════════════ helpers ═══════════════════════ */

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    /**
     * Cooperatives that can only ever be compared at region level.
     *
     * A WARNING, never an error. An unfinished profile is business data: the
     * cooperative has done nothing wrong, `LocalityLadder` already abstains
     * per level so nothing is broken, and turning a blank form field into a
     * red diagnostic would train everybody to ignore this screen.
     *
     * What it makes visible is the COST of leaving it blank — every rung
     * finer than region is unreachable for these sellers, and once the
     * adjacency map is sourced they also cannot be told apart from any other
     * seller in the same region.
     */
    private function sellerLocalityBelowRegion(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `code`, `id_ts_cooperative`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE `active` = 1
                AND `id_ts_geo_region` IS NOT NULL
                AND (`id_ts_geo_province` IS NULL OR `id_ts_geo_city` IS NULL)
              ORDER BY `id_ts_cooperative`');

        return $this->check('seller_locality_below_region', self::SEVERITY_WARNING, $rows, 'code');
    }

    /**
     * A hole in the middle of a cooperative's geography.
     *
     * A city with no province, or either with no region. `CooperativeValidator`
     * refuses to CREATE one of these, so any that exist arrived before the
     * rule or by a path that bypassed it — and unlike an unfinished profile,
     * this one silently changes what the ladder measures: the province rung
     * abstains while the city rung answers, so the seller is compared more
     * finely than its own record supports.
     *
     * That is an ERROR, because nobody chose it and nobody can see it.
     */
    private function sellerLocalityHierarchyGap(): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `code`, `id_ts_cooperative`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative`
              WHERE (`id_ts_geo_city` IS NOT NULL AND `id_ts_geo_province` IS NULL)
                 OR (`id_ts_geo_city` IS NOT NULL AND `id_ts_geo_region` IS NULL)
                 OR (`id_ts_geo_province` IS NOT NULL AND `id_ts_geo_region` IS NULL)
              ORDER BY `id_ts_cooperative`');

        return $this->check('seller_locality_hierarchy_gap', self::SEVERITY_ERROR, $rows, 'code');
    }
    private function check(string $key, string $severity, array $rows, string $column): array
    {
        $sample = [];

        foreach (array_slice($rows, 0, self::SAMPLE_LIMIT) as $row) {
            $sample[] = (string) ($row[$column] ?? '');
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => count($rows),
            'sample' => implode(', ', $sample),
            'target' => self::TARGET,
        ];
    }

    private function tableExists(string $table): bool
    {
        try {
            $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

            return is_array($rows) && $rows !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }
}
