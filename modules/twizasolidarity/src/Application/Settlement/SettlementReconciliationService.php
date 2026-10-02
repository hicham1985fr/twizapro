<?php
/**
 * TWIZA Solidarity — what looks wrong with the money, and the little that is
 * safe to put right.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT NEVER GUESSES ABOUT MONEY.                                          │
 * │                                                                         │
 * │  It will not create a payment, approve a statement, change a price or a │
 * │  quantity, delete a line, touch a `sale_out`, or decide which           │
 * │  cooperative an orphaned movement belongs to. Every one of those is a   │
 * │  financial judgement somebody has to sign their name to (ADR-165).      │
 * │                                                                         │
 * │  What it MAY do is recompute a DERIVED value from rows that already     │
 * │  exist — a total from its lines, a payment status from its payments.    │
 * │  That is not a decision; it is arithmetic somebody already authorised.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Separate from the diagnostics on purpose. The diagnostics answer "is
 * anything wrong across the whole shop"; this answers "what exactly is wrong
 * with THIS, what did I expect, what did I find, and can it be fixed safely".
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Settlement;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Settlement\AdjustmentType;
use Twiza\Solidarity\Domain\Settlement\PaymentStatus;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;
use Twiza\Solidarity\Infrastructure\Persistence\SettlementRepository;

final class SettlementReconciliationService
{
    public const SEVERITY_ERROR = 'error';
    public const SEVERITY_WARNING = 'warning';

    /* ── the twenty-two findings ── */
    public const ELIGIBLE_NOT_SETTLED = 'eligible_sale_out_not_settled';
    public const MOVEMENT_SETTLED_TWICE = 'movement_settled_more_than_once';
    public const LINE_WITHOUT_MOVEMENT = 'line_without_movement';
    public const MOVEMENT_NOT_SALE = 'line_movement_is_not_a_sale';
    public const QUANTITY_MISMATCH = 'line_quantity_mismatch';
    public const BATCH_MISMATCH = 'line_batch_mismatch';
    public const COOPERATIVE_MISMATCH = 'line_cooperative_snapshot_mismatch';
    public const PRICE_MISMATCH = 'line_price_not_batch_snapshot';
    public const CURRENCY_MISMATCH = 'line_currency_mismatch';
    public const LINE_ARITHMETIC_MISMATCH = 'line_arithmetic_mismatch';
    public const GROSS_MISMATCH = 'statement_gross_mismatch';
    public const ADJUSTMENT_MISMATCH = 'statement_adjustment_total_mismatch';
    public const NET_MISMATCH = 'statement_net_mismatch';
    public const PAYMENT_TOTAL_MISMATCH = 'statement_payment_total_mismatch';
    public const PAYMENT_STATUS_MISMATCH = 'statement_payment_status_mismatch';
    public const PAYLOAD_MISMATCH = 'approved_statement_payload_mismatch';
    public const LATE_MOVEMENT = 'late_movement_in_approved_period';
    public const PURCHASED_WRONGLY_SETTLED = 'purchased_mode_wrongly_settled';
    public const ELIGIBLE_MODE_OMITTED = 'eligible_supply_mode_omitted';
    public const PAYMENT_EXCEEDS_PAYABLE = 'payment_exceeds_payable';
    public const DUPLICATE_STATEMENT_SCOPE = 'duplicate_statement_scope';
    public const PERIOD_OVERLAP = 'overlapping_period_eligibility';

    /* ── the four safe actions ── */
    public const ACTION_RECALCULATE_TOTALS = 'recalculate_totals';
    public const ACTION_REFRESH_PAYMENT_STATUS = 'refresh_payment_status';
    public const ACTION_MARK_PENDING = 'mark_pending_for_next_calculation';
    public const ACTION_NONE = 'none';

    /** @var SettlementRepository */
    private $repository;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?SettlementRepository $repository = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new SettlementRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /** @return string[] */
    public static function codes(): array
    {
        return [
            self::ELIGIBLE_NOT_SETTLED, self::MOVEMENT_SETTLED_TWICE, self::LINE_WITHOUT_MOVEMENT,
            self::MOVEMENT_NOT_SALE, self::QUANTITY_MISMATCH, self::BATCH_MISMATCH,
            self::COOPERATIVE_MISMATCH, self::PRICE_MISMATCH, self::CURRENCY_MISMATCH,
            self::LINE_ARITHMETIC_MISMATCH, self::GROSS_MISMATCH, self::ADJUSTMENT_MISMATCH,
            self::NET_MISMATCH, self::PAYMENT_TOTAL_MISMATCH, self::PAYMENT_STATUS_MISMATCH,
            self::PAYLOAD_MISMATCH, self::LATE_MOVEMENT, self::PURCHASED_WRONGLY_SETTLED,
            self::ELIGIBLE_MODE_OMITTED, self::PAYMENT_EXCEEDS_PAYABLE,
            self::DUPLICATE_STATEMENT_SCOPE, self::PERIOD_OVERLAP,
        ];
    }

    /**
     * Everything that looks wrong, with expected and actual beside each other.
     *
     * READ-ONLY. Not one write, in any branch. It is called by an operator who
     * has already noticed something is off, and it must not change what they
     * are looking at.
     *
     * @return array<int, array<string, mixed>>
     */
    public function analyse(int $limit = 200): array
    {
        $findings = [];

        foreach ($this->movementFindings($limit) as $f) { $findings[] = $f; }
        foreach ($this->lineFindings($limit) as $f) { $findings[] = $f; }
        foreach ($this->statementFindings($limit) as $f) { $findings[] = $f; }
        foreach ($this->paymentFindings($limit) as $f) { $findings[] = $f; }
        foreach ($this->scopeFindings($limit) as $f) { $findings[] = $f; }

        return $findings;
    }

    /** @return array<int, array<string, mixed>> */
    private function movementFindings(int $limit): array
    {
        $p = _DB_PREFIX_;
        $LN = $p . SettlementRepository::TABLE_LINE;
        $out = [];

        /* 1 — a sale that is owed for and has no line. Reported with the
               supply mode, because a purchased-mode sale is EXPECTED to have
               none and an eligible one is not (ADR-158). */
        $rows = $this->db->executeS(
            'SELECT m.`id_ts_stock_movement`, m.`occurred_at`, ABS(m.`quantity_delta`) AS `qty`,
                    b.`supply_mode_snapshot`, b.`id_ts_cooperative_snapshot`
             FROM `' . $p . 'ts_stock_movement` m
             JOIN `' . $p . 'ts_stock_batch` b ON b.`id_ts_stock_batch` = m.`id_ts_stock_batch`
             WHERE m.`movement_type` = "sale_out"
               AND NOT EXISTS (SELECT 1 FROM `' . $LN . '` l
                   WHERE l.`id_ts_stock_movement` = m.`id_ts_stock_movement`)
             ORDER BY m.`id_ts_stock_movement` ASC LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $eligible = in_array((string) $r['supply_mode_snapshot'],
                SettlementPolicy::settlesOnSale(), true);

            /* An APPROVED period covering it means it is late, and late is a
               different story from merely unsettled (ADR-166). */
            $late = (int) $this->db->getValue(
                'SELECT COUNT(*) FROM `' . $p . SettlementRepository::TABLE_PERIOD . '` pe
                 WHERE pe.`period_status` IN ("approved", "locked", "archived")
                   AND "' . pSQL((string) $r['occurred_at']) . '" >= pe.`period_start`
                   AND "' . pSQL((string) $r['occurred_at']) . '" < pe.`period_end`'
            ) > 0;

            if (!$eligible) {
                continue;
            }

            $out[] = $this->finding(
                $late ? self::LATE_MOVEMENT : self::ELIGIBLE_NOT_SETTLED,
                self::SEVERITY_WARNING, 'stock_movement', (int) $r['id_ts_stock_movement'],
                sprintf('a settlement line for %d unit(s)', (int) $r['qty']), 'none',
                self::ACTION_MARK_PENDING,
                $late
                    ? 'This sale happened inside a period that has already been approved. It is NOT '
                      . 'appended to that statement — an approved figure is an agreement — so it stays '
                      . 'unsettled and is eligible for the next open period whose window covers it.'
                    /* A format, so t() can read it back; the mode is named by its label. */
                    : sprintf('An eligible sale (%s) with no settlement line. It will be picked up by the next '
                      . 'calculation of a period covering it.',
                        \Twiza\Solidarity\Domain\Offer\SupplyMode::labels()[(string) $r['supply_mode_snapshot']]
                        ?? (string) $r['supply_mode_snapshot'])
            );
        }

        /* 18 — the opposite: a purchased-mode sale that WAS settled. */
        $rows = $this->db->executeS(
            'SELECT l.`id_ts_settlement_line`, l.`supply_mode_snapshot`
             FROM `' . $LN . '` l
             WHERE l.`supply_mode_snapshot` NOT IN ('
            . implode(',', array_map(static function (string $m): string { return '"' . pSQL($m) . '"'; },
                SettlementPolicy::settlesOnSale())) . ')
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::PURCHASED_WRONGLY_SETTLED, self::SEVERITY_ERROR,
                'settlement_line', (int) $r['id_ts_settlement_line'],
                'a supply mode that settles on sale', (string) $r['supply_mode_snapshot'],
                self::ACTION_NONE,
                'This line settles a supply mode V1 does not settle on sale. Removing it would be '
                . 'deleting a financial record, which this service will not do — an operator must decide.');
        }

        /* 2 — settled twice. The index prevents it; if it appears, the index
               is gone and somebody has been paid twice (ADR-157). */
        $rows = $this->db->executeS(
            'SELECT `id_ts_stock_movement`, COUNT(*) AS `n` FROM `' . $LN . '`
             GROUP BY `id_ts_stock_movement` HAVING COUNT(*) > 1 LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::MOVEMENT_SETTLED_TWICE, self::SEVERITY_ERROR,
                'stock_movement', (int) $r['id_ts_stock_movement'], '1 settlement line',
                (string) $r['n'] . ' settlement lines', self::ACTION_NONE,
                'This movement has been settled more than once, so a cooperative has been credited '
                . 'twice for the same units. Choosing which line to remove is a financial decision.');
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function lineFindings(int $limit): array
    {
        $p = _DB_PREFIX_;
        $LN = $p . SettlementRepository::TABLE_LINE;
        $out = [];

        $rows = $this->db->executeS(
            'SELECT l.*, m.`movement_type`, m.`quantity_delta`, m.`id_ts_stock_batch` AS `movement_batch`,
                    b.`purchase_price_snapshot`, b.`id_ts_cooperative_snapshot` AS `batch_cooperative`,
                    b.`currency_iso_snapshot`
             FROM `' . $LN . '` l
             LEFT JOIN `' . $p . 'ts_stock_movement` m ON m.`id_ts_stock_movement` = l.`id_ts_stock_movement`
             LEFT JOIN `' . $p . 'ts_stock_batch` b ON b.`id_ts_stock_batch` = l.`id_ts_stock_batch`
             ORDER BY l.`id_ts_settlement_line` ASC LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $l) {
            $id = (int) $l['id_ts_settlement_line'];

            if ($l['movement_type'] === null) {
                $out[] = $this->finding(self::LINE_WITHOUT_MOVEMENT, self::SEVERITY_ERROR,
                    'settlement_line', $id, 'a stock movement', 'none', self::ACTION_NONE,
                    'This line prices a movement that no longer exists. The evidence behind the money '
                    . 'is gone, and nothing here can invent it.');
                continue;
            }

            if ((string) $l['movement_type'] !== 'sale_out') {
                $out[] = $this->finding(self::MOVEMENT_NOT_SALE, self::SEVERITY_ERROR,
                    'settlement_line', $id, 'sale_out', (string) $l['movement_type'], self::ACTION_NONE,
                    'Money is owed here against something that was not a sale.');
            }

            if ((int) $l['quantity'] !== abs((int) $l['quantity_delta'])) {
                $out[] = $this->finding(self::QUANTITY_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_line', $id, (string) abs((int) $l['quantity_delta']),
                    (string) (int) $l['quantity'], self::ACTION_NONE,
                    'The line quantity differs from the movement it came from. Changing a quantity '
                    . 'changes what is owed, so only an operator may.');
            }

            if ((int) $l['id_ts_stock_batch'] !== (int) $l['movement_batch']) {
                $out[] = $this->finding(self::BATCH_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_line', $id, 'batch ' . (int) $l['movement_batch'],
                    'batch ' . (int) $l['id_ts_stock_batch'], self::ACTION_NONE,
                    'The line names a different batch than the movement, so the price it used came '
                    . 'from the wrong units.');
            }

            if ($l['batch_cooperative'] !== null
                && (int) $l['id_ts_cooperative_snapshot'] !== (int) $l['batch_cooperative']) {
                $out[] = $this->finding(self::COOPERATIVE_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_line', $id, 'cooperative ' . (int) $l['batch_cooperative'],
                    'cooperative ' . (int) $l['id_ts_cooperative_snapshot'], self::ACTION_NONE,
                    'The line credits a different cooperative than the batch does. Deciding which is '
                    . 'right is deciding who gets paid.');
            }

            if ($l['purchase_price_snapshot'] !== null
                && SettlementPolicy::compare((string) $l['unit_purchase_price'],
                    (string) $l['purchase_price_snapshot']) !== 0) {
                $out[] = $this->finding(self::PRICE_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_line', $id, (string) $l['purchase_price_snapshot'],
                    (string) $l['unit_purchase_price'], self::ACTION_NONE,
                    'The line price is not the batch snapshot. The batch is the financial truth '
                    . '(ADR-156), and correcting a price is a financial decision.');
            }

            if ($l['currency_iso_snapshot'] !== null
                && (string) $l['currency_iso'] !== (string) $l['currency_iso_snapshot']) {
                $out[] = $this->finding(self::CURRENCY_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_line', $id, (string) $l['currency_iso_snapshot'],
                    (string) $l['currency_iso'], self::ACTION_NONE,
                    'The line currency differs from the batch it came from.');
            }

            $expected = SettlementPolicy::lineAmount((int) $l['quantity'], (string) $l['unit_purchase_price']);

            if (SettlementPolicy::compare($expected, (string) $l['line_amount']) !== 0) {
                $out[] = $this->finding(self::LINE_ARITHMETIC_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_line', $id, $expected, (string) $l['line_amount'], self::ACTION_NONE,
                    'quantity x unit price does not equal the stored amount. The stored amount was '
                    . 'written by something other than the policy.');
            }
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function statementFindings(int $limit): array
    {
        $out = [];

        foreach ($this->repository->searchStatements([], $limit) as $s) {
            $id = (int) $s['id_ts_settlement_statement'];
            $lines = $this->repository->linesFor($id);
            $adjustments = $this->repository->adjustmentsFor($id);
            $approved = StatementStatus::isApproved((string) $s['statement_status']);
            /* A NOT-yet-approved statement may have its derived totals put
               right; an approved one may not, because the figure was agreed. */
            $action = $approved ? self::ACTION_NONE : self::ACTION_RECALCULATE_TOTALS;

            $gross = '0.000000';
            foreach ($lines as $l) { $gross = SettlementPolicy::add($gross, (string) $l['line_amount']); }

            if (SettlementPolicy::compare($gross, (string) $s['gross_amount']) !== 0) {
                $out[] = $this->finding(self::GROSS_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_statement', $id, $gross, (string) $s['gross_amount'], $action,
                    $approved
                        ? 'The gross does not match the lines, and the statement is approved — the '
                          . 'figure was agreed as it stands, so an operator must resolve it.'
                        : 'The gross does not match the sum of the lines. Recomputing a derived total '
                          . 'from rows that already exist is arithmetic, not a decision.');
            }

            $adjustmentTotal = '0.000000';
            foreach ($adjustments as $a) {
                $adjustmentTotal = SettlementPolicy::add($adjustmentTotal,
                    AdjustmentType::signedAmount((string) $a['adjustment_type'], (string) $a['amount']));
            }

            if (SettlementPolicy::compare($adjustmentTotal, (string) $s['adjustment_amount']) !== 0) {
                $out[] = $this->finding(self::ADJUSTMENT_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_statement', $id, $adjustmentTotal, (string) $s['adjustment_amount'],
                    $action, 'The adjustment total does not match the recorded adjustments.');
            }

            $net = SettlementPolicy::net((string) $s['gross_amount'], (string) $s['adjustment_amount']);

            if (SettlementPolicy::compare($net, (string) $s['net_amount']) !== 0) {
                $out[] = $this->finding(self::NET_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_statement', $id, $net, (string) $s['net_amount'], $action,
                    'The net is not gross plus adjustments.');
            }

            /* 16 — the fingerprint frozen at approval no longer matches. */
            if ($approved && (string) $s['payload_hash'] !== '') {
                $recomputed = SettlementApprovalService::payloadHash($s, $lines, $adjustments);

                if ($recomputed !== (string) $s['payload_hash']) {
                    $out[] = $this->finding(self::PAYLOAD_MISMATCH, self::SEVERITY_ERROR,
                        'settlement_statement', $id, (string) $s['payload_hash'], $recomputed,
                        self::ACTION_NONE,
                        'This approved statement has changed since it was agreed. Nothing here will '
                        . 'rewrite the hash: doing so would hide the change rather than report it.');
                }
            }
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function paymentFindings(int $limit): array
    {
        $out = [];

        foreach ($this->repository->searchStatements([], $limit) as $s) {
            $id = (int) $s['id_ts_settlement_statement'];
            $net = SettlementPolicy::normalise($s['net_amount']);
            $paid = $this->repository->paidTotal($id);
            $reported = SettlementPolicy::normalise($s['paid_total'] ?? '0');

            if (SettlementPolicy::compare($paid, $reported) !== 0) {
                $out[] = $this->finding(self::PAYMENT_TOTAL_MISMATCH, self::SEVERITY_ERROR,
                    'settlement_statement', $id, $paid, $reported,
                    self::ACTION_REFRESH_PAYMENT_STATUS,
                    'The recorded payments do not sum to the reported total.');
            }

            if (SettlementPolicy::compare($paid, $net) > 0) {
                $out[] = $this->finding(self::PAYMENT_EXCEEDS_PAYABLE, self::SEVERITY_ERROR,
                    'settlement_statement', $id, 'at most ' . $net, $paid, self::ACTION_NONE,
                    'More has been recorded than is owed. Removing a payment record is not something '
                    . 'this service will do — a payment record is evidence.');
            }

            $derived = PaymentStatus::derive($net, $paid);

            if ($derived !== (string) $s['payment_status']) {
                $out[] = $this->finding(self::PAYMENT_STATUS_MISMATCH, self::SEVERITY_WARNING,
                    'settlement_statement', $id, $derived, (string) $s['payment_status'],
                    self::ACTION_REFRESH_PAYMENT_STATUS,
                    'The payment status disagrees with the payments recorded. The status is derived, '
                    . 'so recomputing it changes no money.');
            }
        }

        return $out;
    }

    /** @return array<int, array<string, mixed>> */
    private function scopeFindings(int $limit): array
    {
        $p = _DB_PREFIX_;
        $out = [];

        $rows = $this->db->executeS(
            'SELECT MIN(`id_ts_settlement_statement`) AS `id`, COUNT(*) AS `n`,
                    CONCAT(`id_ts_settlement_period`, "/", `id_ts_cooperative_snapshot`,
                           "/", `currency_iso`) AS `scope`
             FROM `' . $p . SettlementRepository::TABLE_STATEMENT . '`
             GROUP BY `id_ts_settlement_period`, `id_ts_cooperative_snapshot`, `currency_iso`
             HAVING COUNT(*) > 1 LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::DUPLICATE_STATEMENT_SCOPE, self::SEVERITY_ERROR,
                'settlement_statement', (int) $r['id'], '1 statement for ' . (string) $r['scope'],
                (string) $r['n'] . ' statements', self::ACTION_NONE,
                'Two statements hold part of what one cooperative is owed for one period, and '
                . 'whichever is paid first will look complete.');
        }

        $rows = $this->db->executeS(
            'SELECT a.`id_ts_settlement_period` AS `id`, a.`code` AS `a`, b.`code` AS `b`
             FROM `' . $p . SettlementRepository::TABLE_PERIOD . '` a
             JOIN `' . $p . SettlementRepository::TABLE_PERIOD . '` b
                 ON b.`id_ts_settlement_period` > a.`id_ts_settlement_period`
                AND a.`period_start` < b.`period_end` AND a.`period_end` > b.`period_start`
             WHERE a.`period_status` NOT IN ("cancelled", "archived")
               AND b.`period_status` NOT IN ("cancelled", "archived")
             LIMIT ' . (int) $limit
        );

        foreach ((array) $rows as $r) {
            $out[] = $this->finding(self::PERIOD_OVERLAP, self::SEVERITY_ERROR,
                'settlement_period', (int) $r['id'], 'no overlap',
                (string) $r['a'] . ' overlaps ' . (string) $r['b'], self::ACTION_NONE,
                'Two live periods claim the same movements. Whichever calculates second finds them '
                . 'settled, so one cooperative is paid and the other period looks empty.');
        }

        return $out;
    }

    /**
     * Apply ONE safe action to ONE entity.
     *
     * Every allowed action recomputes a DERIVED value from rows that already
     * exist. None of them creates, deletes, prices or approves anything, and
     * the forbidden list is enforced by there being no branch that does it
     * (ADR-165).
     *
     * @return array<string, mixed>
     */
    public function applySafeAction(string $action, int $entityId, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A repair must name the employee who ran it.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            if ($action === self::ACTION_RECALCULATE_TOTALS) {
                $statement = $this->repository->findStatementForUpdate($entityId);

                if ($statement === null) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('statement_missing', 'No such statement.');
                }

                /* NEVER on an approved statement. The figure was agreed, and
                   recomputing it would move an agreement (ADR-160). */
                if (StatementStatus::isApproved((string) $statement['statement_status'])) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('statement_frozen',
                        'An approved statement is not recalculated; an operator must resolve it.');
                }

                $this->repository->recomputeStatementTotals($entityId);
                $this->db->execute('COMMIT');
                $fresh = $this->repository->findStatement($entityId);

                return array_merge(
                    self::accept('totals_recalculated', 'Derived totals recomputed from the lines.'),
                    ['gross_amount' => (string) $fresh['gross_amount'],
                     'adjustment_amount' => (string) $fresh['adjustment_amount'],
                     'net_amount' => (string) $fresh['net_amount']]
                );
            }

            if ($action === self::ACTION_REFRESH_PAYMENT_STATUS) {
                $statement = $this->repository->findStatementForUpdate($entityId);

                if ($statement === null) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('statement_missing', 'No such statement.');
                }

                $net = SettlementPolicy::normalise($statement['net_amount']);
                $paid = $this->repository->paidTotal($entityId);
                $derived = PaymentStatus::derive($net, $paid);

                $this->repository->recomputePaymentStatus($entityId, $derived,
                    $derived === PaymentStatus::PAID ? ((string) $statement['paid_at'] ?: $now) : null);

                $this->db->execute('COMMIT');

                return array_merge(
                    self::accept('payment_status_refreshed', 'Payment status recomputed.'),
                    ['payment_status' => $derived, 'paid_total' => $paid,
                     'remaining' => SettlementPolicy::remaining($net, $paid)]
                );
            }

            if ($action === self::ACTION_MARK_PENDING) {
                /* Deliberately a NO-OP that reports. There is nothing to write:
                   an unsettled movement is already eligible for the next
                   calculation, by virtue of having no line. Inventing a
                   "pending" flag would be a second source of truth about
                   something the absence of a row already says. */
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::accept('already_pending',
                        'Nothing to write: a movement with no settlement line is already eligible '
                        . 'for the next calculation of a period covering it.'),
                    ['id_ts_stock_movement' => $entityId]
                );
            }

            $this->db->execute('ROLLBACK');

            /* Anything else is a financial decision. */
            return self::refuse('action_not_safe',
                'That is not a safe reconciliation action. Prices, quantities, lines, payments and '
                . 'approvals are financial decisions and are never made here.');
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('action_failed', get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /** @return array<string, mixed> */
    private function finding(
        string $code, string $severity, string $entityType, int $entityId,
        string $expected, string $actual, string $action, string $explanation
    ): array {
        return [
            'issue_code' => $code,
            'severity' => $severity,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'expected' => $expected,
            'actual' => $actual,
            'safe_action_available' => $action !== self::ACTION_NONE,
            'safe_action' => $action,
            'explanation' => $explanation,
        ];
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            /* The four things this service never does, said out loud. */
            'payments_created' => 0, 'statements_approved' => 0,
            'prices_changed' => 0, 'lines_deleted' => 0,
            'ledger_changed' => false, 'money_moved' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'payments_created' => 0, 'statements_approved' => 0,
            'prices_changed' => 0, 'lines_deleted' => 0,
            'ledger_changed' => false, 'money_moved' => false,
        ];
    }
}
