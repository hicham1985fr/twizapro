<?php
/**
 * TWIZA Solidarity — granting and revoking a cooperative membership.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY METHOD REQUIRES AN EMPLOYEE ID, AND NONE OF THEM DEFAULTS IT.   │
 * │  THERE IS NO CODE PATH THAT GRANTS ACCESS FROM A CUSTOMER SESSION.     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * MAPPING IS EXPLICIT, NEVER INFERRED
 *
 * A membership is created because an employee said so. It is never created
 * because a customer's email matches a cooperative's, or the names look alike,
 * or the phone numbers agree, or the customer once placed an order that
 * touched that cooperative's stock. Every one of those is a plausible
 * heuristic and every one of them is a way for the wrong person to end up
 * inside a cooperative's commercial terms.
 *
 * There is no `inferMembership()`, no `linkByEmail()`, and no import. The only
 * way in is `grant()`, and `grant()` needs an employee.
 *
 * WHY REVOKE DOES NOT DELETE
 *
 * The row is the evidence that access existed between two dates. Deleting it
 * would leave the audit trail pointing at a membership nobody can look up, and
 * "there is no record" would become indistinguishable from "it never
 * happened".
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Access;

use Twiza\Solidarity\Domain\Access\CooperativeRole;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeUserRepository;

final class CooperativeMembershipService
{
    /** @var CooperativeUserRepository */
    private $users;

    /** @var CooperativeRepository */
    private $cooperatives;

    /** @var SspAuditService */
    private $audit;

    /** @var \Db */
    private $db;

    /** @var string */
    private $now;

    public function __construct(
        ?CooperativeUserRepository $users = null,
        ?CooperativeRepository $cooperatives = null,
        ?SspAuditService $audit = null,
        ?\Db $db = null,
        ?string $now = null
    ) {
        $this->users = $users ?: new CooperativeUserRepository();
        $this->cooperatives = $cooperatives ?: new CooperativeRepository();
        $this->audit = $audit ?: new SspAuditService();
        $this->db = $db ?: \Db::getInstance();
        $this->now = $now ?: date('Y-m-d H:i:s');
    }

    /**
     * Give a customer access to a cooperative.
     *
     * Re-granting a revoked membership restores that row rather than inserting
     * a second one, because the unique pair index would refuse the insert and
     * because the history of one relationship belongs in one row.
     *
     * @return array{ok: bool, id: int, error: string}
     */
    public function grant(
        int $idCustomer,
        int $idCooperative,
        string $role,
        int $idEmployee,
        string $note = ''
    ): array {
        if ($idEmployee < 1) {
            return self::fail('A membership can only be granted by a signed-in employee.');
        }

        if ($idCustomer < 1) {
            return self::fail('Choose a customer.');
        }

        if ($idCooperative < 1) {
            return self::fail('Choose a cooperative.');
        }

        if (!CooperativeRole::isValid($role)) {
            return self::fail('Unknown role.');
        }

        if (!$this->users->customerExists($idCustomer)) {
            return self::fail('That customer does not exist, or has been deleted.');
        }

        if ($this->cooperatives->find($idCooperative) === null) {
            return self::fail('That cooperative does not exist.');
        }

        /* One live membership per customer (ADR-211). The unique index is what
           makes this safe; this check is what makes the refusal readable —
           naming the cooperative they are already attached to, so an operator
           knows what to revoke instead of reading a duplicate-key error.

           Checked for a DIFFERENT cooperative only: re-granting the same pair
           is handled below, as a restore. */
        $elsewhere = $this->users->activeMembershipOf($idCustomer);

        if ($elsewhere !== null && (int) $elsewhere['id_ts_cooperative'] !== $idCooperative) {
            return self::fail(sprintf(
                'That customer already has active access to %s (%s). Revoke it first — '
                . 'one customer may act for one cooperative.',
                (string) ($elsewhere['cooperative_name'] ?? 'another cooperative'),
                (string) ($elsewhere['cooperative_code'] ?? '?')
            ));
        }

        $existing = $this->users->findForCustomerAndCooperative($idCustomer, $idCooperative);

        $this->db->execute('START TRANSACTION');

        try {
            if ($existing !== null) {
                $id = (int) $existing['id_ts_cooperative_user'];

                if ((int) $existing['active'] === 1 && $existing['revoked_at'] === null) {
                    $this->db->execute('ROLLBACK');

                    return self::fail('That customer already has access to this cooperative.');
                }

                $ok = $this->users->update($id, [
                    'role' => pSQL($role),
                    'active' => 1,
                    'revoked_at' => null,
                    'revoked_by_employee' => null,
                    'revoke_reason' => '',
                    'granted_by_employee' => $idEmployee,
                    'granted_at' => pSQL($this->now),
                    'note' => pSQL($note),
                    'updated_at' => pSQL($this->now),
                ]);

                $action = SspAuditAction::MEMBERSHIP_RESTORED;
            } else {
                $id = $this->users->insert([
                    'id_customer' => $idCustomer,
                    'id_ts_cooperative' => $idCooperative,
                    'role' => pSQL($role),
                    'active' => 1,
                    'granted_by_employee' => $idEmployee,
                    'granted_at' => pSQL($this->now),
                    'note' => pSQL($note),
                    'created_at' => pSQL($this->now),
                    'updated_at' => pSQL($this->now),
                ]);

                $ok = $id > 0;
                $action = SspAuditAction::MEMBERSHIP_GRANTED;
            }

            if (!$ok) {
                $this->db->execute('ROLLBACK');

                return self::fail('The membership could not be saved.');
            }

            $this->db->execute('COMMIT');
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::fail('The membership could not be saved: ' . $e->getMessage());
        }

        /* Audited after the commit. An audit row for a change that rolled back
           would be a lie, and one written inside the transaction would vanish
           with it — which is worse, because then a failed grant leaves no
           trace that it was attempted. */
        $this->audit->recordMembership($action, $idEmployee, $idCustomer, $idCooperative, $role, $note);

        return ['ok' => true, 'id' => $id, 'error' => ''];
    }

    /**
     * Withdraw access.
     *
     * @return array{ok: bool, id: int, error: string}
     */
    public function revoke(int $idCustomer, int $idCooperative, int $idEmployee, string $reason = ''): array
    {
        if ($idEmployee < 1) {
            return self::fail('A membership can only be revoked by a signed-in employee.');
        }

        $existing = $this->users->findForCustomerAndCooperative($idCustomer, $idCooperative);

        if ($existing === null) {
            return self::fail('There is no such membership.');
        }

        if ((int) $existing['active'] !== 1) {
            return self::fail('That membership is already revoked.');
        }

        $id = (int) $existing['id_ts_cooperative_user'];

        $ok = $this->users->update($id, [
            'active' => 0,
            'revoked_at' => pSQL($this->now),
            'revoked_by_employee' => $idEmployee,
            'revoke_reason' => pSQL($reason),
            'updated_at' => pSQL($this->now),
        ]);

        if (!$ok) {
            return self::fail('The membership could not be revoked.');
        }

        $this->audit->recordMembership(
            SspAuditAction::MEMBERSHIP_REVOKED, $idEmployee, $idCustomer, $idCooperative,
            (string) $existing['role'], $reason);

        return ['ok' => true, 'id' => $id, 'error' => ''];
    }

    /**
     * Change a role on a live membership.
     *
     * @return array{ok: bool, id: int, error: string}
     */
    public function changeRole(int $idCustomer, int $idCooperative, string $role, int $idEmployee): array
    {
        if ($idEmployee < 1) {
            return self::fail('A role can only be changed by a signed-in employee.');
        }

        if (!CooperativeRole::isValid($role)) {
            return self::fail('Unknown role.');
        }

        $existing = $this->users->findForCustomerAndCooperative($idCustomer, $idCooperative);

        if ($existing === null) {
            return self::fail('There is no such membership.');
        }

        if ((int) $existing['active'] !== 1) {
            return self::fail('That membership is revoked. Restore it first.');
        }

        if ((string) $existing['role'] === $role) {
            return self::fail('That is already the role.');
        }

        $id = (int) $existing['id_ts_cooperative_user'];

        if (!$this->users->update($id, ['role' => pSQL($role), 'updated_at' => pSQL($this->now)])) {
            return self::fail('The role could not be changed.');
        }

        $this->audit->recordMembership(
            SspAuditAction::MEMBERSHIP_ROLE_CHANGED, $idEmployee, $idCustomer, $idCooperative, $role,
            'from ' . (string) $existing['role']);

        return ['ok' => true, 'id' => $id, 'error' => ''];
    }

    /** @return array{ok: bool, id: int, error: string} */
    private static function fail(string $message): array
    {
        return ['ok' => false, 'id' => 0, 'error' => $message];
    }
}
