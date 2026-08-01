<?php
/**
 * TWIZA Solidarity — the three moments stock actually leaves.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READY IS NOT CONSUMED.                                                 │
 * │                                                                         │
 * │  A prepared order is still TWIZA's stock. It is on a shelf, it can be   │
 * │  counted, and if the customer never comes it is still there. Posting    │
 * │  `sale_out` when an order is marked ready would mean the ledger says a  │
 * │  jar left the building while the jar is visibly in the back room        │
 * │  (ADR-131).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * So there are exactly three transitions that may create a movement, and each
 * one is a person asserting a physical fact:
 *
 *   - `handover` — I gave it to the customer across the counter;
 *   - `pickup`   — the customer came and took it;
 *   - `dispatch` — it left our custody towards the customer's address.
 *
 * `dispatch` is emphatically NOT "the customer received it". P10 has no
 * delivery confirmation, and pretending otherwise would put a claim in the
 * ledger that nobody in TWIZA is in a position to make (ADR-135).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Fulfillment;

final class ConsumptionTransition
{
    public const HANDOVER = 'handover';
    public const PICKUP = 'pickup';
    public const DISPATCH = 'dispatch';

    /** @return string[] */
    public static function all(): array
    {
        return [self::HANDOVER, self::PICKUP, self::DISPATCH];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * The reason code stamped on every `sale_out` this transition posts.
     *
     * A movement that only said "sale_out" would leave a reader unable to
     * tell a counter sale from a dispatched parcel, and those are answered
     * very differently when something goes missing.
     */
    public static function reasonCode(?string $transition): ?string
    {
        return self::isValid($transition) ? 'fulfillment_' . $transition : null;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::HANDOVER => 'Handed to the customer',
            self::PICKUP => 'Collected by the customer',
            self::DISPATCH => 'Dispatched from our custody',
        ];
    }
}
