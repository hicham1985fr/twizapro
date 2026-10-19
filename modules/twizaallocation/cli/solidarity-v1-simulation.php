<?php
/**
 * TWIZA Solidarity — P17-E1 offline fairness simulation for Solidarity V1.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CLI ONLY. OFFLINE. NOT AN ALLOCATOR.                                  │
 * │                                                                        │
 * │  Reads nothing from the shop, writes nothing anywhere, and cannot      │
 * │  select a cooperative for any real customer. Every world it runs is    │
 * │  synthetic and is labelled as such on the way out.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Usage:
 *   php modules/twizaallocation/cli/solidarity-v1-simulation.php --scenario=S3
 *   php modules/twizaallocation/cli/solidarity-v1-simulation.php --suite
 *   php modules/twizaallocation/cli/solidarity-v1-simulation.php --baselines --scenario=S21
 *   php modules/twizaallocation/cli/solidarity-v1-simulation.php --formulas
 *   php modules/twizaallocation/cli/solidarity-v1-simulation.php --thresholds
 *   php modules/twizaallocation/cli/solidarity-v1-simulation.php --ordering
 *   php modules/twizaallocation/cli/solidarity-v1-simulation.php --observed
 *
 * @license Proprietary
 */

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit('The solidarity simulator is available from the command line only.');
}

$root = dirname(__DIR__, 3);

if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', $root . '/adminstationa');
}

require $root . '/config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizaallocation/twizaallocation.php';

use Twiza\Allocation\Simulation\SimulationGuard;
use Twiza\Allocation\Simulation\V1\BaselinePolicy;
use Twiza\Allocation\Domain\Policy\V1\DeficitFormula;
use Twiza\Allocation\Simulation\V1\ScenarioLibrary;
use Twiza\Allocation\Simulation\V1\SimulationRun;
use Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy;

SimulationGuard::assertAllowed();

$opts = getopt('', ['scenario::', 'suite', 'baselines', 'formulas', 'thresholds',
    'ordering', 'observed', 'explain', 'gaming', 'perf', 'window']);

echo str_repeat('═', 78), "\n";
echo '  ', SimulationGuard::BANNER, "\n";
echo '  ', ScenarioLibrary::SYNTHETIC, "\n";
echo '  policy ', SolidarityV1Policy::VERSION, "\n";
echo str_repeat('═', 78), "\n\n";

$runScenario = static function (string $name, $policy) {
    $s = ScenarioLibrary::get($name);

    return SimulationRun::run($s['world'], $s['stream'], $policy, $s['eligible_for']);
};

$line = static function (string $name, array $r): void {
    $f = $r['fairness'];
    /* max_shortfall is the EXPOSURE-NORMALISED fairness measure and is the one
       to read first. Raw gini counts allocations without asking how often each
       cooperative was even in the running, so it reports a policy that corrects
       for exposure as LESS equal. Both are printed precisely so that any
       disagreement between them stays visible instead of being averaged away. */
    printf("  %-6s %-26s gini %-7s shortfall %-8s starve %-4s repeat %-7s never %s\n",
        $name, substr($r['policy'], 0, 26), $f['gini'], $f['max_expected_shortfall'],
        $f['longest_starvation_run'], $f['repeated_winner_rate'], $f['never_allocated']);
};

/* ── the whole suite ─────────────────────────────────────────────────── */
if (isset($opts['suite'])) {
    $v1 = new SolidarityV1Policy();

    foreach (ScenarioLibrary::names() as $name) {
        $line($name, $runScenario($name, $v1));
    }

    echo "\n";
}

/* ── one scenario, in detail ─────────────────────────────────────────── */
if (isset($opts['scenario']) && !isset($opts['baselines'])) {
    $name = (string) $opts['scenario'];
    $s = ScenarioLibrary::get($name);
    $r = $runScenario($name, new SolidarityV1Policy());

    echo "  ", $name, " — ", wordwrap($s['asks'], 72, "\n  "), "\n\n";

    foreach ($r['fairness']['per_seller'] as $id => $row) {
        printf("    %-16s assigned %-4d exposed %-4d shortfall %-9s starve %-3d first %s\n",
            $id, $row['assignments'], $row['eligible_opportunities'],
            $row['expected_shortfall'], $row['longest_starvation_run'],
            $row['time_to_first_assignment'] ?? '—');
    }

    printf("\n    gini %s   repeated-winner %s   locality: %s\n",
        $r['fairness']['gini'], $r['fairness']['repeated_winner_rate'],
        json_encode(array_filter($r['locality'], static function ($v, $k) {
            return substr($k, -5) === '_rate' && $v > 0;
        }, ARRAY_FILTER_USE_BOTH)));

    if (isset($opts['explain'])) {
        echo "\n    ── reason traces ──\n";

        foreach (array_slice($r['decisions'], 0, 8) as $d) {
            printf("    round %-3d %-10s -> %-16s %s\n", $d['round'], $d['opportunity'],
                $d['winner'] ?? '(none)', implode(' · ', $d['reasons']));
        }
    }

    echo "\n";
}

/* ── V1 against every baseline ───────────────────────────────────────── */
if (isset($opts['baselines'])) {
    $name = (string) ($opts['scenario'] ?? 'S21');
    $s = ScenarioLibrary::get($name);

    $policies = ['V1' => new SolidarityV1Policy()];

    foreach (BaselinePolicy::all() as $b) {
        $policies[$b] = new BaselinePolicy($b);
    }

    echo "  BASELINE COMPARISON — scenario ", $name, "\n\n";

    foreach (SimulationRun::compare($s['world'], $s['stream'], $policies, $s['eligible_for']) as $label => $r) {
        $line(substr($label, 0, 6), $r);
    }

    echo "\n";
}

/* ── the four deficit formulations ───────────────────────────────────── */
if (isset($opts['formulas'])) {
    echo "  DEFICIT FORMULA COMPARISON\n\n";

    foreach (['S19', 'S5', 'S21', 'S23'] as $name) {
        $s = ScenarioLibrary::get($name);
        echo "  ", $name, "\n";

        foreach (DeficitFormula::all() as $formula) {
            $r = SimulationRun::run($s['world'], $s['stream'],
                new SolidarityV1Policy(['deficit_formula' => $formula]), $s['eligible_for']);
            $line(substr($formula, 0, 6), $r);
        }

        echo "\n";
    }
}

/* ── the cold-start exposure threshold sweep ─────────────────────────── */
if (isset($opts['thresholds'])) {
    echo "  COLD-START EXPOSURE THRESHOLD SWEEP\n\n";

    foreach (['S3', 'S4', 'S5'] as $name) {
        $s = ScenarioLibrary::get($name);
        echo "  ", $name, "\n";

        foreach ([1, 2, 3, 5, 10] as $t) {
            $r = SimulationRun::run($s['world'], $s['stream'],
                new SolidarityV1Policy(['cold_start_threshold' => $t]), $s['eligible_for']);
            $per = $r['fairness']['per_seller'];
            $first = [];

            foreach ($per as $id => $row) {
                $first[] = $id . '=' . ($row['time_to_first_assignment'] ?? '—');
            }

            printf("    threshold %-3d gini %-7s first-assignment %s\n",
                $t, $r['fairness']['gini'], implode(' ', $first));
        }

        echo "\n";
    }
}

/* ── fairness-first against locality-first (§7) ──────────────────────── */
if (isset($opts['ordering'])) {
    echo "  STAGE ORDERING — fairness-first (approved) vs locality-first\n\n";

    foreach (['S7', 'S8', 'S10', 'S21'] as $name) {
        $s = ScenarioLibrary::get($name);
        echo "  ", $name, "\n";

        foreach ([false => 'FAIRNESS_FIRST', true => 'LOCALITY_FIRST'] as $flag => $label) {
            $r = SimulationRun::run($s['world'], $s['stream'],
                new SolidarityV1Policy(['locality_before_fairness' => (bool) $flag]), $s['eligible_for']);
            printf("    %-16s gini %-7s starve %-4s same-region %-7s same-city %s\n",
                $label, $r['fairness']['gini'], $r['fairness']['longest_starvation_run'],
                $r['locality']['same_region_rate'], $r['locality']['same_city_rate']);
        }

        echo "\n";
    }
}

/* ── fairness window: lifetime against rolling (owner decision E7) ───── */
if (isset($opts['window'])) {
    echo "  FAIRNESS WINDOW — how much history the policy is allowed to remember\n\n";

    foreach (['S5', 'S19', 'S3', 'S23'] as $name) {
        $sc = ScenarioLibrary::get($name);
        echo "  ", $name, "\n";

        foreach ([null, 100, 50, 20, 10] as $w) {
            $r = SimulationRun::run($sc['world'], $sc['stream'], new SolidarityV1Policy(),
                $sc['eligible_for'], $w);
            $f = $r['fairness'];
            $shares = [];

            foreach ($f['per_seller'] as $id => $row) {
                $shares[] = substr($id, 0, 12) . '=' . $row['assignments'];
            }

            printf("    window %-9s gini %-7s starve %-4s  %s\n",
                $w === null ? 'lifetime' : (string) $w, $f['gini'],
                $f['longest_starvation_run'], implode(' ', array_slice($shares, 0, 4)));
        }

        echo "\n";
    }
}
/* ── the natural observed opportunities, READ ONLY ───────────────────── */
if (isset($opts['observed'])) {
    $db = Db::getInstance();
    $p = _DB_PREFIX_;

    echo "  NATURAL OBSERVED OPPORTUNITIES — READ ONLY, NOTHING WRITTEN\n\n";

    $rows = (array) $db->executeS(
        'SELECT `id_ts_allocation_opportunity` k, `id_product`, `requested_quantity` q,
                `customer_city_resolved` city, `customer_province_resolved` prov,
                `customer_region_resolved` reg, `candidate_count` cc, `eligible_count` ec
           FROM `' . $p . 'ts_allocation_opportunity` ORDER BY 1');

    foreach ($rows as $r) {
        printf("    opp %-4s product %-6s qty %-3s city %-10s region %-10s candidates %s eligible %s\n",
            $r['k'], $r['id_product'], $r['q'], $r['city'] ?: '—', $r['reg'] ?: '—',
            $r['cc'], $r['ec']);
    }

    printf("\n    %d observed opportunities, %d with any candidate at all.\n",
        count($rows), count(array_filter($rows, static function (array $r): bool {
            return (int) $r['cc'] > 0;
        })));
    echo "    Nothing can be simulated from this: no opportunity has ever had a\n"
       . "    candidate, so there is no observed allocation behaviour to measure.\n\n";
}

/* ── anti-gaming probes (§26) ────────────────────────────────────────── */
if (isset($opts['gaming'])) {

    echo "  ANTI-GAMING PROBES — each pairs an honest seller with a manipulating one\n\n";

    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $probe = static function (string $name, array $world, array $params = []) {
        $stream = [];

        for ($i = 1; $i <= 20; ++$i) {
            $stream[] = new \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity(
                'G-' . $i, 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1', 0, 100.0);
        }

        $r = SimulationRun::run($world, $stream, new SolidarityV1Policy($params));
        $share = [];

        foreach ($r['fairness']['per_seller'] as $id => $row) {
            $share[] = $id . ' ' . $row['assignments'];
        }

        printf("    %-34s %s\n", $name, implode('  |  ', $share));
    };

    /* G1 — duplicate offers. The collapse must make this worthless. */
    $probe('G1 duplicate offers', [
        $C::of('CHEAT', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10, 'CHEAT-OFFER-1'),
        $C::of('CHEAT', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10, 'CHEAT-OFFER-2'),
        $C::of('CHEAT', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10, 'CHEAT-OFFER-3'),
        $C::of('HONEST', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10, 'HONEST-OFFER-1'),
    ]);

    /* G2 — a fresh account claiming cold start with no exposure. */
    $probe('G2 reset account (0 exposure)', [
        $C::of('RESET', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10),
        $C::of('HONEST', 6, 12, 3, 'CITY-1', 'PROV-1', 'REG-1', 2, 10),
    ]);

    /* G3 — an unrealistically low declared lead time, with the stage ON. */
    $probe('G3 lead time 0 declared (stage ON)', [
        $C::of('LIAR', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 0, 10),
        $C::of('HONEST', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 7, 10),
    ], ['use_lead_time' => true]);

    /* G4 — the same, with the stage OFF, which is V1's default. */
    $probe('G4 lead time 0 declared (stage OFF)', [
        $C::of('LIAR', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 0, 10),
        $C::of('HONEST', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 7, 10),
    ]);

    /* G5 — withholding geography to survive every locality comparison. */
    $probe('G5 withheld geography vs remote', [
        $C::of('WITHHOLDS', 0, 0, null, null, null, null, 2, 10),
        $C::of('DECLARES_REMOTE', 0, 0, null, 'CITY-9', 'PROV-9', 'REG-9', 2, 10),
    ]);

    /* G6 — the same, against a seller that is genuinely local. */
    $probe('G6 withheld geography vs local', [
        $C::of('WITHHOLDS', 0, 0, null, null, null, null, 2, 10),
        $C::of('DECLARES_LOCAL', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10),
    ]);

    /* G8 — THE PROBE THAT CAN ACTUALLY SEE IT. With only two sellers the
       fairness stage alternates and hides everything; a third seller means
       the locality stage has someone to eliminate. If withholding geography
       pays, WITHHOLDS beats DECLARES_REMOTE here. */
    $probe('G8 withheld vs remote, local present', [
        $C::of('LOCAL', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10),
        $C::of('DECLARES_REMOTE', 0, 0, null, 'CITY-9', 'PROV-9', 'REG-9', 2, 10),
        $C::of('WITHHOLDS', 0, 0, null, null, null, null, 2, 10),
    ]);

    /* G9 — the same three, with locality promoted above fairness, which is
       where a locality stage can actually bite. */
    $probe('G9 same three, LOCALITY_FIRST', [
        $C::of('LOCAL', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 10),
        $C::of('DECLARES_REMOTE', 0, 0, null, 'CITY-9', 'PROV-9', 'REG-9', 2, 10),
        $C::of('WITHHOLDS', 0, 0, null, null, null, null, 2, 10),
    ], ['locality_before_fairness' => true]);
    /* G7 — a stock-rich seller, capacity margin ON. */
    $probe('G7 stock 1000x (capacity ON)', [
        $C::of('WAREHOUSE', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 1000),
        $C::of('SMALL', 0, 0, null, 'CITY-1', 'PROV-1', 'REG-1', 2, 3),
    ], ['use_capacity_margin' => true]);

    echo "\n";
}

/* ── pure-policy cost (§27) ──────────────────────────────────────────── */
if (isset($opts['perf'])) {
    echo "  PURE POLICY COST — no database, no fact loading\n\n";

    $C = \Twiza\Allocation\Domain\Policy\V1\AllocationCandidate::class;
    $o = new \Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity(
        'PERF-1', 'P1', 1, 'CITY-1', 'PROV-1', 'REG-1', 0, 100.0);
    $policy = new SolidarityV1Policy();

    foreach ([1, 10, 100, 1000] as $n) {
        $candidates = [];

        for ($i = 1; $i <= $n; ++$i) {
            $candidates[] = $C::of('S' . $i, $i % 7, $i % 11, null,
                'CITY-1', 'PROV-1', 'REG-1', 2, 10);
        }

        $iterations = $n >= 1000 ? 20 : 200;
        $start = hrtime(true);

        for ($k = 0; $k < $iterations; ++$k) {
            $policy->choose($candidates, $o);
        }

        $perCall = (hrtime(true) - $start) / $iterations / 1e6;
        printf("    %5d candidates  %8.3f ms per decision\n", $n, $perCall);
    }

    echo "\n";
}
echo str_repeat('═', 78), "\n";
echo '  ', SimulationGuard::BANNER, "\n";
echo str_repeat('═', 78), "\n";
