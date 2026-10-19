<?php
/**
 * P17-E4 live integration suite — the transaction path, against a real database.
 *
 * The unit suite runs on stubs with no database, so it cannot see whether a
 * transaction was opened, whether a commit was issued, or whether the last
 * unit of stock was protected. Mutating those lines therefore survived
 * everything the unit suite could say. This is what mutation testing is
 * supposed to expose, so this suite exists to close it.
 *
 * Prints "Failed: N" so the hardened mutation harness can read the result:
 *   MUTATE_SUITE=tests/harness/e4-suite.php bash mutate1.sh <file> ...
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$root = '/home/u811419378/domains/twiza.pro/public_html';
require $root . '/config/config.inc.php';
require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

use Twiza\Allocation\Application\Allocation\OperationalAllocationService;
use Twiza\Allocation\Domain\Allocation\OperationalAllocationGate;
use Twiza\Allocation\Infrastructure\Persistence\AllocationDecisionRepository;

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

$fixture = static function (string $args) use ($tools): string {
    $d = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open(escapeshellarg(PHP_BINARY) . ' '
        . escapeshellarg($tools . '/e4-fixtures.php') . ' ' . $args, $d, $pipes);
    if (!is_resource($proc)) { return ''; }
    $out = (string) stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);

    return $out;
};

$tool = static function (string $file, string $args) use ($tools): string {
    $d = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open(escapeshellarg(PHP_BINARY) . ' '
        . escapeshellarg($tools . '/' . $file) . ' ' . $args, $d, $pipes);
    if (!is_resource($proc)) { return ''; }
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);

    return $out . $err;
};

$build = static function (int $coops = 2, int $stock = 5) use ($fixture, $db, $p): int {
    $fixture('--destroy');
    $fixture('--create --coops=' . $coops . ' --stock=' . $stock);
    $id = (int) $db->getValue('SELECT MAX(`id_ts_allocation_opportunity`)
        FROM `' . $p . 'ts_allocation_opportunity`');
    Configuration::updateValue(OperationalAllocationGate::CFG_PILOT, (string) $id);

    return $id;
};

$activeFor = static function (int $opportunity) use ($db, $p): int {
    return (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment` a
        INNER JOIN `' . $p . 'ts_allocation_opportunity` o
            ON o.`id_order_detail` = a.`id_order_detail`
        WHERE o.`id_ts_allocation_opportunity` = ' . $opportunity
        . ' AND a.`active_line_key` IS NOT NULL');
};

Configuration::updateValue(OperationalAllocationGate::CFG_ENABLED, '1');

/* ── 1. commit, then idempotency ─────────────────────────────────────────── */

$id = $build();
$service = new OperationalAllocationService();

$first = $service->allocateOrderLine($id, true);
$check('a competitive opportunity commits one assignment',
    $first['outcome'] === 'selected' && $first['id_assignment'] > 0,
    $first['outcome']);
$check('and it is durably there after the transaction', $activeFor($id) === 1,
    'active=' . $activeFor($id));

$committedRows = (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`
    WHERE `id_ts_allocation_opportunity` = ' . $id . ' AND `id_ts_order_line_assignment` IS NOT NULL');
$check('the provenance row committed with it', $committedRows === 1, 'rows=' . $committedRows);

$second = $service->allocateOrderLine($id, true);
$check('a repeated call assigns nothing more',
    $second['outcome'] === 'already_assigned' && $second['id_assignment'] === 0,
    $second['outcome']);
$check('and the line still has exactly one holder', $activeFor($id) === 1);

/* ── 2. dry run writes nothing ───────────────────────────────────────────── */

$id = $build();
$before = (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`');
$dry = (new OperationalAllocationService())->allocateOrderLine($id, false);
$after = (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`');
$check('a dry run reaches a proposal', $dry['outcome'] === 'dry_run' && $dry['selected'] !== null,
    $dry['outcome']);
$check('and writes no assignment', $before === $after);
$check('and no active holder exists', $activeFor($id) === 0);

/* ── 3. the gate ─────────────────────────────────────────────────────────── */

Configuration::updateValue(OperationalAllocationGate::CFG_ENABLED, '0');
$off = (new OperationalAllocationService())->allocateOrderLine($id, true);
$check('a closed switch refuses', $off['outcome'] === 'operational_disabled', $off['outcome']);
$check('and writes nothing', $activeFor($id) === 0);

Configuration::updateValue(OperationalAllocationGate::CFG_ENABLED, '1');
Configuration::updateValue(OperationalAllocationGate::CFG_PILOT, '');
$out = (new OperationalAllocationService())->allocateOrderLine($id, true);
$check('an empty pilot scope refuses', $out['outcome'] === 'pilot_scope_rejected', $out['outcome']);
$check('and writes nothing either', $activeFor($id) === 0);
Configuration::updateValue(OperationalAllocationGate::CFG_PILOT, (string) $id);

/* ── 4. rollback leaves nothing partial ──────────────────────────────────── */

final class E4SuiteFailingWriter
{
    private $real;
    public function __construct(AllocationDecisionRepository $r) { $this->real = $r; }
    public function record(array $d): int
    {
        if (!empty($d['id_assignment'])) { throw new \RuntimeException('injected'); }

        return $this->real->record($d);
    }
    public function count(): int { return $this->real->count(); }
    public function tableExists(): bool { return $this->real->tableExists(); }
}

$id = $build();
$rolled = (new OperationalAllocationService(null, null, null,
    new E4SuiteFailingWriter(new AllocationDecisionRepository())))->allocateOrderLine($id, true);
$check('a failure after the insert rolls the assignment away', $activeFor($id) === 0,
    'active=' . $activeFor($id));
$check('and nothing committed', $rolled['id_assignment'] === 0, $rolled['outcome']);
$check('while the refusal survives as evidence',
    (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`
        WHERE `id_ts_allocation_opportunity` = ' . $id) > 0);

/* ── 5. two processes, one line ──────────────────────────────────────────── */

$id = $build();
$race = $tool('e4-race.php', '--opportunity=' . $id);
$check('a two-process race leaves exactly one assignment',
    strpos($race, 'PASS — exactly one') !== false,
    trim((string) strrchr($race, "\n")));

/* ── 6. two lines, one unit ──────────────────────────────────────────────── */

$fixture('--destroy');
$fixture('--create --coops=1 --stock=1 --quantity=1');
$fixture('--extra-order --quantity=1');
$two = array_column((array) $db->executeS('SELECT `id_ts_allocation_opportunity` id
    FROM `' . $p . 'ts_allocation_opportunity` ORDER BY id DESC LIMIT 2'), 'id');
sort($two);
Configuration::updateValue(OperationalAllocationGate::CFG_PILOT, implode(',', $two));

$oversell = $tool('e4-oversell.php', '--a=' . (int) $two[0] . ' --b=' . (int) $two[1]);
preg_match('/committed allocations against 1 unit: (\d+)/', $oversell, $m);
$check('one unit of stock takes exactly one allocation',
    isset($m[1]) && (int) $m[1] === 1, 'committed=' . ($m[1] ?? '?'));

/* ── 7. stale winner ─────────────────────────────────────────────────────── */

$id = $build();
$stale = $tool('e4-stale.php', '--opportunity=' . $id);
$check('a withdrawn winner cannot commit, and a fresh snapshot decides',
    strpos($stale, 'PASS —') !== false, trim((string) strrchr($stale, "\n")));

/* ── 8. a policy that is not the approved one cannot write ───────────────── */

$id = $build();

/* Same class, same version, DIFFERENT parameters — so a different identity.
   This is the shape a real drift takes: somebody edits a threshold and the
   allocator keeps running under a name the owner approved for something else. */
$drifted = new \Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy([
    'cold_start_threshold' => 7,
]);

$out = (new OperationalAllocationService(null, null, null, null, $drifted))
    ->allocateOrderLine($id, true);

$check('a drifted policy identity refuses to allocate',
    $out['id_assignment'] === 0 && $activeFor($id) === 0,
    $out['outcome'] . ' assignment=' . $out['id_assignment']);
$check('and says the fingerprint is why',
    in_array('REFUSED.POLICY_IDENTITY_DRIFTED', $out['reasons'], true),
    implode('|', array_slice($out['reasons'], 0, 2)));
$check('the approved identity is still the frozen one',
    OperationalAllocationService::APPROVED_POLICY_IDENTITY
        === 'solidarity-v1-offline-1/1743361d8a95');

/* ── 9. the retry is bounded ─────────────────────────────────────────────── */

$id = $build();
$bounded = (new OperationalAllocationService(null, null, null,
    new E4SuiteFailingWriter(new AllocationDecisionRepository())))->allocateOrderLine($id, true);

/* A permanently failing commit must stop, not grind. Three attempts is the
   approved bound; the assertion is on the exact number, because "a few" is
   how an unbounded loop describes itself before it is measured. */
$check('a permanently failing commit stops at the bound',
    $bounded['attempts'] === OperationalAllocationService::MAX_ATTEMPTS,
    'attempts=' . $bounded['attempts'] . ' bound=' . OperationalAllocationService::MAX_ATTEMPTS);
$check('and the bound is small enough to be a bound',
    OperationalAllocationService::MAX_ATTEMPTS >= 2
        && OperationalAllocationService::MAX_ATTEMPTS <= 5,
    (string) OperationalAllocationService::MAX_ATTEMPTS);
$check('it reports exhaustion rather than pretending to succeed',
    $bounded['outcome'] === 'retry_exhausted', $bounded['outcome']);
$check('and every attempt left the line unheld', $activeFor($id) === 0);
/* ── restore the safe default ────────────────────────────────────────────── */

foreach (OperationalAllocationGate::safeDefaults() as $k => $v) {
    Configuration::updateValue($k, $v);
}

printf("\n  Assertions: %d   Passed: %d   Failed: %d\n", $passed + $failed, $passed, $failed);
printf("  RESULT: %s\n", $failed === 0 ? 'ALL PASSED' : 'FAILED');

exit($failed === 0 ? 0 : 1);
