<?php
/**
 * TWIZA Solidarity — how this store's order states are being read.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE MAPPING REMAINS READ-ONLY. THE EVIDENCE IS WRITEABLE.             │
 * │                                                                        │
 * │  Two different things, and the difference is the whole governance.     │
 * │                                                                        │
 * │  What a state MEANS is not editable here: an employee changing what    │
 * │  "Annulée - Raison Valable" means, in a screen, with no version bump   │
 * │  and no record of who decided, is precisely how a governed mapping     │
 * │  stops being governed. That arrives as a new mapping version in code.  │
 * │                                                                        │
 * │  What HAPPENED to one particular order is exactly what an operator     │
 * │  knows and the system does not. P17-B.1RU adds that one write, and     │
 * │  only that one: reason and evidence kind, against a specific           │
 * │  order-history event. The responsible party stays derived.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The screen answers three questions an operator will actually ask: what does
 * each state mean, which meanings are still unsettled, and how much of the
 * store hangs on them. The capture itself lives on the order page, where the
 * operator already is.
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Application\Assignment\OrderLineAssignmentService;
use Twiza\Solidarity\Application\Outcome\CancellationDecisionService;
use Twiza\Solidarity\Application\Outcome\OrderOutcomeObserver;
use Twiza\Solidarity\Domain\Outcome\AttributionParty;
use Twiza\Solidarity\Domain\Outcome\MappingConfidence;
use Twiza\Solidarity\Domain\Outcome\OrderStateOutcomeMap;
use Twiza\Solidarity\Infrastructure\Persistence\OrderOutcomeRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsOrderOutcomesController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->display = 'view';
        $this->table = 'configuration';
        $this->lang = false;

        parent::__construct();

        $this->meta_title = $this->module->t('Order outcomes');
    }

    public function initPageHeaderToolbar()
    {
        $this->page_header_toolbar_btn = [];
        parent::initPageHeaderToolbar();
    }

    public function initToolbar()
    {
        $this->toolbar_btn = [];
    }

    /**
     * The only write this screen performs: recording an operator's evidence.
     *
     * POST-only, token-protected by PrestaShop's own admin controller before
     * this method runs, permission-checked, and the employee taken from the
     * authenticated context. A GET can never reach the service.
     */
    public function postProcess()
    {
        if (Tools::isSubmit('submitTsAssign') || Tools::isSubmit('submitTsCancelAssignment')) {
            return $this->processAssignment();
        }

        if (!Tools::isSubmit('submitTsCaptureEvidence')) {
            return parent::postProcess();
        }

        /* §13. A write over GET would be a link somebody could be tricked into
           following, and PrestaShop's token protects the URL rather than the
           method. Checked explicitly. */
        if (!isset($_SERVER['REQUEST_METHOD']) || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
            $this->errors[] = $this->module->t('Evidence can only be recorded through a form submission.');

            return false;
        }

        if (!$this->viewAccess() || empty($this->tabAccess['edit'])) {
            $this->errors[] = $this->module->t('You do not have permission to record evidence.');

            return false;
        }

        /* THE ACTOR. Read from the authenticated employee context and never
           from the request — a posted employee id is an assertion, not an
           identity. There is deliberately no `id_employee` field in the form. */
        $idEmployee = isset($this->context->employee->id) ? (int) $this->context->employee->id : 0;

        $result = (new CancellationDecisionService())->recordEmployeeDecision(
            (int) Tools::getValue('id_order_history'),
            (string) Tools::getValue('ts_reason'),
            (string) Tools::getValue('ts_evidence_kind'),
            (string) Tools::getValue('ts_note'),
            $idEmployee
        );

        if (!$result['recorded']) {
            /* The order transition already happened and stays exactly as it
               was: a failure to record supplementary evidence must never undo
               an established state change (§22). */
            $this->errors[] = $result['message'];

            return false;
        }

        $this->confirmations[] = $result['duplicate']
            ? $this->module->t('That evidence was already recorded.')
            : $this->module->t('Evidence recorded.');

        return true;
    }

    /**
     * P17-D0 — assign an order line to a cooperative, or release it.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE COOPERATIVE IS NOT POSTED. Only the OFFER is, and the offer's  │
     * │  owner is read from the database — so a browser cannot name one     │
     * │  cooperative while citing another's offer.                          │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * The employee comes from the authenticated context. Every eligibility,
     * ownership, product and quantity rule is re-run inside the service; this
     * method decides nothing.
     */
    private function processAssignment(): bool
    {
        if (!isset($_SERVER['REQUEST_METHOD'])
            || strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
            $this->errors[] = $this->module->t('Assignments can only be made through a form submission.');

            return false;
        }

        if (!$this->viewAccess() || empty($this->tabAccess['edit'])) {
            $this->errors[] = $this->module->t('You do not have permission to assign orders.');

            return false;
        }

        $idEmployee = isset($this->context->employee->id) ? (int) $this->context->employee->id : 0;
        $idOrderDetail = (int) Tools::getValue('id_order_detail');
        $service = new OrderLineAssignmentService();

        if (Tools::isSubmit('submitTsCancelAssignment')) {
            $result = $service->cancel($idOrderDetail, $idEmployee);

            if ($result['reason'] !== 'cancelled') {
                $this->errors[] = $result['message'];

                return false;
            }

            $this->confirmations[] = $this->module->t('The line was released.');

            return true;
        }

        /* The offer determines the cooperative. Reading the owner here rather
           than accepting a posted one is what makes "assign A while citing B's
           offer" impossible from a browser. */
        $idOffer = (int) Tools::getValue('ts_offer');
        $idCooperative = $service->cooperativeForOffer($idOffer);

        if ($idCooperative <= 0) {
            $this->errors[] = $this->module->t('That cooperative offer does not exist.');

            return false;
        }

        $result = $service->assign($idOrderDetail, $idCooperative, $idOffer,
            (int) Tools::getValue('ts_quantity'), $idEmployee);

        if (!$result['assigned']) {
            $this->errors[] = $result['message'];

            return false;
        }

        $this->confirmations[] = $result['id'] > 0
            ? $this->module->t('The line was assigned.')
            : $this->module->t('That assignment was already recorded.');

        return true;
    }

    public function renderView()
    {
        if (!$this->viewAccess()) {
            $this->errors[] = $this->module->t('You do not have permission to view this.');

            return '';
        }

        $observer = new OrderOutcomeObserver();
        $repository = new OrderOutcomeRepository();

        /* analyse() reads and writes nothing. Rendering a screen must never be
           the thing that commits an interpretation to the log. */
        $analysis = $observer->analyse();

        $states = $this->stateRows(
            $analysis['by_state'],
            $repository->orderStateNames((int) $this->context->language->id)
        );

        $this->context->smarty->assign([
            'ts_map_version' => OrderStateOutcomeMap::VERSION,
            'ts_observer_version' => OrderOutcomeObserver::VERSION,
            'ts_states' => $states,
            'ts_analysis' => $analysis,
            'ts_awaiting' => OrderStateOutcomeMap::statesAwaitingOwner(),
            'ts_logged_rows' => $repository->tableExists() ? $repository->count() : 0,
            'ts_log_versions' => $repository->tableExists() ? $repository->mapVersions() : [],
            'ts_by_outcome' => array_filter($analysis['by_outcome']),
            'ts_by_confidence' => $analysis['by_confidence'],
        ]);

        return $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/orderoutcomes.tpl');
    }

    /**
     * One row per governed state, with its live usage beside its meaning.
     *
     * Usage is what turns the mapping from an opinion into a priority: an
     * unsettled state used twice and an unsettled state used ninety-eight
     * times need very different amounts of the owner's attention.
     *
     * @param array<int,int> $usage id_order_state => event count
     * @param array<int,string> $names id_order_state => live name
     *
     * @return array<int,array<string,mixed>>
     */
    private function stateRows(array $usage, array $names): array
    {
        $rows = [];

        foreach (OrderStateOutcomeMap::mappedStates() as $idState) {
            $entry = OrderStateOutcomeMap::entry($idState);

            if ($entry === null) {
                continue;
            }

            $rows[] = [
                'id' => $idState,
                'live_name' => $names[$idState] ?? $entry['name'],
                'mapped_name' => $entry['name'],
                'drifted' => isset($names[$idState]) && $names[$idState] !== $entry['name'],
                'outcome' => $entry['outcome'],
                'attribution' => $entry['attribution'],
                'confidence' => $entry['confidence'],
                'evidence' => $entry['evidence'],
                'events' => (int) ($usage[$idState] ?? 0),
                'awaits_owner' => MappingConfidence::awaitsOwner($entry['confidence']),
                'names_a_party' => AttributionParty::namesAParty($entry['attribution']),

                /* P17-B.1A — the two axes are shown separately because they
                   are separate facts. An operator must be able to see that an
                   outcome is settled while its party is not, and must not be
                   invited to read "undetermined" as "one of them did it". */
                'attribution_evidence' => $entry['attribution_evidence'],
                'asserts_nobody' => $entry['attribution'] === AttributionParty::NOT_APPLICABLE,
                'party_not_recorded' => $entry['attribution'] === AttributionParty::UNDETERMINED,
            ];
        }

        /* Heaviest usage first: the states that decide the most orders are the
           ones worth arguing about. */
        usort($rows, static function (array $a, array $b) {
            return $b['events'] <=> $a['events'];
        });

        return $rows;
    }
}
