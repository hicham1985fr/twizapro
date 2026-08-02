<?php
/**
 * TWIZA Solidarity — the life of a financial reversal.
 *
 * A reversal is APPEND-ONLY: there is no path back from `approved`, and no
 * update that changes an amount. A wrong reversal is answered by another
 * record, the same way a wrong adjustment is (ADR-178).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reversal;

final class ReversalStatus
{
    public const DRAFT = 'draft';
    public const PENDING_APPROVAL = 'pending_approval';
    public const APPROVED = 'approved';
    public const SETTLED = 'settled';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::DRAFT, self::PENDING_APPROVAL, self::APPROVED,
            self::SETTLED, self::REJECTED, self::CANCELLED,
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
            self::DRAFT => [self::PENDING_APPROVAL, self::CANCELLED],
            self::PENDING_APPROVAL => [self::APPROVED, self::REJECTED, self::CANCELLED],
            /* Approved credits are directed to a financial treatment; they are
               never un-approved. */
            self::APPROVED => [self::SETTLED],
            self::SETTLED => [],
            self::REJECTED => [],
            self::CANCELLED => [],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    public static function isApproved(?string $value): bool
    {
        return $value === self::APPROVED || $value === self::SETTLED;
    }

    /**
     * Does this reversal count against the reversible quantity of a line?
     *
     * A rejected or cancelled reversal does not: the units it named are
     * available to be credited by a correct record.
     */
    public static function countsAgainstLine(?string $value): bool
    {
        return in_array($value, [self::DRAFT, self::PENDING_APPROVAL,
            self::APPROVED, self::SETTLED], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::PENDING_APPROVAL => 'Pending approval',
            self::APPROVED => 'Approved',
            self::SETTLED => 'Settled',
            self::REJECTED => 'Rejected',
            self::CANCELLED => 'Cancelled',
        ];
    }
}
