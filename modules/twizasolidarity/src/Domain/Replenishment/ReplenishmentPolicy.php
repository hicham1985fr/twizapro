<?php
/**
 * TWIZA Solidarity — when to re-order, and how much.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS POLICY DOES NOT DECIDE WHAT IS SELLABLE.                          │
 * │                                                                         │
 * │  Sellability is P7A's, free-to-reserve is P9's, and outstanding inbound │
 * │  is P6's. This policy takes those three numbers and answers one         │
 * │  question: how many should be ordered. Re-implementing any of them here │
 * │  would create a second opinion about stock, and the two would disagree  │
 * │  on the day it mattered (ADR-142).                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * NO FORECASTING. Nothing here extrapolates a trend, models a season, or
 * predicts demand. V1 compares what is there against a threshold a person
 * set. A forecast invented in a planning phase would quietly become the
 * buying policy for a marketplace of cooperatives.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Replenishment;

final class ReplenishmentPolicy
{
    /** Stamped on every need, so two policy generations can never be compared by accident. */
    public const VERSION = 'REPLENISHMENT_POLICY_V1';

    /**
     * How long an expected shipment may sit before it stops counting as supply.
     *
     * Thirty days, and it is a POLICY CONSTANT rather than a guess buried in a
     * query. A shipment promised two months ago that never arrived is not
     * supply; counting it forever is how a shop convinces itself goods are
     * coming that nobody is sending (ADR-143).
     */
    /* DELEGATED, not duplicated. P11 held its own copy of 30 and the
       repository compared against `updated_at` separately — two constants and
       two comparisons for one threshold, which is how the screen and the
       calculation came to disagree. One source now (ADR-153). */
    public const STALE_INBOUND_DAYS = ExpectedInboundAgePolicy::STALE_DAYS;
    public const STALE_INBOUND_VERSION = ExpectedInboundAgePolicy::VERSION;

    /* ── policy status ── */
    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_RETIRED = 'retired';

    /** @return string[] */
    public static function statuses(): array
    {
        return [self::STATUS_DRAFT, self::STATUS_ACTIVE, self::STATUS_SUSPENDED, self::STATUS_RETIRED];
    }

    public static function isValidStatus(?string $value): bool
    {
        return $value !== null && in_array($value, self::statuses(), true);
    }

    /**
     * Is this set of thresholds coherent?
     *
     * `target > reorder_point` is the one that matters. If they were equal,
     * crossing the reorder point would suggest ordering zero — a policy that
     * fires and then asks for nothing, which reads as "no need" and is the
     * hardest kind of bug to notice.
     *
     * @param array<string, mixed> $data
     *
     * @return string[] the problems, empty when it is sound
     */
    public static function validate(array $data): array
    {
        $errors = [];

        $reorder = (int) ($data['reorder_point'] ?? 0);
        $target = (int) ($data['target_stock_level'] ?? 0);
        $min = (int) ($data['minimum_order_quantity'] ?? 0);
        $max = $data['maximum_order_quantity'] ?? null;

        if ($reorder < 0) {
            $errors[] = 'The reorder point cannot be negative.';
        }

        if ($target <= $reorder) {
            $errors[] = 'The target stock level must be above the reorder point.';
        }

        if ($min < 1) {
            $errors[] = 'The minimum order quantity must be at least one.';
        }

        if ($max !== null && $max !== '' && (int) $max < $min) {
            $errors[] = 'The maximum order quantity cannot be below the minimum.';
        }

        if ((int) ($data['id_product'] ?? 0) <= 0) {
            $errors[] = 'A policy must name a product.';
        }

        if ((int) ($data['id_ts_sales_point'] ?? 0) <= 0) {
            $errors[] = 'A policy must name a sales point.';
        }

        if (isset($data['review_period_days']) && $data['review_period_days'] !== null
            && $data['review_period_days'] !== '' && (int) $data['review_period_days'] < 1) {
            $errors[] = 'A review period, when set, must be at least one day.';
        }

        return $errors;
    }

    /**
     * The suggestion. Integer, non-negative, and bounded by the policy.
     *
     * ABOVE the reorder point means no need at all — not "a small need".
     * A policy that trickled out orders every time a jar sold would flood
     * cooperatives with requests for two units.
     */
    public static function suggest(int $projectedSupply, array $policy): int
    {
        $reorder = (int) ($policy['reorder_point'] ?? 0);
        $target = (int) ($policy['target_stock_level'] ?? 0);
        $min = max(1, (int) ($policy['minimum_order_quantity'] ?? 1));
        $max = $policy['maximum_order_quantity'] ?? null;

        if ($projectedSupply > $reorder) {
            return 0;
        }

        $need = $target - $projectedSupply;

        if ($need <= 0) {
            /* At or below the reorder point but already at target: nothing to
               order. Reachable when a target is lowered under a full shelf. */
            return 0;
        }

        /* The minimum RAISES a real need; it never invents one. Applying it to
           a zero need would order four jars nobody asked for. */
        $need = max($need, $min);

        if ($max !== null && $max !== '') {
            $need = min($need, max($min, (int) $max));
        }

        return $need;
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'scope' => 'product + combination + sales point — never product alone when combinations exist',
            'supply' => 'free-to-reserve (P9) + outstanding non-stale expected inbound (P6)',
            'rule' => 'above the reorder point, no need; otherwise target minus projected supply',
            'bounds' => 'raised to the minimum order quantity, capped at the maximum when set',
            'stale_inbound' => self::STALE_INBOUND_VERSION . ' = ' . self::STALE_INBOUND_DAYS . ' days, excluded from supply',
            'forecasting' => 'none — V1 compares what is there against a threshold a person set',
            'capacity' => 'informational only; never reserved, never decremented',
        ];
    }
}
