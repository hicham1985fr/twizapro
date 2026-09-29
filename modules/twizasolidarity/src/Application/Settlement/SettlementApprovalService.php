<?php
/**
 * TWIZA Solidarity — corrections, and the moment a figure becomes an agreement.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  APPROVAL FREEZES THE STATEMENT.                                        │
 * │                                                                         │
 * │  After it: no line added, no adjustment recorded, no total recalculated.│
 * │  A statement is what a person agreed a cooperative is owed, and a figure│
 * │  that could still move afterwards is not an agreement (ADR-160).        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A LINE IS NEVER EDITED. A line says what a movement was worth, and that does
 * not change because somebody disagreed about it. A disagreement is a separate
 * fact — an adjustment, with a type, a reason and a name on it (ADR-159).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Settlement;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Settlement\AdjustmentType;
use Twiza\Solidarity\Domain\Settlement\PeriodStatus;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;
use Twiza\Solidarity\Infrastructure\Persistence\SettlementRepository;

final class SettlementApprovalService
{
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

    /**
     * Record a correction against a statement.
     *
     * @return array<string, mixed>
     */
    public function addAdjustment(
        int $idStatement,
        string $type,
        string $amount,
        string $reasonCode,
        int $idEmployee,
        ?string $note = null
    ): array {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'An adjustment must name the employee who made it.');
        }

        if (!AdjustmentType::isValid($type)) {
            return self::refuse('invalid_type', 'That adjustment type is not declared.');
        }

        if (trim($reasonCode) === '') {
            /* A correction with no reason is a number somebody will have to
               explain later and cannot. */
            return self::refuse('reason_required', 'An adjustment needs a reason.');
        }

        $normalised = SettlementPolicy::normalise($amount);

        /* POSITIVE always. The type carries the sign, so a negative credit
           cannot quietly become a debit. */
        if (SettlementPolicy::compare($normalised, '0') <= 0) {
            return self::refuse('invalid_amount',
                'An adjustment amount must be positive; the type decides the sign.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $statement = $this->repository->findStatementForUpdate($idStatement);

            if ($statement === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('statement_missing', 'No such statement.');
            }

            $status = (string) $statement['statement_status'];

            if (!StatementStatus::isMutable($status)) {
                $this->db->execute('ROLLBACK');

                /* THE POINT OF APPROVAL. */
                return self::refuse('statement_frozen',
                    'A ' . $status . ' statement cannot be adjusted; it was agreed as it stands.',
                    $idStatement);
            }

            if ((string) $statement['currency_iso'] !== SettlementPolicy::CURRENCY) {
                $this->db->execute('ROLLBACK');

                return self::refuse('currency_unsupported', 'Only MAD is settled in this version.', $idStatement);
            }

            $id = $this->repository->createAdjustment([
                'id_ts_settlement_statement' => $idStatement,
                'adjustment_type' => $type,
                'amount' => $normalised,
                'currency_iso' => SettlementPolicy::CURRENCY,
                'reason_code' => substr(trim($reasonCode), 0, 45),
                'reason_note' => $note === null ? null : substr(trim($note), 0, 250),
                'created_by_employee' => $idEmployee,
                'created_at' => $now,
            ]);

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('adjustment_not_written', 'The adjustment could not be written.', $idStatement);
            }

            $this->repository->recomputeStatementTotals($idStatement);
            $this->db->execute('COMMIT');

            $fresh = $this->repository->findStatement($idStatement);

            return array_merge(
                self::accept('adjusted', 'Adjustment recorded.', $idStatement),
                [
                    'id_ts_settlement_adjustment' => $id,
                    'signed_amount' => AdjustmentType::signedAmount($type, $normalised),
                    'gross_amount' => (string) $fresh['gross_amount'],
                    'adjustment_amount' => (string) $fresh['adjustment_amount'],
                    'net_amount' => (string) $fresh['net_amount'],
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('adjustment_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160), $idStatement);
        }
    }

    /** Send a calculated statement for review. */
    public function submitForReview(int $idStatement, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A review must name the employee who asked for it.');
        }

        $now = $this->clock->now();
        $statement = $this->repository->findStatement($idStatement);

        if ($statement === null) {
            return self::refuse('statement_missing', 'No such statement.');
        }

        return $this->repository->transitionStatement($idStatement,
            (string) $statement['statement_status'], StatementStatus::UNDER_REVIEW,
            ['reviewed_by_employee' => $idEmployee, 'reviewed_at' => $now, 'updated_at' => $now])
            ? self::accept('under_review', 'Sent for review.', $idStatement)
            : self::refuse('not_reviewable',
                'A ' . (string) $statement['statement_status'] . ' statement cannot go for review.', $idStatement);
    }

    /**
     * Approve a statement, and freeze it.
     *
     * @return array<string, mixed>
     */
    public function approve(int $idStatement, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            /* Approving a statement is agreeing that TWIZA owes a cooperative
               a specific sum. Nothing unattended may do that. */
            return self::refuse('employee_required', 'An approval must name the employee who made it.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $statement = $this->repository->findStatementForUpdate($idStatement);

            if ($statement === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('statement_missing', 'No such statement.');
            }

            $status = (string) $statement['statement_status'];

            if (StatementStatus::isApproved($status)) {
                $this->db->execute('ROLLBACK');

                return self::accept('already_approved', 'That statement is already approved.', $idStatement);
            }

            if (!StatementStatus::canTransition($status, StatementStatus::APPROVED)) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_approvable',
                    'A ' . $status . ' statement cannot be approved.', $idStatement);
            }

            /* Lock what the totals are made of, then recompute from it. A
               statement approved against stale totals would freeze a figure
               nobody had checked. */
            $lines = $this->repository->linesFor($idStatement, true);
            $adjustments = $this->repository->adjustmentsFor($idStatement, true);

            /* ADR-292 put commission on statements, and a référenceur, an
               exposant or an exploitant is paid ONLY in commission: its
               statement never has a purchase line. « No lines » was right
               before 1.50.0 and wrong after it — the statement that pays a
               bonus could never be approved. Nothing to approve now means
               no goods AND no commission. */
            $commissionRows = (new \Twiza\Solidarity\Infrastructure\Persistence\CommissionAccrualRepository($this->db))
                ->forStatement($idStatement, true);

            if ($lines === [] && $commissionRows === []) {
                $this->db->execute('ROLLBACK');

                return self::refuse('no_lines',
                    'A statement with no goods and no commission has nothing to approve.', $idStatement);
            }

            $this->repository->recomputeStatementTotals($idStatement);
            $fresh = $this->repository->findStatement($idStatement);

            if ((string) $fresh['currency_iso'] !== SettlementPolicy::CURRENCY) {
                $this->db->execute('ROLLBACK');

                return self::refuse('currency_unsupported', 'Only MAD is settled in this version.', $idStatement);
            }

            /* Verify the arithmetic independently, in bcmath, against what SQL
               just wrote. Two computations from the same rows by different
               means — if they disagree, something is wrong with one of them
               and approving would freeze the wrong number. */
            $gross = '0.000000';

            foreach ($lines as $line) {
                $expected = SettlementPolicy::lineAmount(
                    (int) $line['quantity'], (string) $line['unit_purchase_price']);

                if (SettlementPolicy::compare($expected, (string) $line['line_amount']) !== 0) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('line_arithmetic_mismatch', sprintf(
                        'Line %d stores %s but %d x %s is %s.',
                        (int) $line['id_ts_settlement_line'], (string) $line['line_amount'],
                        (int) $line['quantity'], (string) $line['unit_purchase_price'], $expected
                    ), $idStatement);
                }

                $gross = SettlementPolicy::add($gross, (string) $line['line_amount']);
            }

            if (SettlementPolicy::compare($gross, (string) $fresh['gross_amount']) !== 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('gross_mismatch', sprintf(
                    'The lines sum to %s but the statement holds %s.',
                    $gross, (string) $fresh['gross_amount']
                ), $idStatement);
            }

            $adjustmentTotal = '0.000000';

            foreach ($adjustments as $adjustment) {
                $adjustmentTotal = SettlementPolicy::add($adjustmentTotal,
                    AdjustmentType::signedAmount((string) $adjustment['adjustment_type'],
                        (string) $adjustment['amount']));
            }

            if (SettlementPolicy::compare($adjustmentTotal, (string) $fresh['adjustment_amount']) !== 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('adjustment_mismatch', sprintf(
                    'The adjustments sum to %s but the statement holds %s.',
                    $adjustmentTotal, (string) $fresh['adjustment_amount']
                ), $idStatement);
            }

            /* The commission, verified the same way: summed here, in the
               policy's arithmetic, against what SQL wrote. */
            $commissionTotal = '0.000000';

            foreach ($commissionRows as $row) {
                $commissionTotal = SettlementPolicy::add($commissionTotal, (string) $row['amount']);
            }

            if (SettlementPolicy::compare($commissionTotal, (string) $fresh['commission_amount']) !== 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('commission_mismatch', sprintf(
                    'The commission lines sum to %s but the statement holds %s.',
                    $commissionTotal, (string) $fresh['commission_amount']
                ), $idStatement);
            }

            /* And the net: goods + adjustments + commission, by the policy,
               against the net SQL wrote. */
            $net = SettlementPolicy::add(SettlementPolicy::net($gross, $adjustmentTotal), $commissionTotal);

            if (SettlementPolicy::compare($net, (string) $fresh['net_amount']) !== 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('net_mismatch', sprintf(
                    'The statement should net %s but holds %s.', $net, (string) $fresh['net_amount']
                ), $idStatement);
            }

            $hash = self::payloadHash($fresh, $lines, $adjustments);

            if (!$this->repository->transitionStatement($idStatement, $status, StatementStatus::APPROVED, [
                'approved_by_employee' => $idEmployee,
                'approved_at' => $now,
                'payload_hash' => $hash,
                'updated_at' => $now,
            ])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_approvable', 'The statement could not be approved.', $idStatement);
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('approved', 'Approved.', $idStatement),
                [
                    'gross_amount' => $gross,
                    'adjustment_amount' => $adjustmentTotal,
                    'commission_amount' => $commissionTotal,
                    'net_amount' => $net,
                    'payload_hash' => $hash,
                    'lines' => count($lines),
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('approval_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160), $idStatement);
        }
    }

    /** Record that a cooperative disagrees. Nothing is recalculated. */
    public function markDisputed(int $idStatement, int $idEmployee, string $reason): array
    {
        if ($idEmployee <= 0 || trim($reason) === '') {
            return self::refuse('reason_required', 'A dispute needs an employee and a reason.');
        }

        $statement = $this->repository->findStatement($idStatement);

        if ($statement === null) {
            return self::refuse('statement_missing', 'No such statement.');
        }

        return $this->repository->transitionStatement($idStatement,
            (string) $statement['statement_status'], StatementStatus::DISPUTED,
            ['updated_at' => $this->clock->now()])
            ? self::accept('disputed', 'Recorded as disputed.', $idStatement)
            : self::refuse('not_disputable',
                'A ' . (string) $statement['statement_status'] . ' statement cannot be disputed.', $idStatement);
    }

    /**
     * The fingerprint frozen at approval.
     *
     * Covers the totals AND every line and adjustment id with its amount, so a
     * row edited afterwards changes the hash and a diagnostic notices.
     *
     * @param array<string, mixed> $statement
     * @param array<int, array<string, mixed>> $lines
     * @param array<int, array<string, mixed>> $adjustments
     */
    public static function payloadHash(array $statement, array $lines, array $adjustments): string
    {
        return hash('sha256', json_encode([
            'statement' => (int) $statement['id_ts_settlement_statement'],
            'period' => (int) $statement['id_ts_settlement_period'],
            'cooperative' => (int) $statement['id_ts_cooperative_snapshot'],
            'currency' => (string) $statement['currency_iso'],
            'gross' => SettlementPolicy::normalise($statement['gross_amount']),
            'adjustments' => SettlementPolicy::normalise($statement['adjustment_amount']),
            'net' => SettlementPolicy::normalise($statement['net_amount']),
            'lines' => array_map(static function (array $l): array {
                return [
                    (int) $l['id_ts_settlement_line'],
                    (int) $l['id_ts_stock_movement'],
                    (int) $l['quantity'],
                    SettlementPolicy::normalise($l['unit_purchase_price']),
                    SettlementPolicy::normalise($l['line_amount']),
                ];
            }, $lines),
            'adjustment_rows' => array_map(static function (array $a): array {
                return [
                    (int) $a['id_ts_settlement_adjustment'],
                    (string) $a['adjustment_type'],
                    SettlementPolicy::normalise($a['amount']),
                ];
            }, $adjustments),
        ]));
    }

    /**
     * Approve a whole period.
     *
     * Refused while any statement in it is still unapproved. Approving the
     * period is the act that says "these are the figures for this month"; if
     * one cooperative's statement is still under review, that sentence is not
     * yet true, and approving anyway would close a window over a number
     * nobody had agreed (ADR-170).
     *
     * It approves NO statement itself. Each is approved individually, by the
     * employee who checked it.
     *
     * @return array<string, mixed>
     */
    public function approvePeriod(int $idPeriod, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'An approval must name the employee who made it.');
        }

        $period = $this->repository->findPeriod($idPeriod);

        if ($period === null) {
            return self::refuse('period_missing', 'No such period.');
        }

        $pending = [];

        foreach ($this->repository->searchStatements(['id_ts_settlement_period' => $idPeriod], 500) as $s) {
            if (!StatementStatus::isApproved((string) $s['statement_status'])) {
                $pending[] = (string) $s['code'] . ' (' . (string) $s['statement_status'] . ')';
            }
        }

        if ($pending !== []) {
            return self::refuse('statements_pending',
                'These statements are not approved yet: ' . implode(', ', $pending) . '.', $idPeriod);
        }

        $now = $this->clock->now();

        return $this->repository->transitionPeriod($idPeriod, (string) $period['period_status'],
            PeriodStatus::APPROVED, ['closed_by_employee' => $idEmployee, 'closed_at' => $now,
                'updated_at' => $now])
            ? array_merge(self::accept('period_approved', 'Period approved.', 0),
                ['id_ts_settlement_period' => $idPeriod])
            : self::refuse('not_transitionable',
                'A ' . (string) $period['period_status'] . ' period cannot be approved.', $idPeriod);
    }

    /**
     * Lock an approved period.
     *
     * Locking adds nothing to the arithmetic — the statements were already
     * immutable at approval. It records that the month is done being looked
     * at, and it is the state a late movement reports against.
     *
     * @return array<string, mixed>
     */
    public function lockPeriod(int $idPeriod, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'Locking must name the employee who did it.');
        }

        $period = $this->repository->findPeriod($idPeriod);

        if ($period === null) {
            return self::refuse('period_missing', 'No such period.');
        }

        $now = $this->clock->now();

        return $this->repository->transitionPeriod($idPeriod, (string) $period['period_status'],
            PeriodStatus::LOCKED, ['updated_at' => $now])
            ? array_merge(self::accept('period_locked', 'Period locked.', 0),
                ['id_ts_settlement_period' => $idPeriod])
            : self::refuse('not_transitionable',
                'A ' . (string) $period['period_status'] . ' period cannot be locked.', $idPeriod);
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_settlement_statement' => $id,
            'ledger_changed' => false, 'money_moved' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_settlement_statement' => $id,
            'ledger_changed' => false, 'money_moved' => false,
        ];
    }
}
