<?php
/**
 * TWIZA Solidarity — the one-word answer, chosen deterministically.
 *
 * Seven statuses, and none of them is the word "available". Each says
 * something different, and the difference matters: `future_supply` and
 * `made_to_order` both mean "not now", but only one of them means a
 * cooperative already holds it (ADR-090).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NOT USED BY CHECKOUT.                                                  │
 * │                                                                         │
 * │  P7A answers questions. Nothing in PrestaShop consults this, and        │
 * │  nothing should until reservation and allocation exist (ADR-094).       │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

final class AvailabilityStatus
{
    /** Enough sellable stock to cover what was asked for. */
    public const SELLABLE_NOW = 'sellable_now';

    /** Some sellable stock, but less than requested. */
    public const PARTIALLY_SELLABLE = 'partially_sellable';

    /** None sellable now; an eligible ordinary offer exists. */
    public const FUTURE_SUPPLY = 'future_supply';

    /** None sellable now; an eligible made-to-order offer exists. */
    public const MADE_TO_ORDER = 'made_to_order';

    /** Stock exists and none of it may be sold. The interesting one. */
    public const PHYSICALLY_PRESENT_NOT_SELLABLE = 'physically_present_not_sellable';

    /** Nothing on hand, and no offer that could supply it. */
    public const UNAVAILABLE = 'unavailable';

    /** The product or combination asked about does not resolve. */
    public const INVALID_CATALOGUE_REFERENCE = 'invalid_catalogue_reference';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::SELLABLE_NOW, self::PARTIALLY_SELLABLE, self::FUTURE_SUPPLY,
            self::MADE_TO_ORDER, self::PHYSICALLY_PRESENT_NOT_SELLABLE,
            self::UNAVAILABLE, self::INVALID_CATALOGUE_REFERENCE,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Decide the status. Pure, total, and the only place the rule lives.
     *
     * Order matters, and it is deliberate:
     *
     *  1. a broken catalogue reference is not an availability answer at all;
     *  2. sellable stock beats everything — if it covers the request, say so;
     *  3. some sellable stock is `partially_sellable`, whatever else is true;
     *  4. no sellable stock but physical stock present is the honest and
     *     easily-missed case: the goods are here and cannot be sold;
     *  5. otherwise a made-to-order offer outranks an ordinary one, because
     *     it is the weaker promise and must not be dressed up as the stronger.
     *
     * `$requested` of zero means "tell me what there is", and any sellable
     * quantity then reads as `sellable_now`.
     */
    public static function decide(
        int $sellableCandidate,
        int $physicalOnHand,
        int $requested,
        bool $hasOrdinarySupply,
        bool $hasMadeToOrderSupply,
        bool $catalogueValid = true
    ): string {
        if (!$catalogueValid) {
            return self::INVALID_CATALOGUE_REFERENCE;
        }

        if ($sellableCandidate > 0) {
            if ($requested <= 0 || $sellableCandidate >= $requested) {
                return self::SELLABLE_NOW;
            }

            return self::PARTIALLY_SELLABLE;
        }

        if ($physicalOnHand > 0) {
            return self::PHYSICALLY_PRESENT_NOT_SELLABLE;
        }

        if ($hasOrdinarySupply) {
            return self::FUTURE_SUPPLY;
        }

        if ($hasMadeToOrderSupply) {
            return self::MADE_TO_ORDER;
        }

        return self::UNAVAILABLE;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::SELLABLE_NOW => 'Sellable now',
            self::PARTIALLY_SELLABLE => 'Partially sellable',
            self::FUTURE_SUPPLY => 'Future supply possible',
            self::MADE_TO_ORDER => 'Made to order',
            self::PHYSICALLY_PRESENT_NOT_SELLABLE => 'Physically present, not sellable',
            self::UNAVAILABLE => 'Unavailable',
            self::INVALID_CATALOGUE_REFERENCE => 'Invalid catalogue reference',
        ];
    }
}
