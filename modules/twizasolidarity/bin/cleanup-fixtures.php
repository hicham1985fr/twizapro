<?php
/**
 * TWIZA Solidarity — fixture cleanup command.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CLI ONLY. This file is not reachable from the web: it refuses to run   │
 * │  under any SAPI other than `cli`, and nothing in the Back Office links  │
 * │  to it.                                                                │
 * │                                                                        │
 * │  It cannot delete a real cooperative. Every removal goes through        │
 * │  FixtureCleaner, which refuses any code that does not carry the         │
 * │  `TEST-` fixture marker, and refuses even a marked record unless it is  │
 * │  archived, inactive, unlinked and unreferenced.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Usage:
 *   php modules/twizasolidarity/bin/cleanup-fixtures.php --list
 *   php modules/twizasolidarity/bin/cleanup-fixtures.php --cooperative=TEST-COOP-01
 *   php modules/twizasolidarity/bin/cleanup-fixtures.php --province=<id>
 *   php modules/twizasolidarity/bin/cleanup-fixtures.php --city=<id>
 *   php modules/twizasolidarity/bin/cleanup-fixtures.php --location=<id>
 *   php modules/twizasolidarity/bin/cleanup-fixtures.php --sales-point=TEST-SP-01
 *   php modules/twizasolidarity/bin/cleanup-fixtures.php --offer=TEST-OFFER-01
 *   php modules/twizasolidarity/bin/cleanup-fixtures.php --batch=TEST-BATCH-01
 *
 * Add --dry-run to report what would happen without changing anything.
 *
 * @license Proprietary
 */

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit('This command is available from the command line only.');
}

$root = dirname(__DIR__, 3);

if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', $root . '/adminstationa');
}

require_once $root . '/config/config.inc.php';
require_once $root . '/app/AppKernel.php';

global $kernel;
$kernel = new AppKernel('prod', false);
$kernel->boot();

/* Loading the module registers its PSR-4 autoloader. */
$module = Module::getInstanceByName('twizasolidarity');

if (!$module) {
    fwrite(STDERR, "The twizasolidarity module could not be loaded.\n");
    exit(2);
}

use Twiza\Solidarity\Domain\Geography\DeletionOutcome;
use Twiza\Solidarity\Infrastructure\Installation\RegionSeeder;
use Twiza\Solidarity\Infrastructure\Maintenance\FixtureCleaner;
use Twiza\Solidarity\Infrastructure\Persistence\GeographyRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SalesPointRepository;

$options = getopt('', ['list', 'cooperative::', 'province::', 'city::', 'region::', 'sales-point::', 'location::', 'offer::', 'batch::', 'dry-run']);
$dryRun = array_key_exists('dry-run', $options);

$cleaner = new FixtureCleaner();
$geography = new GeographyRepository();
$salesPoints = new SalesPointRepository();

/** Render an outcome as a single readable line. */
$report = static function (string $what, DeletionOutcome $outcome): int {
    switch ($outcome->status()) {
        case DeletionOutcome::DELETED:
            echo "  DELETED         $what\n";

            return 0;
        case DeletionOutcome::BLOCKED_IN_USE:
            $parts = [];
            foreach ($outcome->blockingDependencies() as $label => $count) {
                $parts[] = "$label=$count";
            }
            echo "  BLOCKED         $what — still referenced by " . implode(', ', $parts) . "\n";

            return 1;
        case DeletionOutcome::NOT_FOUND:
            echo "  NOT FOUND       $what\n";

            return 1;
        case DeletionOutcome::PROTECTED_SEED:
            echo "  PROTECTED       $what — seeded reference data (" . $outcome->detail() . ")\n";

            return 1;
        default:
            echo "  FAILED          $what — " . $outcome->detail() . "\n";

            return 1;
    }
};

echo "TWIZA Solidarity — fixture cleanup" . ($dryRun ? "  [DRY RUN]" : '') . "\n";
echo str_repeat('=', 60) . "\n";

/* ── --list ───────────────────────────────────────────────────────────── */

if (array_key_exists('list', $options)) {
    $fixtures = $cleaner->listCooperativeFixtures();
    echo "Cooperative fixtures (code starting with " . FixtureCleaner::FIXTURE_PREFIX . "):\n";

    if ($fixtures === []) {
        echo "  none\n";
    }

    foreach ($fixtures as $row) {
        printf(
            "  %-16s status=%-10s active=%s\n",
            $row['code'],
            $row['status'],
            $row['active']
        );
    }

    $idLang = (int) Configuration::get('PS_LANG_DEFAULT');

    foreach ([
        'province' => $geography->listProvinces($idLang),
        'city' => $geography->listCities($idLang),
    ] as $kind => $rows) {
        echo ucfirst($kind) . " fixtures:\n";
        $found = false;

        foreach ($rows as $row) {
            $code = (string) ($row['code'] ?? '');

            if (!FixtureCleaner::isFixtureCode($code)) {
                continue;
            }

            $found = true;
            $id = (int) ($row['id_ts_geo_province'] ?? $row['id_ts_geo_city'] ?? 0);
            $usage = $kind === 'province' ? $geography->provinceUsage($id) : $geography->cityUsage($id);
            printf(
                "  %-16s id=%-4d active=%s  usage=%s\n",
                $code,
                $id,
                $row['active'],
                GeographyRepository::isUsed($usage) ? json_encode($usage) : 'none'
            );
        }

        if (!$found) {
            echo "  none\n";
        }
    }

    $batchFixtures = $cleaner->listBatchFixtures();
    echo "Stock batch fixtures:\n";
    if ($batchFixtures === []) { echo "  none\n"; }
    foreach ($batchFixtures as $row) {
        printf("  %-18s id=%-4d offer=%-4d status=%s\n", $row['code'],
            (int) $row['id_ts_stock_batch'], (int) $row['id_ts_cooperative_product_offer'], $row['status']);
    }

    $offerFixtures = $cleaner->listOfferFixtures();
    echo "Offer fixtures:\n";
    if ($offerFixtures === []) { echo "  none\n"; }
    foreach ($offerFixtures as $row) {
        printf(
            "  %-18s id=%-4d coop=%-4d product=%-6d combination=%-6d status=%-10s active=%s\n",
            $row['code'], (int) $row['id_ts_cooperative_product_offer'],
            (int) $row['id_ts_cooperative'], (int) $row['id_product'],
            (int) $row['id_product_attribute'], $row['status'], $row['active']
        );
    }

    $spFixtures = $cleaner->listSalesPointFixtures();
    echo "Sales point fixtures:\n";
    if ($spFixtures["sales_points"] === []) { echo "  none\n"; }
    foreach ($spFixtures["sales_points"] as $row) {
        printf("  %-16s id=%-4d status=%-12s active=%s usage=%s\n", $row["code"], (int) $row["id_ts_sales_point"], $row["status"], $row["active"], json_encode($salesPoints->salesPointUsage((int) $row["id_ts_sales_point"])));
    }
    echo "Storage location fixtures:\n";
    if ($spFixtures["locations"] === []) { echo "  none\n"; }
    foreach ($spFixtures["locations"] as $row) {
        printf("  %-16s id=%-4d point=%-4d type=%-12s active=%s\n", $row["code"], (int) $row["id_ts_storage_location"], (int) $row["id_ts_sales_point"], $row["location_type"], $row["active"]);
    }

    exit(0);
}

/* ── removals ─────────────────────────────────────────────────────────── */

$exit = 0;

if (!empty($options['cooperative'])) {
    $code = (string) $options['cooperative'];

    if ($dryRun) {
        echo "  would attempt     cooperative $code\n";
    } else {
        $exit |= $report("cooperative $code", $cleaner->removeCooperativeFixture($code));
        foreach ($cleaner->getLog() as $line) {
            echo "                    · $line\n";
        }
    }
}

if (!empty($options['province'])) {
    $id = (int) $options['province'];

    if ($dryRun) {
        $usage = $geography->provinceUsage($id);
        echo "  would attempt     province #$id, usage=" . json_encode($usage) . "\n";
    } else {
        $exit |= $report("province #$id", $geography->deleteProvince($id));
    }
}

if (!empty($options['city'])) {
    $id = (int) $options['city'];

    if ($dryRun) {
        $usage = $geography->cityUsage($id);
        echo "  would attempt     city #$id, usage=" . json_encode($usage) . "\n";
    } else {
        $exit |= $report("city #$id", $geography->deleteCity($id));
    }
}

if (!empty($options['region'])) {
    $id = (int) $options['region'];

    if ($dryRun) {
        echo "  would attempt     region #$id\n";
    } else {
        $exit |= $report("region #$id", $geography->deleteRegion($id, RegionSeeder::protectedCodes()));
    }
}

if (!empty($options['location'])) {
    $id = (int) $options['location'];

    if ($dryRun) {
        echo "  would attempt     storage location #$id\n";
    } else {
        $exit |= $report("storage location #$id", $salesPoints->deleteLocation($id));
    }
}

if (!empty($options['sales-point'])) {
    $code = (string) $options['sales-point'];

    if ($dryRun) {
        echo "  would attempt     sales point $code\n";
    } else {
        $exit |= $report("sales point $code", $cleaner->removeSalesPointFixture($code));
        foreach ($cleaner->getLog() as $line) {
            echo "                    · $line\n";
        }
    }
}

if (!empty($options['offer'])) {
    $code = (string) $options['offer'];

    if ($dryRun) {
        echo "  would attempt     offer $code\n";
    } else {
        $exit |= $report("offer $code", $cleaner->removeOfferFixture($code));
        foreach ($cleaner->getLog() as $line) {
            echo "                    · $line\n";
        }
    }
}

if (!empty($options['batch'])) {
    $code = (string) $options['batch'];

    if ($dryRun) {
        echo "  would attempt     batch $code (with its ledger movements)\n";
    } else {
        $exit |= $report("batch $code", $cleaner->removeBatchFixture($code));
        foreach ($cleaner->getLog() as $line) {
            echo "                    · $line\n";
        }
    }
}

$actions = ['cooperative', 'province', 'city', 'region', 'sales-point', 'location', 'offer', 'batch'];
$requested = false;
foreach ($actions as $action) {
    if (isset($options[$action])) {
        $requested = true;
        break;
    }
}

if (!$requested) {
    echo "Nothing to do. Use --list to see fixtures, or one of: "
        . implode(', ', array_map(static function ($a) { return '--' . $a; }, $actions)) . "\n";
}

exit($exit === 0 ? 0 : 1);
