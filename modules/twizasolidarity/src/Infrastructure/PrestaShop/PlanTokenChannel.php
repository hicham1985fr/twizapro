<?php
/**
 * TWIZA Solidarity — how a plan token travels from the quote to the order.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHY NOT A HIDDEN FORM FIELD                                            │
 * │                                                                         │
 * │  The obvious design — TWIZA renders `<input type="hidden"               │
 * │  name="ts_plan_token">` into the quick-order form through the product   │
 * │  page hook — DOES NOT WORK against quickorder 1.4.1, and it fails       │
 * │  silently, which is worse.                                              │
 * │                                                                         │
 * │  Its form has no `<form>` element at all. The submit button's handler   │
 * │  builds a `FormData` field by field with explicit `append()` calls and  │
 * │  posts that. It never serialises the surrounding DOM. A hidden input    │
 * │  we injected would render perfectly, sit there looking correct, and     │
 * │  never be transmitted — and every order would arrive with no token      │
 * │  while the page looked right.                                           │
 * │                                                                         │
 * │  So the token travels in the PrestaShop cookie instead, written by      │
 * │  TWIZA at quote time and read back inside `actionValidateOrder` in the  │
 * │  submission request. `quickorder` is not modified, not monkey-patched,  │
 * │  and does not know this exists (ADR-107).                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The POST field is still checked FIRST, and takes precedence. Nothing posts
 * it today, but a kiosk client, a future quickorder, or any other caller can
 * — and when one does, it binds the token to that exact submission rather
 * than to the browser session, which is strictly better. The code is ready
 * for the day that happens and costs nothing until then.
 *
 * WHAT IS STORED IN THE COOKIE. The plaintext token, and nothing else — no
 * product, no quantity, no price, no personal data. PrestaShop's cookie is
 * encrypted and integrity-checked, so this is no more exposed than a hidden
 * field would have been, and it never appears in the DOM or in a URL
 * (ADR-109).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\PrestaShop;

use Twiza\Solidarity\Domain\Cart\PlanToken;

final class PlanTokenChannel
{
    /** The field a client may post. Checked first, always. */
    public const REQUEST_FIELD = 'ts_plan_token';

    /** Where the token waits between the quote and the submission. */
    public const COOKIE_KEY = 'ts_plan_token';

    /** The channel the quote was made for, so a mismatch can be detected. */
    public const COOKIE_CHANNEL_KEY = 'ts_plan_channel';

    /**
     * The token for this request, or null.
     *
     * Order matters: an explicitly posted token beats a remembered one,
     * because it was chosen for THIS submission while the cookie merely
     * describes the most recent quote in this browser.
     */
    public static function read(?\Cookie $cookie = null): ?string
    {
        $posted = self::readPosted();

        if ($posted !== null) {
            return $posted;
        }

        return self::readCookie($cookie);
    }

    /** The token a client posted, if it posted one. */
    public static function readPosted(): ?string
    {
        if (!class_exists('\Tools')) {
            return null;
        }

        $value = \Tools::getValue(self::REQUEST_FIELD);

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** The token remembered from the quote, if there is one. */
    public static function readCookie(?\Cookie $cookie = null): ?string
    {
        $cookie = $cookie ?: self::currentCookie();

        if ($cookie === null) {
            return null;
        }

        $value = $cookie->{self::COOKIE_KEY} ?? null;

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /** The channel the remembered quote was made for. */
    public static function readChannel(?\Cookie $cookie = null): ?string
    {
        $cookie = $cookie ?: self::currentCookie();

        if ($cookie === null) {
            return null;
        }

        $value = $cookie->{self::COOKIE_CHANNEL_KEY} ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Remember a freshly issued token.
     *
     * Refuses anything that is not shaped like a token, so a bug elsewhere
     * cannot put arbitrary content into a customer's cookie.
     */
    public static function remember(string $token, string $salesChannel, ?\Cookie $cookie = null): bool
    {
        if (!PlanToken::isWellFormed($token)) {
            return false;
        }

        $cookie = $cookie ?: self::currentCookie();

        if ($cookie === null) {
            return false;
        }

        $cookie->{self::COOKIE_KEY} = $token;
        $cookie->{self::COOKIE_CHANNEL_KEY} = $salesChannel;
        $cookie->write();

        return true;
    }

    /**
     * Forget it.
     *
     * Called as soon as an attachment is decided — successfully or not. A
     * token that stays in the cookie after its context is consumed would be
     * presented again by the customer's next order and refused as
     * `token_already_consumed`, filling the failure log with noise that
     * describes our own housekeeping rather than a real problem.
     */
    public static function forget(?\Cookie $cookie = null): void
    {
        $cookie = $cookie ?: self::currentCookie();

        if ($cookie === null) {
            return;
        }

        unset($cookie->{self::COOKIE_KEY}, $cookie->{self::COOKIE_CHANNEL_KEY});
        $cookie->write();
    }

    /**
     * The cookie of the request in progress, if there is one.
     *
     * Everything here degrades to null rather than throwing: this runs inside
     * `actionValidateOrder`, where an exception would reach `validateOrder()`
     * and endanger an order that already exists (ADR-106).
     */
    private static function currentCookie(): ?\Cookie
    {
        if (!class_exists('\Context')) {
            return null;
        }

        try {
            $context = \Context::getContext();
        } catch (\Throwable $e) {
            return null;
        }

        if (!is_object($context) || !isset($context->cookie) || !($context->cookie instanceof \Cookie)) {
            return null;
        }

        return $context->cookie;
    }
}
