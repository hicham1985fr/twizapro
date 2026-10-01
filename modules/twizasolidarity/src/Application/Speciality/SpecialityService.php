<?php
/**
 * TWIZA Solidarity — a producer declares its specialities; an employee
 * approves or declines them (ADR-318).
 *
 * The producer writes a declaration; only the employee's approval changes
 * what counts. One waiting declaration per category; withdrawn while it
 * waits. Nothing is sent: the decision is read in the space.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Speciality;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\Speciality\SpecialityRules as R;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SpecialityRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SpecialityService
{
    public const OK = 'ok';
    public const ALREADY_SENT = 'already_sent';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_LIVE = 'already_waiting';
    public const REFUSED_INVALID = 'invalid';
    public const REFUSED_KEY = 'bad_key';
    public const REFUSED_WRITE = 'write_failed';
    public const REFUSED_DECIDED = 'decided';

    /** @var SpecialityRepository */
    private $repo;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?SpecialityRepository $repo = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->repo = $repo ?: new SpecialityRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** @return array{status: string, id: int, errors: string[]} */
    public function declare(CooperativeContext $context, int $idLang, string $action, int $idCategory, string $note, string $clientKey): array
    {
        if (!$this->allowed($context, CooperativeAction::CREATE)) {
            return $this->refuse($context, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, self::REFUSED_KEY);
        }

        if ($this->repo->clientKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        $note = trim(MessageRules::clean($note));
        $errors = R::refuse($action, $idCategory, $note, array_column($this->repo->selectable($idLang), 'id'),
            $this->repo->heldBy($context->idCooperative()));

        if ($errors !== []) {
            return $this->refuse($context, self::REFUSED_INVALID, $errors);
        }

        $id = $this->repo->create(['id_ts_cooperative' => $context->idCooperative(), 'id_category' => $idCategory,
            'action' => $action, 'note' => $note, 'customer' => $context->idCustomer(), 'client_key' => $clientKey]);

        if ($id === SpecialityRepository::LIVE_ALREADY) {
            return $this->refuse($context, self::REFUSED_LIVE);
        }

        if ($id === SpecialityRepository::CLIENT_KEY_USED) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        if ($id < 1) {
            return $this->refuse($context, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct(SspAuditAction::SPECIALITY_DECLARED, $context, OwnedResource::PARTNER_SPECIALITY, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /** @return array{status: string, id: int, errors: string[]} */
    public function withdraw(CooperativeContext $context, int $id): array
    {
        if (!$this->allowed($context, CooperativeAction::WITHDRAW)) {
            return $this->refuse($context, self::REFUSED_NOT_PERMITTED);
        }

        if (!$this->repo->close($id, R::WITHDRAWN, 0, '', $context->idCooperative())) {
            return $this->refuse($context, self::REFUSED_DECIDED, [], $id);
        }

        $this->audit->recordPartnerAct(SspAuditAction::SPECIALITY_WITHDRAWN, $context, OwnedResource::PARTNER_SPECIALITY, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /** @return array<string, mixed> */
    public function view(CooperativeContext $context, int $idLang): array
    {
        if (!$this->allowed($context, CooperativeAction::VIEW)) {
            return ['may_view' => false, 'may_declare' => false, 'held' => [], 'declarations' => [], 'selectable' => [], 'suggested' => []];
        }

        $id = $context->idCooperative();

        return [
            'may_view' => true,
            'may_declare' => $this->allowed($context, CooperativeAction::CREATE),
            'held' => $this->repo->heldBy($id),
            'declarations' => $this->repo->declarationsOf($id, $idLang),
            'selectable' => $this->repo->selectable($idLang),
            /* ADR-319 — from what it already offers; declared in one click. */
            'suggested' => $this->repo->suggestedFor($id, $idLang),
        ];
    }

    /* ── the employee ── */

    /** @return array{ok: bool, message: string} */
    public function approve(int $idEmployee, int $id): array
    {
        $d = $this->repo->find($id);

        if ($idEmployee < 1 || $d === null) {
            return ['ok' => false, 'message' => 'That declaration does not exist.'];
        }

        if (!$this->repo->approve($id, $idEmployee)) {
            return ['ok' => false, 'message' => 'This declaration has already been decided.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::SPECIALITY_APPROVED, (int) $d['id_ts_cooperative'],
            OwnedResource::PARTNER_SPECIALITY, $id, $idEmployee, (string) $d['action']);

        return ['ok' => true, 'message' => 'Approved: the producer\'s specialities now say so.'];
    }

    /** @return array{ok: bool, message: string} */
    public function reject(int $idEmployee, int $id, string $reason): array
    {
        $d = $this->repo->find($id);
        $reason = MessageRules::clean($reason, true);

        if ($idEmployee < 1 || $d === null) {
            return ['ok' => false, 'message' => 'That declaration does not exist.'];
        }

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            return ['ok' => false, 'message' => 'Give the partner a reason (3 to 255 characters): it reads it in its space.'];
        }

        if (!$this->repo->close($id, R::REJECTED, $idEmployee, $reason)) {
            return ['ok' => false, 'message' => 'This declaration has already been decided.'];
        }

        $this->audit->recordEmployeeAct(SspAuditAction::SPECIALITY_REJECTED, (int) $d['id_ts_cooperative'],
            OwnedResource::PARTNER_SPECIALITY, $id, $idEmployee, 'rejected');

        return ['ok' => true, 'message' => 'Not accepted: the partner reads your reason in its space.'];
    }

    private function allowed(CooperativeContext $context, string $action): bool
    {
        if (!$context->isGranted()) {
            return false;
        }

        $idPartner = CooperativeAccessPolicy::scopeValue($context);

        if (!R::declares($this->roles->kindOf($idPartner))) {
            return false;
        }

        return !empty($this->capabilities->may($context, OwnedResource::PARTNER_SPECIALITY, $action, $idPartner)['allowed']);
    }

    /**
     * @param string[] $errors
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function refuse(CooperativeContext $context, string $status, array $errors = [], int $id = 0): array
    {
        $this->audit->recordPartnerAct(SspAuditAction::SPECIALITY_REFUSED, $context, OwnedResource::PARTNER_SPECIALITY, $id, 'denied', $status);

        return ['status' => $status, 'id' => 0, 'errors' => $errors];
    }
}
