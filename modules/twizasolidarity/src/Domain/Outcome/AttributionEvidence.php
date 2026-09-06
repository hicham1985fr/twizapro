<?php
/**
 * TWIZA Solidarity — how strong the evidence behind an attribution is.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHY THIS CLASS HAD TO EXIST BEFORE THE APPROVED MAPPING COULD BE      │
 * │  ACTIVATED AT ALL.                                                     │
 * │                                                                        │
 * │  Until P17-B.1A a single `MappingConfidence` did two jobs: it said how │
 * │  settled the OUTCOME was, and it decided whether the entry was allowed │
 * │  to name a party. That worked only while the two answers agreed.       │
 * │                                                                        │
 * │  The owner then approved seven outcomes as settled while approving     │
 * │  NO party for six of them. Promoting those entries to SAFE under the   │
 * │  old model would have silently granted them permission to name a       │
 * │  party — the precise thing the approval withheld. The doubt would have │
 * │  been lost in the act of recording the certainty.                      │
 * │                                                                        │
 * │  So the two axes are now separate. `MappingConfidence` answers "is the │
 * │  outcome settled". This answers "may anyone be named, and on what      │
 * │  strength of evidence".                                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The four levels are not invented here. They are the vocabulary the
 * P17-B.1G governance review used to grade its own findings, and the owner's
 * approval was written in them.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Outcome;

final class AttributionEvidence
{
    /**
     * Direct implementation or workflow evidence names the party.
     *
     * The only level that may name one. In this store exactly two states
     * reach it: "Blacklist", which only the platform can decide, and "Pas de
     * réponse", which states the customer was unreachable.
     */
    public const HIGH = 'high';

    /**
     * Strong operational correlation, short of proof.
     *
     * Enough to assert that NO party is answerable — a duplicate order is
     * void, not somebody's failure — but never enough to name one.
     */
    public const MEDIUM = 'medium';

    /** Interpretation of a state's name, and nothing else. Never actionable. */
    public const LOW = 'low';

    /**
     * The record does not say, and no amount of reading it will.
     *
     * The honest level for six of the seven states activated in P17-B.1A:
     * their outcome is certain and their party is not recorded anywhere.
     */
    public const INSUFFICIENT = 'insufficient';

    /** @return string[] */
    public static function all(): array
    {
        return [self::HIGH, self::MEDIUM, self::LOW, self::INSUFFICIENT];
    }

    /**
     * How strong the record is, said in words.
     *
     * "evidence: high" told a French-reading operator nothing they could act
     * on; "preuve suffisante" does.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::HIGH => 'Strong evidence',
            self::MEDIUM => 'Some evidence',
            self::LOW => 'Weak evidence',
            self::INSUFFICIENT => 'Not enough to name anyone',
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * May an entry at this level name CUSTOMER, SELLER, PLATFORM or CARRIER?
     *
     * HIGH only, written as an explicit identity rather than as "not
     * insufficient", so that adding a fifth doubtful level in future cannot
     * quietly enrol it into the permitted set.
     */
    public static function mayNameAParty(?string $value): bool
    {
        return $value === self::HIGH;
    }

    /**
     * May an entry at this level assert that NOBODY is answerable?
     *
     * A deliberately lower bar than naming someone. Saying "this outcome is
     * nobody's failure" makes no claim ABOUT anybody, so it does not need the
     * evidence that accusing somebody would. MEDIUM is where state 16's
     * duplicate sits: strong enough to void the order, never strong enough to
     * charge the customer with having placed it twice.
     */
    public static function mayAssertNoParty(?string $value): bool
    {
        return in_array($value, [self::HIGH, self::MEDIUM], true);
    }

    /**
     * Is this level strong enough to act on at all?
     *
     * §9 of the governance review: LOW and INSUFFICIENT attributions are not
     * activated. They are recorded as undetermined and left there.
     */
    public static function isActionable(?string $value): bool
    {
        return in_array($value, [self::HIGH, self::MEDIUM], true);
    }
}
