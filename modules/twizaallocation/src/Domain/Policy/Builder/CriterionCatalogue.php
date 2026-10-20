<?php
/**
 * TWIZA Allocation — the criteria a policy built in the back office may use.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A LIBRARY, NOT A VERDICT (ADR-344).                                   │
 * │                                                                        │
 * │  The owner decided on 2026-10-19 that TWIZA composes its own policies, │
 * │  with as much freedom as it needs. This catalogue names what a step    │
 * │  can rest on and in which kind of step; it judges nothing. The seven   │
 * │  performance criteria P17-E0 refused are here too — the owner allowed  │
 * │  them WITH A WARNING — and are marked so that every screen can say so. │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Kinds of step:
 *   filter    keeps only the partners that satisfy a condition
 *   collapse  one partner counts once, however many offers it has
 *   rank      keeps the best partners on one criterion, hands them on
 *   score     adds up weighted criteria, or evaluates a formula, and ranks
 *   tie_break settles what is still level
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

use Twiza\Allocation\Domain\Policy\FeatureAdmissibility;

final class CriterionCatalogue
{
    public const VERSION = 'adr344-criteria-1.0.0';

    public const KIND_FILTER = 'filter';
    public const KIND_COLLAPSE = 'collapse';
    public const KIND_RANK = 'rank';
    public const KIND_SCORE = 'score';
    public const KIND_TIE_BREAK = 'tie_break';

    /** A TWIZA factor is named `factor:<its code>`. */
    public const FACTOR_PREFIX = 'factor:';

    /**
     * The criteria SOLIDARITY_V1 and the simulator already compute, by the
     * kinds of step that may use each.
     *
     * @return array<string, string[]>
     */
    public static function builtIn(): array
    {
        $ordering = [self::KIND_RANK, self::KIND_SCORE];

        return [
            'eligibility' => [self::KIND_FILTER],
            'one_per_partner' => [self::KIND_COLLAPSE],
            'cold_start' => $ordering,
            'fairness' => $ordering,
            'locality' => $ordering,
            'lead_time' => $ordering,
            'capacity_margin' => $ordering,
            'badge_preference' => $ordering,
            'quota' => $ordering,
            'least_recently_allocated' => [self::KIND_RANK, self::KIND_TIE_BREAK],
            'stable_hash' => [self::KIND_TIE_BREAK],
        ];
    }

    /**
     * The seven performance criteria (P17-E0): allowed, always with a warning.
     *
     * @return string[]
     */
    public static function performance(): array
    {
        return FeatureAdmissibility::refusedCodes();
    }

    /** @return string[] every kind of step */
    public static function kinds(): array
    {
        return [self::KIND_FILTER, self::KIND_COLLAPSE, self::KIND_RANK, self::KIND_SCORE, self::KIND_TIE_BREAK];
    }

    /** Whether this criterion may stand in this kind of step. */
    public static function allows(string $criterion, string $kind): bool
    {
        if (self::isFactor($criterion)) {
            return in_array($kind, [self::KIND_FILTER, self::KIND_RANK, self::KIND_SCORE], true);
        }

        if (in_array($criterion, self::performance(), true)) {
            return in_array($kind, [self::KIND_FILTER, self::KIND_RANK, self::KIND_SCORE], true);
        }

        return in_array($kind, self::builtIn()[$criterion] ?? [], true);
    }

    public static function isKnown(string $criterion): bool
    {
        return isset(self::builtIn()[$criterion]) || self::isFactor($criterion)
            || in_array($criterion, self::performance(), true);
    }

    public static function isPerformance(string $criterion): bool
    {
        return in_array($criterion, self::performance(), true);
    }

    public static function isFactor(string $criterion): bool
    {
        return strpos($criterion, self::FACTOR_PREFIX) === 0
            && preg_match('/^[a-z][a-z0-9_]{0,62}$/', substr($criterion, strlen(self::FACTOR_PREFIX))) === 1;
    }
}
