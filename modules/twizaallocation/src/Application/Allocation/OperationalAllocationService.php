<?php
/**
 * TWIZA Solidarity — turning a recommendation into an authoritative assignment.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SHADOW ASKED: "what would the policy choose?"                         │
 * │  THIS ASKS:    "can that choice still be safely committed NOW?"        │
 * │                                                                        │
 * │  They are different questions, and the second one is the reason this   │
 * │  class exists. A winner chosen from a snapshot is a PROPOSAL. Between  │
 * │  the snapshot and the commit the offer may be withdrawn, the           │
 * │  cooperative suspended, the line cancelled, or another process may     │
 * │  take it. So the load-bearing facts are re-read inside a transaction   │
 * │  and judged again before anything becomes true.                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT THIS CLASS DOES NOT DO
 *
 * It does not rank, score, weight or compare. The frozen policy does that, and
 * this class calls it exactly as the shadow runner does. When revalidation
 * refuses the winner, the runner-up from the stale ordering is NOT promoted:
 * the whole snapshot is rebuilt and the same policy runs again on fresh facts
 * (§21). Taking candidate #2 from a list that has already been proved out of
 * date would be a second, undeclared policy.
 *
 * It never reads `ts_allocation_shadow`. Shadow is observational and stays
 * that way; operational selection comes from current governed facts, the E2
 * snapshot, the approved policy and revalidation (§8).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Application\Allocation;

use Twiza\Allocation\Domain\Allocation\OperationalAllocationGate;
use Twiza\Allocation\Domain\Allocation\OperationalOutcome;
use Twiza\Allocation\Domain\Allocation\OpportunityInput;
use Twiza\Allocation\Domain\Allocation\Port\AllocationInputs;
use Twiza\Solidarity\Domain\Outcome\OrderStateOutcomeMap;
use Twiza\Solidarity\Domain\Outcome\OutcomeFact;
use Twiza\Allocation\Domain\Policy\V1\ProductionSnapshotAdapter;
use Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy;
use Twiza\Allocation\Infrastructure\Persistence\AllocationDecisionRepository;
use Twiza\Allocation\Infrastructure\Persistence\AllocationOpportunityRepository;

final class OperationalAllocationService
{
    public const VERSION = 'p17e4-operational-allocation-1.0.0';

    /**
     * How many times a fresh snapshot may be rebuilt after a losing attempt.
     *
     * Three, not "until it works". Each attempt costs a full fact reload, and
     * a line that loses three races in a row is contended enough that a human
     * should look at it rather than a loop grinding against it (§22).
     */
    public const MAX_ATTEMPTS = 3;

    /** The approved identity. A run that cannot claim it must not write. */
    public const APPROVED_POLICY_IDENTITY = 'solidarity-v1-offline-1/1743361d8a95';

    /** @var \Db */
    private $db;

    /**
     * @var mixed the E2 snapshot source
     *
     * Untyped for the same reason $policy is: CandidateMaterialiser is final,
     * and the stale-winner behaviour cannot be proved without handing this
     * class a snapshot that has deliberately gone out of date. A test that
     * cannot construct the situation cannot prove the protection against it.
     */
    private $materialiser;

    /**
     * @var AllocationInputs|null the partner core's answers (ADR-343); NULL = nobody answered
     *
     * The line's assignment, the offer, the stock and the one write outside
     * this module's tables — the automatic assignment — all go through it.
     */
    private $inputs;

    /** @var AllocationOpportunityRepository */
    private $opportunities;

    /**
     * @var mixed the provenance writer
     *
     * Untyped so a test can hand this class one that fails. The rollback
     * path is the part of an allocator most likely to be wrong and least
     * likely to be exercised in normal running, and it cannot be proved by
     * a debug flag on production code — §51 forbids that, rightly. A
     * constructor argument is the seam this module already uses.
     */
    private $decisions;

    /** @var mixed the policy for the demand at hand; untyped because it is final and stubs replace it */
    private $policy;

    /**
     * @var ActivePolicySource|null where the policy in force comes from (ADR-344 step 6);
     *                              NULL when a policy was handed in, which then runs alone
     */
    private $source;

    /** @var string the identity the running policy must have */
    private $expected = self::APPROVED_POLICY_IDENTITY;

    /**
     * @param mixed $materialiser
     * @param mixed $policy a policy to run instead of the one in force (tests)
     */
    public function __construct(
        $materialiser = null,
        ?AllocationInputs $inputs = null,
        ?AllocationOpportunityRepository $opportunities = null,
        $decisions = null,
        $policy = null,
        ?\Db $db = null,
        ?ActivePolicySource $source = null
    ) {
        $this->db = $db ?: \Db::getInstance();
        $this->inputs = $inputs ?? Inputs::provider();
        $this->materialiser = $materialiser ?: new CandidateMaterialiser(null, $this->inputs);
        $this->opportunities = $opportunities ?: new AllocationOpportunityRepository();
        $this->decisions = $decisions ?: new AllocationDecisionRepository();
        $this->policy = $policy ?: new SolidarityV1Policy();
        /* No policy handed in: the one the owner put in force for each demand. */
        $this->source = $policy === null ? ($source ?: new ActivePolicySource()) : null;
    }

    /**
     * Allocate one opportunity to a cooperative, or explain why not.
     *
     * Named for the ORDER LINE deliberately. `allocate()` in this module means
     * allocating stock — FEFO across batches, inside the reservation
     * namespace — and a structural test holds that name for it. This assigns a
     * seller to a line and touches no batch, so it must not borrow the word.
     *
     * @param bool $commit false computes everything and writes nothing (§41)
     *
     * @return array{
     *     outcome:string, id_assignment:int, selected:?int, selected_offer:?int,
     *     competitive:bool, candidates:int, eligible:int, attempts:int,
     *     policy_id:string, snapshot_fingerprint:string, reasons:string[],
     *     gate:string, id_opportunity:int, id_order_detail:int
     * }
     */
    public function allocateOrderLine(int $idOpportunity, bool $commit = true, int $idLang = 2): array
    {
        $result = [
            'outcome' => OperationalOutcome::OPPORTUNITY_MISSING,
            'id_assignment' => 0, 'selected' => null, 'selected_offer' => null,
            'competitive' => false, 'candidates' => 0, 'eligible' => 0, 'attempts' => 0,
            /* The policy in force is known once the demand is: until then, none. */
            'policy_id' => $this->source === null ? $this->policyIdentity() : '', 'snapshot_fingerprint' => '',
            'reasons' => [], 'gate' => 'open',
            'id_opportunity' => $idOpportunity, 'id_order_detail' => 0,
        ];

        /* ── the two locks ──────────────────────────────────────────────────
           A dry run is allowed past them because it writes nothing and an
           operator previewing a decision needs to see it before deciding to
           open the gate. What the gate WOULD have said is reported either
           way, so a preview never reads as permission. */
        $refusal = OperationalAllocationGate::refuse(
            $idOpportunity,
            \Configuration::get(OperationalAllocationGate::CFG_ENABLED),
            \Configuration::get(OperationalAllocationGate::CFG_PILOT));

        if ($refusal !== null) {
            $result['gate'] = $refusal;

            if ($commit) {
                return ['outcome' => $refusal, 'reasons' => ['GATE.' . strtoupper($refusal)]]
                    + $result;
            }
        }

        /* ── the approved policy, or nothing ────────────────────────────────
           A decision recorded under a name whose parameters have moved is
           worse than no decision: it claims an approval it never had. A
           policy handed in is held to the frozen identity here; the policy
           in force is held to its own once the demand says which it is. */
        if ($this->source === null && ($drift = $this->identityRefusal()) !== null) {
            return $drift + $result;
        }

        /* ── the partner core, or nothing (ADR-343) ──────────────────────
           Without it there is no offer, no stock and no way to write the
           assignment; "nobody answered" is never "nobody can serve". */
        if ($this->inputs === null) {
            return ['outcome' => OperationalOutcome::LINE_NOT_ALLOCATABLE,
                'reasons' => ['REFUSED.' . strtoupper(Inputs::UNANSWERED)]] + $result;
        }

        $opportunity = $this->opportunities->findById($idOpportunity);

        if ($opportunity === null) {
            return ['reasons' => ['REFUSED.OPPORTUNITY_MISSING']] + $result;
        }

        /* ── the policy in force for this demand (ADR-344 step 6) ───────────
           Activated by the owner, chosen by its scope, held to its identity. */
        if ($this->source !== null) {
            $inForce = $this->source->forOpportunity($opportunity);

            if ($inForce['refusal'] !== '') {
                return ['outcome' => OperationalOutcome::LINE_NOT_ALLOCATABLE,
                    'reasons' => [$inForce['refusal'], 'VERSION.' . $inForce['version']]] + $result;
            }

            $this->policy = $inForce['policy'];
            $this->expected = $inForce['expected'];
            $result['policy_id'] = $this->policyIdentity();

            if (($drift = $this->identityRefusal()) !== null) {
                return $drift + $result;
            }
        }

        $idOrderDetail = (int) ($opportunity['id_order_detail'] ?? 0);
        $idOrder = (int) ($opportunity['id_order'] ?? 0);
        $result['id_order_detail'] = $idOrderDetail;

        if ($idOrderDetail <= 0 || $idOrder <= 0) {
            return ['outcome' => OperationalOutcome::LINE_NOT_ALLOCATABLE,
                'reasons' => ['REFUSED.OPPORTUNITY_HAS_NO_ORDER_LINE']] + $result;
        }

        /* ── P17-B outcome governance (§33) ─────────────────────────────── */
        $orderRefusal = $this->orderRefusal($idOrder);

        if ($orderRefusal !== null) {
            return ['outcome' => OperationalOutcome::LINE_NOT_ALLOCATABLE,
                'reasons' => [$orderRefusal]] + $result;
        }

        /* ── already held? asked before any work is done, and asked AGAIN
              inside the transaction, because this answer can change. ────── */
        if ($this->inputs->activeAssignmentForLine($idOrderDetail) !== null) {
            return ['outcome' => OperationalOutcome::ALREADY_ASSIGNED,
                'reasons' => ['REFUSED.LINE_ALREADY_HELD']] + $result;
        }

        return $this->attempt($result, $idOpportunity, $idOrder, $idOrderDetail, $commit, $idLang);
    }

    /**
     * The bounded retry loop.
     *
     * Every attempt starts from a NEW snapshot and re-runs the same frozen
     * policy. That is the whole point: a losing attempt proves the facts moved,
     * so the next decision must be made on facts that have moved with them.
     *
     * @param array<string,mixed> $result
     *
     * @return array<string,mixed>
     */
    private function attempt(
        array $result,
        int $idOpportunity,
        int $idOrder,
        int $idOrderDetail,
        bool $commit,
        int $idLang
    ): array {
        $last = $result;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $last['attempts'] = $attempt;

            $input = $this->materialiser->forOpportunity($idOpportunity, $idLang);

            if (!$input instanceof OpportunityInput) {
                return ['outcome' => OperationalOutcome::OPPORTUNITY_MISSING,
                    'reasons' => ['REFUSED.SNAPSHOT_UNAVAILABLE']] + $last;
            }

            $eligible = $input->eligible();
            $count = count($eligible);
            $last['candidates'] = count($input->all());
            $last['eligible'] = $count;
            $last['snapshot_fingerprint'] = self::fingerprint($input);

            /* ── ZERO (§19) ───────────────────────────────────────────────
               Nobody. Not the cheapest, not the first, not an arbitrary
               cooperative. Retrying would not help: an empty pool is a fact
               about the catalogue, not a race. */
            if ($count === 0) {
                $last = ['outcome' => OperationalOutcome::NO_ELIGIBLE_CANDIDATE,
                    'reasons' => array_merge(['RESULT.NO_ELIGIBLE_CANDIDATE'],
                        $input->reasons())] + $last;

                return $this->finish($last, $commit, $idOpportunity, $idOrder, $idOrderDetail);
            }

            try {
                $choice = $this->policy->choose(
                    ProductionSnapshotAdapter::candidates($input),
                    ProductionSnapshotAdapter::opportunity($input));
            } catch (\Throwable $e) {
                $last = ['outcome' => OperationalOutcome::NO_ELIGIBLE_CANDIDATE,
                    'reasons' => ['RESULT.POLICY_THREW', 'ERROR.' . self::classify($e)]] + $last;

                return $this->finish($last, $commit, $idOpportunity, $idOrder, $idOrderDetail);
            }

            $winner = $choice['winner'];

            if ($winner === null) {
                $last = ['outcome' => OperationalOutcome::NO_ELIGIBLE_CANDIDATE,
                    'reasons' => array_merge(['RESULT.POLICY_SELECTED_NONE'],
                        $choice['reasons'])] + $last;

                return $this->finish($last, $commit, $idOpportunity, $idOrder, $idOrderDetail);
            }

            $competitive = $count >= 2;
            $offer = $this->offerFor($input, (int) $winner->cooperativeId);
            $stages = array_map(static function (string $r): string {
                return 'STAGE.' . $r;
            }, $choice['reasons']);

            $last['selected'] = (int) $winner->cooperativeId;
            $last['selected_offer'] = $offer;
            $last['competitive'] = $competitive;
            $last['reasons'] = array_merge(
                ['RESULT.PROPOSED'], $competitive ? [] : ['RESULT.NON_COMPETITIVE'], $stages);

            if ($offer <= 0) {
                $last = ['outcome' => OperationalOutcome::REVALIDATION_FAILED,
                    'reasons' => array_merge(['REFUSED.WINNER_HAS_NO_OFFER'], $stages)] + $last;

                return $this->finish($last, $commit, $idOpportunity, $idOrder, $idOrderDetail);
            }

            /* ── DRY RUN (§41) ────────────────────────────────────────────
               Everything above ran for real. Nothing below is reached, so
               there is no transaction to roll back and no external effect
               that could escape one. */
            if (!$commit) {
                return ['outcome' => OperationalOutcome::DRY_RUN,
                    'reasons' => array_merge(['RESULT.DRY_RUN'], $last['reasons'])] + $last;
            }

            $committed = $this->commitAttempt(
                $last, $idOpportunity, $idOrder, $idOrderDetail,
                (int) $winner->cooperativeId, $offer,
                (int) $input->requestedQuantity(), $competitive, $attempt, $stages,
                $idLang);

            $last = $committed;

            if (!OperationalOutcome::mayRetry($committed['outcome'])) {
                return $committed;
            }
        }

        return ['outcome' => OperationalOutcome::RETRY_EXHAUSTED,
            'reasons' => array_merge(['REFUSED.RETRY_EXHAUSTED',
                'ATTEMPTS.' . self::MAX_ATTEMPTS], $last['reasons'] ?? [])] + $last;
    }

    /**
     * One transactional attempt.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE ASSIGNMENT AND ITS PROVENANCE COMMIT TOGETHER OR NOT AT ALL.  │
     * │                                                                    │
     * │  A decision row naming an assignment that was rolled away would be │
     * │  worse than no row: it would be a record of something that never   │
     * │  happened. So the committed pair lives inside the transaction, and │
     * │  a REFUSAL is recorded afterwards, deliberately outside it, so the │
     * │  evidence that the safety machinery ran survives the rollback.     │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array<string,mixed> $last
     * @param string[]            $stages
     *
     * @return array<string,mixed>
     */
    private function commitAttempt(
        array $last,
        int $idOpportunity,
        int $idOrder,
        int $idOrderDetail,
        int $idCooperative,
        int $idOffer,
        int $quantity,
        bool $competitive,
        int $attempt,
        array $stages,
        int $idLang
    ): array {
        $this->db->execute('START TRANSACTION');

        try {
            /* Asked again, inside the transaction. The check before the loop
               was a courtesy; this one is part of the decision. */
            if ($this->inputs->activeAssignmentForLine($idOrderDetail) !== null) {
                $this->db->execute('ROLLBACK');

                return $this->recordRefusal(
                    ['outcome' => OperationalOutcome::ALREADY_ASSIGNED,
                        'reasons' => array_merge(['REFUSED.LINE_ALREADY_HELD'], $stages)] + $last,
                    $idOpportunity, $idOrder, $idOrderDetail, $attempt);
            }

            /* ── the last unit (§32) ──────────────────────────────────────
               Two attempts on the SAME line cannot both win; the unique
               active-line index settles that. Two attempts on DIFFERENT
               lines can, and measurement showed they did: one unit of stock
               took two committed allocations, because each transaction read
               availability before the other had committed anything to read. */
            $scarcity = $this->stockRefusal($idCooperative, $idOffer, $quantity, $idLang);

            if ($scarcity !== null) {
                $this->db->execute('ROLLBACK');

                /* Scope and scarcity both refuse here and must not be
                   conflated: one says "not yet allowed", the other says
                   "nothing left". Only the second is worth retrying. */
                $scoped = strpos($scarcity, 'REFUSED.EXECUTION_MODE_OUTSIDE_ROLLOUT') === 0;

                return $this->recordRefusal(
                    ['outcome' => $scoped
                        ? OperationalOutcome::PILOT_SCOPE_REJECTED
                        : OperationalOutcome::RESERVATION_FAILED,
                        'reasons' => array_merge([$scarcity], $stages)] + $last,
                    $idOpportunity, $idOrder, $idOrderDetail, $attempt);
            }

            $written = $this->inputs->assignAsSystem(
                $idOrderDetail, $idCooperative, $idOffer, $quantity);

            if (empty($written['assigned']) || (int) $written['id'] <= 0) {
                $this->db->execute('ROLLBACK');

                $reason = (string) ($written['reason'] ?? 'unknown');
                $outcome = self::classifyRefusal($reason);

                return $this->recordRefusal(
                    ['outcome' => $outcome,
                        'reasons' => array_merge(
                            ['REFUSED.' . strtoupper($reason)], $stages)] + $last,
                    $idOpportunity, $idOrder, $idOrderDetail, $attempt);
            }

            $idAssignment = (int) $written['id'];
            $outcome = $competitive
                ? OperationalOutcome::SELECTED
                : OperationalOutcome::SINGLE_ELIGIBLE;
            $reasons = array_merge(['RESULT.' . strtoupper($outcome)],
                $competitive ? [] : ['RESULT.NON_COMPETITIVE'], $stages);

            $this->decisions->record([
                'id_opportunity' => $idOpportunity,
                'id_order' => $idOrder,
                'id_order_detail' => $idOrderDetail,
                'id_assignment' => $idAssignment,
                'selected_cooperative' => $idCooperative,
                'selected_offer' => $idOffer,
                'policy_id' => $this->policyIdentity(),
                'policy_version' => $this->policyVersion(),
                'policy_parameters' => json_encode($this->policy->parameters()),
                'snapshot_fingerprint' => (string) $last['snapshot_fingerprint'],
                'candidate_count' => (int) $last['candidates'],
                'eligible_count' => (int) $last['eligible'],
                'competitive' => $competitive,
                'outcome' => $outcome,
                'explanation' => implode('|', $reasons),
                'attempt' => $attempt,
                'execution_mode' => isset($written['offer']['fulfilment_execution_mode'])
                    ? $written['offer']['fulfilment_execution_mode'] : null,
                'actor_type' => 'system',
                'actor_id' => 0,
            ]);

            $this->db->execute('COMMIT');

            return ['outcome' => $outcome, 'id_assignment' => $idAssignment,
                'reasons' => $reasons] + $last;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return $this->recordRefusal(
                ['outcome' => OperationalOutcome::REVALIDATION_FAILED,
                    'reasons' => array_merge(['REFUSED.THREW',
                        'ERROR.' . self::classify($e)], $stages)] + $last,
                $idOpportunity, $idOrder, $idOrderDetail, $attempt);
        }
    }

    /**
     * Can this cooperative still serve the quantity, given what it already owes?
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  SELLABLE IS NOT THE SAME AS UNCOMMITTED.                          │
     * │                                                                    │
     * │  Allocation creates no stock movement — fulfilment does (§56) — so  │
     * │  a cooperative holding one unit still reads as holding one unit     │
     * │  after it has been assigned a line. A second line therefore sees    │
     * │  the same unit and takes it too. Both commitments are real; only    │
     * │  one can be honoured.                                              │
     * │                                                                    │
     * │  So availability here is sellable MINUS what active assignments     │
     * │  have already promised. That is not a second reservation system:    │
     * │  it reads the assignment ledger that already exists, and the        │
     * │  governed sellable figure E2 uses, and subtracts one from the       │
     * │  other.                                                            │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * The batch rows are locked FOR UPDATE first. Without that, two
     * transactions both read "one free" before either has committed, and the
     * subtraction changes nothing. The lock is row-level and confined to one
     * cooperative's batches — the smallest thing that makes the read honest
     * (§14).
     *
     * @return string|null a reason, or null when the quantity can be served
     */
    private function stockRefusal(int $idCooperative, int $idOffer, int $quantity, int $idLang): ?string
    {
        $offer = $this->inputs->offerTerms($idOffer);

        if ($offer === null) {
            return 'REFUSED.OFFER_VANISHED';
        }

        /* ── rollout scope, by execution mode (P17-E5) ────────────────────
           Not a policy question and not an eligibility question: the offer
           may be perfectly eligible and the cooperative perfectly able, and
           the operator may still not have opened rollout to this execution
           mode yet. It defaults to the one P17-E4 proved. */
        if (!OperationalAllocationGate::isModeAllowed(
                $offer['fulfilment_execution_mode'] ?? null,
                \Configuration::get(OperationalAllocationGate::CFG_MODES))) {
            return 'REFUSED.EXECUTION_MODE_OUTSIDE_ROLLOUT.'
                . (string) ($offer['fulfilment_execution_mode'] ?? 'undeclared');
        }

        /* Only TWIZA-held stock can be counted, because only TWIZA-held stock
           is what this figure describes. A direct-cooperative line is governed
           by capacity, which P17-E4 does not model — see the phase document. */
        if ((string) $offer['fulfilment_execution_mode']
            !== \Twiza\Solidarity\Domain\Fulfillment\FulfilmentExecutionMode::TWIZA_STOCK) {
            return null;
        }

        $this->inputs->lockCooperativeStock($idCooperative);

        $sellable = 0;

        foreach ($this->inputs->governedSellable($idCooperative, $idLang) as $row) {
            if ((int) $row['id_product'] !== (int) $offer['id_product']
                || (int) $row['id_product_attribute'] !== (int) $offer['id_product_attribute']) {
                continue;
            }

            $sellable += (int) $row['public_sellable'];
        }

        $owed = $this->inputs->owedQuantity($idCooperative,
            (int) $offer['id_product'], (int) $offer['id_product_attribute']);

        if ($sellable - $owed < $quantity) {
            return 'REFUSED.STOCK_ALREADY_COMMITTED.' . $sellable . '-' . $owed . '<' . $quantity;
        }

        return null;
    }

    /**
     * Turn the assignment service's refusal into a governed outcome.
     *
     * `conflict` is the unique index speaking: another process holds the line.
     * `duplicate` is the fingerprint index speaking: this exact assignment was
     * already recorded, which is idempotency succeeding rather than
     * revalidation failing, and calling it a failure would make a repeated
     * invocation look like the world had moved when nothing had.
     * Everything else is the winner having stopped being eligible.
     */
    private static function classifyRefusal(string $reason): string
    {
        if ($reason === 'conflict') {
            return OperationalOutcome::CONCURRENT_CONFLICT;
        }

        if ($reason === 'duplicate') {
            return OperationalOutcome::ALREADY_ASSIGNED;
        }

        if ($reason === 'execution_mode_undeclared') {
            return OperationalOutcome::INVALID_EXECUTION_MODE;
        }

        return OperationalOutcome::REVALIDATION_FAILED;
    }
    /**
     * Record an outcome that committed nothing.
     *
     * Written outside any transaction on purpose. A refusal is the evidence
     * that revalidation, the unique index or the outcome map did their job,
     * and rolling it away with the attempt it describes would hide exactly the
     * behaviour worth auditing.
     *
     * @param array<string,mixed> $result
     *
     * @return array<string,mixed>
     */
    private function recordRefusal(
        array $result,
        int $idOpportunity,
        int $idOrder,
        int $idOrderDetail,
        int $attempt
    ): array {
        try {
            $this->decisions->record([
                'id_opportunity' => $idOpportunity,
                'id_order' => $idOrder,
                'id_order_detail' => $idOrderDetail,
                'id_assignment' => 0,

                /* Named, but as a proposal that did not stand — the outcome
                   column is what says nothing was committed. */
                'selected_cooperative' => $result['selected'] ?? null,
                'selected_offer' => $result['selected_offer'] ?? null,
                'policy_id' => $this->policyIdentity(),
                'policy_version' => $this->policyVersion(),
                'policy_parameters' => json_encode($this->policy->parameters()),
                'snapshot_fingerprint' => (string) ($result['snapshot_fingerprint'] ?? ''),
                'candidate_count' => (int) ($result['candidates'] ?? 0),
                'eligible_count' => (int) ($result['eligible'] ?? 0),
                'competitive' => false,
                'outcome' => (string) $result['outcome'],
                'explanation' => implode('|', (array) ($result['reasons'] ?? [])),
                'attempt' => $attempt,
                'actor_type' => 'system',
                'actor_id' => 0,
            ]);
        } catch (\Throwable $e) {
            /* A provenance write that fails must not turn a clean refusal into
               an exception the caller cannot classify. The outcome stands. */
            $result['reasons'][] = 'AUDIT.NOT_RECORDED';
        }

        return $result;
    }

    /**
     * Record a terminal, non-committing outcome and return it.
     *
     * @param array<string,mixed> $result
     *
     * @return array<string,mixed>
     */
    private function finish(
        array $result,
        bool $commit,
        int $idOpportunity,
        int $idOrder,
        int $idOrderDetail
    ): array {
        if (!$commit) {
            return $result;
        }

        return $this->recordRefusal($result, $idOpportunity, $idOrder, $idOrderDetail,
            (int) ($result['attempts'] ?? 1));
    }

    /**
     * Is the order still in a state where a line may be allocated? (§33)
     *
     * Read from the order-state id through the governed map, never from a
     * translated state name — the same order state reads differently in French
     * and Arabic, and a string comparison would allocate differently per
     * language.
     */
    private function orderRefusal(int $idOrder): ?string
    {
        $state = (int) $this->db->getValue(
            'SELECT `current_state` FROM `' . _DB_PREFIX_ . 'orders`
              WHERE `id_order` = ' . $idOrder);

        if ($state <= 0) {
            return 'REFUSED.ORDER_MISSING_OR_STATELESS';
        }

        if (!OrderStateOutcomeMap::covers($state)) {
            /* Fails closed. An ungoverned state is one nobody has decided the
               meaning of, and allocating under it would be the decision. */
            return 'REFUSED.ORDER_STATE_UNGOVERNED';
        }

        $outcome = OrderStateOutcomeMap::outcomeFor($state);

        if (OutcomeFact::isTerminal($outcome)) {
            return 'REFUSED.ORDER_TERMINAL.' . strtoupper($outcome);
        }

        return null;
    }

    /**
     * The offer to assign under, for the cooperative the policy chose.
     *
     * The policy chose a COOPERATIVE, not an offer. When one supports the line
     * with several offers the lowest id is used: deterministic, and
     * deliberately not a comparison — picking the cheapest here would smuggle
     * price into an allocation the owner decided must not consider it (§6).
     */
    private function offerFor(OpportunityInput $input, int $idCooperative): int
    {
        foreach ($input->eligible() as $candidate) {
            if ((int) $candidate->cooperativeId() !== $idCooperative) {
                continue;
            }

            $offers = $candidate->offerIds();

            if ($offers === []) {
                return 0;
            }

            return (int) min($offers);
        }

        return 0;
    }

    private function policyIdentity(): string
    {
        return (string) $this->policy->identity();
    }

    private function policyVersion(): string
    {
        return method_exists($this->policy, 'version') ? (string) $this->policy->version() : SolidarityV1Policy::VERSION;
    }

    /** @return array<string, mixed>|null the refusal, when the running policy is not the approved one */
    private function identityRefusal(): ?array
    {
        if ($this->policyIdentity() === $this->expected) {
            return null;
        }

        return ['outcome' => OperationalOutcome::LINE_NOT_ALLOCATABLE,
            'reasons' => ['REFUSED.POLICY_IDENTITY_DRIFTED',
                'EXPECTED.' . $this->expected,
                'RUNNING.' . $this->policyIdentity()]];
    }

    /** The snapshot this decision was made under, so a later reader can tell. */
    public static function fingerprint(OpportunityInput $input): string
    {
        return substr(hash('sha256', (string) json_encode($input->toArray())), 0, 16);
    }

    /** The exception's class, never its message: a message may carry data. */
    private static function classify(\Throwable $e): string
    {
        $parts = explode('\\', get_class($e));

        return strtoupper((string) end($parts));
    }
}
