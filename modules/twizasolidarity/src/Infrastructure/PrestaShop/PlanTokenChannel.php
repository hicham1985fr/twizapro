<?php
/**
 * TWIZA Solidarity — how a plan token travels from the quote to the order.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE POST FIELD IS THE CONTRACT. THE COOKIE IS A DEPRECATED FALLBACK.  │
 * │                                                                         │
 * │  P8 shipped the cookie as the transport, because quickorder 1.4.1 built │
 * │  its FormData field by field and a hidden input was never sent.         │
 * │                                                                         │
 * │  That worked, and it had a defect P8.5 reproduced rather than argued    │
 * │  about: the cookie holds ONE token. Open two product pages and the      │
 * │  second quote overwrites the first tab's token. Submit the first tab    │
 * │  and its perfectly honest order is refused as `quantity_mismatch` —     │
 * │  measured, not theorised (ADR-112).                                     │
 * │                                                                         │
 * │  quickorder 1.4.2 now dispatches `quickorder:beforeSubmit`, so TWIZA    │
 * │  puts the token in the POST body of the exact request that creates the  │
 * │  order. One submission, one token, one context — and a tab cannot be    │
 * │  spoken over by another tab.                                            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The cookie is kept ONLY so that a page rendered before this deploy, or a
 * caller that has not migrated, keeps working. It is never preferred, it is
 * counted, and a diagnostic reports every use.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\PrestaShop;

use Twiza\Solidarity\Domain\Cart\PlanToken;
use Twiza\Solidarity\Domain\Cart\TokenTransport;

final class PlanTokenChannel
{
    /** The POST field. The contract (ADR-112). */
    public const REQUEST_FIELD = 'ts_plan_token';

    /** Set by a TWIZA contract entry point to say a plan is required. */
    public const CONTRACT_FIELD = 'ts_contract_required';

    /** The deprecated fallback (ADR-113). */
    public const COOKIE_KEY = 'ts_plan_token';

    /** The channel the remembered quote was made for. */
    public const COOKIE_CHANNEL_KEY = 'ts_plan_channel';

    /**
     * Resolve the token for this request, and say where it came from.
     *
     * @return array{token:?string, transport:string, mismatch:bool, cookie_present:bool}
     */
    public static function resolve(?\Cookie $cookie = null): array
    {
        $posted = self::readPosted();
        $stored = self::readCookie($cookie);

        if ($posted !== null) {
            /* Both present and different is worth knowing about: it means a
               page issued a token, then another page issued another, and the
               submission carried the right one. The POST wins — always —
               but the disagreement is evidence that a stale cookie is
               lingering, so it is reported (ADR-112). */
            $mismatch = $stored !== null && !hash_equals(
                PlanToken::hash($stored),
                PlanToken::hash($posted)
            );

            return [
                'token' => $posted,
                'transport' => TokenTransport::POST,
                'mismatch' => $mismatch,
                'cookie_present' => $stored !== null,
            ];
        }

        if ($stored !== null) {
            return [
                'token' => $stored,
                'transport' => TokenTransport::LEGACY_COOKIE,
                'mismatch' => false,
                'cookie_present' => true,
            ];
        }

        return [
            'token' => null,
            'transport' => TokenTransport::NONE,
            'mismatch' => false,
            'cookie_present' => false,
        ];
    }

    /**
     * The token for this request, or null.
     *
     * Kept as a convenience over `resolve()`. Callers that record evidence
     * should use `resolve()` instead — a transport nobody recorded is a
     * migration nobody can measure.
     */
    public static function read(?\Cookie $cookie = null): ?string
    {
        return self::resolve($cookie)['token'];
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

    /**
     * Did this submission come from an entry point that REQUIRES a plan?
     *
     * Opt-in, and deliberately so. Legacy product pages carry no such marker
     * and keep working exactly as before; only a page that TWIZA itself
     * rendered under the contract sets it (ADR-114).
     */
    public static function contractRequired(): bool
    {
        if (!class_exists('\Tools')) {
            return false;
        }

        return (string) \Tools::getValue(self::CONTRACT_FIELD) === '1';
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
     * Remember a freshly issued token, for the deprecated fallback only.
     *
     * Still written, so a page rendered by an old cache — or a caller that
     * has not migrated — keeps working. It is never the preferred source,
     * and it is never the only one: the same token goes into the page for
     * the POST field, which is what actually binds the submission.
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
     * Called after a successful attachment, after a detected mismatch, and
     * whenever the cookie's token turns out to be spent. A token left behind
     * would be presented again by the customer's next order and refused as
     * already-consumed, filling the failure log with our own housekeeping.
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
