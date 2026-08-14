<?php
/**
 * TWIZA Solidarity — TWIZA changing what one vendor may do.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY METHOD REQUIRES AN EMPLOYEE ID AND REFUSES WITHOUT ONE. There   │
 * │  is no cooperative-facing entry point, and a test walks the front      │
 * │  controllers to prove none appears later (ADR-231).                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Capability;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Capability\CapabilityOverride;
use Twiza\Solidarity\Domain\Capability\MarketplaceCapability;
use Twiza\Solidarity\Infrastructure\Persistence\CapabilityRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SspAuditRepository;

final class CapabilityAdministrationService
{
    /** @var CapabilityRepository */
    private $repository;

    /** @var SspAuditService */
    private $audit;

    public function __construct(?CapabilityRepository $repository = null, ?SspAuditService $audit = null)
    {
        $this->repository = $repository ?: new CapabilityRepository();
        $this->audit = $audit ?: new SspAuditService();
    }

    /**
     * Set an override, or reset to marketplace default.
     *
     * @return array{ok: bool, reason: string, previous: string, effective: bool}
     */
    public function set(
        int $idEmployee,
        int $idCooperative,
        string $capability,
        string $state,
        ?string $reason = null
    ): array {
        $result = $this->repository->setOverride($idCooperative, $capability, $state, $idEmployee, $reason);

        $action = [
            CapabilityOverride::ENABLE => SspAuditAction::CAPABILITY_GRANTED,
            CapabilityOverride::DISABLE => SspAuditAction::CAPABILITY_REVOKED,
            CapabilityOverride::DEFAULT_STATE => SspAuditAction::CAPABILITY_RESET,
        ][$state] ?? SspAuditAction::CAPABILITY_REFUSED;

        if (!$result['ok']) {
            /* REFUSALS ARE RECORDED. An attempt to delegate something
               non-delegable is exactly the event somebody will ask about. */
            $this->audit->recordCapability(SspAuditAction::CAPABILITY_REFUSED, $idEmployee,
                $idCooperative, $capability, SspAuditRepository::OUTCOME_DENIED, $result['reason']);

            return array_merge($result, ['effective' => false]);
        }

        $this->audit->recordCapability($action, $idEmployee, $idCooperative, $capability,
            SspAuditRepository::OUTCOME_RECORDED,
            'from ' . $result['previous'] . ' to ' . $state . ($reason ? ' — ' . $reason : ''));

        $effective = (new CapabilityResolver($this->repository))
            ->effectiveFor($idCooperative, $capability);

        return array_merge($result, ['effective' => $effective['allowed']]);
    }

    /**
     * Everything an employee needs to see for one cooperative.
     *
     * @return array<int, array<string, mixed>>
     */
    public function describeFor(int $idCooperative): array
    {
        $resolver = new CapabilityResolver($this->repository);
        $rows = $resolver->describeFor($idCooperative);
        $stored = [];

        foreach ($this->repository->listFor($idCooperative) as $row) {
            $stored[(string) $row['capability']] = $row;
        }

        foreach ($rows as &$row) {
            $meta = $stored[$row['capability']] ?? null;
            $row['granted_by_employee'] = $meta === null ? 0 : (int) $meta['granted_by_employee'];
            $row['reason'] = $meta === null ? '' : (string) ($meta['reason'] ?? '');
            $row['updated_at'] = $meta === null ? '' : (string) $meta['updated_at'];
        }
        unset($row);

        return $rows;
    }

    /** @return string[] */
    public function nonDelegable(): array
    {
        return MarketplaceCapability::nonDelegable();
    }
}
