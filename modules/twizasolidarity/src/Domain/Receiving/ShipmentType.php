<?php
/**
 * TWIZA Solidarity — what kind of arrival a shipment represents.
 *
 * Two are usable in P6. The rest are named so that the vocabulary is decided
 * once, and refused so that nothing can quietly start using a workflow that
 * does not exist yet — the same discipline the reserved movement types follow
 * (ADR-055).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

final class ShipmentType
{
    /** Goods sent by a cooperative against its offers. */
    public const COOPERATIVE_DELIVERY = 'cooperative_delivery';

    /** An arrival recorded by hand, with no upstream document. */
    public const MANUAL_EXPECTED_DELIVERY = 'manual_expected_delivery';

    /* ── Named, refused. Each needs a workflow P6 does not build. ───────── */

    /** Between two sales points: needs goods-in-transit (ADR-060). */
    public const SALES_POINT_TRANSFER = 'sales_point_transfer';

    /** From a customer: needs a returns workflow. */
    public const CUSTOMER_RETURN = 'customer_return';

    /** Back to a cooperative: an outflow, not a receipt. */
    public const SUPPLIER_RETURN = 'supplier_return';

    /** @return string[] */
    public static function all(): array
    {
        return [self::COOPERATIVE_DELIVERY, self::MANUAL_EXPECTED_DELIVERY];
    }

    /** @return string[] */
    public static function reserved(): array
    {
        return [self::SALES_POINT_TRANSFER, self::CUSTOMER_RETURN, self::SUPPLIER_RETURN];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function isReserved(?string $value): bool
    {
        return $value !== null && in_array($value, self::reserved(), true);
    }

    public static function default(): string
    {
        return self::COOPERATIVE_DELIVERY;
    }

    /**
     * Does this type expect an offer behind every line?
     *
     * A cooperative delivery does: the offer is what fixes the economics the
     * batch will freeze. A manual arrival still needs one in P6, because a
     * batch without an offer has no price to snapshot (ADR-054).
     */
    public static function requiresOffer(?string $value): bool
    {
        return self::isValid($value);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::COOPERATIVE_DELIVERY => 'Cooperative delivery',
            self::MANUAL_EXPECTED_DELIVERY => 'Manually expected delivery',
        ];
    }
}
