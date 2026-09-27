<?php
/**
 * TWIZA Solidarity — the life of a commission agreement.
 *
 *   draft ──sign──► signed ──supersede──► superseded
 *                      └────terminate──► terminated
 *
 * Only a DRAFT's financial terms can be written. Once signed, the terms are
 * fingerprinted (terms_fingerprint) and every entitlement carries that fingerprint,
 * so a hand edit in the database cannot rewrite what was agreed.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Commission;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class AgreementStatus
{
    public const DRAFT = 'draft';
    public const SIGNED = 'signed';
    public const SUPERSEDED = 'superseded';
    public const TERMINATED = 'terminated';

    /** @return string[] */
    public static function all(): array
    {
        return [self::DRAFT, self::SIGNED, self::SUPERSEDED, self::TERMINATED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array([$from, $to], [
            [self::DRAFT, self::SIGNED],
            [self::SIGNED, self::SUPERSEDED],
            [self::SIGNED, self::TERMINATED],
        ], true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::DRAFT => 'Draft',
            self::SIGNED => 'Signed',
            self::SUPERSEDED => 'Superseded',
            self::TERMINATED => 'Terminated',
        ];
    }
}
