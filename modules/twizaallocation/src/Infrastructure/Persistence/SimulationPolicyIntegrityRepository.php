<?php
/**
 * TWIZA Solidarity — is the offline policy still offline, and still honest?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS FILE INSPECTS THE LABORATORY. IT NEVER ENTERS IT.                │
 * │                                                                        │
 * │  The first version of this repository imported the policy and ran it,  │
 * │  because a behavioural check is stronger than a source scan. The       │
 * │  module's own P17-C firewall rejected it within minutes, and it was    │
 * │  right twice over:                                                     │
 * │                                                                        │
 * │   1. diagnostics run in the BACK OFFICE, and the simulator refuses to  │
 * │      run outside the CLI — so every behavioural check would have       │
 * │      thrown on the screen it was meant to reassure;                    │
 * │   2. a production class that imports the laboratory is exactly the     │
 * │      dependency the firewall exists to forbid, whatever its motive.    │
 * │                                                                        │
 * │  So the behavioural assertions live in the CLI test suite, where they  │
 * │  can actually run, and what remains here is inspection.                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A simulator becomes an allocator one innocent commit at a time. Somebody
 * needs the winner in a controller "just to log it"; somebody adds an insert
 * to keep a record; somebody swaps the hash for the cooperative id because it
 * reads better in a test. None of those looks like switching on automatic
 * allocation, and together they are.
 *
 * ADR-165 throughout: this file names the tokens it hunts for, so it exempts
 * itself by filename, assembles the riskiest needles from parts, and reads
 * every source with comments stripped — a docblock explaining that randomness
 * is forbidden must not register as randomness.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class SimulationPolicyIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsAllocation';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'SimulationPolicyIntegrityRepository.php';

    /**
     * The directories this repository polices, named with slashes only.
     *
     * P17-E4 promoted the pure V1 kernel out of the laboratory and into
     * `Domain/Policy/V1/` so an operational allocator could reach the approved
     * policy without production code naming `Simulation\\`. These checks follow
     * it. They matter MORE there than they did here: the classes are now
     * reachable from a request path, so "the policy writes nothing, reserves
     * nothing and assigns nothing" stops being a laboratory nicety and becomes
     * the boundary that keeps the allocator's authority in one place.
     */
    private const POLICY_DIRS = ['/Domain/Policy/V1/', '/Simulation/V1/'];

    /** The classes that DECIDE, as opposed to those that report. */
    private const DECIDING = ['StableTieBreak.php', 'SolidarityV1Policy.php', 'DeficitFormula.php',
        'LocalityLadder.php', 'BaselinePolicy.php', 'AllocationCandidate.php', 'FeatureValue.php'];

    /** @var ModuleSourceIndex */
    private $source;

    public function __construct(?ModuleSourceIndex $source = null)
    {
        $this->source = $source ?? new ModuleSourceIndex();
    }

    /** @return array<int,array{key:string,severity:string,count:int,sample:string,target:string}> */
    public function runAll(): array
    {
        return [
            $this->requestPathReachesPolicy(),
            $this->policyCanWrite(),
            $this->policyCanReserveStock(),
            $this->refusedFeatureUsed(),
            $this->missingValueCoercedToZero(),
            $this->tieBreakUsesClockOrRandom(),
            $this->tieBreakIsPositional(),
            $this->policyVersionMissing(),
            $this->duplicateOffersNotCollapsed(),
            $this->checksOmittedFromRunAll(),
        ];
    }

    /* ═════════════════════ it must stay unreachable ══════════════════ */

    /**
     * Does anything a browser can reach mention the offline policy?
     *
     * The module-wide firewall already forbids production code from naming the
     * laboratory at all. This is the narrower, louder question about the one
     * namespace that can choose a cooperative if anybody lets it.
     */
    private function requestPathReachesPolicy(): array
    {
        $needles = ['Solidarity' . 'V1Policy', 'Allocation' . 'Candidate', 'Simulation' . 'Run'];
        $hits = [];

        foreach ($this->source->paths(['controllers']) as $path) {
            $code = $this->source->withoutComments($path);

            foreach ($needles as $n) {
                if (strpos($code, $n) !== false) {
                    $hits[] = basename($path) . ':' . $n;
                }
            }
        }

        return $this->result('sim_policy_reachable_from_request', count($hits),
            implode(', ', array_slice($hits, 0, self::SAMPLE_LIMIT)));
    }

    /** Can the offline namespace write to the database at all? */
    private function policyCanWrite(): array
    {
        return $this->scanOffline('sim_policy_writes_to_database',
            ['Db::' . 'getInstance', '->' . 'insert(', '->' . 'update(', '->' . 'execute(',
             'INSERT ' . 'INTO', 'DELETE ' . 'FROM']);
    }

    /** Can it touch stock, reservations or assignments? */
    private function policyCanReserveStock(): array
    {
        return $this->scanOffline('sim_policy_touches_stock_or_assignment',
            ['Reservation' . 'Repository', 'StockMovement' . 'Repository',
             'ts_' . 'reservation', 'ts_' . 'stock_movement', 'ts_' . 'order_line_assignment']);
    }

    /** Does the offline policy read a feature P17-E0 refused? */
    private function refusedFeatureUsed(): array
    {
        return $this->scanOffline('sim_policy_reads_refused_feature',
            ['execution_' . 'reliability', 'acceptance_' . 'rate', 'dispatch_' . 'speed',
             'delivery_' . 'speed', 'seller_fault_' . 'rate', 'realised_' . 'turnover',
             'customer_' . 'satisfaction', 'settled_' . 'turnover']);
    }

    /**
     * Is a deciding class turning a missing measurement into a number?
     *
     * Scoped to the deciding classes on purpose. A metrics table tallying
     * `$seen[$id] ?? 0` over a PHP array is not substituting a measurement,
     * and scanning it would train everybody to ignore this check.
     */
    private function missingValueCoercedToZero(): array
    {
        $needles = ['?' . '? 0', '?' . '? 0.0', 'isComparable() ? ' . '$', 'forDisplay(' . '\'0\''];
        $hits = [];

        foreach ($this->offlineFiles() as $path) {
            if (!in_array(basename($path), self::DECIDING, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($needles as $n) {
                if (strpos($code, $n) !== false) {
                    $hits[] = basename($path) . ':' . trim($n);
                }
            }
        }

        return $this->result('sim_policy_coerces_missing_to_zero', count($hits),
            implode(', ', array_slice($hits, 0, self::SAMPLE_LIMIT)));
    }

    /** Does anything that decides consult the clock or a random source? */
    private function tieBreakUsesClockOrRandom(): array
    {
        $needles = ['mt_' . 'rand(', 'ra' . 'nd(', 'random_' . 'int(', 'shuf' . 'fle(',
            'micro' . 'time(', 'hr' . 'time(', 'ti' . 'me()', 'uni' . 'qid('];
        $hits = [];

        foreach ($this->offlineFiles() as $path) {
            if (!in_array(basename($path), self::DECIDING, true)) {
                continue;
            }

            $code = $this->source->withoutComments($path);

            foreach ($needles as $n) {
                if (strpos($code, $n) !== false) {
                    $hits[] = basename($path) . ':' . trim($n);
                }
            }
        }

        return $this->result('sim_tiebreak_uses_clock_or_random', count($hits),
            implode(', ', array_slice($hits, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has the tie-break become positional?
     *
     * Two halves, and both are needed. A digest must be computed, AND the
     * shapes that quietly return "whatever came first" must be absent —
     * because an implementation can hash diligently and then hand back
     * `$candidates[0]` two lines later.
     */
    private function tieBreakIsPositional(): array
    {
        $source = $this->sourceOf('StableTieBreak.php');

        if ($source === null) {
            return $this->result('sim_tiebreak_is_positional', 1, 'StableTieBreak.php is missing');
        }

        $problems = [];

        if (strpos($source, 'hash(' . '\'sha256\'') === false) {
            $problems[] = 'no sha256 digest is computed';
        }

        foreach (['$candidates[' . '0]', 're' . 'set($candidates)', 'cur' . 'rent($candidates)',
                  'array_' . 'shift($candidates)'] as $positional) {
            if (strpos($source, $positional) !== false) {
                $problems[] = 'returns ' . $positional;
            }
        }

        /* And the opportunity key must be in the digest, or every tie in the
           run would resolve to the same cooperative forever. */
        if (strpos($source, '$o->key') === false) {
            $problems[] = 'the opportunity identity is not hashed';
        }

        return $this->result('sim_tiebreak_is_positional', count($problems), implode('; ', $problems));
    }

    /** Is the policy version present, and does it move with the parameters? */
    private function policyVersionMissing(): array
    {
        $source = $this->sourceOf('SolidarityV1Policy.php');

        if ($source === null) {
            return $this->result('sim_policy_version_missing', 1, 'SolidarityV1Policy.php is missing');
        }

        $problems = [];

        if (!preg_match('/const VERSION = \'[^\']+\'/', $source)) {
            $problems[] = 'no non-empty VERSION constant';
        }

        /* identity() must fold the parameters in. A version that ignored them
           would let two policies with different thresholds file results under
           one name, and §21 forbids mutating what a historical name meant. */
        if (!preg_match('/function identity\(\).*?json_encode\(\$this->params\)/s', $source)) {
            $problems[] = 'identity() does not fold the parameters in';
        }

        return $this->result('sim_policy_version_missing', count($problems), implode('; ', $problems));
    }

    /**
     * Does the policy still collapse a cooperative's offers before comparing?
     *
     * Source-shaped, and asserted as ORDER: the collapse has to happen before
     * any stage runs, because collapsing afterwards would let three offers
     * take part in three comparisons and only then be merged.
     */
    private function duplicateOffersNotCollapsed(): array
    {
        $source = $this->sourceOf('SolidarityV1Policy.php');

        if ($source === null) {
            return $this->result('sim_duplicate_offers_not_collapsed', 1, 'policy source missing');
        }

        $collapse = strpos($source, 'collapseTo' . 'Cooperatives($eligible)');
        $firstStage = strpos($source, 'applyStage(');

        $problems = [];

        if ($collapse === false) {
            $problems[] = 'offers are never collapsed to one fairness identity';
        } elseif ($firstStage !== false && $collapse > $firstStage) {
            $problems[] = 'offers are collapsed only after the stages have run';
        }

        return $this->result('sim_duplicate_offers_not_collapsed', count($problems),
            implode('; ', $problems));
    }

    /**
     * Is a check defined here but never run?
     *
     * The quietest failure of all: a diagnostic that exists, passes review and
     * is not in `runAll()`. It reports perfect health forever because it never
     * reports anything.
     *
     * A HELPER is called by another method; a CHECK is called only by
     * `runAll()`. Deriving the distinction that way means a new helper never
     * has to be added to an exemption list somebody would forget.
     */
    private function checksOmittedFromRunAll(): array
    {
        $reflection = new \ReflectionClass(self::class);
        $source = $this->source->withoutComments($reflection->getFileName());
        $body = '';

        if (preg_match('/function runAll\(\): array\s*\{(.*?)\n    \}/s', $source, $m)) {
            $body = $m[1];
        }

        $elsewhere = str_replace($body, '', $source);
        $missing = [];

        foreach ($reflection->getMethods(\ReflectionMethod::IS_PRIVATE) as $method) {
            if ($method->class !== self::class
                || (string) $method->getReturnType() !== 'array') {
                continue;
            }

            if (substr_count($elsewhere, '$this->' . $method->getName() . '(') > 0) {
                continue;
            }

            if (strpos($body, '$this->' . $method->getName() . '()') === false) {
                $missing[] = $method->getName();
            }
        }

        return $this->result('sim_check_omitted_from_runall', count($missing),
            implode(', ', array_slice($missing, 0, self::SAMPLE_LIMIT)));
    }

    /* ═══════════════════════════ plumbing ════════════════════════════ */

    /** @return string[] */
    private function offlineFiles(): array
    {
        $out = [];

        foreach ($this->source->paths(['src']) as $path) {
            if (basename($path) === self::SELF) {
                continue;
            }

            foreach (self::POLICY_DIRS as $dir) {
                if (strpos($path, $dir) !== false) {
                    $out[] = $path;
                    break;
                }
            }
        }

        return $out;
    }

    private function sourceOf(string $basename): ?string
    {
        foreach ($this->offlineFiles() as $path) {
            if (basename($path) === $basename) {
                return $this->source->withoutComments($path);
            }
        }

        return null;
    }

    /** @param string[] $needles */
    private function scanOffline(string $key, array $needles): array
    {
        $hits = [];

        foreach ($this->offlineFiles() as $path) {
            $code = $this->source->withoutComments($path);

            foreach ($needles as $n) {
                if (strpos($code, $n) !== false) {
                    $hits[] = basename($path) . ':' . trim($n);
                }
            }
        }

        return $this->result($key, count($hits), implode(', ', array_slice($hits, 0, self::SAMPLE_LIMIT)));
    }

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function result(string $key, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => self::SEVERITY_ERROR, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }
}
