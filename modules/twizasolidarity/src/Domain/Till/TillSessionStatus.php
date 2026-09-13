<?php
/**
 * TWIZA Solidarity — the two states a drawer can be in, and nothing else.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  OPEN, OR CLOSED. THERE IS NO THIRD STATE, AND THAT IS THE POINT.      │
 * │                                                                        │
 * │  A till is not a document with a lifecycle; it is a physical drawer    │
 * │  that somebody either has responsibility for right now or has handed   │
 * │  back with a count. Every extra state anybody proposes — `suspended`,  │
 * │  `pending_review`, `disputed` — describes what happens AFTER the count │
 * │  and belongs on the count, never on the drawer.                        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A DIFFERENCE IS NOT A STATE
 *
 * A session that closes 20 MAD short is CLOSED. It is not « disputed » and
 * not « open pending investigation »: the money is counted, the drawer is
 * handed over, and the shortfall is a number on the closed session with a
 * reason beside it. Making a difference into a state would mean a drawer stays
 * open in the database while it is shut in the shop, which is the one thing
 * this table exists to prevent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Till;

final class TillSessionStatus
{
    /** Somebody is responsible for this drawer right now. */
    public const OPEN = 'open';

    /** It has been counted and handed back. Terminal, always. */
    public const CLOSED = 'closed';

    /** @return string[] */
    public static function all(): array
    {
        return [self::OPEN, self::CLOSED];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::OPEN => 'Open',
            self::CLOSED => 'Closed',
        ];
    }

    public static function isValid(?string $status): bool
    {
        return $status !== null && in_array($status, self::all(), true);
    }

    public static function default(): string
    {
        return self::OPEN;
    }

    /**
     * May a sale attach to a session in this state?
     *
     * Only an open one. A movement landing on a closed session would change a
     * figure somebody has already counted and signed for, which is the money
     * equivalent of editing a ledger row.
     */
    public static function acceptsMovements(?string $status): bool
    {
        return $status === self::OPEN;
    }

    public static function isTerminal(?string $status): bool
    {
        return $status === self::CLOSED;
    }

    /**
     * The only transition there is.
     *
     * Written as a function rather than left implicit so that a second one
     * cannot be added without deleting this sentence.
     */
    public static function mayTransition(?string $from, ?string $to): bool
    {
        return $from === self::OPEN && $to === self::CLOSED;
    }
}
