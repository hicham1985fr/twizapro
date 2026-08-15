<?php
/**
 * TWIZA Solidarity — when structured cancellation evidence began to be expected.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  156 CANCELLATIONS HAPPENED BEFORE ANYONE COULD RECORD A REASON.       │
 * │                                                                        │
 * │  Without a boundary they would appear in an operator's queue for ever, │
 * │  unanswerable, and the queue would be ignored within a week — taking   │
 * │  the genuinely answerable new events down with it.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The boundary is a TIMESTAMP, not an order id and not a row count. An id is
 * not reproducible — orders are created and deleted, and "everything above
 * #1406" means something different next month. A timestamp answers the same
 * question the same way for ever, and the answer can be recomputed by anyone
 * from the event's own `date_add`.
 *
 * It lives in configuration rather than in the schema because it is one fact,
 * it has no history, and inventing a table for it would be inventing a
 * migration for it too.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Reason;

final class CaptureActivation
{
    /**
     * The configuration key holding the activation moment.
     *
     * Absent means capture has never been activated, which is a legitimate
     * state and NOT an error: the model then observes nothing as outstanding
     * and asks nobody for anything.
     */
    public const CONFIG_KEY = 'TS_CAPTURE_ACTIVATED_AT';

    public const VERSION = 'p17b1ru-capture-activation-1.0.0';

    /**
     * Is this event inside the governed window?
     *
     * An event is governed when capture was active at the moment it happened.
     * Strictly AFTER, not "at or after": an event recorded in the same second
     * as activation cannot be shown to have happened while operators had the
     * form, and the benefit of that doubt belongs to the operator.
     */
    public static function governs(?string $activatedAt, ?string $eventDate): bool
    {
        if ($activatedAt === null || $activatedAt === '' || $eventDate === null || $eventDate === '') {
            return false;
        }

        $activated = strtotime($activatedAt);
        $happened = strtotime($eventDate);

        if ($activated === false || $happened === false) {
            return false;
        }

        return $happened > $activated;
    }

    /**
     * The opposite, named, because "historical" is a status an operator sees.
     *
     * Deliberately not `!governs()`: an event with an unreadable date is
     * neither governed nor historical, and calling it historical would quietly
     * grandfather a row nobody has examined.
     */
    public static function isHistorical(?string $activatedAt, ?string $eventDate): bool
    {
        if ($activatedAt === null || $activatedAt === '' || $eventDate === null || $eventDate === '') {
            return $eventDate !== null && $eventDate !== '';
        }

        $activated = strtotime($activatedAt);
        $happened = strtotime($eventDate);

        if ($activated === false || $happened === false) {
            return false;
        }

        return $happened <= $activated;
    }

    /** A stored activation moment that PHP can actually read. */
    public static function isValidMoment(?string $activatedAt): bool
    {
        return $activatedAt !== null && $activatedAt !== ''
            && strtotime($activatedAt) !== false;
    }
}
