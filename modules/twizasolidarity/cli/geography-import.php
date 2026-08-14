<?php
/**
 * TWIZA Solidarity — import owner-supplied Moroccan reference geography.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CLI ONLY. DRY RUN BY DEFAULT. NOTHING IS WRITTEN WITHOUT `--apply`.   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * National reference data is not something an operator should be able to
 * change by mis-clicking a back-office screen (§23), and it is not something
 * this module invents (§5). So the only way in is a file an owner supplied,
 * checked in full before a single row is written.
 *
 *   php cli/geography-import.php --templates=/path/to/dir
 *   php cli/geography-import.php --kind=provinces --file=provinces.csv
 *   php cli/geography-import.php --kind=provinces --file=provinces.csv --apply
 *
 * Import them in this order — a city needs its province, a postcode needs its
 * city, an alias needs its target:
 *
 *   provinces → cities → postcodes → aliases
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Infrastructure\Geography\GeographyImporter;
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

$importer = new GeographyImporter();

/* ── Templates: the exact shape a file must have ─────────────────────────── */

if (isset($options['templates'])) {
    $directory = rtrim($options['templates'], '/');

    if (!is_dir($directory)) {
        exit("Not a directory: {$directory}\n");
    }

    foreach (GeographyImporter::kinds() as $kind) {
        $result = $importer->writeTemplate($kind, $directory . '/' . $kind . '.template.csv');
        printf("  %-10s %s  %s\n", $kind, $result['written'] ? 'written' : 'FAILED ', $result['path']);
    }

    exit(0);
}

/* ── Import ──────────────────────────────────────────────────────────────── */

$kind = $options['kind'] ?? '';
$file = $options['file'] ?? '';
$apply = isset($options['apply']);

if ($kind === '' || $file === '') {
    echo "Usage:\n";
    echo "  --templates=DIR                     write the canonical CSV templates\n";
    echo "  --kind=KIND --file=PATH [--apply]   validate, then optionally import\n\n";
    echo '  KIND is one of: ' . implode(', ', GeographyImporter::kinds()) . "\n";
    exit(1);
}

$before = (new GeoReferenceRepository())->counts();
$result = $importer->import($kind, $file, !$apply);

printf("\n  kind      %s\n", $result['kind']);
printf("  file      %s\n", $file);
printf("  mode      %s\n", $result['dry_run'] ? 'DRY RUN (nothing written)' : 'APPLY');
printf("  rows      %d\n", $result['rows']);

if ($result['errors'] !== []) {
    printf("\n  REFUSED — %d problem(s), NOTHING was written:\n\n", count($result['errors']));

    foreach (array_slice($result['errors'], 0, 40) as $error) {
        echo '    ' . $error . "\n";
    }

    if (count($result['errors']) > 40) {
        printf("    ... and %d more\n", count($result['errors']) - 40);
    }

    echo "\n";
    exit(2);
}

printf("  applied   %d\n", $result['applied']);
printf("  skipped   %d (already present)\n", $result['skipped']);

$after = (new GeoReferenceRepository())->counts();

echo "\n  reference counts\n";

foreach ($after as $label => $count) {
    printf("    %-10s %d -> %d\n", $label, $before[$label], $count);
}

echo($result['dry_run']
    ? "\n  Validation passed. Re-run with --apply to write.\n\n"
    : "\n  Import complete.\n\n");
