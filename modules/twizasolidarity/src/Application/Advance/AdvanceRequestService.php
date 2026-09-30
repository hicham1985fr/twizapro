<?php
/**
 * TWIZA Solidarity — an artisan or a production unit asks for an advance
 * (ADR-312).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONLY AN OWNER, ONLY A MAKER, ONLY AGAINST WHAT TWIZA ASKED FOR.       │
 * │                                                                        │
 * │  The basis must be the partner's own accepted answer or its own live  │
 * │  supply request; one live request per basis. A request is withdrawn   │
 * │  only while TWIZA has not decided it. Nothing moves money here: TWIZA │
 * │  pays by hand and records that it did (AdvanceReviewService).          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Advance;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Advance\AdvanceRules;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Infrastructure\Persistence\AdvanceRequestRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class AdvanceRequestService
{
    public const OK = 'ok';
    public const ALREADY_SENT = 'already_sent';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_LIVE = 'already_asked';
    public const REFUSED_INVALID = 'invalid';
    public const REFUSED_KEY = 'bad_key';
    public const REFUSED_WRITE = 'write_failed';
    public const REFUSED_DECIDED = 'decided';

    /** @var AdvanceRequestRepository */
    private $requests;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?AdvanceRequestRepository $requests = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->requests = $requests ?: new AdvanceRequestRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * @param array<string, string> $r basis ("type:id"), purpose, amount, note
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function request(CooperativeContext $context, int $idLang, array $r, string $clientKey): array
    {
        if (!$this->allowed($context, CooperativeAction::CREATE)) {
            return $this->refuse($context, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, self::REFUSED_KEY);
        }

        if ($this->requests->clientKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        $bases = $this->requests->basesFor($context->idCooperative(), $idLang);
        $r['note'] = MessageRules::clean((string) ($r['note'] ?? ''));
        $errors = AdvanceRules::refuseRequest($r, array_keys($bases));

        if ($errors !== []) {
            return $this->refuse($context, self::REFUSED_INVALID, $errors);
        }

        $basis = $bases[(string) $r['basis']];
        $id = $this->requests->create([
            'id_ts_cooperative' => $context->idCooperative(),
            'basis_type' => $basis['type'],
            'basis_id' => $basis['id'],
            'basis_value' => $basis['value'],
            'purpose' => (string) $r['purpose'],
            'amount' => AdvanceRules::amount((string) $r['amount']),
            'note' => (string) $r['note'],
            'customer' => $context->idCustomer(),
            'client_key' => $clientKey,
        ]);

        if ($id === AdvanceRequestRepository::LIVE_ALREADY) {
            return $this->refuse($context, self::REFUSED_LIVE);
        }

        if ($id === AdvanceRequestRepository::CLIENT_KEY_USED) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        if ($id < 1) {
            return $this->refuse($context, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct(SspAuditAction::ADVANCE_REQUESTED, $context, OwnedResource::ADVANCE_REQUEST, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /** @return array{status: string, id: int, errors: string[]} */
    public function withdraw(CooperativeContext $context, int $id): array
    {
        if (!$this->allowed($context, CooperativeAction::WITHDRAW)) {
            return $this->refuse($context, self::REFUSED_NOT_PERMITTED);
        }

        if (!$this->requests->transition($id, AdvanceRules::SUBMITTED, AdvanceRules::WITHDRAWN, [], $context->idCooperative())) {
            return $this->refuse($context, self::REFUSED_DECIDED, [], $id);
        }

        $this->audit->recordPartnerAct(SspAuditAction::ADVANCE_WITHDRAWN, $context, OwnedResource::ADVANCE_REQUEST, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /**
     * What the space shows: the requests, what may be asked against, and the
     * sum still to deduct — read, never stored.
     *
     * @return array{rows: array<int, array<string, mixed>>, bases: array<string, array<string, mixed>>, to_deduct: string, may_ask: bool, may_view: bool}
     */
    public function view(CooperativeContext $context, int $idLang): array
    {
        if (!$this->allowed($context, CooperativeAction::VIEW)) {
            return ['rows' => [], 'bases' => [], 'to_deduct' => '0', 'may_ask' => false, 'may_view' => false];
        }

        $id = $context->idCooperative();
        $mayAsk = $this->allowed($context, CooperativeAction::CREATE);

        return [
            'rows' => $this->requests->listFor($id, $idLang),
            'bases' => $mayAsk ? $this->requests->basesFor($id, $idLang) : [],
            'to_deduct' => $this->requests->toDeduct($id),
            'may_ask' => $mayAsk,
            'may_view' => true,
        ];
    }

    private function allowed(CooperativeContext $context, string $action): bool
    {
        if (!$context->isGranted()) {
            return false;
        }

        $idPartner = CooperativeAccessPolicy::scopeValue($context);

        if (!AdvanceRules::mayAsk($this->roles->kindOf($idPartner))) {
            return false;
        }

        return !empty($this->capabilities->may($context, OwnedResource::ADVANCE_REQUEST, $action, $idPartner)['allowed']);
    }

    /**
     * @param string[] $errors
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function refuse(CooperativeContext $context, string $status, array $errors = [], int $id = 0): array
    {
        $this->audit->recordPartnerAct(SspAuditAction::ADVANCE_REFUSED, $context, OwnedResource::ADVANCE_REQUEST,
            $id, 'denied', $status);

        return ['status' => $status, 'id' => 0, 'errors' => $errors];
    }
}
