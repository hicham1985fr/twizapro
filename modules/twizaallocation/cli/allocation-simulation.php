<?php
/**
 * TWIZA Solidarity — P17-C allocation simulation runner.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CLI ONLY. EXPERIMENTAL. NOT AN ALLOCATOR.                             │
 * │                                                                        │
 * │  This runs synthetic demand through experimental policies and prints    │
 * │  distributions. It touches no table, creates no order, and can select   │
 * │  no real cooperative for any real customer.                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Usage:
 *   php modules/twizaallocation/cli/allocation-simulation.php
 *   php modules/twizaallocation/cli/allocation-simulation.php --sellers=25 --demands=2000 --seed=42
 *
 * @license Proprietary
 */

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit('The allocation simulator is available from the command line only.');
}

$root = dirname(__DIR__, 3);

if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', $root . '/adminstationa');
}

require $root . '/config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizaallocation/twizaallocation.php';

use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Allocation\Simulation\PolicyComparison;
use Twiza\Allocation\Simulation\Policy\DeficitRoundRobinPolicy;
use Twiza\Allocation\Simulation\Policy\LeastServedPolicy;
use Twiza\Allocation\Simulation\Policy\LexicographicSolidarityPolicy;
use Twiza\Allocation\Simulation\Policy\NaiveBestPerformancePolicy;
use Twiza\Allocation\Simulation\Policy\ValueDeficitPolicy;
use Twiza\Allocation\Simulation\ScenarioCatalogue;
use Twiza\Allocation\Simulation\SimulationGuard;

$opts = getopt('', ['sellers::', 'demands::', 'seed::', 'regions::', 'explain::', 'scarce::']);
$nSellers = (int) ($opts['sellers'] ?? 10);
$nDemands = (int) ($opts['demands'] ?? 500);
$seed = (int) ($opts['seed'] ?? 20260813);
$nRegions = (int) ($opts['regions'] ?? 3);
$explain = isset($opts['explain']);

/* SUPPLY REGIME. Ample by default so a policy has room to differ; scarce on
   demand, because saturation is scenario Q and it makes every policy converge
   on the same distribution — a real finding, but one that hides the others. */
$scarce = isset($opts['scarce']);
$supply = $scarce ? 1 : 12;

echo str_repeat('═', 78), "\n";
echo '  ', SimulationGuard::BANNER, "\n";
echo str_repeat('═', 78), "\n\n";

/* ── Build a world with uneven regions, capacities, reliability and value. ── */
$regions = [];

for ($i = 0; $i < $nRegions; ++$i) {
    $regions[] = 'REGION-' . chr(65 + $i);
}

$state = new \Twiza\Allocation\Simulation\Domain\SimulationState(
    new \Twiza\Allocation\Simulation\Domain\SimulationClock(0)
);
$state->addProduct(ScenarioCatalogue::PRODUCT, true);

for ($i = 1; $i <= $nSellers; ++$i) {
    $id = sprintf('SIM-SELLER-%02d', $i);
    $region = $regions[($i - 1) % count($regions)];

    /* A newcomer joins a third of the way in — scenario O. */
    $joinedAt = ($i === $nSellers) ? intdiv($nDemands, 3) * 6 * 3600 : 0;
    $seller = ScenarioCatalogue::approvedSeller($id, $region, $joinedAt);

    /* Reliability varies deterministically, and is NOT a rating — scenario H. */
    $seller->completionRatio = round(0.60 + (($i * 7) % 40) / 100, 2);
    $seller->onTimeRatio = round(0.55 + (($i * 11) % 45) / 100, 2);
    $seller->cancellationRatio = round((($i * 3) % 20) / 100, 2);
    $seller->failedFulfilmentRatio = round((($i * 5) % 15) / 100, 2);

    /* A dominant incumbent starts with history — scenario P/E. */
    if ($i === 1) {
        $seller->allocatedCount = 40;
        $seller->allocatedValue = 40 * 250.0;

        for ($k = 0; $k < 40; ++$k) {
            $seller->allocationLog[] = ['at' => -($k * 3600), 'value' => 250.0];
        }
    }

    $state->addSeller($seller);

    /* Half stock-backed, half made-to-order — scenario K/J/Q. */
    if ($i % 2 === 0) {
        $offer = ScenarioCatalogue::approvedOffer($id, SupplyMode::MADE_TO_ORDER, 0, (20 + ($i * 3)) * $supply);
    } else {
        $offer = ScenarioCatalogue::approvedOffer($id, SupplyMode::CONSIGNMENT, (30 + ($i * 4)) * $supply, 0);
    }

    $offer->leadTimeDaysMin = 1 + ($i % 4);
    $offer->leadTimeDaysMax = 3 + ($i % 7);
    $state->addOffer($offer);
}

/* Uneven demand value — so opportunity fairness and value fairness diverge. */
$demands = ScenarioCatalogue::demandStream(
    $nDemands, $seed, $regions, [80.0, 150.0, 400.0, 4000.0]
);

$policies = [
    new LeastServedPolicy(),
    new ValueDeficitPolicy(null, true),
    new DeficitRoundRobinPolicy(100.0),
    new LexicographicSolidarityPolicy(),
    new NaiveBestPerformancePolicy(),
];

$report = PolicyComparison::run('P17C-CLI', $state, $demands, $policies);

printf("  sellers=%d  demands=%d  seed=%d  regions=%d  supply=%s\n\n", $nSellers, $nDemands, $seed, $nRegions,
    $scarce ? 'SCARCE (saturation)' : 'ample');
printf("  %-30s %5s %5s %6s %7s %7s %8s %7s %6s %5s\n",
    'policy', 'elig!', 'cap!', 'zero%', 'JainOpp', 'JainVal', 'largest%', 'local%', 'maxRun', 'unsvd');
echo '  ', str_repeat('-', 100), "\n";

foreach ($report['results'] as $id => $r) {
    $m = $r['metrics'];
    printf("  %-30s %5d %5d %6.1f %7.4f %7.4f %8.1f %7.1f %6d %5d\n",
        $id, $r['eligibility_violations'], $r['capacity_violations'],
        $m['zero_opportunity_pct'], $m['jain_opportunity'], $m['jain_value'],
        $m['largest_share_count'], $m['local_allocation_ratio'],
        $m['max_consecutive_to_one_seller'], $m['unservable']);
}

echo "\n  parameters (EXPERIMENTAL — none owner-approved):\n";

foreach ($report['results'] as $id => $r) {
    printf("    %-30s %s\n", $id, json_encode($r['parameters']));
}

if ($explain) {
    echo "\n  first five decisions, lexicographic policy:\n";
    $d = $report['results']['D_lexicographic']['decisions'];

    foreach (array_slice($d, 0, 5) as $decision) {
        echo '    ', $decision->explain(), "\n";
    }
}

echo "\n  ", SimulationGuard::BANNER, "\n";
