<?php
/**
 * TWIZA Solidarity — what the experiment measured.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FAIRNESS OF OPPORTUNITY AND FAIRNESS OF ECONOMIC VALUE ARE COMPUTED    │
 * │  SEPARATELY, BECAUSE THEY ARE NOT THE SAME THING AND A POLICY CAN BE   │
 * │  GOOD AT ONE WHILE BEING BAD AT THE OTHER.                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ON GINI, AND WHY IT IS NOT THE HEADLINE
 *
 * Gini is undefined for one seller and unstable below about five, which is
 * exactly the range TWIZA will operate in for a long time. It is reported,
 * flagged, and never used alone. Jain's index is bounded 1/n…1 and stable at
 * small n, so it carries the comparison; "percentage of sellers with zero
 * opportunity" carries the part nobody can misread.
 *
 * NO METRIC HERE IS THE BUSINESS DEFINITION OF FAIRNESS. That is a governance
 * decision the owner has not made.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation;

use Twiza\Solidarity\Simulation\Domain\AllocationDecision;
use Twiza\Solidarity\Simulation\Domain\SimulationState;

final class SimulationMetrics
{
    /**
     * @param array<int, AllocationDecision> $decisions
     *
     * @return array<string, mixed>
     */
    public static function compute(array $decisions, SimulationState $state, SimulationState $baseline): array
    {
        $sellers = $state->sellers();
        $counts = [];
        $values = [];

        foreach ($sellers as $id => $s) {
            $counts[$id] = $s->allocatedCount;
            $values[$id] = $s->allocatedValue;
        }

        $totalCount = array_sum($counts);
        $totalValue = array_sum($values);
        $n = count($sellers);

        /* Sellers that were ever eligible for anything — the honest denominator.
           Counting a seller that never appeared as a candidate as "starved"
           would blame the policy for the fixture. */
        $everEligible = [];
        $localHits = 0;
        $allocatedTotal = 0;
        $unservable = 0;

        foreach ($decisions as $d) {
            foreach ($d->eligibleSellers() as $sid) {
                $everEligible[$sid] = true;
            }

            if ($d->selectedSeller === null) {
                ++$unservable;

                continue;
            }

            ++$allocatedTotal;

            foreach ($d->candidates as $c) {
                if ($c['seller'] === $d->selectedSeller && !empty($c['facts']['same_region'])) {
                    ++$localHits;
                }
            }
        }

        $zeroAmongEligible = 0;

        foreach (array_keys($everEligible) as $sid) {
            if (($counts[$sid] ?? 0) === 0) {
                ++$zeroAmongEligible;
            }
        }

        /* Longest run of consecutive allocations to one seller — a
           concentration symptom a share figure hides. */
        $maxRun = 0;
        $run = 0;
        $prev = null;

        foreach ($decisions as $d) {
            if ($d->selectedSeller === null) {
                continue;
            }

            if ($d->selectedSeller === $prev) {
                ++$run;
            } else {
                $run = 1;
                $prev = $d->selectedSeller;
            }

            $maxRun = max($maxRun, $run);
        }

        /* Time to first allocation, for sellers that began with no history.
           Measured on the SIMULATION clock, in days. */
        $timeToFirst = [];

        foreach ($sellers as $id => $s) {
            $base = $baseline->seller($id);

            if ($base === null || $base->allocatedCount > 0) {
                continue;
            }

            $first = null;

            foreach ($decisions as $d) {
                if ($d->selectedSeller === $id) {
                    $first = $d->at;

                    break;
                }
            }

            $timeToFirst[$id] = $first === null ? null : intdiv(max(0, $first - $s->joinedAt), 86400);
        }

        return [
            'sellers' => $n,
            'demands' => count($decisions),
            'allocated' => $allocatedTotal,
            'unservable' => $unservable,
            'allocations_per_seller' => $counts,
            'value_per_seller' => $values,
            'zero_opportunity_sellers' => $zeroAmongEligible,
            'ever_eligible_sellers' => count($everEligible),
            'zero_opportunity_pct' => count($everEligible) > 0
                ? round(100 * $zeroAmongEligible / count($everEligible), 2) : 0.0,
            'jain_opportunity' => self::jain(array_values($counts)),
            'jain_value' => self::jain(array_values($values)),
            'gini_opportunity' => self::gini(array_values($counts)),
            'gini_value' => self::gini(array_values($values)),
            'gini_reliable' => $n >= 5,
            'largest_share_count' => $totalCount > 0 ? round(100 * max($counts) / $totalCount, 2) : 0.0,
            'largest_share_value' => $totalValue > 0 ? round(100 * max($values) / $totalValue, 2) : 0.0,
            'max_consecutive_to_one_seller' => $maxRun,
            'local_allocation_ratio' => $allocatedTotal > 0
                ? round(100 * $localHits / $allocatedTotal, 2) : 0.0,
            'time_to_first_allocation_days' => $timeToFirst,
            'starvation' => $zeroAmongEligible > 0,
        ];
    }

    /**
     * Jain's fairness index: (Σx)² / (n · Σx²), bounded 1/n … 1.
     *
     * Defined and stable at the small n TWIZA actually has, which is why it
     * carries the comparison rather than Gini.
     *
     * @param array<int, float|int> $x
     */
    public static function jain(array $x): float
    {
        $n = count($x);

        if ($n === 0) {
            return 0.0;
        }

        $sum = 0.0;
        $sumSq = 0.0;

        foreach ($x as $v) {
            $sum += (float) $v;
            $sumSq += (float) $v * (float) $v;
        }

        if ($sumSq <= 0.0) {
            /* Nobody received anything. Perfectly equal, and perfectly useless
               — which is why this is never read without the zero-opportunity
               count beside it. */
            return 1.0;
        }

        return round(($sum * $sum) / ($n * $sumSq), 6);
    }

    /**
     * Gini coefficient. REPORTED WITH A CAVEAT, NEVER ALONE.
     *
     * @param array<int, float|int> $x
     */
    public static function gini(array $x): float
    {
        $n = count($x);

        if ($n < 2) {
            return 0.0;
        }

        $v = array_map('floatval', array_values($x));
        sort($v);
        $sum = array_sum($v);

        if ($sum <= 0.0) {
            return 0.0;
        }

        $cum = 0.0;

        foreach ($v as $i => $value) {
            $cum += ($i + 1) * $value;
        }

        return round((2 * $cum) / ($n * $sum) - ($n + 1) / $n, 6);
    }
}
