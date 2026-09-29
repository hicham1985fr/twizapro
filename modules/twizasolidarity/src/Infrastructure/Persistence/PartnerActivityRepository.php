<?php
/**
 * TWIZA Solidarity — what was done in a partner's space, for its members
 * (ADR-301).
 *
 * Read from the SSP audit trail, which already records every act in the space
 * with the person who did it. Two kinds of row are left out:
 *   · `context.resolved` — one per page view; a log of page views is noise,
 *   · anything with no partner on it.
 * An employee's act appears as TWIZA's: which employee is TWIZA's own record,
 * the same rule every other section follows.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerActivityRepository
{
    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** @return array<int, array<string, mixed>> */
    public function of(int $idPartner, int $limit = 100): array
    {
        if ($idPartner < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT e.`action`, e.`outcome`, e.`resource_type`, e.`occurred_at`, e.`id_customer`,
                    (e.`id_employee` > 0) AS `by_twiza`,
                    TRIM(CONCAT(COALESCE(c.`firstname`, \'\'), \' \', COALESCE(c.`lastname`, \'\'))) AS `customer_name`
               FROM `' . _DB_PREFIX_ . 'ts_ssp_audit_event` e
               LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = e.`id_customer`
              WHERE e.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND e.`action` NOT IN (\'context.resolved\', \'unknown\')
              ORDER BY e.`occurred_at` DESC, e.`id_ts_ssp_audit_event` DESC
              LIMIT ' . max(1, (int) $limit));

        return is_array($rows) ? $rows : [];
    }

    /**
     * The people who can open this space, by name — the owner decided on
     * 2026-09-29 that members of one partner see each other (ADR-301).
     *
     * @return array<int, array<string, mixed>>
     */
    public function members(int $idPartner): array
    {
        if ($idPartner < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT u.`id_customer`, u.`role`, u.`granted_at`,
                    TRIM(CONCAT(COALESCE(c.`firstname`, \'\'), \' \', COALESCE(c.`lastname`, \'\'))) AS `name`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_user` u
               LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = u.`id_customer`
              WHERE u.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND u.`active` = 1 AND u.`revoked_at` IS NULL
              ORDER BY u.`role` = \'owner\' DESC, u.`granted_at` ASC');

        return is_array($rows) ? $rows : [];
    }
}
