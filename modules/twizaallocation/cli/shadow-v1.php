<?php
/**
 * TWIZA Solidarity — P17-E3 shadow evaluation of Solidarity V1.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  CLI ONLY · SHADOW ONLY · NON-OPERATIONAL.                             │
 * │                                                                        │
 * │  Answers one question about real opportunities: "if Solidarity V1 had  │
 * │  been allowed to decide this, what would it have done, and why?"       │
 * │                                                                        │
 * │  It selects nobody, assigns nothing, reserves nothing, moves no stock  │
 * │  and touches no order. It runs long after the customer has gone.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY WRITING NEEDS `--write` AND NOT A CONFIGURATION CHANGE
 *
 * `TS_ALLOCATION_SHADOW_POLICIES` gates AUTOMATIC shadow evaluation from the
 * observation hook. P17-E3 adds no hook, so that flag stays at 0 and continues
 * to mean exactly what it says: nothing evaluates shadow on its own.
 *
 * A replay is a deliberate operator action, so it is gated by a deliberate
 * operator flag. Creating a second configuration switch to mean the same thing
 * would have been the alternative, and §5 of the brief rules it out.
 *
 * Usage:
 *   php modules/twizaallocation/cli/shadow-v1.php --opportunity=6
 *   php modules/twizaallocation/cli/shadow-v1.php --all-observed
 *   php modules/twizaallocation/cli/shadow-v1.php --all-observed --write
 *   php modules/twizaallocation/cli/shadow-v1.php --all-observed --compare-badge-band
 *
 * --compare-badge-band (ADR-327 §4) evaluates every opportunity twice — with
 * the APPROVED policy and with the badge near-tie band the owner chose — and
 * prints where the two would choose differently. It never writes: a result
 * under an unapproved identity has no place in the shadow ledger.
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
require_once _PS_MODULE_DIR_ . 'twizaallocation/twizaallocation.php';

use Twiza\Allocation\Application\Allocation\CandidateMaterialiser;
use Twiza\Allocation\Infrastructure\Persistence\AllocationOpportunityRepository;
use Twiza\Allocation\Simulation\SimulationGuard;
use Twiza\Allocation\Simulation\V1\ShadowRunner;
use Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy;

SimulationGuard::assertAllowed();

$opts = getopt('', ['opportunity::', 'all-observed', 'write', 'lang::', 'metrics', 'compare-badge-band']);
$write = isset($opts['write']);
$idLang = (int) ($opts['lang'] ?? 2);

$db = Db::getInstance();
$repo = new AllocationOpportunityRepository($db);
$materialiser = new CandidateMaterialiser();
$runner = new ShadowRunner();

$approved = 'solidarity-v1-offline-1/1743361d8a95';
$identity = (new SolidarityV1Policy())->identity();

echo str_repeat('═', 78), "\n";
echo '  ', SimulationGuard::BANNER, "\n";
echo '  SHADOW ONLY — no order, assignment, reservation or stock is touched', "\n";
echo str_repeat('═', 78), "\n\n";

/* THE FINGERPRINT GATE. A shadow row is worthless unless it can later be
   proved to have come from the approved parameter set, so a drifted policy
   refuses to run rather than recording results under a name that no longer
   means what it meant. */
if ($identity !== $approved) {
    printf("  REFUSING TO RUN — policy identity drift\n    approved %s\n    actual   %s\n",
        $approved, $identity);
    exit(2);
}

printf("  policy   : %s  (matches the approved set)\n", $identity);
printf("  mode     : %s\n\n", $write
    ? 'WRITE — shadow rows will be recorded'
    : 'DRY RUN — nothing will be written (pass --write to record)');

/* ── metrics: read the shadow ledger, change nothing ──────────────── */
if (isset($opts['metrics'])) {
    $m = (new \Twiza\Allocation\Infrastructure\Persistence\ShadowObservationRepository())
        ->metrics($approved);

    if (empty($m['available'])) {
        printf("  metrics unavailable: %s\n", $m['reason'] ?? 'unknown');
        exit(1);
    }

    printf("  evidence            %s\n", $m['evidence']);
    printf("  shadow results      %d  %s\n", $m['shadow_results'], json_encode($m['by_outcome']));
    printf("  COMPETITIVE         %d   non-competitive %d   no selection %d\n",
        $m['competitive_decisions'], $m['non_competitive_decisions'], $m['no_selection']);
    printf("  cold start          %d   tie-breaks %d   traces with abstention %d\n",
        $m['cold_start_incidence'], $m['tie_break_invoked'], $m['traces_with_abstention']);
    printf("  repeated winner     %s\n", $m['repeated_winner_rate']);
    printf("  locality            %s\n", json_encode($m['locality']));

    foreach ($m['per_seller'] as $id => $row) {
        printf("    coop %-6s selections %-4d exposure %-4d shortfall %-8s passed over %d\n",
            $id, $row['shadow_selections'], $row['eligible_exposure'],
            $row['expected_shortfall'], $row['passed_over']);
    }

    printf("\n  gini (SECONDARY)    %s\n  %s\n", $m['gini_SECONDARY'], $m['gini_warning']);
    printf("\n  CALIBRATION: %s\n", $m['calibration']);
    echo str_repeat('═', 78), "\n";
    exit(0);
}

$ids = [];

if (isset($opts['opportunity'])) {
    $ids[] = (int) $opts['opportunity'];
} elseif (isset($opts['all-observed'])) {
    foreach ((array) $db->executeS(
        'SELECT `id_ts_allocation_opportunity` AS i FROM `' . _DB_PREFIX_
        . 'ts_allocation_opportunity` ORDER BY 1') as $row) {
        $ids[] = (int) $row['i'];
    }
} else {
    echo "  Usage: --opportunity=<id> | --all-observed [--write] | --metrics\n";
    exit(1);
}

/* ── ADR-327 §4: the badge near-tie band, compared, never written ──── */
if (isset($opts['compare-badge-band'])) {
    if ($write) {
        echo "  REFUSED — a comparison is never written to the shadow ledger.\n";
        exit(2);
    }

    $candidate = new ShadowRunner(new SolidarityV1Policy(['badge_band' => SolidarityV1Policy::BADGE_BAND_NARROW]));
    printf("  candidate: %s  (badge band %s assignment owed)\n\n", (new SolidarityV1Policy(['badge_band' => SolidarityV1Policy::BADGE_BAND_NARROW]))->identity(), SolidarityV1Policy::BADGE_BAND_NARROW);
    $changed = 0;
    $competitive = 0;

    foreach ($ids as $id) {
        $input = $materialiser->forOpportunity($id, $idLang);

        if ($input === null) {
            continue;
        }

        $a = $runner->evaluate($input);
        $b = $candidate->evaluate($input);
        $competitive += $a['competitive'] ? 1 : 0;

        if ($a['selected'] !== $b['selected']) {
            ++$changed;
            printf("  opp %-4s approved coop %-6s  with the band coop %-6s  %s\n", $id,
                (string) $a['selected'], (string) $b['selected'], implode(' ', array_slice($b['reasons'], 0, 4)));
        }
    }

    printf("\n  %d opportunity(ies), %d competitive, %d would change winner with the band.\n", count($ids), $competitive, $changed);
    echo "  Nothing was written.\n", str_repeat('═', 78), "\n";
    exit(0);
}

$before = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_allocation_shadow`');
$tally = ['no_eligible_candidate' => 0, 'single_eligible' => 0,
    'would_select' => 0, 'shadow_failed' => 0];
$written = 0;
$skipped = 0;

foreach ($ids as $id) {
    $input = $materialiser->forOpportunity($id, $idLang);

    if ($input === null) {
        printf("  opp %-4s NOT FOUND\n", $id);
        continue;
    }

    $result = $runner->evaluate($input);
    $tally[$result['outcome']] = ($tally[$result['outcome']] ?? 0) + 1;

    printf("  opp %-4s %-22s candidates %-3d %s\n", $id, $result['outcome'],
        $result['candidates'],
        $result['selected'] !== null ? 'would select coop ' . $result['selected'] : '');
    printf("           snapshot %s  %s\n", $result['snapshot_fingerprint'],
        $result['competitive'] ? 'COMPETITIVE' : 'non-competitive');
    printf("           %s\n", implode(' ', array_slice($result['reasons'], 0, 6)));

    if (!$write) {
        continue;
    }

    /* Idempotency is the SCHEMA's, not this loop's: a UNIQUE key on
       (opportunity, policy_id) means a repeated run inserts nothing and
       reports 0. Retrying therefore cannot distort the record. */
    $id_row = $repo->addShadow($id, [
        'policy_id' => $result['policy_id'],
        'policy_version' => $result['policy_version'],
        'policy_parameters' => $result['policy_parameters'],
        'would_select_id_ts_cooperative' => $result['selected'],
        'outcome' => $result['outcome'],
        'explanation' => $result['explanation'],
    ]);

    if ($id_row > 0) {
        ++$written;
    } else {
        ++$skipped;
        echo "           already recorded for this policy — no duplicate written\n";
    }
}

$after = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_allocation_shadow`');

echo "\n", str_repeat('─', 78), "\n";
printf("  evaluated %d opportunity(ies)\n", count($ids));

foreach ($tally as $outcome => $n) {
    if ($n > 0) {
        printf("    %-24s %d\n", $outcome, $n);
    }
}

printf("  shadow rows: %d before, %d after (+%d written, %d already present)\n",
    $before, $after, $written, $skipped);
echo "  Nothing else was written. No order, assignment, reservation or stock row\n";
echo "  was created, changed or deleted.\n";
echo str_repeat('═', 78), "\n";

exit(0);
