<?php
/**
 * POLICY A — least served. EXPERIMENTAL.
 *
 * The simplest possible fairness statement: whoever has received fewest
 * allocations in the window goes next.
 *
 * WHAT IT IS BLIND TO, DELIBERATELY: value. A seller given ten 100-MAD
 * bracelets looks identically served to one given ten 4 000-MAD rugs, which
 * is the objection the architecture review raised in §12 and which Policy B
 * exists to test against.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\Policy;

use Twiza\Solidarity\Simulation\Domain\SimDemand;
use Twiza\Solidarity\Simulation\Domain\SimulationState;

final class LeastServedPolicy implements AllocationPolicyInterface
{
    public const VERSION = 'SIM_LEAST_SERVED_V1';

    /** EXPERIMENTAL — null means lifetime. */
    private $windowDays;

    public function __construct(?int $windowDays = null)
    {
        $this->windowDays = $windowDays;
    }

    public function id(): string
    {
        return 'A_least_served';
    }

    public function version(): string
    {
        return self::VERSION;
    }

    public function parameters(): array
    {
        return ['window_days' => $this->windowDays];
    }

    public function choose(array $candidates, SimDemand $demand, SimulationState $state): array
    {
        $now = $state->clock()->now();
        $best = null;
        $bestCount = null;
        $tie = '';

        foreach ($candidates as $c) {
            $seller = $state->seller($c['seller']);
            $count = $seller->allocationsInWindow($now, $this->windowDays);

            if ($bestCount === null || $count < $bestCount) {
                $bestCount = $count;
                $best = $c['seller'];
                $tie = '';

                continue;
            }

            /* DETERMINISTIC TIE-BREAK: lowest seller id. A total order, because
               PHP's sort is not stable and "whichever came first" is not a
               reason anybody can be told (ADR-122). */
            if ($count === $bestCount && strcmp($c['seller'], $best) < 0) {
                $best = $c['seller'];
                $tie = 'lowest_seller_id';
            } elseif ($count === $bestCount) {
                $tie = 'lowest_seller_id';
            }
        }

        return [
            'seller' => $best,
            'reason' => 'fewest_allocations_in_window(' . $bestCount . ')',
            'tie_break' => $tie,
        ];
    }
}
