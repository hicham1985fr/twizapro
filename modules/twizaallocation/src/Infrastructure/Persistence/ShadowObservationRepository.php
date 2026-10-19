<?php
/**
 * TWIZA Solidarity — what the shadow record actually shows.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READS THE SHADOW LEDGER. CHANGES NO POLICY.                           │
 * │                                                                        │
 * │  Metrics are computed FROM recorded results; nothing here feeds back   │
 * │  into a decision. It lives in Infrastructure because it reads a table, │
 * │  and because `shadow_read_as_authority` deliberately forbids           │
 * │  Application, Domain and controllers from naming this one.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY GINI IS REPORTED LAST AND LABELLED SECONDARY
 *
 * P17-E1 measured that raw Gini reports an exposure-normalised policy as LESS
 * equal, because it counts allocations without asking how often each
 * cooperative was in the running. Leading with it would invite exactly the
 * wrong conclusion, so the exposure-aware figures come first and Gini carries
 * its warning in the output.
 *
 * COMPETITIVE VERSUS NON-COMPETITIVE IS THE HEADLINE
 *
 * A shadow result over a single eligible candidate is a foregone conclusion.
 * Counting it beside genuine multi-candidate decisions would inflate the
 * apparent evidence, so the two are separated everywhere and the report says
 * plainly when the competitive count is zero.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Infrastructure\Persistence;

final class ShadowObservationRepository
{
    public const VERSION = 'p17e3-shadow-observation-1.0.0';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /**
     * Every governed metric the shadow ledger can currently support.
     *
     * @param string|null $policyId restrict to one approved policy identity
     *
     * @return array<string,mixed>
     */
    public function metrics(?string $policyId = null): array
    {
        if (!$this->tableExists('ts_allocation_shadow')) {
            return ['available' => false, 'reason' => 'shadow table absent'];
        }

        $where = $policyId === null ? '' : ' WHERE `policy_id` = \'' . pSQL($policyId) . '\'';
        $rows = (array) $this->db->executeS(
            'SELECT `id_ts_allocation_opportunity` AS opp, `policy_id`, `outcome`,
                    `would_select_id_ts_cooperative` AS sel, `explanation`, `created_at`
               FROM `' . _DB_PREFIX_ . 'ts_allocation_shadow`' . $where . '
              ORDER BY `id_ts_allocation_opportunity` ASC');

        $total = count($rows);
        $byOutcome = [];
        $selections = [];
        $competitive = 0;
        $nonCompetitive = 0;
        $coldStart = 0;
        $abstained = 0;
        $tieBreak = 0;
        $locality = ['same_city' => 0, 'same_province' => 0, 'same_region' => 0,
            'other_known' => 0, 'abstained' => 0];
        $lastWinner = null;
        $repeated = 0;

        foreach ($rows as $row) {
            $outcome = (string) $row['outcome'];
            $byOutcome[$outcome] = ($byOutcome[$outcome] ?? 0) + 1;
            $trace = (string) $row['explanation'];

            /* NON_COMPETITIVE is written by the runner for a single eligible
               candidate. Its absence on a selecting outcome means the policy
               genuinely chose between two or more. */
            if ($row['sel'] !== null) {
                $id = (int) $row['sel'];
                $selections[$id] = ($selections[$id] ?? 0) + 1;

                if (self::isCompetitive($id, $trace)) {
                    ++$competitive;
                } else {
                    ++$nonCompetitive;
                }

                if ($id === $lastWinner) {
                    ++$repeated;
                }

                $lastWinner = $id;
            }

            if (strpos($trace, 'COLD_START') !== false) { ++$coldStart; }
            if (strpos($trace, 'STABLE_HASH_TIEBREAK') !== false) { ++$tieBreak; }
            if (strpos($trace, 'ABSTAIN.') !== false) { ++$abstained; }

            foreach (['LOCALITY_SAME_CITY' => 'same_city',
                      'LOCALITY_SAME_PROVINCE' => 'same_province',
                      'LOCALITY_SAME_REGION' => 'same_region',
                      'LOCALITY_KNOWN_DIFFERENT' => 'other_known'] as $needle => $key) {
                if (strpos($trace, $needle) !== false) {
                    ++$locality[$key];
                    continue 2;
                }
            }

            if ($row['sel'] !== null) {
                ++$locality['abstained'];
            }
        }

        /* Exposure comes from the OBSERVATION architecture, never from the
           shadow ledger — shadow must not become the writer of the history it
           evaluates. */
        $exposure = [];

        if ($this->tableExists('ts_allocation_candidate')) {
            foreach ((array) $this->db->executeS(
                'SELECT `id_ts_cooperative` AS id, COUNT(*) AS n,
                        SUM(CASE WHEN `is_eligible` = 1 THEN 1 ELSE 0 END) AS e
                   FROM `' . _DB_PREFIX_ . 'ts_allocation_candidate`
                  GROUP BY `id_ts_cooperative`') as $row) {
                $exposure[(int) $row['id']] = ['seen' => (int) $row['n'], 'eligible' => (int) $row['e']];
            }
        }

        $perSeller = $this->perSeller($selections, $exposure);

        return [
            'available' => true,
            'evidence' => 'NATURAL_PRODUCTION',
            'shadow_results' => $total,
            'by_outcome' => $byOutcome,

            /* The headline: how much of this is actually evidence about
               fairness, and how much is a foregone conclusion. */
            'competitive_decisions' => $competitive,
            'non_competitive_decisions' => $nonCompetitive,
            'no_selection' => $total - $competitive - $nonCompetitive,

            'cold_start_incidence' => $coldStart,
            'tie_break_invoked' => $tieBreak,
            'traces_with_abstention' => $abstained,
            'repeated_winner_rate' => $competitive + $nonCompetitive > 1
                ? round($repeated / ($competitive + $nonCompetitive - 1), 4) : 0.0,
            'locality' => $locality,
            'per_seller' => $perSeller,

            /* Last, and labelled. See the class docblock. */
            'gini_SECONDARY' => $this->gini(array_column($perSeller, 'shadow_selections')),
            'gini_warning' => 'SECONDARY — raw Gini ignores exposure and can report an '
                . 'exposure-normalised policy as less equal (P17-E1).',

            'calibration' => $competitive > 0
                ? 'competitive decisions exist'
                : 'INSUFFICIENT — no competitive decision has ever occurred',
        ];
    }

    /**
     * A decision is evidence about fairness only if somebody could have been
     * chosen instead. The runner marks a single-eligible-candidate outcome
     * RESULT.NON_COMPETITIVE; anything that selected without that marker chose
     * between two or more. Counting the two together would inflate the
     * apparent basis for calibration, which is the one number an owner would
     * read to decide whether V1 has been validated.
     *
     * @param int|null $selected cooperative chosen, or null if none was
     * @param string   $trace    the recorded explanation
     */
    public static function isCompetitive(?int $selected, string $trace): bool
    {
        if ($selected === null) {
            return false;
        }

        return strpos($trace, 'RESULT.NON_COMPETITIVE') === false;
    }
    /**
     * @param array<int,int>                    $selections
     * @param array<int,array{seen:int,eligible:int}> $exposure
     *
     * @return array<int,array<string,mixed>>
     */
    private function perSeller(array $selections, array $exposure): array
    {
        $ids = array_unique(array_merge(array_keys($selections), array_keys($exposure)));
        sort($ids);

        $totalSel = array_sum($selections);
        $totalExp = 0;

        foreach ($exposure as $e) {
            $totalExp += $e['eligible'];
        }

        $rate = $totalExp > 0 ? $totalSel / $totalExp : 0.0;
        $out = [];

        foreach ($ids as $id) {
            $sel = $selections[$id] ?? 0;
            $elig = $exposure[$id]['eligible'] ?? 0;

            $out[$id] = [
                'shadow_selections' => $sel,
                'eligible_exposure' => $elig,
                'selection_share' => $totalSel > 0 ? round($sel / $totalSel, 4) : 0.0,
                'exposure_share' => $totalExp > 0 ? round($elig / $totalExp, 4) : 0.0,
                /* The approved primary fairness quantity (E3). */
                'expected_shortfall' => round(($elig * $rate) - $sel, 4),
                'passed_over' => $elig - $sel,
            ];
        }

        return $out;
    }

    /** @param int[] $counts */
    private function gini(array $counts): float
    {
        $n = count($counts);

        if ($n === 0 || array_sum($counts) === 0) {
            return 0.0;
        }

        sort($counts);
        $cum = 0;

        foreach ($counts as $i => $v) {
            $cum += ($i + 1) * $v;
        }

        return round((2 * $cum) / ($n * array_sum($counts)) - ($n + 1) / $n, 4);
    }

    private function tableExists(string $table): bool
    {
        try {
            $rows = $this->db->executeS('SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

            return is_array($rows) && $rows !== [];
        } catch (\Throwable $e) {
            return false;
        }
    }
}
