<?php
/**
 * TWIZA Solidarity — the life of a proposed change to an offer's terms.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A SECOND MACHINE. THE OFFER'S OWN MACHINE IS NOT TOUCHED.             │
 * │                                                                         │
 * │  `OfferStatus` has no road back from `approved`, and that is why this  │
 * │  exists. Returning an approved offer to review would clear `active`,   │
 * │  and `OfferSupplyEligibility` would then refuse it as `offer_inactive` │
 * │  — so a cooperative would stop being able to supply the moment it      │
 * │  asked for a different price. A revision lives beside the offer        │
 * │  instead, and the approved terms keep working (ADR-213).               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 *   draft ──→ submitted ──┬──→ approved   (SSP-4, promotes onto the offer)
 *     ↑                   ├──→ rejected   (SSP-4, evidence)
 *     │                   └──→ conflict   (SSP-4, the base moved underneath)
 *     └── withdrawn (the cooperative's only exit, terminal)
 *
 * WHY THE SSP-4 STATES ARE DECLARED HERE AND REACHED BY NOTHING
 *
 * Terminality is a persistence fact: the unique index that allows one pending
 * revision per offer has to know which states are pending, and a state the
 * domain has never heard of cannot be classified. Declaring them is not
 * implementing them — SSP-3B ships no command that reaches `approved`,
 * `rejected` or `conflict`, and `tests` pin that absence.
 *
 * NO `changes_requested`. SSP-0 justified that state on the product-proposal
 * machine because a proposal carries prose and media and asking for a
 * correction is the ordinary case. A revision carries eight numbers. Rejection
 * with a reason, followed by a new revision, says the same thing without a
 * state — and D8 requires each attempt to keep its own identity anyway.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

final class OfferRevisionStatus
{
    /** Being written by the cooperative. The only editable state. */
    public const DRAFT = 'draft';

    /** Handed to TWIZA. Not editable by the cooperative any more. */
    public const SUBMITTED = 'submitted';

    /** SSP-4 — promoted onto the offer. Not reachable in SSP-3B. */
    public const APPROVED = 'approved';

    /** SSP-4 — refused, and kept as evidence. Not reachable in SSP-3B. */
    public const REJECTED = 'rejected';

    /** SSP-4 — the base offer's terms moved underneath it. Not reachable in SSP-3B. */
    public const CONFLICT = 'conflict';

    /** Taken back by the cooperative before any decision. Terminal. */
    public const WITHDRAWN = 'withdrawn';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::SUBMITTED,
            self::APPROVED,
            self::REJECTED,
            self::CONFLICT,
            self::WITHDRAWN,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::DRAFT;
    }

    /**
     * The states that occupy the one-pending slot.
     *
     * This list IS the generated column's condition in the schema. If the two
     * ever disagree the database stops enforcing what the domain believes, so
     * a test pins them against each other rather than trusting the pair to
     * stay in step.
     *
     * @return string[]
     */
    public static function nonTerminal(): array
    {
        return [self::DRAFT, self::SUBMITTED];
    }

    /** @return string[] */
    public static function terminal(): array
    {
        return array_values(array_diff(self::all(), self::nonTerminal()));
    }

    public static function isTerminal(?string $value): bool
    {
        return self::isValid($value) && !in_array($value, self::nonTerminal(), true);
    }

    /** A terminal revision is evidence. Nothing edits it, ever (D8). */
    public static function isMutable(?string $value): bool
    {
        return $value === self::DRAFT;
    }

    /**
     * Every move the machine allows, including the three SSP-4 owns.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::SUBMITTED, self::WITHDRAWN],
            self::SUBMITTED => [self::APPROVED, self::REJECTED, self::CONFLICT, self::WITHDRAWN],
            self::APPROVED => [],
            self::REJECTED => [],
            self::CONFLICT => [],
            self::WITHDRAWN => [],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /**
     * The moves a cooperative may ever ask for — a strict subset.
     *
     * `draft → withdrawn` is deliberately absent: a draft nobody has seen is
     * abandoned by being replaced, and giving it a second disposal path would
     * mean two ways to free the pending slot with different audit trails.
     *
     * @return array<string, string[]>
     */
    public static function cooperativeTransitions(): array
    {
        return [
            self::DRAFT => [self::SUBMITTED],
            self::SUBMITTED => [self::WITHDRAWN],
        ];
    }

    public static function isCooperativeTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::cooperativeTransitions()[$from] ?? [], true);
    }

    /**
     * The states only SSP-4 may write.
     *
     * Named so a diagnostic and a test can assert that no SSP-3B code path
     * produces one, rather than assuming it does not.
     *
     * @return string[]
     */
    public static function reviewOutcomes(): array
    {
        return [self::APPROVED, self::REJECTED, self::CONFLICT];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::SUBMITTED => 'Submitted for review',
            self::APPROVED => 'Approved',
            self::REJECTED => 'Rejected',
            self::CONFLICT => 'Superseded by a change to the offer',
            self::WITHDRAWN => 'Withdrawn',
        ];
    }
}
