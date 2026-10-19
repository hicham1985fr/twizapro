<?php
/**
 * TWIZA Solidarity — P17-E4 operational allocator, development driver.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  php cli/allocation-operational.php --opportunity=<id> --dry-run       │
 * │  php cli/allocation-operational.php --opportunity=<id> --commit        │
 * │                                                                        │
 * │  --dry-run is the default. --commit must be typed, and even then the   │
 * │  kill switch and the pilot scope both have to be open.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * This is NOT the shadow CLI and must never be used as one. Shadow records
 * what a policy would have chosen; this makes a choice authoritative. They
 * write to different tables for that reason.
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This tool is CLI-only.\n");
}

require dirname(__DIR__, 3) . '/config/config.inc.php';
require_once dirname(__DIR__) . '/twizasolidarity.php';

use Twiza\Solidarity\Application\Allocation\Inputs;
use Twiza\Solidarity\Application\Allocation\OperationalAllocationService;
use Twiza\Solidarity\Domain\Allocation\OperationalAllocationGate;
use Twiza\Solidarity\Domain\Allocation\OperationalOutcome;
use Twiza\Solidarity\Infrastructure\Persistence\AllocationDecisionRepository;

$opts = getopt('', ['opportunity:', 'dry-run', 'commit', 'lang:', 'status']);

$service = new OperationalAllocationService();
/* The assignment ledger is the partner core's: counted through the port
   (ADR-343). -1 says nobody answered — never a zero nobody measured. */
$assignments = new class {
    public function count(): int
    {
        $inputs = Inputs::provider();
        $counts = $inputs === null ? null : $inputs->assignmentCounts();

        return $counts === null ? -1 : (int) ($counts['total'] ?? 0);
    }
};
$decisions = new AllocationDecisionRepository();

$enabled = Configuration::get(OperationalAllocationGate::CFG_ENABLED);
$pilot = Configuration::get(OperationalAllocationGate::CFG_PILOT);

if (isset($opts['status'])) {
    printf("operational gate  : %s\n",
        OperationalAllocationGate::isEnabled($enabled) ? 'ENABLED' : 'off (default)');
    printf("pilot scope       : %s\n", $pilot === '' || $pilot === false
        ? '(empty — admits nobody)'
        : (OperationalAllocationGate::pilotIsUnbounded($pilot)
            ? 'ALL OPPORTUNITIES'
            : implode(',', OperationalAllocationGate::pilotIds($pilot))));
    printf("policy identity   : %s\n", OperationalAllocationService::APPROVED_POLICY_IDENTITY);
    printf("active assignments: %d\n", $assignments->count());
    printf("decisions recorded: %d\n", $decisions->count());

    exit(0);
}

$idOpportunity = isset($opts['opportunity']) ? (int) $opts['opportunity'] : 0;

if ($idOpportunity <= 0) {
    exit("Usage: --opportunity=<id> [--commit|--dry-run] [--lang=2] | --status\n");
}

/* Committing is opt-in. A typo lands on the safe side. */
$commit = isset($opts['commit']) && !isset($opts['dry-run']);
$lang = isset($opts['lang']) ? (int) $opts['lang'] : 2;

$before = ['assignments' => $assignments->count(), 'decisions' => $decisions->count()];

printf("\n%s  opportunity %d\n", $commit ? '=== COMMIT ===' : '--- DRY RUN ---', $idOpportunity);

$result = $service->allocateOrderLine($idOpportunity, $commit, $lang);

printf("outcome        : %s\n", $result['outcome']);
printf("gate           : %s\n", $result['gate']);
printf("candidates     : %d seen, %d eligible\n", $result['candidates'], $result['eligible']);
printf("competitive    : %s\n", $result['competitive'] ? 'yes' : 'no');
printf("selected       : %s (offer %s)\n",
    $result['selected'] === null ? '—' : (string) $result['selected'],
    $result['selected_offer'] === null ? '—' : (string) $result['selected_offer']);
printf("assignment     : %s\n", $result['id_assignment'] > 0 ? (string) $result['id_assignment'] : '— none');
printf("attempts       : %d of %d\n", $result['attempts'], OperationalAllocationService::MAX_ATTEMPTS);
printf("snapshot       : %s\n", $result['snapshot_fingerprint']);
printf("committed      : %s\n", OperationalOutcome::isCommitted($result['outcome']) ? 'YES' : 'no');
printf("reasons        : %s\n", implode(' | ', $result['reasons']));

$after = ['assignments' => $assignments->count(), 'decisions' => $decisions->count()];

printf("\nassignments %d -> %d   decisions %d -> %d\n",
    $before['assignments'], $after['assignments'],
    $before['decisions'], $after['decisions']);

if (!$commit && $after !== $before) {
    printf("\n!! DRY RUN WROTE SOMETHING. This is a defect, not a warning.\n");

    exit(2);
}

exit(0);
