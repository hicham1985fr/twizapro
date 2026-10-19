<?php
/**
 * P17-E4 — the scarcity race, repeated, as a mutation target.
 *
 * One race can serialise by luck. This runs several, because the question
 * "does removing the row lock permit an oversell" is a question about
 * interleavings, and a single sample cannot answer it.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$root = '/home/u811419378/domains/twiza.pro/public_html';
require $root . '/config/config.inc.php';
require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

use Twiza\Allocation\Domain\Allocation\OperationalAllocationGate;

$db = Db::getInstance();
$p = _DB_PREFIX_;
$tools = __DIR__;
$rounds = (int) (getopt('', ['rounds:'])['rounds'] ?? 6);
$failed = 0;
$passed = 0;

$run = static function (string $file, string $args) use ($tools): string {
    $d = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tools . '/' . $file)
        . ' ' . $args, $d, $pipes);
    if (!is_resource($proc)) { return ''; }
    $out = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);

    return $out;
};

Configuration::updateValue(OperationalAllocationGate::CFG_ENABLED, '1');

for ($i = 1; $i <= $rounds; $i++) {
    $run('e4-fixtures.php', '--destroy');
    $run('e4-fixtures.php', '--create --coops=1 --stock=1 --quantity=1');
    $run('e4-fixtures.php', '--extra-order --quantity=1');

    $two = array_column((array) $db->executeS('SELECT `id_ts_allocation_opportunity` id
        FROM `' . $p . 'ts_allocation_opportunity` ORDER BY id DESC LIMIT 2'), 'id');
    sort($two);
    Configuration::updateValue(OperationalAllocationGate::CFG_PILOT, implode(',', $two));

    $out = $run('e4-oversell.php', '--a=' . (int) $two[0] . ' --b=' . (int) $two[1]);
    preg_match('/committed allocations against 1 unit: (\d+)/', $out, $m);
    $committed = isset($m[1]) ? (int) $m[1] : -1;

    if ($committed === 1) {
        $passed++;
        printf("  PASS  round %d — one unit, one allocation\n", $i);
    } else {
        $failed++;
        printf("  FAIL  round %d — one unit took %d allocations\n", $i, $committed);
    }
}

foreach (OperationalAllocationGate::safeDefaults() as $k => $v) {
    Configuration::updateValue($k, $v);
}

printf("\n  Assertions: %d   Passed: %d   Failed: %d\n", $rounds, $passed, $failed);
printf("  RESULT: %s\n", $failed === 0 ? 'ALL PASSED' : 'FAILED');

exit($failed === 0 ? 0 : 1);
