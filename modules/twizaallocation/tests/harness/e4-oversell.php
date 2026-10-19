<?php
/**
 * P17-E4 §32/§V — two order lines, one unit of stock, released together.
 *
 * The active-line index cannot help here: these are DIFFERENT lines, so both
 * commits are legal as far as assignment uniqueness is concerned. What is
 * being measured is whether governed availability is re-read late enough, and
 * whether two allocations can both be made against the same last unit.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$root = '/home/u811419378/domains/twiza.pro/public_html';
$opts = getopt('', ['worker', 'opportunity:', 'at:', 'a:', 'b:']);

if (isset($opts['worker'])) {
    require $root . '/config/config.inc.php';
    require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

    while (microtime(true) < (float) $opts['at']) { /* spin to the instant */ }

    $r = (new \Twiza\Allocation\Application\Allocation\OperationalAllocationService())
        ->allocateOrderLine((int) $opts['opportunity'], true);

    echo json_encode(['opportunity' => (int) $opts['opportunity'], 'outcome' => $r['outcome'],
        'assignment' => $r['id_assignment'], 'coop' => $r['selected']]) . "\n";

    exit(0);
}

require $root . '/config/config.inc.php';
require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

$db = Db::getInstance();
$p = _DB_PREFIX_;
$a = (int) ($opts['a'] ?? 0);
$b = (int) ($opts['b'] ?? 0);

if ($a <= 0 || $b <= 0) { exit("--a=<opportunity> --b=<opportunity> required\n"); }

$sellableFor = static function () use ($db, $p): array {
    $out = [];
    foreach ((array) $db->executeS('SELECT bt.`id_ts_cooperative_snapshot` c,
            SUM(mv.`quantity_delta`) q
        FROM `' . $p . 'ts_stock_movement` mv
        INNER JOIN `' . $p . 'ts_stock_batch` bt ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
        WHERE bt.`code` LIKE "TEST-E4-%" GROUP BY bt.`id_ts_cooperative_snapshot`') as $r) {
        $out[(int) $r['c']] = (int) $r['q'];
    }

    return $out;
};

printf("stock before: %s\n", json_encode($sellableFor()));

$at = microtime(true) + 2.0;
$procs = $pipes = $lines = [];

foreach ([$a, $b] as $i => $opportunity) {
    $cmd = sprintf('%s %s --worker --opportunity=%d --at=%.6f',
        escapeshellarg(PHP_BINARY), escapeshellarg(__FILE__), $opportunity, $at);
    $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
}

foreach ($procs as $i => $proc) {
    $lines[] = trim((string) stream_get_contents($pipes[$i][1]))
        ?: ('(none) ' . substr(trim((string) stream_get_contents($pipes[$i][2])), 0, 160));
    fclose($pipes[$i][1]); fclose($pipes[$i][2]); proc_close($proc);
}

echo "\nresults:\n";
foreach ($lines as $l) { echo '  ' . $l . "\n"; }

$committed = (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`
    WHERE `id_ts_allocation_opportunity` IN (' . $a . ',' . $b . ')
      AND `outcome` IN ("selected", "single_eligible")');

$assignments = (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment` a
    INNER JOIN `' . $p . 'ts_allocation_opportunity` o ON o.`id_order_detail` = a.`id_order_detail`
    WHERE o.`id_ts_allocation_opportunity` IN (' . $a . ',' . $b . ')
      AND a.`active_line_key` IS NOT NULL');

printf("\nstock after : %s\n", json_encode($sellableFor()));
printf("committed allocations against 1 unit: %d\n", $committed);
printf("active assignments                  : %d\n", $assignments);
printf("stock movements created by allocation: %d\n", (int) $db->getValue(
    'SELECT COUNT(*) FROM `' . $p . 'ts_stock_movement` mv
     INNER JOIN `' . $p . 'ts_stock_batch` bt ON bt.`id_ts_stock_batch` = mv.`id_ts_stock_batch`
     WHERE bt.`code` LIKE "TEST-E4-%" AND mv.`movement_type` <> "opening_in"'));

exit(0);
