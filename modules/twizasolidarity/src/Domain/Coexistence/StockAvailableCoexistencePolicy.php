<?php
/**
 * TWIZA Solidarity — the contract between two systems that both count stock.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWIZA STILL WRITES NOTHING TO `stock_available`.                       │
 * │                                                                         │
 * │  P5 promised that (ADR-061), P7A restated it (ADR-097), and P14 does    │
 * │  not break it. What P14 adds is the CONTRACT — who owns which number,   │
 * │  what a difference between them means, and how it is measured — and     │
 * │  the measurement itself. The write is a separate decision (ADR-186).    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ADR-097 deferred synchronisation for three reasons. Two of them have since
 * been answered by later phases:
 *
 *   1. "Quarantined stock is real and must not be sellable."
 *      Answered: P6 gave dispositions, P7 gave sellability, P13 gave return
 *      quarantine. TWIZA can now tell sellable from merely present.
 *
 *   2. "Nothing is reserved, so two customers could each be told there are
 *      seven." Answered: P9 gave reservations and allocations.
 *
 *   3. "`stock_available` is PrestaShop's table; writing to it from here makes
 *      TWIZA a second author of a number the store already owns."
 *      NOT answered, and not answerable by writing more code. It is a
 *      governance decision about ownership, and P14 leaves it to governance.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Coexistence;

final class StockAvailableCoexistencePolicy
{
    public const VERSION = 'COEXISTENCE_POLICY_V1';

    /** The configuration key holding the active mode. */
    public const CONFIG_MODE = 'TS_STOCK_COEXISTENCE_MODE';

    /** Refusal codes. */
    public const REASON_MODE_NOT_IMPLEMENTED = 'mode_declared_but_not_built';
    public const REASON_WRITE_FORBIDDEN = 'twiza_does_not_write_stock_available';
    public const REASON_MODE_UNKNOWN = 'mode_not_declared';

    /**
     * Which number each side owns, stated once so nobody has to infer it.
     *
     * @return array<string, string>
     */
    public static function ownership(): array
    {
        return [
            'stock_available.quantity' => 'PrestaShop. TWIZA reads it and never writes it.',
            'ts_stock_movement' => 'TWIZA. Append-only, and PrestaShop never sees it.',
            'physical quantity' => 'TWIZA. The ledger balance, including quarantined and damaged.',
            'sellable quantity' => 'TWIZA. Physical minus everything a customer may not buy.',
            'what a customer is offered' => 'PrestaShop, from `stock_available`, today and in V1.',
        ];
    }

    /**
     * May TWIZA write `stock_available` under this mode?
     *
     * Always false in V1. The method exists so the answer is a function call
     * a test can pin down, rather than an assumption spread over a codebase.
     *
     * @return array{allowed: bool, reason: string, message: string}
     */
    public static function permitWrite(?string $mode): array
    {
        if (!CoexistenceMode::isValid($mode)) {
            return ['allowed' => false, 'reason' => self::REASON_MODE_UNKNOWN,
                'message' => CoexistenceMode::refusalFor($mode)];
        }

        if (!CoexistenceMode::isImplemented($mode)) {
            return ['allowed' => false, 'reason' => self::REASON_MODE_NOT_IMPLEMENTED,
                'message' => CoexistenceMode::refusalFor($mode)];
        }

        /* `observe` is implemented, and observing does not write. There is no
           branch below this one, in any mode, that returns true. */
        return ['allowed' => false, 'reason' => self::REASON_WRITE_FORBIDDEN,
            'message' => 'TWIZA measures the difference and changes nothing. '
                . 'Writing PrestaShop\'s stock figure is a separate decision with its own contract.'];
    }

    /**
     * Is a divergence WORTH REPORTING, or is it the normal state of affairs?
     *
     * A product TWIZA has never received is not a discrepancy; it is a product
     * TWIZA has never received. Treating it as one would bury the real gap in
     * five hundred lines of noise (ADR-187).
     */
    public static function countsAsDivergence(string $classification): bool
    {
        return ParityClassification::isDivergent($classification);
    }

    /**
     * The size of a difference, always non-negative.
     *
     * Direction is carried by the classification, not by a sign — a report
     * that mixed "-3" meaning oversell with "-3" meaning a negative ledger
     * would be read wrongly on the day it mattered.
     */
    public static function magnitude(int $twizaSellable, int $shopQuantity): int
    {
        return abs($twizaSellable - $shopQuantity);
    }

    /** @return array<string, string> */
    public static function describe(): array
    {
        return [
            'version' => self::VERSION,
            'principle' => 'Two systems count stock. Only one of them publishes it.',
            'write' => 'TWIZA writes nothing to stock_available, in any mode, in V1.',
            'read' => 'TWIZA reads stock_available to measure the difference.',
            'owner' => 'stock_available belongs to PrestaShop and keeps belonging to it.',
            'untracked' => 'A product TWIZA holds no batch for is reported as not tracked, '
                . 'never as a discrepancy.',
            'asm' => 'A row driven by Advanced Stock Management is left alone entirely.',
            'deferred' => 'Closing the gap by writing is a separate decision with its own contract.',
        ];
    }
}
