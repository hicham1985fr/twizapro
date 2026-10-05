<?php
/**
 * TWIZA Universe — how Barid Al-Maghrib's labels map onto TWIZA's geography.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PURE. NO DATABASE, NO FILESYSTEM, NO NETWORK. IT ANSWERS "WHICH       │
 * │  GOVERNED REGION IS THIS LABEL?" AND "WHAT IS THIS NAME'S IDENTITY?".  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The CLI transformer reads a file and writes four; the decisions it makes
 * live here, where they can be tested and mutated. Both defects found while
 * building this phase were decisions of exactly this kind, and both were
 * invisible in a script that only printed totals.
 *
 * WHY A TABLE AND NOT A SIMILARITY FUNCTION
 *
 * §4: the twelve regions were accepted at P2 and external data maps INTO
 * them. A label this table does not contain is REFUSED — never matched to the
 * nearest one, because "nearest" is a guess and a wrong region is
 * indistinguishable from a right one once it is stored.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Geography\Infrastructure\Import;

use Twiza\Universe\Geography\Domain\GeoNormaliser;

final class BamSourceMapping
{
    /** The source this mapping is written against. */
    public const SOURCE_ID = 'bam-codes-postaux-localites-2018';

    /**
     * Every label the source uses for a governed region.
     *
     * Thirteen labels, twelve regions: `GRAND CASABLANCA SETTAT` is the
     * pre-2015 name surviving on three rows, and all three name provinces
     * that really are in Casablanca-Settat. §4 calls that a localisation
     * issue, and this is what treating it as one looks like.
     *
     * @return array<string, string>
     */
    public static function regionLabels(): array
    {
        return [
            'TANGER TETOUAN AL HOCEIMA' => 'MA-01',
            "L'ORIENTAL" => 'MA-02',
            'ORIENTAL' => 'MA-02',
            'FES MEKNES' => 'MA-03',
            'RABAT SALE KENITRA' => 'MA-04',
            'BENI MELLAL KHENIFRA' => 'MA-05',
            'CASABLANCA SETTAT' => 'MA-06',
            'GRAND CASABLANCA SETTAT' => 'MA-06',
            'MARRAKECH SAFI' => 'MA-07',
            'DRAA TAFILALET' => 'MA-08',
            'SOUSS MASSA' => 'MA-09',
            'GUELMIM OUED NOUN' => 'MA-10',
            'LAAYOUNE SAKIA EL HAMRA' => 'MA-11',
            'DAKHLA OUED EDDAHAB' => 'MA-12',
        ];
    }

    /**
     * The lookup, keyed the way input is keyed.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  FOLD THE INPUT AND NOT THE TABLE, AND THE TABLE STOPS MATCHING. │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * `identity("L'ORIENTAL")` is `L ORIENTAL` — the apostrophe becomes a
     * separator. Looked up against a table still keyed with the apostrophe,
     * all 142 rows of that region were refused as an unmapped label and the
     * transform quietly produced eleven regions instead of twelve. Building
     * the lookup through the same function is the only way the two cannot
     * drift apart.
     *
     * @return array<string, string>
     */
    public static function lookup(): array
    {
        $lookup = [];

        foreach (self::regionLabels() as $label => $code) {
            $lookup[self::identity($label)] = $code;
        }

        return $lookup;
    }

    /** The governed region for a source label, or '' when it is not mapped. */
    public static function regionFor(?string $label): string
    {
        $lookup = self::lookup();
        $key = self::identity((string) $label);

        return $lookup[$key] ?? '';
    }

    /** Every governed region this mapping can produce. */
    public static function targetRegions(): array
    {
        return array_values(array_unique(array_values(self::regionLabels())));
    }

    /**
     * A name's identity, as opposed to its spelling.
     *
     * The source contains `"TAOURIRT "` beside `TAOURIRT`, `"OUJDA  ANGAD"`
     * beside `"OUJDA ANGAD"`, `"EL KELÂA DES SRAGHNA"` beside
     * `"EL KELAA DES SRAGHNA"`, and `M'diq-Fnideq` beside `M'diq Fnideq`.
     * Keying on the raw string gave one province several codes, and the
     * importer's own collision gate refused the file — which is what it is
     * for.
     *
     * The fold is exactly `GeoNormaliser`'s, uppercased. That alignment is
     * the point: the importer's gate and the resolver's lookup both key on the
     * normalised form, so an identity that folded LESS than they do produces
     * codes that collide at import, and one that folded MORE would merge
     * places the resolver would keep apart.
     *
     * It folds no further. `EL KELAA DES SRAGHNAS` and `EL KELAA DES SRAGHNA`
     * differ by a letter and stay two entries: deciding they are one place is
     * a judgement, not a fold (ADR-236).
     */
    public static function identity(string $name): string
    {
        return strtoupper(GeoNormaliser::normalise($name));
    }

    /**
     * A readable, deterministic, unmistakably TWIZA-assigned code.
     *
     * §13 prefers stable source codes — and this source has none, supplying
     * only names and a postcode. So identity is assigned here, and §13's other
     * half applies: it must not look like a code the Moroccan administration
     * issued. Hence the `TS` prefix and the hash of the source identity.
     *
     * Deterministic, so re-importing the same file produces the same codes and
     * therefore no duplicates (§16).
     */
    public static function code(string $prefix, string $name, string $identity): string
    {
        $slug = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '',
            GeoNormaliser::normalise($name)));
        $slug = substr($slug, 0, 10);

        if ($slug === '') {
            $slug = 'X';
        }

        /* ┌──────────────────────────────────────────────────────────────┐
           │  UPPERCASE, BECAUSE `GeographyValidator::CODE_PATTERN` IS.   │
           └──────────────────────────────────────────────────────────────┘
           `sha1()` returns lower-case hex, and the importer uppercases a code
           before validating it — so a lower-case hash imported successfully
           while the CSV and the stored row disagreed on case, and the lookup
           worked only because MySQL's collation is case-insensitive. Relying
           on a collation for identity is the kind of thing that survives every
           test until somebody changes the collation. */
        return strtoupper($prefix . '-' . $slug . '-' . substr(sha1($identity), 0, 6));
    }

    /** The province code for a source row. */
    public static function provinceCode(string $regionCode, string $province): string
    {
        return self::code('TSP', $province, $regionCode . '|' . self::identity($province));
    }

    /** The city code for a source row. */
    public static function cityCode(string $regionCode, string $province, string $locality): string
    {
        return self::code('TSC', $locality,
            $regionCode . '|' . self::identity($province) . '|' . self::identity($locality));
    }

    /**
     * Display form: the source shouts every name in capitals.
     *
     * Presentation only. It never feeds an identity, a code or a lookup.
     */
    public static function displayName(string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', $value));

        if ($value === '') {
            return '';
        }

        return function_exists('mb_convert_case')
            ? mb_convert_case(mb_strtolower($value, 'UTF-8'), MB_CASE_TITLE, 'UTF-8')
            : ucwords(strtolower($value));
    }
}
