<?php
/**
 * TWIZA Solidarity — Back Office: replenishment planning.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO BUTTON ON THIS SCREEN CREATES STOCK.                                │
 * │                                                                         │
 * │  No stock adjustment, no receipt commit, no supplier payment, and no    │
 * │  path that approves a request without an employee pressing approve.     │
 * │  Goods become stock in receiving, and nowhere else (ADR-150).           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The approve button carries the logged-in employee id from the session, never
 * from the form. A posted employee id would let one person approve a purchase
 * in another's name — and an approval is the one act in this phase that
 * commits TWIZA to anything (ADR-144).
 *
 * No SQL here. Every read goes through `ReplenishmentRepository`, every write
 * through one of the five services, which own the locks and the transactions.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Application\Replenishment\ReplenishmentConversionService;
use Twiza\Solidarity\Application\Replenishment\ReplenishmentNeedService;
use Twiza\Solidarity\Application\Replenishment\ReplenishmentOfferSelectionService;
use Twiza\Solidarity\Application\Replenishment\ReplenishmentReconciliationService;
use Twiza\Solidarity\Application\Replenishment\ReplenishmentRequestService;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Replenishment\ExpectedInboundAgePolicy;
use Twiza\Solidarity\Domain\Replenishment\OfferSelectionPolicy;
use Twiza\Solidarity\Domain\Replenishment\ReplenishmentPolicy;
use Twiza\Solidarity\Domain\Replenishment\RequestSource;
use Twiza\Solidarity\Domain\Replenishment\RequestStatus;
use Twiza\Solidarity\Infrastructure\Persistence\ReplenishmentRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsReplenishmentController extends ModuleAdminController
{
    /** @var ReplenishmentRepository */
    private $repository;

    /** @var ReplenishmentNeedService */
    private $needs;

    /** @var ReplenishmentRequestService */
    private $requests;

    /** @var ReplenishmentConversionService */
    private $conversion;

    /** @var ReplenishmentOfferSelectionService */
    private $offers;

    /** @var ReplenishmentReconciliationService */
    private $reconciliation;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The literal, not ReplenishmentRepository::TABLE_POLICY, and deliberately.
           `parent::__construct()` derives `$this->identifier` from this value
           (`'id_' . $this->table`), so the assignment must happen BEFORE the
           parent runs — and before it, the module autoloader is not registered
           yet, so touching a module class here threw ClassNotFoundError and made
           the tab a hard 500 (ADR-204).

           The constant remains the single source of truth. Topic 577 asserts
           this literal still equals it, so the duplication cannot drift. */
        $this->table = 'ts_replenishment_policy';
        $this->lang = false;
        parent::__construct();

        $this->repository = new ReplenishmentRepository();
        $this->needs = new ReplenishmentNeedService();
        $this->requests = new ReplenishmentRequestService();
        $this->conversion = new ReplenishmentConversionService();
        $this->offers = new ReplenishmentOfferSelectionService();
        $this->reconciliation = new ReplenishmentReconciliationService();
    }

    public function initContent()
    {
        $this->handleActions();

        $requests = [];

        foreach ($this->repository->searchRequests([], 50) as $row) {
            $id = (int) $row['id_ts_replenishment_request'];
            /* Priced for reading at the edge, in bcmath — the same
               `forDisplay()` settlements and the ledger use. Six places
               is how the price is STORED; it is not a price anybody
               reads out to a cooperative. */
            $row['items'] = $this->repository->requestItems($id);

            foreach ($row['items'] as &$item) {
                $item['quoted_purchase_price_display'] = $item['quoted_purchase_price'] === null
                    ? null
                    : SettlementPolicy::forDisplay((string) $item['quoted_purchase_price']);
            }
            unset($item);

            $row['links'] = $this->repository->linksFor($id);
            $status = (string) $row['request_status'];
            $row['can_approve'] = RequestStatus::canTransition($status, RequestStatus::APPROVED);
            $row['can_convert'] = RequestStatus::acceptsConversion($status);
            $row['can_cancel'] = RequestStatus::canTransition($status, RequestStatus::CANCELLED);
            $row['is_editable'] = RequestStatus::isEditable($status);
            $requests[] = $row;
        }

        /* The SAME classifications the need calculation used. The screen does
           not recompute freshness — that was the P11 defect, three places
           computing staleness three ways (ADR-153). */
        $inbound = [];

        foreach ($this->repository->searchPolicies([], 50) as $policy) {
            $lines = $this->repository->outstandingInbound(
                (int) $policy['id_product'], (int) $policy['id_product_attribute'],
                (int) $policy['id_ts_sales_point'], (new Clock())->now());

            foreach ($lines['lines'] as $line) {
                $inbound[] = array_merge($line, [
                    /* A sentence built with the day count: t() recognises its format. */
                    'reason' => $this->module->t((string) ($line['reason'] ?? '')),
                    'policy_code' => (string) $policy['code'],
                    'sales_point_code' => (string) $policy['sales_point_code'],
                ]);
            }
        }

        $this->context->smarty->assign([
            'ts_inbound' => $inbound,
            'ts_inbound_describe' => ExpectedInboundAgePolicy::describe(),
            'ts_policies' => $this->repository->searchPolicies([], 50),
            'ts_needs' => $this->repository->searchNeeds(['unresolved' => true], 50),
            'ts_requests' => $requests,
            'ts_request_statuses' => $this->translated(RequestStatus::labels()),
            'ts_request_sources' => $this->translated(RequestSource::labels()),
            'ts_supply_mode_labels' => $this->translated(SupplyMode::labels()),
            'ts_policy_describe' => ReplenishmentPolicy::describe(),
            'ts_selection_describe' => OfferSelectionPolicy::describe(),
            'ts_reconciliation' => $this->reconciliation->detect(50),
            'ts_counts' => [
                'policies' => $this->repository->countPolicies(),
                'needs' => $this->repository->countNeeds(),
                'requests' => $this->repository->countRequests(),
            ],
            'ts_token' => $this->token,
            'ts_current' => self::$currentIndex,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/replenishment.tpl'
        );

        parent::initContent();
    }

    /**
     * The actions, and nothing else.
     *
     * POST only. A GET that approved a purchase would be triggered by a
     * browser prefetching a link, and a cooperative would receive an order
     * because somebody hovered over a button.
     */
    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsReplenishmentAction') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to change replenishment planning.');

            return;
        }

        /* From the session, never the form. */
        $employee = (int) $this->context->employee->id;
        $action = (string) Tools::getValue('ts_action');
        $id = (int) Tools::getValue('ts_id');

        switch ($action) {
            case 'calculate':
                $result = $this->needs->calculateAndRecord($id);
                break;

            case 'draft_from_need':
                $result = $this->draftFromNeed($id, $employee);
                break;

            case 'approve':
                $result = $this->requests->approve(
                    $id, $employee,
                    (bool) Tools::getValue('ts_override'),
                    (string) Tools::getValue('ts_reason') ?: null
                );
                break;

            case 'convert':
                $result = $this->conversion->convert($id, $employee);
                break;

            case 'cancel':
                $result = $this->requests->cancel($id, $employee, (string) Tools::getValue('ts_reason'));
                break;

            case 'close_remainder':
                $result = $this->conversion->closeRemainder(
                    $id, $employee,
                    (string) Tools::getValue('ts_reason') ?: 'not_expected',
                    (string) Tools::getValue('ts_note') ?: null
                );
                break;

            case 'toggle_policy':
                $policy = $this->repository->findPolicy($id);
                $result = $policy === null
                    ? ['ok' => false, 'message' => $this->module->t('No such policy.')]
                    : ['ok' => $this->repository->updatePolicy($id, [
                        'active' => (int) $policy['active'] === 1 ? 0 : 1,
                        'policy_status' => (int) $policy['active'] === 1
                            ? ReplenishmentPolicy::STATUS_SUSPENDED : ReplenishmentPolicy::STATUS_ACTIVE,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]), 'message' => $this->module->t('Policy updated.')];
                break;

            default:
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        if (!empty($result['ok'])) {
            $this->confirmations[] = $this->module->t((string) ($result['message'] ?? 'Done.'));

            if (!empty($result['warnings'])) {
                foreach ((array) $result['warnings'] as $warning) {
                    $this->warnings[] = $this->module->t((string) $warning);
                }
            }

            return;
        }

        $this->errors[] = $this->module->t((string) ($result['message'] ?? 'That action could not be completed.'));

        /* An override is offered EXPLICITLY rather than applied silently: the
           refusal says the shelf is already covered, and overriding it is a
           decision somebody has to make and give a reason for. */
        if (!empty($result['override_available'])) {
            $this->warnings[] = $this->module->t('You can override this, but the override needs a written reason.');
        }
    }

    /**
     * Turn a calculated need into a draft request.
     *
     * The suggestion becomes a REQUESTED quantity on a DRAFT. It does not
     * become an approved order, and no cooperative is attached — the operator
     * picks the offer and approves (ADR-144, ADR-145).
     *
     * @return array<string, mixed>
     */
    private function draftFromNeed(int $idNeed, int $employee): array
    {
        $need = $this->repository->findNeed($idNeed);

        if ($need === null) {
            return ['ok' => false, 'message' => $this->module->t('No such need.')];
        }

        $policy = $this->repository->findPolicy((int) $need['id_ts_replenishment_policy']);

        if ($policy === null) {
            return ['ok' => false, 'message' => $this->module->t('That need has no policy.')];
        }

        return $this->requests->createDraft(
            (int) $policy['id_ts_sales_point'],
            [[
                'id_product' => (int) $policy['id_product'],
                'id_product_attribute' => (int) $policy['id_product_attribute'],
                'requested_quantity' => (int) $need['suggested_quantity'],
                'id_ts_replenishment_need' => $idNeed,
            ]],
            $employee,
            RequestSource::POLICY_SUGGESTION
        );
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

}
