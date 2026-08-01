<?php
/**
 * TWIZA Solidarity — what "sellable" means, version 1.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PHYSICAL STOCK IS NOT SELLABLE STOCK.                                  │
 * │                                                                         │
 * │  Seventeen units on hand can be seven units sellable. The other ten are │
 * │  quarantined, on display, damaged, or in a general store that policy    │
 * │  does not publish. Collapsing those into one word called "available"    │
 * │  is how a shop sells goods it is holding for a reason (ADR-087).        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The policy carries a VERSION. A result computed today says which rules
 * produced it, so a result read next year can still be explained after the
 * rules change (ADR-086). Changing any rule below means minting V2, not
 * editing V1.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

use Twiza\Solidarity\Domain\SalesPoint\LocationType;
use Twiza\Solidarity\Domain\Stock\BatchStatus;

final class AvailabilityPolicy
{
    /** Stamped onto every result. Bump it, never edit the rules in place. */
    public const VERSION = 'AVAILABILITY_POLICY_V1';

    /**
     * Location types whose stock may be sold.
     *
     * Exactly one. `general` is deliberately excluded in V1: a general store
     * is where things are put when nobody has decided what they are for, and
     * publishing it would sell goods on the strength of an absent decision
     * (ADR-088).
     *
     * @return string[]
     */
    public static function sellableLocationTypes(): array
    {
        return [LocationType::SELLABLE];
    }

    /**
     * Batch statuses whose stock may be sold.
     *
     * `blocked` is held, `closed` and `archived` are finished, and `draft`
     * holds nothing by definition.
     *
     * @return string[]
     */
    public static function sellableBatchStatuses(): array
    {
        return [BatchStatus::OPEN];
    }

    public static function isSellableLocationType(?string $type): bool
    {
        return $type !== null && in_array($type, self::sellableLocationTypes(), true);
    }

    public static function isSellableBatchStatus(?string $status): bool
    {
        return $status !== null && in_array($status, self::sellableBatchStatuses(), true);
    }

    /**
     * The exclusion reason a location type earns, when it is not sellable.
     *
     * Every excluded unit gets a reason it can be reported under, so a
     * breakdown can say *why* thirteen of seventeen are not for sale.
     */
    public static function reasonForLocationType(string $type): string
    {
        switch ($type) {
            case LocationType::QUARANTINE:
                return AvailabilityReason::LOCATION_QUARANTINE;

            case LocationType::RECEIVING:
                return AvailabilityReason::LOCATION_RECEIVING;

            case LocationType::DAMAGED:
                return AvailabilityReason::LOCATION_DAMAGED;

            case LocationType::RETURNS:
                return AvailabilityReason::LOCATION_RETURNS;

            case LocationType::DISPLAY:
                return AvailabilityReason::LOCATION_DISPLAY;

            case LocationType::GENERAL:
                return AvailabilityReason::LOCATION_GENERAL_NON_SELLABLE;

            default:
                return AvailabilityReason::LOCATION_GENERAL_NON_SELLABLE;
        }
    }

    /**
     * The exclusion reason a batch status earns.
     *
     * Returns null when the status is fine — the caller then keeps looking.
     */
    public static function reasonForBatchStatus(string $status): ?string
    {
        switch ($status) {
            case BatchStatus::BLOCKED:
                return AvailabilityReason::BATCH_BLOCKED;

            case BatchStatus::CLOSED:
                return AvailabilityReason::BATCH_CLOSED;

            case BatchStatus::ARCHIVED:
                return AvailabilityReason::BATCH_ARCHIVED;

            case BatchStatus::DRAFT:
                return AvailabilityReason::BATCH_DRAFT;

            default:
                return null;
        }
    }

    /**
     * A human-readable statement of what V1 does.
     *
     * Shown in the Back Office beside every preview, because a number nobody
     * can account for is worse than no number.
     *
     * @return string[]
     */
    public static function describe(): array
    {
        return [
            'Sellable stock is stock in an ACTIVE location of type "sellable", at an ACTIVE sales point that can store stock.',
            'The batch must be OPEN, not expired, and its product and combination snapshots must still resolve.',
            'General, display, receiving, quarantine, damaged and returns locations are excluded in V1.',
            'Nothing here reserves, allocates or synchronises anything. It answers a question and forgets it.',
        ];
    }
}
