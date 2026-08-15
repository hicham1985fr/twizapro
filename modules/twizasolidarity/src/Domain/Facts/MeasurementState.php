<?php
/**
 * TWIZA Solidarity — why a fact has no number.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  "NOT MEASURED" IS NOT ONE STATE. IT IS THREE, AND THEY MEAN DIFFERENT │
 * │  THINGS TO ANYBODY DECIDING ANYTHING.                                  │
 * │                                                                        │
 * │  NO_EVIDENCE_PATH   nothing in this system could ever produce this     │
 * │                     number. Waiting will not help. Only a governed     │
 * │                     phase that builds the evidence will.               │
 * │                                                                        │
 * │  NO_OBSERVATIONS    the path exists and works; nothing has travelled   │
 * │                     it yet. This one WILL become a number on its own.  │
 * │                                                                        │
 * │  NOT_APPLICABLE     the question does not arise for this subject.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE DIFFERENCE IS LOAD-BEARING
 *
 * A cooperative with no seller-attributable failures because this store has
 * no way to record one, and a cooperative with no seller-attributable
 * failures because it has served two hundred orders faultlessly, are opposite
 * facts. Collapsed to `0` they are indistinguishable, and the second reading
 * is the flattering one — which is precisely why the collapse would never be
 * noticed.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Facts;

final class MeasurementState
{
    /** A real observation produced this number. */
    public const MEASURED = 'measured';

    /** No evidence in this system can produce this fact. Structural. */
    public const NO_EVIDENCE_PATH = 'no_evidence_path';

    /** The evidence path exists; nothing has been recorded through it yet. */
    public const NO_OBSERVATIONS = 'no_observations';

    /** The question does not arise for this subject. */
    public const NOT_APPLICABLE = 'not_applicable';

    /** @return string[] */
    public static function all(): array
    {
        return [self::MEASURED, self::NO_EVIDENCE_PATH,
            self::NO_OBSERVATIONS, self::NOT_APPLICABLE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * May a reader treat this state's value as a number?
     *
     * Exactly one state says yes. Everything else has no number at all — not
     * a zero, not an empty string, nothing.
     */
    public static function carriesANumber(?string $value): bool
    {
        return $value === self::MEASURED;
    }

    /**
     * Will waiting change this answer?
     *
     * The distinction an operator actually needs: NO_OBSERVATIONS resolves
     * itself as the store is used, NO_EVIDENCE_PATH never does.
     */
    public static function mayResolveWithUse(?string $value): bool
    {
        return $value === self::NO_OBSERVATIONS;
    }

    /**
     * Neutral wording for a screen.
     *
     * Deliberately not "0", not "none", and not "n/a" — each of those reads
     * as a measurement to somebody skimming a table.
     */
    public static function label(?string $value): string
    {
        switch ($value) {
            case self::MEASURED:
                return 'measured';
            case self::NO_EVIDENCE_PATH:
                return 'no evidence path exists';
            case self::NO_OBSERVATIONS:
                return 'nothing observed yet';
            case self::NOT_APPLICABLE:
                return 'does not apply';
            default:
                return 'unknown measurement state';
        }
    }
}
