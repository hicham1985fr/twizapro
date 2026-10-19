<?php
/**
 * P17-E4 §51/§53 — failure injection and rollback.
 *
 * The assignment is inserted, then the provenance write fails. Everything in
 * that transaction must disappear together: an assignment with no decision
 * row would be an allocation nobody can explain, and the refusal recorded
 * afterwards is the evidence the rollback happened at all.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$root = '/home/u811419378/domains/twiza.pro/public_html';
require $root . '/config/config.inc.php';
require_once $root . '/modules/twizasolidarity/twizasolidarity.php';
require_once $root . '/modules/twizaallocation/twizaallocation.php';

use Twiza\Allocation\Application\Allocation\OperationalAllocationService;
use Twiza\Allocation\Infrastructure\Persistence\AllocationDecisionRepository;

$opts = getopt('', ['opportunity:']);
$idOpportunity = (int) ($opts['opportunity'] ?? 0);

if ($idOpportunity <= 0) { exit("--opportunity=<id> required\n"); }

/** Fails the committed write, lets the refusal audit through. */
final class FailsTheCommit
{
    private $real;
    public $attempts = 0;
    public $refusalsRecorded = 0;

    public function __construct(AllocationDecisionRepository $real) { $this->real = $real; }

    public function record(array $decision): int
    {
        $this->attempts++;

        if (!empty($decision['id_assignment'])) {
            throw new \RuntimeException('injected failure after the assignment insert');
        }

        $this->refusalsRecorded++;

        return $this->real->record($decision);
    }

    public function count(): int { return $this->real->count(); }
    public function tableExists(): bool { return $this->real->tableExists(); }
}

$db = Db::getInstance();
$p = _DB_PREFIX_;
$line = (int) $db->getValue('SELECT `id_order_detail` FROM `' . $p . 'ts_allocation_opportunity`
    WHERE `id_ts_allocation_opportunity` = ' . $idOpportunity);

$before = [
    'assignments' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`'),
    'active' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`
        WHERE `active_line_key` = ' . $line),
    'decisions' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`'),
];

printf("before: assignments=%d active=%d decisions=%d\n",
    $before['assignments'], $before['active'], $before['decisions']);

$stub = new FailsTheCommit(new AllocationDecisionRepository());
$result = (new OperationalAllocationService(null, null, null, $stub))
    ->allocateOrderLine($idOpportunity, true);

$after = [
    'assignments' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`'),
    'active' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_order_line_assignment`
        WHERE `active_line_key` = ' . $line),
    'decisions' => (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`'),
];

printf("\noutcome    : %s\n", $result['outcome']);
printf("attempts   : %d (writer called %d times, %d refusals recorded)\n",
    $result['attempts'], $stub->attempts, $stub->refusalsRecorded);
printf("reasons    : %s\n", implode(' | ', array_slice($result['reasons'], 0, 4)));
printf("\nafter : assignments=%d active=%d decisions=%d\n",
    $after['assignments'], $after['active'], $after['decisions']);

$noAssignment = $after['assignments'] === $before['assignments'] && $after['active'] === 0;
$refusalKept = $after['decisions'] > $before['decisions'];
$committedNone = (int) $db->getValue('SELECT COUNT(*) FROM `' . $p . 'ts_allocation_decision`
    WHERE `id_order_detail` = ' . $line . ' AND `outcome` IN ("selected","single_eligible")') === 0;

printf("\nassignment rolled away : %s\n", $noAssignment ? 'yes' : 'NO — partial state');
printf("refusal survived       : %s\n", $refusalKept ? 'yes' : 'no');
printf("fairness history       : %s\n", $committedNone ? 'unchanged' : 'INFLATED');

$pass = $noAssignment && $refusalKept && $committedNone;
printf("\n%s\n", $pass
    ? 'PASS — nothing partial survived, and the refusal is on the record'
    : 'FAIL');

exit($pass ? 0 : 1);
