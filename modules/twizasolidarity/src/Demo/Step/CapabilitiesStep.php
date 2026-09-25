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
 * ONLY WHAT THE STORY NEEDS, AND THAT TURNED OUT TO BE ONE THING.
 * `describeFor()` lists every delegable capability this module knows, and
 * an approved, verified cooperative already holds almost all of them by
 * default — proposals, revisions, its own profile. The single capability
 * that must be granted deliberately is the right to declare a dispatch,
 * and this step grants it to two of the three.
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
        return 'The one permission that is not granted by default, on two cooperatives';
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
            /* ── AND NOTHING FOR C03, WHICH IS THE POINT ──────────────────
               C03 was first given the two OFFER REVISION capabilities, then
               the two PRODUCT PROPOSAL ones. Both pairs were no-ops, and
               measuring is the only reason that is known: every approved,
               verified cooperative already holds all four by DEFAULT. The
               ONE capability that is actually an override on this shop is
               `ts_stock_shipment:create` — three rows in the whole table,
               one of them the pilot's from 2026-08.

               So C03 is given nothing, and its inability to declare a
               dispatch is the contrast the capability screen exists to
               draw: two cooperatives that may send stock and one that may
               not, with the reason recorded beside each grant. A demo where
               every partner may do everything shows nothing about a
               permission model. */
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
