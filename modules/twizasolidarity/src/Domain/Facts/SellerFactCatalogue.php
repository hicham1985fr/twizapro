<?php
/**
 * TWIZA Solidarity — the governed catalogue of seller performance FACTS.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FACTS ≠ SCORE ≠ POLICY ≠ ALLOCATION.                                  │
 * │                                                                        │
 * │  Every entry here answers a question of the form "how many" or "how    │
 * │  much" or "when". Not one answers "which cooperative is better", and   │
 * │  there is no weight, no rank and no composite anywhere in this file.   │
 * │                                                                        │
 * │  Whether any of these numbers should ever influence who receives the   │
 * │  next order is a POLICY decision belonging to a later governed phase.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY REFUSED FACTS ARE IN THE CATALOGUE
 *
 * Eleven of these entries are marked refused and produce no number at all.
 * They are listed rather than omitted because a name that is absent gets
 * re-invented: somebody will want `fulfilled_assignments`, will find nothing,
 * and will build it from whatever is lying around. Listed with its reason, the
 * refusal survives the person who made it — and the reason names exactly what
 * a future phase would have to build first.
 *
 * WHAT "ABSENCE MEANS" DECIDES
 *
 * The single most consequential column. `zero` says a missing row genuinely
 * counts as none; `unknown` says a missing row means the store cannot tell.
 * Get this wrong in the flattering direction and a cooperative nobody has
 * ever measured reads as a cooperative that has never failed.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Facts;

use Twiza\Solidarity\Domain\Outcome\AttributionParty;

final class SellerFactCatalogue
{
    public const VERSION = 'p17d1-seller-facts-1.0.0';

    /** A fact this phase produces. */
    public const STATUS_IMPLEMENTED = 'implemented';

    /** A fact this phase names and deliberately does not produce. */
    public const STATUS_REFUSED = 'refused';

    /* ── absence semantics ─────────────────────────────────────────────── */

    /** A missing row really does mean none of them happened. */
    public const ABSENCE_ZERO = 'zero';

    /** A missing row means the store cannot tell. NEVER a zero. */
    public const ABSENCE_UNKNOWN = 'unknown';

    /**
     * The catalogue.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function all(): array
    {
        return array_merge(self::exposure(), self::execution(), self::timing(),
            self::outcomes(), self::commercial(), self::fairness(),
            self::geography(), self::capacity(), self::rating());
    }

    /* ═══════════════════ EXPOSURE — what work arrived ════════════════════ */

    /** @return array<string,array<string,mixed>> */
    private static function exposure(): array
    {
        return [
            'assignments_recorded' => self::fact(
                'Assignment rows ever recorded naming this cooperative, in any state.',
                FactGrain::COOPERATIVE, 'assignment rows', null,
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_ZERO),

            'assignments_active' => self::fact(
                'Assignments currently holding their order line — assigned or accepted, '
                . 'not superseded, released or declined.',
                FactGrain::COOPERATIVE, 'assignment rows with an active line key',
                'assignments_recorded',
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_ZERO),

            'assignments_superseded' => self::fact(
                'Assignments replaced by a later assignment of the same line. The row is '
                . 'kept: a reassignment does not erase that the work was once here.',
                FactGrain::COOPERATIVE, 'assignment rows in the superseded state',
                'assignments_recorded',
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_ZERO),

            'assignments_released' => self::fact(
                'Assignments an operator released. Releasing is not a seller failure and '
                . 'carries no responsibility evidence of any kind.',
                FactGrain::COOPERATIVE, 'assignment rows in the cancelled state',
                'assignments_recorded',
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_ZERO),

            'distinct_order_lines_assigned' => self::fact(
                'Order lines this cooperative was assigned at least once.',
                FactGrain::COOPERATIVE, 'distinct order_detail ids', null,
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_ZERO),

            'distinct_orders_assigned' => self::fact(
                'Orders containing at least one line assigned to this cooperative. An '
                . 'order counts once however many of its lines this cooperative serves.',
                FactGrain::COOPERATIVE, 'distinct order ids', null,
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_ZERO),

            'assigned_quantity' => self::fact(
                'Units currently assigned to this cooperative. Summed over ACTIVE '
                . 'assignments only — adding superseded rows would count a reassigned '
                . 'line twice and inflate exposure by exactly the amount that moved away.',
                FactGrain::COOPERATIVE, 'sum of assigned_quantity over active rows', null,
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_ZERO),

            'first_assignment_at' => self::fact(
                'When this cooperative first received work. A timestamp, not a count: '
                . 'absent means it never has, which is not a date and not a zero.',
                FactGrain::COOPERATIVE, 'earliest created_at', null,
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_UNKNOWN),

            'last_assignment_at' => self::fact(
                'When this cooperative most recently received work.',
                FactGrain::COOPERATIVE, 'latest created_at', null,
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_UNKNOWN),
        ];
    }

    /* ═══════════ EXECUTION — did the cooperative do the work? ════════════ */

    /** @return array<string,array<string,mixed>> */
    private static function execution(): array
    {
        $noPortal = 'AssignmentStatus declares this state and NOTHING IN THE MODULE EVER '
            . 'WRITES IT: the cooperative portal does not expose the act, so no assignment '
            . 'can reach it. Inferring it from fulfilment would invent an equivalence that '
            . 'governance has not defined (P17-D1 §7).';

        return [
            'accepted_assignments' => self::refused(
                'Assignments the cooperative accepted.',
                FactGrain::COOPERATIVE, FactEvidenceSource::SELLER_ACCEPTANCE, $noPortal),

            'declined_assignments' => self::refused(
                'Assignments the cooperative declined.',
                FactGrain::COOPERATIVE, FactEvidenceSource::SELLER_ACCEPTANCE, $noPortal),

            'fulfilled_assignments' => self::refused(
                'Assignments the cooperative fulfilled.',
                FactGrain::COOPERATIVE, FactEvidenceSource::FULFILMENT_LOG,
                'Two independent gaps. The `fulfilled` assignment state has no writer; and '
                . 'a fulfilment row names an order, a reservation and a SALES POINT — never '
                . 'a cooperative. A fulfilment on an assigned line proves that the line was '
                . 'fulfilled, not that this cooperative fulfilled it, because the stock may '
                . 'have come from anywhere. The neutral count is published instead as '
                . '`fulfilments_observed_on_assigned_lines`.'),

            'unfulfilled_assignments' => self::refused(
                'Assignments that were never fulfilled.',
                FactGrain::COOPERATIVE, FactEvidenceSource::FULFILMENT_LOG,
                'Derived from `fulfilled_assignments`, which is refused. Computing it as '
                . '"assigned minus fulfilled" would turn an unmeasured quantity into a '
                . 'negative fact about the cooperative — the exact zero-versus-unknown '
                . 'error this phase exists to prevent.'),

            'fulfilments_observed_on_assigned_lines' => self::fact(
                'Fulfilment items recorded against order lines assigned to this '
                . 'cooperative. NEUTRAL BY CONSTRUCTION: it counts that a line moved, not '
                . 'that this cooperative moved it.',
                FactGrain::COOPERATIVE, 'fulfilment items joined to assigned order lines',
                'distinct_order_lines_assigned',
                FactEvidenceSource::FULFILMENT_LOG, self::ABSENCE_ZERO),
        ];
    }

    /* ═══════════════════════ TIMING — refused wholesale ══════════════════ */

    /** @return array<string,array<string,mixed>> */
    private static function timing(): array
    {
        $noClock = 'The assignment log records when work ARRIVED and nothing else. There is '
            . 'no dispatch, hand-over or delivery timestamp anywhere that names a '
            . 'cooperative, so any duration would have to be measured between two clocks '
            . 'that do not both exist. §4 permits these facts "only if timestamps actually '
            . 'support those semantics"; here they do not.';

        return [
            'fulfilment_lead_time' => self::refused('Time from assignment to fulfilment.',
                FactGrain::ASSIGNMENT, FactEvidenceSource::FULFILMENT_LOG, $noClock),
            'dispatch_delay' => self::refused('Time from assignment to dispatch.',
                FactGrain::ASSIGNMENT, FactEvidenceSource::FULFILMENT_LOG, $noClock),
            'delivery_delay' => self::refused('Time from dispatch to delivery.',
                FactGrain::ASSIGNMENT, FactEvidenceSource::FULFILMENT_LOG, $noClock),
        ];
    }

    /* ═══════════════ OUTCOMES — and whose fault, if anyone's ═════════════ */

    /** @return array<string,array<string,mixed>> */
    private static function outcomes(): array
    {
        /* Order-grain facts, and they say so. The outcome log is written at
           ORDER scope, so on an order served by two cooperatives these counts
           belong to BOTH and are divisible between neither. */
        $orderGrain = 'Counted at ORDER grain because that is the outcome log\'s scope. On an '
            . 'order served by two cooperatives this fact belongs to both and is divisible '
            . 'between neither — see `multi_cooperative_orders`.';

        return [
            'outcomes_observed' => self::fact(
                'Outcome facts recorded for orders this cooperative was assigned in. ' . $orderGrain,
                FactGrain::ORDER, 'outcome rows for assigned orders', null,
                FactEvidenceSource::OUTCOME_LOG, self::ABSENCE_ZERO),

            'outcome_responsibility_measured' => self::fact(
                'Of those outcomes, how many carry a party that the governed evidence '
                . 'actually names. THE DENOMINATOR FOR EVERY ATTRIBUTION FACT BELOW: '
                . 'without it, "0 failures" cannot be told apart from "0 measurements".',
                FactGrain::ORDER, 'outcome rows naming a party', 'outcomes_observed',
                FactEvidenceSource::OUTCOME_LOG, self::ABSENCE_ZERO),

            'customer_attributable_failures' => self::attributable(AttributionParty::CUSTOMER,
                'Outcomes the governed evidence attributes to the customer. Not a seller '
                . 'fact in any direction, and never to be netted against one.'),

            'carrier_attributable_failures' => self::attributable(AttributionParty::CARRIER,
                'Outcomes attributable to the carrier.'),

            'platform_attributable_failures' => self::attributable(AttributionParty::PLATFORM,
                'Outcomes attributable to TWIZA itself.'),

            'seller_attributable_failures' => self::attributable(AttributionParty::SELLER,
                'Outcomes the governed evidence attributes TO THIS COOPERATIVE. The only '
                . 'fact in this catalogue that is negative ABOUT the seller, and therefore '
                . 'the one held to the strictest evidence rule: it requires an attribution '
                . 'that explicitly names SELLER on evidence strong enough to name a party. '
                . 'Involvement is not responsibility.'),

            'unattributed_outcomes' => self::fact(
                'Outcomes where the party is undetermined. THIS IS NOT A SELLER FACT. '
                . '"The system does not know" is not a weak form of "the seller did it"; '
                . 'the absence of evidence is not evidence against a party.',
                FactGrain::ORDER, 'outcome rows with an undetermined party', 'outcomes_observed',
                FactEvidenceSource::OUTCOME_LOG, self::ABSENCE_ZERO),

            'outcomes_with_no_party' => self::fact(
                'Outcomes where the evidence positively establishes that NOBODY is '
                . 'answerable — a duplicate order, an ordinary completed sale. Distinct '
                . 'from undetermined, which is silence rather than an answer.',
                FactGrain::ORDER, 'outcome rows attributing to nobody', 'outcomes_observed',
                FactEvidenceSource::OUTCOME_LOG, self::ABSENCE_ZERO),

            'multi_cooperative_orders' => self::fact(
                'Orders where this cooperative served some lines and another cooperative '
                . 'served others. THE COVERAGE CAVEAT MADE COUNTABLE: every order-grain '
                . 'outcome fact above is shared with another cooperative on exactly these '
                . 'orders, and a reader who does not know the number cannot judge the rest.',
                FactGrain::COOPERATIVE, 'distinct orders with two or more cooperatives',
                'distinct_orders_assigned',
                FactEvidenceSource::ASSIGNMENT_LOG, self::ABSENCE_ZERO),
        ];
    }

    /* ═══════════════════════ COMMERCIAL EXPOSURE ═════════════════════════ */

    /** @return array<string,array<string,mixed>> */
    private static function commercial(): array
    {
        return [
            'assigned_gmv_ttc' => array_merge(self::fact(
                'The CUSTOMER-FACING amount, tax included, of the order lines currently '
                . 'assigned to this cooperative — read from the order line as PrestaShop '
                . 'stored it at the time of sale, and prorated by assigned quantity where a '
                . 'line is only partly assigned. This is exposure, not revenue and not '
                . 'turnover: the cooperative is not paid this amount.',
                FactGrain::COOPERATIVE,
                'sum over active assignments of order_detail.total_price_tax_incl '
                . '× assigned_quantity ÷ product_quantity',
                null, FactEvidenceSource::ORDER_DETAIL, self::ABSENCE_ZERO), [
                    /* Named explicitly because "recompute it from the product's
                       price today" is the obvious shortcut and would silently
                       restate every historical figure whenever a price moves. */
                    'money_kind' => 'customer_tax_incl',
                    'historical_computation' => true,
                    'tax_semantics' => 'PrestaShop\'s stored per-line values are authoritative. '
                        . 'No tax is recomputed here and no second tax engine exists. A '
                        . 'tax-exempt line carries tax_rate 0 and TTC equal to HT, and needs '
                        . 'no special case — which is fortunate, because every one of this '
                        . 'store\'s 603 order lines is currently tax-exempt.',
                ]),

            'fulfilled_gmv_ttc' => self::refused(
                'Customer TTC value of what this cooperative actually delivered.',
                FactGrain::COOPERATIVE, FactEvidenceSource::FULFILMENT_LOG,
                'Rests on `fulfilled_assignments`, which is refused: no fulfilment row names '
                . 'a cooperative. Publishing it from assigned value would restate exposure as '
                . 'delivery.'),

            'settled_supply_amount' => array_merge(self::fact(
                'What this cooperative was SETTLED for — the supply amount from the '
                . 'settlement ledger, in the currency recorded there. A DIFFERENT QUANTITY '
                . 'FROM `assigned_gmv_ttc` and never to be added to it or called by the same '
                . 'name: one is what the customer paid, the other is what the cooperative is '
                . 'owed for supplying it.',
                FactGrain::COOPERATIVE, 'sum of settlement line_amount by cooperative snapshot',
                null, FactEvidenceSource::SETTLEMENT_LOG, self::ABSENCE_ZERO), [
                    'money_kind' => 'cooperative_supply',
                    'historical_computation' => true,
                ]),
        ];
    }

    /* ══════════════ FAIRNESS — did the cooperative get a chance? ═════════ */

    /** @return array<string,array<string,mixed>> */
    private static function fairness(): array
    {
        return [
            'allocation_opportunities_seen' => self::fact(
                'Demand events observed by P17-B where this cooperative was enumerated as a '
                . 'candidate at all — the "did it ever get a look" fact. Distinguishes a '
                . 'cooperative nobody could have chosen from one repeatedly passed over.',
                FactGrain::COOPERATIVE, 'candidate rows naming this cooperative', null,
                FactEvidenceSource::OPPORTUNITY_LOG, self::ABSENCE_ZERO),

            'eligible_opportunities' => self::fact(
                'Of those, the ones where this cooperative was eligible to supply. '
                . 'Recorded from the eligibility snapshot taken AT OBSERVATION TIME, not '
                . 'recomputed from today\'s catalogue — eligibility today is not proof of '
                . 'eligibility when the order happened.',
                FactGrain::COOPERATIVE, 'candidate rows flagged eligible',
                'allocation_opportunities_seen',
                FactEvidenceSource::OPPORTUNITY_LOG, self::ABSENCE_ZERO),

            'eligible_opportunities_not_assigned' => self::fact(
                'Opportunities where this cooperative was eligible and no assignment to it '
                . 'followed. A FACT ABOUT ACCESS, NOT ABOUT QUALITY: nothing here says the '
                . 'cooperative should have been chosen, only that it could have been.',
                FactGrain::COOPERATIVE, 'eligible candidate rows with no matching assignment',
                'eligible_opportunities',
                FactEvidenceSource::OPPORTUNITY_LOG, self::ABSENCE_ZERO),
        ];
    }

    /* ═══════════════════════════ GEOGRAPHY ═══════════════════════════════ */

    /** @return array<string,array<string,mixed>> */
    private static function geography(): array
    {
        return [
            'seller_region_known' => self::fact(
                'Whether this cooperative\'s region is recorded at all. A data-completeness '
                . 'fact, carrying no preference of any kind for one region over another.',
                FactGrain::COOPERATIVE, 'cooperative region is set', null,
                FactEvidenceSource::COOPERATIVE_RECORD, self::ABSENCE_UNKNOWN),

            'assignments_with_known_customer_region' => self::fact(
                'Assignments whose order the geography resolver could place in a region. '
                . 'The denominator for any locality reading; an unresolved address is '
                . 'unknown, never "elsewhere".',
                FactGrain::COOPERATIVE, 'assignments whose opportunity resolved a region',
                'assignments_recorded',
                FactEvidenceSource::OPPORTUNITY_LOG, self::ABSENCE_ZERO),

            'same_region_assignments' => self::fact(
                'Assignments where the resolved customer region equals the cooperative\'s '
                . 'region. A COUNT, NOT A BONUS. There is no proximity score in this phase '
                . 'and no locality preference of any kind.',
                FactGrain::COOPERATIVE, 'assignments where both regions resolved and match',
                'assignments_with_known_customer_region',
                FactEvidenceSource::OPPORTUNITY_LOG, self::ABSENCE_ZERO),
        ];
    }

    /* ════════════════════ CAPACITY AND LEAD TIME ═════════════════════════ */

    /** @return array<string,array<string,mixed>> */
    private static function capacity(): array
    {
        /* P17-D2 made both of these measurable by capturing the offer's
           declared terms in the SAME read the assignment decision used. Before
           that they were refused, because the only available values were the
           offer's terms TODAY and applying those to past work is rewriting
           history rather than measuring it.

           Both are ASSIGNMENT-grain: they are facts about one decision, not
           about a cooperative. `SellerFactService::assignmentFacts()` serves
           them; the cooperative-grain reader does not, because averaging a
           declared capacity across assignments would invent a number nobody
           declared. */
        return [
            'capacity_at_assignment' => [
                'definition' => 'The production capacity this cooperative had declared, with '
                    . 'the period that gives it meaning, at the instant this line was assigned '
                    . 'to it. Neither figure constrained the assignment — capacity plays no '
                    . 'part in eligibility — but both were shown to the operator who chose.',
                'grain' => FactGrain::ASSIGNMENT,
                'numerator' => 'capacity_quantity_snapshot, qualified by capacity_period_snapshot',
                'denominator' => null,
                'evidence' => FactEvidenceSource::ASSIGNMENT_LOG,
                'evidence_requirement' => 'Both the quantity and the period must have been '
                    . 'observed. A quantity with no period is not a capacity: fifty per day '
                    . 'and fifty per month are different facts.',
                'attribution_requirement' => 'none — this fact names no responsible party',
                'time_basis' => 'assignment created_at',
                /* A declared capacity of zero is a real declaration: the source
                   column is nullable, so zero was chosen rather than left
                   blank. Absence is still unknown. */
                'zero_is_meaningful' => true,
                'absence_means' => self::ABSENCE_UNKNOWN,
                'historical_computation' => false,
                'status' => self::STATUS_IMPLEMENTED,
                'refusal' => '',
            ],

            'lead_time_at_assignment' => [
                'definition' => 'The preparation time this cooperative had declared, as a range '
                    . 'in days, at the instant this line was assigned to it. A pair, because '
                    . 'the offer model has no scalar lead time and reporting one end would '
                    . 'turn a range into a promise.',
                'grain' => FactGrain::ASSIGNMENT,
                'numerator' => 'preparation_days_min_snapshot to preparation_days_max_snapshot',
                'denominator' => null,
                'evidence' => FactEvidenceSource::ASSIGNMENT_LOG,
                'evidence_requirement' => 'Both ends must have been observed and the maximum '
                    . 'must not fall below the minimum.',
                'attribution_requirement' => 'none — this fact names no responsible party',
                'time_basis' => 'assignment created_at',
                /* ┌──────────────────────────────────────────────────────────┐
                   │  ZERO IS RECORDED FAITHFULLY AND TRUSTED BY NOBODY.      │
                   │                                                          │
                   │  `preparation_days_min`/`max` are NOT NULL DEFAULT 0 at  │
                   │  source, so a cooperative that never filled them in is   │
                   │  indistinguishable from one that genuinely prepares      │
                   │  same-day. The snapshot stores what the source said;     │
                   │  `isTrustworthyLeadTime()` refuses to read 0–0 as a      │
                   │  measured same-day capability.                           │
                   └──────────────────────────────────────────────────────────┘ */
                'zero_is_meaningful' => false,
                'absence_means' => self::ABSENCE_UNKNOWN,
                'historical_computation' => false,
                'status' => self::STATUS_IMPLEMENTED,
                'refusal' => '',
            ],
        ];
    }

    /* ═════════════════════════ CUSTOMER RATING ═══════════════════════════ */

    /** @return array<string,array<string,mixed>> */
    private static function rating(): array
    {
        return [
            'customer_rating' => self::refused(
                'What customers think of this cooperative.',
                FactGrain::COOPERATIVE, FactEvidenceSource::SELLER_RATING,
                'RATING FACT UNAVAILABLE — NO GOVERNED EVIDENCE. No seller or cooperative '
                . 'rating system exists. The store\'s two review systems rate PRODUCTS, and '
                . 'a product rating is not a seller rating: the same product may be supplied '
                . 'by several cooperatives and no review row carries one. Substituting '
                . 'product ratings would attribute a customer\'s opinion of an item to '
                . 'whoever happened to be assigned it.'),
        ];
    }

    /* ═══════════════════════════ construction ════════════════════════════ */

    /**
     * One implemented fact.
     *
     * @return array<string,mixed>
     */
    private static function fact(
        string $definition,
        string $grain,
        string $numerator,
        ?string $denominator,
        string $evidence,
        string $absenceMeans
    ): array {
        return [
            'definition' => $definition,
            'grain' => $grain,
            'numerator' => $numerator,
            'denominator' => $denominator,
            'evidence' => $evidence,
            'evidence_requirement' => 'The evidence row must exist. Nothing is inferred.',
            'attribution_requirement' => 'none — this fact names no responsible party',
            'time_basis' => 'assignment created_at',
            'zero_is_meaningful' => $absenceMeans === self::ABSENCE_ZERO,
            'absence_means' => $absenceMeans,
            'historical_computation' => true,
            'status' => self::STATUS_IMPLEMENTED,
            'refusal' => '',
        ];
    }

    /**
     * A failure fact attributed to one party.
     *
     * Whether it is implemented is decided by asking the governed sources
     * whether they can produce that party at all — not by a constant here.
     *
     * @return array<string,mixed>
     */
    private static function attributable(string $party, string $definition): array
    {
        $producible = SellerResponsibilityPolicy::partyIsProducible($party);

        return [
            'definition' => $definition,
            'grain' => FactGrain::ORDER,
            'numerator' => 'outcome rows attributing responsibility to ' . $party,
            'denominator' => 'outcome_responsibility_measured',
            'evidence' => FactEvidenceSource::OUTCOME_LOG,
            'evidence_requirement' => 'AttributionEvidence must permit naming a party. '
                . 'Insufficient evidence yields UNDETERMINED, never this party.',
            'attribution_requirement' => 'The governed attribution must explicitly name '
                . $party . '. Involvement in the order is not sufficient and never becomes '
                . 'sufficient.',
            'time_basis' => 'outcome observed_at',
            'zero_is_meaningful' => $producible,
            /* THE DECISION THIS WHOLE PHASE TURNS ON. If nothing can produce
               the party, a missing row means the store cannot tell — and
               reporting zero would read as a clean record. */
            'absence_means' => $producible ? self::ABSENCE_ZERO : self::ABSENCE_UNKNOWN,
            'historical_computation' => true,
            'status' => $producible ? self::STATUS_IMPLEMENTED : self::STATUS_REFUSED,
            'refusal' => $producible ? '' : self::noPartyPathRefusal($party),
            'party' => $party,
        ];
    }

    private static function noPartyPathRefusal(string $party): string
    {
        return 'No governed evidence in this installation can name ' . $party . '. The '
            . 'activated order-state map never attributes to it, and the operator '
            . 'reason/evidence whitelist cannot propose it under any reason. The fact is '
            . 'therefore NOT MEASURABLE, which is not the same as zero: reporting 0 here '
            . 'would read as a clean record earned, rather than a question never asked.';
    }

    /**
     * A fact this phase names and refuses.
     *
     * @return array<string,mixed>
     */
    private static function refused(
        string $definition,
        string $grain,
        string $evidence,
        string $why
    ): array {
        return [
            'definition' => $definition,
            'grain' => $grain,
            'numerator' => 'not computed',
            'denominator' => null,
            'evidence' => $evidence,
            'evidence_requirement' => 'unsatisfiable in this installation',
            'attribution_requirement' => 'n/a',
            'time_basis' => 'n/a',
            'zero_is_meaningful' => false,
            'absence_means' => self::ABSENCE_UNKNOWN,
            'historical_computation' => false,
            'status' => self::STATUS_REFUSED,
            'refusal' => $why,
        ];
    }

    /* ═══════════════════════════ lookups ═════════════════════════════════ */

    /** @return string[] */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function has(?string $code): bool
    {
        return $code !== null && array_key_exists($code, self::all());
    }

    /** @return array<string,mixed>|null */
    public static function entry(string $code): ?array
    {
        $all = self::all();

        return $all[$code] ?? null;
    }

    public static function isImplemented(string $code): bool
    {
        $entry = self::entry($code);

        return $entry !== null && $entry['status'] === self::STATUS_IMPLEMENTED;
    }

    /** @return string[] */
    public static function implementedCodes(): array
    {
        return array_keys(array_filter(self::all(), static function (array $e) {
            return $e['status'] === self::STATUS_IMPLEMENTED;
        }));
    }

    /** @return string[] */
    public static function refusedCodes(): array
    {
        return array_keys(array_filter(self::all(), static function (array $e) {
            return $e['status'] === self::STATUS_REFUSED;
        }));
    }

    /**
     * Does every entry carry every governance descriptor §4 demands?
     *
     * Checked by a diagnostic rather than trusted, because the failure mode is
     * a fact added later with half a descriptor — which reads as governed.
     *
     * @return string[] offending "code: field" pairs
     */
    public static function incompleteEntries(): array
    {
        $required = ['definition', 'grain', 'numerator', 'denominator', 'evidence',
            'evidence_requirement', 'attribution_requirement', 'time_basis',
            'zero_is_meaningful', 'absence_means', 'historical_computation',
            'status', 'refusal'];

        $bad = [];

        foreach (self::all() as $code => $entry) {
            foreach ($required as $field) {
                if (!array_key_exists($field, $entry)) {
                    $bad[] = $code . ': missing ' . $field;
                    continue;
                }

                /* A refused fact with no stated reason is the dangerous shape:
                   it looks governed and explains nothing. */
                if ($field === 'refusal'
                    && $entry['status'] === self::STATUS_REFUSED
                    && trim((string) $entry['refusal']) === '') {
                    $bad[] = $code . ': refused without a reason';
                }
            }

            if (!FactGrain::isValid($entry['grain'] ?? null)) {
                $bad[] = $code . ': unknown grain';
            }

            if (!FactEvidenceSource::isValid($entry['evidence'] ?? null)) {
                $bad[] = $code . ': unknown evidence source';
            }

            /* A fact whose denominator names another fact that does not exist
               cannot be read at all. */
            $denominator = $entry['denominator'] ?? null;

            if ($denominator !== null && !array_key_exists($denominator, self::all())) {
                $bad[] = $code . ': denominator names an unknown fact';
            }
        }

        return $bad;
    }
}
