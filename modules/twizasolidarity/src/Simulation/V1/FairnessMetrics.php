<?php
/**
 * TWIZA Solidarity — what a run of allocations actually did to people.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DO NOT OPTIMISE FOR GINI (§13).                                       │
 * │                                                                        │
 * │  A perfectly equal allocation can still be operationally wrong: it can │
 * │  starve one cooperative for forty rounds and then repay it in a burst, │
 * │  and the coefficient will applaud. So starvation run, time-to-first    │
 * │  and repeated-winner rate are reported beside it, because they are the │
 * │  numbers a cooperative would actually feel.                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Gini and Jain are reused from `SimulationMetrics` rather than reimplemented,
 * so the two generations of simulator cannot disagree about what equality is.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\V1;

use Twiza\Solidarity\Simulation\SimulationMetrics;

final class FairnessMetrics
{
    /**
     * @param array<int,array<string,mixed>> $decisions each: winner, opportunity, eligible[]
     *
     * @return array<string,mixed>
     */
    public static function compute(array $decisions): array
    {
        $assignments = [];
        $exposure = [];
        $firstAssignmentRound = [];
        $lastWinner = null;
        $repeatedWins = 0;
        $rounds = 0;
        $unallocated = 0;

        /* Starvation is measured per cooperative as the longest run of rounds
           it was ELIGIBLE and not chosen — not simply rounds it did not win,
           which would punish a policy for a cooperative that was not in the
           running at all. */
        $currentDrought = [];
        $longestDrought = [];

        foreach ($decisions as $i => $d) {
            ++$rounds;
            $winner = $d['winner'];
            $eligible = $d['eligible'];

            foreach ($eligible as $id) {
                $exposure[$id] = ($exposure[$id] ?? 0) + 1;
                $currentDrought[$id] = $currentDrought[$id] ?? 0;
                $longestDrought[$id] = $longestDrought[$id] ?? 0;
            }

            if ($winner === null) {
                ++$unallocated;
                foreach ($eligible as $id) {
                    ++$currentDrought[$id];
                    $longestDrought[$id] = max($longestDrought[$id], $currentDrought[$id]);
                }
                continue;
            }

            $assignments[$winner] = ($assignments[$winner] ?? 0) + 1;

            if (!isset($firstAssignmentRound[$winner])) {
                $firstAssignmentRound[$winner] = $i + 1;
            }

            if ($winner === $lastWinner) {
                ++$repeatedWins;
            }

            $lastWinner = $winner;

            foreach ($eligible as $id) {
                if ($id === $winner) {
                    $currentDrought[$id] = 0;
                    continue;
                }

                ++$currentDrought[$id];
                $longestDrought[$id] = max($longestDrought[$id], $currentDrought[$id]);
            }
        }

        $sellers = array_unique(array_merge(array_keys($exposure), array_keys($assignments)));
        sort($sellers);

        $totalAssignments = array_sum($assignments);
        $totalExposure = array_sum($exposure);
        $poolRate = $totalExposure > 0 ? $totalAssignments / $totalExposure : 0.0;

        $perSeller = [];
        $maxDeficit = 0.0;
        $passedOver = [];

        foreach ($sellers as $id) {
            $a = $assignments[$id] ?? 0;
            $e = $exposure[$id] ?? 0;
            $deficit = ($e * $poolRate) - $a;
            $maxDeficit = max($maxDeficit, $deficit);
            $passedOver[$id] = $e - $a;

            $perSeller[$id] = [
                'assignments' => $a,
                'eligible_opportunities' => $e,
                'assignment_share' => $totalAssignments > 0 ? round($a / $totalAssignments, 4) : 0.0,
                'exposure_share' => $totalExposure > 0 ? round($e / $totalExposure, 4) : 0.0,
                'assignment_rate' => $e > 0 ? round($a / $e, 4) : null,
                'expected_shortfall' => round($deficit, 4),
                'passed_over' => $e - $a,
                'time_to_first_assignment' => $firstAssignmentRound[$id] ?? null,
                'longest_starvation_run' => $longestDrought[$id] ?? 0,
            ];
        }

        $counts = array_values(array_map(static function (array $r): int {
            return $r['assignments'];
        }, $perSeller));

        return [
            'rounds' => $rounds,
            'allocated' => $totalAssignments,
            'unallocated' => $unallocated,
            'sellers' => count($sellers),
            'gini' => $counts === [] ? 0.0 : round(SimulationMetrics::gini($counts), 4),
            'jain' => $counts === [] ? 0.0 : round(SimulationMetrics::jain($counts), 4),
            'max_expected_shortfall' => round($maxDeficit, 4),
            'longest_starvation_run' => $perSeller === []
                ? 0 : max(array_column($perSeller, 'longest_starvation_run')),
            'repeated_winner_rate' => $rounds > 1 ? round($repeatedWins / ($rounds - 1), 4) : 0.0,
            'total_passed_over' => array_sum($passedOver),
            'never_allocated' => count(array_filter($perSeller, static function (array $r): bool {
                return $r['assignments'] === 0;
            })),
            'per_seller' => $perSeller,
        ];
    }

    /**
     * Service-side metrics (§14).
     *
     * Deliberately named for what was SELECTED, never for what was delivered:
     * this simulator has no delivery evidence and a rate called
     * "same_city_delivery" would be a claim about the world.
     *
     * @param array<int,array<string,mixed>> $decisions
     *
     * @return array<string,mixed>
     */
    public static function locality(array $decisions): array
    {
        $tally = ['LOCALITY_SAME_CITY' => 0, 'LOCALITY_SAME_PROVINCE' => 0,
            'LOCALITY_SAME_REGION' => 0, 'LOCALITY_KNOWN_DIFFERENT' => 0,
            'LOCALITY_ABSTAINED_UNKNOWN' => 0];
        $n = 0;
        $sufficient = 0;
        $leadTimes = [];

        foreach ($decisions as $d) {
            if ($d['winner'] === null) {
                continue;
            }

            ++$n;
            $tally[$d['winner_locality']] = ($tally[$d['winner_locality']] ?? 0) + 1;

            if (!empty($d['winner_covers_demand'])) {
                ++$sufficient;
            }

            if ($d['winner_lead_time'] !== null) {
                $leadTimes[] = $d['winner_lead_time'];
            }
        }

        $rates = [];

        foreach ($tally as $k => $v) {
            $rates[strtolower(str_replace('LOCALITY_', '', $k)) . '_rate'] =
                $n > 0 ? round($v / $n, 4) : 0.0;
        }

        sort($leadTimes);

        return $rates + [
            'selections' => $n,
            'selections_with_sufficient_quantity' => $sufficient,
            'declared_lead_time_min' => $leadTimes === [] ? null : $leadTimes[0],
            'declared_lead_time_median' => $leadTimes === []
                ? null : $leadTimes[intdiv(count($leadTimes), 2)],
            'declared_lead_time_max' => $leadTimes === [] ? null : end($leadTimes),
        ];
    }
}
