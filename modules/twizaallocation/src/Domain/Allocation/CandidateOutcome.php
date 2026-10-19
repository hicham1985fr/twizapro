<?php
/**
 * TWIZA Solidarity — why a real candidate was, or was not, able to serve.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ELIGIBILITY REASONS ARE NOT RESTATED HERE. They come from             │
 * │  `OfferSupplyEligibility` and are stored verbatim (ADR-212).           │
 * │                                                                        │
 * │  What this class names is the SECOND question, the one SSP-3A does     │
 * │  not answer: "can it serve THIS demand, NOW".                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Allocation;

final class CandidateOutcome
{
    /** Eligible under SSP-3A and able to serve this quantity. */
    public const SERVEABLE = 'serveable';

    /** Refused by the canonical rule; the reason column holds SSP-3A's word. */
    public const NOT_ELIGIBLE = 'not_eligible';

    public const BELOW_MINIMUM_QUANTITY = 'below_minimum_quantity';
    public const ABOVE_MAXIMUM_QUANTITY = 'above_maximum_quantity';

    /** Made-to-order: the declared capacity, minus nothing yet, is too small. */
    public const INSUFFICIENT_CAPACITY = 'insufficient_capacity';

    /** Stock-backed: the ledger does not hold enough. */
    public const INSUFFICIENT_STOCK = 'insufficient_stock';

    /**
     * A fact the observer needed and could not obtain.
     *
     * Recorded rather than guessed. A candidate marked `fact_unavailable` is
     * evidence about the SYSTEM, not about the seller, and later analysis must
     * be able to tell those apart.
     */
    public const FACT_UNAVAILABLE = 'fact_unavailable';

    /** @return string[] */
    public static function all(): array
    {
        return [self::SERVEABLE, self::NOT_ELIGIBLE, self::BELOW_MINIMUM_QUANTITY,
            self::ABOVE_MAXIMUM_QUANTITY, self::INSUFFICIENT_CAPACITY,
            self::INSUFFICIENT_STOCK, self::FACT_UNAVAILABLE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function isServeable(?string $value): bool
    {
        return $value === self::SERVEABLE;
    }
}
