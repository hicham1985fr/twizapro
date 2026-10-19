<?php
/**
 * P17-E5 live rollout-governance suite.
 *
 * The kill switch, the scope, malformed configuration, monitoring's
 * read-only-ness and the final end-to-end acceptance scenario — all against
 * the real database, because none of it can be seen from the stub suite.
 *
 * Prints "Failed: N" so the hardened mutation harness can read it:
 *   MUTATE_SUITE=modules/twizaallocation/tests/harness/e5-suite.php \
 *     bash mutate1.sh <file> <needle> <replacement> <label>
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$root = '/home/u811419378/domains/twiza.pro/public_html';
require $root . '/config/config.inc.php';
require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

use Twiza\Allocation\Application\Allocation\OperationalAllocationService;
use Twiza\Allocation\Application\Allocation\RolloutControlService;
use Twiza\Allocation\Domain\Allocation\OperationalAllocationGate as Gate;
use Twiza\Allocation\Infrastructure\Persistence\OperationalHealthRepository;

$db = Db::getInstance();
$p = _DB_PREFIX_;
$tools = __DIR__;
$failed = 0;
$passed = 0;

$check = static function (string $what, bool $ok, string $detail = '') use (&$failed, &$passed): void {
    if ($ok) { $passed++; printf("  PASS  %s\n", $what); return; }
    $failed++;
    printf("  FAIL  %s%s\n", $what, $detail === '' ? '' : ' — ' . $detail);
};

$fixture = static function (string $args) use ($tools): void {
    $d = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open(escapeshellarg(PHP_BINARY) . ' '
        . escapeshellarg($tools . '/e4-fixtures.php') . ' ' . $args, $d, $pipes);
    if (is_resource($proc)) {
        stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
    }
};

$employee = (int) $db->getValue('SELECT `id_employee` FROM `' . $p . 'employee` WHERE `active` = 1');
$control = new RolloutControlService();
$health = new OperationalHealthRepository();

$build = static function () use ($fixture, $db, $p): array {
    $fixture('--destroy');
    $fixture('--create --coops=2 --stock=5');
    $id = (int) $db->getValue('SELECT MAX(`id_ts_allocation_opportunity`)
        FROM `' . $p . 'ts_allocation_opportunity`');

    return ['opportunity' => $id, 'line' => (int) $db->getValue(
        'SELECT `id_order_detail` FROM `' . $p . 'ts_allocation_opportunity`
          WHERE `id_ts_allocation_opportunity` = ' . $id)];
};

$active = static function (int $line) use ($db, $p): int {
    return (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`
        WHERE `active_line_key` = ' . $line);
};

/* ── 1. authorization ────────────────────────────────────────────────────── */

$before = $control->current();
$check('an unknown actor cannot enable the allocator',
    $control->setEnabled(true, 999999)['reason'] === 'actor_unknown');
$check('an actor id of zero cannot either',
    $control->setEnabled(true, 0)['reason'] === 'actor_unknown');
/* A deactivated employee is the realistic case: the account still exists,
   the person has left. Read-only — an existing inactive row is used, none
   is created or modified. */
$inactive = (int) $db->getValue('SELECT `id_employee` FROM `' . $p . 'employee`
    WHERE `active` = 0');

if ($inactive > 0) {
    $check('a deactivated employee cannot enable the allocator',
        $control->setEnabled(true, $inactive)['reason'] === 'actor_unknown');
    $check('nor change the scope',
        $control->setScope('14', $inactive)['reason'] === 'actor_unknown');
    $check('nor widen the execution modes',
        $control->setModes('direct_cooperative', $inactive)['reason'] === 'actor_unknown');
} else {
    $check('no inactive employee exists to test with', false, 'skipped');
}

$check('and nothing changed', $control->current() == $before);

/* ── 2. malformed configuration fails closed (§33) ───────────────────────── */

$check('a scope naming nothing valid is refused',
    $control->setScope('abc,-1,zero', $employee)['reason'] === 'scope_names_nothing');
$check('an unknown execution mode is refused',
    $control->setModes('teleport', $employee)['reason'] === 'unknown_execution_mode');
$check('an empty mode list is refused rather than silently defaulted',
    $control->setModes('  ,  ', $employee)['reason'] === 'modes_name_nothing');
$check('and none of that widened anything', $control->current() == $before);

/* Read-side: whatever ends up stored, garbage never means "all". */
foreach ([null, false, '', '   ', 'garbage', 'ALL', '*'] as $bad) {
    $check('modes ' . var_export($bad, true) . ' never widens beyond the proved mode',
        Gate::allowedModes($bad) === ['twiza_stock'],
        json_encode(Gate::allowedModes($bad)));
}

foreach ([null, false, '', 'abc', '0', '-1'] as $bad) {
    $check('scope ' . var_export($bad, true) . ' admits nobody',
        !Gate::isInScope(1, $bad) && !Gate::isInScope(999, $bad));
}

/* ── 3. OFF means no allocation (§31, A) ─────────────────────────────────── */

$f = $build();
$control->setEnabled(false, $employee);
$control->setScope((string) $f['opportunity'], $employee);

$off = (new OperationalAllocationService())->allocateOrderLine($f['opportunity'], true);
$check('A. switch OFF assigns nobody',
    $off['outcome'] === 'operational_disabled' && $active($f['line']) === 0, $off['outcome']);

/* ── 4. ON but out of scope (§32, B) ─────────────────────────────────────── */

$control->setEnabled(true, $employee);
$control->setScope((string) ($f['opportunity'] + 10000), $employee);

$outside = (new OperationalAllocationService())->allocateOrderLine($f['opportunity'], true);
$check('B. ON but outside scope assigns nobody',
    $outside['outcome'] === 'pilot_scope_rejected' && $active($f['line']) === 0,
    $outside['outcome']);

/* ── 5. ON and in scope (C), then idempotent (D) ─────────────────────────── */

$control->setScope((string) $f['opportunity'], $employee);
$in = (new OperationalAllocationService())->allocateOrderLine($f['opportunity'], true);
$check('C. ON and in scope commits exactly one assignment',
    $in['id_assignment'] > 0 && $active($f['line']) === 1, $in['outcome']);

$again = (new OperationalAllocationService())->allocateOrderLine($f['opportunity'], true);
$check('D. repeating it assigns nothing more',
    $again['id_assignment'] === 0 && $active($f['line']) === 1, $again['outcome']);

/* ── 6. the kill switch preserves what already committed (§9, F/G) ───────── */

$held = (int) $db->getValue('SELECT `id_ts_cooperative` FROM `' . $p . 'ts_order_line_assignment`
    WHERE `active_line_key` = ' . $f['line']);

$control->setEnabled(false, $employee);

$check('F. after the kill switch, existing assignment survives',
    $active($f['line']) === 1
    && (int) $db->getValue('SELECT `id_ts_cooperative` FROM `' . $p . 'ts_order_line_assignment`
        WHERE `active_line_key` = ' . $f['line']) === $held);

$check('G. and its decision row is still there',
    (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`
        WHERE `id_ts_allocation_opportunity` = ' . $f['opportunity'] . '
          AND `id_ts_order_line_assignment` IS NOT NULL') === 1);

/* A NEW opportunity is refused while the switch is off. */
$g = $build();
$control->setScope((string) $g['opportunity'], $employee);
$after = (new OperationalAllocationService())->allocateOrderLine($g['opportunity'], true);
$check('F. and a new opportunity is refused while OFF',
    $after['outcome'] === 'operational_disabled' && $active($g['line']) === 0);

/* ── 7. execution-mode rollout scope ─────────────────────────────────────── */

$control->setEnabled(true, $employee);
$control->setModes('direct_cooperative', $employee);

$wrongMode = (new OperationalAllocationService())->allocateOrderLine($g['opportunity'], true);
$check('a twiza_stock offer is refused when rollout allows only direct_cooperative',
    $wrongMode['id_assignment'] === 0 && $active($g['line']) === 0, $wrongMode['outcome']);

$control->setModes('twiza_stock', $employee);
$rightMode = (new OperationalAllocationService())->allocateOrderLine($g['opportunity'], true);
$check('and committed once the mode is back in scope',
    $rightMode['id_assignment'] > 0 && $active($g['line']) === 1, $rightMode['outcome']);

/* ── 8. monitoring is read-only (§37, H) ─────────────────────────────────── */

$snapshot = static function () use ($db, $p): string {
    $parts = [];
    foreach (['ts_allocation_opportunity', 'ts_allocation_candidate', 'ts_allocation_shadow',
              'ts_allocation_decision', 'ts_order_line_assignment', 'ts_stock_movement',
              'ts_stock_reservation'] as $t) {
        $parts[] = $t . '=' . (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . $t . '`');
    }

    return implode(' ', $parts);
};

$beforeRead = $snapshot();
$report = $health->report();
$health->comparison();
$health->fairness();
$health->decisions();
$afterRead = $snapshot();

$check('H. reading the health report changes no row', $beforeRead === $afterRead,
    $beforeRead . ' vs ' . $afterRead);
$check('H. and it reports the committed assignment',
    ($report['assignments']['automatic'] ?? 0) >= 1);
/* Asserted on the VALUES, not the keys. Both fixtures committed with two
   eligible candidates, so both were genuine competition; a report that
   summed them into one bucket would still have had both keys. */
$dec = $report['decisions'];
$check('H. committed decisions split into competitive and not',
    $dec['committed'] === $dec['competitive_committed'] + $dec['non_competitive_committed'],
    json_encode([$dec['committed'], $dec['competitive_committed'], $dec['non_competitive_committed']]));
$check('H. a two-candidate commit is counted as competitive',
    $dec['competitive_committed'] >= 1, 'competitive=' . $dec['competitive_committed']);
$check('H. and is not also counted as non-competitive',
    $dec['non_competitive_committed'] === $dec['committed'] - $dec['competitive_committed'],
    'non_competitive=' . $dec['non_competitive_committed']);
$check('H. refusals are counted, not discarded',
    ($report['decisions']['refused'] ?? 0) > 0);

/* A SOLE-candidate commit, so the two buckets must actually differ.
   Without this the earlier assertions all hold under a mutation that
   copies committed into competitive and zeroes the other — they were
   self-consistent with the very error they were meant to catch. */
$fixture('--destroy');
$fixture('--create --coops=1 --stock=5');
$sole = (int) $db->getValue('SELECT MAX(`id_ts_allocation_opportunity`)
    FROM `' . $p . 'ts_allocation_opportunity`');
$control->setScope((string) $sole, $employee);
$soleResult = (new OperationalAllocationService())->allocateOrderLine($sole, true);

$check('a sole eligible candidate commits as SINGLE_ELIGIBLE',
    $soleResult['outcome'] === 'single_eligible', $soleResult['outcome']);

$soleDec = (new OperationalHealthRepository())->decisions();
$check('H. and lands in the NON-competitive bucket',
    $soleDec['non_competitive_committed'] >= 1,
    json_encode(['committed' => $soleDec['committed'],
        'competitive' => $soleDec['competitive_committed'],
        'non_competitive' => $soleDec['non_competitive_committed']]));
$check('H. not the competitive one — nobody was passed over',
    $soleDec['competitive_committed'] < $soleDec['committed']
    || $soleDec['committed'] === 0,
    'competitive=' . $soleDec['competitive_committed'] . ' committed=' . $soleDec['committed']);

/* ── 9. shadow remains non-authoritative (I) ─────────────────────────────── */

/* Comments stripped first. The allocator DESCRIBES the shadow table in its
   own docblock — explaining that it never reads it — and matching that
   sentence would fail the file for saying what it does not do. */
$allocator = php_strip_whitespace(
    dirname(__DIR__, 2) . '/src/Application/Allocation/OperationalAllocationService.php');
$check('I. the allocator names no shadow table in code',
    strpos($allocator, 'ts_allocation' . '_shadow') === false);
$check('I. nor any shadow reader',
    strpos($allocator, 'Shadow' . 'Runner') === false
    && strpos($allocator, 'Shadow' . 'ObservationRepository') === false);

$comparison = $report['shadow_vs_operational'];
$check('I. comparison is available or explains itself',
    isset($comparison['available']));

/* ── 10. natural calibration is not inflated by fixtures ─────────────────── */

$check('synthetic competition is not reported as natural calibration',
    $report['natural_calibration']['status'] === 'INSUFFICIENT',
    json_encode($report['natural_calibration']));

/* ── 11. policy drift guard ──────────────────────────────────────────────── */

$h = $build();
$control->setScope((string) $h['opportunity'], $employee);
$drifted = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy(['cold_start_threshold' => 9]);
$out = (new OperationalAllocationService(null, null, null, null, $drifted))
    ->allocateOrderLine($h['opportunity'], true);

$check('a drifted policy cannot allocate',
    $out['id_assignment'] === 0 && $active($h['line']) === 0, $out['outcome']);
$check('and the running policy is still the approved one',
    (new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy())->identity()
        === OperationalAllocationService::APPROVED_POLICY_IDENTITY);

/* ── restore, and prove the reset works ──────────────────────────────────── */

$control->restoreSafeDefaults($employee);
$now = $control->current();

$check('the reset restores the installed safe default',
    $now['state'] === Gate::STATE_DISABLED && !$now['enabled']
    && $now['scope_ids'] === [] && $now['execution_modes'] === ['twiza_stock'],
    json_encode($now));

printf("\n  Assertions: %d   Passed: %d   Failed: %d\n", $passed + $failed, $passed, $failed);
printf("  RESULT: %s\n", $failed === 0 ? 'ALL PASSED' : 'FAILED');

exit($failed === 0 ? 0 : 1);
