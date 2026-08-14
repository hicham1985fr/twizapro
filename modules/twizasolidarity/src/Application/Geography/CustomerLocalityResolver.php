<?php
/**
 * TWIZA Solidarity — from a PrestaShop delivery address to a TWIZA region.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT ANSWERS "WHERE IS THIS CUSTOMER?".                                 │
 * │  IT DOES NOT ANSWER "WHICH SELLER SHOULD GET THIS ORDER?".             │
 * │                                                                        │
 * │  READ-ONLY. IT HOLDS NO INSERT, NO UPDATE AND NO DELETE, AND THE       │
 * │  ADDRESS IT READ IS THE ADDRESS IT LEAVES BEHIND (§16).                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE PRECEDENCE, AND WHY IT IS THIS ONE
 *
 * §12 offers an ordering and then says not to accept it blindly. Measured on
 * this shop's 853 Moroccan addresses:
 *
 *   · 706 carry postcode `00000`, written by `quickorder` (see `PostcodeFormat`)
 *   · 643 carry city `-`, from the same form
 *   ·  21 distinct postcode strings exist in total
 *   ·   0 addresses carry a state, and PrestaShop has no states for Morocco
 *
 * So postcode is the strongest signal *when it is informative* and the single
 * most dangerous one otherwise — which is why the placeholder test comes
 * before the map lookup rather than after it. `id_state` is not consulted at
 * all: consulting a column that is zero on every row would add a branch no
 * test could ever cover with real data.
 *
 * The street address is never parsed (§10). It is the field that carries names,
 * building numbers and occasionally phone numbers, and reading it would turn a
 * research record into a second copy of the customer's personal data for a
 * gain the measurements do not support.
 *
 * WHAT IT REFUSES
 *
 * Ambiguity resolves to nothing. Two cities of the same name in two regions
 * produce `ambiguous`, not the first row — because the first row is an
 * accident of insertion order, and a fabricated region is indistinguishable
 * from a real one forever afterwards (§13, ADR-236).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Geography;

use Twiza\Solidarity\Domain\Geography\GeoAliasScope;
use Twiza\Solidarity\Domain\Geography\GeoNormaliser;
use Twiza\Solidarity\Domain\Geography\LocalityConfidence;
use Twiza\Solidarity\Domain\Geography\LocalityResolution;
use Twiza\Solidarity\Domain\Geography\PostcodeFormat;
use Twiza\Solidarity\Infrastructure\Persistence\GeoReferenceRepository;

final class CustomerLocalityResolver
{
    /** Bumped when the precedence or the gates change, and stored on every observation. */
    public const VERSION = 'p17b2-locality-1.0.0';

    public const COUNTRY_ISO = 'MA';

    /** Beyond this edit distance a name is not a near-miss, it is a different word. */
    private const SUGGESTION_MAX_DISTANCE = 2;

    /** @var \Db */
    private $db;

    /** @var GeoReferenceRepository */
    private $reference;

    /** @var int|null resolved once per request */
    private static $moroccoId;

    public function __construct(?\Db $db = null, ?GeoReferenceRepository $reference = null)
    {
        $this->db = $db ?: \Db::getInstance();
        $this->reference = $reference ?: new GeoReferenceRepository($this->db);
    }

    public static function forgetCountryCache(): void
    {
        self::$moroccoId = null;
    }

    /**
     * The one question this class exists to answer.
     *
     * @param array{id_country?: mixed, postcode?: mixed, city?: mixed} $address
     */
    public function resolve(array $address): LocalityResolution
    {
        $idCountry = isset($address['id_country']) ? (int) $address['id_country'] : 0;
        $rawPostcode = isset($address['postcode']) ? (string) $address['postcode'] : null;
        $rawCity = isset($address['city']) ? (string) $address['city'] : null;

        /* ── §11 — the country gate, before anything else ────────────────
           An address in France has a postcode and a city too, and both would
           happily match a Moroccan alias table given enough entries. */
        if (!$this->isMorocco($idCountry)) {
            return LocalityResolution::unsupportedCountry($idCountry > 0 ? $idCountry : null);
        }

        $postcode = PostcodeFormat::normalise($rawPostcode);
        $postcodeClass = PostcodeFormat::classify($rawPostcode);
        $informativePostcode = PostcodeFormat::isInformative($rawPostcode);
        $cityKey = GeoNormaliser::normalise($rawCity);
        $cityScript = GeoNormaliser::script($rawCity);
        $cityUsable = !GeoNormaliser::isPlaceholder($rawCity);

        $maps = $this->reference->maps();

        if (!$maps['loaded']) {
            return LocalityResolution::unresolved($idCountry, $postcode,
                'reference_unavailable', $cityScript);
        }

        /* ── Step 1: postcode ───────────────────────────────────────────── */

        $postcodeHit = ($informativePostcode && isset($maps['postcodes'][$postcode]))
            ? $maps['postcodes'][$postcode]
            : null;

        if ($postcodeHit !== null && !$postcodeHit['ambiguous']) {
            return LocalityResolution::resolved($idCountry, $postcodeHit['region'],
                $postcodeHit['province'], $postcodeHit['city'], $postcode,
                LocalityConfidence::EXACT_POSTCODE, 'postcode',
                'postcode_mapped_to_one_place', $cityScript);
        }

        /* An ambiguous postcode still narrows the country to a region, and
           that region is then allowed to disambiguate a city name below — the
           "safe city+postcode combination" of §12, and the only place the two
           signals are combined. */
        $postcodeRegion = $postcodeHit !== null ? $postcodeHit['region'] : null;

        /* ── Step 2: the city name, canonical then alias ─────────────────── */

        if ($cityUsable && $cityKey !== '') {
            $cityResolution = $this->resolveCityName($idCountry, $cityKey, $cityScript,
                $postcode, $postcodeRegion, $maps);

            if ($cityResolution !== null) {
                return $cityResolution;
            }
        }

        /* ── Step 3: province, then region, by name or accepted alias ────── */

        foreach ([GeoAliasScope::PROVINCE, GeoAliasScope::REGION] as $scope) {
            if (!$cityUsable || $cityKey === '') {
                break;
            }

            $wider = $this->resolveWider($idCountry, $scope, $cityKey, $cityScript, $postcode, $maps);

            if ($wider !== null) {
                return $wider;
            }
        }

        /* ── Step 4: whatever the postcode alone established ─────────────── */

        if ($postcodeRegion !== null) {
            return LocalityResolution::resolved($idCountry, $postcodeRegion, null, null, $postcode,
                LocalityConfidence::REGION_ONLY, 'postcode',
                'postcode_region_unambiguous_city_not', $cityScript);
        }

        /* ── Step 5: say so, and say which part was missing ──────────────── */

        return LocalityResolution::unresolved($idCountry, $postcode,
            $this->unresolvedReason($postcodeClass, $rawCity, $cityUsable), $cityScript);
    }

    /**
     * A city name, matched exactly or through an alias somebody accepted.
     *
     * Returns null when the name established nothing, so the caller can carry
     * on to the wider scopes.
     *
     * @param array<string, mixed> $maps
     */
    private function resolveCityName(
        int $idCountry,
        string $cityKey,
        string $cityScript,
        ?string $postcode,
        ?int $postcodeRegion,
        array $maps
    ): ?LocalityResolution {
        $canonical = isset($maps['cities'][$cityKey]) ? array_values($maps['cities'][$cityKey]) : [];

        if ($canonical !== []) {
            /* ── THE SCRIPT GUARD ────────────────────────────────────────
               Matching is exact-key, and a normalised Arabic string is never
               equal to a normalised Latin one, so a Latin input cannot reach
               an Arabic canonical name by this path at all — this module
               transliterates nowhere.

               What the guard therefore DOES is narrower and still necessary:
               it refuses MIXED-script and script-less input, which is exactly
               the case where a coincidental key collision could occur and
               where §7 wants a person to have decided. Mixed input is sent to
               the alias table, where somebody accepted the equivalence. */
            $matchScript = GeoNormaliser::script($cityKey);

            if (!GeoNormaliser::scriptsAgree($cityScript, $matchScript)) {
                return LocalityResolution::unresolved($idCountry, $postcode,
                    'script_mismatch_requires_explicit_alias', $cityScript);
            }

            if (count($canonical) === 1) {
                return $this->fromCity($idCountry, $canonical[0], $postcode,
                    LocalityConfidence::EXACT_CITY, 'city', 'city_name_matched_one_place',
                    $cityScript, $maps);
            }

            /* Several cities share this name. If the postcode already fixed a
               region, and exactly one of them sits in it, the combination is
               unambiguous — that is evidence, not a tie-break. */
            if ($postcodeRegion !== null) {
                $inRegion = array_values(array_filter($canonical,
                    static function ($id) use ($maps, $postcodeRegion) {
                        return isset($maps['city_index'][$id])
                            && $maps['city_index'][$id]['region'] === $postcodeRegion;
                    }));

                if (count($inRegion) === 1) {
                    return $this->fromCity($idCountry, $inRegion[0], $postcode,
                        LocalityConfidence::EXACT_CITY, 'city_postcode',
                        'city_disambiguated_by_postcode_region', $cityScript, $maps);
                }
            }

            /* ── NO TIE-BREAK. NOT THE FIRST ROW, NOT THE LOWEST ID. ─────── */
            return LocalityResolution::ambiguous($idCountry, $postcode, 'city',
                'city_name_matches_' . count($canonical) . '_places', null, $cityScript);
        }

        /* An alias is an explicit human decision, including across scripts —
           which is the only way `الدار البيضاء` ever reaches Casablanca. */
        if (isset($maps['aliases'][GeoAliasScope::CITY][$cityKey])) {
            $idCity = $maps['aliases'][GeoAliasScope::CITY][$cityKey];

            if (isset($maps['city_index'][$idCity])) {
                return $this->fromCity($idCountry, $idCity, $postcode,
                    LocalityConfidence::EXACT_ALIAS, 'alias', 'city_alias_matched',
                    $cityScript, $maps);
            }

            /* An alias pointing at a city that no longer exists is a data
               fault, reported by a diagnostic — never a silent fallback. */
            return LocalityResolution::unresolved($idCountry, $postcode,
                'alias_target_missing', $cityScript);
        }

        return null;
    }

    /**
     * The same name, tried as a province and then as a region.
     *
     * A province match cannot name a city and a region match cannot name a
     * province: the customer said what they said, and the wider fact is the
     * only one their words support (§13).
     *
     * @param array<string, mixed> $maps
     */
    private function resolveWider(
        int $idCountry,
        string $scope,
        string $key,
        string $inputScript,
        ?string $postcode,
        array $maps
    ): ?LocalityResolution {
        $bucket = $scope === GeoAliasScope::PROVINCE ? 'provinces' : 'regions';
        $canonical = isset($maps[$bucket][$key]) ? array_values($maps[$bucket][$key]) : [];

        if ($canonical === [] && isset($maps['aliases'][$scope][$key])) {
            $canonical = [$maps['aliases'][$scope][$key]];
        } elseif ($canonical !== [] && !GeoNormaliser::scriptsAgree($inputScript, GeoNormaliser::script($key))) {
            return LocalityResolution::unresolved($idCountry, $postcode,
                'script_mismatch_requires_explicit_alias', $inputScript);
        }

        if ($canonical === []) {
            return null;
        }

        if (count($canonical) > 1) {
            return LocalityResolution::ambiguous($idCountry, $postcode, $scope,
                $scope . '_name_matches_' . count($canonical) . '_places', null, $inputScript);
        }

        $id = $canonical[0];

        if ($scope === GeoAliasScope::PROVINCE) {
            if (!isset($maps['province_index'][$id])) {
                return LocalityResolution::unresolved($idCountry, $postcode,
                    'alias_target_missing', $inputScript);
            }

            return LocalityResolution::resolved($idCountry, $maps['province_index'][$id]['region'],
                $id, null, $postcode, LocalityConfidence::PROVINCE_ONLY, $scope,
                'province_name_matched', $inputScript);
        }

        if (!isset($maps['region_ids'][$id])) {
            return LocalityResolution::unresolved($idCountry, $postcode,
                'alias_target_missing', $inputScript);
        }

        return LocalityResolution::resolved($idCountry, $id, null, null, $postcode,
            LocalityConfidence::REGION_ONLY, $scope, 'region_name_matched', $inputScript);
    }

    /**
     * A city id, expanded to its full chain from the index rather than re-queried.
     *
     * @param array<string, mixed> $maps
     */
    private function fromCity(
        int $idCountry,
        int $idCity,
        ?string $postcode,
        string $confidence,
        string $source,
        string $reason,
        string $script,
        array $maps
    ): LocalityResolution {
        $entry = $maps['city_index'][$idCity];

        return LocalityResolution::resolved($idCountry, $entry['region'], $entry['province'],
            $idCity, $postcode, $confidence, $source, $reason, $script);
    }

    /** Which part of the address was missing — the reason, never a guess. */
    private function unresolvedReason(string $postcodeClass, ?string $rawCity, bool $cityUsable): string
    {
        if (!$cityUsable && $postcodeClass === 'software_placeholder') {
            return 'address_carries_only_software_defaults';
        }

        if (!$cityUsable) {
            return $rawCity === null || trim((string) $rawCity) === ''
                ? 'city_absent' : 'city_is_placeholder';
        }

        return 'city_not_in_reference';
    }

    /* ═════════════════════════ order lookup ═════════════════════════ */

    /**
     * The delivery address of a real order, resolved.
     *
     * SELECT only. The observer calls this ONCE per opportunity and passes the
     * answer down to every candidate, which is §22's requirement expressed as
     * a call site rather than as a comment.
     */
    public function resolveForOrder(int $idOrder): LocalityResolution
    {
        if ($idOrder <= 0) {
            return LocalityResolution::unresolved(null, null, 'no_order');
        }

        try {
            $rows = (array) $this->db->executeS(
                'SELECT a.`id_country`, a.`postcode`, a.`city`
                   FROM `' . _DB_PREFIX_ . 'orders` o
                   INNER JOIN `' . _DB_PREFIX_ . 'address` a ON a.`id_address` = o.`id_address_delivery`
                  WHERE o.`id_order` = ' . (int) $idOrder);

            if ($rows === []) {
                return LocalityResolution::unresolved(null, null, 'address_not_found');
            }

            return $this->resolve($rows[0]);
        } catch (\Throwable $e) {
            /* §21 — a resolver failure is unknown locality, never an observer
               failure and never a reason an order stops. */
            return LocalityResolution::unresolved(null, null, 'resolver_exception');
        }
    }

    /* ═════════════════════════ suggestion ═════════════════════════ */

    /**
     * The nearest canonical name, for a human curating the alias table.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  NOT CALLED BY `resolve()`, AND THAT IS THE POINT.                │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * §13 permits a `suggested_match` provided it can never become a
     * `resolved_region`. Keeping it in a method the resolution path does not
     * call makes that structural: there is no branch to get it wrong in, and
     * the O(n) scan stays off the checkout path (§22).
     *
     * Used by the coverage report, where a human reads the output.
     */
    public function suggest(?string $rawCity): ?string
    {
        $key = GeoNormaliser::normalise($rawCity);

        if ($key === '' || GeoNormaliser::isPlaceholder($key)) {
            return null;
        }

        $maps = $this->reference->maps();
        $best = null;
        $bestDistance = self::SUGGESTION_MAX_DISTANCE + 1;

        foreach (array_keys($maps['cities']) as $rawCandidate) {
            /* PHP turns a numeric-looking array key into an int on the way in,
               so a postcode-shaped city code comes back as one. */
            $candidate = (string) $rawCandidate;

            if (abs(strlen($candidate) - strlen($key)) > self::SUGGESTION_MAX_DISTANCE) {
                continue;
            }

            $distance = levenshtein($key, $candidate);

            if ($distance > 0 && $distance < $bestDistance) {
                $bestDistance = $distance;
                $best = $candidate;
            }
        }

        return $bestDistance <= self::SUGGESTION_MAX_DISTANCE ? $best : null;
    }

    /* ═════════════════════════ country ═════════════════════════ */

    /**
     * Morocco by ISO code, never by a hard-coded id.
     *
     * `id_country` is 151 on this installation and something else on the next
     * one; a constant would make the country gate silently wrong after a
     * migration, and a silently wrong country gate resolves French addresses
     * into Moroccan regions.
     */
    public function isMorocco(int $idCountry): bool
    {
        if ($idCountry <= 0) {
            return false;
        }

        return $idCountry === $this->moroccoId();
    }

    public function moroccoId(): int
    {
        if (self::$moroccoId !== null) {
            return self::$moroccoId;
        }

        try {
            $rows = (array) $this->db->executeS(
                'SELECT `id_country` FROM `' . _DB_PREFIX_ . 'country`
                  WHERE `iso_code` = \'' . pSQL(self::COUNTRY_ISO) . '\'');

            self::$moroccoId = $rows === [] ? 0 : (int) $rows[0]['id_country'];
        } catch (\Throwable $e) {
            self::$moroccoId = 0;
        }

        return self::$moroccoId;
    }
}
