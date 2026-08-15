<?php
/**
 * TWIZA Solidarity — recording why an order ended, safely.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ACTOR IS NEVER TAKEN FROM THE REQUEST. NEITHER IS THE PARTY.      │
 * │                                                                        │
 * │  A caller supplies only what it can honestly know: which event, which  │
 * │  reason, how it learned it, and optionally a note. Who is recording it │
 * │  comes from the authenticated context; who is answerable comes from    │
 * │  the governed policy. Both are derived, so neither can be posted.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS NEVER BLOCKS A STATE CHANGE
 *
 * Every path into a cancellation state in this installation funnels through
 * `OrderHistory::changeIdOrderState()` — the workflow module's own transition
 * controller calls it, and so does PrestaShop's native status dropdown. But
 * BLOCKING at that boundary is not universally possible: the workflow module
 * exempts SuperAdmin and any context without an employee, and the native
 * dropdown offers no field to collect a reason in.
 *
 * Making capture a precondition of the transition would therefore have broken
 * legitimate production order management for the exact operators who use it
 * most. So the transition is never refused; the decision is a SEPARATE governed
 * act, and every uncaptured event stays visibly outstanding through
 * `eventsAwaitingDecision()` rather than being silently lost or invented.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Outcome;

use Twiza\Solidarity\Domain\Reason\CancellationReason;
use Twiza\Solidarity\Domain\Reason\CaptureActivation;
use Twiza\Solidarity\Infrastructure\Persistence\OutcomeDecisionRepository;

final class CancellationDecisionService
{
    public const VERSION = 'p17b1r-decision-service-1.0.0';

    /** The actor kinds this installation genuinely has. */
    public const ACTOR_EMPLOYEE = 'employee';
    public const ACTOR_SYSTEM = 'system';

    /** @var \Db */
    private $db;

    /** @var OutcomeDecisionRepository */
    private $decisions;

    public function __construct(?OutcomeDecisionRepository $decisions = null, ?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
        $this->decisions = $decisions ?? new OutcomeDecisionRepository($this->db);
    }

    /**
     * Record an employee's decision about one cancellation event.
     *
     * @param int $idOrderHistory the event being explained
     * @param string $reason a governed taxonomy code
     * @param string $evidenceKind how the operator came to know it
     * @param string $note required only for `other`
     * @param int $idEmployee MUST come from the authenticated context
     *
     * @return array{recorded:bool,duplicate:bool,id:int,message:string}
     */
    public function recordEmployeeDecision(
        int $idOrderHistory,
        string $reason,
        string $evidenceKind,
        string $note,
        int $idEmployee
    ): array {
        /* The caller passes the authenticated employee id. It is validated
           against the employee table rather than believed, so a controller
           that accidentally forwarded a request parameter cannot invent an
           actor that does not exist. */
        if ($idEmployee <= 0 || !$this->employeeExists($idEmployee)) {
            return $this->refuse('The recording employee could not be established '
                . 'from the authenticated context.');
        }

        $event = $this->event($idOrderHistory);

        if ($event === null) {
            return $this->refuse('That order-history event does not exist.');
        }

        $idState = (int) $event['id_order_state'];

        /* Only the four states whose own name does not say why. Asking for a
           reason on "Doublon" would be asking an operator to restate the
           state they just chose. */
        if (!CancellationReason::stateRequiresCapture($idState)) {
            return $this->refuse('Order state ' . $idState . ' already records its own '
                . 'reason; no separate decision is captured for it.');
        }

        /* CONCURRENCY (§22). The decision must belong to the transition that
           actually won. If the order has since moved on, the operator is
           explaining an event that is no longer the order's situation — which
           is legitimate for a historical event, but must not be mistaken for
           the current one, so it is only accepted while this event is still
           the order's latest. */
        if (!$this->isLatestEvent($idOrderHistory, (int) $event['id_order'])) {
            return $this->refuse('The order has moved on since that event; the '
                . 'decision was not recorded against a superseded transition.');
        }

        /* A delivery cannot have failed before anything was dispatched. */
        if (!CancellationReason::isAvailableAfterDispatch($reason,
            $this->wasDispatched((int) $event['id_order'], $idOrderHistory))) {
            return $this->refuse('That reason is not available at this stage of the order.');
        }

        try {
            $id = $this->decisions->append([
                'id_order' => (int) $event['id_order'],
                'id_order_history' => $idOrderHistory,
                'id_order_state' => $idState,
                'reason' => $reason,
                'evidence_kind' => $evidenceKind,
                'note' => $note,
                'actor_type' => self::ACTOR_EMPLOYEE,
                'actor_id' => $idEmployee,
            ]);
        } catch (\InvalidArgumentException $e) {
            return $this->refuse($e->getMessage());
        }

        /* 0 means the identical decision was already recorded — a refreshed
           browser or a double click. That is a success, not a failure, and the
           caller is told which so it can say so. */
        return [
            'recorded' => true,
            'duplicate' => $id === 0,
            'id' => $id,
            'message' => $id === 0
                ? 'That decision was already recorded.'
                : 'Decision recorded.',
        ];
    }

    /**
     * Cancellation events that nobody has explained yet.
     *
     * @return array<int,array<string,mixed>>
     */
    public function outstanding(): array
    {
        return $this->decisions->eventsAwaitingDecision();
    }

    /**
     * The activation moment, or null if capture has never been switched on.
     *
     * Read through here rather than from Configuration directly, so that the
     * one place that knows the key is the one place that can be mutated in a
     * test.
     */
    public function activatedAt(): ?string
    {
        $value = \Configuration::get(CaptureActivation::CONFIG_KEY);

        return CaptureActivation::isValidMoment((string) $value) ? (string) $value : null;
    }

    /**
     * Outstanding events split by the activation boundary.
     *
     * The split is the whole point. 156 cancellations happened before anyone
     * could record a reason; putting them in the same queue as this morning's
     * would guarantee the queue is ignored, and the answerable events would be
     * lost among the unanswerable ones.
     *
     * DERIVED — order history minus the decision log — rather than stored. A
     * second status table would need updating, and updating is what this
     * design does not do.
     *
     * @return array{governed:array<int,array<string,mixed>>,historical:array<int,array<string,mixed>>,activated_at:?string}
     */
    public function outstandingByEra(): array
    {
        $activatedAt = $this->activatedAt();

        $governed = [];
        $historical = [];

        foreach ($this->decisions->eventsAwaitingDecision() as $event) {
            $date = (string) ($event['date_add'] ?? '');

            if (CaptureActivation::governs($activatedAt, $date)) {
                $governed[] = $event;
                continue;
            }

            if (CaptureActivation::isHistorical($activatedAt, $date)) {
                $historical[] = $event;
            }
        }

        return ['governed' => $governed, 'historical' => $historical,
            'activated_at' => $activatedAt];
    }

    /**
     * Does this one event still need evidence from an operator?
     *
     * The question the order page asks. False for an ungoverned state, for a
     * pre-activation event, and for one already explained.
     */
    public function needsEvidence(int $idOrderHistory): bool
    {
        $event = $this->event($idOrderHistory);

        if ($event === null
            || !CancellationReason::stateRequiresCapture((int) $event['id_order_state'])) {
            return false;
        }

        if (!CaptureActivation::governs($this->activatedAt(), (string) $event['date_add'])) {
            return false;
        }

        return $this->decisions->currentForEvent($idOrderHistory) === null;
    }

    /**
     * The governed cancellation events of one order, newest first, with their
     * capture status — everything the order-page panel needs, in one read.
     *
     * @return array<int,array<string,mixed>>
     */
    public function eventsForOrder(int $idOrder): array
    {
        $activatedAt = $this->activatedAt();
        $states = implode(',', array_map('intval', CancellationReason::statesRequiringCapture()));

        $rows = (array) $this->db->executeS(
            'SELECT `id_order_history`, `id_order`, `id_order_state`, `date_add`, `id_employee`
               FROM `' . _DB_PREFIX_ . 'order_history`
              WHERE `id_order` = ' . (int) $idOrder . '
                AND `id_order_state` IN (' . $states . ')
              ORDER BY `id_order_history` DESC');

        $out = [];

        foreach ($rows as $row) {
            $idEvent = (int) $row['id_order_history'];
            $decision = $this->decisions->currentForEvent($idEvent);

            $out[] = [
                'id_order_history' => $idEvent,
                'id_order_state' => (int) $row['id_order_state'],
                'date_add' => (string) $row['date_add'],
                'id_employee' => (int) $row['id_employee'],
                'governed' => CaptureActivation::governs($activatedAt, (string) $row['date_add']),
                'decision' => $decision,
                'needs_evidence' => $decision === null
                    && CaptureActivation::governs($activatedAt, (string) $row['date_add']),
            ];
        }

        return $out;
    }

    /**
     * How much of the store's cancellation history carries a reason.
     *
     * READ-ONLY, and it writes nothing for the events it finds unexplained.
     *
     * @return array<string,mixed>
     */
    public function coverage(): array
    {
        $states = implode(',', array_map('intval',
            CancellationReason::statesRequiringCapture()));

        $events = (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_history`
              WHERE `id_order_state` IN (' . $states . ')');

        $explained = $this->decisions->tableExists()
            ? (int) $this->db->getValue(
                'SELECT COUNT(DISTINCT `id_order_history`) FROM `'
                . $this->decisions->tableName() . '`')
            : 0;

        return [
            'governed_states' => CancellationReason::statesRequiringCapture(),
            'events_requiring_a_reason' => $events,
            'events_explained' => $explained,
            'events_outstanding' => $events - $explained,
            'taxonomy_version' => CancellationReason::TAXONOMY_VERSION,
            'service_version' => self::VERSION,
        ];
    }

    /* ═════════════════════════ helpers ═════════════════════════ */

    /** @return array<string,mixed>|null */
    private function event(int $idOrderHistory): ?array
    {
        $rows = (array) $this->db->executeS(
            'SELECT `id_order_history`, `id_order`, `id_order_state`, `date_add`
               FROM `' . _DB_PREFIX_ . 'order_history`
              WHERE `id_order_history` = ' . (int) $idOrderHistory);

        return $rows === [] ? null : $rows[0];
    }

    private function isLatestEvent(int $idOrderHistory, int $idOrder): bool
    {
        /* ADR-118: no explicit LIMIT on getValue(). */
        $latest = (int) $this->db->getValue(
            'SELECT MAX(`id_order_history`) FROM `' . _DB_PREFIX_ . 'order_history`
              WHERE `id_order` = ' . (int) $idOrder);

        return $latest === $idOrderHistory;
    }

    private function wasDispatched(int $idOrder, int $upToEvent): bool
    {
        /* States 4, 9, 18, 20 are the collection and delivery legs. If the
           order reached any of them before this event, goods had moved. */
        return (bool) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'order_history`
              WHERE `id_order` = ' . (int) $idOrder . '
                AND `id_order_history` < ' . (int) $upToEvent . '
                AND `id_order_state` IN (4, 9, 18, 20)');
    }

    private function employeeExists(int $idEmployee): bool
    {
        return (bool) $this->db->getValue(
            'SELECT `id_employee` FROM `' . _DB_PREFIX_ . 'employee`
              WHERE `id_employee` = ' . (int) $idEmployee . ' AND `active` = 1');
    }

    /** @return array{recorded:bool,duplicate:bool,id:int,message:string} */
    private function refuse(string $message): array
    {
        return ['recorded' => false, 'duplicate' => false, 'id' => 0, 'message' => $message];
    }
}
