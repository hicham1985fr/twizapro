<?php
/**
 * TWIZA Solidarity — sales point lifecycle status.
 *
 * Archive-first, like cooperatives (ADR-036). A sales point will hold stock
 * batches from P5 and fulfilment records from P10; deleting one would orphan
 * that chain, so the normal removal operation is `archived`.
 *
 * `temporarily_closed` is deliberately distinct from `suspended`:
 *   - temporarily_closed → a business decision (renovation, seasonal break).
 *     The place still exists and will reopen.
 *   - suspended          → an administrative sanction or an unresolved problem.
 * Both stop the point being `active`, but they mean different things to an
 * operator, and collapsing them would lose that.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\SalesPoint;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SalesPointStatus
{
    public const DRAFT = 'draft';
    public const ACTIVE = 'active';
    public const TEMPORARILY_CLOSED = 'temporarily_closed';
    public const SUSPENDED = 'suspended';
    public const ARCHIVED = 'archived';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT,
            self::ACTIVE,
            self::TEMPORARILY_CLOSED,
            self::SUSPENDED,
            self::ARCHIVED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::DRAFT;
    }

    /**
     * The invariant: **only status `active` may carry `active = 1`.**
     */
    public static function canBeActive(?string $status): bool
    {
        return $status === self::ACTIVE;
    }

    public static function isArchived(?string $status): bool
    {
        return $status === self::ARCHIVED;
    }

    /**
     * Allowed transitions. Anything absent is refused.
     *
     * `archived → draft` is reversible for the same reason it is on cooperatives:
     * an archive is a filing decision, and mis-archiving a real place must be
     * correctable without editing the database by hand.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::ACTIVE, self::ARCHIVED],
            self::ACTIVE => [self::TEMPORARILY_CLOSED, self::SUSPENDED, self::ARCHIVED],
            self::TEMPORARILY_CLOSED => [self::ACTIVE, self::SUSPENDED, self::ARCHIVED],
            self::SUSPENDED => [self::ACTIVE, self::TEMPORARILY_CLOSED, self::ARCHIVED],
            self::ARCHIVED => [self::DRAFT],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        if ($from === $to) {
            return true;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::ACTIVE => 'Active',
            self::TEMPORARILY_CLOSED => 'Temporarily closed',
            self::SUSPENDED => 'Suspended',
            self::ARCHIVED => 'Archived',
        ];
    }
}
