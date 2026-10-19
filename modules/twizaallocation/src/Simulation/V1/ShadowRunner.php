<?php
/**
 * TWIZA Solidarity — what V1 WOULD have decided, and why.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SHADOW IS EVIDENCE, NEVER AUTHORITY.                                  │
 * │                                                                        │
 * │  Nothing this class returns may change which cooperative receives an   │
 * │  order, any order state, stock, reservation, fulfilment, email,        │
 * │  payment or total. No customer can tell it exists.                     │
 * │                                                                        │
 * │  It does not persist. It computes a result and hands it back; the CLI  │
 * │  decides whether to record it. Keeping the decision and the write in   │
 * │  different objects is what makes `--dry-run` honest rather than a      │
 * │  flag somebody has to remember to check.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THREE OUTCOMES, AND THE MIDDLE ONE IS NOT A DECISION
 *
 *   NO_ELIGIBLE_CANDIDATE  nobody could serve it. Not an error, not a reason
 *                          to fabricate a seller, and currently the answer for
 *                          every opportunity this shop has observed.
 *   SINGLE_ELIGIBLE        exactly one candidate. Recorded as NON-COMPETITIVE,
 *                          because reporting it as a fairness outcome would
 *                          claim the stages did work they never did.
 *   WOULD_SELECT           two or more competed and the policy chose.
 *
 * FAILURE IS ISOLATED BY CONSTRUCTION
 *
 * Every path returns a result object; none throws to the caller. A shadow
 * evaluation that fails must never be able to roll back an order, block a
 * payment or stop a confirmation.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Simulation\V1;

use Twiza\Allocation\Domain\Policy\V1\ProductionSnapshotAdapter;
use Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy;

use Twiza\Allocation\Domain\Allocation\OpportunityInput;
use Twiza\Allocation\Simulation\SimulationGuard;

final class ShadowRunner
{
    public const VERSION = 'p17e3-shadow-runner-1.0.0';

    public const NO_ELIGIBLE_CANDIDATE = 'no_eligible_candidate';
    public const SINGLE_ELIGIBLE = 'single_eligible';
    public const WOULD_SELECT = 'would_select';
    public const SHADOW_FAILED = 'shadow_failed';

    /**
     * @var object anything with choose(), identity() and parameters()
     *
     * Deliberately not type-hinted to `SolidarityV1Policy`, which is `final`
     * by design and therefore cannot be substituted in a test. `SimulationRun`
     * already takes a policy the same way, so this follows the convention
     * rather than inventing an interface for one caller.
     */
    private $policy;

    public function __construct($policy = null)
    {
        $this->policy = $policy ?? new SolidarityV1Policy();
    }

    /**
     * Evaluate one governed snapshot.
     *
     * @return array{
     *     outcome:string, selected:?int, competitive:bool, candidates:int,
     *     policy_id:string, policy_version:string, policy_parameters:string,
     *     snapshot_fingerprint:string, reasons:string[], explanation:string
     * }
     */
    public function evaluate(OpportunityInput $input): array
    {
        SimulationGuard::assertAllowed();

        $fingerprint = self::fingerprint($input);
        $eligible = $input->eligible();
        $count = count($eligible);

        $base = [
            'selected' => null,
            'competitive' => false,
            'candidates' => $count,
            'policy_id' => $this->policy->identity(),
            'policy_version' => SolidarityV1Policy::VERSION,
            'policy_parameters' => json_encode($this->policy->parameters()),
            'snapshot_fingerprint' => $fingerprint,
        ];

        /* ── ZERO ─────────────────────────────────────────────────────────
           Not an error and not a failure of the policy: nobody could serve
           it. The reasons come from E2, which knows why. */
        if ($count === 0) {
            return array_merge($base, [
                'outcome' => self::NO_ELIGIBLE_CANDIDATE,
                'reasons' => array_merge(['RESULT.NO_ELIGIBLE_CANDIDATE'], $input->reasons()),
                'explanation' => self::explain('RESULT.NO_ELIGIBLE_CANDIDATE',
                    $input->reasons(), $fingerprint),
            ]);
        }

        try {
            $result = $this->policy->choose(
                ProductionSnapshotAdapter::candidates($input),
                ProductionSnapshotAdapter::opportunity($input));
        } catch (\Throwable $e) {
            /* Classified, never leaked. The exception class is safe to record;
               its message may carry data a shadow row has no business holding. */
            return array_merge($base, [
                'outcome' => self::SHADOW_FAILED,
                'reasons' => ['RESULT.SHADOW_FAILED', 'ERROR.' . self::classify($e)],
                'explanation' => self::explain('RESULT.SHADOW_FAILED',
                    ['ERROR.' . self::classify($e)], $fingerprint),
            ]);
        }

        $winner = $result['winner'];

        if ($winner === null) {
            return array_merge($base, [
                'outcome' => self::NO_ELIGIBLE_CANDIDATE,
                'reasons' => array_merge(['RESULT.POLICY_SELECTED_NONE'], $result['reasons']),
                'explanation' => self::explain('RESULT.POLICY_SELECTED_NONE',
                    $result['reasons'], $fingerprint),
            ]);
        }

        /* ── ONE ──────────────────────────────────────────────────────────
           A foregone conclusion, and labelled as one. The fairness stages did
           not choose; there was nothing to choose between. */
        $competitive = $count >= 2;
        $outcome = $competitive ? self::WOULD_SELECT : self::SINGLE_ELIGIBLE;
        $reasons = array_merge(
            ['RESULT.' . strtoupper($outcome)],
            $competitive ? [] : ['RESULT.NON_COMPETITIVE'],
            array_map(static function (string $r): string {
                return 'STAGE.' . $r;
            }, $result['reasons']));

        return array_merge($base, [
            'outcome' => $outcome,
            'selected' => (int) $winner->cooperativeId,
            'competitive' => $competitive,
            'reasons' => $reasons,
            'explanation' => self::explain('RESULT.' . strtoupper($outcome), $reasons, $fingerprint),
        ]);
    }

    /**
     * A deterministic identity for what was evaluated.
     *
     * Hashed over the snapshot's own canonical array — candidates already
     * sorted by cooperative, offer ids sorted and deduplicated — so the same
     * marketplace facts always produce the same fingerprint whatever order
     * SQL returned them in. Nothing volatile is included: no clock, no row
     * ids beyond the governed identities, no secrets.
     */
    public static function fingerprint(OpportunityInput $input): string
    {
        return substr(hash('sha256', (string) json_encode($input->toArray())), 0, 16);
    }

    /**
     * The explanation column is varchar(255), so the trace is compacted rather
     * than truncated mid-token: the reason CODES are the machine-readable
     * truth and they are what survives. Human prose is derived elsewhere.
     *
     * @param string[] $reasons
     */
    private static function explain(string $head, array $reasons, string $fingerprint): string
    {
        $tail = implode(' ', array_slice(array_unique($reasons), 0, 8));
        $text = $head . ' | ' . $tail . ' | snap:' . $fingerprint;

        return strlen($text) <= 255 ? $text : substr($text, 0, 252) . '...';
    }

    /** A safe error classification — never the message, never a stack trace. */
    private static function classify(\Throwable $e): string
    {
        $parts = explode('\\', get_class($e));

        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '_', end($parts)));
    }
}
