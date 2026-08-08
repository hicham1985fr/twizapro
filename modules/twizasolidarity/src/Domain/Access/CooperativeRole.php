<?php
/**
 * TWIZA Solidarity — what a cooperative user is allowed to be.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO ROLES. NEITHER GRANTS A LEDGER OR PUBLICATION WRITE, BECAUSE      │
 * │  SSP-1 HAS NO SUCH CAPABILITY TO GRANT (ADR-204).                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY TWO AND NOT ONE, AND NOT SEVEN
 *
 * One would have been simpler, and was the first draft. It was rejected on
 * evidence rather than taste: `SSP_AUTHORIZATION.md`, accepted in SSP-0,
 * already distinguishes two audiences in its matrix — legal documents and
 * settlement statements are marked *Owner*, everything else *cooperative user*.
 * Shipping one role would have meant either widening that matrix (changing an
 * accepted document) or storing a distinction the code could not express.
 *
 * Seven would have been speculation. There is no accepted requirement for an
 * accounting role, a warehouse role, a kiosk role, a settlement-approval role,
 * a catalogue-administration role or a publication role — and three of those
 * name capabilities the cooperative is forbidden to have at all. A role that
 * grants nothing is a promise the next phase has to keep.
 *
 * WHAT A ROLE IS NOT
 *
 * It is not authorization. Authorization is `CooperativeAccessPolicy`, and it
 * asks two questions in order: *does this actor have a context at all*, and
 * *does this resource belong to that context*. The role only refines the second
 * answer for the small set of resources SSP-0 marked owner-only. A role can
 * never widen a context beyond the cooperative it was resolved for.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Access;

final class CooperativeRole
{
    /** Full access to the cooperative's own scope, including legal documents. */
    public const OWNER = 'owner';

    /** Day-to-day work. Everything except what SSP-0 reserved for the owner. */
    public const OPERATOR = 'operator';

    /** @return string[] */
    public static function all(): array
    {
        return [self::OWNER, self::OPERATOR];
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && in_array($value, self::all(), true);
    }

    /**
     * The role a mapping gets when nobody chose one.
     *
     * The *narrower* of the two, deliberately. A default that grants more than
     * intended is discovered by an auditor; a default that grants less is
     * discovered by the user, immediately, and fixed in a second.
     */
    public static function default(): string
    {
        return self::OPERATOR;
    }

    /**
     * Resources SSP-0 reserved for the owner.
     *
     * Named here rather than scattered, so `SSP_AUTHORIZATION.md` and the code
     * can be compared line by line.
     *
     * @return string[]
     */
    public static function ownerOnlyResources(): array
    {
        return [
            OwnedResource::COOPERATIVE_DOCUMENT,
            OwnedResource::SETTLEMENT,
        ];
    }

    public static function mayReach(string $role, string $resourceType): bool
    {
        if (!self::isValid($role)) {
            return false;
        }

        if ($role === self::OWNER) {
            return true;
        }

        return !in_array($resourceType, self::ownerOnlyResources(), true);
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::OWNER => 'Owner',
            self::OPERATOR => 'Operator',
        ];
    }
}
