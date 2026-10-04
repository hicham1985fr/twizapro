<?php
/**
 * TWIZA Badges — where a verified claim stands against its end date (ADR-327 §2).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY CLAIM EXPIRES, AND SOMEBODY IS TOLD BEFORE IT DOES.              │
 * │                                                                         │
 * │  A certificate (ONSSA, organic) is valid until a date. When the date    │
 * │  passes, BadgePublication already stops showing the claim. What was     │
 * │  missing is the WARNING: an employee, and the partner in its space,     │
 * │  see the end coming WARNING_DAYS ahead, so the renewed certificate can  │
 * │  be recorded before the badge — and every effect it carries — lapses.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Pure: the caller passes the clock, as BadgePublication's callers do.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeExpiry
{
    /** How far ahead the end of a certificate is announced. */
    public const WARNING_DAYS = 30;

    /** No end date: a description, or a verification recorded before ADR-327. */
    public const NONE = 'none';

    /** Valid, and the end is further than WARNING_DAYS away. */
    public const VALID = 'valid';

    /** Valid, and the end is within WARNING_DAYS. */
    public const EXPIRING = 'expiring';

    /** The end date has passed. */
    public const EXPIRED = 'expired';

    /** @param string $now `Y-m-d H:i:s` */
    public static function state(?string $expiresAt, string $now): string
    {
        if (!self::isDate($expiresAt)) {
            return self::NONE;
        }

        if ((string) $expiresAt <= $now) {
            return self::EXPIRED;
        }

        return (string) $expiresAt <= self::warnFrom($now) ? self::EXPIRING : self::VALID;
    }

    /**
     * Whole days until the end — 0 on the last day, negative once it passed.
     * Null with no end date.
     */
    public static function daysLeft(?string $expiresAt, string $now): ?int
    {
        if (!self::isDate($expiresAt)) {
            return null;
        }

        $end = strtotime(substr((string) $expiresAt, 0, 10) . ' 00:00:00 UTC');
        $today = strtotime(substr($now, 0, 10) . ' 00:00:00 UTC');

        return (int) round(($end - $today) / 86400);
    }

    /** The moment from which a still-valid claim is announced as ending. */
    public static function warnFrom(string $now): string
    {
        return date('Y-m-d H:i:s', (int) strtotime($now) + self::WARNING_DAYS * 86400);
    }

    /** Needs attention: ending soon, or already ended. */
    public static function needsRenewal(string $state): bool
    {
        return $state === self::EXPIRING || $state === self::EXPIRED;
    }

    private static function isDate(?string $value): bool
    {
        return $value !== null && $value !== '' && strpos($value, '0000-00-00') !== 0;
    }
}
