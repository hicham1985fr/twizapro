<?php
/**
 * TWIZA Solidarity — the counterfactual.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  §18 OF THE BRIEF, ENFORCED STRUCTURALLY: every policy runs against an  │
 * │  EXACT CLONE of the same baseline, over the SAME demand stream.         │
 * │                                                                        │
 * │  Policy B must never inherit history Policy A produced, and the way to  │
 * │  guarantee that is to make it impossible to pass the same state twice   │
 * │  rather than to remember not to.                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Simulation;

use Twiza\Allocation\Simulation\Domain\SimulationState;
use Twiza\Allocation\Simulation\Policy\AllocationPolicyInterface;

final class PolicyComparison
{
    /**
     * @param array<int, \Twiza\Allocation\Simulation\Domain\SimDemand> $demands
     * @param array<int, AllocationPolicyInterface>                     $policies
     *
     * @return array<string, mixed>
     */
    public static function run(
        string $runId,
        SimulationState $baseline,
        array $demands,
        array $policies
    ): array {
        SimulationGuard::assertAllowed();

        $results = [];

        foreach ($policies as $policy) {
            /* THE CLONE IS TAKEN HERE, PER POLICY. The baseline itself is
               never passed to an engine, so it cannot be mutated by one. */
            $state = $baseline->copy();
            $engine = new SimulationEngine($runId . ':' . $policy->id());
            $run = $engine->run($demands, $policy, $state);

            $results[$policy->id()] = [
                'policy' => $policy->id(),
                'version' => $policy->version(),
                'parameters' => $policy->parameters(),
                'eligibility_violations' => $run['eligibility_violations'],
                'capacity_violations' => $run['capacity_violations'],
                'metrics' => SimulationMetrics::compute($run['decisions'], $state, $baseline),
                'decisions' => $run['decisions'],
            ];
        }

        return [
            'run_id' => $runId,
            'banner' => SimulationGuard::BANNER,
            'demands' => count($demands),
            'policies' => array_keys($results),
            'results' => $results,
        ];
    }
}
