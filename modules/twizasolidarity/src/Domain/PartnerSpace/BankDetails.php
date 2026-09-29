<?php
/**
 * TWIZA Solidarity — the account TWIZA pays a partner into (ADR-301).
 *
 * A Moroccan RIB is 24 digits: bank (3), city (3), account (16), key (2).
 * This checks the SHAPE only. Whether the account is the partner's is what
 * the employee checks against the bank document before approving — a
 * checksum would say the number is well-formed, not that it is right, and
 * the review is the control that matters.
 *
 * Shown MASKED everywhere a partner reads it: the last four digits. The
 * employee approving a change sees it whole, because checking it is the job.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\PartnerSpace;

final class BankDetails
{
    public const RIB_LENGTH = 24;

    /** The three reviewed fields, and only an owner may propose them. */
    public const FIELDS = ['bank_holder', 'bank_name', 'bank_rib'];

    public const REFUSED_RIB = 'rib_not_24_digits';

    /** Spaces, dashes and dots a person types between groups are removed. */
    public static function normaliseRib(string $rib): string
    {
        return (string) preg_replace('/[\s.\-]+/', '', trim($rib));
    }

    public static function isRib(string $rib): bool
    {
        return preg_match('/^\d{' . self::RIB_LENGTH . '}$/', $rib) === 1;
    }

    /** « •••• 1234 », or '' when there is nothing. */
    public static function mask(?string $rib): string
    {
        $rib = (string) $rib;

        return $rib === '' ? '' : '•••• ' . substr($rib, -4);
    }

    public static function isBankField(string $field): bool
    {
        return in_array($field, self::FIELDS, true);
    }
}
