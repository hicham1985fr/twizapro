<?php
/**
 * TWIZA Solidarity — the laboratory bench.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ELIGIBILITY IS A FILTER APPLIED HERE, BEFORE ANY POLICY IS ASKED       │
 * │  ANYTHING. A policy cannot admit a candidate, so "fairness let an       │
 * │  ineligible seller win" is structurally impossible rather than tested.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The order is the one the architecture review accepted:
 *
 *     ELIGIBILITY  (SSP-3A, via SimEligibility → OfferSupplyEligibility)
 *          ↓
 *     SERVEABILITY (quantity, capacity OR stock — never both)
 *          ↓
 *     POLICY       (fairness / reliability / load — chooses among survivors)
 *          ↓
 *     COMMIT       (state written HERE, once, never by a policy)
 *
 * NO PRODUCTION REACH. This class creates no cart, no order, no reservation,
 * no fulfilment and no row of any kind. It is guarded to CLI.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation;

use Twiza\Solidarity\Domain\Offer\OfferSupplyEligibility;
use Twiza\Solidarity\Simulation\Domain\AllocationDecision;
use Twiza\Solidarity\Simulation\Domain\SimDemand;
use Twiza\Solidarity\Simulation\Domain\SimEligibility;
use Twiza\Solidarity\Simulation\Domain\SimulationState;
use Twiza\Solidarity\Simulation\Policy\AllocationPolicyInterface;
use Twiza\Solidarity\Simulation\Policy\DeficitRoundRobinPolicy;

final class SimulationEngine
{
    /** @var string */
    private $runId;

    /** @var array<int, AllocationDecision> */
    private $decisions = [];

    /** Counted, and required to stay at zero by §30 of the brief. */
    private $eligibilityViolations = 0;

    /** Counted, and required to stay at zero. */
    private $capacityViolations = 0;

    public function __construct(string $runId)
    {
        SimulationGuard::assertAllowed();
        $this->runId = $runId;
    }

    /**
     * Run a demand stream through ONE policy against ONE state.
     *
     * The caller passes a CLONE. This method mutates what it is given, which
     * is why §18's counterfactual rule is enforced by `PolicyComparison`
     * rather than hoped for here.
     *
     * @param array<int, SimDemand> $demands
     */
    public function run(array $demands, AllocationPolicyInterface $policy, SimulationState $state): array
    {
        if ($policy instanceof DeficitRoundRobinPolicy) {
            /* Policy-local memory must not survive a run, or the second
               comparison inherits the first one's credit. */
            $policy->reset();
        }

        $this->decisions = [];
        $this->eligibilityViolations = 0;
        $this->capacityViolations = 0;

        foreach ($demands as $demand) {
            /* The clock is the demand's, never the wall's. */
            if ($demand->at > $state->clock()->now()) {
                $state->clock()->advanceSeconds($demand->at - $state->clock()->now());
            }

            $this->allocateOne($demand, $policy, $state);
        }

        return [
            'run_id' => $this->runId,
            'policy' => $policy->id(),
            'policy_version' => $policy->version(),
            'parameters' => $policy->parameters(),
            'decisions' => $this->decisions,
            'eligibility_violations' => $this->eligibilityViolations,
            'capacity_violations' => $this->capacityViolations,
        ];
    }

    private function allocateOne(SimDemand $demand, AllocationPolicyInterface $policy, SimulationState $state): void
    {
        $decision = new AllocationDecision(
            $this->runId,
            $demand->id,
            $policy->id(),
            $policy->version(),
            $policy->parameters(),
            $state->clock()->now(),
            OfferSupplyEligibility::VERSION
        );

        $productActive = $state->productIsActive($demand->productId);
        $candidates = [];

        foreach ($state->offersForProduct($demand->productId) as $offer) {
            $seller = $state->seller($offer->sellerId);

            if ($seller === null) {
                $decision->addCandidate($offer->sellerId, false, 'seller_unknown');

                continue;
            }

            /* ── STEP 1. THE CANONICAL RULE. Not a copy of it. ── */
            $verdict = SimEligibility::decide($seller, $offer, $productActive);

            if (!$verdict['eligible']) {
                $decision->addCandidate($seller->id, false, $verdict['reason']);

                continue;
            }

            /* ── STEP 2. Allocation-only constraints, AFTER SSP-3A. ── */
            $serve = $offer->canServe($demand->quantity);

            if (!$serve['ok']) {
                $decision->addCandidate($seller->id, false, $serve['reason']);

                continue;
            }

            $decision->addCandidate($seller->id, true, '', [
                'region' => $seller->region,
                'same_region' => $seller->region === $demand->customerRegion,
                'allocated_count' => $seller->allocatedCount,
                'allocated_value' => $seller->allocatedValue,
                'never_allocated' => $seller->hasNeverBeenAllocated(),
                'completion_ratio' => $seller->completionRatio,
                'on_time_ratio' => $seller->onTimeRatio,
                'open_workload' => $seller->openWorkload,
                'supply_mode' => $offer->supplyMode,
                'remaining_capacity' => $offer->remainingCapacity(),
                'physical_stock' => $offer->physicalStock,
            ]);

            $candidates[] = ['seller' => $seller->id, 'facts' => [], 'offer' => $offer];
        }

        if ($candidates === []) {
            $this->decisions[] = $decision;

            return;
        }

        /* ── STEP 3. The policy sees survivors only. ── */
        $forPolicy = [];

        foreach ($candidates as $c) {
            $forPolicy[] = ['seller' => $c['seller'], 'facts' => $c['facts']];
        }

        $choice = $policy->choose($forPolicy, $demand, $state);

        /* ── STEP 4. TRUST NOTHING. A policy that names a seller outside the
              candidate set is a defect, and it is caught here rather than
              corrupting the metrics. ── */
        $chosenOffer = null;

        foreach ($candidates as $c) {
            if ($c['seller'] === $choice['seller']) {
                $chosenOffer = $c['offer'];

                break;
            }
        }

        if ($chosenOffer === null) {
            ++$this->eligibilityViolations;
            $decision->selectionReason = 'POLICY RETURNED A NON-CANDIDATE: ' . (string) $choice['seller'];
            $this->decisions[] = $decision;

            return;
        }

        /* Re-check serveability after the choice: the constraint is the
           engine's, not the policy's, and this is the assertion that makes
           "capacity violations = 0" a measurement rather than a hope. */
        $recheck = $chosenOffer->canServe($demand->quantity);

        if (!$recheck['ok']) {
            ++$this->capacityViolations;
            $decision->selectionReason = 'CAPACITY VIOLATION: ' . $recheck['reason'];
            $this->decisions[] = $decision;

            return;
        }

        /* ── STEP 5. COMMIT. The engine writes history; policies never do. ── */
        $seller = $state->seller($choice['seller']);
        $chosenOffer->commit($demand->quantity);

        $seller->allocatedCount += 1;
        $seller->allocatedValue += $demand->value;
        $seller->lastAllocatedAt = $state->clock()->now();
        $seller->allocationLog[] = ['at' => $state->clock()->now(), 'value' => $demand->value];
        $seller->openWorkload += 1;

        $decision->selectedSeller = $choice['seller'];
        $decision->selectionReason = $choice['reason'];
        $decision->tieBreakReason = $choice['tie_break'];

        $this->decisions[] = $decision;
    }
}
