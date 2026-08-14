<?php
/**
 * TWIZA Solidarity — the approved composite import, as one transaction.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ALL FOUR KINDS OR NONE. A HALF-IMPORTED HIERARCHY IS WORSE THAN NO    │
 * │  HIERARCHY: THE RESOLVER WOULD ANSWER CONFIDENTLY FOR PART OF THE      │
 * │  COUNTRY AND SILENTLY FOR THE REST.                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `GeographyImporter` validates each file in full before writing it, but it
 * validates against the DATABASE — so cities can only be checked once
 * provinces exist. That is correct, and it means the four kinds are only
 * safe together. This driver supplies the transaction the importer does not
 * own, revalidates the whole hierarchy while it is still reversible, and
 * commits only if everything holds.
 *
 * Nothing here decides anything about geography. Every rule belongs to the
 * importer, the mapping, the crosswalk and the policy; this file sequences
 * them and can undo them.
 *
 *   php cli/geography-import-composite.php --dir=/some/dir            # dry run
 *   php cli/geography-import-composite.php --dir=/some/dir --apply
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Geography\GeographyImporter;
use Twiza\Solidarity\Infrastructure\Persistence\GeographyRepository;
use Twiza\Solidarity\Infrastructure\Persistence\GeoReferenceRepository;

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit("This tool is CLI only.\n");
}

$root = dirname(__DIR__, 3);

if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', $root . '/adminstationa');
}

require $root . '/config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizasolidarity/twizasolidarity.php';

$options = [];

foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $argument, $match)) {
        $options[$match[1]] = $match[2] ?? '1';
    }
}

$dir = rtrim($options['dir'] ?? '', '/');
$apply = isset($options['apply']);

if ($dir === '' || !is_dir($dir)) {
    exit("Usage:\n  --dir=DIR [--apply]\n\n  DIR must contain provinces.csv, cities.csv,\n"
        . "  postcodes.csv and aliases.csv as produced by geography-transform-composite.php\n");
}

/* The order is the dependency order, and it is not configurable. */
$sequence = [
    GeographyImporter::KIND_PROVINCES,
    GeographyImporter::KIND_CITIES,
    GeographyImporter::KIND_POSTCODES,
    GeographyImporter::KIND_ALIASES,
];

foreach ($sequence as $kind) {
    if (!is_file($dir . '/' . $kind . '.csv')) {
        exit("Missing " . $kind . ".csv in " . $dir . "\n");
    }
}

$db = Db::getInstance();
$importer = new GeographyImporter($db);
$reference = new GeoReferenceRepository($db);

GeoReferenceRepository::forgetCache();
$before = $reference->counts();

printf("\n══ COMPOSITE IMPORT ══\n\n");
printf("  directory %s\n", $dir);
printf("  mode      %s\n\n", $apply ? 'APPLY (transactional)' : 'DRY RUN (nothing written)');
printf("  before    %s\n\n", json_encode($before));

foreach ($sequence as $kind) {
    printf("  %-10s sha256 %s\n", $kind . '.csv', hash_file('sha256', $dir . '/' . $kind . '.csv'));
}

echo "\n";

if (!$apply) {
    /* A dry run cannot validate cities against provinces that do not exist
       yet, so it validates what it honestly can and says so. */
    foreach ($sequence as $kind) {
        $result = $importer->import($kind, $dir . '/' . $kind . '.csv', true);
        printf("  %-10s rows %-6d errors %d\n", $kind, $result['rows'], count($result['errors']));

        foreach (array_slice($result['errors'], 0, 3) as $error) {
            echo '      ', $error, "\n";
        }

        if (count($result['errors']) > 3) {
            printf("      ... and %d more\n", count($result['errors']) - 3);
        }
    }

    echo "\n  Dry run only. Cities and postcodes cannot validate until provinces\n";
    echo "  exist; the transform's referential self-check covers that gap.\n\n";
    exit(0);
}

/* ═══════════════════════════ apply ═══════════════════════════ */

$db->execute('START TRANSACTION');

$applied = [];
$failure = '';

try {
    foreach ($sequence as $kind) {
        GeoReferenceRepository::forgetCache();
        $result = $importer->import($kind, $dir . '/' . $kind . '.csv', false);

        if ($result['errors'] !== []) {
            $failure = $kind . ': ' . implode(' | ', array_slice($result['errors'], 0, 5));
            break;
        }

        $applied[$kind] = ['applied' => $result['applied'], 'skipped' => $result['skipped'],
            'rows' => $result['rows']];
        printf("  %-10s rows %-6d applied %-6d skipped %d\n",
            $kind, $result['rows'], $result['applied'], $result['skipped']);
    }
} catch (\Throwable $e) {
    $failure = 'exception: ' . $e->getMessage();
}

/* ── Revalidate the whole hierarchy WHILE IT IS STILL REVERSIBLE ── */

if ($failure === '') {
    GeoReferenceRepository::forgetCache();
    $p = _DB_PREFIX_;

    $checks = [
        'regions must still be 12' =>
            (int) $db->getValue("SELECT COUNT(*) FROM `{$p}ts_geo_region`") === 12,
        'no province without a region' =>
            (int) $db->getValue("SELECT COUNT(*) FROM `{$p}ts_geo_province` p
                LEFT JOIN `{$p}ts_geo_region` r ON r.`id_ts_geo_region` = p.`id_ts_geo_region`
                WHERE r.`id_ts_geo_region` IS NULL") === 0,
        'no city without a province' =>
            (int) $db->getValue("SELECT COUNT(*) FROM `{$p}ts_geo_city` c
                LEFT JOIN `{$p}ts_geo_province` p ON p.`id_ts_geo_province` = c.`id_ts_geo_province`
                WHERE c.`id_ts_geo_province` IS NOT NULL AND p.`id_ts_geo_province` IS NULL") === 0,
        'no city whose province is in another region' =>
            (int) $db->getValue("SELECT COUNT(*) FROM `{$p}ts_geo_city` c
                INNER JOIN `{$p}ts_geo_province` p ON p.`id_ts_geo_province` = c.`id_ts_geo_province`
                WHERE p.`id_ts_geo_region` <> c.`id_ts_geo_region`") === 0,
        'no postcode with a missing city' =>
            (int) $db->getValue("SELECT COUNT(*) FROM `{$p}ts_geo_postcode` m
                LEFT JOIN `{$p}ts_geo_city` c ON c.`id_ts_geo_city` = m.`id_ts_geo_city`
                WHERE m.`id_ts_geo_city` IS NOT NULL AND c.`id_ts_geo_city` IS NULL") === 0,
        'no postcode 00000' =>
            (int) $db->getValue("SELECT COUNT(*) FROM `{$p}ts_geo_postcode`
                WHERE `postcode` = '00000'") === 0,
        'no ambiguous mapping naming a city' =>
            (int) $db->getValue("SELECT COUNT(*) FROM `{$p}ts_geo_postcode`
                WHERE `is_ambiguous` = 1 AND `id_ts_geo_city` IS NOT NULL") === 0,
        'no duplicate province code' =>
            (int) $db->getValue("SELECT COUNT(*) FROM (SELECT `code` FROM `{$p}ts_geo_province`
                GROUP BY `code` HAVING COUNT(*) > 1) x") === 0,
        'no duplicate city code' =>
            (int) $db->getValue("SELECT COUNT(*) FROM (SELECT `code` FROM `{$p}ts_geo_city`
                GROUP BY `code` HAVING COUNT(*) > 1) x") === 0,
    ];

    echo "\n  ── validation, still inside the transaction ──\n";

    foreach ($checks as $label => $ok) {
        printf("    %s  %s\n", $ok ? 'PASS' : 'FAIL', $label);

        if (!$ok) {
            $failure = 'post-import validation failed: ' . $label;
        }
    }
}

if ($failure !== '') {
    $db->execute('ROLLBACK');
    GeoReferenceRepository::forgetCache();

    printf("\n  ROLLED BACK — %s\n", $failure);
    printf("  after     %s\n\n", json_encode((new GeoReferenceRepository($db))->counts()));

    exit(3);
}

$db->execute('COMMIT');
GeoReferenceRepository::forgetCache();

$after = (new GeoReferenceRepository($db))->counts();

printf("\n  COMMITTED\n");
printf("  after     %s\n", json_encode($after));

foreach ($after as $label => $count) {
    printf("    %-11s %d -> %d\n", $label, $before[$label], $count);
}

echo "\n";
