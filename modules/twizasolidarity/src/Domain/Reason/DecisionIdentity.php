<?php
/**
 * TWIZA Solidarity — what makes two cancellation decisions the same decision.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE IDEMPOTENCY BOUNDARY IS THE ORDER-HISTORY EVENT, NOT THE ORDER.   │
 * │                                                                        │
 * │  16 of this store's orders revisit a state. An order cancelled,        │
 * │  reinstated and cancelled again has TWO cancellations, and they may    │
 * │  have happened for different reasons. Keyed on the order, the second   │
 * │  decision would be swallowed as a duplicate of the first.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A replayed POST — the browser refreshed, the operator double-clicked — has
 * identical everything and writes nothing. A genuinely changed decision has a
 * different fingerprint and is APPENDED beside the old one, which is how a
 * correction stays legible rather than erasing what was first recorded.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reason;

final class DecisionIdentity
{
    /**
     * The idempotency key for one decision about one event.
     *
     * The recording actor and timestamp are EXCLUDED: the same decision typed
     * twice by two operators an hour apart is the same decision about the same
     * event, and recording it twice would inflate any future count.
     *
     * The note IS included. A decision whose explanation changed is a
     * different decision, and the old one must survive next to it.
     */
    public static function fingerprint(
        int $idOrderHistory,
        string $reason,
        string $party,
        string $evidenceKind,
        string $evidenceLevel,
        string $note,
        string $taxonomyVersion,
        string $policyVersion
    ): string {
        /* \x1f is a unit separator: it cannot occur in any of these values, so
           two fields cannot run together into a third meaning. */
        return sha1(implode("\x1f", [
            (string) $idOrderHistory,
            $reason,
            $party,
            $evidenceKind,
            $evidenceLevel,
            /* Hashed rather than inlined: a note may be long, and its exact
               text is stored in its own column anyway. */
            sha1(trim($note)),
            $taxonomyVersion,
            $policyVersion,
        ]));
    }

    /**
     * Is this a coherent decision to record at all?
     *
     * Checked before writing, because the log is append-only: an incoherent
     * row cannot be repaired afterwards, only contradicted.
     */
    public static function isRecordable(
        int $idOrderHistory,
        string $reason,
        string $evidenceKind,
        string $note
    ): bool {
        if ($idOrderHistory <= 0) {
            return false;
        }

        if (!CancellationReason::isValid($reason)
            || !ReasonEvidenceKind::isValid($evidenceKind)) {
            return false;
        }

        /* `other` without an explanation is a click, not a reason. §20: the
           escape hatch has to cost something or it becomes the default. */
        return !CancellationReason::requiresNote($reason) || trim($note) !== '';
    }
}
