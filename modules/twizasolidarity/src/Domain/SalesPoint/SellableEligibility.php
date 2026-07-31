<?php
/**
 * TWIZA Solidarity — operational eligibility for sellable stock.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  DERIVED. NOTHING HERE IS PERSISTED.                                    │
 * │                                                                         │
 * │  There is no `is_sellable` column, and there must never be one          │
 * │  (ADR-035, ADR-040). Sellability is decided by `location_type` and      │
 * │  nothing else. This class answers the *wider* operational question by   │
 * │  combining that type with three facts that are each stored exactly      │
 * │  once, somewhere else.                                                  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Three different questions are easy to confuse, so they are named apart:
 *
 *   1. `LocationType::isSellable($type)`
 *      "Is this *kind* of place one where sellable stock may live?"
 *      Depends on the type alone. Only `sellable` qualifies.
 *
 *   2. `$location['active']`
 *      "Is this particular place currently in use?"
 *      An inactive sellable shelf is still a sellable *kind* of place.
 *
 *   3. `SellableEligibility::isEligible(...)` — this class
 *      "Could sellable stock operationally live here right now?"
 *      Requires (1), (2), and that the owning sales point is itself active
 *      and allowed to hold stock.
 *
 * A fourth question — "is there actually any accepted stock here?" — is
 * **not** answered here and cannot be. P3 stores no quantity at all
 * (ADR-035). That question belongs to P4, which will answer it from the
 * stock ledger, and it must be asked *in addition* to this one, never
 * instead of it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\SalesPoint;

final class SellableEligibility
{
    /** Why a location is not eligible. Message keys, in the admin domain. */
    public const REASON_TYPE = 'The location type is not "sellable".';
    public const REASON_LOCATION_INACTIVE = 'The storage location is not active.';
    public const REASON_POINT_INACTIVE = 'The sales point is not active.';
    public const REASON_POINT_CANNOT_STORE = 'The sales point cannot store stock.';

    /**
     * Every reason this location cannot hold sellable stock right now.
     *
     * All four facts are read from where they are already stored. Nothing is
     * cached, and no result is ever written back.
     *
     * @return string[] empty when the location is eligible
     */
    public static function reasons(
        ?string $locationType,
        bool $locationActive,
        bool $pointActive,
        bool $pointCanStoreStock
    ): array {
        $reasons = [];

        if (!LocationType::isSellable($locationType)) {
            $reasons[] = self::REASON_TYPE;
        }

        if (!$locationActive) {
            $reasons[] = self::REASON_LOCATION_INACTIVE;
        }

        if (!$pointActive) {
            $reasons[] = self::REASON_POINT_INACTIVE;
        }

        if (!$pointCanStoreStock) {
            $reasons[] = self::REASON_POINT_CANNOT_STORE;
        }

        return $reasons;
    }

    /**
     * All four conditions hold.
     *
     * This is **not** "there is stock here". P3 knows nothing about stock.
     */
    public static function isEligible(
        ?string $locationType,
        bool $locationActive,
        bool $pointActive,
        bool $pointCanStoreStock
    ): bool {
        return self::reasons($locationType, $locationActive, $pointActive, $pointCanStoreStock) === [];
    }
}
