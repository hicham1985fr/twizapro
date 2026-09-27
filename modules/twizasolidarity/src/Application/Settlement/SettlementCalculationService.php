<?php
/**
 * TWIZA Solidarity — working out what each cooperative is owed.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT READS THE LEDGER. IT NEVER WRITES IT.                               │
 * │                                                                         │
 * │  No movement, no batch, no `stock_available`, no product, no order.     │
 * │  Calculating a statement is arithmetic about stock that already moved;  │
 * │  if it could move stock, a shop's ledger would change every time        │
 * │  somebody opened the accounts (ADR-164).                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IDEMPOTENT BY CONSTRUCTION. The eligible-movement query excludes anything
 * already on a line, and the line table has a unique index on the movement. So
 * re-running a period adds nothing and pays nobody twice — the second run
 * simply finds no work (ADR-157).
 *
 * ATOMIC. One transaction for the whole period. A calculation that failed on
 * the ninth cooperative would otherwise leave eight statements looking
 * finished and one missing entirely.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Settlement;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Settlement\PeriodStatus;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Domain\Settlement\StatementStatus;
use Twiza\Solidarity\Infrastructure\Persistence\SettlementRepository;

final class SettlementCalculationService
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
     * Open a settlement period.
     *
     * @return array<string, mixed>
     */
    public function openPeriod(string $start, string $end, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A period must name the employee who opened it.');
        }

        if (strtotime($start) === false || strtotime($end) === false) {
            return self::refuse('invalid_dates', 'Those dates cannot be read.');
        }

        if (strtotime($start) >= strtotime($end)) {
            /* An empty or inverted window would settle nothing, or everything,
               depending on which comparison ran first. */
            return self::refuse('invalid_dates', 'The period start must be before its end.');
        }

        $overlapping = $this->repository->overlappingPeriods($start, $end);

        if ($overlapping !== []) {
            /* Two live periods claiming the same movements: whichever
               calculated second would find them settled, so one cooperative
               would be paid and the other period would look empty. */
            return self::refuse('period_overlap',
                'That window overlaps period ' . (string) $overlapping[0]['code'] . '.');
        }

        $now = $this->clock->now();

        $id = $this->repository->createPeriod([
            'code' => $this->repository->nextPeriodCode($now),
            'period_start' => $start,
            'period_end' => $end,
            'period_status' => PeriodStatus::OPEN,
            'policy_version' => SettlementPolicy::VERSION,
            'opened_by_employee' => $idEmployee,
            'opened_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id > 0
            ? self::accept('period_opened', 'Period opened.', $id)
            : self::refuse('period_not_written', 'The period could not be written.');
    }

    /**
     * Calculate every statement for one period.
     *
     * @return array<string, mixed>
     */
    public function calculate(int $idPeriod, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A calculation must name the employee who ran it.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $period = $this->repository->findPeriodForUpdate($idPeriod);

            if ($period === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('period_missing', 'No such period.');
            }

            $status = (string) $period['period_status'];

            if (!PeriodStatus::acceptsCalculation($status)) {
                $this->db->execute('ROLLBACK');

                /* A locked period has been paid against. Recalculating it
                   would move a figure under a payment already made (ADR-160). */
                return self::refuse('period_not_calculable',
                    'A ' . $status . ' period cannot be calculated.', $idPeriod);
            }

            $movements = $this->repository->eligibleMovements(
                (string) $period['period_start'], (string) $period['period_end']);

            $created = ['statements' => 0, 'lines' => 0];
            $excluded = [];
            $touched = [];

            foreach ($movements as $movement) {
                $verdict = SettlementPolicy::classify($movement, $movement);

                if (!$verdict['eligible']) {
                    /* Reported, never silently dropped. A purchased-mode sale
                       is a real event that simply settles under a policy
                       nobody has written yet (ADR-158). */
                    $reason = (string) $verdict['reason'];
                    $excluded[$reason] = ($excluded[$reason] ?? 0)
                        + SettlementPolicy::quantityOf($movement);
                    continue;
                }

                $idCooperative = (int) $movement['id_ts_cooperative_snapshot'];
                $currency = (string) $movement['currency_iso_snapshot'];

                $statement = $this->repository->findStatementForScope($idPeriod, $idCooperative, $currency);

                if ($statement === null) {
                    $idStatement = $this->repository->createStatement([
                        'code' => $this->repository->nextStatementCode($now),
                        'id_ts_settlement_period' => $idPeriod,
                        'id_ts_cooperative_snapshot' => $idCooperative,
                        'statement_status' => StatementStatus::CALCULATED,
                        'currency_iso' => $currency,
                        'policy_version' => SettlementPolicy::VERSION,
                        'calculated_at' => $now,
                        /* NULL until approval: an unapproved statement has no
                           fingerprint, and a placeholder would look like one. */
                        'payload_hash' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    if ($idStatement <= 0) {
                        $this->db->execute('ROLLBACK');

                        return self::refuse('statement_not_written',
                            'A statement could not be written; nothing was calculated.', $idPeriod);
                    }

                    ++$created['statements'];
                } else {
                    $idStatement = (int) $statement['id_ts_settlement_statement'];

                    /* AN APPROVED STATEMENT NEVER GROWS. A late movement waits
                       for the next period rather than being appended behind an
                       agreement somebody already signed (ADR-160). */
                    if (!StatementStatus::isMutable((string) $statement['statement_status'])) {
                        $excluded['late_movement_in_approved_statement'] =
                            ($excluded['late_movement_in_approved_statement'] ?? 0)
                            + SettlementPolicy::quantityOf($movement);
                        continue;
                    }
                }

                $quantity = SettlementPolicy::quantityOf($movement);
                $unitPrice = SettlementPolicy::normalise($movement['purchase_price_snapshot']);

                $idLine = $this->repository->createLine([
                    'id_ts_settlement_statement' => $idStatement,
                    'id_ts_stock_movement' => (int) $movement['id_ts_stock_movement'],
                    'id_ts_stock_batch' => (int) $movement['id_ts_stock_batch'],
                    'id_ts_fulfillment_allocation' => $movement['reference_line_id'] === null
                        ? null : (int) $movement['reference_line_id'],
                    'id_ts_order_fulfillment' => $movement['reference_id'] === null
                        ? null : (int) $movement['reference_id'],
                    'id_order' => $movement['id_order'] === null ? null : (int) $movement['id_order'],
                    'id_order_detail' => $movement['id_order_detail'] === null
                        ? null : (int) $movement['id_order_detail'],
                    'id_ts_cooperative_snapshot' => $idCooperative,
                    'id_product_snapshot' => (int) $movement['id_product_snapshot'],
                    'id_product_attribute_snapshot' => (int) $movement['id_product_attribute_snapshot'],
                    'quantity' => $quantity,
                    'unit_purchase_price' => $unitPrice,
                    'currency_iso' => $currency,
                    'line_amount' => SettlementPolicy::lineAmount($quantity, $unitPrice),
                    'supply_mode_snapshot' => (string) $movement['supply_mode_snapshot'],
                    'eligibility_reason' => (string) $verdict['reason'],
                    'policy_version' => SettlementPolicy::VERSION,
                    'occurred_at' => (string) $movement['occurred_at'],
                    'created_at' => $now,
                ]);

                if ($idLine <= 0) {
                    $this->db->execute('ROLLBACK');

                    /* The unique index on the movement is what would refuse a
                       duplicate here, and refusing the WHOLE calculation is
                       correct: a partial statement reads as complete. */
                    return self::refuse('line_not_written',
                        'A settlement line could not be written; nothing was calculated.', $idPeriod);
                }

                ++$created['lines'];
                $touched[$idStatement] = true;
            }

            /* ADR-292 — the commission entitlements that occurred in this
               period ride on the partner's statement for it, as their own
               category. Attached once (the repository refuses a row already
               carried); an approved statement never grows, so a late one waits
               for the next period like a late movement. */
            $accruals = new \Twiza\Solidarity\Infrastructure\Persistence\CommissionAccrualRepository($this->db);
            $commissions = 0;

            foreach ($accruals->unattachedIn((string) $period['period_start'], (string) $period['period_end']) as $accrual) {
                $idCooperative = (int) $accrual['id_ts_cooperative_snapshot'];
                $currency = (string) $accrual['currency_iso'];
                $statement = $this->repository->findStatementForScope($idPeriod, $idCooperative, $currency);

                if ($statement === null) {
                    $idStatement = $this->repository->createStatement([
                        'code' => $this->repository->nextStatementCode($now),
                        'id_ts_settlement_period' => $idPeriod,
                        'id_ts_cooperative_snapshot' => $idCooperative,
                        'statement_status' => StatementStatus::CALCULATED,
                        'currency_iso' => $currency,
                        'policy_version' => SettlementPolicy::VERSION,
                        'calculated_at' => $now,
                        'payload_hash' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    if ($idStatement <= 0) {
                        $this->db->execute('ROLLBACK');

                        return self::refuse('statement_not_written',
                            'A statement could not be written; nothing was calculated.', $idPeriod);
                    }

                    ++$created['statements'];
                } else {
                    $idStatement = (int) $statement['id_ts_settlement_statement'];

                    if (!StatementStatus::isMutable((string) $statement['statement_status'])) {
                        $excluded['late_commission_in_approved_statement'] =
                            ($excluded['late_commission_in_approved_statement'] ?? 0) + 1;
                        continue;
                    }
                }

                if ($accruals->attach((int) $accrual['id_ts_commission_accrual'], $idStatement)) {
                    ++$commissions;
                    $touched[$idStatement] = true;
                }
            }

            $created['commissions'] = $commissions;

            foreach (array_keys($touched) as $idStatement) {
                $this->repository->recomputeStatementTotals((int) $idStatement);
            }

            if ($status === PeriodStatus::OPEN) {
                $this->repository->transitionPeriod($idPeriod, PeriodStatus::OPEN,
                    PeriodStatus::CALCULATING, ['updated_at' => $now]);
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('calculated', 'Calculated ' . $created['lines'] . ' line(s).', $idPeriod),
                [
                    'statements_created' => $created['statements'],
                    'lines_created' => $created['lines'],
                    'commissions_attached' => $created['commissions'] ?? 0,
                    'movements_examined' => count($movements),
                    /* Every excluded quantity, by reason. Nothing vanishes. */
                    'excluded' => $excluded,
                    'policy_version' => SettlementPolicy::VERSION,
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('calculation_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160), $idPeriod);
        }
    }

    /** Move a calculated period on for review. */
    public function markReadyForReview(int $idPeriod): array
    {
        $now = $this->clock->now();
        $period = $this->repository->findPeriod($idPeriod);

        if ($period === null) {
            return self::refuse('period_missing', 'No such period.');
        }

        return $this->repository->transitionPeriod($idPeriod, (string) $period['period_status'],
            PeriodStatus::READY_FOR_REVIEW, ['updated_at' => $now])
            ? self::accept('ready_for_review', 'Ready for review.', $idPeriod)
            : self::refuse('not_transitionable',
                'A ' . (string) $period['period_status'] . ' period cannot go for review.', $idPeriod);
    }

    /**
     * Cancel a period that holds nothing.
     *
     * A period with statements behind it is a financial record; cancelling it
     * would orphan them.
     */
    public function cancelEmptyPeriod(int $idPeriod, int $idEmployee, string $reason): array
    {
        if ($idEmployee <= 0 || trim($reason) === '') {
            return self::refuse('reason_required', 'A cancellation needs an employee and a reason.');
        }

        $period = $this->repository->findPeriod($idPeriod);

        if ($period === null) {
            return self::refuse('period_missing', 'No such period.');
        }

        $statements = $this->repository->searchStatements(['id_ts_settlement_period' => $idPeriod], 1);

        if ($statements !== []) {
            return self::refuse('period_not_empty',
                'That period has statements; cancelling it would orphan a financial record.', $idPeriod);
        }

        if (!PeriodStatus::cancellableWhenEmpty((string) $period['period_status'])) {
            return self::refuse('not_cancellable',
                'A ' . (string) $period['period_status'] . ' period cannot be cancelled.', $idPeriod);
        }

        $now = $this->clock->now();

        return $this->repository->transitionPeriod($idPeriod, (string) $period['period_status'],
            PeriodStatus::CANCELLED, ['closed_by_employee' => $idEmployee, 'closed_at' => $now,
                'updated_at' => $now])
            ? self::accept('cancelled', 'Cancelled.', $idPeriod)
            : self::refuse('not_cancellable', 'The period could not be cancelled.', $idPeriod);
    }

    /**
     * Create a period without opening it.
     *
     * A draft claims a window but does not yet accept a calculation. It exists
     * so an operator can propose next month's boundaries, have somebody else
     * look at them, and only then let the window start collecting money
     * (ADR-169). The overlap check runs on the DRAFT, not just on the open,
     * because a draft that overlaps is a mistake worth catching while it is
     * still cheap to move.
     *
     * @return array<string, mixed>
     */
    public function draftPeriod(string $start, string $end, int $idEmployee): array
    {
        $refusal = $this->validateWindow($start, $end, $idEmployee);

        if ($refusal !== null) {
            return $refusal;
        }

        $now = $this->clock->now();

        $id = $this->repository->createPeriod([
            'code' => $this->repository->nextPeriodCode($now),
            'period_start' => $start,
            'period_end' => $end,
            'period_status' => PeriodStatus::DRAFT,
            'policy_version' => SettlementPolicy::VERSION,
            'opened_by_employee' => $idEmployee,
            /* NOT NULL, and no schema change is being manufactured for a
               draft. It records when the window was PROPOSED, and `openDraft`
               overwrites it with when it was actually opened; until then the
               screen shows nothing in the opened column, because a draft has
               not been opened (ADR-169). */
            'opened_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id > 0
            ? self::accept('period_drafted', 'Period drafted. It does not collect anything until it is opened.', $id)
            : self::refuse('period_not_written', 'The period could not be written.');
    }

    /**
     * Open a drafted period so calculation may run against it.
     *
     * @return array<string, mixed>
     */
    public function openDraft(int $idPeriod, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'Opening a period must name the employee who did it.');
        }

        $period = $this->repository->findPeriod($idPeriod);

        if ($period === null) {
            return self::refuse('period_missing', 'No such period.');
        }

        /* Re-checked at OPENING, not only at drafting. A period drafted last
           week may overlap one opened since, and the window only starts
           claiming movements now. */
        $overlapping = $this->repository->overlappingPeriods(
            (string) $period['period_start'], (string) $period['period_end'], $idPeriod);

        if ($overlapping !== []) {
            return self::refuse('period_overlap',
                'That window overlaps period ' . (string) $overlapping[0]['code'] . '.', $idPeriod);
        }

        $now = $this->clock->now();

        return $this->repository->transitionPeriod($idPeriod, (string) $period['period_status'],
            PeriodStatus::OPEN, ['opened_by_employee' => $idEmployee, 'opened_at' => $now,
                'updated_at' => $now])
            ? self::accept('period_opened', 'Period opened.', $idPeriod)
            : self::refuse('not_transitionable',
                'A ' . (string) $period['period_status'] . ' period cannot be opened.', $idPeriod);
    }

    /**
     * The rules a window must satisfy, in one place.
     *
     * @return array<string, mixed>|null refusal, or null when the window is sound
     */
    private function validateWindow(string $start, string $end, int $idEmployee, int $excludeId = 0): ?array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A period must name the employee who opened it.');
        }

        if (strtotime($start) === false || strtotime($end) === false) {
            return self::refuse('invalid_dates', 'Those dates cannot be read.');
        }

        if (strtotime($start) >= strtotime($end)) {
            return self::refuse('invalid_dates', 'The period start must be before its end.');
        }

        $overlapping = $this->repository->overlappingPeriods($start, $end, $excludeId);

        if ($overlapping !== []) {
            return self::refuse('period_overlap',
                'That window overlaps period ' . (string) $overlapping[0]['code'] . '.');
        }

        return null;
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_settlement_period' => $id,
            /* Said out loud, because it is what the whole phase turns on. */
            'ledger_changed' => false, 'movement_created' => false,
            'money_moved' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_settlement_period' => $id,
            'ledger_changed' => false, 'movement_created' => false,
            'money_moved' => false,
        ];
    }
}
