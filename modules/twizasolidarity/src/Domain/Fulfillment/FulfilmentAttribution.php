<?php
/**
 * TWIZA Solidarity — which cooperative actually fulfilled a line, and how we know.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE EVIDENCE ALREADY EXISTS, AND IT IS ALREADY IMMUTABLE.             │
 * │                                                                        │
 * │  P17-D0 called the fulfilment → batch → offer → cooperative walk a     │
 * │  "reconstruction", because its last hop reads the OFFER, whose owner   │
 * │  could in principle change. Tracing it again for this phase found the  │
 * │  walk never needs that hop:                                            │
 * │                                                                        │
 * │    ts_fulfillment_allocation.id_ts_stock_batch    NOT NULL             │
 * │    ts_stock_batch.id_ts_cooperative_snapshot      NOT NULL, INSERT-ONLY│
 * │                                                                        │
 * │  The batch carries the cooperative captured AT RECEIPT, in the same    │
 * │  idiom as `purchase_price_snapshot` and `supply_mode_snapshot`, and    │
 * │  nothing in the module ever UPDATEs it.                                │
 * │                                                                        │
 * │  So this phase adds NO table. Copying an immutable fact into a second  │
 * │  immutable place would create two answers that can disagree, and the   │
 * │  copy would be the one nobody could audit.                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY `id_ts_cooperative_snapshot` IS NOT A DANGLING REFERENCE
 *
 * P17-D0 recorded a suspected defect: the name implies a `ts_cooperative_
 * snapshot` table, and no such table exists. Re-measured here — it is not a
 * foreign key to a missing table. It is a SNAPSHOT COLUMN holding the
 * cooperative id, `NOT NULL`, written only by `StockRepository::createBatch()`.
 * There is nothing to repair, and nothing for this phase to depend on fixing.
 *
 * WHAT THIS DOES **NOT** ESTABLISH
 *
 * Whose STOCK was consumed. That is not automatically whose HANDS did the
 * work: a sales point could ship goods received from a cooperative without
 * that cooperative touching the order. The evidence kind is named for what it
 * actually proves, and nothing here promotes it to something stronger.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Fulfillment;

final class FulfilmentAttribution
{
    public const VERSION = 'p17d3-fulfilment-attribution-1.0.0';

    /* ── how TWIZA knows ───────────────────────────────────────────────── */

    /**
     * The cooperative whose STOCK was consumed, from the batch snapshot.
     *
     * The only kind this installation can currently produce. Immutable:
     * the batch records its cooperative at receipt and never restates it.
     */
    public const EVIDENCE_STOCK_BATCH_CONSUMED = 'stock_batch_consumed';

    /**
     * The cooperative an operator confirmed performed the work.
     *
     * NO PRODUCER EXISTS. Named so that a fact needing it is refused by
     * construction rather than quietly answered with the stock evidence.
     */
    public const EVIDENCE_OPERATOR_CONFIRMED = 'operator_confirmed';

    /**
     * A made-to-order execution confirmed by the cooperative itself.
     *
     * NO PRODUCER EXISTS. There is no cooperative-facing fulfilment action.
     */
    public const EVIDENCE_MADE_TO_ORDER_CONFIRMED = 'made_to_order_confirmed';

    /** @return string[] */
    public static function evidenceKinds(): array
    {
        return [self::EVIDENCE_STOCK_BATCH_CONSUMED, self::EVIDENCE_OPERATOR_CONFIRMED,
            self::EVIDENCE_MADE_TO_ORDER_CONFIRMED];
    }

    /**
     * Kinds nothing in the module can currently write.
     *
     * @return string[]
     */
    public static function evidenceKindsWithoutProducer(): array
    {
        return [self::EVIDENCE_OPERATOR_CONFIRMED, self::EVIDENCE_MADE_TO_ORDER_CONFIRMED];
    }

    public static function isProducible(?string $kind): bool
    {
        return $kind !== null
            && in_array($kind, self::evidenceKinds(), true)
            && !in_array($kind, self::evidenceKindsWithoutProducer(), true);
    }

    /**
     * What the stock evidence proves, stated so nobody upgrades it silently.
     *
     * §7 lists five candidate meanings; this is C, not D. Consuming a
     * cooperative's stock is not proof that the cooperative performed the
     * fulfilment — only that its goods did.
     */
    public static function meaningOf(?string $kind): string
    {
        switch ($kind) {
            case self::EVIDENCE_STOCK_BATCH_CONSUMED:
                return 'the cooperative whose stock was consumed';
            case self::EVIDENCE_OPERATOR_CONFIRMED:
                return 'the cooperative an operator confirmed performed the work';
            case self::EVIDENCE_MADE_TO_ORDER_CONFIRMED:
                return 'the cooperative that confirmed making the goods to order';
            default:
                return 'no evidence';
        }
    }

    /* ── assignment versus fulfilment ─────────────────────────────────── */

    /** The line was assigned to the cooperative whose stock was consumed. */
    public const CONSISTENCY_MATCH = 'match';

    /** It was assigned to a DIFFERENT cooperative. Reported, never repaired. */
    public const CONSISTENCY_MISMATCH = 'mismatch';

    /** Fulfilled without any assignment ever having been recorded. */
    public const CONSISTENCY_NO_ASSIGNMENT = 'no_assignment';

    /** Not enough evidence on one side to compare at all. */
    public const CONSISTENCY_UNKNOWN = 'unknown';

    /** @return string[] */
    public static function consistencyStates(): array
    {
        return [self::CONSISTENCY_MATCH, self::CONSISTENCY_MISMATCH,
            self::CONSISTENCY_NO_ASSIGNMENT, self::CONSISTENCY_UNKNOWN];
    }

    /**
     * Compare who was chosen with whose stock went out.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  MEASUREMENT ONLY.                                             │
     * │                                                                │
     * │  A mismatch does not correct the assignment, does not penalise │
     * │  anybody, does not block a fulfilment and does not choose      │
     * │  another seller. It is a fact that two records disagree, and   │
     * │  no automatic repair could know which of them is wrong.        │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @param int|null $assignedCooperative from the assignment, if any
     * @param int|null $fulfillingCooperative from the batch snapshot
     */
    public static function compare(?int $assignedCooperative, ?int $fulfillingCooperative): string
    {
        if ($fulfillingCooperative === null || $fulfillingCooperative <= 0) {
            return self::CONSISTENCY_UNKNOWN;
        }

        if ($assignedCooperative === null || $assignedCooperative <= 0) {
            /* Fulfilled, but nobody was ever recorded as chosen. A real state
               on this installation: 603 order lines and no assignment at all. */
            return self::CONSISTENCY_NO_ASSIGNMENT;
        }

        return $assignedCooperative === $fulfillingCooperative
            ? self::CONSISTENCY_MATCH
            : self::CONSISTENCY_MISMATCH;
    }

    /**
     * Does this state say the two records genuinely disagree?
     *
     * Distinguished from "we could not compare", because an operator asked to
     * look into a disagreement must not be sent after a missing record.
     */
    public static function isDisagreement(?string $state): bool
    {
        return $state === self::CONSISTENCY_MISMATCH;
    }

    /**
     * Is the attribution quantity coherent with what was fulfilled?
     *
     * An attribution may cover part of a line — one line's units can come
     * from two batches belonging to two cooperatives — but the parts may
     * never exceed the whole.
     */
    public static function isCoherentQuantity(int $attributed, int $fulfilled): bool
    {
        return $attributed > 0 && $fulfilled > 0 && $attributed <= $fulfilled;
    }
}
