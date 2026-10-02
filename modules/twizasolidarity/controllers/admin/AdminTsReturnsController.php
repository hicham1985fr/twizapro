<?php
/**
 * TWIZA Solidarity — Back Office: cancellations, returns and credits.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOTHING ON THIS SCREEN UNDOES AN ORIGINAL EVENT.                       │
 * │                                                                         │
 * │  There is no control that edits a `sale_out`, edits a settlement line,  │
 * │  changes a purchase price, deletes financial history, or refunds        │
 * │  anybody. The original records are shown, read-only, next to the        │
 * │  records that explain what happened afterwards (ADR-172, ADR-185).      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The employee id comes from the session, never from the form. A posted
 * employee id would let one person approve another's cancellation, and an
 * approval is what unlocks stock and money moving backwards.
 *
 * No SQL here. Reads go through `ReversalRepository`, writes through the six
 * services, which own the locks and the transactions.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Reversal\CancellationCaseService;
use Twiza\Solidarity\Application\Reversal\CancellationExecutionService;
use Twiza\Solidarity\Application\Reversal\CancellationReturnReconciliationService;
use Twiza\Solidarity\Application\Reversal\CustomerReturnCommitService;
use Twiza\Solidarity\Application\Reversal\CustomerReturnService;
use Twiza\Solidarity\Application\Reversal\FinancialReversalService;
use Twiza\Solidarity\Application\Reversal\ReturnAuthorizationService;
use Twiza\Solidarity\Domain\Reversal\AuthorizationStatus;
use Twiza\Solidarity\Domain\Reversal\CancellationType;
use Twiza\Solidarity\Domain\Reversal\CaseStatus;
use Twiza\Solidarity\Domain\Reversal\InspectionDecision;
use Twiza\Solidarity\Domain\Reversal\ReturnFindingCode;
use Twiza\Solidarity\Domain\Reversal\ReturnStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalPolicy;
use Twiza\Solidarity\Domain\Reversal\ReversalStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalType;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsReturnsController extends ModuleAdminController
{
    /** @var ReversalRepository */
    private $repository;

    /** @var CancellationCaseService */
    private $cases;

    /** @var CancellationExecutionService */
    private $executions;

    /** @var ReturnAuthorizationService */
    private $authorizations;

    /** @var CustomerReturnService */
    private $returns;

    /** @var CustomerReturnCommitService */
    private $commits;

    /** @var FinancialReversalService */
    private $reversals;

    /** @var CancellationReturnReconciliationService */
    private $reconciliation;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The literal, not ReversalRepository::TABLE_CASE, and deliberately.
           `parent::__construct()` derives `$this->identifier` from this value
           (`'id_' . $this->table`), so the assignment must happen BEFORE the
           parent runs — and before it, the module autoloader is not registered
           yet, so touching a module class here threw ClassNotFoundError and made
           the tab a hard 500 (ADR-204).

           The constant remains the single source of truth. Topic 577 asserts
           this literal still equals it, so the duplication cannot drift. */
        $this->table = 'ts_cancellation_case';
        $this->lang = false;
        parent::__construct();

        $this->repository = new ReversalRepository();
        $this->cases = new CancellationCaseService();
        $this->executions = new CancellationExecutionService();
        $this->authorizations = new ReturnAuthorizationService();
        $this->returns = new CustomerReturnService();
        $this->commits = new CustomerReturnCommitService();
        $this->reversals = new FinancialReversalService();
        $this->reconciliation = new CancellationReturnReconciliationService();
    }

    public function initContent()
    {
        $this->handleActions();

        $cases = [];

        foreach ($this->repository->searchCases([], 50) as $row) {
            $cases[] = $this->decorateCase($row);
        }

        $returns = [];

        foreach ($this->repository->searchReturns([], 50) as $row) {
            $returns[] = $this->decorateReturn($row);
        }

        $reversals = [];

        foreach ($this->repository->searchReversals([], 50) as $row) {
            $reversals[] = $this->decorateReversal($row);
        }

        $detail = null;
        $idReturn = (int) Tools::getValue('ts_return');

        if ($idReturn > 0) {
            $detail = $this->returnDetail($idReturn);
        }

        $this->context->smarty->assign([
            'ts_cases' => $cases,
            'ts_returns' => $returns,
            'ts_reversals' => $reversals,
            'ts_detail' => $detail,
            /* Translated in the CONTROLLER. A status is a domain fact; the
               screen is what a Moroccan operator reads (ADR-168). */
            'ts_case_statuses' => $this->translated(CaseStatus::labels()),
            'ts_cancellation_types' => $this->translated(CancellationType::labels()),
            'ts_authorization_statuses' => $this->translated(AuthorizationStatus::labels()),
            'ts_return_statuses' => $this->translated(ReturnStatus::labels()),
            'ts_decisions' => $this->translated(InspectionDecision::labels()),
            'ts_finding_codes' => $this->translated(ReturnFindingCode::labels()),
            'ts_reversal_types' => $this->translated(ReversalType::labels()),
            'ts_reversal_statuses' => $this->translated(ReversalStatus::labels()),
            'ts_policy_describe' => ReversalPolicy::describe(),
            'ts_currency' => SettlementPolicy::CURRENCY,
            /* Banners, not tooltips. */
            'ts_immutability_notice' => $this->module->t('The sale, the settlement line and the approved statement all stay exactly as they were; what you see below explains what happened afterwards.'),
            'ts_refund_notice' => $this->module->t('TWIZA executes no refund. There is no gateway, no bank operation and no card here; a credit is a record of what is owed back, not a payment.'),
            'ts_inspection_notice' => $this->module->t('Returned goods are never sellable because they arrived. They are sellable because somebody looked at them and said so, with their name attached.'),
            /* expected / actual / explanation are sentences an employee reads. */
            'ts_reconciliation' => array_map(function (array $finding): array {
                foreach (['expected', 'actual', 'explanation'] as $key) {
                    if (isset($finding[$key]) && is_string($finding[$key])) {
                        $finding[$key] = $this->module->t($finding[$key]);
                    }
                }

                return $finding;
            }, $this->reconciliation->analyse(50)),
            'ts_counts' => [
                'cases' => $this->repository->countCases(),
                'authorizations' => $this->repository->countAuthorizations(),
                'returns' => $this->repository->countReturns(),
                'reversals' => $this->repository->countReversals(),
            ],
            'ts_can_edit' => $this->access('edit'),
            'ts_token' => $this->token,
            'ts_current' => self::$currentIndex,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/returns.tpl'
        );

        parent::initContent();
    }

    /**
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
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function decorateCase(array $row): array
    {
        $status = (string) $row['case_status'];
        $type = (string) $row['cancellation_type'];

        $row['can_review'] = CaseStatus::canTransition($status, CaseStatus::PENDING_REVIEW);
        $row['can_approve'] = CaseStatus::canTransition($status, CaseStatus::APPROVED);
        $row['can_reject'] = CaseStatus::canTransition($status, CaseStatus::REJECTED);
        $row['can_execute'] = CaseStatus::acceptsExecution($status)
            && !CancellationType::isPostConsumption($type);
        $row['can_authorize'] = CaseStatus::isApproved($status)
            && CancellationType::requiresPhysicalReturn($type);
        $row['is_post_consumption'] = CancellationType::isPostConsumption($type);
        $row['requires_physical_return'] = CancellationType::requiresPhysicalReturn($type);
        $row['has_payload'] = $row['payload_hash'] !== null && (string) $row['payload_hash'] !== '';
        $row['payload_short'] = $row['has_payload'] ? substr((string) $row['payload_hash'], 0, 12) : '';
        /* What this case can and cannot do to the world, stated on the row. */
        $row['physical_effect'] = CancellationType::mayCreateMovement($type)
            ? $this->module->t('Stock may come back, through a return')
            : $this->module->t('No stock movement');
        $row['financial_effect'] = CancellationType::isPostConsumption($type)
            ? $this->module->t('A credit is possible once goods are physically back')
            : $this->module->t('No settlement line exists to credit');

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function decorateReturn(array $row): array
    {
        $status = (string) $row['return_status'];

        $row['can_inspect'] = ReturnStatus::isMutable($status);
        $row['can_commit'] = ReturnStatus::acceptsCommit($status);
        $row['is_committed'] = ReturnStatus::isCommitted($status);
        $row['authorized_quantity'] = (int) ($row['authorized_quantity'] ?? 0);
        $row['returned_quantity'] = (int) ($row['returned_quantity'] ?? 0);

        return $row;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function decorateReversal(array $row): array
    {
        $status = (string) $row['reversal_status'];

        $row['can_approve'] = ReversalStatus::canTransition($status, ReversalStatus::APPROVED);
        $row['can_direct'] = ReversalStatus::canTransition($status, ReversalStatus::SETTLED);
        $row['is_approved'] = ReversalStatus::isApproved($status);
        $row['amount_display'] = SettlementPolicy::forDisplay((string) $row['amount']);
        $row['unit_display'] = SettlementPolicy::forDisplay((string) $row['unit_purchase_price']);
        $row['line_amount_display'] = SettlementPolicy::forDisplay((string) ($row['line_amount'] ?? '0'));
        $row['line_unit_display'] = SettlementPolicy::forDisplay((string) ($row['line_unit_price'] ?? '0'));
        /* Shown so a reader can SEE that the credit used the original price
           rather than being told it did. */
        $row['price_matches_line'] = SettlementPolicy::compare(
            (string) $row['unit_purchase_price'], (string) ($row['line_unit_price'] ?? '0')) === 0;
        $row['statement_is_paid'] = (string) ($row['payment_status'] ?? '') === 'paid';

        return $row;
    }

    /**
     * One return in full: lines, inspections, findings, movements.
     *
     * @return array<string, mixed>|null
     */
    private function returnDetail(int $idReturn): ?array
    {
        $return = $this->repository->findReturn($idReturn);

        if ($return === null) {
            return null;
        }

        $lines = [];

        foreach ($this->repository->itemsForReturn($idReturn) as $item) {
            $idItem = (int) $item['id_ts_customer_return_item'];
            $allocation = $this->repository->originalAllocation(
                (int) $item['id_ts_fulfillment_allocation']);
            $inspection = $this->repository->findInspectionForItem($idItem);

            $item['allocation'] = $allocation;
            $item['inspection'] = $inspection;
            $item['findings'] = $inspection === null ? []
                : $this->repository->findingsForInspection((int) $inspection['id_ts_return_inspection']);
            $item['movements'] = $this->repository->returnMovementsForItem($idItem);
            $item['is_inspected'] = $inspection !== null
                && (string) $inspection['inspection_status'] === 'completed';
            $item['disposition_sum'] = (int) $item['accepted_quantity']
                + (int) $item['quarantined_quantity'] + (int) $item['damaged_quantity']
                + (int) $item['rejected_quantity'];
            $item['dispositions_balance'] = $item['disposition_sum'] === (int) $item['returned_quantity'];
            $item['consumed_quantity'] = $allocation === null ? 0 : (int) $allocation['consumed_quantity'];
            $item['unit_display'] = $allocation === null ? ''
                : SettlementPolicy::forDisplay((string) $allocation['purchase_price_snapshot']);
            $lines[] = $item;
        }

        $return['authorization'] = $this->repository->findAuthorization(
            (int) $return['id_ts_return_authorization']);

        return [
            'return' => $this->decorateReturn(array_merge($return, [
                'returned_quantity' => array_sum(array_map(static function (array $l): int {
                    return (int) $l['returned_quantity'];
                }, $lines)),
                'authorized_quantity' => (int) ($return['authorization']['authorized_quantity'] ?? 0),
            ])),
            'lines' => $lines,
        ];
    }

    /**
     * The actions, and nothing else.
     *
     * POST only, tokened, permissioned. A GET that committed a return would
     * fire when a browser prefetched the link, and stock would appear because
     * somebody hovered over a button.
     */
    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsReturnAction') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to change cancellations and returns.');

            return;
        }

        /* From the session, never the form. */
        $employee = (int) $this->context->employee->id;
        $action = (string) Tools::getValue('ts_action');
        $id = (int) Tools::getValue('ts_id');

        switch ($action) {
            case 'open_case':
                $result = $this->cases->open(
                    (int) Tools::getValue('ts_order'),
                    (string) Tools::getValue('ts_type'),
                    (string) Tools::getValue('ts_reason_code'),
                    $employee,
                    [
                        'id_ts_order_fulfillment' => (int) Tools::getValue('ts_fulfillment'),
                        'id_ts_stock_reservation' => (int) Tools::getValue('ts_reservation'),
                        'id_ts_order_context' => (int) Tools::getValue('ts_context'),
                    ],
                    (string) Tools::getValue('ts_note') ?: null
                );
                break;

            case 'submit_review':
                $result = $this->cases->submitForReview($id, $employee);
                break;

            case 'approve_case':
                $result = $this->cases->approve($id, $employee);
                break;

            case 'reject_case':
                $result = $this->cases->reject($id, $employee, (string) Tools::getValue('ts_reason'));
                break;

            case 'execute_pre_consumption':
                $result = $this->executions->executePreConsumption($id, $employee);
                break;

            case 'authorize_return':
                $result = $this->authorizations->authorize(
                    $id,
                    (int) Tools::getValue('ts_item'),
                    (int) Tools::getValue('ts_quantity'),
                    $employee,
                    (string) Tools::getValue('ts_expires') ?: null
                );
                break;

            case 'receive_return':
                $result = $this->returns->receive(
                    $id,
                    (int) Tools::getValue('ts_point'),
                    [[
                        'id_ts_fulfillment_allocation' => (int) Tools::getValue('ts_allocation'),
                        'returned_quantity' => (int) Tools::getValue('ts_quantity'),
                    ]],
                    $employee,
                    (string) Tools::getValue('ts_marker') ?: 'default',
                    (string) Tools::getValue('ts_note') ?: null
                );
                break;

            case 'inspect':
                $result = $this->returns->inspect(
                    $id,
                    (string) Tools::getValue('ts_decision'),
                    [
                        'accepted' => (int) Tools::getValue('ts_accepted'),
                        'quarantined' => (int) Tools::getValue('ts_quarantined'),
                        'damaged' => (int) Tools::getValue('ts_damaged'),
                        'rejected' => (int) Tools::getValue('ts_rejected'),
                    ],
                    [
                        'accepted' => (int) Tools::getValue('ts_location_accepted'),
                        'quarantine' => (int) Tools::getValue('ts_location_quarantine'),
                        'damaged' => (int) Tools::getValue('ts_location_damaged'),
                    ],
                    array_filter((array) Tools::getValue('ts_findings', [])),
                    $employee,
                    (string) Tools::getValue('ts_note') ?: null
                );
                break;

            case 'commit_return':
                $result = $this->commits->commit($id, $employee);
                break;

            case 'create_reversal':
                $result = $this->reversals->create(
                    $id,
                    (string) Tools::getValue('ts_reversal_type'),
                    (int) Tools::getValue('ts_quantity'),
                    (int) Tools::getValue('ts_case'),
                    $employee,
                    (string) Tools::getValue('ts_reason_code'),
                    (int) Tools::getValue('ts_movement'),
                    (int) Tools::getValue('ts_customer_return'),
                    (string) Tools::getValue('ts_note') ?: null
                );
                break;

            case 'approve_reversal':
                $result = $this->reversals->approve($id, $employee);
                break;

            case 'direct_reversal':
                $result = $this->reversals->directToStatement(
                    $id, (int) Tools::getValue('ts_statement'), $employee);
                break;

            case 'reconcile':
                $result = $this->reconciliation->applySafeAction(
                    (string) Tools::getValue('ts_safe_action'), $id, $employee);
                break;

            default:
                /* Everything not listed is refused. There is deliberately no
                   case that edits a sale, a line, a price or a quantity. */
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        if (!empty($result['ok'])) {
            $this->confirmations[] = $this->module->t((string) ($result['message'] ?? 'Done.'));

            /* Said again after the fact. A green "Credit approved" is exactly
               where somebody would assume money had gone back. */
            if ($action === 'create_reversal' || $action === 'approve_reversal') {
                $this->warnings[] = $this->module->t('No refund was executed. TWIZA moved no money and performed no bank operation.');
            }

            if ($action === 'commit_return') {
                $this->warnings[] = $this->module->t('The original sale was not changed. These are units arriving, recorded beside the sale that released them.');
            }

            return;
        }

        $this->errors[] = $this->module->t((string) ($result['message'] ?? 'That action could not be completed.'));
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
