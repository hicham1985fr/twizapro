<?php
/**
 * TWIZA Solidarity — an employee applies a supplier's answer to its
 * assignment (ADR-306).
 *
 * « I will supply it » and « by another date » make the assignment ACCEPTED;
 * « I cannot » makes it DECLINED, which releases the line so it can be
 * assigned again from the same panel. The two states AssignmentStatus
 * declared in P17-D0 and nothing produced are produced here — by an
 * employee, never by the partner. An answer is applied once.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Assignment;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Assignment\SupplyResponse;
use Twiza\Solidarity\Infrastructure\Persistence\AssignmentResponseRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OrderLineAssignmentRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SupplyResponseReviewService
{
    /** @var AssignmentResponseRepository */
    private $responses;

    /** @var OrderLineAssignmentRepository */
    private $assignments;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?AssignmentResponseRepository $responses = null,
        ?OrderLineAssignmentRepository $assignments = null,
        ?SspAuditService $audit = null
    ) {
        $this->responses = $responses ?: new AssignmentResponseRepository();
        $this->assignments = $assignments ?: new OrderLineAssignmentRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** @return array{ok: bool, message: string} */
    public function apply(int $idEmployee, int $idAssignment): array
    {
        $assignment = $this->assignments->find($idAssignment);
        $answer = $this->responses->latestFor([$idAssignment])[$idAssignment] ?? null;

        if ($idEmployee < 1 || $assignment === null || $answer === null) {
            return ['ok' => false, 'message' => 'There is no answer to apply on this assignment.'];
        }

        if ($answer['applied_outcome'] !== null) {
            return ['ok' => false, 'message' => 'This answer has already been applied.'];
        }

        if ((string) $assignment['assignment_status'] !== AssignmentStatus::ASSIGNED) {
            return ['ok' => false, 'message' => 'The assignment is no longer waiting for an answer.'];
        }

        $declined = (string) $answer['response'] === SupplyResponse::DECLINE;
        $status = $declined ? AssignmentStatus::DECLINED : AssignmentStatus::ACCEPTED;

        /* Both, or neither: an assignment answered with its answer still
           « waiting » could never be applied again (found in review, 2026-10-01). */
        $db = \Db::getInstance();
        $db->execute('START TRANSACTION');

        if (!$this->assignments->markAnswered($idAssignment, $status, $idEmployee)) {
            $db->execute('ROLLBACK');

            return ['ok' => false, 'message' => 'The assignment was changed by somebody else; reload and try again.'];
        }

        if (!$this->responses->markApplied((int) $answer['id_ts_assignment_response'],
                $declined ? SupplyResponse::APPLIED_DECLINED : SupplyResponse::APPLIED_ACCEPTED, $idEmployee)) {
            $db->execute('ROLLBACK');

            return ['ok' => false, 'message' => 'This answer has already been applied.'];
        }

        $db->execute('COMMIT');

        $this->audit->recordEmployeeAct(SspAuditAction::SUPPLY_RESPONSE_APPLIED, (int) $assignment['id_ts_cooperative'],
            OwnedResource::SUPPLY_RESPONSE, (int) $answer['id_ts_assignment_response'], $idEmployee, $status);

        return ['ok' => true, 'message' => $declined
            ? 'Recorded as declined. The line is free: assign it to another supplier.'
            : 'Recorded as accepted by the supplier.'];
    }
}
