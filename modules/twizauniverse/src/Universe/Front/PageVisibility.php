<?php
/**
 * TWIZA Universe — may a visitor see a univers, region or city page?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  UNPUBLISHED, NOT DELETED (owner, 2026-10-12: « أعيد صفحة عوالم كما    │
 * │  كانت سابقا مع الحفاظ على ما وصلنا إليه في الصفحة الجديدة في صفحة غير │
 * │  منشورة »).                                                            │
 * │                                                                        │
 * │  « Nos univers » is the category page again (194 and its five rug      │
 * │  univers). The pages built since — each univers (/univers/{code}), each│
 * │  region (/region/…) and city (/ville/…) — stay as they are, but answer │
 * │  404 to a visitor while TS_UNIVERSE_PAGES_PUBLIC is 0. An employee     │
 * │  logged into the back office still sees them, the way PrestaShop lets  │
 * │  one through maintenance mode: the encrypted psAdmin cookie.           │
 * │  The index /univers stays open, without a menu link (owner's choice).  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Unset means public: a shop that never chose keeps what it had.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Universe\Universe\Front;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PageVisibility
{
    public const CFG = 'TS_UNIVERSE_PAGES_PUBLIC';

    public static function isPublic(): bool
    {
        $value = \Configuration::get(self::CFG);

        return $value === false || $value === null || $value === '' || (string) $value === '1';
    }

    /** An employee logged into the back office, active. */
    public static function employeeIsLooking(): bool
    {
        try {
            $id = (int) (new \Cookie('psAdmin'))->id_employee;
        } catch (\Throwable $e) {
            return false;
        }

        if ($id < 1) {
            return false;
        }

        $employee = new \Employee($id);

        return \Validate::isLoadedObject($employee) && (int) $employee->active === 1;
    }

    /** Should this request get a 404 because the pages are unpublished? */
    public static function hiddenFromThisVisitor(): bool
    {
        return !self::isPublic() && !self::employeeIsLooking();
    }
}
