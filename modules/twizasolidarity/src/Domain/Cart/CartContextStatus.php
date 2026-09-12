<?php
/**
 * TWIZA Solidarity — the life of one cart context.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE WAY, AND ONCE ONLY.                                                │
 * │                                                                         │
 * │  A context is quoted, submitted, attached to a cart, tied to an order   │
 * │  and consumed — and then it is finished forever. Every terminal state   │
 * │  is terminal: there is no path back to `draft`, and `consumed` accepts  │
 * │  no successor at all. That is what makes "a token is good once" a       │
 * │  property of the data rather than a promise in a comment (ADR-105).     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cart;

final class CartContextStatus
{
    /** Created, nothing asked of availability yet. */
    public const DRAFT = 'draft';

    /** Availability answered, plan frozen, token issued. */
    public const QUOTED = 'quoted';

    /** The customer pressed the button; the request is in flight. */
    public const SUBMITTED = 'submitted';

    /** A PrestaShop cart exists and this context belongs to it. */
    public const ATTACHED_TO_CART = 'attached_to_cart';

    /** A PrestaShop order exists and this context belongs to it. */
    public const ORDER_CREATED = 'order_created';

    /** Finished. An OrderContext exists. Nothing further may happen. */
    public const CONSUMED = 'consumed';

    /** Its moment passed unused. */
    public const EXPIRED = 'expired';

    /** Something went wrong, and the context records that rather than hiding it. */
    public const FAILED = 'failed';

    /** Abandoned deliberately. */
    public const CANCELLED = 'cancelled';

    /**
     * Served, but by a different context.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A KIOSK LIST IS NOT SOLD BY THE CONTEXT THE KIOSK MADE.           │
     * │                                                                    │
     * │  `OrderAttachmentService::attach()` wants the PLAINTEXT token, and │
     * │  the plaintext exists once, in the visitor's hand, and is never    │
     * │  stored — which is the whole point of it. The cashier has a code,  │
     * │  not a token, so the counter re-quotes the list's lines against    │
     * │  TODAY's shelf and sells those.                                    │
     * │                                                                    │
     * │  The kiosk's own context then has to end somewhere, and none of    │
     * │  the nine states said what happened to it. `consumed` is false —   │
     * │  an integrity check requires an order context and there is none.   │
     * │  `cancelled` means « abandoned deliberately », and this list was   │
     * │  the opposite: it was served.                                      │
     * │                                                                    │
     * │  So the vocabulary grew a word rather than one of the nine being   │
     * │  stretched to cover a tenth meaning.                               │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * Terminal, and reached only from `submitted`: a list can only be
     * superseded after the visitor has finished it.
     */
    public const SUPERSEDED = 'superseded';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::QUOTED, self::SUBMITTED, self::ATTACHED_TO_CART,
            self::ORDER_CREATED, self::CONSUMED, self::EXPIRED, self::FAILED,
            self::CANCELLED, self::SUPERSEDED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * States from which nothing further may happen.
     *
     * @return string[]
     */
    public static function terminal(): array
    {
        return [self::CONSUMED, self::EXPIRED, self::FAILED, self::CANCELLED, self::SUPERSEDED];
    }

    public static function isTerminal(?string $value): bool
    {
        return $value !== null && in_array($value, self::terminal(), true);
    }

    /**
     * The states a token may still be presented from.
     *
     * `quoted` is included because the quick-order form posts in one shot:
     * there is no separate "submit" step to move the context through first,
     * so the token arrives while the context is still merely quoted.
     *
     * @return string[]
     */
    public static function presentable(): array
    {
        return [self::QUOTED, self::SUBMITTED, self::ATTACHED_TO_CART];
    }

    public static function isPresentable(?string $value): bool
    {
        return $value !== null && in_array($value, self::presentable(), true);
    }

    /**
     * May this status become that one?
     *
     * Written as an explicit map rather than a set of `if`s, because the
     * interesting property is which transitions are ABSENT — and a map shows
     * that at a glance.
     *
     * @return string[]
     */
    public static function allowedFrom(string $status): array
    {
        $map = [
            self::DRAFT => [self::QUOTED, self::EXPIRED, self::FAILED, self::CANCELLED],
            self::QUOTED => [self::SUBMITTED, self::ATTACHED_TO_CART, self::ORDER_CREATED,
                self::EXPIRED, self::FAILED, self::CANCELLED],
            /* `superseded` only from here: a kiosk list is superseded after
               the visitor finished it and a cashier sold those lines. */
            self::SUBMITTED => [self::ATTACHED_TO_CART, self::ORDER_CREATED,
                self::EXPIRED, self::FAILED, self::CANCELLED, self::SUPERSEDED],
            self::ATTACHED_TO_CART => [self::ORDER_CREATED, self::EXPIRED, self::FAILED, self::CANCELLED],
            self::ORDER_CREATED => [self::CONSUMED, self::FAILED],
            /* Terminal. All five deliberately empty. */
            self::CONSUMED => [],
            self::EXPIRED => [],
            self::FAILED => [],
            self::CANCELLED => [],
            self::SUPERSEDED => [],
        ];

        return $map[$status] ?? [];
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::allowedFrom($from), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::QUOTED => 'Quoted',
            self::SUBMITTED => 'Submitted',
            self::ATTACHED_TO_CART => 'Attached to cart',
            self::ORDER_CREATED => 'Order created',
            self::CONSUMED => 'Consumed',
            self::EXPIRED => 'Expired',
            self::FAILED => 'Failed',
            self::CANCELLED => 'Cancelled',
            self::SUPERSEDED => 'Served by another context',
        ];
    }
}
