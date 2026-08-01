<?php
/**
 * TWIZA Solidarity — how a plan token reached the order.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE POST FIELD IS AUTHORITATIVE. THE COOKIE IS DEPRECATED.            │
 * │                                                                         │
 * │  A token in the POST body was chosen for THIS submission. A token in    │
 * │  the cookie merely describes the most recent quote in this browser —    │
 * │  and P8.5 proved what that costs: two tabs, and the second quote        │
 * │  silently destroys the first tab's token, so the first tab's honest     │
 * │  order is refused as a quantity mismatch (ADR-112).                     │
 * │                                                                         │
 * │  Recording WHICH transport was used is what makes the migration off     │
 * │  the cookie measurable rather than hoped for.                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Cart;

final class TokenTransport
{
    /** The POST field. Chosen for this exact submission. The only good one. */
    public const POST = 'post';

    /** The PrestaShop cookie. Kept working, on its way out (ADR-113). */
    public const LEGACY_COOKIE = 'legacy_cookie';

    /** No token was presented at all — ordinary traffic, not a failure. */
    public const NONE = 'none';

    /** @return string[] */
    public static function all(): array
    {
        return [self::POST, self::LEGACY_COOKIE, self::NONE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Is this transport on its way out?
     *
     * Asked by the diagnostics rather than by the attachment path: a
     * deprecated transport still works, and refusing it would break every
     * page that has not been migrated yet. What it does NOT get is silence.
     */
    public static function isDeprecated(?string $value): bool
    {
        return $value === self::LEGACY_COOKIE;
    }

    public static function isAuthoritative(?string $value): bool
    {
        return $value === self::POST;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::POST => 'POST field (authoritative)',
            self::LEGACY_COOKIE => 'Cookie (deprecated fallback)',
            self::NONE => 'No token presented',
        ];
    }
}
