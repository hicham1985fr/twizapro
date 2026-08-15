<?php
/**
 * TWIZA Solidarity — how long a cooperative said it needs, or that it never said.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  BLANK IS NOT ZERO.                                                    │
 * │                                                                        │
 * │  `preparation_days_min`/`max` were NOT NULL DEFAULT 0, so a cooperative │
 * │  that never filled the form in was stored identically to one promising │
 * │  same-day preparation. P17-D2 could capture the pair truthfully and    │
 * │  still not say which of those two things it had captured, so it        │
 * │  refused to read 0–0 as a capability at all.                           │
 * │                                                                        │
 * │  This class makes the two states different: absence is NULL, and NULL  │
 * │  never becomes 0 on any path.                                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY ZERO SURVIVES RATHER THAN BEING BANNED
 *
 * Same-day preparation is a real business value, and the offer model already
 * says so: `OfferValidator` requires a MADE-TO-ORDER offer to declare at least
 * one day, and permits zero for everything else. Goods that already exist on a
 * shelf can genuinely ship the day they are ordered. Banning 0 would have
 * discarded a fact to avoid an ambiguity — this class removes the ambiguity
 * instead.
 *
 * WHY A MALFORMED PAIR IS REFUSED RATHER THAN REPAIRED
 *
 * `NULL/5`, `5/NULL` and `7/3` are not values with an obvious intention. A
 * layer that "helpfully" turned `NULL/5` into `0/5` would be inventing a
 * same-day promise nobody made — which is the very defect this phase exists
 * to remove, wearing a helpful face.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Offer;

final class OfferLeadTime
{
    public const VERSION = 'p17d21-offer-lead-time-1.0.0';

    /* ── what a stored pair means ─────────────────────────────────────── */

    /** Nothing was declared. NOT a promise of speed. */
    public const STATE_UNDECLARED = 'undeclared';

    /** The cooperative declared a real range, possibly 0–0. */
    public const STATE_DECLARED = 'declared';

    /**
     * One side present and the other absent, or a maximum below its minimum.
     *
     * Storable only by something that bypassed this class; reported by a
     * diagnostic and never interpreted.
     */
    public const STATE_MALFORMED = 'malformed';

    /**
     * Read an incoming form/API value as "a number of days, or nothing".
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  THIS IS THE FUNCTION THE WHOLE PHASE TURNS ON.                │
     * │                                                                │
     * │  `(int) ''` is 0 in PHP, so every `(int) $value` on this path  │
     * │  silently converted a blank form field into a same-day         │
     * │  promise. Absence is detected BEFORE any cast, and there is    │
     * │  deliberately no `?? 0` and no `?: 0` anywhere in this class.  │
     * └────────────────────────────────────────────────────────────────┘
     *
     * Returns null for absence, an int for a number, and false for input that
     * is present but not a whole number — which the caller must reject rather
     * than round.
     *
     * @param mixed $value
     *
     * @return int|null|false null = not declared, false = not a whole number
     */
    public static function readDays($value)
    {
        /* Absent, or a form field the operator left empty. A string of spaces
           is a blank field too: nobody types " " to mean same-day. */
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (is_bool($value) || !is_numeric($value)) {
            return false;
        }

        /* "3.5 days" is not a number of days. Rejected, never rounded. */
        if ((float) $value != (int) $value) {
            return false;
        }

        return (int) $value;
    }

    /**
     * The value to persist for one side of the pair.
     *
     * `readDays()` returns `false` for input that is present but not a whole
     * number. That must never reach the database, where PHP would coerce it to
     * 0 and recreate the defect — so it becomes NULL here, "not declared",
     * which is the truthful reading of a value nobody could parse.
     *
     * The validator refuses the same input independently, so a coherent write
     * never relies on this. It is the second lock on the same door.
     *
     * @param mixed $value
     */
    public static function toStorage($value): ?int
    {
        $days = self::readDays($value);

        return $days === false ? null : $days;
    }

    /**
     * Which of the three states a stored pair is in.
     */
    public static function state(?int $min, ?int $max): string
    {
        if ($min === null && $max === null) {
            return self::STATE_UNDECLARED;
        }

        if ($min === null || $max === null) {
            return self::STATE_MALFORMED;
        }

        if ($min < 0 || $max < 0 || $max < $min) {
            return self::STATE_MALFORMED;
        }

        return self::STATE_DECLARED;
    }

    public static function isDeclared(?int $min, ?int $max): bool
    {
        return self::state($min, $max) === self::STATE_DECLARED;
    }

    public static function isUndeclared(?int $min, ?int $max): bool
    {
        return self::state($min, $max) === self::STATE_UNDECLARED;
    }

    public static function isMalformed(?int $min, ?int $max): bool
    {
        return self::state($min, $max) === self::STATE_MALFORMED;
    }

    /**
     * Validate a pair for storage, with the supply mode that constrains it.
     *
     * BOTH NULL, or BOTH a coherent number. Never one of each — the caller is
     * told what is wrong and nothing is repaired on its behalf.
     *
     * @return string[] empty when the pair may be stored
     */
    public static function validate(?int $min, ?int $max, ?string $supplyMode): array
    {
        $errors = [];

        if ($min === null xor $max === null) {
            $errors[] = 'Give both a minimum and a maximum preparation delay, or leave both '
                . 'blank to record that none was declared.';

            return $errors;
        }

        if ($min === null && $max === null) {
            /* Undeclared is allowed — EXCEPT where the offer model already
               says a preparation window is part of the arrangement. Goods
               made after the order is placed take time by definition, so
               "unknown" is not an answer a made-to-order offer may give. */
            if (SupplyMode::requiresPreparationWindow($supplyMode)) {
                $errors[] = 'A made-to-order offer must declare a preparation delay of at '
                    . 'least one day.';
            }

            return $errors;
        }

        if ($min < 0) {
            $errors[] = 'The minimum preparation delay cannot be negative.';
        }

        if ($max < 0) {
            $errors[] = 'The maximum preparation delay cannot be negative.';
        }

        if ($min >= 0 && $max >= 0 && $max < $min) {
            $errors[] = 'The maximum preparation delay cannot be shorter than the minimum.';
        }

        /* Goods that do not exist until ordered take non-zero time to make. */
        if (SupplyMode::requiresPreparationWindow($supplyMode) && $max < 1) {
            $errors[] = 'A made-to-order offer needs a maximum preparation delay of at least '
                . 'one day.';
        }

        return $errors;
    }

    /**
     * The rank a lead time takes when offers are ordered by speed.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  AN UNDECLARED LEAD TIME IS NOT THE FASTEST.                   │
     * │                                                                │
     * │  The replenishment comparator read `(int) ($row[…] ?? 0)`,     │
     * │  which was harmless while the column could not be NULL and     │
     * │  becomes a real defect the moment it can: an offer that had    │
     * │  declared nothing would have sorted ahead of one promising     │
     * │  one-day preparation, purely for saying nothing.               │
     * │                                                                │
     * │  Undeclared sorts LAST among lead times. It is not a penalty   │
     * │  and not a score — it is the refusal to read silence as a      │
     * │  promise.                                                      │
     * └────────────────────────────────────────────────────────────────┘
     */
    public static function speedRank(?int $days): int
    {
        return $days === null ? PHP_INT_MAX : $days;
    }

    /**
     * Neutral wording for a screen.
     *
     * Never renders an undeclared lead time as "0 days", and never calls a
     * declared 0–0 "same day" unless it really was declared.
     */
    public static function describe(?int $min, ?int $max): string
    {
        switch (self::state($min, $max)) {
            case self::STATE_UNDECLARED:
                return 'not declared';
            case self::STATE_MALFORMED:
                return 'recorded incoherently';
            default:
                if ($min === 0 && $max === 0) {
                    return 'same day';
                }

                return $min === $max
                    ? $min . ' days'
                    : $min . '–' . $max . ' days';
        }
    }
}
