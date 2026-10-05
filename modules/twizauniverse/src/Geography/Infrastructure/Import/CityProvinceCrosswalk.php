<?php
/**
 * TWIZA Universe — the administrative parent of an urban city, with its evidence.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY ROW CARRIES ITS SOURCE. A ROW WITHOUT PROVENANCE IS REFUSED,    │
 * │  AND SO IS A ROW WHOSE REGION IS NOT ONE OF THE GOVERNED TWELVE.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS FILE EXISTS
 *
 * Source B (`codes-postaux-quartiers-2018`) carries the urban postcodes
 * customers actually type and **no parent at all** — no region column, no
 * province column. Ten of its cities have no parent in Source A either,
 * because prefecture seats have no rural localities to appear in a rural
 * register.
 *
 * GEO-DATA-1B measured what closing that gap is worth: projected coverage of
 * QO-GEO-1-compliant addresses rises from 23.6% to 80.9%. Ten rows are worth
 * more than either ten-thousand-row register, and until GEO-DATA-1B.1 they
 * were an unsourced analytical device that could not enter production.
 *
 * This is the sourced replacement.
 *
 * THE EVIDENCE
 *
 * Primary: **HCP** (Haut-Commissariat au Plan), Morocco's national statistics
 * authority, through its regional directorates' published composition of each
 * region — which cite **décret n° 2-15-40 du 20 février 2015** (Bulletin
 * Officiel n° 6340), the decree that fixed the twelve regions and the
 * prefectures and provinces composing them.
 *
 * Corroborating: **Barid Al-Maghrib's own agency register**, which carries a
 * province column and independently places every one of the ten cities under
 * the same parent. Two authorities, agreeing, on all ten.
 *
 * WHAT IS NOT HERE
 *
 * No fuzzy matching. `MOHAMMADIA` (Source B) and `MOHAMMEDIA` (HCP and the
 * agency register) differ by a letter and would never fold together — so the
 * reconciliation is an explicit row naming both spellings, which is what §5
 * asks for and what a normaliser must not be asked to do.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Geography\Infrastructure\Import;

final class CityProvinceCrosswalk
{
    public const SOURCE_ID = 'administrative-crosswalk-hcp-2015';

    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_CONFLICT = 'conflict';

    /** The columns the artefact must carry, in order. */
    public const COLUMNS = [
        'source_city_name', 'canonical_city_name', 'canonical_parent', 'area_type',
        'canonical_region', 'twiza_region_code', 'source_reference', 'source_date',
        'corroboration', 'mapping_status',
    ];

    /** @var string */
    private $path;

    public function __construct(?string $path = null)
    {
        $this->path = $path ?: dirname(__DIR__, 4) . '/sql/geography/crosswalk-city-province.csv';
    }

    public function path(): string
    {
        return $this->path;
    }

    public function exists(): bool
    {
        return is_file($this->path);
    }

    /**
     * Every usable row, keyed by the normalised Source B spelling.
     *
     * A row that fails any gate is REFUSED and reported — never silently
     * dropped and never silently accepted.
     *
     * @return array{rows: array<string, array<string, string>>, errors: string[]}
     */
    public function load(): array
    {
        $rows = [];
        $errors = [];

        if (!$this->exists()) {
            return ['rows' => [], 'errors' => ['crosswalk_absent:' . $this->path]];
        }

        $handle = fopen($this->path, 'r');
        $header = fgetcsv($handle);

        $actual = array_map(static function ($value) {
            return strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $value)));
        }, (array) $header);

        if ($actual !== self::COLUMNS) {
            fclose($handle);

            return ['rows' => [], 'errors' => ['header_mismatch:got(' . implode(',', $actual) . ')']];
        }

        $governed = array_flip(BamSourceMapping::targetRegions());
        $line = 1;

        while (($record = fgetcsv($handle)) !== false) {
            ++$line;

            if ($record === [null] || count(array_filter($record, 'strlen')) === 0) {
                continue;
            }

            if (count($record) !== count(self::COLUMNS)) {
                $errors[] = 'line_' . $line . ':column_count_' . count($record);
                continue;
            }

            $row = array_combine(self::COLUMNS, array_map('trim', $record));
            $key = BamSourceMapping::identity($row['source_city_name']);

            if ($key === '') {
                $errors[] = 'line_' . $line . ':no_source_city';
                continue;
            }

            if (isset($rows[$key])) {
                /* One city, one parent. A second row is a contradiction, not
                   an update, and neither is kept. */
                $errors[] = 'line_' . $line . ':duplicate_source_city:' . $row['source_city_name'];
                unset($rows[$key]);
                continue;
            }

            if (!isset($governed[$row['twiza_region_code']])) {
                /* §9 of GEO-DATA-1B: nothing external supplies a region, and a
                   crosswalk naming a thirteenth is refused outright. */
                $errors[] = 'line_' . $line . ':region_not_governed:' . $row['twiza_region_code'];
                continue;
            }

            if ($row['canonical_parent'] === '') {
                $errors[] = 'line_' . $line . ':no_parent';
                continue;
            }

            if (!in_array($row['area_type'], ['province', 'prefecture'], true)) {
                $errors[] = 'line_' . $line . ':area_type_invalid:' . $row['area_type'];
                continue;
            }

            /* ── PROVENANCE IS NOT OPTIONAL ──────────────────────────────
               "manually mapped" is exactly the answer §9 refuses. A reference
               must name something, and it must not be one of the source
               classes the governance rules exclude. */
            if (!self::provenanceIsAcceptable($row['source_reference'])) {
                $errors[] = 'line_' . $line . ':provenance_unacceptable:'
                    . ($row['source_reference'] === '' ? '(empty)' : $row['source_reference']);
                continue;
            }

            if ($row['mapping_status'] === self::STATUS_CONFLICT) {
                /* Sources disagreed. Recorded, and deliberately not mapped. */
                $errors[] = 'line_' . $line . ':conflict_not_mapped:' . $row['source_city_name'];
                continue;
            }

            if ($row['mapping_status'] !== self::STATUS_CONFIRMED) {
                $errors[] = 'line_' . $line . ':status_unknown:' . $row['mapping_status'];
                continue;
            }

            $rows[$key] = $row;
        }

        fclose($handle);

        return ['rows' => $rows, 'errors' => $errors];
    }

    /**
     * Is this citation good enough to justify a canonical parent?
     *
     * The rule is deliberately blunt: it must name an authority the governance
     * rules accept, and it must not name one they exclude. A blank reference,
     * or "manually mapped", buys nothing.
     */
    public static function provenanceIsAcceptable(string $reference): bool
    {
        $value = trim($reference);

        if ($value === '') {
            return false;
        }

        $folded = function_exists('mb_strtolower')
            ? mb_strtolower($value, 'UTF-8') : strtolower($value);

        /* §3's exclusion list. These may locate an official document; they may
           never be the evidence. */
        foreach (['wikipedia', 'wikidata', 'github', 'cybo', 'postcodebase',
            'geopostcodes', 'tripadvisor', 'blog', 'manually mapped', 'manual',
            'assumed', 'guessed', 'inferred'] as $forbidden) {
            if (strpos($folded, $forbidden) !== false) {
                return false;
            }
        }

        /* And it must name an accepted authority. */
        foreach (['hcp', 'haut-commissariat', 'haut commissariat', 'décret', 'decret',
            'bulletin officiel', 'data.gov.ma', 'ministère', 'ministere',
            'barid al-maghrib', 'bam ', 'poste maroc'] as $authority) {
            if (strpos($folded, $authority) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * The governed region for a Source B city, or '' when the crosswalk is silent.
     *
     * Silence is the correct answer for a city nobody has sourced. It is never
     * guessed and never fuzzy-matched.
     */
    public function regionFor(string $sourceCity): string
    {
        $loaded = $this->load();
        $key = BamSourceMapping::identity($sourceCity);

        return $loaded['rows'][$key]['twiza_region_code'] ?? '';
    }

    /** The full evidence for one city, for a report or an audit. */
    public function evidenceFor(string $sourceCity): array
    {
        $loaded = $this->load();
        $key = BamSourceMapping::identity($sourceCity);

        return $loaded['rows'][$key] ?? [];
    }

    /**
     * The proposed Errachidia correction — recorded, and NOT applied.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  A SEPARATE ARTEFACT FROM THE CROSSWALK, BECAUSE IT IS A          │
     * │  DIFFERENT KIND OF CLAIM.                                         │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * The crosswalk says where a city IS. This says that one row of Source A
     * is WRONG — a stronger claim, about somebody else's data, so it is kept
     * apart, kept inert, and requires its own approval (D4).
     *
     * `applies()` returns false unconditionally. Nothing reads this rule into
     * a transform; it exists so the evidence is recorded in code rather than
     * only in prose.
     *
     * @return array<string, string>
     */
    public static function proposedErrachidiaCorrection(): array
    {
        return [
            'source' => CompositeSourcePolicy::SOURCE_LOCALITIES,
            'province' => 'ERRACHIDIA',
            'observed_minority_label' => 'FES MEKNES',
            'observed_minority_rows' => '1 (line 637, JBIYEL, postcode 52476)',
            'observed_majority_label' => 'DRAA TAFILALET',
            'observed_majority_rows' => '45',
            'authoritative_region' => 'Drâa-Tafilalet',
            'twiza_region_code' => 'MA-08',
            'provenance' => 'HCP Direction Régionale Drâa-Tafilalet; décret n° 2-15-40 '
                . 'du 20 février 2015 (BO n° 6340) — Errachidia is a province of '
                . 'Drâa-Tafilalet and its chef-lieu',
            'corroboration' => 'Barid Al-Maghrib 2011 locality edition and the agency '
                . 'register both carry this row under the PRE-2015 postal region MEKNES',
            'classification' => 'pre-2015 postal-region relabelling residue',
            'status' => 'approved_d4_geo_data_1c',
            'approved' => 'GEO-DATA-1C — owner decision D4, 2026-08-14',
        ];
    }

    /**
     * Whether the correction is active. It now is, and D4 is why.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  APPROVED BY THE OWNER AT GEO-DATA-1C, NOT BY A MAJORITY VOTE.    │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * `CompositeSourcePolicy::settleProvinceContradiction()` still returns
     * nothing for a 45-to-1 split, and that is deliberate: the tool did not
     * change its mind. What changed is that a person weighed HCP, décret
     * n° 2-15-40 and two older editions of the register carrying the disputed
     * row under the pre-2015 label `MEKNES`, and decided.
     *
     * The correction is SOURCE-SPECIFIC and PROVINCE-SPECIFIC. It is not a
     * "majority wins" mechanism, and `appliesTo()` is what keeps it that way.
     */
    public static function errachidiaCorrectionApplies(): bool
    {
        return true;
    }

    /**
     * Does the approved correction apply to THIS source and THIS province?
     *
     * Both must match. A second contradicted province — in this source or any
     * other — gets nothing from this method and is refused exactly as before.
     */
    public static function appliesTo(string $source, string $province): bool
    {
        if (!self::errachidiaCorrectionApplies()) {
            return false;
        }

        $correction = self::proposedErrachidiaCorrection();

        return $source === $correction['source']
            && BamSourceMapping::identity($province) === BamSourceMapping::identity($correction['province']);
    }

    /** The region the approved correction assigns, or '' when it does not apply. */
    public static function correctedRegionFor(string $source, string $province): string
    {
        if (!self::appliesTo($source, $province)) {
            return '';
        }

        return self::proposedErrachidiaCorrection()['twiza_region_code'];
    }
}
