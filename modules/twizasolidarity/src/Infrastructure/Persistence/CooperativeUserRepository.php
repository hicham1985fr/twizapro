<?php
/**
 * TWIZA Solidarity — reading and writing cooperative memberships.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  NO METHOD HERE RETURNS A COLLECTION THAT IS NOT SCOPED, EXCEPT THE    │
 * │  ONES WHOSE NAMES SAY SO AND WHICH THE SSP SURFACE MAY NEVER CALL.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The two unscoped readers — `listForAdministration()` and
 * `countAll()` — exist for the back office, which is TWIZA's own surface and
 * is meant to see everything. They are named so that a reviewer can grep for
 * "Administration" and find every place that deliberately steps outside a
 * tenant, and a test asserts the SSP namespace never calls them.
 *
 * WHY THE MEMBERSHIP READ IS BY CUSTOMER AND NOT BY COOPERATIVE
 *
 * Because that is the direction authorization actually runs. The session gives
 * a customer; the question is which cooperative that customer may act for. A
 * lookup keyed by cooperative would need the cooperative first — which is
 * exactly the value a request must never supply.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Access\CooperativeRole;

final class CooperativeUserRepository
{
    public const TABLE = 'ts_cooperative_user';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /* ═══════════════════════ Resolution ═══════════════════════ */

    /**
     * EVERY membership held by one customer — active and revoked alike.
     *
     * Scoped to the customer in SQL, and filtered no further. The active/revoked
     * decision belongs to `MembershipResolution`, and this method used to make
     * it here as well.
     *
     * That duplication was not merely untidy, it was wrong: with the revoked
     * rows excluded in SQL the resolver could never see one, so it could never
     * answer "revoked" and always answered "no membership". A user who had been
     * deliberately cut off and a user who was never a member produced the same
     * message, which is the one distinction a support call turns on. Found by
     * running it against real rows, not by reading it.
     *
     * Returns a list rather than a row on purpose, too. A single-row read would
     * have to pick one when there are two, and picking is precisely the
     * decision nobody has taken (ADR-210).
     *
     * The cooperative's own eligibility is joined here rather than checked
     * later, because "the membership is active" and "the cooperative is
     * approved, verified and active" are two different sentences and the
     * caller needs both to answer honestly.
     *
     * @return array<int, array<string, mixed>>
     */
    public function membershipsForCustomer(int $idCustomer): array
    {
        if ($idCustomer < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT u.`id_ts_cooperative_user`, u.`id_customer`, u.`id_ts_cooperative`,
                    u.`role`, u.`active`, u.`revoked_at`, u.`granted_at`,
                    c.`status` AS `cooperative_status`,
                    c.`verification_status` AS `cooperative_verification`,
                    c.`active` AS `cooperative_active`,
                    c.`code` AS `cooperative_code`
             FROM `' . _DB_PREFIX_ . self::TABLE . '` u
             LEFT JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` c
                 ON c.`id_ts_cooperative` = u.`id_ts_cooperative`
             WHERE u.`id_customer` = ' . (int) $idCustomer . '
             ORDER BY u.`id_ts_cooperative` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The customer's ONE live membership, if they have one.
     *
     * Exists so the back office can say "already linked to X" before it tries
     * to write, instead of surfacing a raw 1062 from the unique index. The
     * index is still the authority — this is the courteous message in front of
     * it, not the check that makes it safe (ADR-211).
     *
     * @return array<string, mixed>|null
     */
    public function activeMembershipOf(int $idCustomer): ?array
    {
        if ($idCustomer < 1) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT u.*, c.`code` AS `cooperative_code`, c.`legal_name` AS `cooperative_name`
             FROM `' . _DB_PREFIX_ . self::TABLE . '` u
             LEFT JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` c
                 ON c.`id_ts_cooperative` = u.`id_ts_cooperative`
             WHERE u.`id_customer` = ' . (int) $idCustomer . '
               AND u.`active` = 1
               AND u.`revoked_at` IS NULL'
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * One membership, addressed by both sides of the pair.
     *
     * Both ids are required. There is no `find(int $id)` that takes the
     * membership's own key alone, because such a method would let a caller
     * reach a row without naming the tenant it belongs to — and a repository
     * that offers an unscoped read will eventually get one.
     *
     * @return array<string, mixed>|null
     */
    public function findForCustomerAndCooperative(int $idCustomer, int $idCooperative): ?array
    {
        if ($idCustomer < 1 || $idCooperative < 1) {
            return null;
        }

        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_customer` = ' . (int) $idCustomer . '
               AND `id_ts_cooperative` = ' . (int) $idCooperative
        );

        return is_array($rows) && $rows !== [] ? $rows[0] : null;
    }

    /**
     * The members of ONE cooperative.
     *
     * `$idCooperative` must be a resolved context's value, never a request
     * value. A zero returns nothing rather than everything.
     *
     * @return array<int, array<string, mixed>>
     */
    public function membersOfCooperative(int $idCooperative, bool $activeOnly = true): array
    {
        if ($idCooperative < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT `id_ts_cooperative_user`, `id_customer`, `id_ts_cooperative`, `role`,
                    `active`, `revoked_at`, `granted_at`, `granted_by_employee`
             FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_ts_cooperative` = ' . (int) $idCooperative
            . ($activeOnly ? ' AND `active` = 1 AND `revoked_at` IS NULL' : '')
            . ' ORDER BY `id_customer` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /* ═══════════════════════ Administration ═══════════════════════ */

    /**
     * Every membership, for the back office.
     *
     * DELIBERATELY UNSCOPED, and named so that is obvious. The back office is
     * TWIZA's surface; a test asserts nothing under `Application\Access` or a
     * front controller calls this.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForAdministration(int $limit = 200): array
    {
        $rows = $this->db->executeS(
            'SELECT u.*, c.`code` AS `cooperative_code`, c.`legal_name` AS `cooperative_name`,
                    c.`status` AS `cooperative_status`, c.`verification_status` AS `cooperative_verification`,
                    c.`active` AS `cooperative_active`
             FROM `' . _DB_PREFIX_ . self::TABLE . '` u
             LEFT JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` c
                 ON c.`id_ts_cooperative` = u.`id_ts_cooperative`
             ORDER BY u.`active` DESC, u.`granted_at` DESC
             LIMIT ' . max(1, min(1000, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    public function countAll(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`');
    }

    public function countActive(): int
    {
        return (int) $this->db->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `active` = 1 AND `revoked_at` IS NULL');
    }

    /**
     * Does this PrestaShop customer exist?
     *
     * Asked before a membership is granted, so a typo produces a refusal at
     * the form rather than a dangling row a diagnostic finds a week later.
     */
    public function customerExists(int $idCustomer): bool
    {
        if ($idCustomer < 1) {
            return false;
        }

        return (bool) $this->db->getValue(
            'SELECT 1 FROM `' . _DB_PREFIX_ . 'customer`
             WHERE `id_customer` = ' . (int) $idCustomer . ' AND `deleted` = 0');
    }

    /* ═══════════════════════ Writing ═══════════════════════ */

    /**
     * Create a membership. Employee-only by construction: `$idEmployee` has no
     * default and the column is NOT NULL, so a grant without one cannot be
     * written even by a caller that forgets.
     *
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        return $this->db->insert(self::TABLE, $data) ? (int) $this->db->Insert_ID() : 0;
    }

    /**
     * Update one membership.
     *
     * `$null_values = true` is not optional and not cosmetic. With PrestaShop's
     * default of false, a `null` becomes `''`, and `''` in a DATETIME column
     * becomes `0000-00-00 00:00:00` — which is not NULL. Restoring a revoked
     * membership therefore left `revoked_at` at the zero date, `revoked_at IS
     * NULL` never matched, and the restored member never resolved again. The
     * grant reported success and the user stayed locked out.
     *
     * Reproduced against the live database before this argument was added, and
     * the same class of defect P4.5 recorded for `production_capacity_quantity`
     * (`offer_intended_null_stored_as_zero`). `access_revocation_state_inconsistent`
     * now reports the shape if it ever reappears.
     *
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool
    {
        if ($id < 1) {
            return false;
        }

        return (bool) $this->db->update(
            self::TABLE, $data, '`id_ts_cooperative_user` = ' . (int) $id, 0, true);
    }

    /* ═══════════════════════ Fixtures ═══════════════════════ */

    /**
     * Remove a membership.
     *
     * FOR FIXTURES ONLY. Operationally a membership is revoked, never deleted:
     * the row is the evidence that access once existed, and deleting it would
     * make an audit trail that references it unreadable.
     */
    public function deleteForFixture(int $id): bool
    {
        if ($id < 1) {
            return false;
        }

        return (bool) $this->db->delete(
            self::TABLE, '`id_ts_cooperative_user` = ' . (int) $id);
    }

    /** @return string[] */
    public static function validRoles(): array
    {
        return CooperativeRole::all();
    }
}
