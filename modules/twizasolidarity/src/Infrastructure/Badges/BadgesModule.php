<?php
/**
 * TWIZA Solidarity — is twizabadges here to ask? (ADR-327)
 *
 * Badges are another module's. Every place here that reads them — a
 * partner's page, its space, the demo seeder, the diagnostics — asks this
 * first, and shows no badge rather than breaking when that module is off.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Badges;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class BadgesModule
{
    public const NAME = 'twizabadges';

    public static function available(): bool
    {
        try {
            return \Module::isEnabled(self::NAME)
                && class_exists('\\Twiza\\Badges\\Application\\BadgeDisplayService');
        } catch (\Throwable $e) {
            return false;
        }
    }
    /**
     * ADR-327 §4 — why this partner may not supply this product, or ''.
     * Without twizabadges no product is gated, so nothing is refused.
     */
    public static function supplierRefusal(int $idProduct, int $idPartner): string
    {
        if (!self::available() || !class_exists('\\Twiza\\Badges\\Application\\SupplierGate')) {
            return '';
        }

        try {
            return (new \Twiza\Badges\Application\SupplierGate())->refusal($idProduct, $idPartner);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * ADR-327 §4 — for each partner, may it supply this product?
     *
     * @param int[] $partnerIds
     *
     * @return array<int, bool>
     */
    public static function admitted(int $idProduct, array $partnerIds): array
    {
        $all = [];

        foreach ($partnerIds as $id) {
            $all[(int) $id] = true;
        }

        if (!self::available() || !class_exists('\\Twiza\\Badges\\Application\\SupplierGate')) {
            return $all;
        }

        try {
            return (new \Twiza\Badges\Application\SupplierGate())->admitted($idProduct, array_keys($all)) + $all;
        } catch (\Throwable $e) {
            return $all;
        }
    }
    /**
     * ADR-327 §4 — for each partner, does it hold, valid, a badge that
     * prefers it for this product? False for all without twizabadges.
     *
     * @param int[] $partnerIds
     *
     * @return array<int, bool>
     */
    public static function preferred(int $idProduct, array $partnerIds): array
    {
        $none = [];

        foreach ($partnerIds as $id) {
            $none[(int) $id] = false;
        }

        if (!self::available() || !class_exists('\\Twiza\\Badges\\Application\\AllocationPreference')) {
            return $none;
        }

        try {
            return (new \Twiza\Badges\Application\AllocationPreference())->preferred($idProduct, array_keys($none)) + $none;
        } catch (\Throwable $e) {
            return $none;
        }
    }
}
