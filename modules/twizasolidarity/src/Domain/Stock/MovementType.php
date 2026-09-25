<?php
/**
 * TWIZA Solidarity — the closed vocabulary of ledger movements.
 *
 * Every movement carries a SIGNED delta, and each type fixes the sign it is
 * allowed to have. A `manual_adjustment_out` with a positive delta is not an
 * unusual adjustment — it is a corrupt row, and it is refused.
 *
 * P5 implements seven types. The rest are RESERVED: named here so a later
 * phase cannot invent a colliding string, and rejected by `isValid()` so
 * nothing can post one before the workflow that owns it exists (ADR-055).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Stock;

final class MovementType
{
    /* ── implemented in P5 ── */
    public const OPENING_IN = 'opening_in';
    public const MANUAL_ADJUSTMENT_IN = 'manual_adjustment_in';
    public const MANUAL_ADJUSTMENT_OUT = 'manual_adjustment_out';
    public const INTERNAL_TRANSFER_OUT = 'internal_transfer_out';
    public const INTERNAL_TRANSFER_IN = 'internal_transfer_in';
    public const CORRECTION_IN = 'correction_in';
    public const CORRECTION_OUT = 'correction_out';

    /* ── implemented in P6 ── */

    /**
     * A receipt from a cooperative.
     *
     * Posted ONLY by a committed receiving session (ADR-078). It is not an
     * opening balance and never was: an opening declares stock that already
     * exists, a receipt records goods that arrived and were inspected.
     */
    public const RECEIPT_IN = 'receipt_in';

    /* ── implemented in P10 ── */

    /**
     * Stock leaving because a customer took it.
     *
     * Posted ONLY by a fulfillment consumption operation (ADR-131). Like an
     * opening and a receipt, it is the tail of an operation with rules the
     * generic path knows nothing about — a confirmed reservation, a frozen
     * allocation, and a person asserting that goods physically left custody.
     *
     * A hand-posted `sale_out` would be stock leaving the ledger with no
     * order behind it and no reservation to consume, which is exactly the
     * discrepancy the ledger exists to make impossible.
     */
    public const SALE_OUT = 'sale_out';

    /* ── P13: goods coming back from a customer ──
       Positive, always. A return puts units INTO the ledger; it never takes
       the original `sale_out` back out (ADR-172). Three types rather than one
       because where the units land is a different fact from the fact that
       they came back, and merging them would lose it. */
    public const CUSTOMER_RETURN_IN = 'customer_return_in';
    public const RETURN_QUARANTINE_IN = 'return_quarantine_in';
    public const RETURN_DAMAGED_IN = 'return_damaged_in';

    /* ── reserved for later phases, NOT usable ── */
    public const SUPPLIER_RETURN_OUT = 'supplier_return_out';
    public const DAMAGE_OUT = 'damage_out';
    public const QUARANTINE_TRANSFER = 'quarantine_transfer';
    public const FULFILMENT_OUT = 'fulfilment_out';

    /**
     * Type => required sign. +1 inbound, -1 outbound.
     *
     * @return array<string, int>
     */
    public static function signs(): array
    {
        return [
            self::OPENING_IN => 1,
            self::MANUAL_ADJUSTMENT_IN => 1,
            self::MANUAL_ADJUSTMENT_OUT => -1,
            self::INTERNAL_TRANSFER_OUT => -1,
            self::INTERNAL_TRANSFER_IN => 1,
            self::CORRECTION_IN => 1,
            self::CORRECTION_OUT => -1,
            self::RECEIPT_IN => 1,
            self::SALE_OUT => -1,
            self::CUSTOMER_RETURN_IN => 1,
            self::RETURN_QUARANTINE_IN => 1,
            self::RETURN_DAMAGED_IN => 1,
        ];
    }

    /** @return string[] the types P5 accepts */
    public static function all(): array
    {
        return array_keys(self::signs());
    }

    /** @return string[] named, but refused until their phase arrives */
    public static function reserved(): array
    {
        return [
            self::SUPPLIER_RETURN_OUT, self::DAMAGE_OUT,
            self::QUARANTINE_TRANSFER, self::FULFILMENT_OUT,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function isReserved(?string $value): bool
    {
        return $value !== null && in_array($value, self::reserved(), true);
    }

    /** +1, -1, or 0 when the type is unknown. */
    public static function signOf(?string $value): int
    {
        if ($value === null) {
            return 0;
        }

        return self::signs()[$value] ?? 0;
    }

    /** Does this delta have the sign this type requires? */
    public static function signMatches(?string $type, int $delta): bool
    {
        if (!self::isValid($type) || $delta === 0) {
            return false;
        }

        return ($delta > 0 ? 1 : -1) === self::signOf($type);
    }

    /**
     * Is this the opening movement?
     *
     * Named rather than compared inline, because the opening is the one type
     * that may only be posted through the opening operation (ADR-066).
     */
    public static function isOpening(?string $type): bool
    {
        return $type === self::OPENING_IN;
    }

    /**
     * Is this a movement only a receiving commit may post?
     *
     * Like an opening, a receipt is the tail of an operation with its own
     * rules — inspection, dispositions, locations — that the generic posting
     * path knows nothing about (ADR-078).
     */
    public static function isReceipt(?string $type): bool
    {
        return $type === self::RECEIPT_IN;
    }

    /**
     * Is this a movement only a fulfillment consumption may post?
     *
     * The third member of the same family as an opening and a receipt. The
     * generic posting path refuses all three, because each one is the tail of
     * an operation that owns locks and invariants the generic path cannot
     * even see (ADR-131).
     */
    public static function isSale(?string $type): bool
    {
        return $type === self::SALE_OUT;
    }

    /**
     * Types that put customer-returned goods back into the ledger.
     *
     * @return string[]
     */
    /**
     * The movement types that may be the FIRST thing in a batch.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  A BATCH STARTS THREE WAYS, NOT TWO.                             │
     * │                                                                  │
     * │  Stock is opened, or received from a cooperative, or HANDED BACK │
     * │  BY A CUSTOMER — and the third mints a batch of its own, because │
     * │  a returned unit is not the one that left: it has been somewhere │
     * │  else, it may be sellable or quarantined or damaged, and putting │
     * │  it back into its original batch would erase that.               │
     * │                                                                  │
     * │  `stock_batch_open_without_opening` listed only the first two    │
     * │  and raised an ERROR on the first return this module ever        │
     * │  committed — P13 was written after the check and nothing had     │
     * │  exercised it until a demo did. The ledger DID say how that      │
     * │  batch started; the check did not know the word.                 │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * Derived from `returnTypes()` rather than listed, so a fourth return
     * disposition added later is an opening here without anybody
     * remembering to say so.
     *
     * @return string[]
     */
    public static function batchOpening(): array
    {
        return array_merge([self::OPENING_IN, self::RECEIPT_IN], self::returnTypes());
    }
    public static function returnTypes(): array
    {
        return [self::CUSTOMER_RETURN_IN, self::RETURN_QUARANTINE_IN, self::RETURN_DAMAGED_IN];
    }

    /**
     * Is this a return movement?
     *
     * Like an opening, a receipt and a sale, a return is refused by the
     * GENERIC posting path. It is the tail of a return commit, which owns the
     * authorization, the inspection, the dispositions and the locations — none
     * of which the generic path can see (ADR-131, extended in ADR-176).
     */
    public static function isCustomerReturn(?string $type): bool
    {
        return $type !== null && in_array($type, self::returnTypes(), true);
    }

    /** Types a human posts by hand, and which therefore need a reason. */
    /**
     * Is this movement one side of an internal transfer?
     *
     * A transfer side is never corrected on its own: the two sides are one
     * logical operation and must be reversed together (ADR-064).
     */
    public static function isTransferSide(?string $type): bool
    {
        return $type === self::INTERNAL_TRANSFER_OUT || $type === self::INTERNAL_TRANSFER_IN;
    }

    public static function requiresReason(?string $type): bool
    {
        return in_array($type, [
            self::MANUAL_ADJUSTMENT_IN,
            self::MANUAL_ADJUSTMENT_OUT,
            self::CORRECTION_IN,
            self::CORRECTION_OUT,
        ], true);
    }

    /** The compensating type that reverses a given one. */
    public static function compensatingFor(?string $type): ?string
    {
        if (!self::isValid($type)) {
            return null;
        }

        return self::signOf($type) > 0 ? self::CORRECTION_OUT : self::CORRECTION_IN;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::OPENING_IN => 'Opening balance in',
            self::MANUAL_ADJUSTMENT_IN => 'Manual adjustment in',
            self::MANUAL_ADJUSTMENT_OUT => 'Manual adjustment out',
            self::INTERNAL_TRANSFER_OUT => 'Internal transfer out',
            self::INTERNAL_TRANSFER_IN => 'Internal transfer in',
            self::CORRECTION_IN => 'Correction in',
            self::CORRECTION_OUT => 'Correction out',
            self::RECEIPT_IN => 'Receipt in',
            self::SALE_OUT => 'Sale out',
            self::CUSTOMER_RETURN_IN => 'Customer return in',
            self::RETURN_QUARANTINE_IN => 'Customer return to quarantine',
            self::RETURN_DAMAGED_IN => 'Customer return, damaged',
        ];
    }
}
