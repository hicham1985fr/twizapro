<?php
/**
 * TWIZA Solidarity — how close is this cooperative to this customer?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  UNKNOWN IS NOT FAR AWAY (owner decision E-D).                         │
 * │                                                                        │
 * │  A cooperative that has never recorded its city is not in a different  │
 * │  city. Ranking it below a known-remote seller would turn an incomplete │
 * │  profile into a commercial penalty, under the name of proximity.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT PRODUCTION CAN ACTUALLY ANSWER TODAY
 *
 * Measured at P17-E1: the customer side resolves city, province and region for
 * 4 of 5 observed opportunities. The SELLER side resolves REGION ONLY — the
 * single cooperative has a region and no province and no city.
 *
 * So the top two rungs of this ladder are exercisable in simulation and
 * unreachable in production until cooperative profiles carry a province and a
 * city. The ladder is built in full anyway, because the alternative is to
 * discover the missing rungs later by adding them to a policy that has already
 * been reasoned about.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Policy\V1;

use Twiza\Solidarity\Domain\Geography\RegionAdjacency;

final class LocalityLadder
{
    /* ┌──────────────────────────────────────────────────────────────────┐
       │  Ranks. Higher is closer. Never summed with anything.            │
       │                                                                  │
       │  The tiers are spaced by 100 so that graded border distances can │
       │  occupy 99…88, strictly between SAME_REGION and KNOWN_DIFFERENT. │
       │                                                                  │
       │  The first attempt spaced them by 1, and one border away then    │
       │  computed to exactly KNOWN_DIFFERENT — a neighbouring region and │
       │  a region nobody could measure came out identical, which is the  │
       │  precise distinction this feature exists to draw.                │
       └──────────────────────────────────────────────────────────────────┘ */
    public const SAME_CITY = 300;
    public const SAME_PROVINCE = 200;
    public const SAME_REGION = 100;

    /**
     * Both sides known, different regions, and HOW FAR is not measurable.
     *
     * The floor of the measured scale, below every graded distance. It is not
     * "very far" — it is unmeasured, and it must never outrank a region we
     * did measure as five borders away.
     */
    public const KNOWN_DIFFERENT = 0;


    /** Not a rank. A refusal to be ranked. */
    public const ABSTAIN = null;

    /** The administrative levels P17-B governs, closest first. */
    public static function levels(): array
    {
        return ['city', 'province', 'region'];
    }

    /**
     * Rank one candidate against one opportunity, or abstain.
     *
     * Abstention is decided per LEVEL, not once for the candidate. If both
     * sides know their region but only the customer knows a city, the pair is
     * comparable at region level and the city question simply never arises —
     * which is the difference between "we cannot compare these two" and "we
     * cannot compare them as finely as we would like".
     *
     * @return int|null the rank, or null to abstain
     */
    public static function rank(AllocationCandidate $c, AllocationOpportunity $o): ?int
    {
        $pairs = [
            [self::SAME_CITY, $c->city, $o->customerCity],
            [self::SAME_PROVINCE, $c->province, $o->customerProvince],
            [self::SAME_REGION, $c->region, $o->customerRegion],
        ];

        $anyComparable = false;

        foreach ($pairs as [$rank, $sellerSide, $customerSide]) {
            if (!$sellerSide->isComparable() || $customerSide === null) {
                continue;
            }

            $anyComparable = true;

            if ((string) $sellerSide->value() === (string) $customerSide) {
                return $rank;
            }
        }

        if (!$anyComparable) {
            return self::ABSTAIN;
        }

        /* Comparable at some level and matching at none: genuinely elsewhere.
           That is a MEASUREMENT and it ranks below every match — unlike an
           abstention, which is not a measurement at all.

           HOW FAR elsewhere is a further question, and it is only asked when
           the adjacency map has been confirmed against a source. Until then
           this returns exactly what it always returned, so an unverified map
           cannot change a single outcome. */
        return self::gradeDifference($c, $o, RegionAdjacency::isSourced());
    }

    /**
     * The graded answer, asked directly.
     *
     * Separate from `rank()` so the grading can be exercised by tests while
     * the map is still unsourced. A test that had to flip the real sourcing
     * flag to reach this code would be a test that switches on the thing it
     * is meant to be checking.
     */
    public static function gradedRank(AllocationCandidate $c, AllocationOpportunity $o): ?int
    {
        $plain = self::rank($c, $o);

        if ($plain !== self::KNOWN_DIFFERENT) {
            return $plain;
        }

        return self::gradeDifference($c, $o, true);
    }

    /**
     * Turn "somewhere else" into "how far else".
     *
     * One border below SAME_REGION, two below that, and so on — landing in
     * the 99…88 band the tier spacing reserves. Morocco has twelve regions,
     * so the deepest possible answer is well inside it.
     */
    private static function gradeDifference(
        AllocationCandidate $c,
        AllocationOpportunity $o,
        bool $mayGrade
    ): int {
        if (!$mayGrade || !$c->region->isComparable() || $o->customerRegion === null) {
            return self::KNOWN_DIFFERENT;
        }

        $borders = RegionAdjacency::distance(
            (int) $c->region->value(), (int) $o->customerRegion);

        if ($borders === RegionAdjacency::UNKNOWN || $borders < 1) {
            /* Either the map does not know one of these regions, or it says
               zero borders for two regions that did not match by name — a
               contradiction rather than a distance. Both are unmeasured. */
            return self::KNOWN_DIFFERENT;
        }

        return self::SAME_REGION - $borders;
    }

    public static function label(?int $rank): string
    {
        switch ($rank) {
            case self::SAME_CITY: return 'LOCALITY_SAME_CITY';
            case self::SAME_PROVINCE: return 'LOCALITY_SAME_PROVINCE';
            case self::SAME_REGION: return 'LOCALITY_SAME_REGION';
            case self::KNOWN_DIFFERENT: return 'LOCALITY_KNOWN_DIFFERENT';
            case self::ABSTAIN: return 'LOCALITY_ABSTAINED_UNKNOWN';
            default:
                /* A graded distance: SAME_REGION - borders. Named by the
                   number of borders so a reason trace stays readable. */
                return 'LOCALITY_REGION_PLUS_' . (self::SAME_REGION - $rank);
        }
    }

    /**
     * Narrow a set by locality WITHOUT ever eliminating an abstainer.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE ONLY HANDLING THAT NEITHER REWARDS NOR PENALISES UNKNOWN.   │
     * │                                                                  │
     * │  An abstaining candidate does not WIN this stage — it earns no   │
     * │  rank and no preference. It simply is not removed by a question  │
     * │  it was never able to answer, and carries on to the next stage.  │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * This is deliberately the conservative reading of E-D, and it has a
     * measurable cost: a cooperative that withholds its geography survives
     * every locality comparison. The simulation quantifies that exposure
     * rather than leaving it as a worry (§26).
     *
     * @param AllocationCandidate[] $candidates
     *
     * @return array{kept:AllocationCandidate[],best:?int,abstained:int}
     */
    public static function narrow(array $candidates, AllocationOpportunity $o): array
    {
        $ranked = [];
        $abstainers = [];

        foreach ($candidates as $c) {
            $rank = self::rank($c, $o);

            if ($rank === self::ABSTAIN) {
                $abstainers[] = $c;
                continue;
            }

            $ranked[] = ['rank' => $rank, 'candidate' => $c];
        }

        if ($ranked === []) {
            /* Nobody could be compared. The stage has no opinion at all and
               must not pretend to one by reordering. */
            return ['kept' => $candidates, 'best' => null, 'abstained' => count($abstainers)];
        }

        $best = max(array_column($ranked, 'rank'));
        $kept = $abstainers;

        foreach ($ranked as $row) {
            if ($row['rank'] === $best) {
                $kept[] = $row['candidate'];
            }
        }

        return ['kept' => $kept, 'best' => $best, 'abstained' => count($abstainers)];
    }
}
