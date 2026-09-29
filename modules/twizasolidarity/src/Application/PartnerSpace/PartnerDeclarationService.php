<?php
/**
 * TWIZA Solidarity — a partner declares a conflict of interest, or that it
 * has none (ADR-301).
 *
 * Through the same gate as the profile — the marketplace capability AND the
 * access policy on the partner's own record — because a declaration is the
 * partner speaking about itself, like its telephone number, and unlike a
 * negotiating position it is not the owner's alone.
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
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Domain\PartnerSpace\DeclarationType;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerDeclarationRepository;

final class PartnerDeclarationService
{
    public const STATEMENT_MIN = 10;
    public const STATEMENT_MAX = 2000;

    public const REFUSED_NOT_PERMITTED = 'not_permitted';
    public const REFUSED_STATEMENT = 'statement_needed';
    public const REFUSED_WRITE = 'write_failed';

    /** @var PartnerDeclarationRepository */
    private $declarations;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?PartnerDeclarationRepository $declarations = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->declarations = $declarations ?: new PartnerDeclarationRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * « No conflict », or a conflict and what it is. A conflict declared
     * without a word about it tells TWIZA nothing, so it is refused.
     *
     * @return array{ok: bool, reason: string, id: int}
     */
    public function declare(CooperativeContext $context, bool $hasConflict, string $statement): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);
        $gate = $id > 0
            ? $this->capabilities->may($context, OwnedResource::COOPERATIVE, CooperativeAction::EDIT, $id)
            : ['allowed' => false];

        if (!$gate['allowed']) {
            return $this->refuse($context, self::REFUSED_NOT_PERMITTED);
        }

        $statement = MessageRules::clean($statement);
        $length = mb_strlen($statement);

        if (($hasConflict && $length < self::STATEMENT_MIN) || $length > self::STATEMENT_MAX) {
            return $this->refuse($context, self::REFUSED_STATEMENT);
        }

        $row = $this->declarations->record($id, DeclarationType::CONFLICT_OF_INTEREST, $hasConflict,
            $statement, $context->idCustomer());

        if ($row < 1) {
            return $this->refuse($context, self::REFUSED_WRITE);
        }

        $this->audit->recordPartnerAct(SspAuditAction::DECLARATION_RECORDED, $context,
            OwnedResource::COOPERATIVE, $row, 'granted', $hasConflict ? 'conflict' : 'none');

        return ['ok' => true, 'reason' => '', 'id' => $row];
    }

    /** @return array<int, array<string, mixed>> */
    public function history(CooperativeContext $context): array
    {
        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1 || !CooperativeAccessPolicy::mayRead($context, OwnedResource::COOPERATIVE, $id)['allowed']) {
            return [];
        }

        return $this->declarations->historyOf($id);
    }

    /** @return array{ok: bool, reason: string, id: int} */
    private function refuse(CooperativeContext $context, string $reason): array
    {
        /* Recorded as a refused PROFILE act: « declaration recorded — refused »
           would say two opposite things on one line of the partner's log. */
        $this->audit->recordPartnerAct(SspAuditAction::PROFILE_REFUSED, $context,
            OwnedResource::COOPERATIVE, 0, 'denied', 'declaration:' . $reason);

        return ['ok' => false, 'reason' => $reason, 'id' => 0];
    }
}
