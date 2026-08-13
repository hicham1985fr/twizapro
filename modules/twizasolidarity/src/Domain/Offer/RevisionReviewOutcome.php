<?php
/**
 * TWIZA Solidarity — how a review ended.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  SIX ANSWERS, AND THREE OF THEM ARE NOT DECISIONS.                     │
 * │                                                                         │
 * │  `approved`, `rejected` and `conflict` change the revision. The other  │
 * │  three say why nothing happened — and telling them apart is the whole  │
 * │  of replay safety: a reviewer who clicks twice must be told the first  │
 * │  click already decided, not shown a second decision (ADR-218).         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY `conflict` IS AN OUTCOME AND NOT AN ERROR
 *
 * A stale revision is not a failure of the system. It is TWIZA having changed
 * the offer after the cooperative based a proposal on it, which is ordinary and
 * allowed. The revision is closed with a reason, the offer is untouched, and
 * the cooperative writes a new one (ADR-216).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

final class RevisionReviewOutcome
{
    /* ── Decisions. Each moves the revision to a terminal state. ────────── */

    /** Terms promoted onto the offer, in one transaction. */
    public const APPROVED = 'approved';

    /** Refused with a reason. The offer is untouched. */
    public const REJECTED = 'rejected';

    /** The base offer moved after the revision was created. Nothing promoted. */
    public const CONFLICT = 'conflict';

    /* ── Non-decisions. Nothing was written. ────────────────────────────── */

    /**
     * Somebody already decided this revision.
     *
     * The reviewer who lost a race, or the same reviewer's second click. The
     * first decision, its employee and its timestamp are returned unchanged —
     * never rewritten.
     */
    public const ALREADY_DECIDED = 'already_decided';

    /** The revision is not `submitted`: a draft, or withdrawn. */
    public const INVALID_STATE = 'invalid_state';

    /** Something refused below the decision: validation, ownership, a lock. */
    public const FAILED = 'failed';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::APPROVED,
            self::REJECTED,
            self::CONFLICT,
            self::ALREADY_DECIDED,
            self::INVALID_STATE,
            self::FAILED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * The three that move the revision to a terminal state.
     *
     * Held against `OfferRevisionStatus::reviewOutcomes()` by a test, because
     * an outcome the status machine cannot represent would be a decision
     * nothing could store.
     *
     * @return string[]
     */
    public static function decisions(): array
    {
        return [self::APPROVED, self::REJECTED, self::CONFLICT];
    }

    public static function isDecision(?string $value): bool
    {
        return self::isValid($value) && in_array($value, self::decisions(), true);
    }

    /** The outcomes under which nothing at all was written. */
    public static function isNoop(?string $value): bool
    {
        return self::isValid($value) && !self::isDecision($value);
    }

    /* ── Refusal reasons, so a caller can branch and an operator can read ── */

    public const REASON_NOT_FOUND = 'revision_not_found';
    public const REASON_OFFER_MISSING = 'base_offer_missing';
    public const REASON_OWNERSHIP = 'revision_offer_mismatch';
    public const REASON_NOT_SUBMITTED = 'revision_not_submitted';
    public const REASON_STALE_BASE = 'base_terms_changed_since_proposal';
    public const REASON_TERMS_INVALID = 'proposed_terms_invalid';
    public const REASON_REASON_REQUIRED = 'rejection_reason_required';
    public const REASON_NO_EMPLOYEE = 'employee_required';
    public const REASON_WRITE_FAILED = 'promotion_write_failed';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::APPROVED => 'Approved and promoted',
            self::REJECTED => 'Rejected',
            self::CONFLICT => 'Superseded — the offer changed',
            self::ALREADY_DECIDED => 'Already decided',
            self::INVALID_STATE => 'Not open for review',
            self::FAILED => 'Refused',
        ];
    }
}
