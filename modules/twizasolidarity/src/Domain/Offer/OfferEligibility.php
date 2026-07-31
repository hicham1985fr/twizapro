<?php
/**
 * TWIZA Solidarity — whether an offer's *data* permits it to be used.
 *
 * Deliberately separate from OfferStatus. Status records a human decision;
 * eligibility records what the data allows. The two disagree often and
 * usefully: an approved offer whose product was deleted in PrestaShop is
 * `approved` and `ineligible`, and collapsing that into one field would lose
 * the reason.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

final class OfferEligibility
{
    /** Never assessed. */
    public const UNCHECKED = 'unchecked';

    /** Assessed and usable. */
    public const ELIGIBLE = 'eligible';

    /** Assessed and not usable — see the offer's own validation errors. */
    public const INELIGIBLE = 'ineligible';

    /** Was eligible; a time-bound condition (a certificate, a season) lapsed. */
    public const EXPIRED = 'expired';

    /** Administratively barred, regardless of the data. */
    public const BLOCKED = 'blocked';

    /** @return string[] */
    public static function all(): array
    {
        return [self::UNCHECKED, self::ELIGIBLE, self::INELIGIBLE, self::EXPIRED, self::BLOCKED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::UNCHECKED;
    }

    /** Only an explicitly eligible offer may carry active = 1. */
    public static function permitsActivation(?string $value): bool
    {
        return $value === self::ELIGIBLE;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::UNCHECKED => 'Not checked',
            self::ELIGIBLE => 'Eligible',
            self::INELIGIBLE => 'Ineligible',
            self::EXPIRED => 'Expired',
            self::BLOCKED => 'Blocked',
        ];
    }
}
