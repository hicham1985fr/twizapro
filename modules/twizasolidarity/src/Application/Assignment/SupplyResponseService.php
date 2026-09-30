<?php
/**
 * TWIZA Solidarity — a supplier answers a supply request (ADR-306).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE PARTNER WRITES ITS ANSWER. IT NEVER WRITES THE ASSIGNMENT.        │
 * │                                                                        │
 * │  The line is named by the assignment's fingerprint and looked up with │
 * │  the partner in the WHERE clause, so another partner's line is « not  │
 * │  found ». Only an assignment still `assigned` takes an answer: once   │
 * │  TWIZA has applied one, moved the line or withdrawn it, the answer is │
 * │  TWIZA's to hear by message, not by this form.                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Assignment;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Assignment\AssignmentStatus;
use Twiza\Solidarity\Domain\Assignment\SupplyResponse;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Infrastructure\Persistence\AssignmentResponseRepository;
use Twiza\Solidarity\Infrastructure\Persistence\OrderLineAssignmentRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SupplyResponseService
{
    public const OK = 'ok';
    public const ALREADY_SENT = 'already_sent';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_NOT_FOUND = 'not_found';
    public const REFUSED_NOT_OPEN = 'not_open';
    public const REFUSED_INVALID = 'invalid';
    public const REFUSED_KEY = 'bad_key';
    public const REFUSED_WRITE = 'write_failed';

    /** @var AssignmentResponseRepository */
    private $responses;

    /** @var OrderLineAssignmentRepository */
    private $assignments;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?AssignmentResponseRepository $responses = null,
        ?OrderLineAssignmentRepository $assignments = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->responses = $responses ?: new AssignmentResponseRepository();
        $this->assignments = $assignments ?: new OrderLineAssignmentRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** @return array{status: string, id: int, errors: string[]} */
    public function respond(
        CooperativeContext $context,
        string $reference,
        string $response,
        string $readyBy,
        string $reason,
        string $note,
        string $clientKey
    ): array {
        if (!$this->allowed($context, CooperativeAction::CREATE)) {
            return $this->refuse($context, 0, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, 0, self::REFUSED_KEY);
        }

        if ($this->responses->clientKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        $assignment = preg_match('/^[a-f0-9]{40}$/', $reference) === 1
            ? $this->assignments->ownedByFingerprint($context->idCooperative(), $reference)
            : null;

        if ($assignment === null) {
            return $this->refuse($context, 0, self::REFUSED_NOT_FOUND);
        }

        $idAssignment = (int) $assignment['id_ts_order_line_assignment'];

        if ((string) $assignment['assignment_status'] !== AssignmentStatus::ASSIGNED) {
            return $this->refuse($context, $idAssignment, self::REFUSED_NOT_OPEN);
        }

        $note = MessageRules::clean($note);
        $errors = SupplyResponse::refuse($response, $readyBy, $reason, $note, date('Y-m-d'));

        if ($errors !== []) {
            return $this->refuse($context, $idAssignment, self::REFUSED_INVALID, $errors);
        }

        $id = $this->responses->create([
            'id_ts_order_line_assignment' => $idAssignment,
            'id_ts_cooperative' => $context->idCooperative(),
            'response' => $response,
            'ready_by' => $response === SupplyResponse::ACCEPT_LATER ? $readyBy : '',
            'reason_code' => $response === SupplyResponse::DECLINE ? $reason : '',
            'note' => $note,
            'responded_by_customer' => $context->idCustomer(),
            'client_key' => $clientKey,
        ]);

        if ($id === AssignmentResponseRepository::CLIENT_KEY_USED) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        if ($id < 1) {
            return $this->refuse($context, $idAssignment, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct(SspAuditAction::SUPPLY_RESPONDED, $context,
            OwnedResource::SUPPLY_RESPONSE, $id, 'granted', $response);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /**
     * The latest answer on each of these assignments — the caller passes only
     * ids read under this partner's own predicate.
     *
     * @param int[] $idAssignments
     *
     * @return array<int, array<string, mixed>>
     */
    public function latestFor(CooperativeContext $context, array $idAssignments): array
    {
        if (!$this->allowed($context, CooperativeAction::VIEW)) {
            return [];
        }

        return array_filter($this->responses->latestFor($idAssignments), static function (array $row) use ($context): bool {
            return (int) $row['id_ts_cooperative'] === $context->idCooperative();
        });
    }

    public function mayRespond(CooperativeContext $context): bool
    {
        return $this->allowed($context, CooperativeAction::CREATE);
    }

    private function allowed(CooperativeContext $context, string $action): bool
    {
        if (!$context->isGranted()) {
            return false;
        }

        $idPartner = CooperativeAccessPolicy::scopeValue($context);

        if (!PartnerKind::supplies($this->roles->kindOf($idPartner))) {
            return false;
        }

        return !empty($this->capabilities->may($context, OwnedResource::SUPPLY_RESPONSE, $action, $idPartner)['allowed']);
    }

    /**
     * @param string[] $errors
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function refuse(CooperativeContext $context, int $id, string $status, array $errors = []): array
    {
        $this->audit->recordPartnerAct(SspAuditAction::SUPPLY_RESPONSE_REFUSED, $context,
            OwnedResource::SUPPLY_RESPONSE, $id, 'denied', $status);

        return ['status' => $status, 'id' => $id, 'errors' => $errors];
    }
}
