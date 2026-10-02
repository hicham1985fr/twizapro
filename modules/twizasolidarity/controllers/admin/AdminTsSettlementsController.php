<?php
/**
 * TWIZA Solidarity — Back Office: cooperative settlements.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO BUTTON ON THIS SCREEN PAYS ANYBODY.                                 │
 * │                                                                         │
 * │  There is no bank API, no gateway, no account number and no credential  │
 * │  anywhere behind these forms. "Record payment" writes down that a       │
 * │  transfer happened SOMEWHERE ELSE. The screen says so, in words, next   │
 * │  to the button — not in a tooltip somebody has to hover to find         │
 * │  (ADR-161, ADR-167).                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * There is no editable price and no editable quantity on this screen, in any
 * state. A settlement line is priced from the batch snapshot; a form field
 * over that number would make the snapshot advisory, and the whole guarantee
 * of P12 is that it is not (ADR-156, ADR-164). Corrections are made as
 * ADJUSTMENTS, which are signed, attributed and additive — a correction that
 * leaves a trail rather than one that replaces the original figure.
 *
 * The employee id comes from the session, never from the form. A posted
 * employee id would let one person approve another's settlement, and approval
 * is the act that turns a calculation into a debt.
 *
 * No SQL here. Reads go through `SettlementRepository`, writes through the
 * four services, which own the locks and the transactions.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Application\Settlement\SettlementApprovalService;
use Twiza\Solidarity\Application\Settlement\SettlementCalculationService;
use Twiza\Solidarity\Application\Settlement\SettlementPaymentRecordingService;
use Twiza\Solidarity\Application\Settlement\SettlementReconciliationService;
use Twiza\Solidarity\Domain\Settlement\AdjustmentType;
use Twiza\Solidarity\Domain\Settlement\PaymentStatus;
use Twiza\Solidarity\Domain\Settlement\PeriodStatus;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;
use Twiza\Solidarity\Infrastructure\Persistence\SettlementRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsSettlementsController extends ModuleAdminController
{
    /** @var SettlementRepository */
    private $repository;

    /** @var SettlementCalculationService */
    private $calculation;

    /** @var SettlementApprovalService */
    private $approval;

    /** @var SettlementPaymentRecordingService */
    private $payments;

    /** @var SettlementReconciliationService */
    private $reconciliation;

    public function __construct()
    {
        $this->bootstrap = true;
        /* The literal, not SettlementRepository::TABLE_PERIOD, and deliberately.
           `parent::__construct()` derives `$this->identifier` from this value
           (`'id_' . $this->table`), so the assignment must happen BEFORE the
           parent runs — and before it, the module autoloader is not registered
           yet, so touching a module class here threw ClassNotFoundError and made
           the tab a hard 500 (ADR-204).

           The constant remains the single source of truth. Topic 577 asserts
           this literal still equals it, so the duplication cannot drift. */
        $this->table = 'ts_settlement_period';
        $this->lang = false;
        parent::__construct();

        $this->repository = new SettlementRepository();
        $this->calculation = new SettlementCalculationService();
        $this->approval = new SettlementApprovalService();
        $this->payments = new SettlementPaymentRecordingService();
        $this->reconciliation = new SettlementReconciliationService();
    }

    public function initContent()
    {
        $this->handleActions();

        $periods = [];

        foreach ($this->repository->searchPeriods(50) as $row) {
            $status = (string) $row['period_status'];
            $counts = $this->repository->periodMovementCounts(
                (string) $row['period_start'], (string) $row['period_end']);

            $row['can_open'] = PeriodStatus::canTransition($status, PeriodStatus::OPEN);
            $row['can_calculate'] = PeriodStatus::acceptsCalculation($status);
            $row['can_review'] = PeriodStatus::canTransition($status, PeriodStatus::READY_FOR_REVIEW);
            $row['can_approve'] = PeriodStatus::canTransition($status, PeriodStatus::APPROVED);
            $row['can_lock'] = PeriodStatus::canTransition($status, PeriodStatus::LOCKED);
            $row['can_cancel'] = PeriodStatus::cancellableWhenEmpty($status)
                && (int) $row['statement_count'] === 0;
            $row['is_final'] = PeriodStatus::isFinal($status);
            $row['eligible_movements'] = $counts['eligible'];
            $row['unsettled_movements'] = $counts['unsettled'];
            $row['cooperative_count'] = $counts['cooperatives'];
            $row['gross_display'] = SettlementPolicy::forDisplay((string) $row['gross_total']);
            $row['net_display'] = SettlementPolicy::forDisplay((string) $row['net_total']);
            $periods[] = $row;
        }

        $idPeriod = (int) Tools::getValue('ts_period');
        $filters = $idPeriod > 0 ? ['id_ts_settlement_period' => $idPeriod] : [];
        $statements = [];

        foreach ($this->repository->searchStatements($filters, 100) as $row) {
            $statements[] = $this->decorateStatement($row);
        }

        /* One statement opened in full: its lines, its adjustments, its
           payments. Read-only, every one of them. */
        $detail = null;
        $idStatement = (int) Tools::getValue('ts_statement');

        if ($idStatement > 0) {
            $detail = $this->statementDetail($idStatement);
        }

        $this->context->smarty->assign([
            'ts_periods' => $periods,
            'ts_statements' => $statements,
            'ts_detail' => $detail,
            'ts_filter_period' => $idPeriod,
            /* Translated HERE, not in the template. The domain returns English
               because a status is a domain fact, not a piece of copy; the
               screen is what a Moroccan operator reads, so the screen is where
               it becomes French or Arabic (ADR-168). */
            'ts_period_statuses' => $this->translated(PeriodStatus::labels()),
            'ts_statement_statuses' => $this->translated(StatementStatus::labels()),
            'ts_payment_statuses' => $this->translated(PaymentStatus::labels()),
            'ts_adjustment_types' => $this->translated(AdjustmentType::labels()),
            'ts_payment_methods' => $this->translated(SettlementPaymentRecordingService::labels()),
            'ts_policy_describe' => SettlementPolicy::describe(),
            'ts_currency' => SettlementPolicy::CURRENCY,
            /* Shown as a banner, not a tooltip. */
            'ts_recording_notice' => $this->module->t('TWIZA executes no bank operation and stores no bank credentials; this only writes down a transfer that happened elsewhere.'),
            'ts_immutability_notice' => $this->module->t('Prices and quantities are never editable here. A settlement line is priced from the batch snapshot; corrections are made as adjustments, which are signed and attributed.'),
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
                'periods' => $this->repository->countPeriods(),
                'statements' => $this->repository->countStatements(),
                'lines' => $this->repository->countLines(),
            ],
            'ts_can_edit' => $this->access('edit'),
            'ts_token' => $this->token,
            'ts_current' => self::$currentIndex,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/settlements.tpl'
        );

        parent::initContent();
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
     * One statement row, with everything the screen needs to decide what to
     * offer — computed from the DOMAIN, never re-derived in the template.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private function decorateStatement(array $row): array
    {
        $status = (string) $row['statement_status'];
        $net = SettlementPolicy::normalise($row['net_amount']);
        $paid = SettlementPolicy::normalise($row['paid_total'] ?? '0');

        $row['is_mutable'] = StatementStatus::isMutable($status);
        $row['is_approved'] = StatementStatus::isApproved($status);
        $row['accepts_payment'] = StatementStatus::acceptsPayment($status);
        $row['can_submit'] = StatementStatus::canTransition($status, StatementStatus::UNDER_REVIEW);
        $row['can_approve'] = StatementStatus::canTransition($status, StatementStatus::APPROVED);
        $row['can_dispute'] = StatementStatus::canTransition($status, StatementStatus::DISPUTED);
        /* Adjustments only while mutable. After approval the figure is agreed,
           and a later adjustment would move an agreed number silently. */
        $row['can_adjust'] = StatementStatus::isMutable($status);
        $row['gross_display'] = SettlementPolicy::forDisplay((string) $row['gross_amount']);
        $row['adjustment_display'] = SettlementPolicy::forDisplay((string) $row['adjustment_amount']);
        $row['net_display'] = SettlementPolicy::forDisplay($net);
        $row['paid_display'] = SettlementPolicy::forDisplay($paid);
        $row['remaining_display'] = SettlementPolicy::forDisplay(SettlementPolicy::remaining($net, $paid));
        $row['payment_status_derived'] = PaymentStatus::derive($net, $paid);
        /* NULL before approval, and shown as "not approved yet" rather than as
           an empty box, so an operator can tell an unapproved statement from a
           broken one. */
        $row['has_payload'] = $row['payload_hash'] !== null && (string) $row['payload_hash'] !== '';
        $row['payload_short'] = $row['has_payload']
            ? substr((string) $row['payload_hash'], 0, 12) : '';
        $row['total_quantity'] = (int) $row['eligible_quantity'];
        $row['adjustment_count'] = (int) ($row['adjustment_count'] ?? 0);

        return $row;
    }

    /**
     * Lines, adjustments and payments for one statement.
     *
     * @return array<string, mixed>|null
     */
    private function statementDetail(int $idStatement): ?array
    {
        $statement = $this->repository->findStatement($idStatement);

        if ($statement === null) {
            return null;
        }

        $lines = [];

        foreach ($this->repository->linesFor($idStatement) as $line) {
            /* The line's own frozen names, so the detail view reads what was
               settled rather than what the product is called today. */
            $line['id_product'] = (int) $line['id_product_snapshot'];
            $line['id_product_attribute'] = (int) $line['id_product_attribute_snapshot'];
            $line['movement_occurred_at'] = (string) $line['occurred_at'];
            $line['unit_display'] = SettlementPolicy::forDisplay((string) $line['unit_purchase_price']);
            $line['amount_display'] = SettlementPolicy::forDisplay((string) $line['line_amount']);
            /* Recomputed for the reader, not stored: the screen shows that the
               stored amount IS quantity x price, so a discrepancy is visible
               rather than merely detectable. */
            $line['recomputed'] = SettlementPolicy::lineAmount(
                (int) $line['quantity'], (string) $line['unit_purchase_price']);
            $line['arithmetic_ok'] = SettlementPolicy::compare(
                $line['recomputed'], (string) $line['line_amount']) === 0;
            $lines[] = $line;
        }

        $adjustments = [];

        foreach ($this->repository->adjustmentsFor($idStatement) as $adjustment) {
            $adjustment['signed'] = AdjustmentType::signedAmount(
                (string) $adjustment['adjustment_type'], (string) $adjustment['amount']);
            $adjustment['signed_display'] = SettlementPolicy::forDisplay($adjustment['signed']);
            $adjustments[] = $adjustment;
        }

        $payments = [];
        $cumulative = '0.000000';

        foreach ($this->repository->paymentsFor($idStatement) as $payment) {
            $cumulative = SettlementPolicy::add($cumulative, (string) $payment['amount']);
            $payment['amount_display'] = SettlementPolicy::forDisplay((string) $payment['amount']);
            $payment['cumulative_display'] = SettlementPolicy::forDisplay($cumulative);
            $payments[] = $payment;
        }

        /* `paid_total` is a derived column of the listing query, so it is
           supplied here from the payments themselves rather than left absent
           and quietly read as zero. */
        $statement['paid_total'] = $this->repository->paidTotal($idStatement);

        return [
            'statement' => $this->decorateStatement($statement),
            'lines' => $lines,
            'adjustments' => $adjustments,
            'payments' => $payments,
        ];
    }

    /**
     * The actions, and nothing else.
     *
     * POST only, with the controller token, and only for an employee with edit
     * permission. A GET that approved a statement would fire when a browser
     * prefetched the link, and a cooperative would be owed money because
     * somebody hovered over a button.
     */
    private function handleActions(): void
    {
        if (!Tools::isSubmit('submitTsSettlementAction') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to change settlements.');

            return;
        }

        /* From the session, never the form. */
        $employee = (int) $this->context->employee->id;
        $action = (string) Tools::getValue('ts_action');
        $id = (int) Tools::getValue('ts_id');

        switch ($action) {
            case 'open_period':
                $result = $this->calculation->openPeriod(
                    (string) Tools::getValue('ts_start'),
                    (string) Tools::getValue('ts_end'),
                    $employee
                );
                break;

            case 'draft_period':
                $result = $this->calculation->draftPeriod(
                    (string) Tools::getValue('ts_start'),
                    (string) Tools::getValue('ts_end'),
                    $employee
                );
                break;

            case 'open':
                $result = $this->calculation->openDraft($id, $employee);
                break;

            case 'approve_period':
                $result = $this->approval->approvePeriod($id, $employee);
                break;

            case 'lock_period':
                $result = $this->approval->lockPeriod($id, $employee);
                break;

            case 'calculate':
                $result = $this->calculation->calculate($id, $employee);
                break;

            case 'ready_for_review':
                $result = $this->calculation->markReadyForReview($id);
                break;

            case 'cancel_period':
                $result = $this->calculation->cancelEmptyPeriod(
                    $id, $employee, (string) Tools::getValue('ts_reason'));
                break;

            case 'add_adjustment':
                $result = $this->approval->addAdjustment(
                    $id,
                    (string) Tools::getValue('ts_type'),
                    (string) Tools::getValue('ts_amount'),
                    (string) Tools::getValue('ts_reason_code'),
                    $employee,
                    (string) Tools::getValue('ts_note') ?: null
                );
                break;

            case 'submit_review':
                $result = $this->approval->submitForReview($id, $employee);
                break;

            case 'approve':
                $result = $this->approval->approve($id, $employee);
                break;

            case 'dispute':
                $result = $this->approval->markDisputed(
                    $id, $employee, (string) Tools::getValue('ts_reason'));
                break;

            case 'record_payment':
                $result = $this->payments->record(
                    $id,
                    (string) Tools::getValue('ts_amount'),
                    (string) Tools::getValue('ts_method'),
                    $employee,
                    (string) Tools::getValue('ts_reference') ?: null,
                    null,
                    (string) Tools::getValue('ts_note') ?: null
                );
                break;

            case 'reconcile':
                $result = $this->reconciliation->applySafeAction(
                    (string) Tools::getValue('ts_safe_action'), $id, $employee);
                break;

            default:
                /* Everything not listed above is refused, including anything
                   that would look like editing a price or deleting a line. */
                $this->errors[] = $this->module->t('That action is not available.');

                return;
        }

        if (!empty($result['ok'])) {
            $this->confirmations[] = $this->module->t((string) ($result['message'] ?? 'Done.'));

            /* Said again after the fact, because a green confirmation reading
               "Payment recorded" is exactly where somebody would assume a
               transfer had left the bank. */
            if ($action === 'record_payment') {
                $this->warnings[] = $this->module->t('No money was transferred. TWIZA executed no bank operation.');
            }

            foreach ((array) ($result['warnings'] ?? []) as $warning) {
                $this->warnings[] = $this->module->t((string) $warning);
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
