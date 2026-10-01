<?php
/**
 * TWIZA Solidarity — a producer answers a product TWIZA put out to it
 * (ADR-310).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONLY IF ASKED, ONLY WHILE OPEN, ONLY AN OWNER — AND ONLY ITS OWN.     │
 * │                                                                        │
 * │  The partner must be a recipient of the call and the call open on or  │
 * │  before its closing date. One live answer per call: to change it, the │
 * │  producer withdraws and answers again, so what TWIZA compared is what │
 * │  stays on record. It never reads another producer's answer.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\SupplyCall;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\SupplyCall\SupplyCallRules;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SupplyCallRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SupplyCallAnswerService
{
    public const OK = 'ok';
    public const ALREADY_SENT = 'already_sent';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_NOT_OPEN = 'not_open';
    public const REFUSED_LIVE = 'already_answered';
    public const REFUSED_INVALID = 'invalid';
    public const REFUSED_KEY = 'bad_key';
    public const REFUSED_WRITE = 'write_failed';

    /** @var SupplyCallRepository */
    private $calls;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?SupplyCallRepository $calls = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->calls = $calls ?: new SupplyCallRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * @param array<string, string> $a price, lead_min, lead_max, capacity_quantity, capacity_period, quantity, id_point, note
     * @param int[] $points the facilities that may receive stock
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function answer(CooperativeContext $context, int $idCall, array $a, array $points, string $clientKey): array
    {
        if (!$this->allowed($context, CooperativeAction::CREATE)) {
            return $this->refuse($context, $idCall, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, $idCall, self::REFUSED_KEY);
        }

        if ($this->calls->clientKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        if (!$this->calls->mayAnswer($context->idCooperative(), $idCall)) {
            return $this->refuse($context, $idCall, self::REFUSED_NOT_OPEN);
        }

        $a['note'] = MessageRules::clean((string) ($a['note'] ?? ''));
        $a['price'] = str_replace(',', '.', trim((string) ($a['price'] ?? '')));
        $errors = SupplyCallRules::refuseAnswer($a, array_map('intval', $points));

        if ($errors !== []) {
            return $this->refuse($context, $idCall, self::REFUSED_INVALID, $errors);
        }

        $id = $this->calls->answer($a + ['id_call' => $idCall, 'id_ts_cooperative' => $context->idCooperative(),
            'customer' => $context->idCustomer(), 'client_key' => $clientKey]);

        if ($id === -1) {
            return $this->refuse($context, $idCall, self::REFUSED_LIVE);
        }

        if ($id < 1) {
            return $this->refuse($context, $idCall, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct(SspAuditAction::SUPPLY_CALL_ANSWERED, $context, OwnedResource::SUPPLY_CALL_ANSWER, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /**
     * ADR-320 — an employee records the answer a producer gave by telephone,
     * WhatsApp, a visit…: the same rules as the producer's own — asked, the
     * call open, one live answer, the same terms — plus how and when it was
     * received. The producer reads it in its space, marked as recorded by
     * TWIZA, and may withdraw it like its own.
     *
     * @param array<string, string> $a price, lead_min, lead_max, capacity_quantity, capacity_period, quantity, id_point, note
     * @param int[] $points
     *
     * @return array{ok: bool, message: string, errors: string[]}
     */
    public function recordFor(int $idEmployee, int $idCall, int $idPartner, array $a, array $points, string $via, string $receivedOn): array
    {
        $call = $this->calls->findCall($idCall);

        if ($idEmployee < 1 || $call === null || $idPartner < 1) {
            return ['ok' => false, 'message' => 'Choose a producer this call was put out to.', 'errors' => []];
        }

        if (!$this->calls->mayAnswer($idPartner, $idCall)) {
            return ['ok' => false, 'message' => 'This producer was not asked, the call is closed, or its answer was not retained.', 'errors' => []];
        }

        $a['note'] = MessageRules::clean((string) ($a['note'] ?? ''));
        $a['price'] = str_replace(',', '.', trim((string) ($a['price'] ?? '')));
        $errors = array_merge(SupplyCallRules::refuseAnswer($a, array_map('intval', $points)),
            SupplyCallRules::refuseReceived($via, $receivedOn, substr((string) $call['opened_at'], 0, 10), date('Y-m-d')));

        if ($errors !== []) {
            return ['ok' => false, 'message' => '', 'errors' => $errors];
        }

        $id = $this->calls->answer($a + ['id_call' => $idCall, 'id_ts_cooperative' => $idPartner, 'customer' => 0,
            'client_key' => sha1(random_bytes(20)), 'recorded_by_employee' => $idEmployee,
            'received_via' => $via, 'received_on' => $receivedOn]);

        if ($id === -1) {
            return ['ok' => false, 'message' => 'This producer already has an answer waiting: decide it, or the producer withdraws it.', 'errors' => []];
        }

        if ($id < 1) {
            return ['ok' => false, 'message' => 'The answer could not be written.', 'errors' => []];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::SUPPLY_CALL_ANSWERED, $idPartner, OwnedResource::SUPPLY_CALL_ANSWER, $id,
            $idEmployee, 'recorded:' . $via);

        return ['ok' => true, 'message' => 'Recorded for the producer. It reads it in its space, marked as recorded by TWIZA.', 'errors' => []];
    }

    /** @return array{status: string, id: int, errors: string[]} */
    public function withdraw(CooperativeContext $context, int $idAnswer): array
    {
        if (!$this->allowed($context, CooperativeAction::WITHDRAW)) {
            return $this->refuse($context, 0, self::REFUSED_NOT_PERMITTED);
        }

        if (!$this->calls->withdraw($idAnswer, $context->idCooperative())) {
            return $this->refuse($context, 0, self::REFUSED_NOT_OPEN);
        }

        $this->audit->recordPartnerAct(SspAuditAction::SUPPLY_CALL_ANSWER_WITHDRAWN, $context, OwnedResource::SUPPLY_CALL_ANSWER, $idAnswer);

        return ['status' => self::OK, 'id' => $idAnswer, 'errors' => []];
    }

    /** @return array<int, array<string, mixed>> */
    public function calls(CooperativeContext $context, int $idLang): array
    {
        return $this->allowed($context, CooperativeAction::VIEW) ? $this->calls->callsFor($context->idCooperative(), $idLang) : [];
    }

    public function mayAnswer(CooperativeContext $context): bool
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

        return !empty($this->capabilities->may($context, OwnedResource::SUPPLY_CALL_ANSWER, $action, $idPartner)['allowed']);
    }

    /**
     * @param string[] $errors
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function refuse(CooperativeContext $context, int $idCall, string $status, array $errors = []): array
    {
        $this->audit->recordPartnerAct(SspAuditAction::SUPPLY_CALL_ANSWER_REFUSED, $context, OwnedResource::SUPPLY_CALL_ANSWER,
            $idCall, 'denied', $status);

        return ['status' => $status, 'id' => 0, 'errors' => $errors];
    }
}
