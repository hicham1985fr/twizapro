<?php
/**
 * TWIZA Solidarity — every way attaching an order to a context can go wrong.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE ORDER SURVIVES ALL OF THESE.                                       │
 * │                                                                         │
 * │  Every code below describes a TWIZA failure, never a PrestaShop one.    │
 * │  By the time attachment runs, the customer's order exists and is being  │
 * │  created; nothing here may abort it, undo it, or pretend it did not     │
 * │  happen. The worst outcome any of these produces is an order that TWIZA │
 * │  knows nothing about — visible, diagnosed, and repairable by hand       │
 * │  (ADR-106).                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * A closed list, because a free-text failure reason is a failure nobody can
 * count. Each one is a row in the failure matrix and a filter in the Back
 * Office.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cart;

final class AttachmentFailure
{
    /** It worked. Present so the column is never NULL-as-success. */
    public const NONE = 'none';

    /* ── The token never arrived, or arrived unusable ───────────────────── */

    /** No plan token in the request or the channel. Not an error by itself. */
    public const TOKEN_MISSING = 'token_missing';

    /** Something arrived, but it is not shaped like a token. */
    public const TOKEN_MALFORMED = 'token_malformed';

    /** Well-formed, but no context has that hash. */
    public const TOKEN_UNKNOWN = 'token_unknown';

    /** The context is past its expiry. */
    public const TOKEN_EXPIRED = 'token_expired';

    /** Already consumed — by this order or another one. */
    public const TOKEN_ALREADY_CONSUMED = 'token_already_consumed';

    /** The context is in a state that cannot receive an order. */
    public const CONTEXT_NOT_PRESENTABLE = 'context_not_presentable';

    /* ── The token is real, but does not describe this order ────────────── */

    /** The stored payload no longer hashes to what was recorded. */
    public const PAYLOAD_HASH_MISMATCH = 'payload_hash_mismatch';

    /** The order is for a different product. */
    public const PRODUCT_MISMATCH = 'product_mismatch';

    /** Right product, wrong combination. */
    public const COMBINATION_MISMATCH = 'combination_mismatch';

    /** Right product and combination, different quantity. */
    public const QUANTITY_MISMATCH = 'quantity_mismatch';

    /** The context was tied to one cart and the order came from another. */
    public const CART_MISMATCH = 'cart_mismatch';

    /** The order arrived through a channel this plan was not made for. */
    public const CHANNEL_MISMATCH = 'channel_mismatch';

    /** The order has more or fewer lines than the plan accounts for. */
    public const ORDER_LINE_COUNT_MISMATCH = 'order_line_count_mismatch';

    /* ── Structural problems ────────────────────────────────────────────── */

    /** This order already has a context, and it is a different one. */
    public const ORDER_ALREADY_ATTACHED = 'order_already_attached';

    /** Two live plans fit this order equally well. Refusing beats guessing. */
    public const AMBIGUOUS_CANDIDATE = 'ambiguous_candidate';

    /** The context has no item plan at all. */
    public const PLAN_MISSING = 'plan_missing';

    /** A second order from a double submission, after the first consumed the context. */
    public const DUPLICATE_ORDER_UNATTACHED = 'duplicate_order_unattached';

    /** The attachment could not be written. */
    public const PERSISTENCE_FAILED = 'persistence_failed';

    /** Something threw. The order still stands. */
    public const UNEXPECTED_ERROR = 'unexpected_error';

    /**
     * A plan was required and none arrived.
     *
     * Only ever raised for a submission that carried `ts_contract_required`.
     * Legacy traffic without the marker is `token_missing` and benign
     * (ADR-114).
     */
    public const CONTRACT_TOKEN_REQUIRED = 'contract_token_required';

    /**
     * The POST and the cookie named different contexts.
     *
     * NOT a refusal — the POST wins and the attachment proceeds. It is
     * recorded because a lingering cookie is evidence worth having while the
     * deprecated transport is retired (ADR-113).
     */
    public const COOKIE_POST_MISMATCH = 'cookie_post_mismatch';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::NONE,
            self::TOKEN_MISSING, self::TOKEN_MALFORMED, self::TOKEN_UNKNOWN,
            self::TOKEN_EXPIRED, self::TOKEN_ALREADY_CONSUMED, self::CONTEXT_NOT_PRESENTABLE,
            self::PAYLOAD_HASH_MISMATCH, self::PRODUCT_MISMATCH, self::COMBINATION_MISMATCH,
            self::QUANTITY_MISMATCH, self::CART_MISMATCH, self::CHANNEL_MISMATCH,
            self::ORDER_LINE_COUNT_MISMATCH, self::ORDER_ALREADY_ATTACHED,
            self::AMBIGUOUS_CANDIDATE, self::PLAN_MISSING, self::DUPLICATE_ORDER_UNATTACHED,
            self::PERSISTENCE_FAILED, self::UNEXPECTED_ERROR,
            self::CONTRACT_TOKEN_REQUIRED, self::COOKIE_POST_MISMATCH,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function isFailure(?string $value): bool
    {
        return $value !== null && $value !== self::NONE && self::isValid($value);
    }

    /**
     * Failures that mean "no plan was offered", as opposed to "a plan was
     * offered and rejected".
     *
     * The distinction matters for diagnostics: an order placed by someone who
     * never got a quote is NORMAL — most of the shop's traffic today — while
     * a rejected plan is a real signal. Counting the two together would bury
     * every genuine problem under ordinary business (ADR-106).
     *
     * @return string[]
     */
    public static function benign(): array
    {
        return [self::NONE, self::TOKEN_MISSING, self::COOKIE_POST_MISMATCH];
    }

    public static function isBenign(?string $value): bool
    {
        return $value !== null && in_array($value, self::benign(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::NONE => 'Attached successfully',
            self::TOKEN_MISSING => 'No plan token was presented',
            self::TOKEN_MALFORMED => 'The plan token was malformed',
            self::TOKEN_UNKNOWN => 'The plan token matches no context',
            self::TOKEN_EXPIRED => 'The plan token had expired',
            self::TOKEN_ALREADY_CONSUMED => 'The plan token was already used',
            self::CONTEXT_NOT_PRESENTABLE => 'The context was not in a usable state',
            self::PAYLOAD_HASH_MISMATCH => 'The stored plan no longer matches its hash',
            self::PRODUCT_MISMATCH => 'The order is for a different product',
            self::COMBINATION_MISMATCH => 'The order is for a different combination',
            self::QUANTITY_MISMATCH => 'The order quantity differs from the plan',
            self::CART_MISMATCH => 'The order came from a different cart',
            self::CHANNEL_MISMATCH => 'The order arrived through a different channel',
            self::ORDER_LINE_COUNT_MISMATCH => 'The order has more lines than the plan',
            self::ORDER_ALREADY_ATTACHED => 'The order already has a different context',
            self::AMBIGUOUS_CANDIDATE => 'More than one plan fits this order',
            self::PLAN_MISSING => 'The context has no item plan',
            self::DUPLICATE_ORDER_UNATTACHED => 'A duplicate order left without a context',
            self::PERSISTENCE_FAILED => 'The attachment could not be saved',
            self::UNEXPECTED_ERROR => 'An unexpected error occurred during attachment',
            self::CONTRACT_TOKEN_REQUIRED => 'A plan was required for this entry point and none was presented',
            self::COOKIE_POST_MISMATCH => 'The POST token and the cookie token named different contexts',
        ];
    }
}
