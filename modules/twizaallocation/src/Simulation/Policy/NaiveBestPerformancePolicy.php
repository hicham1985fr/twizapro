<?php
/**
 * POLICY E — naive best performance. EXPERIMENTAL CONTROL.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS THE CONTROL, NOT A CANDIDATE. It exists to make the feedback  │
 * │  loop visible: pick the best performer every time and watch what        │
 * │  happens to everybody else.                                            │
 * │                                                                        │
 * │  IT IS NOT THE RECOMMENDED TWIZA POLICY.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It is what a conventional marketplace does when it optimises delivery
 * performance alone, and the architecture review predicted concentration.
 * A prediction that is never measured is an opinion.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\Policy;

use Twiza\Solidarity\Simulation\Domain\SimDemand;
use Twiza\Solidarity\Simulation\Domain\SimulationState;

final class NaiveBestPerformancePolicy implements AllocationPolicyInterface
{
    public const VERSION = 'SIM_NAIVE_BEST_PERFORMANCE_V1';

    public function id(): string
    {
        return 'E_naive_best_performance';
    }

    public function version(): string
    {
        return self::VERSION;
    }

    public function parameters(): array
    {
        return ['control' => true, 'note' => 'CONTROL — demonstrates concentration, not a recommendation'];
    }

    public function choose(array $candidates, SimDemand $demand, SimulationState $state): array
    {
        $best = null;
        $bestScore = null;
        $tie = '';

        foreach ($candidates as $c) {
            $s = $state->seller($c['seller']);
            /* Performance only. No fairness term anywhere — that is the point. */
            $score = ($s->completionRatio * 0.5)
                + ($s->onTimeRatio * 0.5)
                - ($s->cancellationRatio * 0.25)
                - ($s->failedFulfilmentRatio * 0.25);

            if ($bestScore === null || $score > $bestScore + 0.000001) {
                $bestScore = $score;
                $best = $c['seller'];
                $tie = '';

                continue;
            }

            if (abs($score - $bestScore) <= 0.000001) {
                $tie = 'lowest_seller_id';

                if (strcmp($c['seller'], $best) < 0) {
                    $best = $c['seller'];
                }
            }
        }

        return [
            'seller' => $best,
            'reason' => sprintf('highest_performance_score(%.4f)', $bestScore),
            'tie_break' => $tie,
        ];
    }
}
