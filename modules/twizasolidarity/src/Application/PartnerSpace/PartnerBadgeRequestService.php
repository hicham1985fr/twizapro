<?php
/**
 * TWIZA Solidarity — a partner asks for a badge from its space (owner, 2026-10-11).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE SPACE ASKS; TWIZABADGES KEEPS THE REQUEST; AN EMPLOYEE DECIDES.   │
 * │                                                                        │
 * │  « يختار الشريك الشارة من مكان ما في مساحته الخاصة مخصصة لإرسال طلب    │
 * │  الحصول عليها … من لائحة شارات محددة يتم تغذيتها من طرف الإدارة ».     │
 * │  This class says WHICH partner is asking — the one the session         │
 * │  resolved, never one named by the form — and whether this member may   │
 * │  speak for it (the same grant as editing the partner's profile). What  │
 * │  a request must hold, and what granting it does, is twizabadges'.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Without twizabadges the section shows nothing to ask for, and every
 * request is refused as « not available ».
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\PartnerSpace;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Infrastructure\Badges\BadgesModule;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerBadgeRequestService
{
    /** How twizabadges names a partner holder. */
    public const HOLDER = 'cooperative';

    public const OK = 'ok';
    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_UNAVAILABLE = 'unavailable';

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(?CapabilityResolver $capabilities = null, ?SspAuditService $audit = null)
    {
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** May this member ask in the partner's name? The grant that edits its profile. */
    public function mayAsk(CooperativeContext $context): bool
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        return $id > 0 && !empty($this->capabilities->may($context, OwnedResource::COOPERATIVE, CooperativeAction::EDIT, $id)['allowed']);
    }

    /**
     * The section: the partner's badges and where each stands, the badges it
     * may ask for (with what blocks asking for one now), its requests, and the
     * chosen badge's form.
     *
     * @return array<string, mixed>
     */
    public function view(CooperativeContext $context, int $idLang, int $chosen): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);
        $empty = ['available' => false, 'may_ask' => false, 'held' => [], 'requestable' => [], 'requests' => [], 'chosen' => null, 'loaded' => true];

        if ($id < 1 || !BadgesModule::available() || !class_exists('\\Twiza\\Badges\\Application\\BadgeRequestService')
            || !CooperativeAccessPolicy::mayRead($context, OwnedResource::COOPERATIVE, $id)['allowed']) {
            return $empty;
        }

        try {
            $service = new \Twiza\Badges\Application\BadgeRequestService();
            $held = (new \Twiza\Badges\Application\BadgeDisplayService())->statusOn(self::HOLDER, $id, $idLang);
            $requests = $service->list($idLang, self::HOLDER, $id, [], 50);
            $requestable = $service->requestableFor(self::HOLDER, $idLang);
        } catch (\Throwable $e) {
            return $empty;
        }

        $waiting = [];

        foreach ($requests as $request) {
            if ((string) $request['status'] === 'pending') {
                $waiting[(int) $request['id_ts_badge']] = true;
            }
        }

        foreach ($requestable as $idBadge => &$badge) {
            $badge['state'] = isset($waiting[$idBadge]) ? 'pending'
                : ($service->holds($idBadge, self::HOLDER, $id) ? 'held' : 'open');
        }
        unset($badge);

        $chosenBadge = isset($requestable[$chosen]) && $requestable[$chosen]['state'] === 'open' ? $requestable[$chosen] : null;

        return [
            'available' => true,
            'may_ask' => $this->mayAsk($context),
            'held' => $held,
            'requestable' => array_values($requestable),
            'requests' => $requests,
            'chosen' => $chosenBadge,
            'loaded' => true,
        ];
    }

    /**
     * @param array<string, string>                        $common
     * @param array<int, string>                           $values
     * @param array<int, array{tmp: string, name: string}> $uploads
     *
     * @return array{status: string, id: int, errors: array<int, array{code: string, field: int, box: string}>}
     */
    public function submit(CooperativeContext $context, int $idLang, int $idBadge, array $common, array $values, array $uploads): array
    {
        if (!$this->mayAsk($context)) {
            return $this->refused($context, self::REFUSED_NOT_PERMITTED);
        }

        if (!BadgesModule::available() || !class_exists('\\Twiza\\Badges\\Application\\BadgeRequestService')) {
            return $this->refused($context, self::REFUSED_UNAVAILABLE);
        }

        $id = CooperativeAccessPolicy::scopeValue($context);
        $result = (new \Twiza\Badges\Application\BadgeRequestService())
            ->submit(self::HOLDER, $id, $idBadge, $common, $values, $uploads, $context->idCustomer(), $idLang);

        if ($result['status'] !== \Twiza\Badges\Application\BadgeRequestService::OK) {
            $this->audit->recordPartnerAct(SspAuditAction::BADGE_REQUEST_REFUSED, $context,
                OwnedResource::COOPERATIVE, $id, 'denied', 'badge:' . $idBadge . ':' . $result['status']);

            return $result;
        }

        $this->audit->recordPartnerAct(SspAuditAction::BADGE_REQUESTED, $context,
            OwnedResource::COOPERATIVE, (int) $result['id'], 'granted', 'badge:' . $idBadge);

        return $result;
    }

    public function withdraw(CooperativeContext $context, int $idRequest): bool
    {
        if (!$this->mayAsk($context) || !BadgesModule::available()
            || !class_exists('\\Twiza\\Badges\\Application\\BadgeRequestService')) {
            return false;
        }

        $ok = (new \Twiza\Badges\Application\BadgeRequestService())
            ->withdraw(self::HOLDER, CooperativeAccessPolicy::scopeValue($context), $idRequest);

        if ($ok) {
            $this->audit->recordPartnerAct(SspAuditAction::BADGE_REQUEST_WITHDRAWN, $context,
                OwnedResource::COOPERATIVE, $idRequest, 'granted', '');
        }

        return $ok;
    }

    /** @return array{status: string, id: int, errors: array<int, mixed>} */
    private function refused(CooperativeContext $context, string $reason): array
    {
        $this->audit->recordPartnerAct(SspAuditAction::BADGE_REQUEST_REFUSED, $context,
            OwnedResource::COOPERATIVE, 0, 'denied', $reason);

        return ['status' => $reason, 'id' => 0, 'errors' => []];
    }
}
