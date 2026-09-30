<?php
/**
 * TWIZA Solidarity — a revendeur's selling link, and the orders it brings
 * (ADR-315).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE CODE PER REVENDEUR. A VISIT REMEMBERS IT; AN ORDER KEEPS IT.      │
 * │                                                                        │
 * │  The owner (2026-09-30): the revendeur is BOTH supplier and seller;    │
 * │  it is paid a percentage of what its link brings, recorded on its      │
 * │  statements; it sees the NUMBERS of those orders, never the customer;  │
 * │  no direct selling for now.                                            │
 * │                                                                        │
 * │  A visitor arriving with « ?tw=CODE » carries the code for WINDOW_DAYS │
 * │  in the shop's own cookie. When an order is validated, the code on it  │
 * │  — if still valid, and not the revendeur buying for itself — is kept  │
 * │  with the order. The LAST link followed wins: the customer came back   │
 * │  because of it.                                                        │
 * │                                                                        │
 * │  The commission is earned when the order is DELIVERED (the shop is     │
 * │  cash on delivery: that is when the money exists), on its products     │
 * │  after discounts — shipping excluded — and reversed if the order is    │
 * │  cancelled or refunded afterwards.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\SellerLink;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

final class SellerLinkRules
{
    /** The query parameter a link carries. Short: it is shared by hand. */
    public const PARAM = 'tw';

    /** The shop cookie field that remembers it. */
    public const COOKIE_FIELD = 'ts_seller';

    /** How long a followed link counts. */
    public const WINDOW_DAYS = 30;

    /** A code: « r- » and eight lowercase letters or digits. */
    public const PATTERN = '/^r-[a-z0-9]{8}$/';

    /** @return string[] */
    public static function kinds(): array
    {
        return [PartnerKind::RESELLER];
    }

    public static function sells(?string $kind): bool
    {
        return in_array($kind, self::kinds(), true);
    }

    public static function isCode(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }

    public static function newCode(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $code = 'r-';

        for ($i = 0; $i < 8; ++$i) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    /**
     * What the cookie holds: the code and when it was followed. A COLON:
     * PrestaShop's Cookie refuses « | » and « ¤ » (it throws), which the
     * first end-to-end run found — on the storefront the capture would have
     * failed in silence.
     */
    public static function remember(string $code, int $at): string
    {
        return $code . ':' . $at;
    }

    /**
     * The code a cookie still holds at `$now`, or '' when there is none, it
     * is malformed, or its window has passed.
     */
    public static function recall(string $stored, int $now): string
    {
        $parts = explode(':', $stored);

        if (count($parts) !== 2 || !self::isCode($parts[0]) || !ctype_digit($parts[1])) {
            return '';
        }

        $age = $now - (int) $parts[1];

        return $age >= 0 && $age <= self::WINDOW_DAYS * 86400 ? $parts[0] : '';
    }

    /** A product page link carrying the code. */
    public static function link(string $productUrl, string $code): string
    {
        return $productUrl . (strpos($productUrl, '?') === false ? '?' : '&') . self::PARAM . '=' . rawurlencode($code);
    }
}
