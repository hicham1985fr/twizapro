<?php
/**
 * TWIZA Badges — where a partner's request for a badge stands.
 *
 * A request ASKS; it publishes nothing (owner, 2026-10-11). It waits until an
 * employee who may verify approves it — which assigns the badge and, for a
 * claim, records the verification through the one door that already exists —
 * or refuses it with a reason the partner reads. The partner may withdraw it
 * while it waits. Nothing is ever deleted: a decided request is the record of
 * what was sent and who decided.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Badges\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgeRequestStatus
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REFUSED = 'refused';
    public const WITHDRAWN = 'withdrawn';

    /** @return string[] */
    public static function all(): array
    {
        return [self::PENDING, self::APPROVED, self::REFUSED, self::WITHDRAWN];
    }

    public static function isDecided(string $status): bool
    {
        return $status === self::APPROVED || $status === self::REFUSED;
    }

    /** @return array<string, string> English labels; the catalogues translate. */
    public static function labels(): array
    {
        return [
            self::PENDING => 'Waiting for TWIZA',
            self::APPROVED => 'Granted',
            self::REFUSED => 'Refused',
            self::WITHDRAWN => 'Withdrawn',
        ];
    }
}
