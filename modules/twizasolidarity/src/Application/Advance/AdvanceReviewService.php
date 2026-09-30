<?php
/**
 * TWIZA Solidarity — an employee decides, pays and deducts an advance
 * (ADR-312).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FOUR STEPS, EACH ITS OWN ACT, EACH GUARDED BY THE STATE BEFORE IT.    │
 * │                                                                        │
 * │  approve — the amount TWIZA grants, at most what was asked. No        │
 * │            ceiling beyond that: the owner chose none (2026-09-30).    │
 * │  decline — with a reason the producer reads in its space.             │
 * │  paid    — TWIZA paid BY HAND; this records the date and reference.   │
 * │            Nothing here moves money.                                   │
 * │  deduct  — an `advance_paid` adjustment on one of the partner's       │
 * │            statements not yet approved, through the settlement        │
 * │            service, so the statement's totals are recomputed there.   │
 * │            Refused when the statement is smaller than the advance: a  │
 * │            statement that ends below zero is a debt, and a debt is a  │
 * │            balance (SSP_BOUNDARIES §3).                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Advance;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Settlement\SettlementApprovalService;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Advance\AdvanceRules;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\Settlement\AdjustmentType;
use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\AdvanceRequestRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class AdvanceReviewService
{
    /** @var AdvanceRequestRepository */
    private $requests;

    /** @var SettlementApprovalService */
    private $settlements;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?AdvanceRequestRepository $requests = null,
        ?SettlementApprovalService $settlements = null,
        ?SspAuditService $audit = null
    ) {
        $this->requests = $requests ?: new AdvanceRequestRepository();
        $this->settlements = $settlements ?: new SettlementApprovalService();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** @return array{ok: bool, message: string} */
    public function approve(int $idEmployee, int $id, string $amount, string $note): array
    {
        $request = $this->requests->find($id);

        if ($idEmployee < 1 || $request === null) {
            return ['ok' => false, 'message' => 'That request does not exist.'];
        }

        $granted = AdvanceRules::amount($amount);

        if ($granted === '') {
            return ['ok' => false, 'message' => 'Give the amount granted, in dirhams, above zero.'];
        }

        if (SettlementPolicy::compare(SettlementPolicy::normalise($granted), (string) $request['amount_requested']) > 0) {
            return ['ok' => false, 'message' => 'TWIZA may grant less than was asked, never more. The producer asks again for more.'];
        }

        $note = MessageRules::clean($note, true);

        if (mb_strlen($note) > AdvanceRules::REASON_MAX) {
            return ['ok' => false, 'message' => 'The note is too long (255 characters at most).'];
        }

        return $this->move($idEmployee, $request, AdvanceRules::SUBMITTED, AdvanceRules::APPROVED, SspAuditAction::ADVANCE_APPROVED, [
            'amount_approved' => $granted,
            'decided_by_employee' => $idEmployee,
            'decided_at' => date('Y-m-d H:i:s'),
            'decision_reason' => $note === '' ? null : $note,
        ], 'Approved. Pay it by hand, then record the payment here.');
    }

    /** @return array{ok: bool, message: string} */
    public function decline(int $idEmployee, int $id, string $reason): array
    {
        $request = $this->requests->find($id);
        $reason = MessageRules::clean($reason, true);

        if ($idEmployee < 1 || $request === null) {
            return ['ok' => false, 'message' => 'That request does not exist.'];
        }

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > AdvanceRules::REASON_MAX) {
            return ['ok' => false, 'message' => 'Give the producer a reason (3 to 255 characters): it reads it in its space.'];
        }

        /* An approved advance not yet paid may still be declined — the
           money did not leave. A paid one may not: it is deducted. */
        $from = (string) $request['status'];

        if (!in_array($from, [AdvanceRules::SUBMITTED, AdvanceRules::APPROVED], true)) {
            return ['ok' => false, 'message' => 'This request can no longer be declined.'];
        }

        return $this->move($idEmployee, $request, $from, AdvanceRules::DECLINED, SspAuditAction::ADVANCE_DECLINED, [
            'decided_by_employee' => $idEmployee,
            'decided_at' => date('Y-m-d H:i:s'),
            'decision_reason' => $reason,
        ], 'Declined. The producer reads the reason in its space.');
    }

    /** @return array{ok: bool, message: string} */
    public function recordPayment(int $idEmployee, int $id, string $paidOn, string $reference): array
    {
        $request = $this->requests->find($id);
        $reference = trim(MessageRules::clean($reference, true));

        if ($idEmployee < 1 || $request === null) {
            return ['ok' => false, 'message' => 'That request does not exist.'];
        }

        $date = \DateTime::createFromFormat('!Y-m-d', $paidOn);

        if ($date === false || $date->format('Y-m-d') !== $paidOn || $paidOn > date('Y-m-d')
                || $paidOn < substr((string) $request['decided_at'], 0, 10)) {
            return ['ok' => false, 'message' => 'Give the date TWIZA paid, between the approval and today.'];
        }

        if (mb_strlen($reference) < 2 || mb_strlen($reference) > AdvanceRules::REFERENCE_MAX) {
            return ['ok' => false, 'message' => 'Give the payment reference (transfer, cheque or receipt number).'];
        }

        return $this->move($idEmployee, $request, AdvanceRules::APPROVED, AdvanceRules::PAID, SspAuditAction::ADVANCE_PAID, [
            'paid_on' => $paidOn,
            'payment_reference' => $reference,
            'paid_recorded_by_employee' => $idEmployee,
            'paid_recorded_at' => date('Y-m-d H:i:s'),
        ], 'Payment recorded. Deduct it on one of the producer\'s statements when one is calculated.');
    }

    /** @return array{ok: bool, message: string} */
    public function deduct(int $idEmployee, int $id, int $idStatement): array
    {
        $request = $this->requests->find($id);

        if ($idEmployee < 1 || $request === null) {
            return ['ok' => false, 'message' => 'That request does not exist.'];
        }

        if ((string) $request['status'] !== AdvanceRules::PAID) {
            return ['ok' => false, 'message' => 'Only a paid advance is deducted.'];
        }

        $statement = null;

        foreach ($this->requests->openStatementsOf((int) $request['id_ts_cooperative']) as $row) {
            if ((int) $row['id'] === $idStatement) {
                $statement = $row;
            }
        }

        if ($statement === null) {
            return ['ok' => false, 'message' => 'Choose one of this producer\'s statements not yet approved.'];
        }

        $amount = SettlementPolicy::normalise((string) $request['amount_approved']);

        if (SettlementPolicy::compare((string) $statement['net_amount'], $amount) < 0) {
            return ['ok' => false, 'message' => 'This statement is smaller than the advance. Deduct it on a later statement.'];
        }

        /* Claim the request first: two employees cannot both deduct it. */
        if (!$this->requests->transition($id, AdvanceRules::PAID, AdvanceRules::DEDUCTED, [
                'deducted_by_employee' => $idEmployee,
                'deducted_at' => date('Y-m-d H:i:s'),
            ])) {
            return ['ok' => false, 'message' => 'Somebody changed this request at the same time. Reload it.'];
        }

        $result = $this->settlements->addAdjustment($idStatement, AdjustmentType::ADVANCE_PAID, $amount,
            'advance_request', $idEmployee, (string) $request['code']);

        if (empty($result['id_ts_settlement_adjustment'])) {
            $this->requests->transition($id, AdvanceRules::DEDUCTED, AdvanceRules::PAID,
                ['deducted_by_employee' => null, 'deducted_at' => null]);

            /* The settlement service's own words are English and technical;
               the employee reads one translated sentence. The usual cause is
               a statement approved between the page and the click. */
            return ['ok' => false, 'message' => 'The statement refused the deduction. It may have been approved meanwhile — reload and choose another.'];
        }

        $idAdjustment = (int) $result['id_ts_settlement_adjustment'];
        $this->requests->referenceAdjustment($idAdjustment, $id);
        $this->requests->transition($id, AdvanceRules::DEDUCTED, AdvanceRules::DEDUCTED, ['id_ts_settlement_adjustment' => $idAdjustment]);

        $this->audit->recordEmployeeAct(SspAuditAction::ADVANCE_DEDUCTED, (int) $request['id_ts_cooperative'],
            OwnedResource::ADVANCE_REQUEST, $id, $idEmployee, AdvanceRules::DEDUCTED);

        return ['ok' => true, 'message' => 'Deducted on the statement.'];
    }

    /**
     * @param array<string, mixed> $request
     * @param array<string, mixed> $extra
     *
     * @return array{ok: bool, message: string}
     */
    private function move(int $idEmployee, array $request, string $from, string $to, string $action, array $extra, string $done): array
    {
        $id = (int) $request['id_ts_advance_request'];

        if ((string) $request['status'] !== $from || !in_array($to, AdvanceRules::nextFrom($from), true)) {
            /* « Already decided » would be wrong for a payment recorded
               before the approval: say where the request is not. */
            return ['ok' => false, 'message' => $from === AdvanceRules::SUBMITTED
                ? 'This request has already been decided.'
                : 'This request is not at that step. Reload the page to see where it stands.'];
        }

        if (!$this->requests->transition($id, $from, $to, $extra)) {
            return ['ok' => false, 'message' => 'Somebody changed this request at the same time. Reload it.'];
        }

        $this->audit->recordEmployeeAct($action, (int) $request['id_ts_cooperative'],
            OwnedResource::ADVANCE_REQUEST, $id, $idEmployee, $to);

        return ['ok' => true, 'message' => $done];
    }
}
