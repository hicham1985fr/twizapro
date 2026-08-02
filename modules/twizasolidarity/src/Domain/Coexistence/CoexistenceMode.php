<?php
/**
 * TWIZA Solidarity — who owns the number a customer sees.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  `observe` AND `advisory` ARE IMPLEMENTED. `observe` IS STILL THE       │
 * │  DEFAULT.                                                               │
 * │                                                                         │
 * │  The two authoritative modes remain DECLARED and REFUSED, because both  │
 * │  of them mean writing with no person deciding — and that is the part    │
 * │  P15 did not build. Naming a mode is not the same as building it        │
 * │  (ADR-186, still binding for those two).                                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `stock_available` is PrestaShop's table. Writing to it from here makes TWIZA
 * a second author of a number the store already owns, and ADR-097 said that is
 * a governance decision rather than a technical one — "a phase of its own with
 * its own contract".
 *
 * P15 IS THAT PHASE, AND THE DECISION HAS BEEN TAKEN. TWIZA may now write the
 * figure, under `advisory`, and only through a publication that a named
 * employee planned, read and approved. What ADR-186 deferred was the decision;
 * ADR-190 records it being made, and does not pretend it was never deferred.
 *
 * What did NOT change: TWIZA never writes on its own initiative, never writes
 * a product it holds no batch for, and never writes by SQL (ADR-191).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Coexistence;

final class CoexistenceMode
{
    /**
     * Measure the difference and change nothing.
     *
     * The only implemented mode, and the default. TWIZA reads
     * `stock_available`, compares it against what its own ledger says is
     * sellable, and reports. Not one row is written.
     */
    public const OBSERVE = 'observe';

    /**
     * Propose a correction, and write it once a person says so.
     *
     * Built in P15. TWIZA plans a publication an operator can read line by
     * line, and writes nothing until that operator approves it. Every write
     * goes through PrestaShop's own API, records what was there before, and
     * can be restored (ADR-190, ADR-192, ADR-193).
     */
    public const ADVISORY = 'advisory';

    /**
     * TWIZA's ledger becomes the number the shop publishes, without asking.
     *
     * Declared, NOT built, and deliberately so. `advisory` differs from this
     * mode in exactly one respect — a person decides — and that one respect is
     * the whole of the governance P15 was given. Unattended writing is a
     * separate decision again.
     */
    public const AUTHORITATIVE_TWIZA = 'authoritative_twiza';

    /** PrestaShop's figure wins and TWIZA reconciles to it. Declared, not built. */
    public const AUTHORITATIVE_PRESTASHOP = 'authoritative_prestashop';

    /** @return string[] */
    public static function all(): array
    {
        return [self::OBSERVE, self::ADVISORY,
            self::AUTHORITATIVE_TWIZA, self::AUTHORITATIVE_PRESTASHOP];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * The modes this version can actually run.
     *
     * @return string[]
     */
    public static function implemented(): array
    {
        return [self::OBSERVE, self::ADVISORY];
    }

    public static function isImplemented(?string $value): bool
    {
        return $value !== null && in_array($value, self::implemented(), true);
    }

    public static function default(): string
    {
        return self::OBSERVE;
    }

    /**
     * Does this mode write to `stock_available`?
     *
     * Answered for every mode, including the ones that do not exist, so the
     * contract is explicit about which of them would cross the line.
     */
    public static function wouldWriteStockAvailable(?string $value): bool
    {
        return $value === self::ADVISORY
            || $value === self::AUTHORITATIVE_TWIZA;
    }

    /**
     * Why a mode is refused, in words an operator can act on.
     */
    public static function refusalFor(?string $value): string
    {
        if (!self::isValid($value)) {
            return 'That coexistence mode is not declared.';
        }

        if (self::isImplemented($value)) {
            return '';
        }

        return 'The "' . $value . '" mode is declared but not built. It would write '
            . 'PrestaShop\'s stock figure with no person deciding, and TWIZA writes only '
            . 'what an operator has read and approved. Use "advisory" to propose a '
            . 'correction and authorise it by hand.';
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::OBSERVE => 'Observe only — measure, change nothing',
            self::ADVISORY => 'Advisory — propose corrections, write once approved',
            self::AUTHORITATIVE_TWIZA => 'TWIZA authoritative (not built)',
            self::AUTHORITATIVE_PRESTASHOP => 'PrestaShop authoritative (not built)',
        ];
    }
}
