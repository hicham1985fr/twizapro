<?php
/**
 * TWIZA-DEMO-2026 · step 6 — what the cooperative is owed, and one payment.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE WINDOW IS THE ISOLATION, AND IT IS THE WHOLE DESIGN.              │
 * │                                                                        │
 * │  `calculate()` sweeps EVERY unsettled `sale_out` movement inside the   │
 * │  period, not only the demo's. Three real ones from PILOT-001 sit in    │
 * │  the ledger dated 16–18 September, genuinely owed for and never        │
 * │  settled. A period opened over « September » would price them, and     │
 * │  the demo would have created a real financial record for a real        │
 * │  cooperative as a side effect of a demonstration.                      │
 * │                                                                        │
 * │  So the window opens on the day the demo's sales happened and not one  │
 * │  day earlier. The real three stay unsettled, which is what they were.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE CHAIN, AND WHY EACH LINK IS A DIFFERENT PERSON'S JOB
 *
 *   draft → open     somebody decides a period exists
 *   calculate        the ledger is priced from batch snapshots, not from
 *                    today's offer — a price agreed in September is what
 *                    September owes
 *   adjust           a signed, attributed correction; prices and quantities
 *                    are never editable
 *   review → approve the figure stops moving
 *   record a payment RECORDING is not PAYING. No bank is touched here, and
 *                    the screen says so in as many words.
 *
 * ONE STATEMENT IS PAID AND ONE IS NOT, deliberately: a settlements screen
 * where everything is settled shows nothing about the difference.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Settlement\SettlementApprovalService;
use Twiza\Solidarity\Application\Settlement\SettlementCalculationService;
use Twiza\Solidarity\Application\Settlement\SettlementPaymentRecordingService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Settlement\AdjustmentType;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;

final class SettlementStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /**
     * The window, which must begin AFTER the last real unsettled sale.
     *
     * The three real ones are dated 2026-09-16 to 2026-09-18. Opening on the
     * 25th leaves them where they are.
     */
    private const START = '2026-09-25 00:00:00';
    private const END = '2026-10-01 00:00:00';

    /** @var SettlementCalculationService */
    private $calculation;

    /** @var SettlementApprovalService */
    private $approval;

    /** @var SettlementPaymentRecordingService */
    private $payments;

    public function __construct()
    {
        $this->calculation = new SettlementCalculationService();
        $this->approval = new SettlementApprovalService();
        $this->payments = new SettlementPaymentRecordingService();
    }

    public function key(): string
    {
        return 'settlement';
    }

    public function title(): string
    {
        return 'One period, its statements, an adjustment and a payment';
    }

    public function existing(): array
    {
        $period = $this->demoPeriod();

        if ($period === null) {
            return ['period' => '(none)', 'statements' => 0, 'approved' => 0, 'payments' => 0,
                    'sales_in_window' => $this->unsettledInWindow()];
        }

        $id = (int) $period['id_ts_settlement_period'];

        return [
            'period' => $period['code'] . ' (' . $period['period_status'] . ')',
            'statements' => $this->countStatements($id),
            'approved' => $this->countStatements($id, StatementStatus::APPROVED),
            'payments' => $this->countPayments($id),
            'adjustments' => $this->countAdjustments($id),
            'sales_in_window' => $this->unsettledInWindow(),
        ];
    }

    public function plan(): array
    {
        $period = $this->demoPeriod();
        $plan = [];

        if ($period === null) {
            $plan[] = 'open a settlement period for ' . substr(self::START, 0, 10)
                . ' → ' . substr(self::END, 0, 10);
            $plan[] = 'price the ' . $this->unsettledInWindow() . ' unsettled sale(s) in it';
            $plan[] = 'add a signed adjustment, approve, and record one payment';

            return $plan;
        }

        $id = (int) $period['id_ts_settlement_period'];

        if ($this->countStatements($id) === 0) {
            $plan[] = 'price the ' . $this->unsettledInWindow() . ' unsettled sale(s) in the window';
        }

        if ($this->countAdjustments($id) === 0 && $this->countStatements($id) > 0) {
            $plan[] = 'add a signed adjustment to the first statement';
        }

        if ($this->countStatements($id) > 0
            && $this->countStatements($id, StatementStatus::APPROVED) === 0
        ) {
            $plan[] = 'review and approve the statements';
        }

        if ($this->countPayments($id) === 0
            && $this->countStatements($id, StatementStatus::APPROVED) > 0
        ) {
            $plan[] = 'record one payment — recording, not paying';
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];

        /* ── 1 · the period ── */
        $period = $this->demoPeriod();

        if ($period === null) {
            $opened = $this->calculation->openPeriod(self::START, self::END, self::EMPLOYEE);

            if (empty($opened['ok'])) {
                return ['written' => [], 'refused' => ['the period would not open: '
                    . (string) ($opened['reason'] ?? $opened['message'] ?? '')]];
            }

            $period = $this->demoPeriod();

            if ($period === null) {
                return ['written' => [], 'refused' => ['the period was opened and cannot be found again']];
            }

            $written[] = 'opened period ' . $period['code'];
        }

        $idPeriod = (int) $period['id_ts_settlement_period'];

        /* ── 2 · the arithmetic ── */
        if ($this->countStatements($idPeriod) === 0) {
            $calculated = $this->calculation->calculate($idPeriod, self::EMPLOYEE);

            if (empty($calculated['ok'])) {
                return ['written' => $written, 'refused' => ['calculation refused: '
                    . (string) ($calculated['reason'] ?? $calculated['message'] ?? '')]];
            }

            $written[] = 'priced the window: '
                . $this->countStatements($idPeriod) . ' statement(s), '
                . $this->countLines($idPeriod) . ' line(s)';
        }

        $statements = $this->statementsOf($idPeriod);

        if ($statements === []) {
            return ['written' => $written, 'refused' => [
                'nothing was priced — there is no unsettled sale in the window']];
        }

        /* ── 3 · a correction that is signed and attributed ── */
        if ($this->countAdjustments($idPeriod) === 0) {
            $first = $statements[0];

            $adjusted = $this->approval->addAdjustment(
                (int) $first['id_ts_settlement_statement'],
                AdjustmentType::CREDIT,
                '5.000000',
                AdjustmentType::COMMERCIAL_DISPUTE,
                self::EMPLOYEE,
                DemoSeedGuard::TOKEN . ' — agreed goodwill on the cracked bottles');

            if (empty($adjusted['ok'])) {
                $refused[] = 'the adjustment was refused: '
                    . (string) ($adjusted['reason'] ?? $adjusted['message'] ?? '');
            } else {
                $written[] = 'added a signed credit of 5.000000 to ' . $first['code'];
            }
        }

        /* ── 4 · the figure stops moving ── */
        foreach ($statements as $statement) {
            $id = (int) $statement['id_ts_settlement_statement'];

            if (StatementStatus::APPROVED === (string) $statement['statement_status']) {
                continue;
            }

            $this->approval->submitForReview($id, self::EMPLOYEE);
            $approved = $this->approval->approve($id, self::EMPLOYEE);

            if (empty($approved['ok'])) {
                $refused[] = $statement['code'] . ' would not approve: '
                    . (string) ($approved['reason'] ?? $approved['message'] ?? '');

                continue;
            }

            $written[] = 'approved ' . $statement['code'];
        }

        /* ── 5 · ONE payment, recorded, not made ── */
        if ($this->countPayments($idPeriod) === 0) {
            $approvedOnes = $this->statementsOf($idPeriod, StatementStatus::APPROVED);

            if ($approvedOnes === []) {
                $refused[] = 'nothing is approved, so nothing can be recorded as paid';

                return ['written' => $written, 'refused' => $refused];
            }

            $target = $approvedOnes[0];

            /* A PART OF IT, NOT ALL OF IT. The statement is 104.000000 and
               60.000000 is recorded against it, which leaves it
               partially paid — a third state the screen can draw, and a
               more honest picture than a ledger where everything is
               either untouched or settled in full.

               The field is `net_amount`. A first draft read
               `total_payable`, which does not exist on this table, and
               the service refused with « a payment amount must be
               positive » — the correct answer to an empty string. */
            $recorded = $this->payments->record(
                (int) $target['id_ts_settlement_statement'],
                '60.000000',
                SettlementPaymentRecordingService::METHOD_BANK_TRANSFER,
                self::EMPLOYEE,
                'DEMO-PAY-001',
                null,
                DemoSeedGuard::TOKEN . ' — recorded, not paid; no bank was touched');

            if (empty($recorded['ok'])) {
                $refused[] = 'the payment record was refused: '
                    . (string) ($recorded['reason'] ?? $recorded['message'] ?? '');
            } else {
                $written[] = 'recorded a bank transfer of 60.000000 against ' . $target['code']
                    . ' (net ' . $target['net_amount'] . ') — a note, not a transfer';
            }
        }

        return ['written' => $written, 'refused' => $refused];
    }

    /* ═════════════════════════════ internals ═════════════════════════════ */

    /** @return array<string, mixed>|null */
    private function demoPeriod(): ?array
    {
        $row = \Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_settlement_period`
              WHERE `period_start` = \'' . pSQL(self::START) . '\'
                AND `period_end` = \'' . pSQL(self::END) . '\'');

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Unsettled `sale_out` movements inside the window.
     *
     * The same question `eligibleMovements()` asks, so the plan can say how
     * many rows the calculation is about to be given rather than guessing.
     */
    private function unsettledInWindow(): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_stock_movement` m
              WHERE m.`movement_type` = \'sale_out\'
                AND m.`occurred_at` >= \'' . pSQL(self::START) . '\'
                AND m.`occurred_at` < \'' . pSQL(self::END) . '\'
                AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'ts_settlement_line` sl
                                 WHERE sl.`id_ts_stock_movement` = m.`id_ts_stock_movement`)');
    }

    /** @return array<int, array<string, mixed>> */
    private function statementsOf(int $idPeriod, ?string $status = null): array
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_settlement_statement`
              WHERE `id_ts_settlement_period` = ' . (int) $idPeriod
            . ($status === null ? '' : ' AND `statement_status` = \'' . pSQL($status) . '\'')
            . ' ORDER BY `id_ts_settlement_statement` ASC');

        return is_array($rows) ? $rows : [];
    }

    private function countStatements(int $idPeriod, ?string $status = null): int
    {
        return count($this->statementsOf($idPeriod, $status));
    }

    private function countLines(int $idPeriod): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_settlement_line` l
               JOIN `' . _DB_PREFIX_ . 'ts_settlement_statement` s
                 ON s.`id_ts_settlement_statement` = l.`id_ts_settlement_statement`
              WHERE s.`id_ts_settlement_period` = ' . (int) $idPeriod);
    }

    private function countAdjustments(int $idPeriod): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_settlement_adjustment` a
               JOIN `' . _DB_PREFIX_ . 'ts_settlement_statement` s
                 ON s.`id_ts_settlement_statement` = a.`id_ts_settlement_statement`
              WHERE s.`id_ts_settlement_period` = ' . (int) $idPeriod);
    }

    private function countPayments(int $idPeriod): int
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_settlement_payment` p
               JOIN `' . _DB_PREFIX_ . 'ts_settlement_statement` s
                 ON s.`id_ts_settlement_statement` = p.`id_ts_settlement_statement`
              WHERE s.`id_ts_settlement_period` = ' . (int) $idPeriod);
    }
}
