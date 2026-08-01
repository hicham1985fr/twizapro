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

    /* ── reserved for later phases, NOT usable ── */
    public const RECEIPT_IN = 'receipt_in';
    public const SALE_OUT = 'sale_out';
    public const CUSTOMER_RETURN_IN = 'customer_return_in';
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
            self::RECEIPT_IN, self::SALE_OUT, self::CUSTOMER_RETURN_IN,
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
        ];
    }
}
