<?php
/**
 * TWIZA Universe — Barid Al-Maghrib locality postcodes → TWIZA import templates.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TRANSFORM ONLY. IT READS ONE CSV AND WRITES FOUR. IT OPENS NO         │
 * │  DATABASE CONNECTION AND MAKES NO NETWORK REQUEST.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * §14 forbids mixing downloading, interpretation and database writes in one
 * opaque script. This is the interpretation step, and only that:
 *
 *   [ owner downloads the official file ]
 *        ↓
 *   geography-transform-bam.php   ← here: source shape → TWIZA template shape
 *        ↓
 *   geography-import.php --kind=… ← P17-B.2's validated, dry-run-first importer
 *        ↓
 *   ts_geo_province / ts_geo_city / ts_geo_postcode
 *
 * Every DECISION it makes lives in `BamSourceMapping`, which is pure and
 * tested. This file does I/O and reporting.
 *
 * THE SOURCE
 *
 *   Publisher   Poste Maroc (Barid Al-Maghrib), the national postal operator
 *   Portal      data.gov.ma — Morocco's official open data portal
 *   Dataset     "Codes postaux des localités" → `codes-postaux-localites-2018.xlsx`
 *   Licence     Open Data Commons Open Database License (ODbL)
 *   Columns     REGION_POSTALE · PROVINCE · LOCALITE · NOUVEAU CODE POSTAL
 *
 * WHAT THE SOURCE DOES NOT GIVE
 *
 * No region, province or locality CODE — only names — so identity is assigned
 * by TWIZA and carries a `TS` prefix so it cannot be mistaken for an official
 * one (§13).
 *
 * No Arabic names. Arabic input will not resolve through canonical matching
 * and must go through accepted aliases (ADR-235). Reported, never papered
 * over with transliteration.
 *
 * No urban postcodes. Measured: the file carries no `10000`, `20000`, `30000`,
 * `40000`, `80000` or `90000`, and its prefixes skip the `10` and `20` series
 * entirely. It is a register of rural and secondary localities.
 *
 *   php cli/geography-transform-bam.php --source=loc2018.csv --out=/some/dir
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Universe\Geography\Infrastructure\Import\BamSourceMapping;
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

$source = $options['source'] ?? '';
$out = rtrim($options['out'] ?? '', '/');

if ($source === '' || $out === '') {
    echo "Usage:\n  --source=PATH.csv --out=DIR\n\n";
    echo "  PATH.csv must carry the Barid Al-Maghrib columns:\n";
    echo "    REGION_POSTALE,PROVINCE,LOCALITE,NOUVEAU CODE POSTAL\n";
    exit(1);
}

if (!is_file($source)) {
    exit("Source not readable: {$source}\n");
}

if (!is_dir($out)) {
    exit("Not a directory: {$out}\n");
}

/* ═══════════════════════════ read ═══════════════════════════ */

$handle = fopen($source, 'r');
$header = fgetcsv($handle);

$expected = ['REGION_POSTALE', 'PROVINCE', 'LOCALITE', 'NOUVEAU CODE POSTAL'];
$actual = array_map(static function ($value) {
    return strtoupper(trim(str_replace("\xEF\xBB\xBF", '', (string) $value)));
}, array_slice((array) $header, 0, 4));

if ($actual !== $expected) {
    fclose($handle);
    exit("Header mismatch.\n  expected: " . implode(',', $expected)
        . "\n  got:      " . implode(',', $actual) . "\n");
}

$rows = [];
$line = 1;

while (($record = fgetcsv($handle)) !== false) {
    ++$line;

    $region = trim((string) ($record[0] ?? ''));
    $province = trim((string) ($record[1] ?? ''));
    $locality = trim((string) ($record[2] ?? ''));
    $postcode = (string) preg_replace('/\D/', '', trim((string) ($record[3] ?? '')));

    if ($region === '' && $province === '' && $locality === '') {
        continue;
    }

    $rows[] = ['line' => $line, 'region' => $region, 'province' => $province,
        'locality' => $locality, 'postcode' => $postcode];
}

fclose($handle);

/* ═══════════════════════════ map and refuse ═══════════════════════════ */

$provinces = [];
$cities = [];
$postcodes = [];
$refused = [];
$contradictionRows = [];

/* A province may appear under several region labels only if they all mean the
   same TWIZA region. Anything else is a source contradiction, and every row of
   that province is refused — §11 forbids guessing the parent, and §17 forbids
   silently moving a locality between parents. */
$provinceRegions = [];

foreach ($rows as $row) {
    $target = BamSourceMapping::regionFor($row['region']);

    if ($target === '') {
        continue;
    }

    $provinceRegions[BamSourceMapping::identity($row['province'])][$target] = true;
}

$contradicted = [];

foreach ($provinceRegions as $province => $targets) {
    if (count($targets) > 1) {
        $contradicted[$province] = array_keys($targets);
    }
}

foreach ($rows as $row) {
    $where = 'line ' . $row['line'] . ' [' . $row['locality'] . ']';
    $regionCode = BamSourceMapping::regionFor($row['region']);

    if ($regionCode === '') {
        $refused[] = $where . ': region label not mapped: ' . $row['region'];
        continue;
    }

    if ($row['province'] === '') {
        $refused[] = $where . ': no province';
        continue;
    }

    $provinceKey = BamSourceMapping::identity($row['province']);

    if (isset($contradicted[$provinceKey])) {
        /* Counted, not resolved — and the decision belongs to the POLICY, not
           to this script, so it can be tested and mutated. It returns '' for
           every contradiction, including a 45-to-1 split. */
        $settled = CompositeSourcePolicy::settleProvinceContradiction(
            array_fill_keys($contradicted[$provinceKey], 1));

        if ($settled === '') {
            $contradictionRows[$provinceKey][] = $row;
            continue;
        }

        $regionCode = $settled;
    }

    if ($row['locality'] === '') {
        $refused[] = $where . ': no locality';
        continue;
    }

    if (!preg_match('/^[0-9]{5}$/', $row['postcode'])) {
        $refused[] = $where . ': postcode not five digits: "' . $row['postcode'] . '"';
        continue;
    }

    if ($row['postcode'] === '00000') {
        $refused[] = $where . ': postcode 00000 is not a postcode';
        continue;
    }

    $provinceCode = BamSourceMapping::provinceCode($regionCode, $row['province']);
    $cityCode = BamSourceMapping::cityCode($regionCode, $row['province'], $row['locality']);

    $provinces[$provinceCode] = [
        'province_code' => $provinceCode,
        'region_code' => $regionCode,
        /* Every second-level unit lands on the ONE governed level. §10: no
           parallel prefecture table. The source does not distinguish the two,
           so nothing is asserted about which a given unit is. */
        'area_type' => 'province',
        'name_fr' => BamSourceMapping::displayName($row['province']),
        'name_ar' => '',
        'name_en' => BamSourceMapping::displayName($row['province']),
        'position' => 0,
    ];

    $cities[$cityCode] = [
        'city_code' => $cityCode,
        'region_code' => $regionCode,
        'province_code' => $provinceCode,
        'name_fr' => BamSourceMapping::displayName($row['locality']),
        'name_ar' => '',
        'name_en' => BamSourceMapping::displayName($row['locality']),
        /* Deliberately blank: the postcode relationship is expressed by the
           postcode file, which can say "several codes, one place". A column
           here could not. */
        'postal_code' => '',
        'position' => 0,
    ];

    if (isset($postcodes[$row['postcode']])
        && $postcodes[$row['postcode']]['city_code'] !== $cityCode) {
        /* Two localities sharing one postcode: keep the region, give up the
           city (§9, §12). Never choose the first row. */
        $existing = $postcodes[$row['postcode']];

        if ($existing['region_code'] !== $regionCode) {
            $refused[] = $where . ': postcode ' . $row['postcode']
                . ' spans more than one region — not even a region is safe';
            unset($postcodes[$row['postcode']]);
            continue;
        }

        $postcodes[$row['postcode']] = [
            'postcode' => $row['postcode'],
            'region_code' => $regionCode,
            'province_code' => '',
            'city_code' => '',
            'is_ambiguous' => '1',
        ];

        continue;
    }

    $postcodes[$row['postcode']] = [
        'postcode' => $row['postcode'],
        'region_code' => $regionCode,
        'province_code' => $provinceCode,
        'city_code' => $cityCode,
        'is_ambiguous' => '0',
    ];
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
    /* No alias file. The source supplies no alternate names, and inventing
       them is the transliteration ADR-235 forbids. */
    'aliases' => $write($out . '/aliases.csv', ['scope', 'target_code', 'alias'], []),
];

printf("\n══ TRANSFORM ══\n\n");
printf("  source        %s\n", basename($source));
printf("  sha256        %s\n", hash_file('sha256', $source));
printf("  mapping       %s\n", BamSourceMapping::SOURCE_ID);
printf("  source rows   %d\n", count($rows));
printf("\n  regions used  %d of the %d governed\n",
    count(array_unique(array_column($provinces, 'region_code'))),
    count(BamSourceMapping::targetRegions()));

foreach ($counts as $kind => $count) {
    printf("  %-13s %d\n", $kind, $count);
}

$ambiguous = count(array_filter($postcodes, static function ($p) {
    return $p['is_ambiguous'] === '1';
}));

$contradictionCount = 0;

foreach ($contradictionRows as $rowsOfProvince) {
    $contradictionCount += count($rowsOfProvince);
}

printf("\n  postcodes unambiguous %d\n", $counts['postcodes'] - $ambiguous);
printf("  postcodes ambiguous   %d  (region kept, city dropped)\n", $ambiguous);
printf("  REFUSED rows          %d\n", count($refused) + $contradictionCount);

foreach (array_slice($refused, 0, 20) as $reason) {
    echo '    ', $reason, "\n";
}

if (count($refused) > 20) {
    printf("    ... and %d more\n", count($refused) - 20);
}

/* ── THE CONTRADICTIONS, REPORTED SO AN OWNER CAN SETTLE THEM ──────────
   Repeating one sentence per row tells nobody anything. What an owner needs
   is the split: which region each row claims, how many claim it, and which
   rows are in the minority — because a source with 45 rows saying one thing
   and 1 saying another is usually a single typo, and fixing the SOURCE is
   cheaper and more honest than teaching the importer to outvote it. */
if ($contradictionRows !== []) {
    printf("\n  ── CONTRADICTED PROVINCES — every row refused, none guessed ──\n");

    foreach ($contradictionRows as $province => $rowsOfProvince) {
        $votes = [];

        foreach ($rowsOfProvince as $each) {
            $votes[BamSourceMapping::regionFor($each['region']) ?: '?'][] = $each;
        }

        uasort($votes, static function ($a, $b) {
            return count($b) <=> count($a);
        });

        printf("\n    %s — %d rows refused\n", $province, count($rowsOfProvince));

        foreach ($votes as $target => $voters) {
            printf("      %-6s %4d rows  (label \"%s\")\n",
                $target, count($voters), $voters[0]['region']);
        }

        foreach (array_slice($votes, 1, null, true) as $target => $voters) {
            foreach (array_slice($voters, 0, 5) as $each) {
                printf("        minority row %d: %s / postcode %s -> %s\n",
                    $each['line'], $each['locality'], $each['postcode'], $target);
            }
        }
    }

    printf("\n    Resolve at the SOURCE (or with an owner-approved override) and\n");
    printf("    re-run. This tool will not outvote the data it was given.\n");
}

/* ── REFERENTIAL SELF-CHECK ────────────────────────────────────────────
   The importer validates each file against the DATABASE, and the database has
   no provinces until the first file is applied — so cities and postcodes
   cannot be dry-run until then. That is the documented import order, not a
   gap, but it does leave the three files unchecked against EACH OTHER until
   the moment of no return. So they are checked here, before anything is
   written anywhere. */
$orphans = ['city_province' => [], 'city_region' => [], 'postcode_city' => [],
    'postcode_province' => [], 'postcode_region' => []];

$regionCodes = array_flip(BamSourceMapping::targetRegions());

foreach ($cities as $code => $city) {
    if (!isset($provinces[$city['province_code']])) {
        $orphans['city_province'][] = $code;
    } elseif ($provinces[$city['province_code']]['region_code'] !== $city['region_code']) {
        $orphans['city_region'][] = $code;
    }

    if (!isset($regionCodes[$city['region_code']])) {
        $orphans['city_region'][] = $code;
    }
}

foreach ($postcodes as $code => $mapping) {
    if ($mapping['city_code'] !== '' && !isset($cities[$mapping['city_code']])) {
        $orphans['postcode_city'][] = $code;
    }

    if ($mapping['province_code'] !== '' && !isset($provinces[$mapping['province_code']])) {
        $orphans['postcode_province'][] = $code;
    }

    if ($mapping['region_code'] !== '' && !isset($regionCodes[$mapping['region_code']])) {
        $orphans['postcode_region'][] = $code;
    }

    if ($mapping['is_ambiguous'] === '1' && $mapping['city_code'] !== '') {
        $orphans['postcode_city'][] = $code . ' (ambiguous yet names a city)';
    }
}

$orphanTotal = array_sum(array_map('count', $orphans));

printf("\n  ── referential self-check across the three generated files ──\n");

foreach ($orphans as $kind => $list) {
    printf("    %-20s %d\n", $kind, count($list));

    foreach (array_slice($list, 0, 3) as $each) {
        printf("      %s\n", $each);
    }
}

printf("\n  orphans %d — %s\n", $orphanTotal,
    $orphanTotal === 0 ? 'every chain closes' : 'THE FILES DO NOT AGREE');

printf("\n  Nothing was written to any database. Next step is the importer's\n");
printf("  DRY RUN, which also writes nothing:\n\n");
printf("    php cli/geography-import.php --kind=provinces --file=%s/provinces.csv\n\n", $out);

exit($orphanTotal === 0 ? 0 : 1);
