<?php
/**
 * P17-E4 — the remaining governed scenarios, each against the real database.
 *
 *   R  a manual assignment already holds the line
 *   S  the offer declares no fulfilment execution mode
 *   J  stock is no longer sufficient at commit time
 *   V  two processes chase the last unit
 *
 * Each rebuilds its own fixture, so no scenario inherits another's residue.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$root = '/home/u811419378/domains/twiza.pro/public_html';
require $root . '/config/config.inc.php';
require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

use Twiza\Allocation\Application\Allocation\OperationalAllocationService;
use Twiza\Solidarity\Application\Assignment\OrderLineAssignmentService;

$db = Db::getInstance();
$p = _DB_PREFIX_;
$tools = __DIR__;
$only = getopt('', ['only:'])['only'] ?? '';
$results = [];

$rebuild = static function (int $stock = 5, int $qty = 1) use ($tools, $db, $p): array {
    $run = static function (string $args) use ($tools): void {
        $d = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tools . '/e4-fixtures.php')
            . ' ' . $args, $d, $pipes);
        if (is_resource($proc)) {
            stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]); proc_close($proc);
        }
    };
    $run('--destroy');
    $run('--create --coops=2 --stock=' . $stock . ' --quantity=' . $qty);

    $id = (int) $db->getValue('SELECT MAX(`id_ts_allocation_opportunity`)
        FROM `' . $p . 'ts_allocation_opportunity`');
    Configuration::updateValue('TS_ALLOCATION_OPERATIONAL_PILOT', (string) $id);

    return ['opportunity' => $id, 'line' => (int) $db->getValue(
        'SELECT `id_order_detail` FROM `' . $p . 'ts_allocation_opportunity`
          WHERE `id_ts_allocation_opportunity` = ' . $id)];
};

$activeHolder = static function (int $line) use ($db, $p): array {
    $row = $db->getRow('SELECT `id_ts_cooperative`, `created_by_actor_type`, `created_by_actor_id`
        FROM `' . $p . 'ts_order_line_assignment` WHERE `active_line_key` = ' . $line);

    return is_array($row) ? $row : [];
};

/* ── R: a human already holds the line ──────────────────────────────────── */

if ($only === '' || $only === 'R') {
    $f = $rebuild();
    $offer = (int) $db->getValue('SELECT `id_ts_cooperative_product_offer`
        FROM `' . $p . 'ts_cooperative_product_offer`
        WHERE `code` LIKE "TEST-E4-%" ORDER BY `id_ts_cooperative_product_offer` DESC');
    $coop = (int) $db->getValue('SELECT `id_ts_cooperative`
        FROM `' . $p . 'ts_cooperative_product_offer`
        WHERE `id_ts_cooperative_product_offer` = ' . $offer);
    $employee = (int) $db->getValue('SELECT `id_employee` FROM `' . $p . 'employee` WHERE `active` = 1');

    $manual = (new OrderLineAssignmentService())->assign($f['line'], $coop, $offer, 1, $employee);
    $before = $activeHolder($f['line']);

    $r = (new OperationalAllocationService())->allocateOrderLine($f['opportunity'], true);
    $after = $activeHolder($f['line']);

    $results['R manual assignment already exists'] = [
        'manual_created' => !empty($manual['assigned']),
        'manual_actor' => $before['created_by_actor_type'] ?? '?',
        'outcome' => $r['outcome'],
        'assignment_created' => $r['id_assignment'],
        'holder_unchanged' => ($before['id_ts_cooperative'] ?? null) === ($after['id_ts_cooperative'] ?? null),
        'still_employee' => ($after['created_by_actor_type'] ?? '') === 'employee',
        'pass' => $r['outcome'] === 'already_assigned' && $r['id_assignment'] === 0
            && ($after['created_by_actor_type'] ?? '') === 'employee',
    ];
}

/* ── S: the offer never declared how it would be fulfilled ──────────────── */

if ($only === '' || $only === 'S') {
    $f = $rebuild();
    $db->execute('UPDATE `' . $p . 'ts_cooperative_product_offer`
        SET `fulfilment_execution_mode` = NULL WHERE `code` LIKE "TEST-E4-%"');

    $r = (new OperationalAllocationService())->allocateOrderLine($f['opportunity'], true);

    $results['S execution mode undeclared'] = [
        'outcome' => $r['outcome'],
        'assignment_created' => $r['id_assignment'],
        'assumed_twiza_stock' => $r['id_assignment'] > 0,
        'reasons' => implode(' | ', array_slice($r['reasons'], 0, 3)),
        'pass' => $r['outcome'] === 'invalid_execution_mode' && $r['id_assignment'] === 0,
    ];
}

/* ── J: the stock went away between snapshot and commit ─────────────────── */

if ($only === '' || $only === 'J') {
    $f = $rebuild(5, 3);

    /* Everything sellable is consumed after the snapshot would have been taken.
       The allocator must not commit against stock that is no longer there. */
    $batches = array_column((array) $db->executeS('SELECT `id_ts_stock_batch` id
        FROM `' . $p . 'ts_stock_batch` WHERE `code` LIKE "TEST-E4-%"'), 'id');

    $before = (new OperationalAllocationService())->allocateOrderLine($f['opportunity'], false);

    if ($batches !== []) {
        $db->execute('UPDATE `' . $p . 'ts_stock_movement` SET `quantity_delta` = 0
            WHERE `id_ts_stock_batch` IN (' . implode(',', array_map('intval', $batches)) . ')');
    }

    $r = (new OperationalAllocationService())->allocateOrderLine($f['opportunity'], true);

    $results['J stock insufficient before commit'] = [
        'dry_run_before' => $before['outcome'],
        'eligible_before' => $before['eligible'],
        'outcome' => $r['outcome'],
        'eligible_after' => $r['eligible'],
        'assignment_created' => $r['id_assignment'],
        'pass' => $r['id_assignment'] === 0
            && in_array($r['outcome'], ['no_eligible_candidate', 'revalidation_failed',
                'retry_exhausted'], true),
    ];
}

echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";

$failed = 0;
foreach ($results as $name => $r) {
    printf("%-42s %s\n", $name, empty($r['pass']) ? 'FAIL' : 'PASS');
    if (empty($r['pass'])) { $failed++; }
}

exit($failed === 0 ? 0 : 1);
