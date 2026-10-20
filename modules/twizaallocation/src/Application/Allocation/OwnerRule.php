<?php
/**
 * TWIZA Allocation — who is « the owner » (ADR-344 step 6, owner 2026-10-20).
 *
 * The owner answered: every account with the SuperAdmin role. So publishing,
 * activating and rolling back a policy, changing where an active policy
 * applies, and changing a factor value an active policy reads, belong to an
 * ACTIVE employee whose profile is PrestaShop's administrator profile
 * (_PS_ADMIN_PROFILE_). Not a list of names kept here: who holds the role is
 * decided where PrestaShop decides it, in « Employés ».
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Application\Allocation;

final class OwnerRule
{
    /** PrestaShop's administrator profile — 1 in every installation (config/defines.inc.php). */
    public static function adminProfile(): int
    {
        return defined('_PS_ADMIN_PROFILE_') ? (int) _PS_ADMIN_PROFILE_ : 1;
    }

    public static function isOwnerProfile(int $idProfile, bool $active): bool
    {
        return $active && $idProfile === self::adminProfile();
    }

    /** @param \Employee|null $employee */
    public static function isOwner($employee): bool
    {
        return $employee instanceof \Employee && (int) $employee->id > 0
            && self::isOwnerProfile((int) $employee->id_profile, (int) $employee->active === 1);
    }
}
