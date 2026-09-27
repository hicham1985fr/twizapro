<?php
/**
 * TWIZA Solidarity — the arithmetic of a commission, and nothing else.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  bcmath, SCALE 12 FOR THE PRODUCT, THEN DIVIDE TO 6 (design §7).       │
 * │                                                                        │
 * │  float : 1234.50 × 10 / 100 = 123.45000000000000284217                 │
 * │  bcmath:                      123.450000                               │
 * │                                                                        │
 * │  Multiplying at scale 6 first would cut digits before they are          │
 * │  divided, and the difference shows on fractional rates. bcdiv          │
 * │  TRUNCATES, and that is declared rather than hidden behind a round().  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Commission;

use Twiza\Solidarity\Domain\Settlement\SettlementPolicy;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class CommissionPolicy
{
    public const VERSION = 'COMMISSION_POLICY_V1';
    public const SCALE = 6;

    /** A percentage of a base: base × rate / 100. */
    public static function percentage(string $base, string $ratePercent): string
    {
        return bcdiv(bcmul(SettlementPolicy::normalise($base), SettlementPolicy::normalise($ratePercent), 12), '100', self::SCALE);
    }

    /** quantity × unit amount, at the settlement scale. */
    public static function basis(int $quantity, string $unitAmount): string
    {
        return bcmul((string) max(0, $quantity), SettlementPolicy::normalise($unitAmount), self::SCALE);
    }

    /**
     * How much of an earned commission a refund reverses: what the refund
     * asks for, capped at what is left of the earned row after earlier
     * reversals (design §6.2 — never beyond the amount). A positive amount,
     * or '0.000000' when nothing is left.
     *
     * @param string $reversedSoFar the (negative) sum already reversed
     */
    public static function reversal(string $wanted, string $earned, string $reversedSoFar): string
    {
        $left = bcadd(SettlementPolicy::normalise($earned), SettlementPolicy::normalise($reversedSoFar), self::SCALE);
        $take = bccomp(SettlementPolicy::normalise($wanted), $left, self::SCALE) > 0 ? $left : SettlementPolicy::normalise($wanted);

        return bccomp($take, '0', self::SCALE) > 0 ? $take : '0.000000';
    }

    /** The same amount, signed negative — how a reversal row is written. */
    public static function negate(string $amount): string
    {
        return bcsub('0', SettlementPolicy::normalise($amount), self::SCALE);
    }

    public static function isZero(string $amount): bool
    {
        return bccomp(SettlementPolicy::normalise($amount), '0', self::SCALE) === 0;
    }

    /**
     * Why a rate or a fixed amount is not acceptable — or ''.
     */
    public static function refuseTerms(string $rule, ?string $rate, ?string $fixed): string
    {
        if (CommissionRule::isPercentage($rule)) {
            if ($rate === null || $rate === '' || !is_numeric($rate)) {
                return 'A percentage rule needs a rate.';
            }

            if (bccomp(SettlementPolicy::normalise($rate), '0', self::SCALE) < 0
                || bccomp(SettlementPolicy::normalise($rate), '100', self::SCALE) > 0) {
                return 'A rate is between 0 and 100.';
            }

            if ($fixed !== null && $fixed !== '' && bccomp(SettlementPolicy::normalise($fixed), '0', self::SCALE) !== 0) {
                return 'A percentage rule has no fixed amount.';
            }

            return '';
        }

        if ($fixed === null || $fixed === '' || !is_numeric($fixed)
            || bccomp(SettlementPolicy::normalise($fixed), '0', self::SCALE) <= 0) {
            return 'A fixed bonus needs an amount above zero.';
        }

        return '';
    }

    /**
     * The fingerprint of the financial terms, taken at signature. Every
     * entitlement carries it, so a hand edit of a signed agreement shows.
     *
     * @param array<string, mixed> $agreement
     */
    public static function termsFingerprint(array $agreement): string
    {
        $terms = [];

        foreach (['id_ts_cooperative', 'partner_role', 'rule', 'rate_percent', 'fixed_amount', 'currency_iso',
                  'scope_type', 'scope_id_ts_sales_point', 'scope_sales_channel', 'valid_from'] as $field) {
            $value = $agreement[$field] ?? '';

            if (in_array($field, ['rate_percent', 'fixed_amount'], true) && $value !== null && $value !== '') {
                $value = SettlementPolicy::normalise($value);
            }

            $terms[$field] = (string) $value;
        }

        return hash('sha256', json_encode($terms));
    }
}
