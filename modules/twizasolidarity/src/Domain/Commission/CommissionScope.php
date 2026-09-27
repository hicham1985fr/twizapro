<?php
/**
 * TWIZA Solidarity — what an agreement covers.
 *
 *   global               everything the rule can see (référenceur, agrégateur)
 *   sales_point          every sale collected at one point
 *   sales_point_channel  one point, one channel — « une commission différente
 *                        pour les ventes physiques et les commandes digitales
 *                        assistées » (Exploitant, Profils Twiza.xlsx)
 *
 * Owner decision 3 (2026-09-27): sales commissions accrue on COUNTER sales
 * only. A digital-assisted agreement may be signed; it accrues nothing until a
 * collection event exists for that channel, which is more honest than a zero
 * that looks like a calculation (design §8.1).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Commission;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CommissionScope
{
    public const GLOBAL_SCOPE = 'global';
    public const SALES_POINT = 'sales_point';
    public const SALES_POINT_CHANNEL = 'sales_point_channel';

    /** The one channel whose collection is recorded today: the till. */
    public const COLLECTED_CHANNEL = 'pos_counter';

    /** @return string[] */
    public static function all(): array
    {
        return [self::GLOBAL_SCOPE, self::SALES_POINT, self::SALES_POINT_CHANNEL];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** @return string[] the scopes a rule may use */
    public static function forRule(string $rule): array
    {
        return $rule === CommissionRule::PCT_OF_NET_SALES_COLLECTED
            ? [self::SALES_POINT, self::SALES_POINT_CHANNEL]
            : [self::GLOBAL_SCOPE];
    }

    /**
     * The key that makes « two signed agreements for the same partner, rule
     * and scope » impossible in the DATABASE, not in an `if` that a second
     * request can race past (design §6.1).
     */
    public static function activeKey(int $idPartner, string $rule, string $scope, int $idSalesPoint, string $channel): string
    {
        return substr(implode(':', [$idPartner, $rule, $scope, $idSalesPoint, $channel]), 0, 64);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::GLOBAL_SCOPE => 'Everything the rule applies to',
            self::SALES_POINT => 'One sales point',
            self::SALES_POINT_CHANNEL => 'One sales point, one channel',
        ];
    }
}
