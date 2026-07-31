<?php
/**
 * TWIZA Solidarity — cooperative verification status.
 *
 * Records whether TWIZA has verified the cooperative's legal existence. In P2
 * this is an administrative flag set by a back-office user: there is no document
 * upload, no expiry job and no evidence workflow. Those belong with badges (P16),
 * which is also where the evidence model already lives in DOMAIN_MODEL.md.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Domain\Cooperative;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class VerificationStatus
{
    public const UNVERIFIED = 'unverified';
    public const PENDING = 'pending';
    public const VERIFIED = 'verified';
    public const REJECTED = 'rejected';
    public const EXPIRED = 'expired';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::UNVERIFIED,
            self::PENDING,
            self::VERIFIED,
            self::REJECTED,
            self::EXPIRED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::UNVERIFIED;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::UNVERIFIED => 'Unverified',
            self::PENDING => 'Verification pending',
            self::VERIFIED => 'Verified',
            self::REJECTED => 'Verification rejected',
            self::EXPIRED => 'Verification expired',
        ];
    }
}
