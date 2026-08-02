<?php
/**
 * TWIZA Solidarity — the life of a return authorization.
 *
 * An authorization is PERMISSION and nothing else. It creates no stock and no
 * credit, and when it expires it takes the permission away without touching
 * the ledger — because nothing had entered the ledger to take away (ADR-174).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reversal;

final class AuthorizationStatus
{
    public const DRAFT = 'draft';
    public const AUTHORIZED = 'authorized';
    public const PARTIALLY_RECEIVED = 'partially_received';
    public const RECEIVED = 'received';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';
    public const CLOSED = 'closed';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::AUTHORIZED, self::PARTIALLY_RECEIVED,
            self::RECEIVED, self::EXPIRED, self::CANCELLED, self::CLOSED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return array<string, string[]> */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::AUTHORIZED, self::CANCELLED],
            self::AUTHORIZED => [self::PARTIALLY_RECEIVED, self::RECEIVED, self::EXPIRED, self::CANCELLED],
            /* Still open: a partial return may be completed later. */
            self::PARTIALLY_RECEIVED => [self::RECEIVED, self::EXPIRED, self::CLOSED],
            self::RECEIVED => [self::CLOSED],
            self::EXPIRED => [self::CLOSED],
            self::CANCELLED => [self::CLOSED],
            self::CLOSED => [],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /** May goods still be received against this authorization? */
    public static function acceptsReceipt(?string $value): bool
    {
        return $value === self::AUTHORIZED || $value === self::PARTIALLY_RECEIVED;
    }

    /**
     * Derive the status from what has actually been received.
     *
     * Derived, not typed — a status somebody could set by hand would let an
     * authorization read "received" with nothing received against it.
     */
    public static function derive(int $authorized, int $received): string
    {
        if ($received <= 0) {
            return self::AUTHORIZED;
        }

        return $received >= $authorized ? self::RECEIVED : self::PARTIALLY_RECEIVED;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::AUTHORIZED => 'Authorized',
            self::PARTIALLY_RECEIVED => 'Partially received',
            self::RECEIVED => 'Received',
            self::EXPIRED => 'Expired',
            self::CANCELLED => 'Cancelled',
            self::CLOSED => 'Closed',
        ];
    }
}
