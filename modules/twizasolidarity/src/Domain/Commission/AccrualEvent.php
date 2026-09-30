<?php
/**
 * TWIZA Solidarity — what generates a commission entitlement, and what reverses one.
 *
 * An entitlement is APPEND-ONLY: `earned` is a positive row that never
 * changes; a refund, a cancellation or a later non-conformity adds a new
 * `reversal` row pointing at it. There is no third state (design §6.2).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Commission;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class AccrualEvent
{
    public const TYPE_EARNED = 'earned';
    public const TYPE_REVERSAL = 'reversal';

    public const PARTNER_ACTIVATED = 'partner_activated';
    public const RECEIPT_ACCEPTED = 'receipt_accepted';
    public const SALE_COLLECTED = 'sale_collected';
    public const SALE_REFUNDED = 'sale_refunded';

    /* ADR-315 — an online order that came through a seller's link. */
    public const ATTRIBUTED_DELIVERED = 'attributed_delivered';
    public const ATTRIBUTED_REVERSED = 'attributed_reversed';

    /** @return string[] */
    public static function triggers(): array
    {
        return [self::PARTNER_ACTIVATED, self::RECEIPT_ACCEPTED, self::SALE_COLLECTED, self::SALE_REFUNDED,
            self::ATTRIBUTED_DELIVERED, self::ATTRIBUTED_REVERSED];
    }

    /** The unique key of one event under one agreement — never a date, never a counter. */
    public static function operationKey(string $trigger, int $idAgreement, int $idSource): string
    {
        return $trigger . ':' . $idAgreement . ':' . $idSource;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::PARTNER_ACTIVATED => 'Referred partner activated',
            self::RECEIPT_ACCEPTED => 'Goods accepted at reception',
            self::SALE_COLLECTED => 'Counter sale collected',
            self::SALE_REFUNDED => 'Counter sale refunded',
            self::ATTRIBUTED_DELIVERED => 'Order through your link delivered',
            self::ATTRIBUTED_REVERSED => 'Order through your link cancelled or refunded',
        ];
    }
}
