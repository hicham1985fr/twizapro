<?php
/**
 * TWIZA Solidarity — a reversible fixture for the authenticated smoke test.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  RUN IT, DO THE SMOKE TEST, RUN IT AGAIN WITH `remove`. NOTHING IS     │
 * │  LEFT BEHIND, AND NOTHING IS CREATED UNTIL YOU ASK FOR IT.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS IS NOT DONE AUTOMATICALLY
 *
 * The fixture is an extra `order_history` row in a governed cancellation state.
 * On a live store an operator opening that order would see a cancellation line
 * that no colleague made, and might act on it. So it exists only while somebody
 * is deliberately looking at it.
 *
 * WHAT IT DOES NOT TOUCH
 *
 * `orders.current_state` is NOT changed, so the order's actual status is
 * exactly what it was. No customer is contacted, no e-mail is sent (the row is
 * inserted directly rather than through OrderHistory::addWithemail), no stock
 * moves and no real cancellation happens.
 *
 *   php cli/smoke-fixture.php create [id_order]
 *   php cli/smoke-fixture.php status
 *   php cli/smoke-fixture.php remove
 *
 * @license Proprietary
 */

define('_PS_ADMIN_DIR_', dirname(__DIR__, 3) . '/adminstationa');
require dirname(__DIR__, 3) . '/config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizasolidarity/twizasolidarity.php';

use Twiza\Solidarity\Application\Outcome\CancellationDecisionService;
use Twiza\Solidarity\Domain\Reason\CancellationReason;
use Twiza\Solidarity\Infrastructure\Persistence\OutcomeDecisionRepository;

$db = Db::getInstance();
$prefix = _DB_PREFIX_;

/* The fixture is recognised by its marker: state governed, employee 0, and a
   decision log entry is the only other thing it can leave behind. The marker
   is the configuration key below, so `remove` never guesses. */
$markerKey = 'TS_SMOKE_FIXTURE_EVENT';

$mode = $argv[1] ?? 'status';

$existing = (int) Configuration::get($markerKey);

if ($mode === 'create') {
    if ($existing > 0) {
        printf("A fixture already exists: event #%d. Run `remove` first.\n", $existing);
        exit(1);
    }

    $idOrder = isset($argv[2]) ? (int) $argv[2]
        : (int) $db->getValue('SELECT `id_order` FROM `' . $prefix . 'orders` ORDER BY `id_order` DESC');

    if ($idOrder <= 0) {
        echo "No order to attach the fixture to.\n";
        exit(1);
    }

    $state = CancellationReason::statesRequiringCapture()[1] ?? 17;

    $db->insert('order_history', [
        'id_employee' => 0,
        'id_order' => $idOrder,
        'id_order_state' => $state,
        'date_add' => pSQL(date('Y-m-d H:i:s')),
    ]);

    $idEvent = (int) $db->Insert_ID();
    Configuration::updateValue($markerKey, $idEvent);

    $service = new CancellationDecisionService();

    printf("\nFixture created.\n\n");
    printf("  order            #%d\n", $idOrder);
    printf("  history event    #%d\n", $idEvent);
    printf("  state            %d\n", $state);
    printf("  needs evidence   %s\n", $service->needsEvidence($idEvent) ? 'YES' : 'no');
    printf("  current_state    UNCHANGED (%s)\n",
        (string) $db->getValue('SELECT `current_state` FROM `' . $prefix . 'orders`
            WHERE `id_order` = ' . $idOrder));
    printf("\n  Open:  Orders → order #%d → scroll to \"Cancellation evidence\"\n\n", $idOrder);

    exit(0);
}

if ($mode === 'remove') {
    if ($existing <= 0) {
        echo "No fixture is recorded. Nothing to remove.\n";
        exit(0);
    }

    $decisions = new OutcomeDecisionRepository();
    $before = $decisions->count();

    $db->execute('DELETE FROM `' . $prefix . 'ts_order_outcome_decision`
        WHERE `id_order_history` = ' . $existing);
    $db->execute('DELETE FROM `' . $prefix . 'order_history`
        WHERE `id_order_history` = ' . $existing);

    Configuration::deleteByName($markerKey);

    $eventsLeft = (int) $db->getValue('SELECT COUNT(*) FROM `' . $prefix . 'order_history`
        WHERE `id_order_history` = ' . $existing);

    printf("\nFixture removed.\n\n");
    printf("  decisions deleted   %d\n", $before - $decisions->count());
    printf("  history rows left   %d  %s\n", $eventsLeft, $eventsLeft === 0 ? '(clean)' : '*** RESIDUE ***');
    printf("  decision log now    %d rows\n\n", $decisions->count());

    exit($eventsLeft === 0 ? 0 : 1);
}

$service = new CancellationDecisionService();
$era = $service->outstandingByEra();

printf("\n  fixture             %s\n", $existing > 0 ? '#' . $existing : 'none');
printf("  activated at        %s\n", (string) $service->activatedAt());
printf("  governed pending    %d\n", count($era['governed']));
printf("  historical pending  %d\n", count($era['historical']));
printf("  decisions recorded  %d\n\n", (new OutcomeDecisionRepository())->count());
