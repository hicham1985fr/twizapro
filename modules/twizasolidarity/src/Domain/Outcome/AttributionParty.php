<?php
/**
 * TWIZA Solidarity — who an outcome is answerable to.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ATTRIBUTION IS NOT BLAME, AND IT IS NOT DERIVED FROM ORDER STATUS.    │
 * │                                                                        │
 * │  An order status says WHAT happened. It does not say WHO caused it.    │
 * │  "Cancelled" is a status; "cancelled because the customer changed      │
 * │  their mind" and "cancelled because the seller had nothing to send"    │
 * │  are different attributions behind the SAME status, and this store     │
 * │  cannot presently tell them apart for its single largest cancellation  │
 * │  bucket (98 orders, "Annulée - Raison Valable").                       │
 * │                                                                        │
 * │  Where the evidence does not say, the answer is UNDETERMINED, and      │
 * │  UNDETERMINED must never be silently read as anyone's fault.           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Outcome;

final class AttributionParty
{
    /** The buyer: refused, unreachable, changed their mind, bad address. */
    public const CUSTOMER = 'customer';

    /**
     * A cooperative or supplying seller.
     *
     * Guarded. `AttributionPolicy` refuses this value unless a real seller was
     * genuinely involved in the order — see that class for why an unguarded
     * constant would be enough to invent a reliability record.
     */
    public const SELLER = 'seller';

    /** The shop's own operation: call centre, data entry, duplicate capture. */
    public const PLATFORM = 'platform';

    /** The delivery leg, where it is distinguishable from the platform. */
    public const CARRIER = 'carrier';

    /**
     * Nothing to attribute. The order simply progressed normally.
     *
     * Distinct from UNDETERMINED: this asserts there is no question to answer,
     * not that the answer is missing.
     */
    public const NOT_APPLICABLE = 'not_applicable';

    /**
     * Something is answerable and the evidence does not say who.
     *
     * The most important value in this class. It is the honest output for
     * every ambiguous state, and it is why this phase can record outcomes
     * without inventing responsibility.
     */
    public const UNDETERMINED = 'undetermined';

    /** @return string[] */
    public static function all(): array
    {
        return [self::CUSTOMER, self::SELLER, self::PLATFORM, self::CARRIER,
            self::NOT_APPLICABLE, self::UNDETERMINED];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** True when the value actually names a party rather than declining to. */
    public static function namesAParty(?string $value): bool
    {
        return in_array($value, [self::CUSTOMER, self::SELLER, self::PLATFORM,
            self::CARRIER], true);
    }

    /**
     * True when the value carries no claim about anyone.
     *
     * Both non-naming values, together, so that a caller cannot accidentally
     * handle one and forget the other.
     */
    public static function isSilent(?string $value): bool
    {
        return in_array($value, [self::NOT_APPLICABLE, self::UNDETERMINED], true);
    }
}
