<?php
/**
 * TWIZA Solidarity — the administrative lifecycle of an offer.
 *
 * Separate from eligibility (see OfferEligibility): status is what a human
 * decided, eligibility is what the data permits. An offer can be `approved`
 * and still `ineligible` because its product was deleted, and both facts need
 * to be visible at once.
 *
 * There is no delete. An offer is archived (ADR-036 applies the same reasoning
 * as sales points): from P5 an offer will be referenced by stock batches, and
 * a deleted offer orphans them.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

final class OfferStatus
{
    public const DRAFT = 'draft';
    public const PENDING_REVIEW = 'pending_review';
    public const APPROVED = 'approved';
    public const SUSPENDED = 'suspended';
    public const ARCHIVED = 'archived';

    /** @return string[] */
    public static function all(): array
    {
        return [self::DRAFT, self::PENDING_REVIEW, self::APPROVED, self::SUSPENDED, self::ARCHIVED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::DRAFT;
    }

    /** Only an approved offer may carry active = 1. */
    public static function canBeActive(?string $status): bool
    {
        return $status === self::APPROVED;
    }

    public static function isArchived(?string $status): bool
    {
        return $status === self::ARCHIVED;
    }

    /**
     * Permitted moves. Archiving is reachable from anywhere; coming back means
     * returning to draft and being re-approved, never jumping straight to
     * approved.
     *
     * @return array<string, string[]>
     */
    public static function transitions(): array
    {
        return [
            self::DRAFT => [self::PENDING_REVIEW, self::ARCHIVED],
            self::PENDING_REVIEW => [self::DRAFT, self::APPROVED, self::ARCHIVED],
            self::APPROVED => [self::SUSPENDED, self::ARCHIVED],
            self::SUSPENDED => [self::APPROVED, self::ARCHIVED],
            self::ARCHIVED => [self::DRAFT],
        ];
    }

    public static function canTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::PENDING_REVIEW => 'Pending review',
            self::APPROVED => 'Approved',
            self::SUSPENDED => 'Suspended',
            self::ARCHIVED => 'Archived',
        ];
    }
}
