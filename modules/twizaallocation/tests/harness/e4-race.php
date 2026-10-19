<?php
/**
 * P17-E4 concurrency gate — two independent OS processes, one order line.
 *
 * Not two sequential calls, and not two mocks. Two real PHP processes with
 * their own database connections, released at the same wall-clock instant, so
 * the interleaving is the operating system's choice rather than the test's.
 *
 * Usage:
 *   php e4-race.php --worker --opportunity=<id> --at=<unix micro>   (internal)
 *   php e4-race.php --opportunity=<id>                              (the race)
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$root = '/home/u811419378/domains/twiza.pro/public_html';
$opts = getopt('', ['worker', 'opportunity:', 'at:', 'workers:']);
$idOpportunity = (int) ($opts['opportunity'] ?? 0);

if ($idOpportunity <= 0) { exit("--opportunity=<id> required\n"); }

/* ── worker ─────────────────────────────────────────────────────────────── */

if (isset($opts['worker'])) {
    require $root . '/config/config.inc.php';
    require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

    $at = (float) ($opts['at'] ?? 0);

    /* Spin to the agreed instant. usleep would be kinder to the CPU and much
       less precise, and precision is the whole point: the two processes must
       be inside the transaction together. */
    while (microtime(true) < $at) {
        /* deliberately tight */
    }

    $started = microtime(true);

    try {
        $r = (new \Twiza\Allocation\Application\Allocation\OperationalAllocationService())
            ->allocateOrderLine($idOpportunity, true);
        echo json_encode(['pid' => getmypid(), 'outcome' => $r['outcome'],
            'assignment' => $r['id_assignment'], 'selected' => $r['selected'],
            'attempts' => $r['attempts'],
            'ms' => round((microtime(true) - $started) * 1000, 1)]) . "\n";
    } catch (\Throwable $t) {
        echo json_encode(['pid' => getmypid(), 'outcome' => 'THREW',
            'error' => get_class($t) . ': ' . $t->getMessage()]) . "\n";
    }

    exit(0);
}

/* ── the race ───────────────────────────────────────────────────────────── */

require $root . '/config/config.inc.php';
require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

$db = Db::getInstance();
$p = _DB_PREFIX_;
$workers = max(2, (int) ($opts['workers'] ?? 2));

$line = (int) $db->getValue('SELECT `id_order_detail` FROM `' . $p . 'ts_allocation_opportunity`
    WHERE `id_ts_allocation_opportunity` = ' . $idOpportunity);

$before = [
    'active' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`
        WHERE `active_line_key` = ' . $line),
    'assignments' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`
        WHERE `id_order_detail` = ' . $line),
    'decisions' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`
        WHERE `id_order_detail` = ' . $line),
];

printf("line %d · before: active=%d assignments=%d decisions=%d\n",
    $line, $before['active'], $before['assignments'], $before['decisions']);

$at = microtime(true) + 2.0;
$procs = [];
$pipes = [];

for ($i = 0; $i < $workers; $i++) {
    $cmd = sprintf('%s %s --worker --opportunity=%d --at=%.6f',
        escapeshellarg(PHP_BINARY), escapeshellarg(__FILE__), $idOpportunity, $at);
    $descriptor = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $procs[$i] = proc_open($cmd, $descriptor, $pipes[$i]);
}

$results = [];

foreach ($procs as $i => $proc) {
    if (!is_resource($proc)) { continue; }
    $out = trim((string) stream_get_contents($pipes[$i][1]));
    $err = trim((string) stream_get_contents($pipes[$i][2]));
    fclose($pipes[$i][1]);
    fclose($pipes[$i][2]);
    proc_close($proc);
    $results[] = $out !== '' ? $out : ('(no output) ' . substr($err, 0, 200));
}

echo "\nworker results:\n";
foreach ($results as $line_) { echo '  ' . $line_ . "\n"; }

$after = [
    'active' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`
        WHERE `active_line_key` = ' . $line),
    'assignments' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`
        WHERE `id_order_detail` = ' . $line),
    'decisions' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`
        WHERE `id_order_detail` = ' . $line),
];

printf("\nafter: ACTIVE ASSIGNMENTS = %d   rows = %d   decisions = %d\n",
    $after['active'], $after['assignments'], $after['decisions']);

$committed = (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`
    WHERE `id_order_detail` = ' . $line . ' AND `outcome` IN ("selected", "single_eligible")');

printf("committed decisions (fairness history) = %d\n", $committed);
printf("\n%s\n", $after['active'] === 1 && $committed === 1
    ? 'PASS — exactly one authoritative assignment, one fairness event'
    : 'FAIL — active=' . $after['active'] . ' committed=' . $committed);

exit($after['active'] === 1 && $committed === 1 ? 0 : 1);
