<?php
/**
 * TWIZA Solidarity — run a policy over a stream of opportunities, offline.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE POLICY NEVER MUTATES WHAT IT WAS GIVEN.                           │
 * │                                                                        │
 * │  History advances HERE, by building the next round's candidates from   │
 * │  the last round's result. If the policy could edit a candidate in      │
 * │  place, two policies compared over "the same" world would silently be  │
 * │  compared over different ones — and the second would inherit the       │
 * │  first's allocations while appearing to start clean.                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * No database, no clock, no randomness. The clock is a round counter, so a run
 * is reproducible to the byte and two runs of the same input can be compared
 * for equality rather than for resemblance.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\V1;

use Twiza\Solidarity\Simulation\SimulationGuard;

final class SimulationRun
{
    /** Stamped on every result so a report can never be read as a decision. */
    public const BANNER = SimulationGuard::BANNER;

    /**
     * @param AllocationCandidate[]    $world        the starting cooperatives
     * @param AllocationOpportunity[]  $stream       demands, in order
     * @param object                   $policy       anything with choose() and identity()
     * @param callable|null            $eligibleFor  which cooperatives may serve an opportunity
     *
     * @return array<string,mixed>
     */
    public static function run(
        array $world,
        array $stream,
        $policy,
        ?callable $eligibleFor = null
    ): array {
        SimulationGuard::assertAllowed();

        /* A defensive copy of the world. The caller keeps its own array intact
           so the same world can be handed to the next policy unchanged. */
        $state = [];

        foreach ($world as $c) {
            $state[$c->cooperativeId] = $c;
        }

        $decisions = [];
        $round = 0;

        foreach ($stream as $opportunity) {
            ++$round;

            $candidates = [];

            foreach ($state as $c) {
                if ($eligibleFor === null || $eligibleFor($c, $opportunity)) {
                    $candidates[] = $c;
                }
            }

            /* Exposure is recorded for everyone who COULD have served this
               demand, whether or not they won it. That is what makes the
               fairness deficit an exposure-normalised quantity rather than a
               popularity count. */
            $eligibleIds = [];

            foreach ($candidates as $c) {
                $eligibleIds[] = $c->cooperativeId;
                $state[$c->cooperativeId] = $state[$c->cooperativeId]->withEligibleOpportunity();
            }

            /* The policy sees the PRE-EXPOSURE snapshot of this round, because
               being considered for this very opportunity is not evidence about
               how this opportunity should be allocated. */
            $result = $policy->choose($candidates, $opportunity);
            $winner = $result['winner'];

            $decisions[] = [
                'round' => $round,
                'opportunity' => $opportunity->key,
                'eligible' => $eligibleIds,
                'winner' => $winner === null ? null : $winner->cooperativeId,
                'reasons' => $result['reasons'],
                'trace' => $result['trace'] ?? [],
                'winner_locality' => $winner === null
                    ? null : LocalityLadder::label(LocalityLadder::rank($winner, $opportunity)),
                'winner_covers_demand' => $winner !== null
                    && $winner->sellableQuantity->isComparable()
                    && (int) $winner->sellableQuantity->value() >= max(1, $opportunity->quantity),
                'winner_lead_time' => $winner !== null && $winner->declaredLeadTimeDays->isComparable()
                    ? (int) $winner->declaredLeadTimeDays->value() : null,
            ];

            if ($winner !== null) {
                $state[$winner->cooperativeId] =
                    $state[$winner->cooperativeId]->withAllocation($round);
            }
        }

        return [
            'banner' => self::BANNER,
            'policy' => $policy->identity(),
            'parameters' => $policy->parameters(),
            'decisions' => $decisions,
            'fairness' => FairnessMetrics::compute($decisions),
            'locality' => FairnessMetrics::locality($decisions),
        ];
    }

    /**
     * Run several policies over the SAME untouched world (§12).
     *
     * Each gets its own copy, taken here, so policy B cannot inherit the
     * history policy A produced. Making that structurally impossible is worth
     * more than remembering not to do it.
     *
     * @param AllocationCandidate[]   $world
     * @param AllocationOpportunity[] $stream
     * @param array<string,object>    $policies
     *
     * @return array<string,array<string,mixed>>
     */
    public static function compare(array $world, array $stream, array $policies, ?callable $eligibleFor = null): array
    {
        $out = [];

        foreach ($policies as $label => $policy) {
            $fresh = [];

            foreach ($world as $c) {
                $fresh[] = clone $c;
            }

            $out[$label] = self::run($fresh, $stream, $policy, $eligibleFor);
        }

        return $out;
    }
}
