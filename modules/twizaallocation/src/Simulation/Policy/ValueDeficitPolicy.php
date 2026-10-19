<?php
/**
 * POLICY B — value deficit / fair share. EXPERIMENTAL.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FAIRNESS AS A STATE, NOT A TERM IN A SUM.                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Each eligible seller has an entitlement — its share of the value that has
 * been distributed among the sellers eligible for THIS demand. The seller
 * furthest below its entitlement goes next.
 *
 * WHY THE POOL IS THE CANDIDATE SET AND NOT THE WHOLE MARKETPLACE
 *
 * A rug seller and a bracelet seller never compete, so comparing their
 * turnover is the error the architecture review named in §12. Measuring the
 * deficit against the value distributed among *the sellers who were eligible
 * for this demand* makes the comparison local and honest, and it is why a
 * newcomer to a small pool catches up quickly while a newcomer to a crowded
 * one does not jump the whole queue.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Simulation\Policy;

use Twiza\Allocation\Simulation\Domain\SimDemand;
use Twiza\Allocation\Simulation\Domain\SimulationState;

final class ValueDeficitPolicy implements AllocationPolicyInterface
{
    public const VERSION = 'SIM_VALUE_DEFICIT_V1';

    /** EXPERIMENTAL — null means lifetime. */
    private $windowDays;

    /** EXPERIMENTAL — measure the deficit in value, or in allocation count. */
    private $useValue;

    public function __construct(?int $windowDays = null, bool $useValue = true)
    {
        $this->windowDays = $windowDays;
        $this->useValue = $useValue;
    }

    public function id(): string
    {
        return $this->useValue ? 'B_value_deficit' : 'B_count_deficit';
    }

    public function version(): string
    {
        return self::VERSION;
    }

    public function parameters(): array
    {
        return ['window_days' => $this->windowDays, 'use_value' => $this->useValue];
    }

    public function choose(array $candidates, SimDemand $demand, SimulationState $state): array
    {
        $now = $state->clock()->now();

        /* The pool is exactly the candidates, and the entitlement is an equal
           share of what the pool has already received. */
        $received = [];
        $poolTotal = 0.0;

        foreach ($candidates as $c) {
            $seller = $state->seller($c['seller']);
            $got = $this->useValue
                ? $seller->valueInWindow($now, $this->windowDays)
                : (float) $seller->allocationsInWindow($now, $this->windowDays);
            $received[$c['seller']] = $got;
            $poolTotal += $got;
        }

        $entitlement = count($candidates) > 0 ? $poolTotal / count($candidates) : 0.0;

        $best = null;
        $bestDeficit = null;
        $tie = '';

        foreach ($candidates as $c) {
            $deficit = $entitlement - $received[$c['seller']];

            if ($bestDeficit === null || $deficit > $bestDeficit + 0.000001) {
                $bestDeficit = $deficit;
                $best = $c['seller'];
                $tie = '';

                continue;
            }

            if (abs($deficit - $bestDeficit) <= 0.000001) {
                $tie = 'lowest_seller_id';

                if (strcmp($c['seller'], $best) < 0) {
                    $best = $c['seller'];
                }
            }
        }

        return [
            'seller' => $best,
            'reason' => sprintf('largest_deficit(%.4f of entitlement %.4f)', $bestDeficit, $entitlement),
            'tie_break' => $tie,
        ];
    }
}
