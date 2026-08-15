<?php
/**
 * TWIZA Solidarity — how much a single mapping entry may be relied upon.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE POINT OF THIS CLASS IS TO MAKE DOUBT SURVIVE THE JOURNEY.         │
 * │                                                                        │
 * │  A mapping that returns only an outcome loses, at the moment it        │
 * │  returns, the difference between "this state certainly means           │
 * │  delivered" and "nobody has ever agreed what this state means".        │
 * │  Both would then be counted identically by anything downstream.        │
 * │                                                                        │
 * │  So confidence travels WITH the mapping, is stored WITH the outcome,   │
 * │  and is reportable on its own.                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Outcome;

final class MappingConfidence
{
    /**
     * The state's meaning is unambiguous and the owner need not be asked.
     *
     * Reserved for states whose name, flags and observed position in the real
     * transition graph all agree — "Livré" following dispatch, for instance.
     */
    public const SAFE = 'safe';

    /**
     * The state has a plausible meaning that the owner must confirm.
     *
     * The largest and most consequential group in this store. "Annulée -
     * Raison Valable" is certainly a cancellation, but "valid reason" names
     * no party, and 98 orders hang on which party it is.
     */
    public const REVIEW_REQUIRED = 'review_required';

    /**
     * The state carries no usable meaning at all.
     *
     * Duplicated, deleted or never-used states. An UNKNOWN entry produces
     * `NOT_OBSERVABLE`, never a guess.
     */
    public const UNKNOWN = 'unknown';

    /** @return string[] */
    public static function all(): array
    {
        return [self::SAFE, self::REVIEW_REQUIRED, self::UNKNOWN];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /*
     * There was an `isSettled()` here. It had no caller and no test, and a
     * mutation flipping it to `!== UNKNOWN` — which would let REVIEW_REQUIRED
     * pass as usable — survived the whole suite untouched.
     *
     * It was removed rather than given a test. `mayNameAParty()` below already
     * states that identity in the one place it is load-bearing, and a second,
     * uncalled copy of a rule is how the two versions drift apart.
     */

    /** True when an owner decision is outstanding for this entry. */
    public static function awaitsOwner(?string $value): bool
    {
        return $value === self::REVIEW_REQUIRED;
    }

    /*
     * There was a `mayNameAParty()` here until P17-B.1A.
     *
     * It answered the wrong question. Outcome confidence says how settled the
     * OUTCOME is; whether anybody may be NAMED is a separate matter, and while
     * the two happened to agree the conflation was invisible. It stopped being
     * invisible the moment the owner approved seven outcomes as settled while
     * approving no party for six of them: promoting those entries to SAFE would
     * have granted them permission to name a party, which is exactly what the
     * approval withheld.
     *
     * The question now belongs to `AttributionEvidence::mayNameAParty()`, which
     * grades the evidence about the PARTY rather than about the outcome.
     */
}
