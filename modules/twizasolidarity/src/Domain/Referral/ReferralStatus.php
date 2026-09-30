<?php
/**
 * TWIZA Solidarity — where a producer's file sent by a référenceur stands
 * (ADR-305).
 *
 *     submitted ──► under_review ──► accepted
 *         │               ├────────► rejected
 *         │               └────────► duplicate
 *         └──► withdrawn  (by the référenceur, before TWIZA opens it)
 *
 * TWIZA may also decide straight from `submitted`. Accepted, rejected,
 * duplicate and withdrawn are final: a file said « no » to is not reopened,
 * a new one is sent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Referral;

final class ReferralStatus
{
    public const SUBMITTED = 'submitted';
    public const UNDER_REVIEW = 'under_review';
    public const ACCEPTED = 'accepted';
    public const REJECTED = 'rejected';
    public const DUPLICATE = 'duplicate';
    public const WITHDRAWN = 'withdrawn';

    /** @return string[] */
    public static function all(): array
    {
        return [self::SUBMITTED, self::UNDER_REVIEW, self::ACCEPTED, self::REJECTED, self::DUPLICATE, self::WITHDRAWN];
    }

    /** @return string[] still waiting for TWIZA */
    public static function open(): array
    {
        return [self::SUBMITTED, self::UNDER_REVIEW];
    }

    public static function isOpen(string $status): bool
    {
        return in_array($status, self::open(), true);
    }

    /** Only before TWIZA has opened it: a file being studied is not pulled from under the reader. */
    public static function mayWithdraw(string $status): bool
    {
        return $status === self::SUBMITTED;
    }

    /** @return string[] what TWIZA may decide from `$from` */
    public static function decisionsFrom(string $from): array
    {
        if ($from === self::SUBMITTED) {
            return [self::UNDER_REVIEW, self::ACCEPTED, self::REJECTED, self::DUPLICATE];
        }

        if ($from === self::UNDER_REVIEW) {
            return [self::ACCEPTED, self::REJECTED, self::DUPLICATE];
        }

        return [];
    }

    /** @return array<string, string> catalogue sources, for both sides */
    public static function labels(): array
    {
        return [
            self::SUBMITTED => 'Sent to TWIZA',
            self::UNDER_REVIEW => 'Being studied by TWIZA',
            self::ACCEPTED => 'Accepted',
            self::REJECTED => 'Declined by TWIZA',
            self::DUPLICATE => 'Already known to TWIZA',
            self::WITHDRAWN => 'Withdrawn',
        ];
    }
}
