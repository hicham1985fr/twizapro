<?php
/**
 * TWIZA Solidarity — what the operational allocator has actually done.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY, AND THAT IS AN INVARIANT, NOT A HABIT.                     │
 * │                                                                        │
 * │  A monitoring query that created an exposure row, a candidate or a     │
 * │  reservation would change the fairness facts the next allocation is    │
 * │  judged against. Looking at the system must not be an event in it.     │
 * │  This class contains no INSERT, UPDATE, DELETE or REPLACE, and a test  │
 * │  asserts that it never will.                                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * It reads the authoritative tables rather than keeping its own. There is no
 * second analytics truth to drift out of step with the first.
 *
 * It lives in Infrastructure because `shadow_read_as_authority` forbids
 * src/Application, src/Domain and controllers from naming the shadow table at
 * all — and this class compares shadow against operational, which is exactly
 * the read that check exists to keep out of decision-making code.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Allocation\OperationalAllocationGate;
use Twiza\Solidarity\Domain\Allocation\OperationalOutcome;

final class OperationalHealthRepository
{
    public const VERSION = 'p17e5-operational-health-1.0.0';

    /** @var \Db */
    private $db;

    /** @var \Twiza\Solidarity\Domain\Allocation\Port\AllocationInputs|null|false false = not asked yet */
    private $inputs = false;

    public function __construct(?\Db $db = null, ?\Twiza\Solidarity\Domain\Allocation\Port\AllocationInputs $inputs = null)
    {
        $this->db = $db ?: \Db::getInstance();

        if ($inputs !== null) {
            $this->inputs = $inputs;
        }
    }

    /** The partner core's answers (ADR-343), asked on first use; NULL = nobody answered. */
    private function inputs(): ?\Twiza\Solidarity\Domain\Allocation\Port\AllocationInputs
    {
        if ($this->inputs === false) {
            $this->inputs = \Twiza\Solidarity\Application\Allocation\Inputs::provider();
        }

        return $this->inputs;
    }

    private function table(string $name): string
    {
        return _DB_PREFIX_ . $name;
    }

    private function exists(string $name): bool
    {
        return (bool) $this->db->executeS('SHOW TABLES LIKE "' . pSQL($this->table($name)) . '"');
    }

    /**
     * The whole picture, in one read.
     *
     * @return array<string,mixed>
     */
    public function report(): array
    {
        $enabled = \Configuration::get(OperationalAllocationGate::CFG_ENABLED);
        $pilot = \Configuration::get(OperationalAllocationGate::CFG_PILOT);
        $modes = \Configuration::get(OperationalAllocationGate::CFG_MODES);

        return [
            'policy' => [
                'identity' => \Twiza\Solidarity\Application\Allocation\OperationalAllocationService
                    ::APPROVED_POLICY_IDENTITY,
                'running' => (new \Twiza\Solidarity\Domain\Policy\V1\SolidarityV1Policy())->identity(),
            ],
            'rollout' => [
                'state' => OperationalAllocationGate::state($enabled, $pilot),
                'switch' => OperationalAllocationGate::isEnabled($enabled) ? 'ON' : 'OFF',
                'scope' => OperationalAllocationGate::pilotIsUnbounded($pilot)
                    ? 'ALL OPPORTUNITIES'
                    : (OperationalAllocationGate::pilotIds($pilot) === []
                        ? '(empty — admits nobody)'
                        : implode(',', OperationalAllocationGate::pilotIds($pilot))),
                'execution_modes' => OperationalAllocationGate::allowedModes($modes),
            ],
            'opportunities' => $this->opportunities(),
            'decisions' => $this->decisions(),
            'assignments' => $this->assignments(),
            'fairness' => $this->fairness(),
            'shadow_vs_operational' => $this->comparison(),
            'natural_calibration' => $this->calibration(),
        ];
    }

    /**
     * The candidate-count distribution, kept in the three buckets E3 and E4
     * established. A single eligible candidate is a foregone conclusion and
     * must never be summed with genuine competition (§15).
     *
     * @return array<string,int>
     */
    public function opportunities(): array
    {
        if (!$this->exists('ts_allocation_opportunity')) {
            return [];
        }

        $out = ['total' => 0, 'zero_candidate' => 0, 'one_candidate' => 0, 'competitive' => 0];

        foreach ((array) $this->db->executeS(
            'SELECT `eligible_count` AS e, COUNT(*) AS n
               FROM `' . $this->table('ts_allocation_opportunity') . '`
              GROUP BY `eligible_count`') as $row) {
            $e = (int) $row['e'];
            $n = (int) $row['n'];
            $out['total'] += $n;

            if ($e === 0) {
                $out['zero_candidate'] += $n;
            } elseif ($e === 1) {
                $out['one_candidate'] += $n;
            } else {
                $out['competitive'] += $n;
            }
        }

        return $out;
    }

    /**
     * Every operational outcome, counted, with committed separated from
     * refused. A refusal is evidence that the safety machinery ran (§23) and
     * is never counted as an allocation.
     *
     * @return array<string,mixed>
     */
    public function decisions(): array
    {
        if (!$this->exists(AllocationDecisionRepository::TABLE)) {
            return ['available' => false, 'reason' => 'no decision table'];
        }

        $byOutcome = [];
        $committed = 0;
        $refused = 0;
        $competitive = 0;

        foreach ((array) $this->db->executeS(
            'SELECT `outcome`, `competitive`, COUNT(*) AS n
               FROM `' . $this->table(AllocationDecisionRepository::TABLE) . '`
              GROUP BY `outcome`, `competitive`') as $row) {
            $outcome = (string) $row['outcome'];
            $n = (int) $row['n'];
            $byOutcome[$outcome] = ($byOutcome[$outcome] ?? 0) + $n;

            if (OperationalOutcome::isCommitted($outcome)) {
                $committed += $n;

                if ((int) $row['competitive'] === 1) {
                    $competitive += $n;
                }
            } else {
                $refused += $n;
            }
        }

        /* Named individually because each one means a different thing went
           right: a stale winner stopped, a race lost, a mode undeclared. */
        $named = [];

        foreach ([OperationalOutcome::REVALIDATION_FAILED, OperationalOutcome::CONCURRENT_CONFLICT,
                  OperationalOutcome::ALREADY_ASSIGNED, OperationalOutcome::INVALID_EXECUTION_MODE,
                  OperationalOutcome::RETRY_EXHAUSTED, OperationalOutcome::RESERVATION_FAILED,
                  OperationalOutcome::PILOT_SCOPE_REJECTED, OperationalOutcome::OPERATIONAL_DISABLED,
                  OperationalOutcome::NO_ELIGIBLE_CANDIDATE] as $outcome) {
            $named[$outcome] = (int) ($byOutcome[$outcome] ?? 0);
        }

        return [
            'available' => true,
            'total' => $committed + $refused,
            'committed' => $committed,
            'competitive_committed' => $competitive,
            'non_competitive_committed' => $committed - $competitive,
            'refused' => $refused,
            'by_outcome' => $named,
        ];
    }

    /**
     * Automatic versus manual, which must stay distinguishable (§34 of E4).
     *
     * @return array<string,int>
     */
    public function assignments(): array
    {
        /* The assignment ledger is the partner core's: asked, not read
           (ADR-343). Nobody answering reports nothing, as a missing ledger did. */
        $inputs = $this->inputs();

        return $inputs === null ? [] : $inputs->assignmentCounts();
    }

    /**
     * Exposure against committed allocation, per cooperative.
     *
     * Exposure comes from the candidate evidence, never from the decision
     * ledger — deriving it from decisions would measure the allocator looking
     * rather than the shop selling. And no score is produced here: monitoring
     * reports, it does not rank (§16).
     *
     * @return array<int,array<string,mixed>>
     */
    public function fairness(): array
    {
        if (!$this->exists('ts_allocation_candidate')
            || !$this->exists(AllocationDecisionRepository::TABLE)) {
            return [];
        }

        $exposure = [];

        foreach ((array) $this->db->executeS(
            'SELECT `id_ts_cooperative` AS id, COUNT(*) AS seen,
                    SUM(CASE WHEN `is_eligible` = 1 THEN 1 ELSE 0 END) AS eligible
               FROM `' . $this->table('ts_allocation_candidate') . '`
              GROUP BY `id_ts_cooperative`') as $row) {
            $exposure[(int) $row['id']] = [
                'seen' => (int) $row['seen'], 'eligible' => (int) $row['eligible'], 'allocated' => 0];
        }

        foreach ((new AllocationDecisionRepository($this->db))->committedPerCooperative()
                 as $id => $n) {
            if (!isset($exposure[$id])) {
                $exposure[$id] = ['seen' => 0, 'eligible' => 0, 'allocated' => 0];
            }

            $exposure[$id]['allocated'] = $n;
        }

        $totalEligible = 0;
        $totalAllocated = 0;

        foreach ($exposure as $row) {
            $totalEligible += $row['eligible'];
            $totalAllocated += $row['allocated'];
        }

        $out = [];

        foreach ($exposure as $id => $row) {
            /* The share this cooperative would have received if every eligible
               exposure had been equally likely to end in an allocation. */
            $expected = $totalEligible > 0
                ? ($row['eligible'] / $totalEligible) * $totalAllocated : 0.0;

            $out[$id] = [
                'eligible_exposure' => $row['eligible'],
                'allocated' => $row['allocated'],
                'expected_share' => round($expected, 4),
                'actual_share' => $totalAllocated > 0
                    ? round($row['allocated'] / $totalAllocated, 4) : 0.0,
                'expected_shortfall' => round($expected - $row['allocated'], 4),
                'passed_over' => max(0, $row['eligible'] - $row['allocated']),
                'cold_start' => $row['allocated'] === 0 && $row['eligible'] > 0,
            ];
        }

        return $out;
    }

    /**
     * What shadow said, against what actually happened (§20).
     *
     * Difference is not failure. Shadow answers "what would the policy
     * choose"; the allocator answers "what could still be committed". A
     * revalidation that refused a stale winner is the machinery working, and
     * reporting it as a mismatch to be corrected would invite exactly the
     * feedback loop §21 forbids.
     *
     * @return array<string,mixed>
     */
    public function comparison(): array
    {
        if (!$this->exists('ts_allocation_shadow')
            || !$this->exists(AllocationDecisionRepository::TABLE)) {
            return ['available' => false, 'reason' => 'shadow or decision evidence absent'];
        }

        $rows = (array) $this->db->executeS(
            'SELECT s.`id_ts_allocation_opportunity` AS opportunity,
                    s.`would_select_id_ts_cooperative` AS shadow_would,
                    d.`selected_id_ts_cooperative` AS operational_did,
                    d.`outcome` AS outcome
               FROM `' . $this->table('ts_allocation_shadow') . '` s
               INNER JOIN `' . $this->table(AllocationDecisionRepository::TABLE) . '` d
                  ON d.`id_ts_allocation_opportunity` = s.`id_ts_allocation_opportunity`
              ORDER BY s.`id_ts_allocation_opportunity`');

        $match = 0;
        $differ = 0;
        $notComparable = 0;
        $detail = [];

        foreach ($rows as $row) {
            $would = $row['shadow_would'] === null ? null : (int) $row['shadow_would'];
            $did = $row['operational_did'] === null ? null : (int) $row['operational_did'];
            $outcome = (string) $row['outcome'];

            if (!OperationalOutcome::isCommitted($outcome) || $would === null) {
                $verdict = 'NOT_COMPARABLE';
                $notComparable++;
            } elseif ($would === $did) {
                $verdict = 'MATCH';
                $match++;
            } else {
                $verdict = 'DIFFER';
                $differ++;
            }

            $detail[] = ['opportunity' => (int) $row['opportunity'], 'shadow_would' => $would,
                'operational_did' => $did, 'outcome' => $outcome, 'verdict' => $verdict,
                'reason' => $verdict === 'DIFFER' ? self::whyDiffer($outcome) : ''];
        }

        return ['available' => true, 'compared' => count($rows), 'match' => $match,
            'differ' => $differ, 'not_comparable' => $notComparable,
            'detail' => array_slice($detail, 0, 25)];
    }

    /**
     * The legitimate reasons an operational answer differs from shadow's.
     *
     * Stated as a lookup rather than inferred, so nobody reads a difference as
     * a defect that needs the policy changed.
     */
    private static function whyDiffer(string $outcome): string
    {
        $reasons = [
            OperationalOutcome::SELECTED =>
                'facts moved between the shadow run and the commit',
            OperationalOutcome::SINGLE_ELIGIBLE =>
                'the field narrowed to one candidate before the commit',
        ];

        return $reasons[$outcome] ?? 'the operational path revalidated and the shadow path did not';
    }

    /**
     * Competitive opportunities that came from real demand, not from a fixture.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THIS COUNT ONCE READ "SUFFICIENT" BECAUSE A TEST HAD JUST RUN.    │
     * │                                                                    │
     * │  The first version counted every opportunity with two or more      │
     * │  eligible candidates. Development fixtures produce exactly that,   │
     * │  so leftover synthetic rows made the module report that natural    │
     * │  fairness calibration had been achieved. It had not. Nothing in    │
     * │  the shop had changed.                                            │
     * │                                                                    │
     * │  An opportunity is synthetic if any of its candidates belongs to a │
     * │  fixture cooperative — the established `TEST-` prefix. Excluded    │
     * │  here rather than filtered by the caller, because the caller that  │
     * │  forgets is the one that publishes the wrong number.               │
     * └────────────────────────────────────────────────────────────────────┘
     */
    public function competitiveNatural(): int
    {
        if (!$this->exists('ts_allocation_opportunity')) {
            return 0;
        }

        $inputs = $this->inputs();
        $fixtures = $inputs === null ? null : $inputs->testCooperativeIds();

        if (!$this->exists('ts_allocation_candidate') || $fixtures === null) {
            /* Without the candidate evidence, or without the partner core to
               say which partners are fixtures, synthetic rows cannot be told
               apart. Report none rather than risk reporting a fixture as
               natural: under-claiming is recoverable, over-claiming is not. */
            return 0;
        }

        /* The TEST-… partners come from the partner core (ADR-343); the
           question is otherwise the one this method always asked. */
        $synthetic = $fixtures === [] ? '' : '
                AND NOT EXISTS (
                    SELECT 1 FROM `' . $this->table('ts_allocation_candidate') . '` c
                     WHERE c.`id_ts_allocation_opportunity` = o.`id_ts_allocation_opportunity`
                       AND c.`id_ts_cooperative` IN (' . implode(',', array_map('intval', $fixtures)) . '))';

        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . $this->table('ts_allocation_opportunity') . '` o
              WHERE o.`eligible_count` >= 2' . $synthetic);
    }
    /**
     * Is there enough natural competition to say anything about fairness?
     *
     * @return array<string,mixed>
     */
    public function calibration(): array
    {
        $natural = $this->competitiveNatural();

        $all = (int) ($this->opportunities()['competitive'] ?? 0);

        return [
            'natural_competitive_opportunities' => $natural,
            'competitive_opportunities_including_synthetic' => $all,
            'synthetic_competitive_opportunities' => max(0, $all - $natural),
            'status' => $natural > 0 ? 'SUFFICIENT' : 'INSUFFICIENT',
            'note' => $natural > 0
                ? 'natural competitive opportunities exist; fairness behaviour can be observed'
                : 'NATURAL_VALIDATION_PENDING_ONBOARD_1 — every competitive decision so far '
                    . 'was synthetic, which proves the engineering and nothing about real demand',
        ];
    }
}
