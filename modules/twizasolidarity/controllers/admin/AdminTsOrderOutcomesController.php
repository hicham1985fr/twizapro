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

use Twiza\Solidarity\Application\Assignment\AssignmentWriteRequest;
use Twiza\Solidarity\Application\Outcome\CancellationDecisionService;
use Twiza\Solidarity\Application\Outcome\OrderOutcomeObserver;
use Twiza\Solidarity\Domain\Outcome\AttributionEvidence;
use Twiza\Solidarity\Domain\Outcome\AttributionParty;
use Twiza\Solidarity\Domain\Outcome\MappingConfidence;
use Twiza\Solidarity\Domain\Outcome\OrderStateOutcomeMap;
use Twiza\Solidarity\Domain\Outcome\OutcomeFact;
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

        /* `display = 'view'` titles the page after the ACTION it performs —
           the heading read "Afficher". The screen names itself. */
        $this->page_header_toolbar_title = $this->module->t('Order outcomes');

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
    /**
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function labelMap(array $labels): array
    {
        $out = [];

        foreach ($labels as $value => $label) {
            $out[$value] = $this->module->t($label);
        }

        return $out;
    }

    /**
     * Pair each state id with the name the shop shows for it today.
     *
     * @param int[]                $ids
     * @param array<int, string>   $names
     *
     * @return array<int, array{id:int, name:string}>
     */
    private function namedStates(array $ids, array $names): array
    {
        $out = [];

        foreach ($ids as $id) {
            $out[] = ['id' => (int) $id, 'name' => (string) ($names[(int) $id] ?? '')];
        }

        return $out;
    }

    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);

        /* This screen's template carries the module's ts-* classes and never
           loaded the stylesheet that defines them, so its badges rendered as
           plain grey text with nothing to separate one state from another. */
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }

    public function postProcess()
    {
        if (Tools::isSubmit('submitTsAssign') || Tools::isSubmit('submitTsCancelAssignment')) {
            return $this->processAssignment();
        }

        /* ADR-306 — record the supplier's answer on its assignment. */
        if (Tools::isSubmit('submitTsApplyAnswer')) {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$this->viewAccess() || !$this->access('edit')) {
                $this->errors[] = $this->module->t('You do not have permission to do that here.');

                return false;
            }

            $result = (new \Twiza\Solidarity\Application\Assignment\SupplyResponseReviewService())->apply(
                (int) $this->context->employee->id, (int) Tools::getValue('id_assignment'));
            $result['ok'] ? $this->confirmations[] = $this->module->t($result['message']) : $this->errors[] = $this->module->t($result['message']);

            return $result['ok'];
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

        if (!$this->viewAccess() || !$this->access('edit')) {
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
            $this->errors[] = $this->module->t((string) $result['message']);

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
        /* The controller supplies only what a controller can know: the request
           method from the environment, the employee from the session, and the
           permission from the tab. Every decision is taken behind the boundary,
           where a test can reach it — the POST rule used to live here and could
           not be tested at all. */
        $result = (new AssignmentWriteRequest())->handle(
            Tools::isSubmit('submitTsCancelAssignment')
                ? AssignmentWriteRequest::ACTION_RELEASE
                : AssignmentWriteRequest::ACTION_ASSIGN,
            isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : null,
            isset($this->context->employee->id) ? (int) $this->context->employee->id : 0,
            $this->viewAccess() && $this->access('edit'),
            [
                'id_order_detail' => (int) Tools::getValue('id_order_detail'),
                'id_offer' => (int) Tools::getValue('ts_offer'),
                'quantity' => (int) Tools::getValue('ts_quantity'),
            ]
        );

        if (!$result['written']) {
            $this->errors[] = $this->module->t($result['message']);

            return false;
        }

        $this->confirmations[] = $this->module->t($result['message']);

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
            /* A number is not an answer to "which state?". The panel listed
               bare ids and left the reader to go and look them up. */
            'ts_awaiting' => $this->namedStates(
                OrderStateOutcomeMap::statesAwaitingOwner(),
                $repository->orderStateNames((int) $this->context->language->id)
            ),
            'ts_outcome_labels' => $this->labelMap(OutcomeFact::labels()),
            'ts_evidence_labels' => $this->labelMap(AttributionEvidence::labels()),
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
                /* The reasoning is evidence for a decision, so it is read by
                   the person taking the decision — in their own language. The
                   state NAMES either side of it are deliberately NOT passed
                   through t(): those are the shop's own order-state labels,
                   data rather than interface, and translating them would show
                   an operator a name they cannot find in PrestaShop. */
                'evidence' => $this->module->t($entry['evidence']),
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
