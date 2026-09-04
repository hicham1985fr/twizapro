<?php
/**
 * TWIZA Solidarity — operational health, and the rollout controls.
 *
 *   php cli/allocation-health.php                      the report
 *   php cli/allocation-health.php --json               machine-readable
 *   php cli/allocation-health.php --compare            shadow vs operational
 *   php cli/allocation-health.php --enable  --employee=<id>
 *   php cli/allocation-health.php --disable --employee=<id>
 *   php cli/allocation-health.php --scope=<ids|*|clear> --employee=<id>
 *   php cli/allocation-health.php --modes=<csv>        --employee=<id>
 *   php cli/allocation-health.php --reset   --employee=<id>
 *
 * Reading is free. Every CHANGE needs an identified, active employee and
 * leaves an entry in PrestaShop's log with the old value beside the new one.
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This tool is CLI-only.\n");
}

require dirname(__DIR__, 3) . '/config/config.inc.php';
require_once dirname(__DIR__) . '/twizasolidarity.php';

use Twiza\Solidarity\Application\Allocation\RolloutControlService;
use Twiza\Solidarity\Infrastructure\Persistence\OperationalHealthRepository;

$opts = getopt('', ['json', 'compare', 'enable', 'disable', 'scope:', 'modes:', 'reset', 'employee:']);
$health = new OperationalHealthRepository();
$control = new RolloutControlService();
$employee = isset($opts['employee']) ? (int) $opts['employee'] : 0;

/* ── changes ─────────────────────────────────────────────────────────────── */

$change = null;

if (isset($opts['enable'])) {
    $change = $control->setEnabled(true, $employee);
} elseif (isset($opts['disable'])) {
    $change = $control->setEnabled(false, $employee);
} elseif (isset($opts['reset'])) {
    $change = $control->restoreSafeDefaults($employee);
} elseif (isset($opts['scope'])) {
    $change = $control->setScope($opts['scope'] === 'clear' ? '' : (string) $opts['scope'], $employee);
} elseif (isset($opts['modes'])) {
    $change = $control->setModes((string) $opts['modes'], $employee);
}

if ($change !== null) {
    printf("\n%s\n%s\n", $change['reason'] === '' ? 'CHANGED' : 'REFUSED: ' . $change['reason'],
        $change['message']);

    if ($change['reason'] === '') {
        printf("  \"%s\" -> \"%s\"\n", $change['from'], $change['to']);
    }

    echo "\n";
}

$report = $health->report();

/* ── comparison ──────────────────────────────────────────────────────────── */

if (isset($opts['compare'])) {
    $c = $report['shadow_vs_operational'];

    if (empty($c['available'])) {
        printf("shadow/operational comparison unavailable: %s\n", $c['reason'] ?? '');
        exit(0);
    }

    printf("\nSHADOW vs OPERATIONAL   compared %d · match %d · differ %d · not comparable %d\n\n",
        $c['compared'], $c['match'], $c['differ'], $c['not_comparable']);

    foreach ($c['detail'] as $row) {
        printf("  opp %-5d shadow %-6s operational %-6s %-15s %s\n",
            $row['opportunity'],
            $row['shadow_would'] === null ? '—' : (string) $row['shadow_would'],
            $row['operational_did'] === null ? '—' : (string) $row['operational_did'],
            $row['verdict'], $row['reason']);
    }

    printf("\nA difference is not a defect. Shadow answers what the policy would choose;\n"
        . "the allocator answers what could still be committed.\n");

    exit(0);
}

if (isset($opts['json'])) {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

    exit(0);
}

/* ── the report ──────────────────────────────────────────────────────────── */

$r = $report;

printf("\n═══ SOLIDARITY OPERATIONAL HEALTH ═══\n\n");
printf("Policy            : %s\n", $r['policy']['identity']);
printf("Running policy    : %s%s\n", $r['policy']['running'],
    $r['policy']['running'] === $r['policy']['identity'] ? '' : '   ** DRIFTED **');
printf("Rollout state     : %s\n", $r['rollout']['state']);
printf("Operational switch: %s\n", $r['rollout']['switch']);
printf("Rollout scope     : %s\n", $r['rollout']['scope']);
printf("Execution modes   : %s\n", implode(', ', $r['rollout']['execution_modes']));

if (!in_array('direct_cooperative', $r['rollout']['execution_modes'], true)) {
    printf("                    (direct_cooperative excluded — no governed capacity\n"
        . "                     commitment ledger exists for it, ADR-281)\n");
}

$o = $r['opportunities'];
printf("\nOpportunities     : %d total\n", $o['total'] ?? 0);
printf("  0 candidates    : %d\n", $o['zero_candidate'] ?? 0);
printf("  1 candidate     : %d   (non-competitive — nobody was passed over)\n", $o['one_candidate'] ?? 0);
printf("  2+ candidates   : %d   (competitive)\n", $o['competitive'] ?? 0);

$d = $r['decisions'];

if (!empty($d['available'])) {
    printf("\nDecisions         : %d recorded\n", $d['total']);
    printf("  committed       : %d  (%d competitive, %d non-competitive)\n",
        $d['committed'], $d['competitive_committed'], $d['non_competitive_committed']);
    printf("  refused         : %d  — evidence the safety machinery ran\n", $d['refused']);

    foreach ($d['by_outcome'] as $outcome => $n) {
        if ($n > 0) {
            printf("      %-26s %d\n", $outcome, $n);
        }
    }
}

$a = $r['assignments'];

if ($a !== []) {
    printf("\nAssignments       : %d total · %d active\n", $a['total'], $a['active']);
    printf("  automatic       : %d\n", $a['automatic']);
    printf("  manual          : %d\n", $a['manual']);
}

if ($r['fairness'] !== []) {
    printf("\nFairness (exposure vs allocation, never a score)\n");
    printf("  %-8s %9s %10s %10s %12s %11s\n",
        'coop', 'eligible', 'allocated', 'expected', 'shortfall', 'passed over');

    foreach ($r['fairness'] as $id => $f) {
        printf("  %-8d %9d %10d %10.2f %12.2f %11d%s\n",
            $id, $f['eligible_exposure'], $f['allocated'], $f['expected_share'],
            $f['expected_shortfall'], $f['passed_over'], $f['cold_start'] ? '  cold-start' : '');
    }
}

$c = $r['natural_calibration'];
printf("\nNatural calibration: %s\n", $c['status']);
printf("  competitive opportunities: %d natural, %d synthetic\n",
    $c['natural_competitive_opportunities'],
    $c['synthetic_competitive_opportunities']);
printf("  %s\n", $c['note']);
printf("\n");

exit(0);
