<?php
/**
 * TWIZA Solidarity — how a sale is written into the ledger, exactly once.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE KEY IS DERIVED, NEVER GENERATED.                                   │
 * │                                                                         │
 * │  fulfillment + allocation + transition. No clock, no random, no counter.│
 * │  Two callers racing to hand over the same order compute the SAME key,   │
 * │  and the unique index lets exactly one of them win. A generated key     │
 * │  would let both win and the customer's jar would leave the ledger twice │
 * │  (the P5 idempotency discipline, ADR-131).                              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ONE DOCUMENTED REFERENCE CONVENTION, chosen once and written down here so
 * that no reader has to infer it from a query:
 *
 *   reference_type     `fulfillment`
 *   reference_id       the OrderFulfillment id
 *   reference_line_id  the FULFILLMENT ALLOCATION id
 *
 * The line is the allocation and not the item, because the allocation is what
 * the movement is one-to-one with. An item served from two batches produces
 * two movements, and pointing both at the item would make them
 * indistinguishable — which is precisely the case where telling them apart
 * matters (ADR-130).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Fulfillment;

use Twiza\Solidarity\Domain\Stock\MovementType;
use Twiza\Solidarity\Domain\Stock\ReferenceType;

final class SaleOutPolicy
{
    public const VERSION = 'SALE_OUT_POLICY_V1';

    /** The reference type every fulfillment movement carries. */
    public const REFERENCE_TYPE = ReferenceType::FULFILLMENT;

    /**
     * The idempotency key of one movement.
     *
     * The transition is part of the key on purpose. A pickup and a handover
     * of the same allocation are different physical claims, and if a plan
     * ever legitimately produced both, silently collapsing them into one key
     * would hide that rather than refuse it.
     */
    public static function movementKey(int $idFulfillment, int $idFulfillmentAllocation, string $transition): string
    {
        return sprintf('ts_fulfil_%d_alloc_%d_%s', $idFulfillment, $idFulfillmentAllocation, $transition);
    }

    /**
     * The key shared by every movement of ONE consumption operation.
     *
     * This is what makes "all the movements of that handover" a query rather
     * than a reconstruction, which is what a rollback investigation needs.
     */
    public static function correlationKey(int $idFulfillment, string $transition): string
    {
        return sprintf('ts_fulfil_%d_%s', $idFulfillment, $transition);
    }

    /**
     * Build one `sale_out` movement.
     *
     * The quantity is passed as a POSITIVE count and negated here, so that no
     * caller ever has to remember the sign. A caller that got it wrong would
     * post an inbound movement typed as a sale, and the ledger would grow
     * every time somebody bought something.
     *
     * @return array<string, mixed>
     */
    public static function movement(
        int $idFulfillment,
        int $idFulfillmentAllocation,
        int $idBatch,
        int $idLocation,
        int $quantity,
        string $transition,
        string $actorType,
        ?int $actorId,
        string $occurredAt,
        ?string $note = null
    ): array {
        return [
            'id_ts_stock_batch' => $idBatch,
            'id_ts_storage_location' => $idLocation,
            'movement_type' => MovementType::SALE_OUT,
            'quantity_delta' => -abs($quantity),
            'idempotency_key' => self::movementKey($idFulfillment, $idFulfillmentAllocation, $transition),
            'correlation_key' => self::correlationKey($idFulfillment, $transition),
            'reference_type' => self::REFERENCE_TYPE,
            'reference_id' => $idFulfillment,
            'reference_line_id' => $idFulfillmentAllocation,
            'reason_code' => ConsumptionTransition::reasonCode($transition),
            'reason_note' => $note,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'occurred_at' => $occurredAt,
        ];
    }

    /** Does this movement row look like one of ours? */
    public static function isFulfillmentMovement(array $movement): bool
    {
        return (string) ($movement['movement_type'] ?? '') === MovementType::SALE_OUT
            && (string) ($movement['reference_type'] ?? '') === self::REFERENCE_TYPE;
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'sign' => 'always negative — a sale takes stock out and never puts it back',
            'idempotency' => 'fulfillment + allocation + transition, derived and never generated',
            'correlation' => 'fulfillment + transition, so one operation is one query',
            'reference' => 'reference_type=fulfillment, reference_id=fulfillment, reference_line_id=fulfillment allocation',
            'posting_path' => 'the consumption service only — the generic ledger form refuses it',
        ];
    }
}
