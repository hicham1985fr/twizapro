<?php
/**
 * TWIZA Solidarity — what a difference between the two numbers MEANS.
 *
 * A raw delta is not a finding. "TWIZA says 4, the shop says 9" is only
 * alarming if TWIZA is supposed to know about that product at all — and for
 * most of this catalogue it is not, because TWIZA holds no batch for it. A
 * report that treated every untracked product as a discrepancy would be five
 * hundred lines of noise, and the one real gap would be lost in it (ADR-187).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Coexistence;

final class ParityClassification
{
    /** TWIZA holds no batch for this product. The shop's figure is its own. */
    public const NOT_TRACKED = 'not_tracked_by_twiza';

    /** Both agree. */
    public const AGREED = 'agreed';

    /** TWIZA has sellable units the shop is not publishing. */
    public const TWIZA_HIGHER = 'twiza_has_more_sellable';

    /** The shop is publishing units TWIZA cannot account for. */
    public const PRESTASHOP_HIGHER = 'prestashop_publishes_more';

    /** TWIZA tracks it and holds nothing sellable, while the shop sells it. */
    public const TWIZA_EMPTY_SHOP_SELLS = 'twiza_empty_while_shop_sells';

    /** TWIZA has sellable units and the shop shows none. */
    public const TWIZA_HAS_SHOP_ZERO = 'twiza_has_stock_shop_shows_none';

    /** The ledger nets below zero, which is a defect in its own right. */
    public const LEDGER_NEGATIVE = 'twiza_ledger_negative';

    /** The row is driven by PrestaShop's own Advanced Stock Management. */
    public const ASM_MANAGED = 'managed_by_advanced_stock_management';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::NOT_TRACKED, self::AGREED, self::TWIZA_HIGHER, self::PRESTASHOP_HIGHER,
            self::TWIZA_EMPTY_SHOP_SELLS, self::TWIZA_HAS_SHOP_ZERO,
            self::LEDGER_NEGATIVE, self::ASM_MANAGED,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Classifications that are a DIVERGENCE somebody should look at.
     *
     * `not_tracked_by_twiza` is not one: it is the normal state of a product
     * TWIZA has never received. `agreed` is not one either. Counting them
     * would make the headline number meaningless.
     *
     * @return string[]
     */
    public static function divergent(): array
    {
        return [
            self::TWIZA_HIGHER, self::PRESTASHOP_HIGHER, self::TWIZA_EMPTY_SHOP_SELLS,
            self::TWIZA_HAS_SHOP_ZERO, self::LEDGER_NEGATIVE,
        ];
    }

    public static function isDivergent(?string $value): bool
    {
        return $value !== null && in_array($value, self::divergent(), true);
    }

    /**
     * Which side a customer would be misled by, if the difference is real.
     *
     * `oversell` — the shop promises more than TWIZA can hand over. Somebody
     * buys something that is not there.
     *
     * `undersell` — TWIZA holds sellable units the shop is not offering.
     * Nobody is harmed, but the cooperative's goods are sitting unseen.
     */
    public static function riskOf(?string $value): string
    {
        switch ($value) {
            case self::PRESTASHOP_HIGHER:
            case self::TWIZA_EMPTY_SHOP_SELLS:
                return 'oversell';

            case self::TWIZA_HIGHER:
            case self::TWIZA_HAS_SHOP_ZERO:
                return 'undersell';

            case self::LEDGER_NEGATIVE:
                return 'ledger_defect';

            default:
                return 'none';
        }
    }

    /**
     * Classify one product's two figures.
     *
     * `$tracked` says whether TWIZA holds any batch at all for it — the
     * distinction that keeps this report readable.
     */
    public static function classify(
        bool $tracked, int $twizaSellable, int $shopQuantity, bool $dependsOnStock = false
    ): string {
        if ($dependsOnStock) {
            /* PrestaShop's own multi-warehouse module owns this row. Reporting
               a difference against it would be reporting on a third system. */
            return self::ASM_MANAGED;
        }

        if (!$tracked) {
            return self::NOT_TRACKED;
        }

        if ($twizaSellable < 0) {
            return self::LEDGER_NEGATIVE;
        }

        if ($twizaSellable === $shopQuantity) {
            return self::AGREED;
        }

        if ($twizaSellable === 0) {
            return $shopQuantity > 0 ? self::TWIZA_EMPTY_SHOP_SELLS : self::AGREED;
        }

        if ($shopQuantity <= 0) {
            return self::TWIZA_HAS_SHOP_ZERO;
        }

        return $twizaSellable > $shopQuantity ? self::TWIZA_HIGHER : self::PRESTASHOP_HIGHER;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::NOT_TRACKED => 'Not tracked by TWIZA',
            self::AGREED => 'Agreed',
            self::TWIZA_HIGHER => 'TWIZA has more sellable',
            self::PRESTASHOP_HIGHER => 'The shop publishes more',
            self::TWIZA_EMPTY_SHOP_SELLS => 'TWIZA empty, the shop still sells it',
            self::TWIZA_HAS_SHOP_ZERO => 'TWIZA has stock, the shop shows none',
            self::LEDGER_NEGATIVE => 'The TWIZA ledger is negative',
            self::ASM_MANAGED => 'Managed by Advanced Stock Management',
        ];
    }
}
