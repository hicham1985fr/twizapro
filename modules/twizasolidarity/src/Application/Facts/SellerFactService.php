<?php
/**
 * TWIZA Solidarity — the factual API a future allocation policy may read.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS CLASS ANSWERS "HOW MANY" AND "HOW MUCH". IT NEVER ANSWERS        │
 * │  "WHICH ONE".                                                          │
 * │                                                                        │
 * │  There is no method here that returns a score, a rank, a weight, a     │
 * │  recommendation, a winner or a sorted list of cooperatives. Facts come │
 * │  back keyed by cooperative id, in the order they were asked for, and   │
 * │  the caller may not infer anything from that order.                    │
 * │                                                                        │
 * │  Whether any of these numbers should ever decide who serves the next   │
 * │  order is a POLICY question for a later governed phase.                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHERE ZERO AND UNKNOWN ARE ACTUALLY DECIDED
 *
 * `resolve()` is the only place in the module that turns a missing row into
 * an answer, and it takes three different decisions from the same absence:
 *
 *   the evidence source has no producer  →  NO_EVIDENCE_PATH  (never resolves)
 *   the source is empty store-wide       →  NO_OBSERVATIONS   (will resolve)
 *   the source has rows, this one has 0  →  MEASURED 0        (a real zero)
 *
 * The third is the only honest zero, and it is the only one that says a
 * cooperative genuinely has none of something.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Facts;

use Twiza\Solidarity\Domain\Assignment\AssignmentTermsSnapshot;
use Twiza\Solidarity\Domain\Facts\FactEvidenceSource;
use Twiza\Solidarity\Domain\Facts\FactGrain;
use Twiza\Solidarity\Domain\Facts\FactWindow;
use Twiza\Solidarity\Domain\Facts\MeasuredValue;
use Twiza\Solidarity\Domain\Facts\MeasurementState;
use Twiza\Solidarity\Domain\Facts\SellerFactCatalogue;
use Twiza\Solidarity\Domain\Facts\SellerResponsibilityPolicy;
use Twiza\Solidarity\Domain\Outcome\AttributionParty;
use Twiza\Solidarity\Infrastructure\Persistence\SellerFactRepository;

final class SellerFactService
{
    public const VERSION = 'p17d1-seller-fact-service-1.0.0';

    /** @var SellerFactRepository */
    private $repository;

    /** @var array<string,int>|null memoised per instance: one query, not one per fact */
    private $evidenceCounts;

    public function __construct(?SellerFactRepository $repository = null)
    {
        $this->repository = $repository ?? new SellerFactRepository();
    }

    /**
     * Every governed fact about one cooperative.
     *
     * @return array<string,MeasuredValue>
     */
    public function factsForCooperative(
        int $idCooperative,
        string $window = FactWindow::LIFETIME,
        ?string $now = null
    ): array {
        $all = $this->factsForCooperatives([$idCooperative], $window, $now);

        return $all[$idCooperative] ?? [];
    }

    /**
     * The same, for many cooperatives, without asking the database N times.
     *
     * The returned array is keyed by cooperative id and carries no ordering
     * meaning of any kind — see the note at the top of this class.
     *
     * @param int[] $cooperativeIds
     *
     * @return array<int,array<string,MeasuredValue>>
     */
    public function factsForCooperatives(
        array $cooperativeIds,
        string $window = FactWindow::LIFETIME,
        ?string $now = null
    ): array {
        if (!FactWindow::isValid($window)) {
            $window = FactWindow::LIFETIME;
        }

        $ids = [];

        foreach ($cooperativeIds as $id) {
            $id = (int) $id;

            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        if ($ids === []) {
            return [];
        }

        $since = FactWindow::since($window, $now ?? date('Y-m-d H:i:s'));

        /* ONE query per fact family, for the whole list. Nine queries answer
           one cooperative and nine answer a hundred. */
        $assignment = $this->repository->assignmentFacts($ids, $since);
        $value = $this->repository->assignedValue($ids, $since);
        $parties = $this->repository->outcomeFactsByParty($ids, $since);
        $shared = $this->repository->multiCooperativeOrders($ids);
        $fulfilment = $this->repository->fulfilmentTouches($ids);
        $settled = $this->repository->settledSupply($ids);
        $opportunity = $this->repository->opportunityFacts($ids);
        $locality = $this->repository->localityFacts($ids);
        $regions = $this->repository->cooperativeRegions($ids);

        $out = [];

        foreach ($ids as $id) {
            $out[$id] = $this->assemble($id, $window,
                $assignment[$id] ?? [], $value[$id] ?? [], $parties[$id] ?? [],
                $shared[$id] ?? null, $fulfilment[$id] ?? null, $settled[$id] ?? [],
                $opportunity[$id] ?? [], $locality[$id] ?? [], $regions[$id] ?? null);
        }

        return $out;
    }

    /**
     * The facts about ONE assignment decision.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  A SEPARATE READER BECAUSE IT IS A SEPARATE GRAIN.             │
     * │                                                                │
     * │  "The capacity this cooperative had declared when it received  │
     * │  the work" is a fact about one decision. Rolled up to the      │
     * │  cooperative it would have to be averaged, and an average of   │
     * │  declared capacities is a number nobody ever declared.         │
     * │                                                                │
     * │  So `factsForCooperative()` does not return these, and this    │
     * │  does not return cooperative aggregates.                       │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<string,MeasuredValue>
     */
    public function assignmentFacts(int $idAssignment): array
    {
        $row = $this->repository->assignmentTerms($idAssignment);
        $source = FactEvidenceSource::ASSIGNMENT_LOG;

        if ($row === null) {
            /* No such assignment. Not a zero-capacity assignment. */
            return [
                'capacity_at_assignment' => MeasuredValue::unmeasured(
                    MeasurementState::NOT_APPLICABLE, $source),
                'lead_time_at_assignment' => MeasuredValue::unmeasured(
                    MeasurementState::NOT_APPLICABLE, $source),
            ];
        }

        $capacityQuantity = $row['capacity_quantity_snapshot'] === null
            ? null : (int) $row['capacity_quantity_snapshot'];
        $capacityPeriod = $row['capacity_period_snapshot'] === null
            ? null : (string) $row['capacity_period_snapshot'];
        $min = $row['preparation_days_min_snapshot'] === null
            ? null : (int) $row['preparation_days_min_snapshot'];
        $max = $row['preparation_days_max_snapshot'] === null
            ? null : (int) $row['preparation_days_max_snapshot'];

        return [
            /* Both halves or nothing. A quantity whose period was never
               observed is a number without a unit, and reporting it would
               invite whoever reads it to supply their own. */
            'capacity_at_assignment' => AssignmentTermsSnapshot::isReadableCapacity(
                $capacityQuantity, $capacityPeriod)
                    ? MeasuredValue::measured($capacityQuantity . ' per ' . $capacityPeriod,
                        null, $source)
                    : MeasuredValue::unmeasured(MeasurementState::NO_OBSERVATIONS, $source),

            /* 0–0 is stored but not reported as measured: the source column
               defaults to 0, so it cannot tell an unfilled field from a
               genuine same-day promise. */
            'lead_time_at_assignment' => AssignmentTermsSnapshot::isTrustworthyLeadTime($min, $max)
                ? MeasuredValue::measured($min . '–' . $max . ' days', null, $source)
                : MeasuredValue::unmeasured(MeasurementState::NO_OBSERVATIONS, $source),
        ];
    }

    /**
     * The same, for whichever assignment currently holds an order line.
     *
     * @return array<string,MeasuredValue>
     */
    public function activeAssignmentFactsForLine(int $idOrderDetail): array
    {
        $row = $this->repository->activeAssignmentTermsForLine($idOrderDetail);

        return $this->assignmentFacts($row === null
            ? 0 : (int) $row['id_ts_order_line_assignment']);
    }

    /**
     * What this installation can and cannot measure at all, and why.
     *
     * Independent of any cooperative: it describes the EVIDENCE, so an
     * operator can tell "nobody has failed" from "failure is not recordable"
     * before reading a single cooperative's numbers.
     *
     * @return array<string,mixed>
     */
    public function measurementCoverage(): array
    {
        $counts = $this->evidenceCounts();
        $sources = [];

        foreach (FactEvidenceSource::all() as $source) {
            $hasProducer = FactEvidenceSource::hasProducer($source);
            $rows = array_key_exists($source, $counts) ? (int) $counts[$source] : 0;

            $sources[$source] = [
                'has_producer' => $hasProducer,
                'rows_recorded' => $hasProducer ? $rows : null,
                'state' => $this->stateForSource($source, $rows),
            ];
        }

        $unmeasurable = [];

        foreach (SellerFactCatalogue::refusedCodes() as $code) {
            $entry = SellerFactCatalogue::entry($code);
            $unmeasurable[$code] = [
                'evidence' => $entry['evidence'],
                'reason' => $entry['refusal'],
            ];
        }

        return [
            'catalogue_version' => SellerFactCatalogue::VERSION,
            'responsibility_policy_version' => SellerResponsibilityPolicy::VERSION,
            'service_version' => self::VERSION,
            'repository_version' => SellerFactRepository::VERSION,
            'facts_total' => count(SellerFactCatalogue::codes()),
            'facts_implemented' => count(SellerFactCatalogue::implementedCodes()),
            'facts_refused' => count(SellerFactCatalogue::refusedCodes()),
            'sources' => $sources,
            'unmeasurable_facts' => $unmeasurable,
            /* The headline governance fact, computed rather than asserted. */
            'seller_responsibility_producible' =>
                SellerResponsibilityPolicy::sellerResponsibilityIsProducible(),
            'party_producible' => [
                AttributionParty::CUSTOMER =>
                    SellerResponsibilityPolicy::partyIsProducible(AttributionParty::CUSTOMER),
                AttributionParty::SELLER =>
                    SellerResponsibilityPolicy::partyIsProducible(AttributionParty::SELLER),
                AttributionParty::CARRIER =>
                    SellerResponsibilityPolicy::partyIsProducible(AttributionParty::CARRIER),
                AttributionParty::PLATFORM =>
                    SellerResponsibilityPolicy::partyIsProducible(AttributionParty::PLATFORM),
            ],
        ];
    }

    /* ═════════════════════════════ assembly ══════════════════════════════ */

    /**
     * @param array<string,mixed> $assignment
     * @param array<string,mixed> $value
     * @param array<string,int> $parties
     * @param array<string,mixed> $settled
     * @param array<string,mixed> $opportunity
     * @param array<string,mixed> $locality
     *
     * @return array<string,MeasuredValue>
     */
    private function assemble(
        int $idCooperative,
        string $window,
        array $assignment,
        array $value,
        array $parties,
        ?int $shared,
        ?int $fulfilment,
        array $settled,
        array $opportunity,
        array $locality,
        ?int $region
    ): array {
        $facts = [];
        $A = FactEvidenceSource::ASSIGNMENT_LOG;

        $recorded = $this->intOrNull($assignment, 'assignments_recorded');

        foreach (['assignments_recorded', 'assignments_active', 'assignments_superseded',
                  'assignments_released', 'distinct_order_lines_assigned',
                  'distinct_orders_assigned', 'assigned_quantity'] as $code) {
            $facts[$code] = $this->resolve($code, $this->intOrNull($assignment, $code),
                $this->denominatorFor($code, $recorded), $A, $window);
        }

        /* Timestamps, not counts. A cooperative that never received work has
           no first assignment — and "no date" must not become "1970". */
        foreach (['first_assignment_at', 'last_assignment_at'] as $code) {
            $at = $assignment[$code] ?? null;
            $facts[$code] = ($at === null || $at === '')
                ? $this->unmeasuredFor($A, $A, $window)
                : MeasuredValue::measured((string) $at, null, $A, $window);
        }

        /* Money. Read from the order line as stored, never recomputed — so the
           EVIDENCE is `order_detail`. But whether there is any exposure to
           measure is decided by the ASSIGNMENT log: `order_detail` is full of
           rows and none of that is exposure until a line is assigned. The two
           sources are named separately rather than left to coincide. */
        $facts['assigned_gmv_ttc'] = $this->resolve('assigned_gmv_ttc',
            isset($value['assigned_gmv_ttc']) && $value['assigned_gmv_ttc'] !== null
                ? round((float) $value['assigned_gmv_ttc'], 6) : null,
            null, FactEvidenceSource::ORDER_DETAIL, $window, $A);

        $facts += $this->outcomeFacts($parties, $window);

        $facts['multi_cooperative_orders'] = $this->resolve('multi_cooperative_orders',
            $shared, $this->intOrNull($assignment, 'distinct_orders_assigned'), $A, $window);

        $facts['fulfilments_observed_on_assigned_lines'] = $this->resolve(
            'fulfilments_observed_on_assigned_lines', $fulfilment,
            $this->intOrNull($assignment, 'distinct_order_lines_assigned'),
            FactEvidenceSource::FULFILMENT_LOG, $window);

        $facts['settled_supply_amount'] = $this->resolve('settled_supply_amount',
            isset($settled['settled_supply_amount']) && $settled['settled_supply_amount'] !== null
                ? round((float) $settled['settled_supply_amount'], 6) : null,
            null, FactEvidenceSource::SETTLEMENT_LOG, $window);

        $O = FactEvidenceSource::OPPORTUNITY_LOG;
        $seen = $this->intOrNull($opportunity, 'allocation_opportunities_seen');
        $eligible = $this->intOrNull($opportunity, 'eligible_opportunities');

        $facts['allocation_opportunities_seen'] = $this->resolve(
            'allocation_opportunities_seen', $seen, null, $O, $window);
        $facts['eligible_opportunities'] = $this->resolve(
            'eligible_opportunities', $eligible, $seen, $O, $window);
        $facts['eligible_opportunities_not_assigned'] = $this->resolve(
            'eligible_opportunities_not_assigned',
            $this->intOrNull($opportunity, 'eligible_opportunities_not_assigned'),
            $eligible, $O, $window);

        $facts += $this->localityFacts($region, $locality, $recorded, $window);

        /* Every refused fact is answered too — with no number and its reason.
           Omitting them would leave a caller to conclude the fact is zero, or
           to go and build it from whatever is nearby.

           ALWAYS `NO_EVIDENCE_PATH`, never `NO_OBSERVATIONS`. A refusal in
           this catalogue is always structural: the acceptance workflow has no
           writer, no fulfilment row names a cooperative, no clock records a
           dispatch, no evidence can name the seller. Reporting these as
           "nothing observed yet" would promise that using the store will
           eventually produce the number, and it never will. */
        foreach (SellerFactCatalogue::refusedCodes() as $code) {
            /* Never overwrites a fact already decided above. The party facts
               consult the same catalogue and answer for themselves; if this
               loop overwrote them, their answer could not be wrong — and so
               could not be tested. */
            if (array_key_exists($code, $facts)) {
                continue;
            }

            $entry = SellerFactCatalogue::entry($code);

            /* P17-D2 — an ASSIGNMENT-grain fact is not a cooperative fact,
               refused or not. `assignmentFacts()` answers those. Rolling one
               up to the cooperative would mean averaging it, and an average
               of declared capacities is a number nobody ever declared. */
            if ($entry['grain'] === FactGrain::ASSIGNMENT) {
                continue;
            }

            $facts[$code] = MeasuredValue::unmeasured(
                MeasurementState::NO_EVIDENCE_PATH, $entry['evidence'], $window);
        }

        return $facts;
    }

    /**
     * The five outcome-attribution facts, plus their shared denominator.
     *
     * @param array<string,int> $parties attribution => count
     *
     * @return array<string,MeasuredValue>
     */
    private function outcomeFacts(array $parties, string $window): array
    {
        $source = FactEvidenceSource::OUTCOME_LOG;
        $observed = array_sum($parties);
        $hasRows = $this->rows($source) > 0;

        /* How many of the observed outcomes actually NAME somebody. This is
           the denominator every attribution fact is read against; without it
           "0 seller failures" is unreadable. */
        $named = 0;

        foreach ($parties as $party => $count) {
            if (AttributionParty::namesAParty((string) $party)) {
                $named += (int) $count;
            }
        }

        $nothingYet = MeasuredValue::unmeasured(MeasurementState::NO_OBSERVATIONS, $source, $window);

        /* ┌────────────────────────────────────────────────────────────────┐
           │  A COUNT OUT OF ZERO IS NOT A ZERO COUNT.                      │
           │                                                                │
           │  Two denominators gate everything below. `$observed` is how    │
           │  many outcomes this cooperative's orders produced at all;      │
           │  `$named` is how many of those named anybody.                  │
           │                                                                │
           │  A cooperative with no outcomes has not been measured, and a   │
           │  cooperative whose outcomes all say "undetermined" has not     │
           │  been measured for RESPONSIBILITY. Reporting either as 0       │
           │  customer failures and 0 platform failures would describe an   │
           │  unexamined cooperative in exactly the words used for a        │
           │  faultless one.                                                │
           └────────────────────────────────────────────────────────────────┘ */
        $facts = [
            /* Honest at zero: the log has rows, this cooperative has none of
               them, so it genuinely produced no outcomes. */
            'outcomes_observed' => $hasRows
                ? MeasuredValue::measured($observed, null, $source, $window)
                : $nothingYet,

            'outcome_responsibility_measured' => $hasRows && $observed > 0
                ? MeasuredValue::subset($named, $observed, $source, $window)
                : $nothingYet,

            'unattributed_outcomes' => $hasRows && $observed > 0
                ? MeasuredValue::subset($this->partyCount($parties, AttributionParty::UNDETERMINED),
                    $observed, $source, $window)
                : $nothingYet,

            'outcomes_with_no_party' => $hasRows && $observed > 0
                ? MeasuredValue::subset($this->partyCount($parties, AttributionParty::NOT_APPLICABLE),
                    $observed, $source, $window)
                : $nothingYet,
        ];

        foreach ([AttributionParty::CUSTOMER, AttributionParty::SELLER,
                  AttributionParty::CARRIER, AttributionParty::PLATFORM] as $party) {
            $code = $party . '_attributable_failures';

            /* THE RULE. A party no governed evidence can name is not zero for
               this cooperative — it is unmeasurable, and stays unmeasurable
               however many outcomes were observed.

               Asked of the CATALOGUE, which derived the answer from the
               governed sources once. Asking the policy again here would put
               the same rule behind two independent gates, and a rule that two
               places enforce is a rule neither place can be tested for:
               breaking one leaves the other quietly holding it up. */
            if (!SellerFactCatalogue::isImplemented($code)) {
                $facts[$code] = MeasuredValue::unmeasured(
                    MeasurementState::NO_EVIDENCE_PATH, $source, $window);
                continue;
            }

            /* Counted out of `$named`, not out of `$observed`: the question is
               "of the outcomes that named somebody, how many named this
               party". With nothing named, there is no denominator and so no
               measurement — however many outcomes were observed. */
            $facts[$code] = $hasRows && $named > 0
                ? MeasuredValue::subset($this->partyCount($parties, $party), $named, $source, $window)
                : $nothingYet;
        }

        return $facts;
    }

    /**
     * How many observed outcomes named this party.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  THE ONE PLACE A MISSING KEY HONESTLY MEANS ZERO — AND ONLY    │
     * │  BECAUSE OF WHERE IT IS CALLED FROM.                           │
     * │                                                                │
     * │  Every caller has already established that the outcome log has │
     * │  rows and that this party is producible. Under those two       │
     * │  conditions an absent key means the party was genuinely never  │
     * │  named among outcomes that WERE measured — a real zero.        │
     * │                                                                │
     * │  Written with an explicit key test rather than `?? 0`, because │
     * │  that shape on a measurement path is exactly what              │
     * │  `fact_unknown_coerced_to_zero` exists to catch, and a rule    │
     * │  with a quiet exception in the file it governs is not a rule.  │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @param array<string,int> $parties
     */
    private function partyCount(array $parties, string $party): int
    {
        return array_key_exists($party, $parties) ? (int) $parties[$party] : 0;
    }

    /**
     * @param array<string,mixed> $locality
     *
     * @return array<string,MeasuredValue>
     */
    private function localityFacts(?int $region, array $locality, ?int $recorded, string $window): array
    {
        $C = FactEvidenceSource::COOPERATIVE_RECORD;
        $O = FactEvidenceSource::OPPORTUNITY_LOG;

        $known = $this->intOrNull($locality, 'assignments_with_known_customer_region');

        return [
            /* A completeness fact about the cooperative's own record, which
               is readable whether or not it has ever been assigned anything. */
            'seller_region_known' => $region === null
                ? MeasuredValue::unmeasured(MeasurementState::NO_OBSERVATIONS, $C, $window)
                : MeasuredValue::measured($region, null, $C, $window),

            'assignments_with_known_customer_region' => $this->resolve(
                'assignments_with_known_customer_region', $known, $recorded, $O, $window),

            'same_region_assignments' => $this->resolve('same_region_assignments',
                $this->intOrNull($locality, 'same_region_assignments'), $known, $O, $window),
        ];
    }

    /* ══════════════════ the zero-versus-unknown decision ═════════════════ */

    /**
     * Turn a value that may be missing into a fact that says why.
     *
     * `$source` is where the number COMES FROM and is what the fact reports.
     * `$gatingSource` is what decides whether there was anything to measure,
     * and is usually the same — but not always: assigned exposure is read
     * from `order_detail`, which is never empty, while whether any exposure
     * exists at all is decided by the assignment log.
     *
     * @param int|float|string|null $value
     */
    private function resolve(
        string $code,
        $value,
        ?int $denominator,
        string $source,
        string $window,
        ?string $gatingSource = null
    ): MeasuredValue {
        $gate = $gatingSource ?? $source;

        /* A fact the catalogue refuses never acquires a number, whatever the
           query returned, and its absence is always structural. */
        if (!SellerFactCatalogue::isImplemented($code)) {
            return MeasuredValue::unmeasured(
                MeasurementState::NO_EVIDENCE_PATH, $source, $window);
        }

        if ($value === null) {
            $entry = SellerFactCatalogue::entry($code);

            /* ┌──────────────────────────────────────────────────────────┐
               │  A MISSING ROW IS NOT ONE ANSWER. IT IS TWO.             │
               │                                                          │
               │  The repository returns SPARSE maps: a cooperative with  │
               │  nothing to count simply has no row. When the source     │
               │  itself HAS rows, that absence is a real zero — the      │
               │  cooperative genuinely has none of this. When the source │
               │  is empty store-wide, the same absence means nobody has  │
               │  measured anything yet.                                  │
               │                                                          │
               │  And only where the catalogue says an absence honestly   │
               │  means zero. A missing FIRST ASSIGNMENT DATE is not the  │
               │  first of January 1970.                                  │
               └──────────────────────────────────────────────────────────┘ */
            if ($this->stateForSource($gate, $this->rows($gate)) === MeasurementState::MEASURED
                && $entry !== null
                && $entry['absence_means'] === SellerFactCatalogue::ABSENCE_ZERO) {
                return MeasuredValue::measured(0, $denominator, $source, $window);
            }

            return $this->unmeasuredFor($gate, $source, $window);
        }

        return $denominator === null
            ? MeasuredValue::measured($value, null, $source, $window)
            : MeasuredValue::measured($value, $denominator, $source, $window);
    }

    /**
     * What an absence MEANS for this evidence source.
     *
     * The three-way decision, in one place, so a mutation to it fails
     * everything at once rather than quietly flattering one fact.
     */
    private function stateForSource(string $source, int $rows): string
    {
        if (!FactEvidenceSource::hasProducer($source)) {
            return MeasurementState::NO_EVIDENCE_PATH;
        }

        return $rows > 0 ? MeasurementState::MEASURED : MeasurementState::NO_OBSERVATIONS;
    }

    /**
     * An unmeasured fact, with the right reason for THIS subject.
     *
     * A source that has rows while this cooperative has none of them is
     * NO_OBSERVATIONS about the cooperative — never MEASURED, which would be
     * a measurement with nothing measured, and never NOT_APPLICABLE, which
     * would say the question does not arise.
     */
    private function unmeasuredFor(string $gate, string $source, string $window): MeasuredValue
    {
        $state = $this->stateForSource($gate, $this->rows($gate));

        return MeasuredValue::unmeasured(
            $state === MeasurementState::MEASURED ? MeasurementState::NO_OBSERVATIONS : $state,
            $source, $window);
    }

    /**
     * The denominator a count should be read against, where it has one.
     */
    private function denominatorFor(string $code, ?int $recorded): ?int
    {
        $entry = SellerFactCatalogue::entry($code);

        return ($entry !== null && $entry['denominator'] === 'assignments_recorded')
            ? $recorded
            : null;
    }

    /** @param array<string,mixed> $row */
    private function intOrNull(array $row, string $key): ?int
    {
        return array_key_exists($key, $row) && $row[$key] !== null ? (int) $row[$key] : null;
    }

    /**
     * How many evidence rows the source holds store-wide.
     *
     * A source nobody counted is treated as empty, which is the cautious
     * reading: it yields "nothing observed" rather than a number.
     */
    private function rows(string $source): int
    {
        $counts = $this->evidenceCounts();

        return array_key_exists($source, $counts) ? (int) $counts[$source] : 0;
    }

    /** @return array<string,int> */
    private function evidenceCounts(): array
    {
        if ($this->evidenceCounts === null) {
            $this->evidenceCounts = $this->repository->evidenceRowCounts();
        }

        return $this->evidenceCounts;
    }
}
