<?php
/**
 * TWIZA Solidarity — the governed vocabulary for WHY an order ended.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A REASON IS NOT A RESPONSIBILITY. NOTHING IN THIS CLASS NAMES A       │
 * │  PARTY, AND NOTHING IN IT MAY BE READ AS NAMING ONE.                   │
 * │                                                                        │
 * │  `delivery_failed` does not mean the carrier failed. `customer_refused`│
 * │  does not by itself convict the customer. The party is a separate      │
 * │  fact, decided by `ReasonPartyPolicy` against separate evidence.       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHERE THIS LIST CAME FROM — MEASURED, NOT INVENTED
 *
 * This store already has a reason vocabulary: it is written into its own order
 * state names. Of the nine states whose outcome is an ending, FIVE say why in
 * the state itself — "Numéro non valide", "Blacklist", "Doublon", "Pas de
 * réponse", "Remboursé" — and FOUR do not: 6, 17, 22 and 23, covering 156
 * orders. Those four are the entire problem, and this vocabulary exists to
 * answer them.
 *
 * Every code below is either a reason the store's own states already prove it
 * encounters, or a distinction an operator certainly makes at the moment they
 * cancel. Nothing else is here.
 *
 * WHAT IS DELIBERATELY ABSENT
 *
 * No `seller_unavailable`, `seller_rejected` or `seller_capacity`. This store
 * has no traversable path from an order to a cooperative, so an operator
 * cannot know such a fact, and a code nobody can answer truthfully is worse
 * than no code — it produces confident data about nothing.
 *
 * No `address_problem`. Plausible, and unsupported: no state, note or field in
 * this installation records one. If it is real, `other` plus its mandatory
 * note will show it, and the taxonomy can be governed upward on evidence
 * rather than on speculation.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reason;

final class CancellationReason
{
    /**
     * Bumped whenever ANY code changes meaning, is added or is retired.
     *
     * Stored beside every decision. A future analyst asking "which vocabulary
     * classified this event?" must be able to answer it from the row.
     */
    public const TAXONOMY_VERSION = 'p17b1r-reason-taxonomy-1.0.0';

    /**
     * The shop tried to reach the customer and could not.
     *
     * Proven to occur: states 1 and 14 ("Appel 1/2 NA") record 288 such
     * attempts and state 21 ("Pas de réponse") ends 43 orders on it.
     */
    public const CUSTOMER_UNREACHABLE = 'customer_unreachable';

    /**
     * The shop reached the customer and the customer declined.
     *
     * Distinct from being unreachable, and distinguishable by the only person
     * who can know: the operator who made the call. Five of state 17's orders
     * were confirmed by the customer before being cancelled, so a reached-then-
     * declined population demonstrably exists.
     */
    public const CUSTOMER_REFUSED = 'customer_refused';

    /** The contact details were unusable. Proven by state 8, 11 orders. */
    public const INVALID_CONTACT = 'invalid_contact';

    /** The same order twice. Proven by state 16, 28 orders. */
    public const DUPLICATE_ORDER = 'duplicate_order';

    /**
     * The delivery leg did not complete and the goods came back.
     *
     * Applies at the delivery phase, where states 22 and 23 live. It says the
     * delivery failed and NOT who failed it: this store carries 0 tracking
     * numbers, so no carrier-side status exists to convict a carrier with.
     */
    public const DELIVERY_FAILED = 'delivery_failed';

    /**
     * None of the above. REQUIRES a note.
     *
     * Deliberately present, and deliberately uncomfortable. A taxonomy derived
     * from a store that never recorded reasons cannot be complete on day one,
     * and the honest way to discover what is missing is to make the gap
     * visible and countable rather than to guess at it now.
     */
    public const OTHER = 'other';

    /** @return string[] */
    public static function all(): array
    {
        return [self::CUSTOMER_UNREACHABLE, self::CUSTOMER_REFUSED,
            self::INVALID_CONTACT, self::DUPLICATE_ORDER, self::DELIVERY_FAILED,
            self::OTHER];
    }

    public static function isValid(?string $code): bool
    {
        return $code !== null && in_array($code, self::all(), true);
    }

    /**
     * Codes that cannot stand without a human explanation.
     *
     * Only `other`. Requiring a note everywhere would train operators to type
     * "x" to get past the form, which is how a mandatory field becomes noise.
     */
    public static function requiresNote(?string $code): bool
    {
        return $code === self::OTHER;
    }

    /**
     * The order states whose own name does NOT say why the order ended.
     *
     * Derived, not chosen: states 8, 15, 16 and 21 already name their reason,
     * so asking an operator to restate it would be a form that teaches people
     * to click through forms. These four do not, and they are the only
     * transitions this phase governs.
     */
    public static function statesRequiringCapture(): array
    {
        return [6, 17, 22, 23];
    }

    public static function stateRequiresCapture(int $idOrderState): bool
    {
        return in_array($idOrderState, self::statesRequiringCapture(), true);
    }

    /**
     * Is this reason answerable at this stage of the workflow?
     *
     * A delivery cannot have failed before anything was dispatched, and asking
     * a confirmation-desk operator about one would invite a guess. The stage
     * is passed in rather than derived here, because the workflow phase is the
     * caller's fact, not this vocabulary's.
     */
    public static function isAvailableAfterDispatch(?string $code, bool $dispatched): bool
    {
        if (!self::isValid($code)) {
            return false;
        }

        return $code !== self::DELIVERY_FAILED || $dispatched;
    }
}
