<?php
/**
 * TWIZA Solidarity — Back Office: fulfillments.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ONLY WRITES ARE THE SEVEN NAMED ACTIONS, ALL POST.                 │
 * │                                                                         │
 * │  There is no batch picker, no editable quantity, no "post a sale_out"   │
 * │  form, no delete, and no way to release a confirmed reservation. Each   │
 * │  of those would let a person do by hand something the whole design      │
 * │  arranges to be impossible — and a screen that can serve an order from  │
 * │  the wrong batch will eventually serve one from the wrong batch         │
 * │  (ADR-137).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * No SQL here. Every read goes through `FulfillmentRepository`, every write
 * through one of the four services, which own the locks and the transactions.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Fulfillment\FulfillmentConsumptionService;
use Twiza\Solidarity\Application\Fulfillment\FulfillmentLifecycleService;
use Twiza\Solidarity\Application\Fulfillment\FulfillmentPlanningService;
use Twiza\Solidarity\Application\Fulfillment\FulfillmentReconciliationService;
use Twiza\Solidarity\Domain\Fulfillment\ConsumptionTransition;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentFailure;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentItemStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentStatus;
use Twiza\Solidarity\Domain\Fulfillment\FulfillmentType;
use Twiza\Solidarity\Domain\Fulfillment\SaleOutPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\FulfillmentRepository;
use Twiza\Solidarity\Domain\Cart\SalesChannel;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsFulfillmentsController extends ModuleAdminController
{
    /** @var FulfillmentRepository */
    private $fulfillments;

    /** @var FulfillmentLifecycleService */
    private $lifecycle;

    /** @var FulfillmentConsumptionService */
    private $consumption;

    /** @var FulfillmentReconciliationService */
    private $reconciliation;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The literal, not FulfillmentRepository::TABLE_FULFILLMENT, and deliberately.
           `parent::__construct()` derives `$this->identifier` from this value
           (`'id_' . $this->table`), so the assignment must happen BEFORE the
           parent runs — and before it, the module autoloader is not registered
           yet, so touching a module class here threw ClassNotFoundError and made
           the tab a hard 500 (ADR-204).

           The constant remains the single source of truth. Topic 577 asserts
           this literal still equals it, so the duplication cannot drift. */
        $this->table = 'ts_order_fulfillment';
        $this->lang = false;
        parent::__construct();

        $this->fulfillments = new FulfillmentRepository();
        $this->lifecycle = new FulfillmentLifecycleService();
        $this->consumption = new FulfillmentConsumptionService();
        $this->reconciliation = new FulfillmentReconciliationService();
    }

    public function initContent()
    {
        $this->handleActions();

        $filters = [];

        if (Tools::getValue('ts_status') !== false && Tools::getValue('ts_status') !== '') {
            $filters['fulfillment_status'] = (string) Tools::getValue('ts_status');
        }

        if ((int) Tools::getValue('ts_order') > 0) {
            $filters['id_order'] = (int) Tools::getValue('ts_order');
        }

        $rows = $this->fulfillments->search($filters, 50);
        $view = [];

        foreach ($rows as $row) {
            $id = (int) $row['id_ts_order_fulfillment'];
            $items = $this->fulfillments->itemsFor($id);
            $allocations = $this->fulfillments->allocationsFor($id);
            $movements = $this->fulfillments->movementsFor($id);

            $byItem = [];

            foreach ($allocations as $allocation) {
                $byItem[(int) $allocation['id_ts_fulfillment_item']][] = $allocation;
            }

            foreach ($items as $index => $item) {
                $items[$index]['allocations'] = $byItem[(int) $item['id_ts_fulfillment_item']] ?? [];
            }

            $row['items'] = $items;
            $row['movement_ids'] = implode(', ', array_column($movements, 'id_ts_stock_movement'));
            $row['movement_count'] = count($movements);
            /* Shown so a reader can see whether an action is offered because
               the status allows it, rather than guessing from the buttons. */
            $row['can_prepare'] = FulfillmentStatus::canTransition(
                (string) $row['fulfillment_status'], FulfillmentStatus::PREPARING);
            $row['can_ready'] = FulfillmentStatus::canTransition(
                (string) $row['fulfillment_status'], FulfillmentStatus::READY);
            $row['can_consume'] = FulfillmentStatus::acceptsConsumption((string) $row['fulfillment_status']);
            $row['can_cancel'] = FulfillmentStatus::canTransition(
                (string) $row['fulfillment_status'], FulfillmentStatus::CANCELLED)
                && $row['movement_count'] === 0;
            $row['completing_transition'] = FulfillmentType::completingTransition(
                (string) $row['fulfillment_type']);
            /* ── A MOVE IS OWED, AND NOTHING HERE PRETENDS IT HAPPENED ──
               The goods are at `sales_point_code` and the customer is
               waiting at `needed_at_code`. Between the two is a lorry
               nobody has driven, and the ledger says so: ADR-060 refuses
               a cross-point transfer precisely because writing the
               outflow and the inflow at one instant would be a lie, and
               availability would then sell goods still in the other town.

               So this flag MOVES NO STOCK and changes no status. It is a
               sentence for a manager: somebody has to carry this. When
               they have, they press « ready », which is the transition
               the model already defines and the screen already offers. */
            $row['needs_moving'] = (int) $row['needed_at'] > 0
                && (int) $row['needed_at'] !== (int) $row['id_ts_sales_point']
                && in_array((string) $row['fulfillment_status'], [
                    FulfillmentStatus::PLANNED,
                    FulfillmentStatus::PREPARING,
                ], true);

            $row['failure_label'] = $row['failure_code'] === null
                ? ''
                : ($this->module->t(FulfillmentFailure::labels()[(string) $row['failure_code']] ?? (string) $row['failure_code']));

            $view[] = $row;
        }

        $this->context->smarty->assign([
            'ts_fulfillments' => $view,
            'ts_statuses' => $this->translated(FulfillmentStatus::labels()),
            'ts_item_statuses' => $this->translated(FulfillmentItemStatus::labels()),
            'ts_types' => $this->translated(FulfillmentType::labels()),
            'ts_transitions' => $this->translated(ConsumptionTransition::labels()),
            /* The channel column printed `pos_counter`. Four other columns
               on this same table were already translated. */
            'ts_channel_labels' => $this->translated(SalesChannel::labels()),
            'ts_reservation_labels' => $this->translated(ReservationStatus::labels()),
            'ts_filter_status' => (string) Tools::getValue('ts_status'),
            'ts_filter_order' => (int) Tools::getValue('ts_order'),
            'ts_total' => $this->fulfillments->countAll(),
            'ts_reconciliation' => $this->reconciliation->detect(50),
            'ts_sale_policy' => SaleOutPolicy::describe(),
            'ts_token' => $this->token,
            'ts_current' => self::$currentIndex,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/fulfillments.tpl'
        );

        parent::initContent();
    }

    /**
     * The seven actions, and nothing else.
     *
     * POST only. A GET that consumed stock would be triggered by a browser
     * prefetching a link, and the customer's jar would leave the ledger
     * because somebody hovered over a button.
     */
    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsFulfillmentAction') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to change a fulfillment.');

            return;
        }

        $id = (int) Tools::getValue('id_ts_order_fulfillment');
        $action = (string) Tools::getValue('ts_action');
        $employee = (int) $this->context->employee->id;

        switch ($action) {
            case 'plan':
                $result = (new FulfillmentPlanningService())->plan(
                    (int) Tools::getValue('id_ts_order_context'), 'employee', $employee);
                break;

            case 'preparing':
                $result = $this->lifecycle->markPreparing($id);
                break;

            case 'ready':
                $result = $this->lifecycle->markReady($id);
                break;

            case ConsumptionTransition::HANDOVER:
            case ConsumptionTransition::PICKUP:
            case ConsumptionTransition::DISPATCH:
                /* The actor is the logged-in employee, taken from the session
                   and never from the form. A posted actor id would let one
                   person record a sale in another's name. */
                $result = $this->consumption->consume($id, $action, 'employee', $employee,
                    (string) Tools::getValue('ts_note') ?: null);
                break;

            case 'cancel':
                $result = $this->lifecycle->cancel($id, (string) Tools::getValue('ts_note') ?: null);
                break;

            default:
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        if (!empty($result['ok'])) {
            $this->confirmations[] = $this->module->t((string) $result['message']);

            /* Said out loud on the screen, because an operator who cancels a
               fulfillment reasonably assumes the stock came back. It did not. */
            if (!empty($result['reservation_still_confirmed'])) {
                $this->warnings[] = $this->module->t('The reservation is still confirmed and still holds the stock. Releasing it needs an order cancellation workflow, which does not exist yet.');
            }

            return;
        }

        $this->errors[] = $this->module->t((string) $result['message']);
    }

    /** Read-only reconciliation. It is offered as a report, never as a repair here. */
    /**
     * The module's own stylesheet, which this screen was never given.
     *
     * Seven of the eleven admin screens load it and four did not, so the
     * same module looked like two. The rule that matters most is not
     * cosmetic: `.ts-admin code` forces LTR, and every code on this page
     * — FUL-20260918-083DDDC4, RSV-…, SHOWROOM-MRK-01 — is Latin text
     * with digits and hyphens sitting inside an RTL document, which is
     * exactly the bidi reordering this module has met before.
     */
    public function setMedia($isNewTheme = false)
    {
        parent::setMedia($isNewTheme);
        $this->addCSS($this->module->assetUri('views/css/admin.css'));
    }

    /**
     * Put a map of domain labels through the translator, keys untouched.
     *
     * The keys are stored values and must never be translated; only what an
     * operator reads changes language.
     *
     * @param array<string, string> $labels
     *
     * @return array<string, string>
     */
    private function translated(array $labels): array
    {
        $out = [];

        foreach ($labels as $code => $label) {
            $out[$code] = $this->module->t($label);
        }

        return $out;
    }
}
