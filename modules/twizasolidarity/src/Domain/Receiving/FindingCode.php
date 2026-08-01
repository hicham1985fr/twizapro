<?php
/**
 * TWIZA Solidarity — what an inspector may report, and how badly.
 *
 * A closed list. Free text is available in the description, but the CODE is
 * fixed, because a finding that cannot be counted cannot be acted on: "how
 * often does this cooperative send damaged packaging" is a question a
 * free-text field can never answer.
 *
 * `other` exists so nothing has to be forced into the wrong code — and it
 * requires a description, so it cannot become the default.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Receiving;

final class FindingCode
{
    public const PACKAGING_DAMAGED = 'packaging_damaged';
    public const QUANTITY_MISMATCH = 'quantity_mismatch';
    public const WRONG_PRODUCT = 'wrong_product';
    public const WRONG_COMBINATION = 'wrong_combination';
    public const VISIBLE_DAMAGE = 'visible_damage';
    public const MISSING_LABEL = 'missing_label';
    public const EXPIRED = 'expired';
    public const NEAR_EXPIRY = 'near_expiry';
    public const DOCUMENT_MISSING = 'document_missing';
    public const OTHER = 'other';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::PACKAGING_DAMAGED, self::QUANTITY_MISMATCH, self::WRONG_PRODUCT,
            self::WRONG_COMBINATION, self::VISIBLE_DAMAGE, self::MISSING_LABEL,
            self::EXPIRED, self::NEAR_EXPIRY, self::DOCUMENT_MISSING, self::OTHER,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** `other` says nothing on its own, so it must say something. */
    public static function requiresDescription(?string $code): bool
    {
        return $code === self::OTHER;
    }

    /**
     * Codes that describe a quantity of goods rather than the consignment.
     *
     * For these, "how many" is part of the finding; for a missing document it
     * is meaningless.
     */
    public static function quantityBearing(): array
    {
        return [
            self::PACKAGING_DAMAGED, self::QUANTITY_MISMATCH, self::WRONG_PRODUCT,
            self::WRONG_COMBINATION, self::VISIBLE_DAMAGE, self::MISSING_LABEL,
            self::EXPIRED, self::NEAR_EXPIRY,
        ];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::PACKAGING_DAMAGED => 'Packaging damaged',
            self::QUANTITY_MISMATCH => 'Quantity mismatch',
            self::WRONG_PRODUCT => 'Wrong product',
            self::WRONG_COMBINATION => 'Wrong combination',
            self::VISIBLE_DAMAGE => 'Visible damage',
            self::MISSING_LABEL => 'Missing label',
            self::EXPIRED => 'Expired',
            self::NEAR_EXPIRY => 'Near expiry',
            self::DOCUMENT_MISSING => 'Document missing',
            self::OTHER => 'Other',
        ];
    }
}
