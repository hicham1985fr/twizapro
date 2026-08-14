<?php
/**
 * TWIZA Solidarity — the one place effective authorization is decided.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ORDER, AND WHY IT IS THIS ORDER:                                  │
 * │                                                                        │
 * │   1. capability known?            unknown → refuse, always             │
 * │   2. marketplace default + override                                    │
 * │   3. non-delegable guard          an ENABLE row cannot beat it         │
 * │   4. CooperativeAccessPolicy::mayPerform()                             │
 * │        — which is membership, governance status, role, action AND      │
 * │          row ownership, unchanged since SSP-1/SSP-3B                   │
 * │                                                                        │
 * │  THE CAPABILITY LAYER IS A CONJUNCTION, NEVER A SUBSTITUTE. It runs    │
 * │  BEFORE the existing policy and cannot skip it, so an ENABLE can       │
 * │  never buy an operator an owner-only act, and never reaches across a   │
 * │  tenant boundary (ADR-231).                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Capability;

use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Capability\CapabilityOverride;
use Twiza\Solidarity\Domain\Capability\MarketplaceCapability;
use Twiza\Solidarity\Infrastructure\Persistence\CapabilityRepository;

final class CapabilityResolver
{
    public const VERSION = 'CAPABILITY_RESOLUTION_V1';

    public const REFUSED_UNKNOWN_CAPABILITY = 'capability_unknown';
    public const REFUSED_MARKETPLACE_DEFAULT = 'capability_not_granted_by_marketplace';
    public const REFUSED_OVERRIDE_DISABLED = 'capability_disabled_for_cooperative';
    public const REFUSED_NOT_DELEGABLE = 'capability_not_delegable';

    /** @var CapabilityRepository */
    private $repository;

    public function __construct(?CapabilityRepository $repository = null)
    {
        $this->repository = $repository ?: new CapabilityRepository();
    }

    /**
     * Is this capability effective for this cooperative, ignoring the user?
     *
     * The MARKETPLACE half of the question. It says nothing about who is
     * asking, which is why it can never be the whole answer.
     *
     * @return array{allowed: bool, reason: string, source: string}
     */
    public function effectiveFor(int $idCooperative, string $capability): array
    {
        if (!MarketplaceCapability::isKnown($capability)) {
            return ['allowed' => false, 'reason' => self::REFUSED_UNKNOWN_CAPABILITY, 'source' => 'unknown'];
        }

        $override = $idCooperative > 0
            ? $this->repository->overrideFor($idCooperative, $capability)
            : null;

        $default = MarketplaceCapability::defaultFor($capability);

        if ($override === CapabilityOverride::DISABLE) {
            return ['allowed' => false, 'reason' => self::REFUSED_OVERRIDE_DISABLED, 'source' => 'override'];
        }

        if ($override === CapabilityOverride::ENABLE) {
            if (!MarketplaceCapability::isDelegable($capability)) {
                /* A row that should never have been written, refused at read
                   time as well as at write time. */
                return ['allowed' => false, 'reason' => self::REFUSED_NOT_DELEGABLE, 'source' => 'override'];
            }

            return ['allowed' => true, 'reason' => '', 'source' => 'override'];
        }

        if (!$default) {
            return ['allowed' => false, 'reason' => self::REFUSED_MARKETPLACE_DEFAULT, 'source' => 'default'];
        }

        return ['allowed' => true, 'reason' => '', 'source' => 'default'];
    }

    /**
     * The whole question: marketplace, THEN the policy that already existed.
     *
     * @return array{allowed: bool, reason: string, source: string}
     */
    public function may(
        CooperativeContext $context,
        string $resourceType,
        string $action,
        int $rowOwnerId
    ): array {
        $capability = MarketplaceCapability::key($resourceType, $action);

        /* ── 1–3. The marketplace half. ── */
        $marketplace = $this->effectiveFor($context->idCooperative(), $capability);

        if (!$marketplace['allowed']) {
            return $marketplace;
        }

        /* ── 4. EVERYTHING SSP-1 AND SSP-3B ALREADY DECIDED, unchanged.
              Membership, governance status, role, action and row ownership
              all live here, and a granted capability does not skip one of
              them — this is a conjunction. ── */
        $policy = CooperativeAccessPolicy::mayPerform($context, $resourceType, $action, $rowOwnerId);

        if (!$policy['allowed']) {
            return ['allowed' => false, 'reason' => $policy['reason'], 'source' => 'policy'];
        }

        return ['allowed' => true, 'reason' => '', 'source' => 'granted'];
    }

    /**
     * Every capability's effective state for one cooperative — for the Back
     * Office, and for a cooperative to be shown what it may do in words.
     *
     * @return array<int, array<string, mixed>>
     */
    public function describeFor(int $idCooperative): array
    {
        $overrides = $idCooperative > 0 ? $this->repository->overridesFor($idCooperative) : [];
        $out = [];

        foreach (MarketplaceCapability::all() as $capability) {
            $override = $overrides[$capability] ?? null;
            $effective = $this->effectiveFor($idCooperative, $capability);

            $out[] = [
                'capability' => $capability,
                'default' => MarketplaceCapability::defaultFor($capability),
                'override' => $override ?? CapabilityOverride::DEFAULT_STATE,
                'effective' => $effective['allowed'],
                'source' => $effective['source'],
                'delegable' => MarketplaceCapability::isDelegable($capability),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'order' => ['capability_known', 'marketplace_default', 'cooperative_override',
                'non_delegable_guard', 'access_policy(membership,status,role,action,ownership)'],
            'fails_closed_on' => ['unknown capability', 'unknown resource', 'unknown action',
                'inactive membership', 'foreign row', 'non-delegable enable'],
        ];
    }
}
