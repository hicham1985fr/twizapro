<?php
/**
 * TWIZA Solidarity — opening, reviewing and approving a cancellation.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A CASE IS A DECISION RECORD, NOT AN ACTION.                            │
 * │                                                                         │
 * │  Opening one moves no stock and no money. Approving one moves no stock  │
 * │  and no money either — it records that somebody agreed the reversal     │
 * │  should happen, and unlocks the execution that will. Every physical or  │
 * │  financial effect is a separate, explicit step (ADR-172).               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * No customer name, email, phone or address is copied into this table. The
 * order is referenced by id, and the customer's details stay where PrestaShop
 * keeps them (ADR-181).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reversal;

use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Reversal\CancellationType;
use Twiza\Solidarity\Domain\Reversal\CaseStatus;
use Twiza\Solidarity\Domain\Reversal\ReversalPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\ReversalRepository;

final class CancellationCaseService
{
    /** @var ReversalRepository */
    private $repository;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReversalRepository $repository = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReversalRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * The identity of one cancellation case.
     *
     * Derived from the order, the type and the scope — NOT from the clock. A
     * double-clicked button opens one case; a genuinely second cancellation of
     * the same kind on the same scope needs the first one to be finished, and
     * `activeCasesForOrder` is what enforces that.
     */
    public static function derivedKey(int $idOrder, string $type, int $idFulfillment, int $idReservation): string
    {
        return 'ts_can_' . $idOrder . '_' . substr(
            hash('sha256', $type . '|' . $idFulfillment . '|' . $idReservation), 0, 32);
    }

    /**
     * The fingerprint of what was agreed.
     *
     * Frozen at approval and never rewritten. If it stops matching, the case
     * changed after somebody agreed to it, and that is reported rather than
     * repaired (ADR-172).
     *
     * @param array<string, mixed> $case
     */
    public static function payloadHash(array $case): string
    {
        return hash('sha256', (string) json_encode([
            'code' => (string) $case['code'],
            'order' => (int) $case['id_order'],
            'context' => (int) $case['id_ts_order_context'],
            'reservation' => (int) $case['id_ts_stock_reservation'],
            'fulfillment' => (int) $case['id_ts_order_fulfillment'],
            'type' => (string) $case['cancellation_type'],
            'reason' => (string) $case['reason_code'],
        ]));
    }

    /**
     * Open a case.
     *
     * @param array<string, mixed> $scope
     *
     * @return array<string, mixed>
     */
    public function open(
        int $idOrder,
        string $type,
        string $reasonCode,
        int $idEmployee,
        array $scope = [],
        ?string $reasonNote = null,
        string $requestedByActorType = 'employee'
    ): array {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A cancellation case must name the employee who opened it.');
        }

        if (!CancellationType::isValid($type)) {
            return self::refuse('invalid_type', 'That cancellation type is not declared.');
        }

        if (trim($reasonCode) === '') {
            return self::refuse('reason_required', 'A cancellation needs a reason code.');
        }

        if ($idOrder <= 0) {
            return self::refuse('order_required', 'A cancellation case must name an order.');
        }

        $idContext = (int) ($scope['id_ts_order_context'] ?? 0);
        $idReservation = (int) ($scope['id_ts_stock_reservation'] ?? 0);
        $idFulfillment = (int) ($scope['id_ts_order_fulfillment'] ?? 0);
        $key = self::derivedKey($idOrder, $type, $idFulfillment, $idReservation);
        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            /* Replay: the same order, type and scope is one case. */
            $existing = $this->repository->findCaseByOperationKey($key);

            if ($existing !== null) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::accept('already_open', 'That cancellation case already exists.',
                        (int) $existing['id_ts_cancellation_case']),
                    ['case_status' => (string) $existing['case_status']]
                );
            }

            /* One LIVE case per order and type. A finished one does not block
               a second — an order can be returned twice. */
            $active = $this->repository->activeCasesForOrder($idOrder, $type);

            if ($active !== []) {
                $this->db->execute('ROLLBACK');

                return self::refuse('case_already_active',
                    'Order ' . $idOrder . ' already has a live ' . $type . ' case ('
                    . (string) $active[0]['code'] . ').',
                    (int) $active[0]['id_ts_cancellation_case']);
            }

            $id = $this->repository->createCase([
                'code' => $this->repository->nextCaseCode($now),
                'id_order' => $idOrder,
                'id_ts_order_context' => $idContext > 0 ? $idContext : null,
                'id_ts_stock_reservation' => $idReservation > 0 ? $idReservation : null,
                'id_ts_order_fulfillment' => $idFulfillment > 0 ? $idFulfillment : null,
                'cancellation_type' => $type,
                'case_status' => CaseStatus::DRAFT,
                'reason_code' => substr(trim($reasonCode), 0, 48),
                'reason_note' => $reasonNote === null ? null : substr(trim($reasonNote), 0, 255),
                'requested_by_actor_type' => substr($requestedByActorType, 0, 16),
                'requested_by_actor_id' => $idEmployee,
                'requested_at' => $now,
                'operation_key' => $key,
                /* NULL until approval: an unapproved case has no agreed shape. */
                'payload_hash' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($id <= 0) {
                $this->db->execute('ROLLBACK');

                return self::refuse('case_not_written', 'The cancellation case could not be written.');
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('case_opened', 'Cancellation case opened.', $id),
                [
                    'cancellation_type' => $type,
                    'requires_approval' => CancellationType::requiresApproval($type),
                    'requires_physical_return' => CancellationType::requiresPhysicalReturn($type),
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('case_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Send a case for review.
     *
     * @return array<string, mixed>
     */
    public function submitForReview(int $idCase, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            return self::refuse('employee_required', 'A review must name the employee who asked for it.');
        }

        $case = $this->repository->findCase($idCase);

        if ($case === null) {
            return self::refuse('case_missing', 'No such cancellation case.');
        }

        $now = $this->clock->now();

        return $this->repository->transitionCase($idCase, (string) $case['case_status'],
            CaseStatus::PENDING_REVIEW, ['updated_at' => $now])
            ? self::accept('pending_review', 'Sent for review.', $idCase)
            : self::refuse('not_transitionable',
                'A ' . (string) $case['case_status'] . ' case cannot go for review.', $idCase);
    }

    /**
     * Approve a case, and freeze what was agreed.
     *
     * Approving moves NOTHING. It records the decision and unlocks the
     * execution — which is a separate call, with its own locks, that an
     * operator makes deliberately.
     *
     * @return array<string, mixed>
     */
    public function approve(int $idCase, int $idEmployee): array
    {
        if ($idEmployee <= 0) {
            /* Approving a cancellation is agreeing that stock or money should
               move backwards. Nothing unattended may do that. */
            return self::refuse('employee_required', 'An approval must name the employee who made it.');
        }

        $now = $this->clock->now();

        $this->db->execute('START TRANSACTION');

        try {
            $case = $this->repository->findCaseForUpdate($idCase);

            if ($case === null) {
                $this->db->execute('ROLLBACK');

                return self::refuse('case_missing', 'No such cancellation case.');
            }

            $status = (string) $case['case_status'];

            if (CaseStatus::isApproved($status)) {
                $this->db->execute('ROLLBACK');

                return array_merge(
                    self::accept('already_approved', 'That case was already approved.', $idCase),
                    ['payload_hash' => (string) $case['payload_hash']]
                );
            }

            $hash = self::payloadHash($case);

            if (!$this->repository->transitionCase($idCase, $status, CaseStatus::APPROVED, [
                'approved_by_employee' => $idEmployee,
                'approved_at' => $now,
                'payload_hash' => $hash,
                'updated_at' => $now,
            ])) {
                $this->db->execute('ROLLBACK');

                return self::refuse('not_approvable',
                    'A ' . $status . ' case cannot be approved.', $idCase);
            }

            $this->db->execute('COMMIT');

            return array_merge(
                self::accept('approved', 'Cancellation approved.', $idCase),
                [
                    'payload_hash' => $hash,
                    'cancellation_type' => (string) $case['cancellation_type'],
                    'requires_physical_return' =>
                        CancellationType::requiresPhysicalReturn((string) $case['cancellation_type']),
                ]
            );
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::refuse('approval_failed',
                get_class($e) . ': ' . substr($e->getMessage(), 0, 160));
        }
    }

    /**
     * Refuse a case.
     *
     * @return array<string, mixed>
     */
    public function reject(int $idCase, int $idEmployee, string $reason): array
    {
        if ($idEmployee <= 0 || trim($reason) === '') {
            return self::refuse('reason_required', 'A rejection needs an employee and a reason.');
        }

        $case = $this->repository->findCase($idCase);

        if ($case === null) {
            return self::refuse('case_missing', 'No such cancellation case.');
        }

        $now = $this->clock->now();

        return $this->repository->transitionCase($idCase, (string) $case['case_status'],
            CaseStatus::REJECTED, ['resolution_type' => 'rejected',
                'reason_note' => substr(trim($reason), 0, 255),
                'resolved_at' => $now, 'updated_at' => $now])
            ? self::accept('rejected', 'Cancellation rejected.', $idCase)
            : self::refuse('not_rejectable',
                'A ' . (string) $case['case_status'] . ' case cannot be rejected.', $idCase);
    }

    /**
     * Record that a case is finished.
     *
     * @return array<string, mixed>
     */
    public function resolve(int $idCase, string $resolutionType): array
    {
        $case = $this->repository->findCase($idCase);

        if ($case === null) {
            return self::refuse('case_missing', 'No such cancellation case.');
        }

        $now = $this->clock->now();
        $status = (string) $case['case_status'];

        /* approved -> executing -> resolved. A case that was never marked
           executing is moved through it here rather than skipping a state. */
        if ($status === CaseStatus::APPROVED || $status === CaseStatus::FAILED) {
            $this->repository->transitionCase($idCase, $status, CaseStatus::EXECUTING,
                ['updated_at' => $now]);
            $status = CaseStatus::EXECUTING;
        }

        return $this->repository->transitionCase($idCase, $status, CaseStatus::RESOLVED, [
            'resolution_type' => substr($resolutionType, 0, 40),
            'resolved_at' => $now,
            'updated_at' => $now,
        ])
            ? self::accept('resolved', 'Cancellation resolved.', $idCase)
            : self::refuse('not_resolvable', 'A ' . $status . ' case cannot be resolved.', $idCase);
    }

    /**
     * Record that an execution failed, with the reason.
     *
     * @return array<string, mixed>
     */
    public function fail(int $idCase, string $failureCode): array
    {
        $case = $this->repository->findCase($idCase);

        if ($case === null) {
            return self::refuse('case_missing', 'No such cancellation case.');
        }

        $now = $this->clock->now();

        return $this->repository->transitionCase($idCase, (string) $case['case_status'],
            CaseStatus::FAILED, ['failure_code' => substr($failureCode, 0, 48), 'updated_at' => $now])
            ? self::accept('failed', 'Recorded as failed.', $idCase)
            : self::refuse('not_failable', 'That case could not be marked failed.', $idCase);
    }

    /** @return array<string, mixed> */
    private static function accept(string $code, string $message, int $id): array
    {
        return [
            'ok' => true, 'code' => $code, 'message' => $message,
            'id_ts_cancellation_case' => $id,
            /* Said out loud on every result, because the whole design of P13
               rests on a case being a decision and not an action. */
            'policy_version' => ReversalPolicy::VERSION,
            'ledger_changed' => false, 'money_moved' => false,
            'stock_created' => 0, 'refund_executed' => false,
        ];
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message, int $id = 0): array
    {
        return [
            'ok' => false, 'code' => $code, 'message' => $message,
            'id_ts_cancellation_case' => $id,
            'policy_version' => ReversalPolicy::VERSION,
            'ledger_changed' => false, 'money_moved' => false,
            'stock_created' => 0, 'refund_executed' => false,
        ];
    }
}
