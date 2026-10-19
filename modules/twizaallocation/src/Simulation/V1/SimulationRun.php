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

namespace Twiza\Allocation\Simulation\V1;

use Twiza\Allocation\Domain\Policy\V1\AllocationCandidate;
use Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity;
use Twiza\Allocation\Domain\Policy\V1\FeatureValue;
use Twiza\Allocation\Domain\Policy\V1\LocalityLadder;

use Twiza\Allocation\Simulation\SimulationGuard;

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
    /**
     * @param int|null $fairnessWindow rounds of history the policy may see;
     *                                 null means LIFETIME (owner decision E7)
     */
    public static function run(
        array $world,
        array $stream,
        $policy,
        ?callable $eligibleFor = null,
        ?int $fairnessWindow = null
    ): array {
        SimulationGuard::assertAllowed();

        /* ┌──────────────────────────────────────────────────────────────┐
           │  WHAT A ROLLING WINDOW ACTUALLY MEANS HERE.                  │
           │                                                              │
           │  Under a window of N, the counters the policy reads are      │
           │  rebuilt from the last N ROUNDS OF THIS RUN, and the seeded  │
           │  history each candidate arrived with is DISCARDED — because  │
           │  a seed represents everything that happened before the run   │
           │  began, which is precisely what a window is meant to forget. │
           │                                                              │
           │  Lifetime keeps the seed, which is why the two disagree most │
           │  sharply on a world that starts unequal.                     │
           └──────────────────────────────────────────────────────────────┘ */
        $windowed = $fairnessWindow !== null;
        $history = [];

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
            $result = $policy->choose(
                $windowed ? self::withinWindow($candidates, $history, $round, $fairnessWindow) : $candidates,
                $opportunity);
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

            foreach ($eligibleIds as $id) {
                $history[] = ['round' => $round, 'cooperative' => $id,
                    'won' => $winner !== null && $winner->cooperativeId === $id];
            }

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
     * Rebuild each candidate's counters from the last N rounds only.
     *
     * @param AllocationCandidate[]          $candidates
     * @param array<int,array<string,mixed>> $history
     *
     * @return AllocationCandidate[]
     */
    private static function withinWindow(array $candidates, array $history, int $round, int $window): array
    {
        $from = $round - $window;
        $assignments = [];
        $exposure = [];
        $lastWin = [];

        foreach ($history as $h) {
            if ($h['round'] <= $from) {
                continue;
            }

            $id = $h['cooperative'];
            $exposure[$id] = ($exposure[$id] ?? 0) + 1;

            if ($h['won']) {
                $assignments[$id] = ($assignments[$id] ?? 0) + 1;
                $lastWin[$id] = $h['round'];
            }
        }

        $out = [];

        foreach ($candidates as $c) {
            $id = $c->cooperativeId;
            $clone = clone $c;
            $clone->assignments = ($assignments[$id] ?? 0) === 0
                ? FeatureValue::governedZero() : FeatureValue::measured($assignments[$id]);
            $clone->eligibleOpportunities = ($exposure[$id] ?? 0) === 0
                ? FeatureValue::governedZero() : FeatureValue::measured($exposure[$id]);
            /* Outside the window there is no allocation to be recent about, so
               the tie stage abstains rather than reading a forgotten date. */
            $clone->lastAllocatedAt = isset($lastWin[$id])
                ? FeatureValue::measured($lastWin[$id]) : FeatureValue::abstain();
            $out[] = $clone;
        }

        return $out;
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
