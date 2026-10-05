<?php
/**
 * TWIZA Universe — which source owns which fact, and what happens when two disagree.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PURE POLICY. NO DATABASE, NO FILESYSTEM, NO NETWORK, NO IMPORT.       │
 * │  IT ANSWERS "WHICH FACT WINS AND WHY", AND NOTHING ELSE.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * GEO-DATA-1B assessed two Barid Al-Maghrib registers, and they are shaped
 * very differently:
 *
 *   SOURCE A  `codes-postaux-localites-2018`
 *             region → province → locality → postcode.
 *             The only source with a HIERARCHY. Rural and secondary
 *             localities; carries none of the `10` or `20` urban series.
 *
 *   SOURCE B  `codes-postaux-quartiers-2018`
 *             city → quartier → postcode. Carries the urban codes customers
 *             actually type — `10000` Rabat, `20000` Casablanca — and
 *             **NO REGION AND NO PROVINCE AT ALL**.
 *
 * So the composite question is not "which rows win". Source B cannot place
 * itself in the governed hierarchy, and 10 of its 34 cities — Rabat,
 * Casablanca, Tanger, Agadir, Oujda among them — have no parent anywhere in
 * Source A, because those prefectures have no rural localities to appear in
 * it.
 *
 * A source that cannot say which region it is in does not get to guess.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Geography\Infrastructure\Import;

final class CompositeSourcePolicy
{
    public const SOURCE_LOCALITIES = 'bam-codes-postaux-localites-2018';
    public const SOURCE_QUARTIERS = 'bam-codes-postaux-quartiers-2018';
    public const SOURCE_AGENCIES = 'bam-codes-postaux-agences-2018';
    public const SOURCE_CROSSWALK = 'administrative-crosswalk';

    /* ── The facts a source can own. ── */
    public const FACT_REGION_IDENTITY = 'region_identity';
    public const FACT_PROVINCE_IDENTITY = 'province_identity';
    public const FACT_CITY_IDENTITY = 'city_identity';
    public const FACT_HIERARCHY = 'hierarchy';
    public const FACT_POSTCODE = 'postcode';
    public const FACT_LABEL = 'label';
    public const FACT_ALIAS = 'alias';

    /* ── Postcode semantics (§16). Different concepts, never one field. ── */
    public const SEMANTIC_LOCALITY = 'locality_postcode';
    public const SEMANTIC_QUARTIER = 'quartier_postcode';
    public const SEMANTIC_AGENCY = 'agency_postcode';
    public const SEMANTIC_UNKNOWN = 'uncertain';

    /**
     * Who owns each fact, strongest first.
     *
     * `TWIZA` means the fact is already governed here and no external source
     * may supply it — the twelve regions were accepted at P2 and this is what
     * §4 looks like when written down.
     *
     * @return array<string, string[]>
     */
    public static function precedence(): array
    {
        return [
            /* Nothing external ever writes a region. */
            self::FACT_REGION_IDENTITY => ['TWIZA'],

            /* Only Source A has a hierarchy at all. B has no parent column,
               and the agency register's `REGION_POSTALE` is a PRE-2015 postal
               region, which is not an administrative one. */
            self::FACT_HIERARCHY => [self::SOURCE_CROSSWALK, self::SOURCE_LOCALITIES],
            self::FACT_PROVINCE_IDENTITY => [self::SOURCE_LOCALITIES, self::SOURCE_CROSSWALK],

            /* B knows urban cities A has never heard of. */
            self::FACT_CITY_IDENTITY => [self::SOURCE_LOCALITIES, self::SOURCE_QUARTIERS],

            /* And B is the only source with the urban codes. */
            self::FACT_POSTCODE => [self::SOURCE_LOCALITIES, self::SOURCE_QUARTIERS],

            self::FACT_LABEL => [self::SOURCE_LOCALITIES, self::SOURCE_QUARTIERS],

            /* An alias is a human decision, never a source's. */
            self::FACT_ALIAS => ['OWNER'],
        ];
    }

    /** May this source supply this fact at all? */
    public static function maySupply(string $source, string $fact): bool
    {
        $chain = self::precedence()[$fact] ?? [];

        return in_array($source, $chain, true);
    }

    /**
     * Which of two sources wins for a fact — or '' when neither may supply it.
     *
     * Deterministic and total: it never depends on which row was read first.
     */
    public static function winner(string $fact, string $left, string $right): string
    {
        $chain = self::precedence()[$fact] ?? [];
        $leftRank = array_search($left, $chain, true);
        $rightRank = array_search($right, $chain, true);

        if ($leftRank === false && $rightRank === false) {
            return '';
        }

        if ($leftRank === false) {
            return $right;
        }

        if ($rightRank === false) {
            return $left;
        }

        return $leftRank <= $rightRank ? $left : $right;
    }

    /**
     * What a postcode from this source MEANS.
     *
     * §16: a locality code, a quartier code and an agency code are three
     * different postal concepts. Storing them in one column without saying
     * which is how a delivery-zone code silently becomes a place.
     */
    public static function semanticsOf(string $source): string
    {
        switch ($source) {
            case self::SOURCE_LOCALITIES:
                return self::SEMANTIC_LOCALITY;
            case self::SOURCE_QUARTIERS:
                return self::SEMANTIC_QUARTIER;
            case self::SOURCE_AGENCIES:
                return self::SEMANTIC_AGENCY;
            default:
                return self::SEMANTIC_UNKNOWN;
        }
    }

    /**
     * Are two postcode semantics safe to merge into one canonical mapping?
     *
     * A locality code and a quartier code both answer "where is this address";
     * an AGENCY code answers "which office handles it", which is a different
     * question and would make `ts_geo_postcode` mean two things at once.
     */
    public static function semanticsCompatible(string $left, string $right): bool
    {
        $addressable = [self::SEMANTIC_LOCALITY, self::SEMANTIC_QUARTIER];

        return in_array($left, $addressable, true) && in_array($right, $addressable, true);
    }

    /**
     * Can a source place a city in a region on its own?
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  SOURCE B CANNOT, AND THAT IS THE WHOLE COMPOSITE PROBLEM.        │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Measured: Source B alone resolves 0.0% of every population, because a
     * city with no region is dropped by `LocalityResolution::resolved()`. It
     * becomes useful only when something else supplies the parent.
     */
    public static function carriesHierarchy(string $source): bool
    {
        return in_array($source, [self::SOURCE_LOCALITIES, self::SOURCE_CROSSWALK], true);
    }

    /**
     * Is this label an administrative region, or a PRE-2015 postal region?
     *
     * The agency register's `REGION_POSTALE` reads `RABAT`, `MEKNES`,
     * `AGADIR` — the postal regions abolished by the 2015 reform. Treating one
     * as a current administrative region would put Errachidia in Fès-Meknès,
     * which is exactly the error Source A carries on one row.
     *
     * A pre-2015 label is never canonical geography (§6).
     */
    public static function isCurrentAdministrativeLabel(string $source, string $field): bool
    {
        if ($source === self::SOURCE_AGENCIES && $field === 'REGION_POSTALE') {
            return false;
        }

        if ($source === self::SOURCE_LOCALITIES && $field === 'REGION_POSTALE') {
            /* Relabelled to the twelve regions in the 2018 edition — with one
               row missed, which the transformer refuses rather than repairs. */
            return true;
        }

        return false;
    }

    /**
     * One province, two regions. Which wins?
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  NEITHER. AND A MAJORITY IS NOT AN ANSWER.                        │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Source A labels `ERRACHIDIA` as Drâa-Tafilalet on 45 rows and
     * Fès-Meknès on one. The 45 are right — HCP and decree n° 2-15-40 of
     * 20 February 2015 both place Errachidia in Drâa-Tafilalet, and the older
     * editions of this very register show the row carrying the PRE-2015 postal
     * region `MEKNES`, which the 2018 relabelling translated mechanically.
     *
     * The evidence is good. The vote is still not the reason. This method
     * therefore returns '' for every input, including a 45-to-1 split: a tool
     * that outranks its source once will do it again where nobody is looking,
     * and the correction belongs in an owner-approved override with its
     * provenance attached — not in a tie-break.
     *
     * @param array<string, int> $regionVotes region code => number of rows
     */
    public static function settleProvinceContradiction(array $regionVotes): string
    {
        if (count($regionVotes) <= 1) {
            /* Not a contradiction at all. */
            return count($regionVotes) === 1 ? (string) array_key_first($regionVotes) : '';
        }

        return '';
    }

    /**
     * Which source decides whether a second-level unit is a province or a prefecture?
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  SILENCE IS NOT A CLAIM.                                          │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Source A does not distinguish the two — a documented limitation — and
     * types every second-level unit `province`. Because A is processed first,
     * five real prefectures were stored as provinces: Agadir Ida-Outanane,
     * Oujda-Angad, Skhirate-Témara, Mohammedia and Inezgane-Aït Melloul.
     *
     * `area_type` is a HIERARCHY fact, and the crosswalk outranks Source A on
     * hierarchy (D3). So where the crosswalk speaks, it decides; where it is
     * silent, Source A's default stands because nothing better exists.
     *
     * @param string $fromSourceA   what Source A stored (always `province`)
     * @param string $fromCrosswalk what the crosswalk says, or '' if silent
     */
    public static function areaTypeWinner(string $fromSourceA, string $fromCrosswalk): string
    {
        if ($fromCrosswalk === '') {
            return $fromSourceA;
        }

        if (!in_array($fromCrosswalk, ['province', 'prefecture'], true)) {
            /* An area type nobody recognises decides nothing. */
            return $fromSourceA;
        }

        return $fromCrosswalk;
    }

    /**
     * The conflict classes §12 asks to be named rather than resolved by row order.
     *
     * @return array<string, string>
     */
    public static function conflictClasses(): array
    {
        return [
            'spelling' => 'same entity, different spelling — folded by identity',
            'postcode_many_cities' => 'one postcode, several cities — ambiguous, no winner',
            'city_many_postcodes' => 'one city, several postcodes — normal, all kept',
            'province_many_regions' => 'one province claimed by two regions — every row refused',
            'historical_vs_current' => 'pre-2015 label against a current one — never canonical',
            'agency_vs_locality' => 'different postal concepts — not merged',
            'source_version' => 'two editions of one source — the approved edition wins',
            'recent_but_weaker' => 'newer yet less authoritative — authority wins, not date',
        ];
    }

    /**
     * A disagreement between two addressable sources about one postcode.
     *
     * Returns the agreed region, or '' meaning AMBIGUOUS. It never picks a
     * side: two authoritative registers disagreeing is evidence that the code
     * is not a safe answer, not an invitation to choose.
     */
    public static function reconcilePostcode(?string $regionFromA, ?string $regionFromB): string
    {
        if ($regionFromA === null || $regionFromA === '') {
            return (string) ($regionFromB ?? '');
        }

        if ($regionFromB === null || $regionFromB === '') {
            return $regionFromA;
        }

        return $regionFromA === $regionFromB ? $regionFromA : '';
    }
}
