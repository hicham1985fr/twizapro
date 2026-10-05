<?php
/**
 * TWIZA Universe — the approved composite: Source A + Source B + Source C.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TRANSFORM ONLY. IT READS TWO CSVs AND ONE TRACKED CROSSWALK, AND      │
 * │  WRITES FOUR CSVs. NO DATABASE CONNECTION IS OPENED FOR WRITING AND    │
 * │  NO NETWORK REQUEST IS MADE.                                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The single-source transformer (`geography-transform-bam.php`) remains, and
 * still produces Source A alone. This one produces the composite the owner
 * approved at GEO-DATA-1C:
 *
 *   SOURCE A  codes-postaux-localites-2018   region → province → locality → postcode
 *             The only postal source with a hierarchy. Rural and secondary.
 *
 *   SOURCE B  codes-postaux-quartiers-2018   city → quartier → postcode
 *             The urban codes customers type. NO PARENT OF ANY KIND.
 *
 *   SOURCE C  crosswalk-city-province.csv    city → province/prefecture → region
 *             HCP + décret n° 2-15-40, corroborated by the BAM agency register.
 *             Ten rows, and worth more than either register: they take
 *             QO-GEO-1-compliant coverage from 23.6% to 80.9%.
 *
 *   D4        the approved Errachidia correction, source- and province-specific.
 *
 * Every decision is delegated: `BamSourceMapping` for A's labels and identity,
 * `CityProvinceCrosswalk` for B's parents and the correction,
 * `CompositeSourcePolicy` for precedence and for what a disagreement means.
 * This file does I/O, joins and reporting.
 *
 *   php cli/geography-transform-composite.php \
 *       --localities=loc2018.csv --quartiers=quartiers2018.csv --out=/some/dir
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Universe\Geography\Infrastructure\Import\BamSourceMapping;
use Twiza\Universe\Geography\Infrastructure\Import\CityProvinceCrosswalk;
use Twiza\Universe\Geography\Infrastructure\Import\CompositeSourcePolicy;

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit("This tool is CLI only.\n");
}

$root = dirname(__DIR__, 3);

if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', $root . '/adminstationa');
}

require $root . '/config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizauniverse/twizauniverse.php';

$options = [];

foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $argument, $match)) {
        $options[$match[1]] = $match[2] ?? '1';
    }
}

$localitiesPath = $options['localities'] ?? '';
$quartiersPath = $options['quartiers'] ?? '';
$out = rtrim($options['out'] ?? '', '/');

if ($localitiesPath === '' || $quartiersPath === '' || $out === '') {
    echo "Usage:\n  --localities=A.csv --quartiers=B.csv --out=DIR\n\n";
    echo "  A must carry: REGION_POSTALE,PROVINCE,LOCALITE,NOUVEAU CODE POSTAL\n";
    echo "  B must carry: VILLE,QUARTIER,NOUVEAU CODE POSTAL\n";
    exit(1);
}

foreach ([$localitiesPath, $quartiersPath] as $required) {
    if (!is_file($required)) {
        exit("Source not readable: {$required}\n");
    }
}

if (!is_dir($out)) {
    exit("Not a directory: {$out}\n");
}

/* ═══════════════════════════ read ═══════════════════════════ */

$readCsv = static function (string $path, array $expectedHeader): array {
    $handle = fopen($path, 'r');
    $header = fgetcsv($handle);

    $actual = array_map(static function ($value) {
        return strtoupper(trim(str_replace("\xEF\xBB\xBF", '', (string) $value)));
    }, array_slice((array) $header, 0, count($expectedHeader)));

    if ($actual !== $expectedHeader) {
        fclose($handle);
        exit("Header mismatch in " . basename($path) . ".\n  expected: "
            . implode(',', $expectedHeader) . "\n  got:      " . implode(',', $actual) . "\n");
    }

    $rows = [];
    $line = 1;

    while (($record = fgetcsv($handle)) !== false) {
        ++$line;

        if ($record === [null] || count(array_filter($record, 'strlen')) === 0) {
            continue;
        }

        $record['__line'] = $line;
        $rows[] = $record;
    }

    fclose($handle);

    return $rows;
};

$aRows = $readCsv($localitiesPath, ['REGION_POSTALE', 'PROVINCE', 'LOCALITE', 'NOUVEAU CODE POSTAL']);
$bRows = $readCsv($quartiersPath, ['VILLE', 'QUARTIER', 'NOUVEAU CODE POSTAL']);

$crosswalk = new CityProvinceCrosswalk();
$crosswalkLoaded = $crosswalk->load();

if ($crosswalkLoaded['errors'] !== []) {
    echo "Source C refused to load:\n";

    foreach ($crosswalkLoaded['errors'] as $error) {
        echo '  ', $error, "\n";
    }

    exit(2);
}

/* ═══════════════ SOURCE A: the hierarchy ═══════════════ */

$provinces = [];
$cities = [];
$postcodes = [];
$refused = [];
$contradictionRows = [];
$corrected = 0;

/* Which provinces the source contradicts itself about. */
$provinceRegions = [];

foreach ($aRows as $row) {
    $region = BamSourceMapping::regionFor((string) $row[0]);

    if ($region === '') {
        continue;
    }

    $provinceRegions[BamSourceMapping::identity((string) $row[1])][$region] = true;
}

$contradicted = [];

foreach ($provinceRegions as $province => $targets) {
    if (count($targets) > 1) {
        $contradicted[$province] = array_keys($targets);
    }
}

foreach ($aRows as $row) {
    $where = 'A line ' . $row['__line'] . ' [' . $row[2] . ']';
    $regionCode = BamSourceMapping::regionFor((string) $row[0]);

    if ($regionCode === '') {
        $refused[] = $where . ': region label not mapped: ' . $row[0];
        continue;
    }

    $province = trim((string) $row[1]);
    $locality = trim((string) $row[2]);
    $postcode = (string) preg_replace('/\D/', '', (string) $row[3]);
    $provinceKey = BamSourceMapping::identity($province);

    if ($province === '') {
        $refused[] = $where . ': no province';
        continue;
    }

    if (isset($contradicted[$provinceKey])) {
        /* ── D4 — THE APPROVED, SOURCE- AND PROVINCE-SPECIFIC CORRECTION ──
           Not a majority rule. `CompositeSourcePolicy` still refuses to settle
           a contradiction by vote; this is a person's decision, recorded with
           its provenance, and it names exactly one source and one province. */
        $override = CityProvinceCrosswalk::correctedRegionFor(
            CompositeSourcePolicy::SOURCE_LOCALITIES, $province);

        if ($override === '') {
            $settled = CompositeSourcePolicy::settleProvinceContradiction(
                array_fill_keys($contradicted[$provinceKey], 1));

            if ($settled === '') {
                $contradictionRows[$provinceKey][] = $row;
                continue;
            }

            $regionCode = $settled;
        } else {
            $regionCode = $override;
            ++$corrected;
        }
    }

    if ($locality === '') {
        $refused[] = $where . ': no locality';
        continue;
    }

    if (!preg_match('/^[0-9]{5}$/', $postcode) || $postcode === '00000') {
        $refused[] = $where . ': postcode unusable: "' . $postcode . '"';
        continue;
    }

    $provinceCode = BamSourceMapping::provinceCode($regionCode, $province);
    $cityCode = BamSourceMapping::cityCode($regionCode, $province, $locality);

    $provinces[$provinceCode] = [
        'province_code' => $provinceCode,
        'region_code' => $regionCode,
        'area_type' => 'province',
        'name_fr' => BamSourceMapping::displayName($province),
        'name_ar' => '',
        'name_en' => BamSourceMapping::displayName($province),
        'position' => 0,
        '__source' => CompositeSourcePolicy::SOURCE_LOCALITIES,
    ];

    $cities[$cityCode] = [
        'city_code' => $cityCode,
        'region_code' => $regionCode,
        'province_code' => $provinceCode,
        'name_fr' => BamSourceMapping::displayName($locality),
        'name_ar' => '',
        'name_en' => BamSourceMapping::displayName($locality),
        'postal_code' => '',
        'position' => 0,
        '__source' => CompositeSourcePolicy::SOURCE_LOCALITIES,
    ];

    if (isset($postcodes[$postcode]) && $postcodes[$postcode]['city_code'] !== $cityCode) {
        $existing = $postcodes[$postcode];

        if ($existing['region_code'] !== $regionCode) {
            $refused[] = $where . ': postcode ' . $postcode . ' spans more than one region';
            unset($postcodes[$postcode]);
            continue;
        }

        $postcodes[$postcode] = ['postcode' => $postcode, 'region_code' => $regionCode,
            'province_code' => '', 'city_code' => '', 'is_ambiguous' => '1',
            '__source' => CompositeSourcePolicy::SOURCE_LOCALITIES];
        continue;
    }

    $postcodes[$postcode] = ['postcode' => $postcode, 'region_code' => $regionCode,
        'province_code' => $provinceCode, 'city_code' => $cityCode, 'is_ambiguous' => '0',
        '__source' => CompositeSourcePolicy::SOURCE_LOCALITIES];
}

$aProvinces = count($provinces);
$aCities = count($cities);
$aPostcodes = count($postcodes);

/* ═══════════════ SOURCE B: the urban layer ═══════════════ */

/* A's province names, so B's cities can attach where A already knows them. */
$provinceByName = [];

foreach ($provinces as $code => $province) {
    $provinceByName[BamSourceMapping::identity($province['name_fr'])] = $code;
}

/* B, grouped by city: which postcodes each city has, and which cities each
   postcode names. Grouped BEFORE any decision, so no row order can win. */
$bByCity = [];
$bPostcodeCities = [];

foreach ($bRows as $row) {
    $city = trim((string) $row[0]);
    $postcode = (string) preg_replace('/\D/', '', (string) $row[2]);
    $cityKey = BamSourceMapping::identity($city);

    if ($cityKey === '') {
        continue;
    }

    if (!preg_match('/^[0-9]{5}$/', $postcode) || $postcode === '00000') {
        $refused[] = 'B line ' . $row['__line'] . ' [' . $city . ']: postcode unusable: "'
            . $postcode . '"';
        continue;
    }

    $bByCity[$cityKey]['raw'] = $city;
    $bByCity[$cityKey]['codes'][$postcode] = true;
    $bPostcodeCities[$postcode][$cityKey] = true;
}

$attachedViaA = 0;
$attachedViaC = 0;
$areaTypeUpgraded = 0;
$unattached = [];
$bCityCode = [];

foreach ($bByCity as $cityKey => $info) {
    $regionCode = '';
    $provinceCode = '';
    $basis = '';

    /* Source C first for hierarchy — the approved precedence (D3). */
    $fromCrosswalk = $crosswalk->regionFor($info['raw']);

    if ($fromCrosswalk !== '') {
        $evidence = $crosswalk->evidenceFor($info['raw']);
        $regionCode = $fromCrosswalk;
        $provinceCode = BamSourceMapping::provinceCode($regionCode, $evidence['canonical_parent']);
        $basis = 'C';

        if (!isset($provinces[$provinceCode])) {
            $provinces[$provinceCode] = [
                'province_code' => $provinceCode,
                'region_code' => $regionCode,
                'area_type' => $evidence['area_type'],
                'name_fr' => $evidence['canonical_parent'],
                'name_ar' => '',
                'name_en' => $evidence['canonical_parent'],
                'position' => 0,
                '__source' => CompositeSourcePolicy::SOURCE_CROSSWALK,
            ];
        } elseif ($provinces[$provinceCode]['area_type']
            !== CompositeSourcePolicy::areaTypeWinner(
                $provinces[$provinceCode]['area_type'], $evidence['area_type'])) {
            /* ┌──────────────────────────────────────────────────────────┐
               │  SOURCE C OUTRANKS SOURCE A ON HIERARCHY (D3), AND       │
               │  "PREFECTURE OR PROVINCE" IS A HIERARCHY FACT.           │
               └──────────────────────────────────────────────────────────┘

               Source A does not distinguish the two — a documented
               limitation — and types every second-level unit `province`.
               Because A is processed first, five real prefectures were
               stored as provinces: Agadir Ida-Outanane, Oujda-Angad,
               Skhirate-Témara, Mohammedia and Inezgane-Aït Melloul.

               The model has `area_type` precisely so the distinction can be
               kept, and HCP is the authority on it. Silence from A is not a
               claim that they are provinces; it is A having nothing to say. */
            $provinces[$provinceCode]['area_type'] = CompositeSourcePolicy::areaTypeWinner(
                $provinces[$provinceCode]['area_type'], $evidence['area_type']);
            $provinces[$provinceCode]['__area_type_from'] = CompositeSourcePolicy::SOURCE_CROSSWALK;
            ++$areaTypeUpgraded;
        }

        ++$attachedViaC;
    } elseif (isset($provinceByName[$cityKey])) {
        $provinceCode = $provinceByName[$cityKey];
        $regionCode = $provinces[$provinceCode]['region_code'];
        $basis = 'A';
        ++$attachedViaA;
    } else {
        $unattached[$cityKey] = $info['raw'];
        continue;
    }

    $cityCode = BamSourceMapping::cityCode($regionCode, $provinces[$provinceCode]['name_fr'], $info['raw']);
    $bCityCode[$cityKey] = $cityCode;

    if (!isset($cities[$cityCode])) {
        $cities[$cityCode] = [
            'city_code' => $cityCode,
            'region_code' => $regionCode,
            'province_code' => $provinceCode,
            'name_fr' => BamSourceMapping::displayName($info['raw']),
            'name_ar' => '',
            'name_en' => BamSourceMapping::displayName($info['raw']),
            'postal_code' => '',
            'position' => 0,
            '__source' => CompositeSourcePolicy::SOURCE_QUARTIERS,
            '__basis' => $basis,
        ];
    }
}

/* B's postcodes, applying precedence and refusing to break a tie. */
$bPostcodeAdded = 0;
$bPostcodeAmbiguous = 0;
$bPostcodeConflicts = 0;
$conflictDetail = [];

foreach ($bPostcodeCities as $postcode => $owners) {
    $resolvedCities = [];

    foreach (array_keys($owners) as $cityKey) {
        if (isset($bCityCode[$cityKey])) {
            $resolvedCities[$bCityCode[$cityKey]] = $cities[$bCityCode[$cityKey]]['region_code'];
        }
    }

    if ($resolvedCities === []) {
        continue;
    }

    $regions = array_values(array_unique(array_values($resolvedCities)));

    if (isset($postcodes[$postcode])) {
        /* Source A already claims it. A outranks B for a postcode (D3), so A
           keeps the mapping — unless the two disagree about the region, in
           which case neither wins. */
        $agreed = CompositeSourcePolicy::reconcilePostcode(
            $postcodes[$postcode]['region_code'], count($regions) === 1 ? $regions[0] : null);

        if ($agreed === '') {
            /* ┌──────────────────────────────────────────────────────────┐
               │  TWO AUTHORITIES DISAGREE ABOUT THE REGION. NOTHING      │
               │  ABOUT THIS CODE IS SAFE, SO NOTHING IS KEPT.            │
               └──────────────────────────────────────────────────────────┘

               The first version of this branch kept Source A's region and
               dropped only the city, on the grounds that A outranks B. But
               precedence decides who wins a fact SOURCE A CAN SEE — it does
               not make a contested region unambiguous. §11 allows resolving
               to "the strongest administrative level that is actually
               unambiguous", and when the two registers name different
               regions, no level is.

               So the mapping is removed entirely and reported. The postcode
               then resolves through nothing, which is the truth. */
            ++$bPostcodeConflicts;
            $conflictDetail[] = $postcode . ': A says ' . $postcodes[$postcode]['region_code']
                . ', B says ' . implode('/', $regions);
            unset($postcodes[$postcode]);
        }

        continue;
    }

    if (count($resolvedCities) === 1) {
        $cityCode = array_key_first($resolvedCities);
        $postcodes[$postcode] = [
            'postcode' => $postcode,
            'region_code' => $cities[$cityCode]['region_code'],
            'province_code' => $cities[$cityCode]['province_code'],
            'city_code' => $cityCode,
            'is_ambiguous' => '0',
            '__source' => CompositeSourcePolicy::SOURCE_QUARTIERS,
        ];
        ++$bPostcodeAdded;
        continue;
    }

    /* Several cities share it. Keep the region only if they agree; never
       choose a city (§11). */
    ++$bPostcodeAmbiguous;

    if (count($regions) === 1) {
        $postcodes[$postcode] = [
            'postcode' => $postcode, 'region_code' => $regions[0],
            'province_code' => '', 'city_code' => '', 'is_ambiguous' => '1',
            '__source' => CompositeSourcePolicy::SOURCE_QUARTIERS,
        ];
        ++$bPostcodeAdded;
    } else {
        $refused[] = 'B postcode ' . $postcode . ' spans ' . count($regions)
            . ' regions (' . implode(', ', $regions) . ') — not even a region is safe';
    }
}

/* ═══════════════════════════ write ═══════════════════════════ */

$write = static function (string $path, array $columns, array $data): int {
    $handle = fopen($path, 'w');
    fputcsv($handle, $columns);

    foreach ($data as $row) {
        $line = [];

        foreach ($columns as $column) {
            $line[] = $row[$column] ?? '';
        }

        fputcsv($handle, $line);
    }

    fclose($handle);

    return count($data);
};

ksort($provinces);
ksort($cities);
ksort($postcodes);

$counts = [
    'provinces' => $write($out . '/provinces.csv',
        ['province_code', 'region_code', 'area_type', 'name_fr', 'name_ar', 'name_en', 'position'],
        $provinces),
    'cities' => $write($out . '/cities.csv',
        ['city_code', 'region_code', 'province_code', 'name_fr', 'name_ar', 'name_en',
            'postal_code', 'position'], $cities),
    'postcodes' => $write($out . '/postcodes.csv',
        ['postcode', 'region_code', 'province_code', 'city_code', 'is_ambiguous'], $postcodes),
    /* D7 is deferred. No alias is created here, from any source. */
    'aliases' => $write($out . '/aliases.csv', ['scope', 'target_code', 'alias'], []),
];

/* ═══════════════════════════ report ═══════════════════════════ */

$contradictionCount = 0;

foreach ($contradictionRows as $rowsOfProvince) {
    $contradictionCount += count($rowsOfProvince);
}

$ambiguous = count(array_filter($postcodes, static function ($p) {
    return $p['is_ambiguous'] === '1';
}));

printf("\n══ COMPOSITE TRANSFORM ══\n\n");
printf("  Source A      %s\n    sha256 %s\n", basename($localitiesPath), hash_file('sha256', $localitiesPath));
printf("  Source B      %s\n    sha256 %s\n", basename($quartiersPath), hash_file('sha256', $quartiersPath));
printf("  Source C      %s\n    sha256 %s\n    rows %d\n", basename($crosswalk->path()),
    hash_file('sha256', $crosswalk->path()), count($crosswalkLoaded['rows']));
printf("  D4 correction %s  (%d Source A rows recovered)\n",
    CityProvinceCrosswalk::errachidiaCorrectionApplies() ? 'APPLIED' : 'not applied', $corrected);

printf("\n  ── per-source contribution ──\n");
printf("    Source A  provinces %-5d cities %-6d postcodes %d\n", $aProvinces, $aCities, $aPostcodes);
printf("    Source C  provinces %-5d (urban parents Source A does not have)\n",
    $counts['provinces'] - $aProvinces);
printf("    Source B  cities    %-6d postcodes %d\n",
    $counts['cities'] - $aCities, $bPostcodeAdded);

printf("\n  ── totals ──\n");

foreach ($counts as $kind => $count) {
    printf("    %-11s %d\n", $kind, $count);
}

printf("\n  regions used            %d of %d governed\n",
    count(array_unique(array_column($provinces, 'region_code'))),
    count(BamSourceMapping::targetRegions()));
printf("  postcodes unambiguous   %d\n", $counts['postcodes'] - $ambiguous);
printf("  postcodes ambiguous     %d\n", $ambiguous);
printf("  B cities via Source C   %d\n", $attachedViaC);
printf("  area_type upgraded by C %d  (prefectures Source A could not distinguish)\n", $areaTypeUpgraded);
printf("  B cities via Source A   %d\n", $attachedViaA);
printf("  B cities unattached     %d%s\n", count($unattached),
    $unattached === [] ? '' : ' -> ' . implode(', ', array_slice($unattached, 0, 6)));
printf("  A/B postcode conflicts  %d  (mapping REMOVED — no level is unambiguous)\n", $bPostcodeConflicts);

foreach ($conflictDetail as $detail) {
    echo "    ", $detail, "\n";
}
printf("  REFUSED rows            %d\n", count($refused) + $contradictionCount);

foreach (array_slice($refused, 0, 12) as $reason) {
    echo '    ', $reason, "\n";
}

if (count($refused) > 12) {
    printf("    ... and %d more\n", count($refused) - 12);
}

if ($contradictionRows !== []) {
    printf("\n  ── STILL CONTRADICTED (no approved correction) ──\n");

    foreach ($contradictionRows as $province => $rowsOfProvince) {
        printf("    %s — %d rows refused\n", $province, count($rowsOfProvince));
    }
}

/* ── referential self-check, before anything reaches a database ── */
$orphans = [];
$regionCodes = array_flip(BamSourceMapping::targetRegions());

foreach ($cities as $code => $city) {
    if (!isset($provinces[$city['province_code']])) {
        $orphans[] = 'city ' . $code . ': province missing';
    } elseif ($provinces[$city['province_code']]['region_code'] !== $city['region_code']) {
        $orphans[] = 'city ' . $code . ': province in another region';
    }

    if (!isset($regionCodes[$city['region_code']])) {
        $orphans[] = 'city ' . $code . ': region not governed';
    }
}

foreach ($postcodes as $code => $mapping) {
    if ($mapping['city_code'] !== '' && !isset($cities[$mapping['city_code']])) {
        $orphans[] = 'postcode ' . $code . ': city missing';
    }

    if ($mapping['province_code'] !== '' && !isset($provinces[$mapping['province_code']])) {
        $orphans[] = 'postcode ' . $code . ': province missing';
    }

    if (!isset($regionCodes[$mapping['region_code']])) {
        $orphans[] = 'postcode ' . $code . ': region not governed';
    }

    if ($mapping['is_ambiguous'] === '1' && $mapping['city_code'] !== '') {
        $orphans[] = 'postcode ' . $code . ': ambiguous yet names a city';
    }

    if ($code === '00000') {
        $orphans[] = 'postcode 00000 present';
    }
}

printf("\n  ── referential self-check ──\n    orphans %d — %s\n", count($orphans),
    $orphans === [] ? 'every chain closes' : 'THE FILES DO NOT AGREE');

foreach (array_slice($orphans, 0, 8) as $orphan) {
    echo '      ', $orphan, "\n";
}

printf("\n  Nothing was written to any database.\n\n");

exit($orphans === [] ? 0 : 1);
