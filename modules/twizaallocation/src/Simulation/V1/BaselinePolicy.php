<?php
/**
 * TWIZA Solidarity — the simple rules V1 has to beat to justify existing.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A COMPLEX POLICY THAT DOES NOT OUTPERFORM ROUND ROBIN IS A COMPLEX    │
 * │  POLICY NOBODY SHOULD SHIP (§12).                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * They live in one class rather than six because each is a single comparison
 * and the point of a control is that it is obviously simple. Six files whose
 * bodies are one line each would make them look like alternatives under
 * consideration; they are measuring sticks.
 *
 * B2 is deterministic despite being called "random": it hashes a fixed seed
 * with the opportunity key, so a run is reproducible. A control that could not
 * be reproduced would be useless for comparison — and PHP's `rand()` is
 * forbidden throughout this phase anyway.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Simulation\V1;

use Twiza\Allocation\Domain\Policy\V1\AllocationCandidate;
use Twiza\Allocation\Domain\Policy\V1\AllocationOpportunity;
use Twiza\Allocation\Domain\Policy\V1\DeficitFormula;
use Twiza\Allocation\Domain\Policy\V1\LocalityLadder;
use Twiza\Allocation\Domain\Policy\V1\StableTieBreak;

use Twiza\Allocation\Simulation\SimulationGuard;

final class BaselinePolicy
{
    /** Whatever the query returned first. The accidental policy. */
    public const B1_FIRST_CANDIDATE = 'B1_first_candidate';

    /** Deterministic pseudo-random, seeded. */
    public const B2_DETERMINISTIC_RANDOM = 'B2_deterministic_random';

    /** Strict rotation over the cooperatives seen so far. */
    public const B3_ROUND_ROBIN = 'B3_round_robin';

    /** Fewest allocations, exposure-blind. */
    public const B4_LOWEST_COUNT = 'B4_lowest_count';

    /** Closest first, fairness never consulted. */
    public const B5_LOCALITY_FIRST = 'B5_locality_first';

    /** Exposure-normalised deficit alone, with no cold start and no locality. */
    public const B6_NORMALISED_DEFICIT = 'B6_normalised_deficit';

    /** @return string[] */
    public static function all(): array
    {
        return [self::B1_FIRST_CANDIDATE, self::B2_DETERMINISTIC_RANDOM, self::B3_ROUND_ROBIN,
            self::B4_LOWEST_COUNT, self::B5_LOCALITY_FIRST, self::B6_NORMALISED_DEFICIT];
    }

    /** @var string */
    private $mode;

    /** @var int rotation cursor for B3 only */
    private $cursor = 0;

    public function __construct(string $mode)
    {
        if (!in_array($mode, self::all(), true)) {
            throw new \InvalidArgumentException('Unknown baseline: ' . $mode);
        }

        $this->mode = $mode;
    }

    public function version(): string
    {
        return $this->mode;
    }

    public function identity(): string
    {
        return $this->mode;
    }

    /** @return array<string,mixed> */
    public function parameters(): array
    {
        return ['baseline' => $this->mode];
    }

    /**
     * @param AllocationCandidate[] $candidates
     *
     * @return array{winner:?AllocationCandidate,reasons:string[],trace:array,policy:string}
     */
    public function choose(array $candidates, AllocationOpportunity $o): array
    {
        SimulationGuard::assertAllowed();

        /* Every baseline honours the SAME hard eligibility as V1, or the
           comparison would measure eligibility rather than policy. */
        $pool = [];

        foreach ($candidates as $c) {
            if ($c->sellableQuantity->isComparable()
                && (int) $c->sellableQuantity->value() >= max(1, $o->quantity)) {
                $pool[] = $c;
            }
        }

        if ($pool === []) {
            return ['winner' => null, 'reasons' => [], 'trace' => [], 'policy' => $this->mode];
        }

        $winner = $this->pick($pool, $o);

        return ['winner' => $winner, 'reasons' => [$this->mode], 'trace' => [], 'policy' => $this->mode];
    }

    /** @param AllocationCandidate[] $pool */
    private function pick(array $pool, AllocationOpportunity $o): AllocationCandidate
    {
        switch ($this->mode) {
            case self::B1_FIRST_CANDIDATE:
                return $pool[0];

            case self::B2_DETERMINISTIC_RANDOM:
                $best = null;
                $bestTicket = null;

                foreach ($pool as $c) {
                    $t = substr(hash('sha256', 'B2-SEED-1' . "\x1F" . $o->key . "\x1F" . $c->cooperativeId), 0, 16);

                    if ($bestTicket === null || strcmp($t, $bestTicket) < 0) {
                        $bestTicket = $t;
                        $best = $c;
                    }
                }

                return $best;

            case self::B3_ROUND_ROBIN:
                /* Sorted by id so the rotation is over a stable sequence and
                   not over whatever order the pool arrived in. */
                $sorted = $pool;
                usort($sorted, static function (AllocationCandidate $a, AllocationCandidate $b): int {
                    return strcmp($a->cooperativeId, $b->cooperativeId);
                });
                $pick = $sorted[$this->cursor % count($sorted)];
                ++$this->cursor;

                return $pick;

            case self::B4_LOWEST_COUNT:
                return $this->lowestBy($pool, static function (AllocationCandidate $c): float {
                    return (float) $c->assignments->value();
                });

            case self::B5_LOCALITY_FIRST:
                $narrowed = LocalityLadder::narrow($pool, $o)['kept'];

                return StableTieBreak::pick(self::B5_LOCALITY_FIRST, $o, $narrowed);

            case self::B6_NORMALISED_DEFICIT:
                $best = null;
                $bestDeficit = null;

                foreach ($pool as $c) {
                    $d = DeficitFormula::deficit(DeficitFormula::EXPECTED_SHORTFALL, $c, $pool);

                    if ($bestDeficit === null || $d > $bestDeficit + 1e-9) {
                        $bestDeficit = $d;
                        $best = $c;
                    }
                }

                return $best;
        }

        throw new \LogicException('Unreachable baseline: ' . $this->mode);
    }

    /** @param AllocationCandidate[] $pool */
    private function lowestBy(array $pool, callable $of): AllocationCandidate
    {
        $best = null;
        $bestValue = null;

        foreach ($pool as $c) {
            $v = $of($c);

            if ($bestValue === null || $v < $bestValue) {
                $bestValue = $v;
                $best = $c;
            }
        }

        return $best;
    }
}
