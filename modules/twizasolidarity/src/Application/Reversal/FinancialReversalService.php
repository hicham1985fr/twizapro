<?php
/**
 * TWIZA Solidarity — crediting a cooperative for goods that came back.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT NEVER TOUCHES THE ORIGINAL LINE, AND NEVER REFUNDS ANYBODY.         │
 * │                                                                         │
 * │  The settlement line stays exactly as it was. The statement it sits on  │
 * │  stays exactly as it was — approved, paid, whatever it is. A reversal   │
 * │  is a NEW obligation in the opposite direction, not an edit of an old   │
 * │  one (ADR-178, ADR-179).                                                │
 * │                                                                         │
 * │  There is no gateway here, no bank operation, no card. TWIZA executes   │
 * │  no refund and never has (ADR-161, extended in ADR-182).                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A credit follows a PHYSICAL EVENT: a committed return, or an approved
 * cancellation that never produced a `sale_out`. Never a request, never an
 * authorization, never a customer saying something, and never somebody
 * changing an order's status (ADR-176, ADR-183).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reversal;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Reversal\CaseStatus;
use Twiza\Solidarity\Domain\Reversal\ReturnStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalPolicy;
use Twiza\Solidarity\Domain\Reversal\ReversalStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalType;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SettlementRepository;

final class FinancialReversalService
{
    /** @var ReversalRepository */
    private $repository;

    /** @var SettlementRepository */
    private $settlements;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReversalRepository $repository = null,
        ?SettlementRepository $settlements = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReversalRepository();
        $this->settlements = $settlements ?: new SettlementRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The identity of one credit.
     *
     * Derived from the line, the source event and the quantity — never the
     * clock. A double-clicked button creates one credit.
     */
    public static function derivedKey(int $idLine, int $idMovement, int $idCase, int $quantity): string
    {
        return 'ts_rev_' . $idLine . '_' . substr(
            hash('sha256', $idMovement . '|' . $idCase . '|' . $quantity), 0, 32);
    }

    /**
     * @param array<string, mixed> $reversal
     */
    public static function payloadHash(array $reversal): string
    {
        return hash('sha256', (string) json_encode([
            'code' => (string) $reversal['code'],
            'line' => (int) $reversal['id_ts_settlement_line'],
            'movement' => (int) $reversal['id_ts_stock_movement_return'],
            'case' => (int) $reversal['id_ts_cancellation_case'],
            'type' => (string) $reversal['reversal_type'],
            'quantity' => (int) $reversal['quantity'],
            'unit_price' => SettlementPolicy::normalise($reversal['unit_purchase_price']),
            'amount' => SettlementPolicy::normalise($reversal['amount']),
        ]));
    }

    /**
     * Create a credit against one settlement line.
     *
     * @return array<string, mixed>
     */
    public function create(
        int $idSettlementLine,
        string $type,
        int $quantity,
        int $idCase,
        int $idEmployee,
        string $reasonCode,
        int $idReturnMovement = 0,
        int $idReturn = 0,
        ?string $reasonNote = null
    ): array {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A credit must name the employee who created it.');
        }

        if (!ReversalType::isValid($type)) {
            return self::refuse('invalid_type', 'That reversal type is not declared.');
        }

        if ($quantity <= 0) {
            return self::refuse('invalid_quantity', 'A credit quantity must be positive.');
        }

        if (trim($reasonCode) === '') {
            return self::refuse('reason_required', 'A credit needs a reason code.');
        }

        $now = $this->clock->now();
        $key = self::derivedKey($idSettlementLine, $idReturnMovement, $idCase, $quantity);

        $this->db->execute('START TRANSACTION');

        try {
            /* Replay returns the earlier credit rather than creating a second. */
            $existing = $this->repository->findReversalByOperationKey($key);

            if ($existing !== null) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::accept('already_created', 'That credit already exists.',
                        (int) $existing['id_ts_settlement_reversal']),
                    ['amount' => (string) $existing['amount'],
                     'quantity' => (int) $existing['quantity']]
                );
            }

            /* 1: the source event. */
            $case = $this->repository->findCaseForUpdate($idCase);

            if ($case === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('case_missing', 'No such cancellation case.');
            }

            $hasApprovedCancellation = CaseStatus::isApproved((string) $case['case_status']);
            $hasCommittedReturn = false;

            if ($idReturn > 0) {
                $return = $this->repository->findReturnForUpdate($idReturn);
                $hasCommittedReturn = $return !== null
                    && ReturnStatus::isCommitted((string) $return['return_status']);
            }

            if (ReversalType::requiresReturnMovement($type)) {
                if ($idReturnMovement <= 0) {
                    $this->db->execute('ROLLBACK');

                    return array_merge(
                        self::refuse('return_movement_required',
                            'A ' . $type . ' credit must name the return movement it answers.'),
                        ['reason' => ReversalPolicy::REASON_NO_PHYSICAL_EVENT]
                    );
                }

                $movement = $this->findReturnMovement($idReturnMovement);

                if ($movement === null) {
                    $this->db->execute('ROLLBACK');

                    return array_merge(
                        self::refuse('return_movement_missing',
                            'Movement ' . $idReturnMovement . ' is not a committed return movement.'),
                        ['reason' => ReversalPolicy::REASON_NO_PHYSICAL_EVENT]
                    );
                }

                /* ONE credit per return movement, in the whole system. The same
                   physical return cannot be paid for twice (ADR-180). The
                   database enforces it too, with a unique key. */
                $already = $this->repository->findReversalByReturnMovement($idReturnMovement);

                if ($already !== null) {
                    $this->db->execute('ROLLBACK');

                    return array_merge(
                        self::refuse('movement_already_credited', sprintf(
                            'Return movement %d was already credited by %s.',
                            $idReturnMovement, (string) $already['code']
                        ), (int) $already['id_ts_settlement_reversal']),
                        ['reason' => ReversalPolicy::REASON_ALREADY_CREDITED]
                    );
                }

                if ($quantity > (int) $movement['quantity_delta']) {
                    $this->db->execute('ROLLBACK');

                    return self::refuse('exceeds_movement', sprintf(
                        'Return movement %d brought back %d unit(s); %d cannot be credited.',
                        $idReturnMovement, (int) $movement['quantity_delta'], $quantity
                    ));
                }

                $hasCommittedReturn = true;
            }

            /* 2: the original line, locked, and read ONLY. */
            $line = $this->findLineForUpdate($idSettlementLine);

            if ($line === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('line_missing', 'No such settlement line.');
            }

            $permit = ReversalPolicy::permitFinancialReversal(
                $hasCommittedReturn, $hasApprovedCancellation,
                (string) $line['supply_mode_snapshot']);

            if (!$permit['ok']) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::refuse('reversal_not_permitted', $this->explain($permit['reason'], $line)),
                    ['reason' => $permit['reason']]
                );
            }

            /* 3-4: cumulative prior credit, under the lock. */
            $this->repository->lockReversalsForLine($idSettlementLine);
            $alreadyReversed = $this->repository->reversedQuantityForLine($idSettlementLine);
            $reversible = ReversalPolicy::reversibleQuantity((int) $line['quantity'], $alreadyReversed);

            if ($quantity > $reversible) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::refuse('exceeds_line', sprintf(
                        'Line %d settled %d unit(s), %d are already credited; %d may still be credited.',
                        $idSettlementLine, (int) $line['quantity'], $alreadyReversed, $reversible
                    )),
                    ['reason' => ReversalPolicy::REASON_EXCEEDS_LINE,
                     'line_quantity' => (int) $line['quantity'],
                     'already_reversed' => $alreadyReversed,
                     'reversible' => $reversible]
                );
            }

            /* 5: the amount, from the ORIGINAL LINE PRICE. Not the offer, not
               the batch as it stands today, not anything recomputed. The price
               that was owed is the price that is credited (ADR-179). */
            $unitPrice = SettlementPolicy::normalise($line['unit_purchase_price']);
            $amount = ReversalPolicy::creditAmount($quantity, $unitPrice);

            /* 6: the record. */
            $id = $this->repository->createReversal([
                'code' => $this->repository->nextReversalCode($now),
                'id_ts_settlement_line' => $idSettlementLine,
                'id_ts_stock_movement_return' => $idReturnMovement > 0 ? $idReturnMovement : null,
                'id_ts_customer_return' => $idReturn > 0 ? $idReturn : null,
                'id_ts_cancellation_case' => $idCase,
                'reversal_type' => $type,
                'quantity' => $quantity,
                'unit_purchase_price' => $unitPrice,
                'currency_iso' => (string) $line['currency_iso'],
                'amount' => $amount,
                'reversal_status' => ReversalStatus::PENDING_APPROVAL,
                'policy_version' => ReversalPolicy::VERSION,
                'reason_code' => substr(trim($reasonCode), 0, 48),
                'reason_note' => $reasonNote === null ? null : substr(trim($reasonNote), 0, 255),
                'id_ts_settlement_statement_credit' => null,
                'operation_key' => $key,
                'payload_hash' => null,
                'created_at' => $now,
            ]);

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('reversal_not_written', 'The credit could not be written.');
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('created', 'Credit created, awaiting approval.', $id),
                [
                    'quantity' => $quantity,
                    'unit_purchase_price' => $unitPrice,
                    'amount' => $amount,
                    'currency_iso' => (string) $line['currency_iso'],
                    'remaining_reversible' => $reversible - $quantity,
                    /* The two claims a reader most needs. */
                    'original_line_modified' => false,
                    'original_statement_modified' => false,
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('reversal_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Approve a credit and freeze it.
     *
     * @return array<string, mixed>
     */
    public function approve(int $idReversal, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'An approval must name the employee who made it.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $reversal = $this->repository->findReversalForUpdate($idReversal);

            if ($reversal === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('reversal_missing', 'No such credit.');
            }

            if (ReversalStatus::isApproved((string) $reversal['reversal_status'])) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::accept('already_approved', 'That credit was already approved.', $idReversal),
                    ['payload_hash' => (string) $reversal['payload_hash']]
                );
            }

            /* Recompute the amount and refuse if it disagrees. A stored amount
               that no longer equals quantity x the original price means
               something wrote to this row after it was created. */
            $expected = ReversalPolicy::creditAmount((int) $reversal['quantity'],
                SettlementPolicy::normalise($reversal['unit_purchase_price']));

            if (SettlementPolicy::compare($expected, (string) $reversal['amount']) !== 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('arithmetic_mismatch', sprintf(
                    'The credit holds %s but %d x %s is %s.',
                    (string) $reversal['amount'], (int) $reversal['quantity'],
                    (string) $reversal['unit_purchase_price'], $expected
                ), $idReversal);
            }

            $hash = self::payloadHash($reversal);

            if (!$this->repository->transitionReversal($idReversal,
                (string) $reversal['reversal_status'], ReversalStatus::APPROVED, [
                    'approved_by_employee' => $idEmployee,
                    'approved_at' => $now,
                    'payload_hash' => $hash,
                ])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_approvable',
                    'A ' . (string) $reversal['reversal_status'] . ' credit cannot be approved.', $idReversal);
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('approved', 'Credit approved.', $idReversal),
                ['payload_hash' => $hash, 'amount' => (string) $reversal['amount']]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('approval_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Direct an approved credit at a financial treatment.
     *
     * The credit goes to a NEW statement — the next open period's, or a
     * supplemental one. The original statement is not touched, and a paid one
     * is certainly not reduced: it was paid, and rewriting it would make the
     * payment record disagree with the figure it paid (ADR-178).
     *
     * @return array<string, mixed>
     */
    public function directToStatement(int $idReversal, int $idStatement, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'Directing a credit must name the employee.');
        }

        $this->db->execute('START TRANSACTION');

        try {
            $reversal = $this->repository->findReversalForUpdate($idReversal);

            if ($reversal === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('reversal_missing', 'No such credit.');
            }

            if (!ReversalStatus::isApproved((string) $reversal['reversal_status'])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_approved',
                    'Only an approved credit can be directed to a statement.', $idReversal);
            }

            $target = $this->settlements->findStatement($idStatement);

            if ($target === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('statement_missing', 'No such statement.', $idReversal);
            }

            $original = $this->findLine((int) $reversal['id_ts_settlement_line']);

            if ($original !== null
                && (int) $target['id_ts_settlement_statement'] === (int) $original['id_ts_settlement_statement']) {
                $this->db->execute('ROLLBACK');

                /* Directing the credit at the statement it came from would be
                   editing that statement by another name. */
                return self::refuse('same_statement',
                    'A credit cannot be settled on the statement it reverses. '
                    . 'Use the next open period or a supplemental statement.', $idReversal);
            }

            if (!$this->repository->transitionReversal($idReversal, ReversalStatus::APPROVED,
                ReversalStatus::SETTLED, ['id_ts_settlement_statement_credit' => $idStatement])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_directable', 'The credit could not be directed.', $idReversal);
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('directed', 'Credit directed to statement ' . (string) $target['code'] . '.',
                    $idReversal),
                ['id_ts_settlement_statement_credit' => $idStatement,
                 'original_statement_modified' => false]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('direction_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * A committed return movement, or null.
     *
     * @return array<string, mixed>|null
     */
    private function findReturnMovement(int $idMovement): ?array
    {
        $types = implode(',', array_map(static function (string $t): string {
            return '"' . pSQL($t) . '"';
        }, \Twiza\Solidarity\Domain\Stock\MovementType::returnTypes()));

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_stock_movement`
             WHERE `id_ts_stock_movement` = ' . (int) $idMovement . '
               AND `movement_type` IN (' . $types . ')'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /** @return array<string, mixed>|null */
    private function findLine(int $idLine): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_settlement_line`
             WHERE `id_ts_settlement_line` = ' . (int) $idLine
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The original line, locked for reading.
     *
     * `FOR UPDATE` here holds the row still while the credit is decided. It
     * does NOT mean the row is about to be written — nothing in this file
     * updates a settlement line.
     *
     * @return array<string, mixed>|null
     */
    private function findLineForUpdate(int $idLine): ?array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'ts_settlement_line`
             WHERE `id_ts_settlement_line` = ' . (int) $idLine . ' FOR UPDATE'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * @param array<string, mixed> $line
     */
    private function explain(string $reason, array $line): string
    {
        if ($reason === ReversalPolicy::REASON_SUPPLY_MODE_EXTERNAL) {
            return 'That line settled ' . (string) $line['supply_mode_snapshot']
                . ' stock, which is settled outside TWIZA. This module does not invent a supplier recovery.';
        }

        return 'A credit needs a committed return or an approved cancellation behind it. '
            . 'A request, an authorization or an order status is not a physical event.';
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_settlement_reversal' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            /* The claims that matter most in this file. */
            'money_moved' => false, 'refund_executed' => false,
            'bank_operation_executed' => false,
            'ledger_changed' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_settlement_reversal' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            'money_moved' => false, 'refund_executed' => false,
            'bank_operation_executed' => false,
            'ledger_changed' => false,
        ];
    }
}
