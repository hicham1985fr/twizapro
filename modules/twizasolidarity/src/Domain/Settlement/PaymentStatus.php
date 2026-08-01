<?php
/**
 * TWIZA Solidarity — how much of a statement has been paid.
 *
 * DERIVED, never set. Every value here comes from comparing the sum of
 * recorded payments against the net amount. A status somebody could set
 * directly would let a statement be marked paid with nothing recorded against
 * it, and the cooperative would have no way to show otherwise (ADR-161).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Settlement;

final class PaymentStatus
{
    public const UNPAID = 'unpaid';
    public const PARTIALLY_PAID = 'partially_paid';
    public const PAID = 'paid';

    /** Somebody paid outside TWIZA and recorded it here. */
    public const RECORDED_EXTERNALLY = 'payment_recorded_externally';

    /** Nothing is owed — a zero or fully-adjusted-away statement. */
    public const NOT_APPLICABLE = 'not_applicable';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::UNPAID, self::PARTIALLY_PAID, self::PAID,
            self::RECORDED_EXTERNALLY, self::NOT_APPLICABLE,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Derive the status from the arithmetic.
     *
     * @param string $net  what is owed
     * @param string $paid what has been recorded
     */
    public static function derive(string $net, string $paid): string
    {
        /* Nothing owed: not "paid", which would imply money moved. */
        if (SettlementPolicy::compare($net, '0') <= 0) {
            return self::NOT_APPLICABLE;
        }

        if (SettlementPolicy::compare($paid, '0') <= 0) {
            return self::UNPAID;
        }

        $comparison = SettlementPolicy::compare($paid, $net);

        if ($comparison < 0) {
            return self::PARTIALLY_PAID;
        }

        /* Exactly paid, or over — and an overpayment is a finding, reported by
           a diagnostic rather than hidden behind a green label. */
        return self::PAID;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::UNPAID => 'Unpaid',
            self::PARTIALLY_PAID => 'Partially paid',
            self::PAID => 'Paid',
            self::RECORDED_EXTERNALLY => 'Recorded externally',
            self::NOT_APPLICABLE => 'Nothing payable',
        ];
    }
}
