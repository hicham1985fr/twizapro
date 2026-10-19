<?php
/**
 * TWIZA Solidarity — the V1 allocation policy, as staged comparisons.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  LEXICOGRAPHIC, NOT WEIGHTED (owner decision E-B).                     │
 * │                                                                        │
 * │  Each stage narrows the field and hands what survives to the next.     │
 * │  No stage's answer is multiplied by a coefficient and added to         │
 * │  another's, because the moment that happens nobody can say why a       │
 * │  cooperative lost — only that 0.4 times something beat 0.3 times       │
 * │  something else.                                                       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PURE (§22). It reads candidates, returns a decision, and touches nothing:
 * no database, no stock, no assignment, no reservation, no clock, no
 * randomness. Loading the facts is somebody else's job, which is what makes
 * the policy testable against 25 scenarios without a database at all.
 *
 * THE STAGES
 *
 *   0  HARD ELIGIBILITY      pass/fail, never traded off
 *   -  DUPLICATE COLLAPSE    one cooperative is one fairness identity (§16)
 *   1  COLD START            genuine cold start only — exposure required
 *   2  FAIRNESS DEFICIT      exposure-normalised, the primary rule (E-A);
 *                            within a narrow near-tie band, a holder of a
 *                            preferring badge is preferred (ADR-327 §4)
 *   3  LOCALITY              unknown abstains, never penalised (E-D)
 *   4  SECONDARY SERVICE     declared facts only, off by default
 *   5  TIE BREAK             least-recently-allocated, then stable hash (E-E)
 *
 * WHAT IT REFUSES TO READ
 *
 * Nothing in this file names execution reliability, acceptance rate, dispatch
 * or delivery speed, seller fault, rating or settled turnover. Those are the
 * seven features P17-E0 refused, and a diagnostic scans this namespace to
 * prove none of them has crept back in.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\V1;


final class SolidarityV1Policy
{
    /**
     * The version is part of the tie-break digest, so changing the ordering or
     * a threshold MUST change this string (§21). An old decision then remains
     * reproducible under the version that made it.
     */
    public const VERSION = 'solidarity-v1-offline-1';

    /**
     * ADR-327 §4 (owner, 2026-10-04): « a narrow band » — less than ONE
     * assignment owed behind the most owed partner. NOT in the defaults: the
     * approved policy is unchanged, its identity with it, and the operational
     * allocator keeps refusing any other. The band is passed as a parameter
     * (`badge_band`) by the shadow comparison; it becomes part of the policy
     * identity there, so its results can never pass for the approved ones.
     * Switching it on for real orders is the owner's approval of the new
     * identity (OperationalAllocationService::APPROVED_POLICY_IDENTITY).
     */
    public const BADGE_BAND_NARROW = 1.0;

    /** No band: the approved stage, exactly. A switch, not a measurement. */
    public const BADGE_BAND_OFF = 0.0;

    /* ── reason codes: only ever emitted when they actually decided ────── */

    public const R_ELIGIBLE = 'ELIGIBLE';
    public const R_SOLE_CANDIDATE = 'SOLE_CANDIDATE';
    public const R_COLD_START_TIER = 'COLD_START_TIER';
    public const R_FAIRNESS_DEFICIT_HIGHER = 'FAIRNESS_DEFICIT_HIGHER';
    public const R_BADGE_PREFERENCE = 'BADGE_PREFERENCE';
    public const R_LOCALITY = 'LOCALITY';
    public const R_LEAD_TIME_LOWER = 'LEAD_TIME_LOWER';
    public const R_CAPACITY_MARGIN = 'CAPACITY_MARGIN';
    public const R_LEAST_RECENTLY_ALLOCATED = 'LEAST_RECENTLY_ALLOCATED';
    public const R_STABLE_HASH_TIEBREAK = 'STABLE_HASH_TIEBREAK';

    /* ── parameters. Thresholds, never weights. ───────────────────────── */

    /** @var array<string,mixed> */
    private $params;

    /**
     * @param array<string,mixed> $params
     */
    public function __construct(array $params = [])
    {
        $this->params = $params + [
            'deficit_formula' => DeficitFormula::recommended(),

            /* E-C: how many eligible opportunities a cooperative must have
               been part of before "never allocated" counts as being passed
               over rather than as never having been in the room. The value is
               chosen by simulation, not by taste — see the threshold sweep. */
            'cold_start_threshold' => 1,

            /* §7: the owner's approved ordering is fairness first. The flag
               exists so the alternative can be MEASURED, not so it can be
               switched on quietly — nothing outside the simulator sets it. */
            'locality_before_fairness' => false,

            /* §8/§9: declared facts, off until the owner decides. A declared
               lead time is a promise; treating it as performance is exactly
               the confusion P17-E0 refused. */
            'use_lead_time' => false,
            'use_capacity_margin' => false,

        ];
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /** @return array<string,mixed> */
    public function parameters(): array
    {
        return $this->params;
    }

    /**
     * The identity a result is stamped with: version PLUS the parameters that
     * change its meaning. Two runs that disagree must not be able to claim the
     * same name (§21).
     */
    public function identity(): string
    {
        return self::VERSION . '/' . substr(hash('sha256', json_encode($this->params)), 0, 12);
    }

    /**
     * Choose one candidate, and say exactly why.
     *
     * @param AllocationCandidate[] $candidates already past canonical eligibility
     *
     * @return array{
     *     winner: ?AllocationCandidate,
     *     reasons: string[],
     *     trace: array<int,array<string,mixed>>,
     *     policy: string
     * }
     */
    public function choose(array $candidates, AllocationOpportunity $opportunity): array
    {
        $trace = [];
        $reasons = [];

        /* ── STAGE 0 — HARD ELIGIBILITY ──────────────────────────────────
           Sellable quantity is the one hard condition the simulator owns;
           the rest of canonical eligibility is decided upstream. A soft
           signal may never rescue a candidate refused here. */
        $eligible = [];

        foreach ($candidates as $c) {
            if ($this->coversDemand($c, $opportunity)) {
                $eligible[] = $c;
            }
        }

        $trace[] = ['stage' => 0, 'name' => 'HARD_ELIGIBILITY',
            'in' => count($candidates), 'out' => count($eligible)];

        if ($eligible === []) {
            return ['winner' => null, 'reasons' => [], 'trace' => $trace, 'policy' => $this->identity()];
        }

        $reasons[] = self::R_ELIGIBLE;

        /* ── DUPLICATE COLLAPSE (§16) ────────────────────────────────────
           Two eligible offers from one cooperative are one candidate for
           fairness. Done BEFORE any comparison, so a cooperative cannot buy
           extra chances by publishing the same product twice. */
        $pool = $this->collapseToCooperatives($eligible);

        $trace[] = ['stage' => 0, 'name' => 'DUPLICATE_COLLAPSE',
            'in' => count($eligible), 'out' => count($pool)];

        if (count($pool) === 1) {
            return ['winner' => reset($pool), 'reasons' => [self::R_SOLE_CANDIDATE],
                'trace' => $trace, 'policy' => $this->identity()];
        }

        /* The fairness pool is the whole eligible set: a deficit only means
           something relative to the cooperatives it is being compared with. */
        $stages = $this->params['locality_before_fairness']
            ? ['locality', 'cold_start', 'fairness']
            : ['cold_start', 'fairness', 'locality'];

        foreach ($stages as $stage) {
            if (count($pool) === 1) {
                break;
            }

            [$pool, $trace, $reasons] = $this->applyStage($stage, $pool, $opportunity, $trace, $reasons);
        }

        /* ── STAGE 4 — SECONDARY SERVICE FACTS ───────────────────────── */
        if (count($pool) > 1 && $this->params['use_lead_time']) {
            [$pool, $trace, $reasons] = $this->stageLeadTime($pool, $trace, $reasons);
        }

        if (count($pool) > 1 && $this->params['use_capacity_margin']) {
            [$pool, $trace, $reasons] = $this->stageCapacityMargin($pool, $opportunity, $trace, $reasons);
        }

        /* ── STAGE 5 — TIE BREAK ─────────────────────────────────────── */
        if (count($pool) > 1) {
            [$pool, $trace, $reasons] = $this->stageLeastRecentlyAllocated($pool, $trace, $reasons);
        }

        if (count($pool) > 1) {
            $winner = StableTieBreak::pick(self::VERSION, $opportunity, $pool);
            $reasons[] = self::R_STABLE_HASH_TIEBREAK;
            $trace[] = ['stage' => 5, 'name' => 'STABLE_HASH_TIEBREAK', 'in' => count($pool), 'out' => 1,
                'ticket' => StableTieBreak::ticket(self::VERSION, $opportunity, $winner)];
            $pool = [$winner];
        }

        return ['winner' => reset($pool), 'reasons' => $reasons,
            'trace' => $trace, 'policy' => $this->identity()];
    }

    /* ═══════════════════════════ the stages ══════════════════════════ */

    /**
     * @param AllocationCandidate[] $pool
     *
     * @return array{0:AllocationCandidate[],1:array,2:string[]}
     */
    private function applyStage(
        string $stage,
        array $pool,
        AllocationOpportunity $o,
        array $trace,
        array $reasons
    ): array {
        switch ($stage) {
            case 'cold_start':
                return $this->stageColdStart($pool, $trace, $reasons);
            case 'fairness':
                return $this->stageFairness($pool, $trace, $reasons);
            case 'locality':
                return $this->stageLocality($pool, $o, $trace, $reasons);
        }

        throw new \LogicException('Unknown stage: ' . $stage);
    }

    /**
     * STAGE 1 — cold start, with the exposure condition owner decision E-C
     * insists on.
     *
     * Zero allocations alone is NOT cold start. A cooperative that has never
     * been an eligible candidate for anything has not been passed over; it has
     * not yet been in the room. Boosting it would hand allocations to
     * cooperatives that have never demonstrated they can serve a single real
     * demand, and would make registering a shell cooperative the cheapest way
     * to acquire priority.
     */
    private function stageColdStart(array $pool, array $trace, array $reasons): array
    {
        $threshold = (int) $this->params['cold_start_threshold'];
        $cold = [];

        foreach ($pool as $c) {
            $assignments = (int) $c->assignments->value();
            $exposure = (int) $c->eligibleOpportunities->value();

            if ($assignments === 0 && $exposure >= $threshold) {
                $cold[] = $c;
            }
        }

        /* All or nothing: if everybody qualifies the stage separates nobody
           and must not claim to have decided anything. */
        if ($cold === [] || count($cold) === count($pool)) {
            $trace[] = ['stage' => 1, 'name' => 'COLD_START', 'in' => count($pool),
                'out' => count($pool), 'threshold' => $threshold, 'separated' => false];

            return [$pool, $trace, $reasons];
        }

        $reasons[] = self::R_COLD_START_TIER;
        $trace[] = ['stage' => 1, 'name' => 'COLD_START', 'in' => count($pool),
            'out' => count($cold), 'threshold' => $threshold, 'separated' => true];

        return [$cold, $trace, $reasons];
    }

    /** STAGE 2 — the primary rule (owner decision E-A). */
    private function stageFairness(array $pool, array $trace, array $reasons): array
    {
        $formula = (string) $this->params['deficit_formula'];
        $deficits = [];

        foreach ($pool as $i => $c) {
            $deficits[$i] = DeficitFormula::deficit($formula, $c, $pool);
        }

        $best = max($deficits);
        $kept = [];

        foreach ($pool as $i => $c) {
            /* Compared with a tolerance: these are floats, and two candidates
               that are mathematically level must stay level rather than being
               separated by the last bit of a division. */
            if (abs($deficits[$i] - $best) < 1e-9) {
                $kept[] = $c;
            }
        }

        /* ADR-327 §4 — THE NEAR-TIE BAND. Fairness still decides who is in
           the room: only a partner less than `badge_band` assignments behind
           the most owed one is NEARLY as owed. If any of those holds a
           preferring badge, the most owed of the HOLDERS is kept. A holder
           clearly behind never wins; a non-holder clearly ahead always does. */
        /* In ASSIGNMENTS OWED, so meaningful only under EXPECTED_SHORTFALL. A
           threshold, never a weight (E-B); absent or 0, the stage is exactly
           the approved one. */
        $band = array_key_exists('badge_band', $this->params) ? (float) $this->params['badge_band'] : self::BADGE_BAND_OFF;
        $byBadge = false;
        $inBand = [];

        if ($band > 0.0 && $formula === DeficitFormula::EXPECTED_SHORTFALL) {
            foreach ($pool as $i => $c) {
                if ($c->isBadgePreferred() && ($best - $deficits[$i]) < $band - 1e-9) {
                    $inBand[$i] = $c;
                }
            }
        }

        if ($inBand !== []) {
            $bestHolder = max(array_intersect_key($deficits, $inBand));
            $holders = [];

            foreach ($inBand as $i => $c) {
                if (abs($deficits[$i] - $bestHolder) < 1e-9) {
                    $holders[] = $c;
                }
            }

            $ids = static function (array $cs): array {
                $out = array_map(static function (AllocationCandidate $c): string {
                    return $c->fairnessIdentity();
                }, $cs);
                sort($out);

                return $out;
            };

            $byBadge = $ids($holders) !== $ids($kept);
            $kept = $holders;
        }

        $separated = count($kept) < count($pool);

        if ($byBadge) {
            $reasons[] = self::R_BADGE_PREFERENCE;
        } elseif ($separated) {
            $reasons[] = self::R_FAIRNESS_DEFICIT_HIGHER;
        }

        $trace[] = ['stage' => 2, 'name' => 'FAIRNESS_DEFICIT', 'formula' => $formula,
            'in' => count($pool), 'out' => count($kept), 'best' => round($best, 6),
            'separated' => $separated, 'badge_band' => $band, 'badge_holders_in_band' => count($inBand),
            'decided_by_badge' => $byBadge];

        return [$kept, $trace, $reasons];
    }

    /** STAGE 3 — locality, where it can truthfully be measured (E-D). */
    private function stageLocality(array $pool, AllocationOpportunity $o, array $trace, array $reasons): array
    {
        $result = LocalityLadder::narrow($pool, $o);
        $kept = $result['kept'];
        $separated = count($kept) < count($pool);

        if ($separated) {
            $reasons[] = self::R_LOCALITY . '_' . strtoupper(
                str_replace('LOCALITY_', '', LocalityLadder::label($result['best'])));
        }

        $trace[] = ['stage' => 3, 'name' => 'LOCALITY', 'in' => count($pool), 'out' => count($kept),
            'best' => LocalityLadder::label($result['best']), 'abstained' => $result['abstained'],
            'separated' => $separated];

        return [$kept, $trace, $reasons];
    }

    /**
     * STAGE 4a — declared lead time.
     *
     * A DECLARATION, not a measurement. It is off by default and the
     * simulation quantifies how gameable it is before anybody switches it on.
     */
    private function stageLeadTime(array $pool, array $trace, array $reasons): array
    {
        $comparable = [];

        foreach ($pool as $c) {
            if ($c->declaredLeadTimeDays->isComparable()) {
                $comparable[] = $c;
            }
        }

        /* An abstainer is not slow. If some candidates declared nothing, the
           stage cannot rank the field and declines to try. */
        if (count($comparable) !== count($pool) || $comparable === []) {
            $trace[] = ['stage' => 4, 'name' => 'LEAD_TIME', 'in' => count($pool),
                'out' => count($pool), 'separated' => false, 'reason' => 'incomparable'];

            return [$pool, $trace, $reasons];
        }

        $best = null;

        foreach ($comparable as $c) {
            $v = (int) $c->declaredLeadTimeDays->value();
            $best = $best === null ? $v : min($best, $v);
        }

        $kept = [];

        foreach ($comparable as $c) {
            if ((int) $c->declaredLeadTimeDays->value() === $best) {
                $kept[] = $c;
            }
        }

        $separated = count($kept) < count($pool);

        if ($separated) {
            $reasons[] = self::R_LEAD_TIME_LOWER;
        }

        $trace[] = ['stage' => 4, 'name' => 'LEAD_TIME', 'in' => count($pool),
            'out' => count($kept), 'best' => $best, 'separated' => $separated];

        return [$kept, $trace, $reasons];
    }

    /**
     * STAGE 4b — capacity margin beyond what eligibility already required.
     *
     * Bounded on purpose (§9). Once a candidate can serve the order, having a
     * hundred times the stock is not a hundred times better, and rewarding it
     * linearly would let the largest warehouse win every remaining tie — which
     * is concentration wearing a service-quality label.
     */
    private function stageCapacityMargin(array $pool, AllocationOpportunity $o, array $trace, array $reasons): array
    {
        $comparable = [];

        foreach ($pool as $c) {
            if ($c->sellableQuantity->isComparable()) {
                $comparable[] = $c;
            }
        }

        if (count($comparable) !== count($pool) || $comparable === []) {
            $trace[] = ['stage' => 4, 'name' => 'CAPACITY_MARGIN', 'in' => count($pool),
                'out' => count($pool), 'separated' => false, 'reason' => 'incomparable'];

            return [$pool, $trace, $reasons];
        }

        /* Banded, not linear: "can serve it once" / "twice over" / "more than
           twice". Beyond that the question stops being about this order. */
        $band = static function (AllocationCandidate $c) use ($o): int {
            $q = (int) $c->sellableQuantity->value();
            $need = max(1, $o->quantity);

            return (int) min(2, intdiv($q, $need) - 1);
        };

        $best = 0;

        foreach ($comparable as $c) {
            $best = max($best, $band($c));
        }

        $kept = [];

        foreach ($comparable as $c) {
            if ($band($c) === $best) {
                $kept[] = $c;
            }
        }

        $separated = count($kept) < count($pool);

        if ($separated) {
            $reasons[] = self::R_CAPACITY_MARGIN;
        }

        $trace[] = ['stage' => 4, 'name' => 'CAPACITY_MARGIN', 'in' => count($pool),
            'out' => count($kept), 'band' => $best, 'separated' => $separated];

        return [$kept, $trace, $reasons];
    }

    /**
     * STAGE 5a — least recently allocated (owner decision E-E).
     *
     * Reads GOVERNED ASSIGNMENT HISTORY only (§17). A cooperative with no
     * history abstains — it is not "infinitely long ago", because that would
     * make never-allocated win this stage and silently duplicate the
     * cold-start tier that Stage 1 already governs with an exposure condition.
     */
    private function stageLeastRecentlyAllocated(array $pool, array $trace, array $reasons): array
    {
        $comparable = [];

        foreach ($pool as $c) {
            if ($c->lastAllocatedAt->isComparable()) {
                $comparable[] = $c;
            }
        }

        if ($comparable === [] || count($comparable) !== count($pool)) {
            $trace[] = ['stage' => 5, 'name' => 'LEAST_RECENTLY_ALLOCATED', 'in' => count($pool),
                'out' => count($pool), 'separated' => false, 'reason' => 'abstained_no_history'];

            return [$pool, $trace, $reasons];
        }

        $oldest = null;

        foreach ($comparable as $c) {
            $v = (int) $c->lastAllocatedAt->value();
            $oldest = $oldest === null ? $v : min($oldest, $v);
        }

        $kept = [];

        foreach ($comparable as $c) {
            if ((int) $c->lastAllocatedAt->value() === $oldest) {
                $kept[] = $c;
            }
        }

        $separated = count($kept) < count($pool);

        if ($separated) {
            $reasons[] = self::R_LEAST_RECENTLY_ALLOCATED;
        }

        $trace[] = ['stage' => 5, 'name' => 'LEAST_RECENTLY_ALLOCATED', 'in' => count($pool),
            'out' => count($kept), 'separated' => $separated];

        return [$kept, $trace, $reasons];
    }

    /* ═══════════════════════════ helpers ═════════════════════════════ */

    /**
     * Hard: can this offer actually serve the demanded quantity?
     *
     * An abstaining quantity fails CLOSED. Everywhere else in this policy an
     * unknown abstains harmlessly, but eligibility is the one place where "we
     * do not know whether they have the goods" cannot mean "let them through"
     * — the customer is the one who would find out.
     */
    private function coversDemand(AllocationCandidate $c, AllocationOpportunity $o): bool
    {
        if (!$c->sellableQuantity->isComparable()) {
            return false;
        }

        return (int) $c->sellableQuantity->value() >= max(1, $o->quantity);
    }

    /**
     * One cooperative, one fairness identity (§16).
     *
     * Where a cooperative has several eligible offers the one with the most
     * sellable quantity represents it — a supply detail, chosen so the choice
     * is deterministic and cannot depend on row order.
     *
     * @param AllocationCandidate[] $eligible
     *
     * @return AllocationCandidate[]
     */
    private function collapseToCooperatives(array $eligible): array
    {
        $best = [];

        foreach ($eligible as $c) {
            $id = $c->fairnessIdentity();

            if (!isset($best[$id])) {
                $best[$id] = $c;
                continue;
            }

            $incumbent = (int) $best[$id]->sellableQuantity->value();
            $challenger = (int) $c->sellableQuantity->value();

            /* Quantity, then offer id: a total order, so two offers with equal
               stock still collapse the same way on every run. */
            if ($challenger > $incumbent
                || ($challenger === $incumbent && strcmp($c->offerId, $best[$id]->offerId) < 0)) {
                $best[$id] = $c;
            }
        }

        return array_values($best);
    }
}
