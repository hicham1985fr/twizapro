<?php
/**
 * TWIZA Solidarity — four ways to say "this cooperative is behind", compared.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  "LOWER ORDER COUNT" IS NOT A FAIRNESS DEFINITION (§5).                │
 * │                                                                        │
 * │  It ignores EXPOSURE, and exposure is the difference between a         │
 * │  cooperative the platform keeps passing over and one the platform has  │
 * │  barely had a chance to choose.                                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE CASE THAT SEPARATES THEM
 *
 *   A: 1 assignment out of   2 eligible opportunities
 *   B: 5 assignments out of 100 eligible opportunities
 *
 *   RAW_COUNT           A is behind (1 < 5)
 *   ASSIGNMENT_RATE     B is behind (0.05 < 0.50)
 *   SHARE_GAP           B is behind
 *   EXPECTED_SHORTFALL  B is behind, by +0.88 assignments
 *
 * Raw count would hand the next order to a cooperative that has already won
 * half of everything it was ever considered for, and would keep doing so.
 *
 * WHY EXPECTED_SHORTFALL IS THE RECOMMENDATION
 *
 * 1. It is stated in ASSIGNMENTS OWED, which is a sentence a cooperative can
 *    be told: "you were eligible 100 times, the platform allocated at this
 *    rate, so you were owed about six and you have five."
 * 2. It does not divide by zero. ASSIGNMENT_RATE is undefined for a
 *    cooperative that has never been eligible for anything, and every
 *    workaround for that (skip it, treat it as 0, treat it as 1) is a policy
 *    decision smuggled into a division.
 * 3. A cooperative with NO EXPOSURE gets a deficit of exactly zero — expected
 *    0, actual 0 — so it acquires no fairness claim merely by existing.
 *
 * AND THE LIMIT THAT MEASUREMENT FOUND
 *
 * At bootstrap, when the pool has made NO allocations at all, the realised
 * rate is 0, every expectation is 0 and EXPECTED_SHORTFALL returns 0 for
 * everybody — including the cooperative that has been eligible fifty times and
 * chosen none. It cannot tell no-exposure from genuine cold-start until the
 * first allocation exists.
 *
 * That is not a bug to patch inside the formula. It is the reason owner
 * decision E-C asks for a distinct cold-start TIER, and why Stage 1 runs
 * BEFORE Stage 2 rather than being folded into it. SHARE_GAP does separate
 * those two cases at bootstrap — it reduces to the exposure share — which is
 * a real trade-off between the two candidates and is measured in the
 * simulation rather than argued here (owner decision E3).
 *
 * NONE OF THEM IS A SCORE
 *
 * A deficit is one stage's comparison key, not a number added to other
 * numbers. There is no weighted sum anywhere (owner decision E-B).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Policy\V1;

final class DeficitFormula
{
    /** §5.A — how many allocations, full stop. Exposure-blind. */
    public const RAW_COUNT = 'raw_count';

    /** §5.B — allocations per eligible opportunity. Undefined at zero exposure. */
    public const ASSIGNMENT_RATE = 'assignment_rate';

    /** §5.C — share of allocations minus share of eligible opportunities. */
    public const SHARE_GAP = 'share_gap';

    /** §5.D — expected allocations at the pool's own rate, minus actual. */
    public const EXPECTED_SHORTFALL = 'expected_shortfall';

    /** @return string[] */
    public static function all(): array
    {
        return [self::RAW_COUNT, self::ASSIGNMENT_RATE, self::SHARE_GAP, self::EXPECTED_SHORTFALL];
    }

    /** The formulation P17-E1 recommends for shadow V1. */
    public static function recommended(): string
    {
        return self::EXPECTED_SHORTFALL;
    }

    /**
     * Deficit for one candidate. HIGHER MEANS MORE OWED.
     *
     * The sign convention is uniform across all four so that a stage can
     * simply prefer the maximum, and reversing it in one formula would then
     * be a visible defect rather than a subtle one.
     *
     * @param AllocationCandidate[] $pool every candidate in this comparison
     */
    public static function deficit(string $formula, AllocationCandidate $c, array $pool): float
    {
        $mine = self::countOf($c->assignments);
        $myExposure = self::countOf($c->eligibleOpportunities);

        $totalAssignments = 0.0;
        $totalExposure = 0.0;

        foreach ($pool as $other) {
            $totalAssignments += self::countOf($other->assignments);
            $totalExposure += self::countOf($other->eligibleOpportunities);
        }

        switch ($formula) {
            case self::RAW_COUNT:
                /* Negated so that "fewer allocations" reads as "more owed",
                   keeping the prefer-the-maximum rule uniform. */
                return -$mine;

            case self::ASSIGNMENT_RATE:
                /* Zero exposure has no rate. Returning 0.0 here is not a
                   measurement — it is this formula declining to answer, and
                   it is exactly why it is not the recommendation. */
                if ($myExposure <= 0.0) {
                    return 0.0;
                }

                return -($mine / $myExposure);

            case self::SHARE_GAP:
                $assignmentShare = $totalAssignments > 0.0 ? $mine / $totalAssignments : 0.0;
                $exposureShare = $totalExposure > 0.0 ? $myExposure / $totalExposure : 0.0;

                return $exposureShare - $assignmentShare;

            case self::EXPECTED_SHORTFALL:
                /* The pool's own realised rate — not a target invented here.
                   With no allocations yet the rate is 0, every expectation is
                   0, and every deficit is 0: at that point fairness genuinely
                   has nothing to say and the later stages decide. */
                $poolRate = $totalExposure > 0.0 ? $totalAssignments / $totalExposure : 0.0;

                return ($myExposure * $poolRate) - $mine;

            default:
                throw new \InvalidArgumentException('Unknown deficit formula: ' . $formula);
        }
    }

    /**
     * Every formula's verdict for one pool, for the comparison report.
     *
     * @param AllocationCandidate[] $pool
     *
     * @return array<string,array<string,float>> formula => cooperative => deficit
     */
    public static function compare(array $pool): array
    {
        $out = [];

        foreach (self::all() as $formula) {
            foreach ($pool as $c) {
                $out[$formula][$c->cooperativeId] = round(self::deficit($formula, $c, $pool), 6);
            }
        }

        return $out;
    }

    /**
     * A comparable count from a feature value.
     *
     * A GOVERNED_ZERO is a real zero and arrives as one. An ABSTAIN would be a
     * defect here rather than a case to handle: allocation history and
     * eligible-opportunity exposure are both counts the platform keeps about
     * ITSELF, so "unknown" is not a state they can legitimately be in, and
     * quietly coercing one would be the `?? 0` this phase exists to prevent.
     */
    private static function countOf(FeatureValue $v): float
    {
        if (!$v->isComparable()) {
            throw new \LogicException(
                'Allocation history and exposure are platform-side counts and are never '
                . 'unknown. Got ' . $v->state() . ' — coercing it to zero would invent a '
                . 'fairness claim nobody measured.'
            );
        }

        return (float) $v->value();
    }
}
