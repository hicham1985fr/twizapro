<?php
/**
 * TWIZA Solidarity — how a partner is paid a commission, as a closed list.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THREE RULES, NOT SEVEN ROLES (design §3).                             │
 * │                                                                        │
 * │    fixed_once                   Référenceur — once, when a partner it  │
 * │                                 brought is activated                   │
 * │    pct_of_purchase_received     Agrégateur — on the purchase value of  │
 * │                                 what TWIZA ACCEPTED at reception       │
 * │    pct_of_net_sales_collected   Vendeur exposant · Exploitant — on the │
 * │                                 money a counter actually took, minus    │
 * │                                 what it refunded                       │
 * │                                                                        │
 * │  The producer's own pay is not here: it is the purchase price, frozen  │
 * │  on the batch and settled on sale_out (ADR-020, ADR-155), unchanged.   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Commission;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CommissionRule
{
    public const FIXED_ONCE = 'fixed_once';
    public const PCT_OF_PURCHASE_RECEIVED = 'pct_of_purchase_received';
    public const PCT_OF_NET_SALES_COLLECTED = 'pct_of_net_sales_collected';

    /** @return string[] */
    public static function all(): array
    {
        return [self::FIXED_ONCE, self::PCT_OF_PURCHASE_RECEIVED, self::PCT_OF_NET_SALES_COLLECTED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** A rate, or a fixed amount — never both, never neither. */
    public static function isPercentage(string $rule): bool
    {
        return $rule !== self::FIXED_ONCE;
    }

    /**
     * Which partner kinds may hold an agreement under this rule — the role
     * Profils Twiza.xlsx pays this way. The file also allows a référenceur a
     * temporary SALES commission « s'il participe réellement au suivi des
     * ventes »: that is a second agreement under the sales rule, on a point,
     * and it is why a référenceur is admitted there too.
     *
     * @return string[]
     */
    public static function kindsFor(string $rule): array
    {
        switch ($rule) {
            case self::FIXED_ONCE:
                return [PartnerKind::REFERRER];
            case self::PCT_OF_PURCHASE_RECEIVED:
                return [PartnerKind::AGGREGATOR];
            case self::PCT_OF_NET_SALES_COLLECTED:
                return [PartnerKind::EXHIBITOR, PartnerKind::OPERATOR, PartnerKind::REFERRER];
            default:
                return [];
        }
    }

    /** @return array<string, string> English labels; the catalogues translate. */
    public static function labels(): array
    {
        return [
            self::FIXED_ONCE => 'Fixed bonus, once per activated partner',
            self::PCT_OF_PURCHASE_RECEIVED => 'Percentage of the purchase value accepted at reception',
            self::PCT_OF_NET_SALES_COLLECTED => 'Percentage of net sales collected at the counter',
        ];
    }
}
