<?php
/**
 * TWIZA Solidarity — what one fact is a fact ABOUT.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  MIXING GRAINS IS HOW A MEASUREMENT LAYER TELLS ITS FIRST LIE.         │
 * │                                                                        │
 * │  An order with two lines assigned to two cooperatives is TWO           │
 * │  assignment facts, TWO order-line facts, and a contribution to TWO     │
 * │  separate cooperative aggregates. Counted at order grain it is one     │
 * │  thing, and whichever cooperative the query happened to reach first    │
 * │  would own all of it.                                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THERE IS AN ORDER GRAIN AT ALL, GIVEN THAT WARNING
 *
 * Because this installation's outcome log is written at ORDER scope
 * (`OutcomeIdentity::SCOPE_ORDER`; the line scope is declared and has never
 * been produced). An outcome fact therefore genuinely IS about the order, and
 * pretending otherwise would be the mirror-image error. It is named, so that
 * every place an order-grain fact meets a cooperative aggregate has to say
 * out loud what it is doing.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Facts;

final class FactGrain
{
    /** One row of `ts_order_line_assignment`. The finest grain there is. */
    public const ASSIGNMENT = 'assignment';

    /** One `order_detail` row — where seller attribution was established. */
    public const ORDER_LINE = 'order_line';

    /**
     * One PrestaShop order.
     *
     * The outcome log's native grain, and therefore NOT divisible between two
     * cooperatives that served different lines of the same order.
     */
    public const ORDER = 'order';

    /** One cooperative, summed over a window. */
    public const COOPERATIVE = 'cooperative';

    /** @return string[] */
    public static function all(): array
    {
        return [self::ASSIGNMENT, self::ORDER_LINE, self::ORDER, self::COOPERATIVE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Can a fact at this grain be split between two cooperatives serving the
     * same order?
     *
     * Assignment and order-line facts can: each names exactly one cooperative.
     * An order-grain fact cannot — nothing in the evidence says which of the
     * order's cooperatives the outcome belonged to, and dividing it would be
     * an invention rather than a measurement.
     */
    public static function isDivisibleBetweenCooperatives(?string $grain): bool
    {
        return in_array($grain, [self::ASSIGNMENT, self::ORDER_LINE], true);
    }
}
