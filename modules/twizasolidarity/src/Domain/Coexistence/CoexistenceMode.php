<?php
/**
 * TWIZA Solidarity — who owns the number a customer sees.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONLY `observe` IS IMPLEMENTED, AND IT IS THE DEFAULT.                  │
 * │                                                                         │
 * │  The other three are DECLARED so that the contract is written down and  │
 * │  reviewable — and every one of them is REFUSED at runtime. Naming a     │
 * │  mode is not the same as building it, and a mode that silently did      │
 * │  half of what its name promised would be worse than none (ADR-186).     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `stock_available` is PrestaShop's table. Writing to it from here makes TWIZA
 * a second author of a number the store already owns, and that is a governance
 * decision rather than a technical one — ADR-097 said closing the gap is "a
 * phase of its own with its own contract". This file is that contract; the
 * write is not in it.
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
     * Show the difference to an operator and let them act by hand.
     *
     * Declared, not built. It needs a screen that can propose a specific
     * correction to a specific row, which is a phase of its own.
     */
    public const ADVISORY = 'advisory';

    /** TWIZA's ledger becomes the number the shop publishes. Declared, not built. */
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
        return [self::OBSERVE];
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

        return 'The "' . $value . '" mode is declared but not built. TWIZA measures the '
            . 'difference and changes nothing; writing PrestaShop\'s stock figure is a '
            . 'separate decision with its own contract.';
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::OBSERVE => 'Observe only — measure, change nothing',
            self::ADVISORY => 'Advisory — propose corrections (not built)',
            self::AUTHORITATIVE_TWIZA => 'TWIZA authoritative (not built)',
            self::AUTHORITATIVE_PRESTASHOP => 'PrestaShop authoritative (not built)',
        ];
    }
}
