<?php
/**
 * TWIZA Solidarity — the only way a total departs from its lines.
 *
 * The AMOUNT is always positive and the TYPE carries the sign. A signed amount
 * column would let a credit of -50 and a debit of 50 both exist, meaning the
 * same thing by two spellings, and a report grouping by type would be wrong.
 *
 * A line is never edited. A line says what a movement was worth, and that does
 * not change because somebody disagreed about it — a disagreement is a
 * separate fact with its own reason and its own name on it (ADR-159).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Settlement;

final class AdjustmentType
{
    /** In the cooperative's favour: TWIZA owes more. */
    public const CREDIT = 'credit';

    /** Against the cooperative: TWIZA owes less. */
    public const DEBIT = 'debit';

    /** A correction to an error somebody found. */
    public const MANUAL_CORRECTION = 'manual_correction';

    /** A disagreement resolved outside this module. */
    public const COMMERCIAL_DISPUTE = 'commercial_dispute';

    /** A centime, so a payment can close exactly. */
    public const ROUNDING_ADJUSTMENT = 'rounding_adjustment';

    /**
     * An advance paid BEFORE anything was owed — « acompte possible pour une
     * commande personnalisée » (Profils Twiza.xlsx). Owner decision 4: it is
     * recorded on the next statement as a deduction, not in an advances table,
     * because a table of advances is a seller balance by another name (§3).
     */
    public const ADVANCE_PAID = 'advance_paid';

    /**
     * The exploitant's target bonus. Owner decision 6: an AMOUNT an employee
     * writes with the reason in `reason_note` — « qualité de service » is not
     * a column, and no formula pretends it is. In the partner's favour.
     */
    public const OPERATOR_BONUS = 'operator_bonus';

    /** @return string[] */
    public static function all(): array
    {
        return [
            self::CREDIT, self::DEBIT, self::MANUAL_CORRECTION,
            self::COMMERCIAL_DISPUTE, self::ROUNDING_ADJUSTMENT,
            self::ADVANCE_PAID, self::OPERATOR_BONUS,
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * +1 raises what is owed, -1 lowers it.
     *
     * `manual_correction`, `commercial_dispute` and `rounding_adjustment` are
     * DEBITS by convention — they reduce. A correction that needs to increase
     * is recorded as a credit, so the sign is never ambiguous.
     */
    public static function signOf(?string $type): int
    {
        return in_array($type, self::raising(), true) ? 1 : (self::isValid($type) ? -1 : 0);
    }

    /**
     * The signed contribution of one adjustment.
     *
     * @param string $amount always positive; the caller validates that
     */
    public static function signedAmount(string $type, string $amount): string
    {
        $normalised = SettlementPolicy::normalise($amount);

        return self::signOf($type) < 0
            ? SettlementPolicy::subtract('0', $normalised)
            : $normalised;
    }

    /**
     * The types that RAISE what is owed. Everything else lowers it. One list,
     * read by signOf() and by the statement's SQL total, so the two cannot
     * disagree about a bonus.
     *
     * @return string[]
     */
    public static function raising(): array
    {
        return [self::CREDIT, self::OPERATOR_BONUS];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::CREDIT => 'Credit — TWIZA owes more',
            self::DEBIT => 'Debit — TWIZA owes less',
            self::MANUAL_CORRECTION => 'Manual correction',
            self::COMMERCIAL_DISPUTE => 'Commercial dispute',
            self::ROUNDING_ADJUSTMENT => 'Rounding adjustment',
            self::ADVANCE_PAID => 'Advance already paid — deducted',
            self::OPERATOR_BONUS => 'Operator bonus — TWIZA owes more',
        ];
    }
}
