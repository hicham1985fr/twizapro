<?php
/**
 * P17-E4 §50 — the mandatory stale-winner test.
 *
 * A snapshot is taken while A and B are both eligible. A is then withdrawn.
 * The allocator is handed the now-stale snapshot, which still names A as the
 * winner, and must NOT commit it — and must not silently promote B from that
 * stale ordering either. It has to rebuild and let the same policy decide on
 * facts that have caught up.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$root = '/home/u811419378/domains/twiza.pro/public_html';
require $root . '/config/config.inc.php';
require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

use Twiza\Allocation\Application\Allocation\CandidateMaterialiser;
use Twiza\Allocation\Application\Allocation\OperationalAllocationService;

$opts = getopt('', ['opportunity:']);
$idOpportunity = (int) ($opts['opportunity'] ?? 0);

if ($idOpportunity <= 0) { exit("--opportunity=<id> required\n"); }

$db = Db::getInstance();
$p = _DB_PREFIX_;

/** A materialiser that hands out a snapshot from before the world moved. */
final class StaleThenFresh
{
    private $stale;
    private $real;
    public $calls = 0;

    public function __construct($stale, $real)
    {
        $this->stale = $stale;
        $this->real = $real;
    }

    public function forOpportunity(int $id, int $lang = 2)
    {
        $this->calls++;

        /* Only the FIRST attempt sees the past. */
        return $this->calls === 1 ? $this->stale : $this->real->forOpportunity($id, $lang);
    }
}

$real = new CandidateMaterialiser();
$stale = $real->forOpportunity($idOpportunity, 2);

if ($stale === null) { exit("no snapshot\n"); }

$names = [];
foreach ($stale->eligible() as $c) { $names[] = $c->cooperativeId(); }
printf("snapshot taken while eligible: %s\n", implode(', ', $names));

if (count($names) < 2) { exit("needs two eligible cooperatives to be meaningful\n"); }

/* Ask the policy who it would pick, so we know which one to withdraw. */
$preview = (new OperationalAllocationService())->allocateOrderLine($idOpportunity, false);
$winner = (int) $preview['selected'];
printf("policy would choose: %d\n", $winner);

$offer = (int) $db->getValue('SELECT `id_ts_cooperative_product_offer`
    FROM `' . $p . 'ts_cooperative_product_offer` WHERE `id_ts_cooperative` = ' . $winner);

/* ── the world moves ─────────────────────────────────────────────────── */
$db->execute('UPDATE `' . $p . 'ts_cooperative_product_offer`
    SET `active` = 0 WHERE `id_ts_cooperative_product_offer` = ' . $offer);
printf("withdrew offer %d — cooperative %d is no longer eligible\n", $offer, $winner);

$stub = new StaleThenFresh($stale, $real);
$service = new OperationalAllocationService($stub);

$result = $service->allocateOrderLine($idOpportunity, true);

printf("\noutcome    : %s\n", $result['outcome']);
printf("selected   : %s\n", $result['selected'] === null ? '—' : (string) $result['selected']);
printf("assignment : %d\n", $result['id_assignment']);
printf("attempts   : %d  (materialiser called %d times)\n", $result['attempts'], $stub->calls);
printf("reasons    : %s\n", implode(' | ', $result['reasons']));

/* ── restore ─────────────────────────────────────────────────────────── */
$db->execute('UPDATE `' . $p . 'ts_cooperative_product_offer`
    SET `active` = 1 WHERE `id_ts_cooperative_product_offer` = ' . $offer);

$held = (int) $db->getValue('SELECT `id_ts_cooperative` FROM `' . $p . 'ts_order_line_assignment`
    WHERE `active_line_key` = ' . (int) $db->getValue(
        'SELECT `id_order_detail` FROM `' . $p . 'ts_allocation_opportunity`
          WHERE `id_ts_allocation_opportunity` = ' . $idOpportunity));

printf("\nline is held by: %s\n", $held > 0 ? (string) $held : 'nobody');

$pass = $held !== $winner && $stub->calls >= 2;
printf("\n%s\n", $pass
    ? 'PASS — the withdrawn winner did not commit, and a fresh snapshot decided'
    : 'FAIL — stale winner committed, or no recompute happened');

exit($pass ? 0 : 1);
