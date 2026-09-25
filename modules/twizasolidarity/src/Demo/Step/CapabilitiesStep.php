<?php
/**
 * TWIZA-DEMO-2026 · step 3b — the permissions the story needs, and no others.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS STEP EXISTS BECAUSE THE MODULE REFUSED ME.                       │
 * │                                                                        │
 * │  The shipments step called `CooperativeDispatchService::declare()` and │
 * │  got back `refused_no_capability`. That was not a defect — it is the   │
 * │  governance working exactly as its own comment says it should: the     │
 * │  capability is checked IN THE SERVICE, so no surface can reach the     │
 * │  write path without asking. A seeder that reacted by writing the       │
 * │  shipment row itself would have demonstrated a rule it had just        │
 * │  walked around.                                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ONLY WHAT THE STORY NEEDS. `describeFor()` lists every delegable
 * capability this module knows; this step enables four of them, on two
 * cooperatives, and leaves the rest at their default. A demo where every
 * partner may do everything shows nothing about a permission model.
 *
 * C03 IS GIVEN NOTHING BEYOND ITS DEFAULTS, deliberately: it is the new
 * cooperative, and the difference between it and the other two is what the
 * capability screen is for.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Capability\CapabilityAdministrationService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Capability\CapabilityOverride;
use Twiza\Solidarity\Domain\Capability\MarketplaceCapability;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;

final class CapabilitiesStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /** @var CapabilityAdministrationService */
    private $administration;

    /** @var CapabilityResolver */
    private $resolver;

    /** @var CooperativeRepository */
    private $cooperatives;

    public function __construct()
    {
        $this->administration = new CapabilityAdministrationService();
        $this->resolver = new CapabilityResolver();
        $this->cooperatives = new CooperativeRepository();
    }

    public function key(): string
    {
        return 'capabilities';
    }

    public function title(): string
    {
        return 'The four permissions the story needs, on two cooperatives';
    }

    /**
     * Who may do what.
     *
     * C01 and C02 dispatch stock, because the shipments step is about them.
     * C03 proposes a product and a revision, because that is its whole role
     * — and it may NOT dispatch, which is what makes the two visible as
     * different on the capability screen.
     *
     * @return array<int, array{cooperative: string, capability: string, why: string}>
     */
    public static function definitions(): array
    {
        return [
            ['cooperative' => 'DEMO-C01',
             'capability' => MarketplaceCapability::STOCK_DISPATCH_CREATE,
             'why' => 'declares the consignment that gets partially received'],
            ['cooperative' => 'DEMO-C02',
             'capability' => MarketplaceCapability::STOCK_DISPATCH_CREATE,
             'why' => 'declares the consignment that arrives intact'],
            ['cooperative' => 'DEMO-C03',
             'capability' => MarketplaceCapability::OFFER_REVISION_CREATE,
             'why' => 'asks TWIZA to change its terms'],
            ['cooperative' => 'DEMO-C03',
             'capability' => MarketplaceCapability::OFFER_REVISION_SUBMIT,
             'why' => 'and sends that request for review'],
        ];
    }

    public function existing(): array
    {
        $granted = [];
        $blocked = [];

        foreach (self::definitions() as $definition) {
            $id = $this->cooperativeIdFor((string) $definition['cooperative']);

            if ($id < 1) {
                $blocked[] = $definition['cooperative'] . ' does not exist yet';

                continue;
            }

            $effective = $this->resolver->effectiveFor($id, (string) $definition['capability']);

            if (!empty($effective['allowed'])) {
                $granted[] = $definition['cooperative'] . ':' . $definition['capability'];
            }
        }

        return ['granted' => $granted, 'count' => count($granted), 'blocked' => $blocked];
    }

    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        foreach (self::definitions() as $definition) {
            $mark = $definition['cooperative'] . ':' . $definition['capability'];

            if (in_array($mark, $state['granted'], true)) {
                continue;
            }

            if (in_array($definition['cooperative'] . ' does not exist yet', $state['blocked'], true)) {
                continue;
            }

            $plan[] = $definition['cooperative'] . ' — may ' . $definition['capability']
                . ', so it ' . $definition['why'];
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];

        foreach (self::definitions() as $definition) {
            $id = $this->cooperativeIdFor((string) $definition['cooperative']);

            if ($id < 1) {
                $refused[] = $definition['cooperative'] . ' — no cooperative; run the earlier steps first';

                continue;
            }

            $capability = (string) $definition['capability'];
            $effective = $this->resolver->effectiveFor($id, $capability);

            if (!empty($effective['allowed'])) {
                continue;
            }

            /* THE ADMINISTRATION SERVICE, which refuses a non-delegable
               capability and records both the grant and the refusal. Writing
               the override row directly would skip the audit that makes a
               permission answerable. */
            $result = $this->administration->set(self::EMPLOYEE, $id, $capability,
                CapabilityOverride::ENABLE, DemoSeedGuard::TOKEN . ' — ' . $definition['why']);

            if (empty($result['ok'])) {
                $refused[] = $definition['cooperative'] . ' — ' . $capability
                    . ': ' . (string) ($result['reason'] ?? 'refused');

                continue;
            }

            if (empty($result['effective'])) {
                /* Granted and still not allowed: something above the override
                   says no — a suspended cooperative, an unverified one. Said
                   out loud, because a silent « written » would be a lie. */
                $refused[] = $definition['cooperative'] . ' — ' . $capability
                    . ': the override was recorded but the capability is still not effective';

                continue;
            }

            $written[] = $definition['cooperative'] . ' — may now ' . $capability;
        }

        return ['written' => $written, 'refused' => $refused];
    }

    private function cooperativeIdFor(string $code): int
    {
        foreach (CooperativesStep::definitions() as $definition) {
            if ($definition['code'] !== $code) {
                continue;
            }

            return $this->cooperatives->idByExternalLink(
                DemoSeedGuard::TOKEN, $definition['external_id']);
        }

        return 0;
    }
}
