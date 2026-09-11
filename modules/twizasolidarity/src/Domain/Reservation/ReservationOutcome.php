<?php
/**
 * TWIZA Solidarity — why a reservation was or was not granted.
 *
 * A closed list. "It failed" is not an answer anybody can act on; "there were
 * four free and you asked for five" is.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reservation;

final class ReservationOutcome
{
    /** Everything requested was held. */
    public const RESERVED = 'reserved';

    /** An identical request came back and got the same reservation. */
    public const ALREADY_RESERVED = 'already_reserved';

    /* ── Refusals ────────────────────────────────────────────────────────── */

    /**
     * There is stock, but not enough FREE stock.
     *
     * Distinct from `availability_changed` on purpose: this one means other
     * reservations are holding it, which is a queue problem. The other means
     * the goods themselves stopped being sellable, which is a stock problem.
     */
    public const INSUFFICIENT_FREE_STOCK = 'insufficient_free_stock';

    /** The quote is stale: what was sellable at quote time no longer is. */
    public const AVAILABILITY_CHANGED = 'availability_changed';

    /** The same idempotency key arrived describing a different request. */
    public const IDEMPOTENCY_CONFLICT = 'idempotency_conflict';

    /** This context already holds a live reservation. */
    public const DUPLICATE_ACTIVE_RESERVATION = 'duplicate_active_reservation';

    public const CONTEXT_NOT_FOUND = 'context_not_found';
    public const CONTEXT_NOT_RESERVABLE = 'context_not_reservable';
    public const PLAN_MISSING = 'plan_missing';
    public const PLAN_MISMATCH = 'plan_mismatch';

    /**
     * The basket contradicts itself.
     *
     * Today that means two lines for the same article. Each line is allocated
     * from the same candidate rows, so honouring both would hand out the same
     * units twice — a shortfall that the arithmetic would never report,
     * because each line on its own is satisfiable.
     */
    public const BASKET_MALFORMED = 'basket_malformed';

    /** A policy P9 does not implement — backorder, split, wait. */
    public const POLICY_NOT_SUPPORTED = 'policy_not_supported';

    /** Something threw. Nothing was reserved. */
    public const UNEXPECTED_ERROR = 'unexpected_error';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::RESERVED, self::ALREADY_RESERVED,
            self::INSUFFICIENT_FREE_STOCK, self::AVAILABILITY_CHANGED,
            self::IDEMPOTENCY_CONFLICT, self::DUPLICATE_ACTIVE_RESERVATION,
            self::CONTEXT_NOT_FOUND, self::CONTEXT_NOT_RESERVABLE,
            self::PLAN_MISSING, self::PLAN_MISMATCH, self::BASKET_MALFORMED,
            self::POLICY_NOT_SUPPORTED, self::UNEXPECTED_ERROR,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function isGranted(?string $value): bool
    {
        return $value === self::RESERVED || $value === self::ALREADY_RESERVED;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::RESERVED => 'Reserved',
            self::ALREADY_RESERVED => 'Already reserved (same request)',
            self::INSUFFICIENT_FREE_STOCK => 'Not enough free stock — other reservations hold it',
            self::AVAILABILITY_CHANGED => 'Availability changed since the quote',
            self::IDEMPOTENCY_CONFLICT => 'That key was used for a different request',
            self::DUPLICATE_ACTIVE_RESERVATION => 'This context already holds a reservation',
            self::CONTEXT_NOT_FOUND => 'The cart context does not exist',
            self::CONTEXT_NOT_RESERVABLE => 'The cart context cannot be reserved against',
            self::PLAN_MISSING => 'The context has no item plan',
            self::PLAN_MISMATCH => 'The request does not match the plan',
            self::BASKET_MALFORMED => 'The basket holds the same article twice',
            self::POLICY_NOT_SUPPORTED => 'That fulfilment policy is not implemented',
            self::UNEXPECTED_ERROR => 'An unexpected error occurred',
        ];
    }
}
