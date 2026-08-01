<?php
/**
 * TWIZA Solidarity — who posted a movement.
 *
 * The ledger records an actor TYPE and an id, never a name. Names change;
 * a display name is resolved at read time from the employee record, so the
 * ledger does not quietly become a stale copy of the staff directory.
 *
 * `customer` is deliberately absent: no customer action reaches the ledger in
 * P5, and a vocabulary entry nothing can produce is an invitation.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Stock;

final class ActorType
{
    /** A logged-in Back Office employee. `actor_id` is required. */
    public const EMPLOYEE = 'employee';

    /** An automated process with no employee session. */
    public const SYSTEM = 'system';

    /** A migration or data-repair run. */
    public const MIGRATION = 'migration';

    /** A verification fixture. Never a real business action. */
    public const FIXTURE = 'fixture';

    /** @return string[] */
    public static function all(): array
    {
        return [self::EMPLOYEE, self::SYSTEM, self::MIGRATION, self::FIXTURE];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    public static function default(): string
    {
        return self::SYSTEM;
    }

    /**
     * Only an employee carries an id.
     *
     * For the other three the id is NULL, not 0 — there is no employee to
     * point at, and a 0 would read as one.
     */
    public static function requiresActorId(?string $type): bool
    {
        return $type === self::EMPLOYEE;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::EMPLOYEE => 'Employee',
            self::SYSTEM => 'System',
            self::MIGRATION => 'Migration',
            self::FIXTURE => 'Fixture',
        ];
    }
}
