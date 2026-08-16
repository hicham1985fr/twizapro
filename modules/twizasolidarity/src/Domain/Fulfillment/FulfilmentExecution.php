<?php
/**
 * TWIZA Solidarity — who performed a fulfilment, as opposed to who supplied it.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ANSWER THIS PHASE WENT LOOKING FOR IS: NO COOPERATIVE DOES.       │
 * │                                                                        │
 * │  P17-D4 set out to record "which cooperative performed the operational │
 * │  fulfilment". Tracing the workflow shows there is none to record:      │
 * │                                                                        │
 * │    · a batch is received into a TWIZA STORAGE LOCATION, which belongs  │
 * │      to a TWIZA SALES POINT — `ts_sales_point` has no cooperative      │
 * │      column anywhere;                                                  │
 * │    · `FulfillmentConsumptionService::consume()` REFUSES a `system`     │
 * │      actor and requires an EMPLOYEE — "a person asserting that goods   │
 * │      left the building" (ADR-131);                                     │
 * │    · the SALE_OUT it posts carries that employee, immutably, in the    │
 * │      append-only ledger.                                               │
 * │                                                                        │
 * │  So the cooperative's role ends at SUPPLY. The party that executes is  │
 * │  the platform, and inventing an `executing_cooperative` column would   │
 * │  have manufactured a fact the workflow cannot produce.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY RECORDER AND EXECUTOR ARE SEPARATE ANYWAY
 *
 * An employee pressing "complete" is a RECORDER. That they are a TWIZA
 * employee happens, today, to also make TWIZA the executor — but those are two
 * different claims, and collapsing them would mean that the day a cooperative
 * does gain a fulfilment action, the evidence would silently keep naming the
 * platform. The two are modelled apart now, while the distinction is cheap.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Fulfillment;

final class FulfilmentExecution
{
    public const VERSION = 'p17d4-fulfilment-execution-1.0.0';

    /* ── who executed ─────────────────────────────────────────────────── */

    /**
     * TWIZA itself: a platform employee, at a platform sales point, consuming
     * stock the platform already holds.
     *
     * The only executing party this installation can currently evidence.
     */
    public const EXECUTOR_PLATFORM = 'platform';

    /**
     * A cooperative performed the fulfilment itself.
     *
     * NO PRODUCER EXISTS. No sales point belongs to a cooperative, no
     * cooperative-facing fulfilment action exists, and `consume()` accepts
     * only an employee actor. Declared so that a fact needing it is refused
     * by construction rather than quietly answered with the SUPPLY owner.
     */
    public const EXECUTOR_COOPERATIVE = 'cooperative';

    /** A carrier. Out of scope; declared so it is not mistaken for either. */
    public const EXECUTOR_CARRIER = 'carrier';

    /** Nothing in evidence says who executed. */
    public const EXECUTOR_UNKNOWN = 'unknown';

    /** @return string[] */
    public static function executorKinds(): array
    {
        return [self::EXECUTOR_PLATFORM, self::EXECUTOR_COOPERATIVE,
            self::EXECUTOR_CARRIER, self::EXECUTOR_UNKNOWN];
    }

    /**
     * Kinds nothing in the module can currently produce.
     *
     * @return string[]
     */
    public static function executorKindsWithoutProducer(): array
    {
        return [self::EXECUTOR_COOPERATIVE, self::EXECUTOR_CARRIER];
    }

    public static function isProducibleExecutor(?string $kind): bool
    {
        return $kind !== null
            && in_array($kind, self::executorKinds(), true)
            && !in_array($kind, self::executorKindsWithoutProducer(), true);
    }

    /**
     * Can a COOPERATIVE currently be named as the executing party?
     *
     * Computed from the producer list rather than asserted, so that a later
     * phase giving cooperatives a fulfilment action flips this on its own.
     */
    public static function cooperativeExecutionIsEvidenced(): bool
    {
        return self::isProducibleExecutor(self::EXECUTOR_COOPERATIVE);
    }

    /* ── who recorded, which is a different question ──────────────────── */

    /** An authenticated employee pressed complete. */
    public const RECORDER_EMPLOYEE = 'employee';

    /**
     * An unattended process recorded it.
     *
     * REFUSED at the consumption boundary today: `consume()` rejects a
     * `system` actor outright, because no unattended process is in a position
     * to assert that goods physically left the building.
     */
    public const RECORDER_SYSTEM = 'system';

    /**
     * Does the recorder, on their own, establish the executing party?
     *
     * No — and this method exists to make the answer hard to skip. A TWIZA
     * employee recording a completion is evidence that TWIZA recorded it, not
     * that TWIZA (or anybody else) performed the physical work.
     */
    public static function recorderProvesExecutor(?string $recorderType): bool
    {
        return false;
    }

    /* ── comparisons: measurement, never repair ───────────────────────── */

    public const COMPARISON_MATCH = 'match';
    public const COMPARISON_MISMATCH = 'mismatch';
    public const COMPARISON_EXECUTOR_UNKNOWN = 'executor_unknown';
    public const COMPARISON_SUPPLY_OWNER_UNKNOWN = 'supply_owner_unknown';
    public const COMPARISON_NO_ASSIGNMENT = 'no_assignment';

    /**
     * Supply owner versus executing cooperative (§8).
     *
     * On this installation the executing party is never a cooperative, so
     * this answers EXECUTOR_UNKNOWN for every real row — which is the honest
     * reading, and NOT a mismatch. Reporting a mismatch would accuse a
     * cooperative of not doing something it was never asked to do.
     *
     * @param int|null $supplyOwner from the batch snapshot
     * @param int|null $executingCooperative null whenever no cooperative executes
     */
    public static function compareSupplyToExecutor(
        ?int $supplyOwner,
        ?int $executingCooperative
    ): string {
        if ($executingCooperative === null || $executingCooperative <= 0) {
            return self::COMPARISON_EXECUTOR_UNKNOWN;
        }

        if ($supplyOwner === null || $supplyOwner <= 0) {
            return self::COMPARISON_SUPPLY_OWNER_UNKNOWN;
        }

        return $supplyOwner === $executingCooperative
            ? self::COMPARISON_MATCH
            : self::COMPARISON_MISMATCH;
    }

    /**
     * Assigned cooperative versus executing cooperative (§9).
     */
    public static function compareAssignmentToExecutor(
        ?int $assignedCooperative,
        ?int $executingCooperative
    ): string {
        if ($executingCooperative === null || $executingCooperative <= 0) {
            return self::COMPARISON_EXECUTOR_UNKNOWN;
        }

        if ($assignedCooperative === null || $assignedCooperative <= 0) {
            return self::COMPARISON_NO_ASSIGNMENT;
        }

        return $assignedCooperative === $executingCooperative
            ? self::COMPARISON_MATCH
            : self::COMPARISON_MISMATCH;
    }

    /**
     * Is this state a genuine disagreement between two records?
     *
     * "Unknown" is not. An operator sent after a disagreement must not be
     * sent after a party that never existed.
     */
    public static function isDisagreement(?string $state): bool
    {
        return $state === self::COMPARISON_MISMATCH;
    }

    /**
     * What this evidence licenses a later phase to say.
     *
     * Execution activity is not responsibility: P17-B.1R governed evidence is
     * still required before any seller-attributable failure, and nothing here
     * weakens that.
     */
    public static function provesResponsibility(): bool
    {
        return false;
    }
}
