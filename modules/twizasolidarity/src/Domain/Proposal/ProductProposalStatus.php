<?php
/**
 * TWIZA Solidarity — the life of a cooperative's proposed product.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS MACHINE WAS DESIGNED IN SSP-0 AND IS IMPLEMENTED HERE UNCHANGED. │
 * │  `SSP_STATE_MACHINES.md` §3 is the specification; this file is the     │
 * │  code, and a test holds the two against each other.                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 *   draft ──→ submitted ──→ under_review ──┬──→ approved ──→ materialized
 *     ↑                          │         │
 *     │                          ├──→ changes_requested ──┐
 *     │                          │                        │
 *     │                          └──→ rejected            │
 *     └──────────────────────────────────────────────────┘
 *                       withdrawn  ←── draft | submitted
 *
 * WHY `approved` AND `materialized` ARE TWO STATES
 *
 * Because a human act in another system stands between them. TWIZA approving
 * the *idea* of a product is not the same event as a catalogue product
 * existing, and the module does not `INSERT` into `ps_product` (D1, ADR-207).
 * Collapsing them would record that a catalogue product exists at a moment
 * when it does not.
 *
 * WHY `changes_requested` EXISTS HERE AND NOT ON THE REVISION MACHINE
 *
 * A proposal carries prose. Asking for a correction is the ordinary case, not
 * the exception, and folding it into `draft` would lose the fact that TWIZA had
 * already looked. An offer revision carries eight numbers, which is why SSP-3B
 * refused the same state for itself.
 *
 * WHAT NONE OF THIS MEANS
 *
 * `materialized` is not an approved offer. It seeds a **draft** one, which then
 * passes the ordinary independent review — the second of the three approvals
 * ADR-205 froze, and the one this machine never grants.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Proposal;

final class ProductProposalStatus
{
    /** Being written by the cooperative. Editable. */
    public const DRAFT = 'draft';

    /** Handed to TWIZA, waiting to be picked up. */
    public const SUBMITTED = 'submitted';

    /** An employee has it open. Still TWIZA's move. */
    public const UNDER_REVIEW = 'under_review';

    /** TWIZA wants changes. Editable again, and the cooperative resubmits. */
    public const CHANGES_REQUESTED = 'changes_requested';

    /** TWIZA wants the product. **No catalogue product exists yet.** */
    public const APPROVED = 'approved';

    /** An employee linked a canonical product. Terminal. */
    public const MATERIALIZED = 'materialized';

    /** Refused, with a reason. Terminal, and never deleted — it is evidence. */
    public const REJECTED = 'rejected';

    /** Taken back by the cooperative. Terminal, and its only exit. */
    public const WITHDRAWN = 'withdrawn';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::SUBMITTED,
            self::UNDER_REVIEW,
            self::CHANGES_REQUESTED,
            self::APPROVED,
            self::MATERIALIZED,
            self::REJECTED,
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
     * Nothing leaves these. `materialized`, `rejected` and `withdrawn` are the
     * three ends, and each is evidence of something that happened.
     *
     * @return string[]
     */
    public static function terminal(): array
    {
        return [self::MATERIALIZED, self::REJECTED, self::WITHDRAWN];
    }

    public static function isTerminal(?string $value): bool
    {
        return self::isValid($value) && in_array($value, self::terminal(), true);
    }

    /**
     * The states in which the cooperative may still change what it is asking
     * for. `changes_requested` is one of them by design — that is its point.
     */
    public static function isMutable(?string $value): bool
    {
        return $value === self::DRAFT || $value === self::CHANGES_REQUESTED;
    }

    /**
     * The states that occupy the "one open proposal" slot.
     *
     * Every non-terminal state, because a cooperative with two live proposals
     * for the same idea gives TWIZA two things to review and one of them will
     * be stale. The database enforces it with a generated column, the way
     * ADR-211 enforced membership cardinality.
     *
     * @return string[]
     */
    public static function open(): array
    {
        return array_values(array_diff(self::all(), self::terminal()));
    }

    /**
     * Every move the machine allows, actor-blind.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::SUBMITTED, self::WITHDRAWN],
            self::SUBMITTED => [self::UNDER_REVIEW, self::WITHDRAWN],
            self::UNDER_REVIEW => [self::CHANGES_REQUESTED, self::APPROVED, self::REJECTED],
            self::CHANGES_REQUESTED => [self::SUBMITTED],
            self::APPROVED => [self::MATERIALIZED],
            self::MATERIALIZED => [],
            self::REJECTED => [],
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
     * The moves a COOPERATIVE may ask for — a strict subset.
     *
     * Note `changes_requested → submitted`: resubmitting after TWIZA asked for
     * changes is the cooperative's act, and the only way back into the queue.
     *
     * @return array<string, string[]>
     */
    public static function cooperativeTransitions(): array
    {
        return [
            self::DRAFT => [self::SUBMITTED, self::WITHDRAWN],
            self::SUBMITTED => [self::WITHDRAWN],
            self::CHANGES_REQUESTED => [self::SUBMITTED],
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
     * The moves only an EMPLOYEE may make.
     *
     * Derived from the two lists rather than typed a third time: a transition
     * that is legal and is not the cooperative's is TWIZA's, and there is no
     * third actor. A test asserts the two partitions cover the machine exactly.
     *
     * @return array<string, string[]>
     */
    public static function employeeTransitions(): array
    {
        $employee = [];

        foreach (self::transitions() as $from => $targets) {
            $cooperative = self::cooperativeTransitions()[$from] ?? [];
            $remaining = array_values(array_diff($targets, $cooperative));

            if ($remaining !== []) {
                $employee[$from] = $remaining;
            }
        }

        return $employee;
    }

    public static function isEmployeeTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::employeeTransitions()[$from] ?? [], true);
    }

    /** The states an employee decision produces, so a test can pin them. */
    public static function reviewOutcomes(): array
    {
        return [self::CHANGES_REQUESTED, self::APPROVED, self::REJECTED];
    }

    /**
     * Only an approved proposal may be materialised.
     *
     * Stated as its own question because it is the boundary the whole phase
     * turns on: TWIZA wanting the product and a catalogue product existing are
     * two different facts (ADR-207).
     */
    public static function isMaterializable(?string $value): bool
    {
        return $value === self::APPROVED;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::SUBMITTED => 'Submitted',
            self::UNDER_REVIEW => 'Under review',
            self::CHANGES_REQUESTED => 'Changes requested',
            self::APPROVED => 'Approved — awaiting catalogue product',
            self::MATERIALIZED => 'Materialised',
            self::REJECTED => 'Rejected',
            self::WITHDRAWN => 'Withdrawn',
        ];
    }
}
