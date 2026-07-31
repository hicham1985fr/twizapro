<?php
/**
 * TWIZA Solidarity — how a cooperative proposes to supply an offer.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS A DEFAULT, NOT A FACT (ADR-045).                               │
 * │                                                                         │
 * │  The column is `default_supply_mode` and the name is deliberate. It is  │
 * │  the contractual arrangement *proposed by this offer*. It is not the    │
 * │  ownership of any physical goods, because P4 has no physical goods.     │
 * │                                                                         │
 * │  When P5 receives a StockBatch it must COPY this value onto the batch   │
 * │  and freeze it there. A batch received on consignment stays consignment │
 * │  forever, even if the offer is later renegotiated to `purchased`.       │
 * │  Reading the offer to learn how an existing batch is owned would give   │
 * │  the wrong answer the first time terms change.                          │
 * │                                                                         │
 * │  NO supply mode creates stock. Not one of them.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

final class SupplyMode
{
    /** The cooperative retains ownership until the goods are sold. */
    public const CONSIGNMENT = 'consignment';

    /** TWIZA buys the goods outright when they are received. */
    public const PURCHASED = 'purchased';

    /** Nothing is made until an order exists. */
    public const MADE_TO_ORDER = 'made_to_order';

    /** @return string[] */
    public static function all(): array
    {
        return [self::CONSIGNMENT, self::PURCHASED, self::MADE_TO_ORDER];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::CONSIGNMENT;
    }

    /**
     * Made-to-order goods are produced on demand, so a real preparation window
     * is mandatory: `preparation_days_max` must be greater than zero.
     *
     * This does NOT make the offer available. Nothing in P4 makes anything
     * available — availability needs stock, and stock arrives in P5.
     */
    public static function requiresPreparationWindow(?string $value): bool
    {
        return $value === self::MADE_TO_ORDER;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::CONSIGNMENT => 'Consignment',
            self::PURCHASED => 'Purchased',
            self::MADE_TO_ORDER => 'Made to order',
        ];
    }
}
