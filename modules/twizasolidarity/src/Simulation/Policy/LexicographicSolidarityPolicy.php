<?php
/**
 * POLICY D — lexicographic solidarity. EXPERIMENTAL.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS ORDERING IS A HYPOTHESIS. IT IS NOT OWNER-APPROVED POLICY.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Tiers, compared in order, first difference wins:
 *
 *   1. reliability GATE   — below the floor, not a candidate at all
 *   2. newcomer / zero-opportunity
 *   3. locality           — customer region first
 *   4. fairness deficit   — bucketed, so small differences do not thrash
 *   5. reliability        — BOUNDED, as a band, never a multiplier
 *   6. workload           — lighter load first
 *   7. deterministic tie-break
 *
 * WHY TIERS RATHER THAN A WEIGHTED SUM
 *
 * Every step is a sentence a seller can be told: "someone in the customer's
 * region who had never received an order was ahead of you." A weighted score
 * can only say "0.72 against 0.68", which is not an explanation, and the
 * architecture review made explainability a requirement rather than a
 * preference.
 *
 * WHY RELIABILITY IS A GATE AND A BAND AND NEVER A MULTIPLIER
 *
 * A multiplier compounds: more orders → more history → higher rank → more
 * orders. Policy E exists in this experiment to show that happening.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\Policy;

use Twiza\Solidarity\Simulation\Domain\SimDemand;
use Twiza\Solidarity\Simulation\Domain\SimulationState;

final class LexicographicSolidarityPolicy implements AllocationPolicyInterface
{
    public const VERSION = 'SIM_LEXICOGRAPHIC_SOLIDARITY_V1';

    /** EXPERIMENTAL — completion ratio below this is a hard gate. */
    private $reliabilityFloor;

    /** EXPERIMENTAL — reliability is compared in bands this wide, not as a raw number. */
    private $reliabilityBand;

    /** EXPERIMENTAL — deficits within this fraction of the pool mean are treated as equal. */
    private $deficitBucket;

    /** EXPERIMENTAL — null means lifetime. */
    private $windowDays;

    /** EXPERIMENTAL — whether the locality tier is consulted at all. */
    private $localityEnabled;

    public function __construct(
        float $reliabilityFloor = 0.5,
        float $reliabilityBand = 0.1,
        float $deficitBucket = 0.1,
        ?int $windowDays = null,
        bool $localityEnabled = true
    ) {
        $this->reliabilityFloor = $reliabilityFloor;
        $this->reliabilityBand = $reliabilityBand;
        $this->deficitBucket = $deficitBucket;
        $this->windowDays = $windowDays;
        $this->localityEnabled = $localityEnabled;
    }

    public function id(): string
    {
        return $this->localityEnabled ? 'D_lexicographic' : 'D_lexicographic_no_locality';
    }

    public function version(): string
    {
        return self::VERSION;
    }

    public function parameters(): array
    {
        return [
            'reliability_floor' => $this->reliabilityFloor,
            'reliability_band' => $this->reliabilityBand,
            'deficit_bucket' => $this->deficitBucket,
            'window_days' => $this->windowDays,
            'locality_enabled' => $this->localityEnabled,
        ];
    }

    public function choose(array $candidates, SimDemand $demand, SimulationState $state): array
    {
        $now = $state->clock()->now();

        /* TIER 1 — the reliability gate. Applied first, and if it would empty
           the field it is not applied at all: refusing every candidate would
           deny the customer rather than protect them. */
        $gated = [];

        foreach ($candidates as $c) {
            if ($state->seller($c['seller'])->completionRatio >= $this->reliabilityFloor) {
                $gated[] = $c;
            }
        }

        $pool = $gated !== [] ? $gated : $candidates;
        $gateApplied = $gated !== [] && count($gated) < count($candidates);

        /* The pool's mean receipt, for the deficit tier. */
        $poolTotal = 0.0;

        foreach ($pool as $c) {
            $poolTotal += $state->seller($c['seller'])->valueInWindow($now, $this->windowDays);
        }

        $mean = count($pool) > 0 ? $poolTotal / count($pool) : 0.0;
        $bucketSize = max(1.0, abs($mean) * $this->deficitBucket);

        $keyed = [];

        foreach ($pool as $c) {
            $s = $state->seller($c['seller']);
            $deficit = $mean - $s->valueInWindow($now, $this->windowDays);

            $keyed[] = [
                'seller' => $c['seller'],
                /* 2 — newcomer first: 0 sorts before 1. */
                'newcomer' => $s->hasNeverBeenAllocated() ? 0 : 1,
                /* 3 — locality: same region first, and switchable off because
                       real geography cannot support this tier yet. */
                'locality' => ($this->localityEnabled && $s->region === $demand->customerRegion) ? 0 : 1,
                /* 4 — deficit, BUCKETED: negated so a larger deficit sorts first. */
                'deficit_bucket' => -1 * (int) floor($deficit / $bucketSize),
                /* 5 — reliability, BANDED and bounded: negated so a better band sorts first. */
                'reliability_band' => -1 * (int) floor($s->completionRatio / $this->reliabilityBand),
                /* 6 — lighter workload first. */
                'workload' => $s->openWorkload,
            ];
        }

        usort($keyed, static function (array $a, array $b) {
            foreach (['newcomer', 'locality', 'deficit_bucket', 'reliability_band', 'workload'] as $k) {
                if ($a[$k] !== $b[$k]) {
                    return $a[$k] <=> $b[$k];
                }
            }

            /* 7 — TOTAL comparator. Without this last key the sort is not a
                   function of the input and replay breaks. */
            return strcmp($a['seller'], $b['seller']);
        });

        $winner = $keyed[0];
        $tie = '';

        if (count($keyed) > 1) {
            $second = $keyed[1];
            $same = true;

            foreach (['newcomer', 'locality', 'deficit_bucket', 'reliability_band', 'workload'] as $k) {
                if ($winner[$k] !== $second[$k]) {
                    $same = false;

                    break;
                }
            }

            if ($same) {
                $tie = 'lowest_seller_id';
            }
        }

        $reason = sprintf(
            'tiers(newcomer=%d, locality=%d, deficit_bucket=%d, reliability_band=%d, workload=%d)%s',
            $winner['newcomer'], $winner['locality'], $winner['deficit_bucket'],
            $winner['reliability_band'], $winner['workload'],
            $gateApplied ? ' [reliability gate removed ' . (count($candidates) - count($pool)) . ']' : ''
        );

        return ['seller' => $winner['seller'], 'reason' => $reason, 'tie_break' => $tie];
    }
}
