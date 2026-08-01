<?php
/**
 * TWIZA Solidarity — how a product might be supplied when none is sellable.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  FUTURE SUPPLY IS NOT AVAILABILITY.                                     │
 * │                                                                         │
 * │  "A cooperative could make this" is a different sentence from "this is  │
 * │  in stock", and P7A never lets the second be inferred from the first    │
 * │  (ADR-091).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

use Twiza\Solidarity\Domain\Offer\SupplyMode;

final class SupplyOptionType
{
    /** Sellable stock exists under this offer right now. */
    public const IN_STOCK_CANDIDATE = 'in_stock_candidate';

    /** The cooperative holds or can send it under an ordinary offer. */
    public const COOPERATIVE_SUPPLY = 'cooperative_supply';

    /** It would be made on request. Not stock, and never called available. */
    public const MADE_TO_ORDER = 'made_to_order';

    /** No eligible offer at all. */
    public const UNAVAILABLE = 'unavailable';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::IN_STOCK_CANDIDATE, self::COOPERATIVE_SUPPLY,
            self::MADE_TO_ORDER, self::UNAVAILABLE,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** Which option an offer represents, given whether it has sellable stock. */
    public static function forOffer(string $supplyMode, bool $hasSellableStock): string
    {
        if ($hasSellableStock) {
            return self::IN_STOCK_CANDIDATE;
        }

        return $supplyMode === SupplyMode::MADE_TO_ORDER
            ? self::MADE_TO_ORDER
            : self::COOPERATIVE_SUPPLY;
    }

    /** Does this option describe stock that exists today? */
    public static function isPresentStock(?string $value): bool
    {
        return $value === self::IN_STOCK_CANDIDATE;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::IN_STOCK_CANDIDATE => 'In stock',
            self::COOPERATIVE_SUPPLY => 'Cooperative supply possible',
            self::MADE_TO_ORDER => 'Made to order',
            self::UNAVAILABLE => 'Unavailable',
        ];
    }
}
