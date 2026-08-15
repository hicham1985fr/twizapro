<?php
/**
 * TWIZA Solidarity — how this store's order states are being read.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY. NO FORM, NO ACTION, NO postProcess().                      │
 * │                                                                        │
 * │  §27 asks that the mapping be VISIBLE, not editable. Editable would be │
 * │  worse than useless here: an employee changing what "Annulée - Raison  │
 * │  Valable" means, in a screen, with no version bump and no record of    │
 * │  who decided, is precisely how a governed mapping stops being          │
 * │  governed. Settling those meanings is an owner decision that arrives   │
 * │  as a new mapping version in code.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The screen exists to answer three questions an operator will actually ask:
 * what does each state mean, which meanings are still unsettled, and how much
 * of the store hangs on them.
 *
 * @license Proprietary
 */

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
