<?php
/**
 * TWIZA Solidarity — a production unit declares its workshop and proposes
 * the lowest price it accepts per offer (ADR-314).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONLY AN OWNER, ONLY A PRODUCTION UNIT, ONLY ITS OWN OFFERS.           │
 * │                                                                        │
 * │  Nothing here writes the offer or makes a workshop count: an employee │
 * │  checks and applies (ProductionUnitReviewService). One declaration of │
 * │  each waits at a time — per partner for the workshop, per offer for   │
 * │  the floor — and the partner may withdraw it while it waits.          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\ProductionUnit;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\ProductionUnit\ProductionUnitRules as R;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ProductionUnitRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProductionUnitService
{
    public const OK = 'ok';
    public const ALREADY_SENT = 'already_sent';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_LIVE = 'already_waiting';
    public const REFUSED_INVALID = 'invalid';
    public const REFUSED_KEY = 'bad_key';
    public const REFUSED_WRITE = 'write_failed';
    public const REFUSED_DECIDED = 'decided';

    /** @var ProductionUnitRepository */
    private $units;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?ProductionUnitRepository $units = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->units = $units ?: new ProductionUnitRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * @param array<string, string> $w locality, premises, surface, equipment, people, women, processes
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function declareWorkshop(CooperativeContext $context, array $w, string $clientKey): array
    {
        $R = OwnedResource::PARTNER_WORKSHOP;

        if (!$this->allowed($context, $R, CooperativeAction::CREATE)) {
            return $this->refuse($context, $R, SspAuditAction::WORKSHOP_REFUSED, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, $R, SspAuditAction::WORKSHOP_REFUSED, self::REFUSED_KEY);
        }

        if ($this->units->clientKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        foreach (['locality', 'equipment', 'processes'] as $field) {
            $w[$field] = trim(MessageRules::clean((string) ($w[$field] ?? '')));
        }

        foreach (['surface', 'people', 'women'] as $field) {
            $w[$field] = trim((string) ($w[$field] ?? ''));
        }

        $errors = R::refuseWorkshop($w);

        if ($errors !== []) {
            return $this->refuse($context, $R, SspAuditAction::WORKSHOP_REFUSED, self::REFUSED_INVALID, $errors);
        }

        $id = $this->units->createWorkshop($w + ['id_ts_cooperative' => $context->idCooperative(),
            'customer' => $context->idCustomer(), 'client_key' => $clientKey]);

        return $this->written($context, $R, SspAuditAction::WORKSHOP_DECLARED, SspAuditAction::WORKSHOP_REFUSED, $id);
    }

    /**
     * @param array<string, string> $f id_offer, floor, note
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    public function proposeFloor(CooperativeContext $context, int $idLang, array $f, string $clientKey): array
    {
        $R = OwnedResource::OFFER_FLOOR;

        if (!$this->allowed($context, $R, CooperativeAction::CREATE)) {
            return $this->refuse($context, $R, SspAuditAction::FLOOR_REFUSED, self::REFUSED_NOT_PERMITTED);
        }

        if (!MessageRules::isClientKey($clientKey)) {
            return $this->refuse($context, $R, SspAuditAction::FLOOR_REFUSED, self::REFUSED_KEY);
        }

        if ($this->units->clientKeyUsed($clientKey)) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        $offers = array_map('intval', array_column($this->units->floorsOf($context->idCooperative(), $idLang), 'id_offer'));
        $f['note'] = trim(MessageRules::clean((string) ($f['note'] ?? '')));
        $errors = R::refuseFloor($f, $offers);

        if ($errors !== []) {
            return $this->refuse($context, $R, SspAuditAction::FLOOR_REFUSED, self::REFUSED_INVALID, $errors);
        }

        $id = $this->units->createFloor([
            'id_ts_cooperative' => $context->idCooperative(),
            'id_offer' => (int) $f['id_offer'],
            'floor' => (string) R::floor((string) ($f['floor'] ?? '')),
            'note' => (string) $f['note'],
            'customer' => $context->idCustomer(),
            'client_key' => $clientKey,
        ]);

        return $this->written($context, $R, SspAuditAction::FLOOR_DECLARED, SspAuditAction::FLOOR_REFUSED, $id);
    }

    /** @return array{status: string, id: int, errors: string[]} */
    public function withdraw(CooperativeContext $context, string $what, int $id): array
    {
        $isWorkshop = $what === 'workshop';
        $R = $isWorkshop ? OwnedResource::PARTNER_WORKSHOP : OwnedResource::OFFER_FLOOR;
        $refused = $isWorkshop ? SspAuditAction::WORKSHOP_REFUSED : SspAuditAction::FLOOR_REFUSED;

        if (!$this->allowed($context, $R, CooperativeAction::WITHDRAW)) {
            return $this->refuse($context, $R, $refused, self::REFUSED_NOT_PERMITTED);
        }

        if (!$this->units->close($isWorkshop ? ProductionUnitRepository::WORKSHOPS : ProductionUnitRepository::FLOORS,
                $id, R::WITHDRAWN, 0, '', $context->idCooperative())) {
            return $this->refuse($context, $R, $refused, self::REFUSED_DECIDED, [], $id);
        }

        $this->audit->recordPartnerAct($isWorkshop ? SspAuditAction::WORKSHOP_WITHDRAWN : SspAuditAction::FLOOR_WITHDRAWN,
            $context, $R, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /**
     * What the section shows. A member reads; an owner may also declare.
     *
     * @return array<string, mixed>
     */
    public function view(CooperativeContext $context, int $idLang): array
    {
        $id = $context->idCooperative();
        $seesWorkshop = $this->allowed($context, OwnedResource::PARTNER_WORKSHOP, CooperativeAction::VIEW);
        $seesFloors = $this->allowed($context, OwnedResource::OFFER_FLOOR, CooperativeAction::VIEW);

        return [
            'workshops' => $seesWorkshop ? $this->units->workshopsOf($id) : [],
            'verified' => $seesWorkshop ? $this->units->verifiedWorkshopOf($id) : null,
            'floors' => $seesFloors ? $this->units->floorsOf($id, $idLang) : [],
            'may_declare' => $this->allowed($context, OwnedResource::PARTNER_WORKSHOP, CooperativeAction::CREATE),
            'may_floor' => $this->allowed($context, OwnedResource::OFFER_FLOOR, CooperativeAction::CREATE),
            'may_view' => $seesWorkshop || $seesFloors,
        ];
    }

    private function allowed(CooperativeContext $context, string $resource, string $action): bool
    {
        if (!$context->isGranted()) {
            return false;
        }

        $idPartner = CooperativeAccessPolicy::scopeValue($context);

        if (!R::declares($this->roles->kindOf($idPartner))) {
            return false;
        }

        return !empty($this->capabilities->may($context, $resource, $action, $idPartner)['allowed']);
    }

    /** @return array{status: string, id: int, errors: string[]} */
    private function written(CooperativeContext $context, string $resource, string $done, string $refused, int $id): array
    {
        if ($id === ProductionUnitRepository::LIVE_ALREADY) {
            return $this->refuse($context, $resource, $refused, self::REFUSED_LIVE);
        }

        if ($id === ProductionUnitRepository::CLIENT_KEY_USED) {
            return ['status' => self::ALREADY_SENT, 'id' => 0, 'errors' => []];
        }

        if ($id < 1) {
            return $this->refuse($context, $resource, $refused, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct($done, $context, $resource, $id);

        return ['status' => self::OK, 'id' => $id, 'errors' => []];
    }

    /**
     * @param string[] $errors
     *
     * @return array{status: string, id: int, errors: string[]}
     */
    private function refuse(CooperativeContext $context, string $resource, string $action, string $status, array $errors = [], int $id = 0): array
    {
        $this->audit->recordPartnerAct($action, $context, $resource, $id, 'denied', $status);

        return ['status' => $status, 'id' => 0, 'errors' => $errors];
    }
}
