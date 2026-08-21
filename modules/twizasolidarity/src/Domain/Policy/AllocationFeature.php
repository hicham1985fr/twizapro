<?php
/**
 * TWIZA Solidarity — the features a V1 allocation policy is PERMITTED to read.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REGISTRY, NOT A SCORER. Nothing here ranks, weighs or chooses. It    │
 * │  answers one question: if somebody writes an allocation policy, which   │
 * │  inputs may that policy legitimately consume?                          │
 * │                                                                        │
 * │  Weights are deliberately ABSENT. Choosing them is an owner decision   │
 * │  about what TWIZA means by solidarity, and inventing a plausible set    │
 * │  here would settle that question by writing it down (P17-E0 §14).      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS EXISTS AT ALL
 *
 * The simulation layer (P17-C) already compares five allocation architectures,
 * and one of them — `NaiveBestPerformancePolicy` — ranks sellers on execution
 * performance. It runs beautifully, because `SimSeller` carries a field named
 * `$syntheticRating` and a synthetic seller performs however the scenario says.
 *
 * In production that number does not exist and cannot be computed. Measured on
 * this installation, of 33 published seller facts exactly ONE carries a value,
 * and it is a region identifier. Eight have no evidence path at all, and every
 * one of those eight is a performance or reputation fact.
 *
 * So a policy could be written today, against real class names, that is
 * unbuildable — and nothing structural would say so. The registry is that
 * missing sentence: a feature must name the governed fact it rests on, and
 * `FeatureAdmissibility` resolves whether that fact can answer.
 *
 * THE REGISTRY DOES NOT DECIDE ADMISSIBILITY
 *
 * A feature declares its SOURCE, never its own verdict. If an entry could
 * assert "admissible", the first inconvenient fact would be marked admissible
 * by hand and the gate would become decorative. Admissibility is derived from
 * `SellerFactCatalogue`, which is maintained by the measurement phase and
 * knows nothing about allocation.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Policy;

use Twiza\Solidarity\Domain\Facts\SellerFactCatalogue;

final class AllocationFeature
{
    public const VERSION = 'p17e0-allocation-features-1.0.0';

    /* ── the two classes of feature ───────────────────────────────────── */

    /**
     * A constraint that decides WHETHER a cooperative may serve this demand.
     *
     * Hard features are pass/fail and are never traded off. A cooperative that
     * fails one is not "ranked lower"; it is not a candidate.
     */
    public const HARD = 'hard';

    /**
     * A signal that influences the ORDER of candidates that already passed.
     *
     * Soft features may only reorder. They may never rescue a candidate that a
     * hard constraint refused, which is the invariant that keeps a fairness
     * preference from quietly selling goods that do not exist.
     */
    public const SOFT = 'soft';

    /* ── direction, for soft features only ────────────────────────────── */

    /** More of this makes a cooperative a better candidate. */
    public const PREFER_HIGHER = 'prefer_higher';

    /** Less of this makes a cooperative a better candidate. */
    public const PREFER_LOWER = 'prefer_lower';

    /**
     * Every feature a V1 policy may name.
     *
     * `fact` is a `SellerFactCatalogue` code, or null for a HARD constraint
     * that rests on structural state (a row being active) rather than on a
     * measurement of past behaviour.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function all(): array
    {
        return [
            /* ═══════════ HARD — eligibility, already enforced in production ═══════════
               These are registered rather than invented: each already gates
               something today. Naming them here does not switch anything on; it
               records that a V1 policy inherits them and may not relax them. */

            'cooperative_active' => self::hard(
                'The cooperative is an active tenant.',
                'ts_cooperative.active',
                'A suspended cooperative is not a slower candidate, it is not a candidate.'),

            'offer_publishable' => self::hard(
                'The cooperative publishes a usable offer for the demanded product.',
                'ts_cooperative_product_offer via AvailabilityEligibilityPolicy',
                'Enforced since P9. An offer missing required fields cannot be sold '
                . 'from, however fairly a policy would like to treat its owner.'),

            'sellable_quantity_covers_demand' => self::hard(
                'Online-sellable quantity at the serving location covers the line.',
                'CooperativeInventoryRepository::sellableByPoint (P17-D8.1)',
                'The derived quantity, not the physical count: goods in transit and '
                . 'goods already reserved for a different buyer are both unavailable.'),

            'destination_country_supported' => self::hard(
                'The delivery destination is one the marketplace serves.',
                'LocalityFact (P17-B)',
                'Structural, and deliberately not a proximity preference: an '
                . 'unsupported country is refused, a distant region is not.'),

            /* ═══════════ SOFT — solidarity signals whose absence is a real zero ═══════
               Each rests on a fact the catalogue governs as "absence means zero".
               That is what makes them safe for a marketplace with no history:
               a cooperative that has never been allocated genuinely HAS zero
               allocations. The number is not missing, it is small. */

            'never_allocated' => self::soft(
                'The cooperative has never received an allocation.',
                'assignments_recorded', self::PREFER_HIGHER,
                'The cold-start feature, and the one that matters most on a '
                . 'marketplace where every cooperative is cold. Treated as a '
                . 'distinct condition rather than "deficit is at its maximum", '
                . 'because never having been chosen is not the same as being '
                . 'behind — nobody can be behind before the first allocation.'),

            'allocation_count_deficit' => self::soft(
                'How few allocations this cooperative has had, against its peers.',
                'assignments_recorded', self::PREFER_HIGHER,
                'Fairness by turn-taking. Counts what the platform DID, not what '
                . 'the cooperative achieved, so it cannot be gamed by a seller '
                . 'and cannot punish one for an outcome nobody measured.'),

            'allocated_value_deficit' => self::soft(
                'How little value this cooperative has been allocated.',
                'assigned_gmv_ttc', self::PREFER_HIGHER,
                'Fairness by economic share rather than by headcount. Registered '
                . 'beside the count deficit because they disagree whenever order '
                . 'values differ, and which one TWIZA means is an owner decision.'),

            'passed_over_exposure' => self::soft(
                'How often this cooperative was eligible and not chosen.',
                'eligible_opportunities_not_assigned', self::PREFER_HIGHER,
                'The sharpest available fairness signal: it counts occasions the '
                . 'platform could have chosen this cooperative and did not. '
                . 'Measurable today because the opportunity observer already '
                . 'records eligibility separately from assignment.'),

            'settled_turnover' => self::soft(
                'Money actually settled to this cooperative.',
                'settled_supply_amount', self::PREFER_LOWER,
                'ADMISSIBLE BUT CURRENTLY UNINFORMATIVE — the evidence path is '
                . 'real and the settlement tables hold zero rows, so it reads '
                . 'zero for everyone and separates nobody. Registered so that it '
                . 'is available the day settlements begin, and so the difference '
                . 'between "may be used" and "would tell you anything" stays '
                . 'visible rather than being discovered later.'),

            /* ═══════════ SOFT — real, but must ABSTAIN when unmeasured ═══════════════ */

            'same_region_as_customer' => self::soft(
                'The cooperative is in the customer\'s region.',
                'seller_region_known', self::PREFER_HIGHER,
                'The only fact on this installation that carries a number today. '
                . 'Its absence means UNKNOWN, not zero, so a cooperative that has '
                . 'never recorded its region must be left out of this comparison '
                . 'rather than scored as distant — see the abstention rule in '
                . '`FeatureAdmissibility`. Scoring it zero would penalise a '
                . 'cooperative for an incomplete profile under the name of '
                . 'proximity.'),

            /* ═══════════ SOFT — REFUSED FOR V1: no evidence path exists ══════════════
               Registered, not omitted. A refused feature that is written down
               cannot be re-proposed as a fresh idea, and the entry carries the
               reason so the next reader inherits the finding instead of the
               conclusion. Every one of these is a performance or reputation
               signal, which is the whole shape of what V1 cannot know. */

            'acceptance_rate' => self::refused(
                'How often the cooperative accepts work offered to it.',
                'accepted_assignments', self::PREFER_HIGHER),

            'execution_reliability' => self::refused(
                'How often the cooperative fulfils what it was assigned.',
                'fulfilled_assignments', self::PREFER_HIGHER),

            'dispatch_speed' => self::refused(
                'How quickly the cooperative dispatches.',
                'dispatch_delay', self::PREFER_LOWER),

            'delivery_speed' => self::refused(
                'How quickly the customer receives the goods.',
                'delivery_delay', self::PREFER_LOWER),

            'seller_fault_rate' => self::refused(
                'How often an order failed through the seller\'s fault.',
                'seller_attributable_failures', self::PREFER_LOWER),

            'realised_turnover' => self::refused(
                'Value the cooperative actually delivered.',
                'fulfilled_gmv_ttc', self::PREFER_LOWER),

            'customer_satisfaction' => self::refused(
                'What customers think of this cooperative.',
                'customer_rating', self::PREFER_HIGHER),
        ];
    }

    /* ═══════════════════════════ construction ════════════════════════════ */

    /** @return array<string,mixed> */
    private static function hard(string $definition, string $source, string $rationale): array
    {
        return [
            'definition' => $definition,
            'class' => self::HARD,
            'fact' => null,
            'structural_source' => $source,
            'direction' => null,
            'rationale' => $rationale,
        ];
    }

    /** @return array<string,mixed> */
    private static function soft(
        string $definition,
        string $fact,
        string $direction,
        string $rationale
    ): array {
        return [
            'definition' => $definition,
            'class' => self::SOFT,
            'fact' => $fact,
            'structural_source' => null,
            'direction' => $direction,
            'rationale' => $rationale,
        ];
    }

    /**
     * A soft feature whose fact the measurement phase has refused.
     *
     * It is shaped exactly like an admissible one ON PURPOSE. There is no
     * `'refused' => true` marker, because a marker written here would be a
     * second opinion about measurability competing with the catalogue's.
     * `FeatureAdmissibility` reaches the same verdict from the fact alone.
     *
     * @return array<string,mixed>
     */
    private static function refused(string $definition, string $fact, string $direction): array
    {
        return self::soft($definition, $fact, $direction,
            'Rests on a fact the measurement phase refused. The reason belongs to '
            . 'the fact, not to this registry, and is read from SellerFactCatalogue '
            . 'so the two can never drift apart.');
    }

    /* ═══════════════════════════ accessors ═══════════════════════════════ */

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
        return self::all()[$code] ?? null;
    }

    /** @return string[] */
    public static function hardCodes(): array
    {
        return array_keys(array_filter(self::all(), static function (array $e): bool {
            return $e['class'] === self::HARD;
        }));
    }

    /** @return string[] */
    public static function softCodes(): array
    {
        return array_keys(array_filter(self::all(), static function (array $e): bool {
            return $e['class'] === self::SOFT;
        }));
    }

    /**
     * Does every registered feature name something that exists?
     *
     * A soft feature must name a fact the catalogue publishes; a hard feature
     * must name a structural source. A typo would otherwise register a feature
     * that resolves to "unknown fact" and silently never applies.
     *
     * @return string[] offending feature codes
     */
    public static function danglingSources(): array
    {
        $bad = [];

        foreach (self::all() as $code => $e) {
            if ($e['class'] === self::SOFT) {
                if (!is_string($e['fact']) || !SellerFactCatalogue::has($e['fact'])) {
                    $bad[] = $code;
                }
                continue;
            }

            if (!is_string($e['structural_source']) || trim($e['structural_source']) === '') {
                $bad[] = $code;
            }
        }

        return $bad;
    }

    /**
     * Is a hard feature resting on a measurement instead of on structure?
     *
     * It must not. Eligibility is decided before any history exists, and a hard
     * constraint reading a behavioural fact would refuse every cooperative on
     * its first day for having no record.
     *
     * @return string[] offending feature codes
     */
    public static function hardFeaturesRestingOnFacts(): array
    {
        return array_keys(array_filter(self::all(), static function (array $e): bool {
            return $e['class'] === self::HARD && $e['fact'] !== null;
        }));
    }
}
