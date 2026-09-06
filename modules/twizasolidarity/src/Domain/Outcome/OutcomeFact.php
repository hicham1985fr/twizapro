<?php
/**
 * TWIZA Solidarity — what actually happened to an order.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS A FACT VOCABULARY, NOT A VERDICT VOCABULARY.                  │
 * │                                                                        │
 * │  Nothing here says a party did well or badly. "Who is answerable"      │
 * │  is a SEPARATE axis (`AttributionParty`) precisely so that an outcome  │
 * │  can be recorded before, or without ever, being attributed.            │
 * │                                                                        │
 * │  No score. No penalty. No ranking. P17-D does not begin here.          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The vocabulary is derived from the 31 order states that PRODUCTION actually
 * carries — measured, not remembered. It deliberately names the operational
 * stages the shop really runs (a Moroccan cash-on-delivery call-centre flow:
 * intake → telephone confirmation → preparation and collection → delivery →
 * cash collection → closure), because an outcome vocabulary that cannot
 * express the observed lifecycle would force every real order into
 * `NOT_OBSERVABLE`.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Outcome;

final class OutcomeFact
{
    /** The order exists. Nothing has been attempted yet. */
    public const ORDER_PLACED = 'order_placed';

    /**
     * The shop tried to reach the customer and the exchange is unfinished.
     *
     * Deliberately NOT the same fact as a cancellation. 203 of this store's
     * orders have reached a "no answer" state and 132 of those went on to
     * something else; treating the attempt as an ending would misread them.
     */
    public const CUSTOMER_CONTACT_ATTEMPTED = 'customer_contact_attempted';

    /** The customer confirmed the order, by telephone or otherwise. */
    public const CUSTOMER_CONFIRMED = 'customer_confirmed';

    /** Goods are being made ready. */
    public const PREPARATION_STARTED = 'preparation_started';

    /** Goods have physically left the supplying point. */
    public const GOODS_COLLECTED = 'goods_collected';

    /** Goods are with the delivery leg. */
    public const DISPATCHED = 'dispatched';

    /** The customer received the goods. */
    public const DELIVERED = 'delivered';

    /**
     * Money was actually collected.
     *
     * Separate from DELIVERED on purpose: this store records 145 delivery
     * events but 248 orders carrying money, so neither fact implies the other.
     */
    public const PAYMENT_COLLECTED = 'payment_collected';

    /** The order is operationally finished. */
    public const ORDER_CLOSED = 'order_closed';

    /** The order ended without delivery. WHY, and BY WHOM, is not said here. */
    public const CANCELLED = 'cancelled';

    /** Goods came back after delivery. */
    public const RETURNED = 'returned';

    /** Money went back to the customer. */
    public const REFUNDED = 'refunded';

    /**
     * The evidence does not support any of the above.
     *
     * This is a first-class outcome, not a failure of the mapping. An order
     * whose state carries no governed meaning must be recorded as unreadable
     * rather than quietly folded into the nearest plausible fact — that
     * folding is exactly how a reliability figure acquires invented inputs.
     */
    public const NOT_OBSERVABLE = 'not_observable';

    /** @return string[] */
    public static function all(): array
    {
        return [self::ORDER_PLACED, self::CUSTOMER_CONTACT_ATTEMPTED,
            self::CUSTOMER_CONFIRMED, self::PREPARATION_STARTED,
            self::GOODS_COLLECTED, self::DISPATCHED, self::DELIVERED,
            self::PAYMENT_COLLECTED, self::ORDER_CLOSED, self::CANCELLED,
            self::RETURNED, self::REFUNDED, self::NOT_OBSERVABLE];
    }

    /**
     * What each fact is called, for a reader rather than for a comparison.
     *
     * The screen printed the stored word — `customer_confirmed` — in the
     * column an operator reads first. The code stays visible beside it,
     * because it is what the ledger holds and what a support question will
     * quote back.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::ORDER_PLACED => 'Order placed',
            self::CUSTOMER_CONTACT_ATTEMPTED => 'Customer contact attempted',
            self::CUSTOMER_CONFIRMED => 'Customer confirmed',
            self::PREPARATION_STARTED => 'Preparation started',
            self::GOODS_COLLECTED => 'Goods collected',
            self::DISPATCHED => 'Dispatched',
            self::DELIVERED => 'Delivered',
            self::PAYMENT_COLLECTED => 'Payment collected',
            self::ORDER_CLOSED => 'Order closed',
            self::CANCELLED => 'Cancelled',
            self::RETURNED => 'Returned',
            self::REFUNDED => 'Refunded',
            self::NOT_OBSERVABLE => 'Nothing observable',
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Facts that end an order's commercial life.
     *
     * `DELIVERED` is NOT terminal here: this store routinely continues past it
     * to payment collection and closure, and 60 of its 145 delivery events are
     * followed by something else.
     */
    public static function isTerminal(?string $value): bool
    {
        return in_array($value, [self::ORDER_CLOSED, self::CANCELLED,
            self::RETURNED, self::REFUNDED], true);
    }

    /**
     * Facts that mean the customer got what they ordered.
     *
     * Used for counting, never for scoring.
     */
    public static function reachedCustomer(?string $value): bool
    {
        return in_array($value, [self::DELIVERED, self::PAYMENT_COLLECTED,
            self::ORDER_CLOSED, self::RETURNED, self::REFUNDED], true);
    }

    /**
     * Facts recorded after goods physically left the supplying point.
     *
     * This is the boundary that makes seller attribution CONCEIVABLE at all;
     * see `AttributionPolicy`, which still requires a real seller record
     * before allowing it.
     */
    public static function isAfterCollection(?string $value): bool
    {
        return in_array($value, [self::GOODS_COLLECTED, self::DISPATCHED,
            self::DELIVERED, self::PAYMENT_COLLECTED, self::ORDER_CLOSED,
            self::RETURNED, self::REFUNDED], true);
    }
}
