<?php
/**
 * TWIZA Solidarity — integrity of the SSP access model.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. SELECT ONLY. NOTHING HERE REPAIRS ANYTHING, AND   │
 * │  NO CALLER IS OFFERED AN AUTO-FIX.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Eight checks, and each one corresponds to a state that would be operationally
 * wrong rather than merely untidy. The temptation with a new subsystem is to
 * add a check per column; that inflates the count and teaches operators to
 * ignore the screen.
 *
 * The one to read first is `access_customer_multiple_active_memberships`. It
 * cannot happen through the back office, which refuses a second grant — but it
 * can happen through a direct database edit, and if it ever does, those
 * customers silently lose access, because the resolver refuses an ambiguous
 * customer rather than choosing (ADR-210). A refusal nobody can see is a
 * support ticket nobody can answer.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Access\CooperativeRole;
use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;

final class AccessIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        if (!$this->tableExists(CooperativeUserRepository::TABLE)) {
            /* Before the schema-17 upgrade there is nothing to check, and
               reporting eight zeroes would suggest there was. */
            return [];
        }

        return [
            $this->customerMissing(),
            $this->cooperativeMissing(),
            $this->invalidRole(),
            $this->multipleActiveMemberships(),
            $this->activeMembershipToIneligibleCooperative(),
            $this->revokedButStillActive(),
            $this->grantWithoutEmployee(),
            $this->auditEventsWithUnknownAction(),
        ];
    }

    /* ═══════════════════════ The checks ═══════════════════════ */

    /** A membership pointing at a customer PrestaShop no longer has. */
    private function customerMissing(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '` u
                 LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = u.`id_customer`
                 WHERE c.`id_customer` IS NULL OR c.`deleted` = 1';

        return $this->result(
            'access_customer_missing', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT u.`id_ts_cooperative_user` ' . $from . ' ORDER BY u.`id_ts_cooperative_user`'
        );
    }

    /** A membership pointing at a cooperative that no longer exists. */
    private function cooperativeMissing(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '` u
                 LEFT JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` t
                     ON t.`id_ts_cooperative` = u.`id_ts_cooperative`
                 WHERE t.`id_ts_cooperative` IS NULL';

        return $this->result(
            'access_cooperative_missing', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT u.`id_ts_cooperative_user` ' . $from . ' ORDER BY u.`id_ts_cooperative_user`'
        );
    }

    /** A role this version of the code does not know. Such a row resolves to nothing. */
    private function invalidRole(): array
    {
        $roles = implode(',', array_map(static function (string $r): string {
            return '"' . pSQL($r) . '"';
        }, CooperativeRole::all()));

        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
                 WHERE `role` NOT IN (' . $roles . ')';

        return $this->result(
            'access_invalid_role', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_cooperative_user` ' . $from . ' ORDER BY `id_ts_cooperative_user`'
        );
    }

    /**
     * A customer holding more than one active membership.
     *
     * Every one of these customers currently gets NO context at all, because
     * the resolver refuses rather than guessing. Reported as an error for that
     * reason: it is not an inconsistency to tidy up later, it is people locked
     * out right now.
     */
    private function multipleActiveMemberships(): array
    {
        $inner = 'SELECT `id_customer` FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
                  WHERE `active` = 1 AND `revoked_at` IS NULL
                  GROUP BY `id_customer` HAVING COUNT(*) > 1';

        return $this->result(
            'access_customer_multiple_active_memberships', self::SEVERITY_ERROR,
            'SELECT COUNT(*) FROM (' . $inner . ') AS ambiguous',
            'SELECT `id_customer` FROM (' . $inner . ') AS ambiguous ORDER BY `id_customer`'
        );
    }

    /**
     * An active membership to a cooperative that is not approved, verified and
     * active.
     *
     * A warning, not an error: suspending a cooperative is a legitimate act and
     * the resolver already refuses these. It is reported so that "why can they
     * not log in" has a visible answer.
     */
    private function activeMembershipToIneligibleCooperative(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '` u
                 INNER JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` t
                     ON t.`id_ts_cooperative` = u.`id_ts_cooperative`
                 WHERE u.`active` = 1 AND u.`revoked_at` IS NULL
                   AND (t.`active` <> 1
                        OR t.`status` <> "' . pSQL(CooperativeStatus::APPROVED) . '"
                        OR t.`verification_status` <> "' . pSQL(VerificationStatus::VERIFIED) . '")';

        return $this->result(
            'access_active_membership_ineligible_cooperative', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT u.`id_ts_cooperative_user` ' . $from . ' ORDER BY u.`id_ts_cooperative_user`'
        );
    }

    /**
     * The two revocation fields disagreeing.
     *
     * `active = 1` with a `revoked_at`, or `active = 0` without one. Either way
     * the row is telling two stories, and the resolver reads both fields — so
     * the safe one wins and the other becomes invisible.
     */
    private function revokedButStillActive(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
                 WHERE (`active` = 1 AND `revoked_at` IS NOT NULL)
                    OR (`active` = 0 AND `revoked_at` IS NULL)';

        return $this->result(
            'access_revocation_state_inconsistent', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_cooperative_user` ' . $from . ' ORDER BY `id_ts_cooperative_user`'
        );
    }

    /**
     * A membership with no employee behind it.
     *
     * The column is NOT NULL, so this can only be a zero — which would mean a
     * row arrived by some path other than `CooperativeMembershipService`. That
     * is the single most security-relevant thing this file can find.
     */
    private function grantWithoutEmployee(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
                 WHERE `granted_by_employee` = 0';

        return $this->result(
            'access_grant_without_employee', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_cooperative_user` ' . $from . ' ORDER BY `id_ts_cooperative_user`'
        );
    }

    /**
     * Audit rows whose action this version does not recognise.
     *
     * Either a downgrade, or something wrote to the table that is not the
     * audit service.
     */
    private function auditEventsWithUnknownAction(): array
    {
        if (!$this->tableExists(SspAuditRepository::TABLE)) {
            return $this->empty('access_audit_unknown_action', self::SEVERITY_WARNING);
        }

        $actions = implode(',', array_map(static function (string $a): string {
            return '"' . pSQL($a) . '"';
        }, \Twiza\Solidarity\Domain\Access\SspAuditAction::all()));

        $from = 'FROM `' . _DB_PREFIX_ . SspAuditRepository::TABLE . '`
                 WHERE `action` NOT IN (' . $actions . ')';

        return $this->result(
            'access_audit_unknown_action', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_ssp_audit_event` ' . $from . ' ORDER BY `id_ts_ssp_audit_event`'
        );
    }

    /* ═══════════════════════ Helpers ═══════════════════════ */

    private function tableExists(string $tableWithoutPrefix): bool
    {
        return (bool) $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $tableWithoutPrefix) . '\'');
    }

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    private function result(string $key, string $severity, string $countSql, string $sampleSql): array
    {
        $count = (int) $this->db->getValue($countSql);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS($sampleSql . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(
                    static function (array $row) {
                        return (string) reset($row);
                    },
                    $rows
                ));
            }
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsCooperativeUsers',
        ];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function empty(string $key, string $severity): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => 0,
            'sample' => '',
            'target' => 'AdminTsCooperativeUsers',
        ];
    }
}
