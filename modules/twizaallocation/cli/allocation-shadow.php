<?php
/**
 * TWIZA Solidarity — P17-B shadow evaluation, OFF the request path.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EXPERIMENTAL · NON-OPERATIONAL · SHADOW ONLY.                         │
 * │                                                                        │
 * │  Reads opportunities the observer already recorded and writes what     │
 * │  each P17-C policy WOULD have said. It selects nobody, changes no      │
 * │  order, and runs long after the customer has gone.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS IS A COMMAND AND NOT PART OF THE HOOK
 *
 * Two reasons, and both are structural rather than stylistic.
 *
 * P17-C's isolation invariant says no production file may reference the
 * simulation namespace, enforced by a test and an ERROR diagnostic. Calling a
 * policy from inside `actionValidateOrder` would break that on purpose, and
 * the invariant is worth more than the convenience.
 *
 * And §18 of the brief is right: five policies inside checkout is latency the
 * customer pays for, to produce a number nobody reads until later. The
 * candidate snapshot is written synchronously because it is perishable; the
 * policy evaluation is not.
 *
 * Usage:
 *   php modules/twizasolidarity/cli/allocation-shadow.php --limit=50
 *   php modules/twizasolidarity/cli/allocation-shadow.php --dry-run
 *
 * @license Proprietary
 */

if (PHP_SAPI !== 'cli') {
    header('HTTP/1.1 403 Forbidden');
    exit('Shadow evaluation is available from the command line only.');
}

$root = dirname(__DIR__, 3);

if (!defined('_PS_ADMIN_DIR_')) {
    define('_PS_ADMIN_DIR_', $root . '/adminstationa');
}

require $root . '/config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizasolidarity/twizasolidarity.php';

use Twiza\Solidarity\Domain\Allocation\CandidateOutcome;
use Twiza\Solidarity\Infrastructure\Persistence\AllocationOpportunityRepository;
use Twiza\Solidarity\Simulation\Domain\SimDemand;
use Twiza\Solidarity\Simulation\Domain\SimulationClock;
use Twiza\Solidarity\Simulation\Domain\SimulationState;
use Twiza\Solidarity\Simulation\Policy\DeficitRoundRobinPolicy;
use Twiza\Solidarity\Simulation\Policy\LeastServedPolicy;
use Twiza\Solidarity\Simulation\Policy\LexicographicSolidarityPolicy;
use Twiza\Solidarity\Simulation\Policy\NaiveBestPerformancePolicy;
use Twiza\Solidarity\Simulation\Policy\ValueDeficitPolicy;
use Twiza\Solidarity\Simulation\ScenarioCatalogue;
use Twiza\Solidarity\Simulation\SimulationGuard;

/** A policy could not be asked, because the real facts do not exist. */
const INSUFFICIENT_REAL_DATA = 'INSUFFICIENT_REAL_DATA';

$opts = getopt('', ['limit::', 'dry-run::']);
$limit = (int) ($opts['limit'] ?? 50);
$dry = isset($opts['dry-run']);

echo str_repeat('═', 78), "\n  ", SimulationGuard::BANNER, "\n", str_repeat('═', 78), "\n\n";

$repo = new AllocationOpportunityRepository();

if (!$repo->tableExists()) {
    exit("  The opportunity table does not exist. Run the 1.12.0 upgrade first.\n");
}

$policies = [
    new LeastServedPolicy(),
    new ValueDeficitPolicy(null, true),
    new DeficitRoundRobinPolicy(100.0),
    new LexicographicSolidarityPolicy(),
    new NaiveBestPerformancePolicy(),
];

$opportunities = $repo->recent($limit);
printf("  opportunities read: %d%s\n\n", count($opportunities), $dry ? '  (DRY RUN — nothing written)' : '');

$written = 0;
$insufficient = 0;

foreach ($opportunities as $opportunity) {
    $id = (int) $opportunity['id_ts_allocation_opportunity'];
    $candidates = $repo->candidatesFor($id);

    /* ── Build a state from REAL recorded facts only. Nothing is invented:
          no rating (none exists), no region (none resolves), no capacity that
          the snapshot did not carry. ── */
    $state = new SimulationState(new SimulationClock(0));
    $state->addProduct(ScenarioCatalogue::PRODUCT, true);
    $forPolicy = [];

    foreach ($candidates as $c) {
        if (!CandidateOutcome::isServeable((string) $c['outcome'])) {
            continue;
        }

        $sellerId = 'COOP-' . (int) $c['id_ts_cooperative'];
        $seller = ScenarioCatalogue::approvedSeller(
            $sellerId,
            /* The region as RECORDED. `unresolved` stays unresolved — a
               region invented here would be the fabrication §9 forbids. */
            $c['snapshot_seller_region'] === null ? 'REGION-UNRESOLVED' : 'REGION-' . (int) $c['snapshot_seller_region']
        );
        $seller->allocatedCount = (int) $c['prior_serveable_count'];
        $seller->allocatedValue = 0.0;

        /* NO SYNTHETIC RATING. `syntheticRating` stays null, and every policy
           must cope — which P17-C's topic 640 already proved they do. */
        $state->addSeller($seller);
        $state->addOffer(ScenarioCatalogue::approvedOffer($sellerId));
        $forPolicy[] = ['seller' => $sellerId, 'facts' => []];
    }

    $demand = new SimDemand(
        'OPP-' . $id,
        ScenarioCatalogue::PRODUCT,
        (int) $opportunity['requested_quantity'],
        'REGION-UNRESOLVED',
        0,
        (float) $opportunity['line_value_tax_excl']
    );

    foreach ($policies as $policy) {
        if ($forPolicy === []) {
            /* A VALID OBSERVATION. No serveable candidate means the policy
               was never in a position to say anything, and recording that is
               more useful than recording a winner that did not exist. */
            ++$insufficient;

            if (!$dry) {
                $repo->recordShadow($id, [
                    'policy_id' => pSQL($policy->id()),
                    'policy_version' => pSQL($policy->version()),
                    'policy_parameters' => pSQL(substr((string) json_encode($policy->parameters()), 0, 255)),
                    'would_select_id_ts_cooperative' => null,
                    'outcome' => INSUFFICIENT_REAL_DATA,
                    'explanation' => pSQL('no serveable candidate was recorded for this opportunity'),
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            }

            continue;
        }

        $choice = $policy->choose($forPolicy, $demand, $state);
        $coop = (int) str_replace('COOP-', '', (string) $choice['seller']);

        if (!$dry) {
            $repo->recordShadow($id, [
                'policy_id' => pSQL($policy->id()),
                'policy_version' => pSQL($policy->version()),
                'policy_parameters' => pSQL(substr((string) json_encode($policy->parameters()), 0, 255)),
                'would_select_id_ts_cooperative' => $coop,
                'outcome' => 'would_select',
                'explanation' => pSQL(substr((string) $choice['reason'], 0, 255)),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        ++$written;
    }
}

printf("  shadow results: %d would-select, %d %s\n", $written, $insufficient, INSUFFICIENT_REAL_DATA);
echo "\n  ", SimulationGuard::BANNER, "\n";
echo "  Nothing was assigned. No order, cart, reservation or stock row was touched.\n";
