<?php
/**
 * TWIZA Solidarity — the states a publication passes through, and the order.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONLY `approved` MAY BE APPLIED.                                        │
 * │                                                                         │
 * │  A plan is not an instruction. It is computed, read, and only then      │
 * │  authorised — and the authorisation is a separate act by a named        │
 * │  employee, because the act it authorises changes what customers are     │
 * │  offered (ADR-192).                                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 *   draft ─approve─▶ approved ─apply─▶ applying ─┬─▶ applied ───────revert─▶ reverted
 *     │                  │                       ├─▶ partially_applied ─revert─▶ reverted
 *     └─cancel─▶ cancelled                       └─▶ failed
 *                        │
 *                        └─cancel─▶ cancelled
 *
 * `applying` is a CLAIM, written before the first quantity moves. Nothing
 * transitions out of it except the three outcomes, and nothing transitions
 * into `applied` except from it.
 *
 * The transitions are a table rather than a set of `if`s spread over a
 * service, so "can this be applied twice?" is answered by reading one method
 * instead of auditing a call graph.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Coexistence;

final class StockPublicationStatus
{
    /** Planned and readable. Nothing has been written. */
    public const DRAFT = 'draft';

    /** Authorised by a named employee. The only status `apply()` accepts. */
    public const APPROVED = 'approved';

    /**
     * Claimed by a running apply, and written to the row BEFORE the first
     * quantity moves.
     *
     * The order matters. `apply()` holds the publication row FOR UPDATE for
     * its whole run, and that lock is the primary protection against two
     * requests applying the same plan. But the writes fire PrestaShop's
     * `actionUpdateQuantity` hook, and a third-party listener that opens its
     * own transaction would implicitly commit ours and release the lock —
     * MySQL has no nested transactions.
     *
     * So the claim is persisted first. If the lock is ever lost that way, a
     * concurrent request still reads `applying`, which is not a status
     * `apply()` accepts, and refuses instead of writing everything twice
     * (ADR-194).
     */
    public const APPLYING = 'applying';

    /** Every line that was going to be written, was. */
    public const APPLIED = 'applied';

    /**
     * Some lines were written and some were not.
     *
     * A real outcome, not an error state: a row whose shop quantity moved
     * between planning and applying is skipped on purpose, and the
     * publication that skipped it is still a truthful record of what happened.
     */
    public const PARTIALLY_APPLIED = 'partially_applied';

    /** Nothing was written and the attempt is on the record. */
    public const FAILED = 'failed';

    /** Every applied line has been restored to what it was before. */
    public const REVERTED = 'reverted';

    /** Abandoned before authorisation. */
    public const CANCELLED = 'cancelled';

    /** @return string[] */
    public static function all(): array
    {
        return [self::DRAFT, self::APPROVED, self::APPLYING, self::APPLIED,
            self::PARTIALLY_APPLIED, self::FAILED, self::REVERTED, self::CANCELLED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Which statuses may follow which.
     *
     * `applied` does NOT appear in its own successors, and neither does
     * `approved` in `applied`'s: that is what makes applying twice a refusal
     * rather than a second write.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::APPROVED, self::CANCELLED],
            self::APPROVED => [self::APPLYING, self::CANCELLED],
            self::APPLYING => [self::APPLIED, self::PARTIALLY_APPLIED, self::FAILED],
            self::APPLIED => [self::REVERTED],
            /* P16 adds the way back to `applying`. A publication that finished
               with lines that failed can be retried, and a retry re-claims
               before it writes exactly as an apply does — otherwise those
               lines are stranded one level below the ones P16 was built to
               rescue (ADR-197). Nothing else gained a new successor. */
            self::PARTIALLY_APPLIED => [self::REVERTED, self::APPLYING],
            self::FAILED => [],
            self::REVERTED => [],
            self::CANCELLED => [],
        ];
    }

    public static function allowedFrom(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[(string) $from] ?? [], true);
    }

    /** May a publication in this status be applied? */
    public static function isApplicable(?string $status): bool
    {
        return $status === self::APPROVED;
    }

    /** Has this publication written to `stock_available`? */
    public static function hasWritten(?string $status): bool
    {
        return $status === self::APPLIED
            || $status === self::PARTIALLY_APPLIED
            || $status === self::REVERTED
            /* Claimed counts as written: an apply that was interrupted may
               have moved some quantities before it stopped, and reporting it
               as untouched would be the one wrong answer. */
            || $status === self::APPLYING;
    }

    /**
     * May a publication in this status be reverted?
     *
     * `applying` is included. An apply that died halfway is exactly the case
     * where somebody needs to put the quantities back, and refusing because
     * the run never finished would leave them with no way to do it.
     */
    public static function isRevertible(?string $status): bool
    {
        return $status === self::APPLIED
            || $status === self::PARTIALLY_APPLIED
            || $status === self::APPLYING;
    }

    /** Is this publication finished, whatever the outcome? */
    public static function isTerminal(?string $status): bool
    {
        return self::isValid($status) && self::transitions()[(string) $status] === [];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft — planned, nothing written',
            self::APPROVED => 'Approved — authorised, not yet written',
            self::APPLYING => 'Applying — claimed by a run in progress',
            self::APPLIED => 'Applied — every planned line written',
            self::PARTIALLY_APPLIED => 'Partially applied — some lines skipped',
            self::FAILED => 'Failed — nothing written',
            self::REVERTED => 'Reverted — restored to the previous quantities',
            self::CANCELLED => 'Cancelled — abandoned before authorisation',
        ];
    }
}
