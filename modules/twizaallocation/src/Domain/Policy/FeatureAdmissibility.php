<?php
/**
 * TWIZA Solidarity — may a V1 allocation policy actually read this feature?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE VERDICT IS DERIVED, NEVER DECLARED. Every answer here is computed │
 * │  from `SellerFactCatalogue` — the phase that measured what this        │
 * │  installation can and cannot know. No feature may assert its own       │
 * │  admissibility, and no constant in this file may be edited to make an  │
 * │  inconvenient feature usable without changing what is measurable.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE THREE ANSWERS, AND WHY THERE ARE THREE
 *
 * The tempting design has two: usable or not. It produces the exact defect
 * P17-E0 exists to prevent, because it forces one of two bad handlings onto
 * every unmeasured value — invent a default, or throw the feature away.
 *
 *   ADMISSIBLE                 absence is a governed ZERO. A cooperative with
 *                              no allocations HAS zero allocations; the number
 *                              is small, not missing.
 *
 *   ADMISSIBLE_WITH_ABSTENTION absence is UNKNOWN. The feature may be used,
 *                              but a cooperative whose value is unmeasured must
 *                              be left OUT of that comparison — never scored at
 *                              zero, which would read as a measured worst case.
 *
 *   REFUSED_NO_EVIDENCE_PATH   the fact cannot be computed at all on this
 *                              installation, today or by trying harder.
 *
 * The middle answer is the whole point. `same_region_as_customer` rests on the
 * only fact that carries a number here, and scoring an unknown region as zero
 * would penalise a cooperative for an incomplete profile while calling it
 * proximity.
 *
 * WHAT THIS DELIBERATELY DOES NOT DO
 *
 * It does not ask whether a fact currently has OBSERVATIONS. Admissibility is
 * structural; informativeness is empirical, and they are different questions
 * with different lifetimes. `settled_turnover` is admissible and tells you
 * nothing today. Collapsing the two would make the gate flicker as the shop
 * traded, and a gate whose verdict depends on this morning's orders is not a
 * governance rule.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy;

use Twiza\Solidarity\Domain\Facts\SellerFactCatalogue;

final class FeatureAdmissibility
{
    public const VERSION = 'p17e0-feature-admissibility-1.0.0';

    /* ── verdicts ─────────────────────────────────────────────────────── */

    /** Absence of evidence is a governed zero; the feature may be read directly. */
    public const ADMISSIBLE = 'admissible';

    /** Usable, but a cooperative with no measurement must be excluded from the comparison. */
    public const ADMISSIBLE_WITH_ABSTENTION = 'admissible_with_abstention';

    /** A hard constraint resting on structural state rather than on a measurement. */
    public const ADMISSIBLE_STRUCTURAL = 'admissible_structural';

    /** The fact has no evidence path on this installation. Refused for V1. */
    public const REFUSED_NO_EVIDENCE_PATH = 'refused_no_evidence_path';

    /** The feature names a fact the catalogue does not publish. Refused as a defect. */
    public const REFUSED_UNKNOWN_FACT = 'refused_unknown_fact';

    /** The code is not in the registry at all. */
    public const REFUSED_UNREGISTERED = 'refused_unregistered';

    /**
     * Resolve one feature.
     *
     * @return array{feature:string,verdict:string,fact:?string,because:string}
     */
    public static function resolve(?string $featureCode): array
    {
        if ($featureCode === null || !AllocationFeature::has($featureCode)) {
            return self::verdict((string) $featureCode, self::REFUSED_UNREGISTERED, null,
                'The feature is not in the registry. An unregistered input may not '
                . 'enter a policy, however obviously sensible it looks.');
        }

        $entry = AllocationFeature::entry($featureCode);

        /* Hard constraints rest on structure, and structure is always readable:
           a row is active or it is not, and no history is required to tell. */
        if ($entry['class'] === AllocationFeature::HARD) {
            return self::verdict($featureCode, self::ADMISSIBLE_STRUCTURAL, null,
                'A structural eligibility constraint, decided from current state '
                . 'rather than from measured behaviour.');
        }

        $fact = $entry['fact'];

        if (!is_string($fact) || !SellerFactCatalogue::has($fact)) {
            return self::verdict($featureCode, self::REFUSED_UNKNOWN_FACT, $fact,
                'The feature names a fact the measurement catalogue does not publish.');
        }

        $catalogued = SellerFactCatalogue::entry($fact);

        /* The measurement phase refused this fact. Its reason is carried through
           verbatim rather than summarised, so a reader gets the finding and not
           somebody's recollection of it. */
        if (!SellerFactCatalogue::isImplemented($fact)) {
            return self::verdict($featureCode, self::REFUSED_NO_EVIDENCE_PATH, $fact,
                (string) ($catalogued['refusal'] ?? 'The fact has no evidence path.'));
        }

        /* Implemented, and absence has a governed meaning. That meaning decides
           how the feature must behave for a cooperative with no record — which
           is every cooperative on a marketplace that has not started. */
        if (($catalogued['absence_means'] ?? null) === SellerFactCatalogue::ABSENCE_ZERO) {
            return self::verdict($featureCode, self::ADMISSIBLE, $fact,
                'Absence of evidence is a governed zero for this fact, so a '
                . 'cooperative with no record is measured, not guessed at.');
        }

        return self::verdict($featureCode, self::ADMISSIBLE_WITH_ABSTENTION, $fact,
            'Absence of evidence means UNKNOWN for this fact. A cooperative with no '
            . 'measurement must be excluded from this comparison rather than scored, '
            . 'because a substituted zero would read as a measured worst case.');
    }

    /** @return array{feature:string,verdict:string,fact:?string,because:string} */
    private static function verdict(string $feature, string $v, ?string $fact, string $because): array
    {
        return ['feature' => $feature, 'verdict' => $v, 'fact' => $fact, 'because' => $because];
    }

    /* ── the questions a policy author actually asks ──────────────────── */

    /** May a V1 policy read this feature at all? */
    public static function isUsable(?string $featureCode): bool
    {
        return in_array(self::resolve($featureCode)['verdict'], [
            self::ADMISSIBLE,
            self::ADMISSIBLE_WITH_ABSTENTION,
            self::ADMISSIBLE_STRUCTURAL,
        ], true);
    }

    /**
     * Must this feature abstain when a cooperative has no measurement?
     *
     * Asked separately from `isUsable()` on purpose: a caller that only ever
     * asks "may I use it" will substitute a default for the missing value and
     * reintroduce exactly the defect the middle verdict exists to prevent.
     */
    public static function requiresAbstention(?string $featureCode): bool
    {
        return self::resolve($featureCode)['verdict'] === self::ADMISSIBLE_WITH_ABSTENTION;
    }

    /**
     * May a missing value ever be replaced by a default?
     *
     * NEVER — not zero, not the mean, not the median of the other candidates.
     * A substituted value is indistinguishable downstream from a measured one,
     * and the cooperative it describes has no way to know it was invented.
     */
    public static function mayDefaultAMissingValue(): bool
    {
        return false;
    }

    /**
     * May an unmeasured cooperative be dropped from the CANDIDATE SET?
     *
     * No. Abstention removes a cooperative from ONE comparison, never from the
     * allocation. Dropping it would turn a missing profile field into a silent
     * commercial exclusion — the harshest possible reading of "unknown", and
     * the one nobody would ever see happening.
     */
    public static function abstentionExcludesFromCandidacy(): bool
    {
        return false;
    }

    /* ── whole-registry resolution ────────────────────────────────────── */

    /**
     * Resolve every registered feature.
     *
     * @return array<string,array{feature:string,verdict:string,fact:?string,because:string}>
     */
    public static function resolveAll(): array
    {
        $out = [];

        foreach (AllocationFeature::codes() as $code) {
            $out[$code] = self::resolve($code);
        }

        return $out;
    }

    /** @return string[] */
    public static function usableCodes(): array
    {
        return array_keys(array_filter(self::resolveAll(), static function (array $r): bool {
            return in_array($r['verdict'], [
                self::ADMISSIBLE, self::ADMISSIBLE_WITH_ABSTENTION, self::ADMISSIBLE_STRUCTURAL,
            ], true);
        }));
    }

    /** @return string[] */
    public static function refusedCodes(): array
    {
        return array_values(array_diff(AllocationFeature::codes(), self::usableCodes()));
    }

    /**
     * Hard constraints that would be decided by an unknown.
     *
     * A hard constraint may never abstain: abstaining on eligibility means "we
     * do not know whether this cooperative may serve", and the only safe
     * reading of that is refusal. Rather than encode a fail-closed rule for a
     * situation that should not exist, this reports it as a defect.
     *
     * @return string[]
     */
    public static function hardFeaturesThatCouldAbstain(): array
    {
        $bad = [];

        foreach (AllocationFeature::hardCodes() as $code) {
            if (self::resolve($code)['verdict'] === self::ADMISSIBLE_WITH_ABSTENTION) {
                $bad[] = $code;
            }
        }

        return $bad;
    }
}
