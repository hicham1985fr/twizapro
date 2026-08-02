<?php
/**
 * TWIZA Solidarity — what an inspector saw.
 *
 * A finding is an observation, not a decision. `visible_damage` does not
 * decide anything by itself; what it does is make "put these back on sale"
 * a contradiction rather than a judgement call (ADR-175).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reversal;

final class ReturnFindingCode
{
    public const OPENED_PACKAGE = 'opened_package';
    public const USED_ITEM = 'used_item';
    public const VISIBLE_DAMAGE = 'visible_damage';
    public const MISSING_PARTS = 'missing_parts';
    public const WRONG_PRODUCT = 'wrong_product';
    public const WRONG_COMBINATION = 'wrong_combination';
    public const EXPIRED = 'expired';
    public const CONTAMINATED = 'contaminated';
    public const RESELLABLE = 'resellable';
    public const OTHER = 'other';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::OPENED_PACKAGE, self::USED_ITEM, self::VISIBLE_DAMAGE,
            self::MISSING_PARTS, self::WRONG_PRODUCT, self::WRONG_COMBINATION,
            self::EXPIRED, self::CONTAMINATED, self::RESELLABLE, self::OTHER,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Findings that cannot coexist with putting goods back on sale.
     *
     * Not "should be reviewed". Cannot. A contaminated or expired item on a
     * shelf is a person getting ill, and no operational convenience is worth
     * leaving that to somebody's judgement at the end of a long day.
     *
     * @return string[]
     */
    public static function critical(): array
    {
        return [
            self::VISIBLE_DAMAGE, self::CONTAMINATED, self::EXPIRED,
            self::MISSING_PARTS, self::USED_ITEM,
        ];
    }

    public static function isCritical(?string $code): bool
    {
        return $code !== null && in_array($code, self::critical(), true);
    }

    /**
     * Findings saying these are not the goods that were sent.
     *
     * They block a restock for a different reason: what came back is not what
     * left, so putting it into the original batch would put somebody else's
     * product under this cooperative's name.
     *
     * @return string[]
     */
    public static function identityMismatch(): array
    {
        return [self::WRONG_PRODUCT, self::WRONG_COMBINATION];
    }

    public static function isIdentityMismatch(?string $code): bool
    {
        return $code !== null && in_array($code, self::identityMismatch(), true);
    }

    /**
     * May goods with these findings go back on sale?
     *
     * @param string[] $codes
     *
     * @return array{ok: bool, blocking: string[]}
     */
    public static function permitSellable(array $codes): array
    {
        $blocking = [];

        foreach ($codes as $code) {
            if (self::isCritical($code) || self::isIdentityMismatch($code)) {
                $blocking[] = (string) $code;
            }
        }

        sort($blocking);

        return ['ok' => $blocking === [], 'blocking' => $blocking];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::OPENED_PACKAGE => 'Package opened',
            self::USED_ITEM => 'Item used',
            self::VISIBLE_DAMAGE => 'Visible damage',
            self::MISSING_PARTS => 'Parts missing',
            self::WRONG_PRODUCT => 'Wrong product',
            self::WRONG_COMBINATION => 'Wrong combination',
            self::EXPIRED => 'Expired',
            self::CONTAMINATED => 'Contaminated',
            self::RESELLABLE => 'Resellable',
            self::OTHER => 'Other',
        ];
    }
}
