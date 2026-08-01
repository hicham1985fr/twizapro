<?php
/**
 * TWIZA Solidarity — when a cooperative is owed, and how much.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE EVENT CREATES A DEBT: `sale_out`.                                  │
 * │                                                                         │
 * │  Not an order, not a reservation, not an allocation, not a replenishment│
 * │  request, not an expected shipment, and not a receipt. All of those are │
 * │  intentions or arrivals. A `sale_out` is a person confirming that goods │
 * │  physically left TWIZA custody, and that is the only thing that makes   │
 * │  somebody owed money (ADR-155).                                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PURE. No database, no clock of its own, no mutation. The same movement and
 * the same batch always price the same way — in the calculation, on the
 * screen, and in the diagnostics.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Settlement;

use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Domain\Stock\MovementType;

final class SettlementPolicy
{
    public const VERSION = 'SETTLEMENT_POLICY_V1';

    /** The only currency V1 settles in. */
    public const CURRENCY = 'MAD';

    /** Stored precision. Display may round; storage never does. */
    public const SCALE = 6;

    /* ── why a movement was included, or was not ── */
    public const REASON_CONSIGNMENT_SALE = 'consignment_sold';
    public const REASON_MADE_TO_ORDER_SALE = 'made_to_order_sold';
    public const REASON_PURCHASED_EXTERNAL = 'prepaid_or_external_settlement_required';
    public const REASON_NOT_A_SALE = 'not_a_sale_movement';
    public const REASON_WRONG_SIGN = 'movement_sign_invalid';
    public const REASON_UNKNOWN_SUPPLY_MODE = 'supply_mode_unknown';
    public const REASON_CURRENCY_UNSUPPORTED = 'currency_not_supported';

    /** @return string[] */
    public static function reasons(): array
    {
        return [
            self::REASON_CONSIGNMENT_SALE, self::REASON_MADE_TO_ORDER_SALE,
            self::REASON_PURCHASED_EXTERNAL, self::REASON_NOT_A_SALE,
            self::REASON_WRONG_SIGN, self::REASON_UNKNOWN_SUPPLY_MODE,
            self::REASON_CURRENCY_UNSUPPORTED,
        ];
    }

    public static function isValidReason(?string $value): bool
    {
        return $value !== null && in_array($value, self::reasons(), true);
    }

    /**
     * Which supply modes settle on sale.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THIS IS A CONTRACT DECISION, NOT A TECHNICAL INFERENCE.          │
     * │                                                                   │
     * │  `consignment` — the cooperative keeps ownership until the goods  │
     * │  sell, so selling is exactly when it becomes owed. Uncontroversial.│
     * │                                                                   │
     * │  `made_to_order` — the goods were made for TWIZA and arrive        │
     * │  against a specific request. V1 settles them on sale, which is the │
     * │  same treatment as consignment.                                    │
     * │                                                                   │
     * │  `purchased` — TWIZA BOUGHT these goods. The cooperative was       │
     * │  probably owed at receipt, under a purchase agreement nobody has   │
     * │  written down here. Settling them on sale would pay a second time  │
     * │  for something already paid for, and settling them at receipt      │
     * │  would invent a policy from a column name.                         │
     * │                                                                   │
     * │  So V1 REPORTS them separately, as                                 │
     * │  `prepaid_or_external_settlement_required`, and puts them in no    │
     * │  sale statement. Somebody has to decide the purchase policy, and   │
     * │  a phase about arithmetic is not the place to decide it (ADR-158). │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * @return string[]
     */
    public static function settlesOnSale(): array
    {
        return [SupplyMode::CONSIGNMENT, SupplyMode::MADE_TO_ORDER];
    }

    /** @return string[] modes that need a separate, undecided policy */
    public static function requiresSeparatePolicy(): array
    {
        return [SupplyMode::PURCHASED];
    }

    /**
     * Is this movement, with this batch, owed to a cooperative?
     *
     * @param array<string, mixed> $movement id_ts_stock_movement, movement_type, quantity_delta
     * @param array<string, mixed> $batch    supply_mode_snapshot, currency_iso_snapshot
     *
     * @return array{eligible: bool, reason: string, settles_on_sale: bool}
     */
    public static function classify(array $movement, array $batch): array
    {
        $type = (string) ($movement['movement_type'] ?? '');

        /* Only a sale. A receipt puts goods IN; nobody is owed for that here,
           and a correction is somebody fixing a count. */
        if ($type !== MovementType::SALE_OUT) {
            return self::verdict(false, self::REASON_NOT_A_SALE);
        }

        /* A sale takes stock out. A positive delta typed as a sale is a
           corrupt row, and paying against it would pay for goods that
           arrived. */
        if ((int) ($movement['quantity_delta'] ?? 0) >= 0) {
            return self::verdict(false, self::REASON_WRONG_SIGN);
        }

        $currency = (string) ($batch['currency_iso_snapshot'] ?? '');

        if ($currency !== self::CURRENCY) {
            /* A second currency is a conversion policy nobody has decided, and
               a settlement is the worst place to guess one. */
            return self::verdict(false, self::REASON_CURRENCY_UNSUPPORTED);
        }

        $mode = (string) ($batch['supply_mode_snapshot'] ?? '');

        if (!SupplyMode::isValid($mode)) {
            return self::verdict(false, self::REASON_UNKNOWN_SUPPLY_MODE);
        }

        if (in_array($mode, self::requiresSeparatePolicy(), true)) {
            return self::verdict(false, self::REASON_PURCHASED_EXTERNAL);
        }

        if (!in_array($mode, self::settlesOnSale(), true)) {
            return self::verdict(false, self::REASON_UNKNOWN_SUPPLY_MODE);
        }

        return self::verdict(true, $mode === SupplyMode::CONSIGNMENT
            ? self::REASON_CONSIGNMENT_SALE
            : self::REASON_MADE_TO_ORDER_SALE);
    }

    /**
     * The quantity a settlement line carries.
     *
     * POSITIVE, from a negative movement. The ledger lost three jars; the
     * cooperative is owed for three jars. Storing a negative quantity on an
     * invoice line would be arithmetic nobody could read aloud.
     */
    public static function quantityOf(array $movement): int
    {
        return abs((int) ($movement['quantity_delta'] ?? 0));
    }

    /**
     * `quantity × unit price`, in exact decimal.
     *
     * bcmath, never float. `0.1 + 0.2` is not `0.3` in binary floating point,
     * and a cooperative comparing our total against its own arithmetic would
     * be right to ask which of us was wrong (ADR-159).
     */
    public static function lineAmount(int $quantity, string $unitPrice): string
    {
        return bcmul((string) $quantity, self::normalise($unitPrice), self::SCALE);
    }

    /** Exact decimal addition. */
    public static function add(string $a, string $b): string
    {
        return bcadd(self::normalise($a), self::normalise($b), self::SCALE);
    }

    /** Exact decimal subtraction. */
    public static function subtract(string $a, string $b): string
    {
        return bcsub(self::normalise($a), self::normalise($b), self::SCALE);
    }

    /** -1, 0 or 1. Never `==` on decimal strings. */
    public static function compare(string $a, string $b): int
    {
        return bccomp(self::normalise($a), self::normalise($b), self::SCALE);
    }

    /**
     * A statement's net.
     *
     * Adjustments carry their sign through their TYPE, so this simply adds a
     * signed total that `AdjustmentType` produced.
     */
    public static function net(string $gross, string $adjustments): string
    {
        return self::add($gross, $adjustments);
    }

    /**
     * What is still payable.
     *
     * Never negative in the returned figure — an overpayment is a finding, not
     * a negative balance that would read as TWIZA being owed money.
     */
    public static function remaining(string $net, string $paid): string
    {
        $remaining = self::subtract($net, $paid);

        return self::compare($remaining, '0') < 0 ? '0.000000' : $remaining;
    }

    /**
     * Display rounding, ROUND_HALF_UP, applied ONLY at the edge.
     *
     * Storage stays at six places. Rounding intermediate values would make the
     * sum of the displayed lines differ from the displayed total, and somebody
     * would have to explain the centime.
     */
    public static function forDisplay(string $amount, int $decimals = 2): string
    {
        $normalised = self::normalise($amount);
        $negative = strpos($normalised, '-') === 0;
        $abs = ltrim($normalised, '-');
        $half = '0.' . str_repeat('0', $decimals) . '5';
        $rounded = bcadd($abs, $half, $decimals + 1);
        $rounded = bcadd($rounded, '0', $decimals);

        return ($negative && bccomp($rounded, '0', $decimals) !== 0 ? '-' : '') . $rounded;
    }

    /**
     * ONE canonical spelling of an amount: a decimal string at full scale.
     *
     * "20", "20.0" and "20.000000" are the same money, and until this padded
     * them they were three different strings — which meant three different
     * payment idempotency keys for one payment, and three different payload
     * hashes for one statement. An amount that can be spelled three ways
     * cannot be compared by identity, and this whole phase compares amounts
     * by identity in exactly two places that matter: the payment key and the
     * approved payload (ADR-171).
     *
     * Anything not numeric is returned trimmed rather than forced through
     * bcmath, because turning unreadable input into a confident 0.000000
     * would hide it.
     */
    public static function normalise($value): string
    {
        if ($value === null || $value === '') {
            return '0.000000';
        }

        if (is_float($value)) {
            /* Reachable only by a caller that ignored the contract. Converted
               with an explicit precision rather than letting PHP choose one. */
            return number_format($value, self::SCALE, '.', '');
        }

        $string = trim((string) $value);

        if ($string === '') {
            return '0.000000';
        }

        return is_numeric($string) ? bcadd($string, '0', self::SCALE) : $string;
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'event' => 'sale_out only — goods that physically left, confirmed by a person',
            'price' => 'the batch purchase-price snapshot, frozen when the units entered the ledger',
            'quantity' => 'the absolute value of the movement delta',
            'settles_on_sale' => implode(', ', self::settlesOnSale()),
            'separate_policy' => implode(', ', self::requiresSeparatePolicy())
                . ' — reported, never placed in a sale statement, because a purchase agreement is a contract decision',
            'currency' => self::CURRENCY . ' only; no conversion',
            'arithmetic' => 'bcmath at ' . self::SCALE . ' decimal places; no float anywhere',
            'rounding' => 'ROUND_HALF_UP for display only, never applied to stored amounts',
            'duplicates' => 'one sale_out movement settles exactly once, enforced by a unique index',
        ];
    }

    /** @return array{eligible: bool, reason: string, settles_on_sale: bool} */
    private static function verdict(bool $eligible, string $reason): array
    {
        return [
            'eligible' => $eligible,
            'reason' => $reason,
            'settles_on_sale' => $eligible,
        ];
    }
}
