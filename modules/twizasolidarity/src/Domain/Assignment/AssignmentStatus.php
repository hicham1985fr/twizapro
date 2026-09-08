<?php
/**
 * TWIZA Solidarity — the life of one seller assignment.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ASSIGNED ≠ ACCEPTED ≠ FULFILLED. THREE FACTS, NEVER COLLAPSED.        │
 * │                                                                        │
 * │  A platform decision that a cooperative should serve a line is not the │
 * │  cooperative agreeing to, and neither is the goods actually moving. A  │
 * │  future reliability measure that could not tell them apart would blame │
 * │  a seller for work they were never told about.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY TWO OF THESE ARE DECLARED BUT UNREACHABLE
 *
 * `accepted` and `declined` are answers only a cooperative can give, and this
 * installation has no seller-facing order surface — P17-D0 §22 keeps it that
 * way. They are declared because the distinction is real and because an
 * assignment log that later has to grow an "accepted" concept would need
 * migrating; they are simply never produced yet.
 *
 * That is the same honesty as `OutcomeIdentity::SCOPE_LINE`: name the fact the
 * domain genuinely has, and record that nothing produces it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Assignment;

final class AssignmentStatus
{
    /**
     * The platform selected this cooperative. Nobody has answered yet.
     *
     * The only status P17-D0 can create, because assignment is a manual
     * employee act and no seller can yet reply to it.
     */
    public const ASSIGNED = 'assigned';

    /** The cooperative agreed. Declared; no surface produces it yet. */
    public const ACCEPTED = 'accepted';

    /** The cooperative refused. Declared; no surface produces it yet. */
    public const DECLINED = 'declined';

    /** The platform withdrew the assignment without replacing it. */
    public const CANCELLED = 'cancelled';

    /**
     * Replaced by a later assignment for the same line.
     *
     * The old row is NOT edited: it is marked superseded and the new one
     * points back at it, so "the work moved from A to B, on this date, by this
     * employee" stays answerable for ever.
     */
    public const SUPERSEDED = 'superseded';

    /** The work was completed under this assignment. */
    public const FULFILLED = 'fulfilled';

    /** @return string[] */
    public static function all(): array
    {
        return [self::ASSIGNED, self::ACCEPTED, self::DECLINED, self::CANCELLED,
            self::SUPERSEDED, self::FULFILLED];
    }

    /**
     * What each state is called, for the person reading the order.
     *
     * The assignment panel printed the stored word — `assigned` — in the
     * column an operator reads first. Two of these states are declared and
     * produced by nothing yet; they are named anyway, so the day a surface
     * produces one it is not the only word on the screen in English.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::ASSIGNED => 'Assigned',
            self::ACCEPTED => 'Accepted by the cooperative',
            self::DECLINED => 'Declined by the cooperative',
            self::CANCELLED => 'Withdrawn by TWIZA',
            self::SUPERSEDED => 'Replaced by a later assignment',
            self::FULFILLED => 'Fulfilled',
        ];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * Statuses that hold the line — at most one per order line at a time.
     *
     * This is the set the database's uniqueness guarantee is built on, so it
     * is the single definition of "active" in the whole module. A second
     * opinion elsewhere would let two assignments both believe they hold the
     * same line.
     */
    public static function isActive(?string $value): bool
    {
        return in_array($value, [self::ASSIGNED, self::ACCEPTED], true);
    }

    /** Statuses no further work can happen under. */
    public static function isTerminal(?string $value): bool
    {
        return in_array($value, [self::DECLINED, self::CANCELLED,
            self::SUPERSEDED, self::FULFILLED], true);
    }

    /**
     * Statuses that prove the cooperative was genuinely INVOLVED.
     *
     * Deliberately broader than "active" and deliberately narrower than
     * "exists". A declined assignment means the seller was asked and said no —
     * they were involved in the conversation and not in the work. A superseded
     * one means they held it for a while.
     *
     * This is a factual question. It never says the seller is RESPONSIBLE for
     * anything; `AttributionPolicy` still decides that, against evidence.
     */
    public static function provesInvolvement(?string $value): bool
    {
        return in_array($value, [self::ASSIGNED, self::ACCEPTED,
            self::SUPERSEDED, self::FULFILLED], true);
    }

    /**
     * May this status be created directly by an assignment action?
     *
     * Only `assigned`. Everything else is reached by a later transition, so a
     * caller cannot post `status=fulfilled` and manufacture a completed job.
     */
    public static function isCreatable(?string $value): bool
    {
        return $value === self::ASSIGNED;
    }

    /**
     * The transitions the domain permits, as (from => [to, …]).
     *
     * Written out rather than computed, because every arrow here is an
     * operational claim about what the shop can really do.
     *
     * @return array<string,string[]>
     */
    public static function transitions(): array
    {
        return [
            self::ASSIGNED => [self::ACCEPTED, self::DECLINED, self::CANCELLED,
                self::SUPERSEDED, self::FULFILLED],
            self::ACCEPTED => [self::CANCELLED, self::SUPERSEDED, self::FULFILLED],
            /* Terminal. A declined or cancelled assignment is not revived; the
               line is assigned again, which is a NEW assignment with its own
               provenance. */
            self::DECLINED => [],
            self::CANCELLED => [],
            self::SUPERSEDED => [],
            self::FULFILLED => [],
        ];
    }

    public static function mayTransition(?string $from, ?string $to): bool
    {
        if (!self::isValid($from) || !self::isValid($to)) {
            return false;
        }

        return in_array($to, self::transitions()[$from] ?? [], true);
    }
}
