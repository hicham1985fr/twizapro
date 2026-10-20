<?php
/**
 * TWIZA Allocation — runs any policy TWIZA composed (ADR-344 step 2).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE ENGINE, ANY DEFINITION — AND V1 EXACTLY AS IT WAS.                │
 * │                                                                        │
 * │  The built-in criteria are SOLIDARITY_V1's stages, reproduced line for │
 * │  line from SolidarityV1Policy (which is not touched): same reasons,    │
 * │  same tolerances, same abstentions. V1's definition run here gives V1's│
 * │  winner and V1's reasons on every scenario and every observed          │
 * │  opportunity — test 1118 and the parity run prove it.                  │
 * │                                                                        │
 * │  PURE. It reads candidates, an opportunity and a context; it touches   │
 * │  no database, no clock and no randomness.                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Unknown values follow the definition's `missing_value`:
 *   neutral  rank: kept beside the best, never ranked (as V1's locality)
 *            score: the median of the known values for that criterion
 *   exclude  dropped by the step (unless nobody has a value)
 *   last     kept only when nobody has a value
 *
 * When steps leave several partners level, a stable hash salted with the
 * definition's identity settles it, so every policy decides
 * deterministically even if its author wrote no tie break.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

use Twiza\Allocation\Domain\Policy\V1\AllocationCandidate;
use Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity;
use Twiza\Allocation\Domain\Policy\V1\DeficitFormula;
use Twiza\Allocation\Domain\Policy\V1\LocalityLadder;
use Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy as V1;
use Twiza\Allocation\Domain\Policy\V1\StableTieBreak;

final class PolicyEngine
{
    public const VERSION = 'adr344-engine-1.0.0';

    public const R_SCORE = 'SCORE';
    public const R_FILTER = 'FILTER';
    public const R_RANK = 'RANK';
    public const R_IMPLICIT_STABLE_HASH = 'IMPLICIT_STABLE_HASH_TIEBREAK';

    /**
     * @param AllocationCandidate[] $candidates
     *
     * @return array{winner: ?AllocationCandidate, reasons: string[], trace: array<int, array<string, mixed>>, policy: string}
     */
    public function choose(PolicyDefinition $definition, array $candidates, AllocationOpportunity $o, ?PolicyContext $context = null): array
    {
        $context = $context ?? PolicyContext::none();
        $missing = (string) ($definition->toArray()['missing_value'] ?? PolicyDefinition::MISSING_NEUTRAL);
        $identity = $definition->identity();
        $trace = [];
        $reasons = [];
        $pool = array_values($candidates);
        $collapsed = false;

        foreach ($definition->steps() as $i => $step) {
            $kind = (string) $step['kind'];
            $criterion = (string) ($step['criterion'] ?? '');
            $params = (array) ($step['params'] ?? []);

            /* Once one partner is left, nothing after can change the answer. */
            if ($collapsed && count($pool) === 1) {
                break;
            }

            if ($kind === CriterionCatalogue::KIND_FILTER && $criterion === 'eligibility') {
                $eligible = [];

                foreach ($pool as $c) {
                    if (self::coversDemand($c, $o)) {
                        $eligible[] = $c;
                    }
                }

                $trace[] = ['stage' => 0, 'name' => 'HARD_ELIGIBILITY', 'in' => count($pool), 'out' => count($eligible)];

                if ($eligible === []) {
                    return ['winner' => null, 'reasons' => [], 'trace' => $trace, 'policy' => $identity];
                }

                $reasons[] = V1::R_ELIGIBLE;
                $pool = $eligible;
                continue;
            }

            if ($kind === CriterionCatalogue::KIND_COLLAPSE) {
                $before = count($pool);
                $pool = self::collapse($pool);
                $collapsed = true;
                $trace[] = ['stage' => 0, 'name' => 'DUPLICATE_COLLAPSE', 'in' => $before, 'out' => count($pool)];

                if (count($pool) === 1) {
                    return ['winner' => reset($pool), 'reasons' => [V1::R_SOLE_CANDIDATE], 'trace' => $trace, 'policy' => $identity];
                }

                continue;
            }

            if (count($pool) === 1) {
                break;
            }

            if ($kind === CriterionCatalogue::KIND_FILTER) {
                [$pool, $trace, $reasons] = $this->filter($criterion, $params, $pool, $o, $context, $missing, $i, $trace, $reasons);
                continue;
            }

            if ($kind === CriterionCatalogue::KIND_SCORE) {
                [$pool, $trace, $reasons] = $this->score($step, $pool, $o, $context, $missing, $i, $trace, $reasons);
                continue;
            }

            /* rank and tie_break */
            switch ($criterion) {
                case 'cold_start':
                    [$pool, $trace, $reasons] = self::coldStart($pool, (int) ($params['threshold'] ?? 1), $trace, $reasons);
                    break;
                case 'fairness':
                    [$pool, $trace, $reasons] = self::fairness($pool, (string) ($params['formula'] ?? DeficitFormula::recommended()),
                        (float) ($params['badge_band'] ?? V1::BADGE_BAND_OFF), $trace, $reasons);
                    break;
                case 'locality':
                    [$pool, $trace, $reasons] = self::locality($pool, $o, $trace, $reasons);
                    break;
                case 'lead_time':
                    [$pool, $trace, $reasons] = self::leadTime($pool, $trace, $reasons);
                    break;
                case 'capacity_margin':
                    [$pool, $trace, $reasons] = self::capacityMargin($pool, $o, $trace, $reasons);
                    break;
                case 'least_recently_allocated':
                    [$pool, $trace, $reasons] = self::leastRecentlyAllocated($pool, $trace, $reasons);
                    break;
                case 'stable_hash':
                    $salt = (string) ($params['salt'] ?? $identity);
                    $winner = StableTieBreak::pick($salt, $o, $pool);
                    $reasons[] = V1::R_STABLE_HASH_TIEBREAK;
                    $trace[] = ['stage' => 5, 'name' => 'STABLE_HASH_TIEBREAK', 'in' => count($pool), 'out' => 1,
                        'ticket' => StableTieBreak::ticket($salt, $o, $winner)];
                    $pool = [$winner];
                    break;
                default:
                    [$pool, $trace, $reasons] = $this->rankGeneric($criterion, $params, $pool, $o, $context, $missing, $i, $trace, $reasons);
            }
        }

        if (count($pool) > 1) {
            $winner = StableTieBreak::pick($identity, $o, $pool);
            $reasons[] = self::R_IMPLICIT_STABLE_HASH;
            $trace[] = ['stage' => 'end', 'name' => self::R_IMPLICIT_STABLE_HASH, 'in' => count($pool), 'out' => 1,
                'ticket' => StableTieBreak::ticket($identity, $o, $winner)];
            $pool = [$winner];
        }

        return ['winner' => reset($pool) ?: null, 'reasons' => $reasons, 'trace' => $trace, 'policy' => $identity];
    }

    /* ═════════════ V1's stages, reproduced from SolidarityV1Policy ═════════════ */

    private static function coversDemand(AllocationCandidate $c, AllocationOpportunity $o): bool
    {
        if (!$c->sellableQuantity->isComparable()) {
            return false;
        }

        return (int) $c->sellableQuantity->value() >= max(1, $o->quantity);
    }

    /** @param AllocationCandidate[] $eligible @return AllocationCandidate[] */
    private static function collapse(array $eligible): array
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

            if ($challenger > $incumbent
                || ($challenger === $incumbent && strcmp($c->offerId, $best[$id]->offerId) < 0)) {
                $best[$id] = $c;
            }
        }

        return array_values($best);
    }

    private static function coldStart(array $pool, int $threshold, array $trace, array $reasons): array
    {
        $cold = [];

        foreach ($pool as $c) {
            if ((int) $c->assignments->value() === 0 && (int) $c->eligibleOpportunities->value() >= $threshold) {
                $cold[] = $c;
            }
        }

        if ($cold === [] || count($cold) === count($pool)) {
            $trace[] = ['stage' => 1, 'name' => 'COLD_START', 'in' => count($pool),
                'out' => count($pool), 'threshold' => $threshold, 'separated' => false];

            return [$pool, $trace, $reasons];
        }

        $reasons[] = V1::R_COLD_START_TIER;
        $trace[] = ['stage' => 1, 'name' => 'COLD_START', 'in' => count($pool),
            'out' => count($cold), 'threshold' => $threshold, 'separated' => true];

        return [$cold, $trace, $reasons];
    }

    private static function fairness(array $pool, string $formula, float $band, array $trace, array $reasons): array
    {
        $deficits = [];

        foreach ($pool as $i => $c) {
            $deficits[$i] = DeficitFormula::deficit($formula, $c, $pool);
        }

        $best = max($deficits);
        $kept = [];

        foreach ($pool as $i => $c) {
            if (abs($deficits[$i] - $best) < 1e-9) {
                $kept[] = $c;
            }
        }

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
            $reasons[] = V1::R_BADGE_PREFERENCE;
        } elseif ($separated) {
            $reasons[] = V1::R_FAIRNESS_DEFICIT_HIGHER;
        }

        $trace[] = ['stage' => 2, 'name' => 'FAIRNESS_DEFICIT', 'formula' => $formula,
            'in' => count($pool), 'out' => count($kept), 'best' => round($best, 6),
            'separated' => $separated, 'badge_band' => $band, 'badge_holders_in_band' => count($inBand),
            'decided_by_badge' => $byBadge];

        return [$kept, $trace, $reasons];
    }

    private static function locality(array $pool, AllocationOpportunity $o, array $trace, array $reasons): array
    {
        $result = LocalityLadder::narrow($pool, $o);
        $kept = $result['kept'];
        $separated = count($kept) < count($pool);

        if ($separated) {
            $reasons[] = V1::R_LOCALITY . '_' . strtoupper(
                str_replace('LOCALITY_', '', LocalityLadder::label($result['best'])));
        }

        $trace[] = ['stage' => 3, 'name' => 'LOCALITY', 'in' => count($pool), 'out' => count($kept),
            'best' => LocalityLadder::label($result['best']), 'abstained' => $result['abstained'],
            'separated' => $separated];

        return [$kept, $trace, $reasons];
    }

    private static function leadTime(array $pool, array $trace, array $reasons): array
    {
        $comparable = [];

        foreach ($pool as $c) {
            if ($c->declaredLeadTimeDays->isComparable()) {
                $comparable[] = $c;
            }
        }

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
            $reasons[] = V1::R_LEAD_TIME_LOWER;
        }

        $trace[] = ['stage' => 4, 'name' => 'LEAD_TIME', 'in' => count($pool),
            'out' => count($kept), 'best' => $best, 'separated' => $separated];

        return [$kept, $trace, $reasons];
    }

    private static function capacityBand(AllocationCandidate $c, AllocationOpportunity $o): int
    {
        $q = (int) $c->sellableQuantity->value();
        $need = max(1, $o->quantity);

        return (int) min(2, intdiv($q, $need) - 1);
    }

    private static function capacityMargin(array $pool, AllocationOpportunity $o, array $trace, array $reasons): array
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

        $best = 0;

        foreach ($comparable as $c) {
            $best = max($best, self::capacityBand($c, $o));
        }

        $kept = [];

        foreach ($comparable as $c) {
            if (self::capacityBand($c, $o) === $best) {
                $kept[] = $c;
            }
        }

        $separated = count($kept) < count($pool);

        if ($separated) {
            $reasons[] = V1::R_CAPACITY_MARGIN;
        }

        $trace[] = ['stage' => 4, 'name' => 'CAPACITY_MARGIN', 'in' => count($pool),
            'out' => count($kept), 'band' => $best, 'separated' => $separated];

        return [$kept, $trace, $reasons];
    }

    private static function leastRecentlyAllocated(array $pool, array $trace, array $reasons): array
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
            $reasons[] = V1::R_LEAST_RECENTLY_ALLOCATED;
        }

        $trace[] = ['stage' => 5, 'name' => 'LEAST_RECENTLY_ALLOCATED', 'in' => count($pool),
            'out' => count($kept), 'separated' => $separated];

        return [$kept, $trace, $reasons];
    }

    /* ═══════════════════ what TWIZA composes beyond V1 ═══════════════════ */

    /**
     * One criterion's value for one partner — higher is better, NULL unknown.
     *
     * @param array<string, mixed> $params
     */
    public static function value(string $criterion, array $params, AllocationCandidate $c, array $pool,
                                 AllocationOpportunity $o, PolicyContext $context): ?float
    {
        switch ($criterion) {
            case 'cold_start':
                return ((int) $c->assignments->value() === 0
                    && (int) $c->eligibleOpportunities->value() >= (int) ($params['threshold'] ?? 1)) ? 1.0 : 0.0;
            case 'fairness':
                return DeficitFormula::deficit((string) ($params['formula'] ?? DeficitFormula::recommended()), $c, $pool);
            case 'locality':
                $rank = LocalityLadder::rank($c, $o);

                return $rank === LocalityLadder::ABSTAIN ? null : (float) $rank;
            case 'lead_time':
                return $c->declaredLeadTimeDays->isComparable() ? -(float) $c->declaredLeadTimeDays->value() : null;
            case 'capacity_margin':
                return $c->sellableQuantity->isComparable() ? (float) self::capacityBand($c, $o) : null;
            case 'least_recently_allocated':
                return $c->lastAllocatedAt->isComparable() ? -(float) $c->lastAllocatedAt->value() : null;
            case 'badge_preference':
                return $c->isBadgePreferred() ? 1.0 : 0.0;
            case 'quota':
                /* How far below its target share of this pool's orders. */
                $targets = (array) ($params['targets'] ?? []);

                if (!array_key_exists($c->cooperativeId, $targets)) {
                    return null;
                }

                $total = 0;

                foreach ($pool as $p) {
                    $total += (int) $p->assignments->value();
                }

                $share = $total > 0 ? (int) $c->assignments->value() / $total : 0.0;

                return (float) $targets[$c->cooperativeId] - $share;
        }

        /* A TWIZA factor or a performance fact, as the context holds it. */
        return $context->value($criterion, $c->cooperativeId);
    }

    private function filter(string $criterion, array $params, array $pool, AllocationOpportunity $o,
                            PolicyContext $context, string $missing, int $i, array $trace, array $reasons): array
    {
        $kept = [];
        $unknown = 0;

        foreach ($pool as $c) {
            $v = self::value($criterion, $params, $c, $pool, $o, $context);

            if ($v === null) {
                ++$unknown;

                if ($missing !== PolicyDefinition::MISSING_EXCLUDE) {
                    $kept[] = $c;
                }

                continue;
            }

            $ok = array_key_exists('equals', $params) ? abs($v - (float) $params['equals']) < 1e-9
                : ((!array_key_exists('min', $params) || $v >= (float) $params['min'] - 1e-9)
                    && (!array_key_exists('max', $params) || $v <= (float) $params['max'] + 1e-9)
                    && (array_key_exists('min', $params) || array_key_exists('max', $params) || $v > 0));

            if ($ok) {
                $kept[] = $c;
            }
        }

        /* A filter that leaves nobody decides nothing: it is recorded, and the
           field is kept — an order is never left without a supplier because a
           TWIZA condition matched nobody. */
        $empty = $kept === [];

        if ($empty) {
            $kept = $pool;
        } elseif (count($kept) < count($pool)) {
            $reasons[] = self::R_FILTER . '_' . strtoupper(str_replace(':', '_', $criterion));
        }

        $trace[] = ['stage' => 'step_' . ($i + 1), 'name' => 'FILTER', 'criterion' => $criterion,
            'in' => count($pool), 'out' => count($kept), 'unknown' => $unknown, 'matched_nobody' => $empty];

        return [$kept, $trace, $reasons];
    }

    private function rankGeneric(string $criterion, array $params, array $pool, AllocationOpportunity $o,
                                 PolicyContext $context, string $missing, int $i, array $trace, array $reasons): array
    {
        $known = [];
        $unknown = [];

        foreach ($pool as $c) {
            $v = self::value($criterion, $params, $c, $pool, $o, $context);

            if ($v === null) {
                $unknown[] = $c;
            } else {
                $known[] = [$v, $c];
            }
        }

        if ($known === []) {
            $trace[] = ['stage' => 'step_' . ($i + 1), 'name' => 'RANK', 'criterion' => $criterion,
                'in' => count($pool), 'out' => count($pool), 'separated' => false, 'reason' => 'nobody_measured'];

            return [$pool, $trace, $reasons];
        }

        $best = max(array_column($known, 0));
        $kept = $missing === PolicyDefinition::MISSING_NEUTRAL ? $unknown : [];

        foreach ($known as [$v, $c]) {
            if (abs($v - $best) < 1e-9) {
                $kept[] = $c;
            }
        }

        $separated = count($kept) < count($pool);

        if ($separated) {
            $reasons[] = self::R_RANK . '_' . strtoupper(str_replace(':', '_', $criterion));
        }

        $trace[] = ['stage' => 'step_' . ($i + 1), 'name' => 'RANK', 'criterion' => $criterion,
            'in' => count($pool), 'out' => count($kept), 'best' => round($best, 6), 'unknown' => count($unknown),
            'separated' => $separated];

        return [$kept, $trace, $reasons];
    }

    /** @param array<string, mixed> $step */
    private function score(array $step, array $pool, AllocationOpportunity $o, PolicyContext $context,
                           string $missing, int $i, array $trace, array $reasons): array
    {
        $params = (array) ($step['params'] ?? []);
        $formula = isset($step['formula']) ? Formula::parse((string) $step['formula']) : null;
        $terms = (array) ($step['terms'] ?? []);
        $criteria = $formula !== null ? $formula->criteria() : array_map(static function (array $t): string {
            return (string) $t['criterion'];
        }, $terms);
        $normalise = !empty($params['normalise']);

        /* Every value of every criterion, for the whole pool. */
        $values = [];

        foreach ($criteria as $criterion) {
            foreach ($pool as $k => $c) {
                $values[$criterion][$k] = self::value($criterion, (array) ($params[$criterion] ?? []), $c, $pool, $o, $context);
            }

            $known = array_values(array_filter($values[$criterion], static function ($v): bool { return $v !== null; }));
            sort($known);
            $median = $known === [] ? 0.0 : ($known[intdiv(count($known) - 1, 2)] + $known[intdiv(count($known), 2)]) / 2;

            if ($normalise && $known !== []) {
                $lo = $known[0];
                $hi = $known[count($known) - 1];

                foreach ($values[$criterion] as $k => $v) {
                    if ($v !== null) {
                        $values[$criterion][$k] = $hi - $lo < 1e-12 ? 0.0 : ($v - $lo) / ($hi - $lo);
                    }
                }

                $median = $hi - $lo < 1e-12 ? 0.0 : ($median - $lo) / ($hi - $lo);
            }

            if ($missing === PolicyDefinition::MISSING_NEUTRAL) {
                foreach ($values[$criterion] as $k => $v) {
                    if ($v === null) {
                        $values[$criterion][$k] = $median;
                    }
                }
            }
        }

        $scores = [];

        foreach ($pool as $k => $c) {
            $mine = [];

            foreach ($criteria as $criterion) {
                $mine[$criterion] = $values[$criterion][$k];
            }

            if ($formula !== null) {
                $s = $formula->evaluate($mine);
            } else {
                $s = 0.0;

                foreach ($terms as $t) {
                    $v = $mine[(string) $t['criterion']];

                    if ($v === null) {
                        $s = null;
                        break;
                    }

                    $s += (float) $t['weight'] * $v;
                }
            }

            $scores[$k] = $s;
        }

        $known = array_filter($scores, static function ($s): bool { return $s !== null; });

        if ($known === []) {
            $trace[] = ['stage' => 'step_' . ($i + 1), 'name' => 'SCORE', 'in' => count($pool), 'out' => count($pool),
                'separated' => false, 'reason' => 'nobody_scored'];

            return [$pool, $trace, $reasons];
        }

        $best = max($known);
        $kept = [];

        foreach ($pool as $k => $c) {
            if ($scores[$k] !== null && abs($scores[$k] - $best) < 1e-9) {
                $kept[] = $c;
            }
        }

        $separated = count($kept) < count($pool);

        if ($separated) {
            $reasons[] = self::R_SCORE . '_STEP_' . ($i + 1);
        }

        $trace[] = ['stage' => 'step_' . ($i + 1), 'name' => 'SCORE', 'formula' => $formula !== null ? $formula->source() : null,
            'in' => count($pool), 'out' => count($kept), 'best' => round($best, 6), 'separated' => $separated,
            'scores' => array_combine(array_map(static function (AllocationCandidate $c): string {
                return $c->cooperativeId;
            }, $pool), array_map(static function ($s) { return $s === null ? null : round($s, 6); }, $scores))];

        return [$kept, $trace, $reasons];
    }
}
