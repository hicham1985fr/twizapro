<?php
/**
 * TWIZA Solidarity — how much the observer is allowed to do. Which is: watch.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO MODES, AND NEITHER OF THEM ALLOCATES.                             │
 * │                                                                        │
 * │  `off`     — record nothing.                                           │
 * │  `observe` — record what was there. Control nothing.                   │
 * │                                                                        │
 * │  There is deliberately NO `recommend`, NO `assisted` and NO            │
 * │  `automatic`. Those belong to P17-D, and a mode constant that exists    │
 * │  before the governance does is an invitation.                          │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * This is NOT `authoritative_twiza` and must never be confused with it
 * (ADR-201): that key decides who owns stock truth. This one decides whether
 * a research record is written, and nothing else in the system reads it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Allocation;

final class ObservationMode
{
    /** The default, and the conservative one. */
    public const OFF = 'off';

    /** Write the opportunity record. Change nothing. */
    public const OBSERVE = 'observe';

    /** @return string[] */
    public static function all(): array
    {
        return [self::OFF, self::OBSERVE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /** Anything unknown means off. A misconfigured observer must not start writing. */
    public static function normalise(?string $value): string
    {
        return self::isValid($value) ? (string) $value : self::OFF;
    }

    public static function writesRecords(?string $value): bool
    {
        return self::normalise($value) === self::OBSERVE;
    }

    /**
     * The modes that would let the module choose a seller for a real order.
     *
     * Empty, permanently, in P17-B. A test asserts it stays empty, so the day
     * somebody adds `automatic` they have to delete an assertion that says
     * why they should not.
     *
     * @return string[]
     */
    public static function operationalModes(): array
    {
        return [];
    }
}
