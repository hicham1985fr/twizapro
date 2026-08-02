<?php
/**
 * TWIZA Solidarity — the contract between two systems that both count stock.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWIZA MAY NOW WRITE `stock_available` — UNDER `advisory`, THROUGH AN   │
 * │  APPROVED PUBLICATION, AND NOWHERE ELSE.                                │
 * │                                                                         │
 * │  P5 promised it never would (ADR-061), P7A restated that (ADR-097) and  │
 * │  P14 kept it (ADR-186) — each of them saying the same thing: the write  │
 * │  is a governance decision, deferred until governance takes it.          │
 * │                                                                         │
 * │  P15 IS GOVERNANCE TAKING IT (ADR-190). The promise is superseded, on   │
 * │  the record, with the conditions attached: advisory mode only, a named  │
 * │  employee approving a plan they can read, PrestaShop's own API doing    │
 * │  the writing, and every line restorable.                                │
 * │                                                                         │
 * │  In `observe` — the default — nothing has changed. Not one row.         │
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
 *      ANSWERED IN P15, and not by writing more code — by a governance
 *      decision that TWIZA may author the number when a person authorises the
 *      specific correction. The ownership did not move: PrestaShop still owns
 *      the table, still publishes it, and still holds the row TWIZA asks it to
 *      change. TWIZA proposes; a person disposes; PrestaShop writes.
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

    /** Permitted, but only through a publication somebody approved. */
    public const REASON_WRITE_BY_APPROVAL = 'twiza_writes_only_what_was_approved';

    /**
     * Which number each side owns, stated once so nobody has to infer it.
     *
     * @return array<string, string>
     */
    public static function ownership(): array
    {
        return [
            'stock_available.quantity' => 'PrestaShop. TWIZA reads it, and in advisory mode may '
                . 'ask PrestaShop to change it through an approved publication.',
            'ts_stock_movement' => 'TWIZA. Append-only, and PrestaShop never sees it.',
            'physical quantity' => 'TWIZA. The ledger balance, including quarantined and damaged.',
            'sellable quantity' => 'TWIZA. Physical minus everything a customer may not buy.',
            'what a customer is offered' => 'PrestaShop, from `stock_available`, today and in V1.',
        ];
    }

    /**
     * May TWIZA write `stock_available` under this mode?
     *
     * The ONE method that answers it. Every write path asks this first, so the
     * answer is a function call a test can pin down rather than an assumption
     * spread over a codebase — that was true when the answer was always no,
     * and it matters more now that one mode says yes.
     *
     * `true` here means "this mode permits writing at all". It does NOT mean
     * this particular write is allowed: a publication must also be approved,
     * its line must still be applicable, and the row must be one the policy
     * would publish. Mode is the first gate, not the only one (ADR-190).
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

        if ($mode === CoexistenceMode::ADVISORY) {
            return ['allowed' => true, 'reason' => self::REASON_WRITE_BY_APPROVAL,
                'message' => 'Advisory mode. TWIZA may publish a correction that a named '
                    . 'employee has approved, through PrestaShop\'s own API, and may restore it.'];
        }

        /* `observe` is implemented, and observing does not write. */
        return ['allowed' => false, 'reason' => self::REASON_WRITE_FORBIDDEN,
            'message' => 'Observe mode. TWIZA measures the difference and changes nothing. '
                . 'Switch to advisory to propose a correction an operator can approve.'];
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
            'write' => 'In observe, nothing. In advisory, only an approved publication, '
                . 'through PrestaShop\'s own API, and restorable.',
            'read' => 'TWIZA reads stock_available to measure the difference.',
            'owner' => 'stock_available belongs to PrestaShop and keeps belonging to it. '
                . 'TWIZA proposes a value; PrestaShop performs the write.',
            'untracked' => 'A product TWIZA holds no batch for is reported as not tracked, '
                . 'never as a discrepancy.',
            'asm' => 'A row driven by Advanced Stock Management is left alone entirely.',
            'deferred' => 'Unattended writing — the authoritative modes — remains a separate decision that has not been taken.',
        ];
    }
}
