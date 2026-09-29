<?php
/**
 * TWIZA Solidarity — what a partner declares about itself (ADR-301).
 *
 * APPEND-ONLY. A newer declaration supersedes an older one by being newer;
 * nothing is updated or deleted, so « what did this partner declare, and
 * when » always has its whole answer.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerDeclarationRepository
{
    public const TABLE = 'ts_partner_declaration';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public function record(int $idPartner, string $type, bool $hasConflict, string $statement, int $idCustomer): int
    {
        $ok = $this->db->insert(self::TABLE, [
            'id_ts_cooperative' => $idPartner,
            'declaration_type' => pSQL($type),
            'has_conflict' => $hasConflict ? 1 : 0,
            'statement' => $statement === '' ? null : pSQL($statement, true),
            'declared_by_customer' => $idCustomer,
            'declared_at' => date('Y-m-d H:i:s'),
        ], true);

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    /** @return array<int, array<string, mixed>> the partner's own, newest first */
    public function historyOf(int $idPartner, int $limit = 20): array
    {
        if ($idPartner < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT d.*, TRIM(CONCAT(COALESCE(c.`firstname`, \'\'), \' \', COALESCE(c.`lastname`, \'\'))) AS `declared_by_name`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` d
               LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = d.`declared_by_customer`
              WHERE d.`id_ts_cooperative` = ' . (int) $idPartner . '
              ORDER BY d.`declared_at` DESC, d.`id_ts_partner_declaration` DESC
              LIMIT ' . max(1, (int) $limit));

        return is_array($rows) ? $rows : [];
    }

    /** @return array<int, array<string, mixed>> every partner's latest, for TWIZA */
    public function recent(int $idLang, int $limit = 100): array
    {
        $rows = $this->db->executeS(
            'SELECT d.*, c.`code` AS `partner_code`, c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS `partner_name`,
                    TRIM(CONCAT(COALESCE(cu.`firstname`, \'\'), \' \', COALESCE(cu.`lastname`, \'\'))) AS `declared_by_name`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` d
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = d.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative` AND cl.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'customer` cu ON cu.`id_customer` = d.`declared_by_customer`
              ORDER BY d.`has_conflict` DESC, d.`declared_at` DESC
              LIMIT ' . max(1, (int) $limit));

        return is_array($rows) ? $rows : [];
    }
}
