<?php
/**
 * TWIZA Solidarity — finishing a publication that stopped halfway.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  RECOVERY NEVER CREATES A PUBLICATION.                                  │
 * │                                                                         │
 * │  It works on the one that already exists, under its own code, and adds  │
 * │  an attempt to its record. There is no path in P16 that calls           │
 * │  `nextCode()` or inserts a publication row — a recovery that made a     │
 * │  second publication would double every count the first one holds, and   │
 * │  the two would each claim to own the same quantities (ADR-197).         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHEN A PUBLICATION IS STRANDED, AND WHY IT CAN HAPPEN AT ALL
 *
 * `apply()` runs in one transaction, so an ordinary crash — a timeout, a fatal
 * error, a dropped connection — leaves nothing at all: MySQL rolls the claim,
 * the line updates and the quantity writes back together, and the publication
 * is `approved` again. That was reproduced before this file was written, and
 * it is why P16 is small.
 *
 * The case that does strand is the one ADR-194 named: a third-party listener
 * on `actionUpdateQuantity` opens its own transaction, which implicitly
 * commits ours because MySQL has no nested transactions. If the process then
 * dies, the claim and part of the work are committed and the lock is gone.
 *
 * Two shapes, both reproduced live:
 *
 *   B. the line was written AND marked. `apply()` refuses it (the status is no
 *      longer `approved`) and only `revert()` can touch it — which abandons
 *      the publication rather than finishing it.
 *
 *   C. the line was written and NOT marked. `apply()` refuses it and
 *      `revert()` restores nothing, because a revert only restores lines
 *      marked applied. The quantity sits on the shop front with nothing in
 *      TWIZA recording it. This is the severe one.
 *
 * THE RULE THAT MAKES C RECOVERABLE
 *
 * `StockPublicationPolicy::stillApplicable()` is right for an apply and wrong
 * for a recovery. It asks "has the shop moved since the plan?", and in case C
 * the shop HAS moved — because this very publication moved it. Answering
 * "somebody else changed this, leave it alone" would strand the write for
 * good.
 *
 * So recovery classifies a line differently, and says so out loud:
 *
 *   observed === target    ADOPT. The shop already holds what this publication
 *                          set out to publish. Mark it applied, do not write
 *                          it again, and make it revertible — which is the
 *                          whole of the fix for case C.
 *   observed === previous  WRITE. Untouched since the plan; the crashed run
 *                          never got to this line.
 *   otherwise              SKIP. Genuinely moved by somebody else.
 *
 * The honest limit of ADOPT: if a third party happened to set exactly the
 * quantity this publication intended, recovery adopts their value and a later
 * revert would move it to `previous_quantity` — undoing a change that was not
 * ours, which is what ADR-193 exists to prevent. That is accepted knowingly.
 * The alternative is leaving a committed, customer-facing quantity that the
 * module can neither finish nor undo, which is strictly worse and was the
 * reproduced defect. Adopted lines carry their own reason so an operator can
 * see exactly which rows were adopted rather than written.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Coexistence;

final class PublicationRecoveryPolicy
{
    public const VERSION = 'RECOVERY_POLICY_V1';

    /** How long a claim must have stood before recovery may take it over. */
    public const CONFIG_GRACE_SECONDS = 'TS_PUBLICATION_CLAIM_GRACE_SECONDS';

    /**
     * Five minutes.
     *
     * Not a guess about how long an apply takes — a guess about how long one
     * could possibly still be running. Recovery takes over a claim, and taking
     * over a claim from a run that is merely slow is how you get two processes
     * writing the same rows. The row lock normally prevents that; the grace
     * period covers the one case where the lock was lost, which is the same
     * case that produced the stranded publication in the first place.
     */
    public const DEFAULT_GRACE_SECONDS = 300;

    /** What recovery decided to do with one line. */
    public const ACTION_WRITE = 'write';
    public const ACTION_ADOPT = 'adopt';
    public const ACTION_SKIP = 'skip';

    /** Reasons, stored on the line so a historical row keeps its meaning. */
    public const REASON_UNTOUCHED_SINCE_PLAN = 'untouched_since_plan';
    public const REASON_ALREADY_WRITTEN_BY_INTERRUPTED_RUN = 'already_written_by_interrupted_run';
    public const REASON_SHOP_MOVED = 'shop_quantity_moved_since_plan';

    /** Why a recovery was refused. */
    public const REFUSED_STATUS = 'publication_not_recoverable';
    public const REFUSED_TOO_FRESH = 'claim_too_fresh';
    public const REFUSED_NOTHING = 'nothing_to_recover';
    public const REFUSED_ATTEMPT_EXISTS = 'recovery_attempt_already_recorded';

    /** How an attempt came out. */
    public const OUTCOME_COMPLETED = 'completed';
    public const OUTCOME_PARTIAL = 'partial';
    public const OUTCOME_FINALISED = 'finalised_only';
    public const OUTCOME_FAILED = 'failed';

    /**
     * May a publication in this status be recovered at all?
     *
     * `applying` — the claim was taken and the run never finished.
     * `partially_applied` — the run finished, and left lines that failed. A
     * retry of those is the same operation, and refusing it would strand them
     * one level further down.
     *
     * Nothing else. A `draft` has written nothing, an `approved` plan should be
     * applied rather than recovered, and `applied`, `reverted`, `failed` and
     * `cancelled` are finished.
     */
    public static function isRecoverable(?string $status): bool
    {
        return $status === StockPublicationStatus::APPLYING
            || $status === StockPublicationStatus::PARTIALLY_APPLIED;
    }

    /**
     * Has the claim stood long enough to be taken over?
     *
     * Only `applying` waits. A `partially_applied` publication is not running
     * by definition — its apply returned — so a retry has nothing to race.
     *
     * A claim with no time on it is treated as old enough. Those are the rows
     * written before P16 added the column, and refusing to recover them
     * forever because of a missing timestamp would be the wrong answer to a
     * migration.
     *
     * @return array{ok: bool, reason: string, age: ?int, wait: int}
     */
    public static function mayRecoverYet(
        ?string $status,
        ?string $claimedAt,
        string $now,
        int $graceSeconds = self::DEFAULT_GRACE_SECONDS
    ): array {
        if (!self::isRecoverable($status)) {
            return ['ok' => false, 'reason' => self::REFUSED_STATUS, 'age' => null, 'wait' => 0];
        }

        if ($status !== StockPublicationStatus::APPLYING) {
            return ['ok' => true, 'reason' => '', 'age' => null, 'wait' => 0];
        }

        if ($claimedAt === null || trim($claimedAt) === '') {
            return ['ok' => true, 'reason' => '', 'age' => null, 'wait' => 0];
        }

        $age = strtotime($now) - strtotime($claimedAt);

        if ($age < 0) {
            /* A claim from the future. Clock skew between two front-ends is
               real; treating it as "not yet" is the safe reading. */
            return ['ok' => false, 'reason' => self::REFUSED_TOO_FRESH,
                'age' => $age, 'wait' => $graceSeconds];
        }

        if ($age < $graceSeconds) {
            return ['ok' => false, 'reason' => self::REFUSED_TOO_FRESH,
                'age' => $age, 'wait' => $graceSeconds - $age];
        }

        return ['ok' => true, 'reason' => '', 'age' => $age, 'wait' => 0];
    }

    /**
     * What should recovery do with one outstanding line?
     *
     * A pure function of three integers. No clock, no configuration, no
     * database — the same three numbers always produce the same action, which
     * is what lets a recovery be replayed and compared.
     *
     * @return array{action: string, reason: string}
     */
    public static function classifyLine(int $previousQuantity, int $observedQuantity, int $targetQuantity): array
    {
        if ($observedQuantity === $targetQuantity) {
            /* Already where this publication was taking it. Adopt it so the
               write is recorded and can be undone, and do not write it twice. */
            return ['action' => self::ACTION_ADOPT,
                'reason' => self::REASON_ALREADY_WRITTEN_BY_INTERRUPTED_RUN];
        }

        if ($observedQuantity === $previousQuantity) {
            return ['action' => self::ACTION_WRITE, 'reason' => self::REASON_UNTOUCHED_SINCE_PLAN];
        }

        return ['action' => self::ACTION_SKIP, 'reason' => self::REASON_SHOP_MOVED];
    }

    /**
     * How the attempt came out, from what it did.
     *
     * `finalised_only` is a real and common outcome, not an empty one: the
     * crashed run had written everything and died before recording the final
     * status, so recovery has nothing to write and everything to finish.
     */
    public static function outcomeFor(int $written, int $adopted, int $skipped, int $failed): string
    {
        if ($failed > 0) {
            return $written + $adopted > 0 ? self::OUTCOME_PARTIAL : self::OUTCOME_FAILED;
        }

        if ($skipped > 0) {
            return $written + $adopted > 0 ? self::OUTCOME_PARTIAL : self::OUTCOME_FAILED;
        }

        if ($written + $adopted === 0) {
            return self::OUTCOME_FINALISED;
        }

        return self::OUTCOME_COMPLETED;
    }

    /**
     * The identity of one recovery attempt.
     *
     * Derived from the publication and the attempt number, never from the
     * clock. UNIQUE in the schema, so a replayed request records one attempt
     * rather than two — and so a genuine second attempt has to be a genuine
     * second attempt.
     */
    public static function derivedKey(string $code, int $attemptNumber): string
    {
        return 'ts_rec_' . substr(hash('sha256', 'recovery|' . $code . '|' . $attemptNumber), 0, 40);
    }

    /** @return array<string, string> */
    public static function reasonLabels(): array
    {
        return [
            self::REASON_UNTOUCHED_SINCE_PLAN => 'Untouched since the plan — written now',
            self::REASON_ALREADY_WRITTEN_BY_INTERRUPTED_RUN =>
                'Already written by the interrupted run — adopted, not written again',
            self::REASON_SHOP_MOVED => 'The shop quantity moved since the plan was made',
        ];
    }

    /** @return array<string, string> */
    public static function outcomeLabels(): array
    {
        return [
            self::OUTCOME_COMPLETED => 'Completed — every outstanding line resolved',
            self::OUTCOME_PARTIAL => 'Partial — some lines could not be resolved',
            self::OUTCOME_FINALISED => 'Finalised — nothing was outstanding, the status was recorded',
            self::OUTCOME_FAILED => 'Failed — nothing was resolved',
        ];
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'principle' => 'Recovery finishes the publication that exists. It never makes another one.',
            'creates' => 'No publication, no plan, no line. One attempt row, keyed and unique.',
            'idempotent' => 'One operation key per attempt. A replayed request records one attempt.',
            'no_double_write' => 'A row already holding the target is adopted, not written again.',
            'grace' => 'An applying claim must have stood for the grace period before it is taken over.',
            'writes' => 'Through the same writer and the same loop an apply uses. There is no second '
                . 'write path.',
            'reversible' => 'An adopted line is marked applied, so a revert can put it back — which '
                . 'a stranded line could not be.',
        ];
    }
}
