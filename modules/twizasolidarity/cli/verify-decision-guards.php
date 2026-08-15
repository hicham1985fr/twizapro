<?php
/**
 * TWIZA Solidarity — behavioural verification of the decision service's guards.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHY THIS EXISTS OUTSIDE tests/run-tests.php                           │
 * │                                                                        │
 * │  That suite runs against `test_` stubs with no production database. It │
 * │  cannot drive a service whose guards need a real order history and a   │
 * │  real employee table, so those guards survive mutation there — not     │
 * │  because they are unheld, but because nothing DB-free reaches them.    │
 * │                                                                        │
 * │  Each guard below is exercised in ISOLATION: every earlier guard is    │
 * │  arranged to pass, so only the guard under test can reject. A test     │
 * │  that lets an earlier guard do the rejecting proves nothing about the  │
 * │  later one — which is exactly the mistake this file was written to     │
 * │  correct.                                                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Fixtures are created in `order_history` and removed before the result is
 * printed, so a failing assertion can never leave residue behind. No real
 * order is modified: the fixtures are additional history rows on an existing
 * order, and the order's own `current_state` is never touched.
 *
 * Output format matches the mutation harness's expectations.
 *
 * @license Proprietary
 */

define('_PS_ADMIN_DIR_', dirname(__DIR__, 3) . '/adminstationa');
require dirname(__DIR__, 3) . '/config/config.inc.php';
require_once _PS_MODULE_DIR_ . 'twizasolidarity/twizasolidarity.php';

use Twiza\Solidarity\Application\Outcome\CancellationDecisionService;
use Twiza\Solidarity\Domain\Reason\CancellationReason;
use Twiza\Solidarity\Domain\Reason\ReasonEvidenceKind;
use Twiza\Solidarity\Infrastructure\Persistence\OutcomeDecisionRepository;

$db = Db::getInstance();
$prefix = _DB_PREFIX_;

$passed = 0;
$failed = 0;
$fixtures = [];

$assert = static function ($condition, $label) use (&$passed, &$failed) {
    if ($condition) {
        ++$passed;

        return;
    }

    ++$failed;
    echo '    FAIL  ' . $label . "\n";
};

$service = new CancellationDecisionService();
$decisions = new OutcomeDecisionRepository();

$idEmployee = (int) $db->getValue(
    'SELECT `id_employee` FROM `' . $prefix . 'employee` WHERE `active` = 1 ORDER BY `id_employee`');
$idOrder = (int) $db->getValue('SELECT `id_order` FROM `' . $prefix . 'orders` ORDER BY `id_order`');

/**
 * Add a history row and remember it for cleanup.
 *
 * `id_employee` 0 marks it as system-made, which is also the honest value: no
 * employee performed this transition, a verification script did.
 */
$addEvent = static function (int $state, int $secondsAhead) use ($db, $idOrder, &$fixtures): int {
    $db->insert('order_history', [
        'id_employee' => 0,
        'id_order' => $idOrder,
        'id_order_state' => $state,
        'date_add' => pSQL(date('Y-m-d H:i:s', time() + $secondsAhead)),
    ]);

    $id = (int) $db->Insert_ID();
    $fixtures[] = $id;

    return $id;
};

$before = $decisions->count();

/* ── GUARD 1: the employee must exist and be active. ─────────────────────
   Arranged so EVERY earlier guard passes: the event exists, its state is
   governed, it is the order's latest, and the reason is available at this
   stage. The only thing wrong is the employee, so only that guard can
   reject — which is what makes removing it detectable. */
$governed = $addEvent(17, 5);

$assert($service->needsEvidence($governed),
    'the fixture event is genuinely awaiting evidence (so no earlier guard rejects)');

$nonexistent = $service->recordEmployeeDecision($governed,
    CancellationReason::CUSTOMER_UNREACHABLE, ReasonEvidenceKind::WORKFLOW_FACT, '', 999999);

$assert(!$nonexistent['recorded'], 'a non-existent employee is refused');
$assert($decisions->count() === $before, 'and no decision row was written');

$zero = $service->recordEmployeeDecision($governed,
    CancellationReason::CUSTOMER_UNREACHABLE, ReasonEvidenceKind::WORKFLOW_FACT, '', 0);

$assert(!$zero['recorded'], 'employee id 0 is refused');
$assert($decisions->count() === $before, 'and still no decision row was written');

/* The same call with a REAL employee must succeed — otherwise the two
   refusals above would prove only that the call never works. */
$valid = $service->recordEmployeeDecision($governed,
    CancellationReason::CUSTOMER_UNREACHABLE, ReasonEvidenceKind::WORKFLOW_FACT, '', $idEmployee);

$assert($valid['recorded'] && !$valid['duplicate'],
    'the identical call with a real employee succeeds');
$assert($decisions->count() === $before + 1, 'and writes exactly one decision');

/* ── GUARD 2: the state must be one the policy governs. ──────────────────
   A newer event, so it is the order's latest and the stale guard passes. */
$ungoverned = $addEvent(5, 10);

$wrongState = $service->recordEmployeeDecision($ungoverned,
    CancellationReason::CUSTOMER_UNREACHABLE, ReasonEvidenceKind::WORKFLOW_FACT, '', $idEmployee);

$assert(!$wrongState['recorded'], 'an ungoverned state accepts no decision');

/* ── GUARD 3: the event must not be superseded. ──────────────────────────
   `$governed` is now older than `$ungoverned`, so it is no longer latest. */
/* The reason/evidence pair matters here. CUSTOMER_REFUSED + CUSTOMER_STATEMENT
   would be rejected by the EVIDENCE guard — it names a party on MEDIUM
   evidence — so removing the stale guard would change nothing observable and
   the mutation would survive against a test that looked like it passed.

   INVALID_CONTACT + OPERATOR_OBSERVATION names nobody, needs no note and is
   available at any stage, so it is fully recordable. The only thing standing
   between it and the log is the staleness of the event. */
$staleCount = $decisions->count();

$stale = $service->recordEmployeeDecision($governed,
    CancellationReason::INVALID_CONTACT, ReasonEvidenceKind::OPERATOR_OBSERVATION, '', $idEmployee);

$assert(!$stale['recorded'], 'a superseded transition is refused');
$assert($decisions->count() === $staleCount, 'and writes nothing');

/* ── Cleanup BEFORE reporting, so a failure never leaves residue. ─────── */
$ids = implode(',', array_map('intval', $fixtures));

$db->execute('DELETE FROM `' . $prefix . 'ts_order_outcome_decision`
    WHERE `id_order_history` IN (' . $ids . ')');
$db->execute('DELETE FROM `' . $prefix . 'order_history` WHERE `id_order_history` IN (' . $ids . ')');

$assert($decisions->count() === $before, 'every fixture decision was removed');
$assert((int) $db->getValue('SELECT COUNT(*) FROM `' . $prefix . 'order_history`
    WHERE `id_order_history` IN (' . $ids . ')') === 0, 'every fixture event was removed');

printf("  Assertions: %d   Passed: %d   Failed: %d\n", $passed + $failed, $passed, $failed);
echo $failed === 0 ? "  RESULT: ALL PASSED\n" : "  RESULT: FAILURES\n";

exit($failed === 0 ? 0 : 1);
