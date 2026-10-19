<?php
/**
 * TWIZA Solidarity — what an allocation policy V1 may be, and what it may not.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS A SPECIFICATION. IT ALLOCATES NOTHING.                        │
 * │                                                                        │
 * │  There is no `choose()`, no weight, no score and no seller anywhere in │
 * │  this file, and that is the deliverable rather than an unfinished      │
 * │  state. P17-E0 governs the feature vocabulary; deciding what TWIZA     │
 * │  means by solidarity — and therefore what to weigh — is an owner       │
 * │  decision that has not been taken.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THERE IS NO SCORE HERE
 *
 * A weighted score is the easiest thing in this phase to write and the hardest
 * to withdraw. Coefficients written down as an illustration are quoted back as
 * the design a week later, and nobody can afterwards tell which numbers were
 * measured and which were typed to make an example run. So the weights are
 * absent, and `hasWeights()` says so out loud rather than leaving a reader to
 * wonder whether they were forgotten.
 *
 * WHAT WAS MEASURED, AND WHAT IT DECIDED
 *
 * On this installation, of 33 published seller facts exactly ONE carries a
 * value — `seller_region_known` — and it is a geographic identifier. Eight
 * have no evidence path at all, and all eight are performance or reputation
 * facts. Twenty-four have a path and no observations yet.
 *
 * So V1 cannot rank on execution, speed, reliability, fault or rating. That is
 * not a gap to be filled before shipping; it is the finding. A V1 that ranks on
 * fairness and proximity, and is honest that it knows nothing about
 * performance, is buildable. A V1 that ranks on performance is not buildable at
 * all, and would have to invent the numbers it claimed to measure.
 *
 * THE SIMULATION IS NOT EVIDENCE
 *
 * `Simulation\` compares five architectures and one of them ranks on
 * performance. It does so against `SimSeller::$syntheticRating`, a field whose
 * name is its own disclaimer. Those runs answer "what would this architecture
 * do", never "what does this cooperative do", and `mayCiteSimulationAsEvidence()`
 * refuses the confusion in code rather than in a footnote.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Policy;

final class SolidarityAllocationPolicyV1
{
    public const VERSION = 'p17e0-solidarity-allocation-v1-spec-1.0.0';

    /* ═════════════════════ status: nothing is switched on ════════════════ */

    /**
     * Does V1 allocate anything today?
     *
     * No. It is a governed vocabulary and a set of invariants. The observation
     * mode remains `observe` and the shadow runner remains off.
     */
    public static function isOperational(): bool
    {
        return false;
    }

    /** May any part of this reach a customer request? Never in V1. */
    public static function mayRunOnRequestPath(): bool
    {
        return false;
    }

    /** May it choose a cooperative for a real order? Never in V1. */
    public static function mayAssignSeller(): bool
    {
        return false;
    }

    /**
     * Are the weights defined?
     *
     * No, deliberately (§14). Returning false is the honest answer to "is this
     * finished" — the vocabulary is settled, the arithmetic is not, and the
     * arithmetic is not mine to settle.
     */
    public static function hasWeights(): bool
    {
        return false;
    }

    /* ═════════════════════ the vocabulary V1 may use ═════════════════════ */

    /**
     * The features a V1 policy may read, derived from what is measurable.
     *
     * @return string[]
     */
    public static function availableFeatures(): array
    {
        return FeatureAdmissibility::usableCodes();
    }

    /**
     * The features V1 refuses, and the fact that refuses each one.
     *
     * @return array<string,string> feature code => the refusing fact
     */
    public static function refusedFeatures(): array
    {
        $out = [];

        foreach (FeatureAdmissibility::refusedCodes() as $code) {
            $out[$code] = (string) FeatureAdmissibility::resolve($code)['fact'];
        }

        return $out;
    }

    /**
     * Is trustworthy seller-execution performance available for V1?
     *
     * NO — and the brief anticipated this answer and accepted it. Derived from
     * the registry rather than asserted, so it will start returning true on the
     * day the underlying facts become measurable and not one commit earlier.
     */
    public static function performanceIsAvailable(): bool
    {
        foreach (['acceptance_rate', 'execution_reliability', 'dispatch_speed',
                  'delivery_speed', 'seller_fault_rate', 'realised_turnover'] as $code) {
            if (FeatureAdmissibility::isUsable($code)) {
                return true;
            }
        }

        return false;
    }

    /** Is a seller rating available for V1? No — no rating system names a seller. */
    public static function ratingIsAvailable(): bool
    {
        return FeatureAdmissibility::isUsable('customer_satisfaction');
    }

    /* ═════════════════════════ the invariants ════════════════════════════ */

    /**
     * May a soft signal rescue a candidate a hard constraint refused?
     *
     * NEVER. This is the invariant that keeps fairness from selling goods that
     * do not exist: a cooperative owed a turn is still a cooperative with no
     * stock, and "it was their turn" is not something a customer can unwrap.
     */
    public static function softMayOverrideHard(): bool
    {
        return false;
    }

    /** May a policy read an input that is not in the registry? No. */
    public static function mayReadUnregisteredFeature(): bool
    {
        return false;
    }

    /**
     * May a missing measurement be replaced by a default?
     *
     * No, and the answer is delegated rather than repeated, so there is exactly
     * one place in the module where it could ever change.
     */
    public static function mayDefaultAMissingValue(): bool
    {
        return FeatureAdmissibility::mayDefaultAMissingValue();
    }

    /**
     * May a cooperative be penalised for data it has never had a way to produce?
     *
     * No. Every refused fact in the catalogue is refused because the PLATFORM
     * never built the evidence path — no acceptance screen, no dispatch
     * timestamp, no seller rating. Scoring a cooperative down for the absence
     * would charge it for a feature TWIZA has not written.
     */
    public static function mayPenaliseForUnbuiltEvidence(): bool
    {
        return false;
    }

    /**
     * Must ties be broken deterministically?
     *
     * Yes. On a marketplace where every cooperative has an identical empty
     * record, ties are not an edge case — they are the normal state, and the
     * tie-break IS the allocation. A random draw would make that decision
     * unauditable and unreproducible at exactly the moment it matters most.
     */
    public static function tieBreakMustBeDeterministic(): bool
    {
        return true;
    }

    /**
     * Must a decision be able to name the features that produced it?
     *
     * Yes. A cooperative that was not chosen is entitled to the reason, and a
     * score with no derivation cannot supply one.
     */
    public static function decisionMustNameItsFeatures(): bool
    {
        return true;
    }

    /**
     * May a simulation result be cited as evidence about a real cooperative?
     *
     * No. Simulation compares ARCHITECTURES over synthetic sellers. Quoting a
     * simulated metric about a named cooperative would launder an invented
     * number into the record.
     */
    public static function mayCiteSimulationAsEvidence(): bool
    {
        return false;
    }

    /**
     * May a feature compare a cooperative against another cooperative's record?
     *
     * Yes for DEFICIT features, which is what makes them fairness signals —
     * "how far behind the others am I" has no meaning in isolation. What is
     * refused is the inverse: no feature may lower one cooperative's standing
     * because another PERFORMED well, since performance is not measurable here
     * at all.
     */
    public static function deficitMayBeRelative(): bool
    {
        return true;
    }

    /**
     * The invariants, as a checkable list.
     *
     * Returned as data so a verifier can assert every one of them without
     * naming each method — a new invariant is then covered the moment it is
     * added, rather than the next time somebody remembers to extend a test.
     *
     * @return array<string,bool>
     */
    public static function invariants(): array
    {
        return [
            'is_not_operational' => !self::isOperational(),
            'never_on_request_path' => !self::mayRunOnRequestPath(),
            'never_assigns_a_seller' => !self::mayAssignSeller(),
            'has_no_weights' => !self::hasWeights(),
            'soft_never_overrides_hard' => !self::softMayOverrideHard(),
            'no_unregistered_features' => !self::mayReadUnregisteredFeature(),
            'no_defaulted_measurements' => !self::mayDefaultAMissingValue(),
            'no_penalty_for_unbuilt_evidence' => !self::mayPenaliseForUnbuiltEvidence(),
            'deterministic_tie_break' => self::tieBreakMustBeDeterministic(),
            'decisions_are_explainable' => self::decisionMustNameItsFeatures(),
            'simulation_is_not_evidence' => !self::mayCiteSimulationAsEvidence(),
            'abstention_keeps_candidacy' => !FeatureAdmissibility::abstentionExcludesFromCandidacy(),
        ];
    }

    /**
     * Any invariant currently violated.
     *
     * @return string[]
     */
    public static function violatedInvariants(): array
    {
        return array_keys(array_filter(self::invariants(), static function (bool $held): bool {
            return !$held;
        }));
    }
}
