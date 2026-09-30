<?php
/**
 * TWIZA Solidarity — an agrégateur's network of producers (ADR-308).
 *
 * A link is written by an employee accepting a producer file, and ended by an
 * employee with a reason; the partner reads, never writes. One ACTIVE link per
 * (agrégateur, producer): the generated `active_key` refuses a second.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerNetworkRepository
{
    public const TABLE = 'ts_partner_network';
    public const ACTIVE = 'active';
    public const ENDED = 'ended';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public function isLinked(int $idAggregator, int $idProducer): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `id_aggregator` = ' . (int) $idAggregator . ' AND `id_producer` = ' . (int) $idProducer . '
               AND `status` = \'' . self::ACTIVE . '\'') > 0;
    }

    public function link(int $idAggregator, int $idProducer, int $idFile, int $idEmployee): int
    {
        try {
            $ok = $this->db->insert(self::TABLE, [
                'id_aggregator' => (int) $idAggregator,
                'id_producer' => (int) $idProducer,
                'status' => self::ACTIVE,
                'id_ts_referral_submission' => $idFile > 0 ? (int) $idFile : null,
                'linked_by_employee' => (int) $idEmployee,
                'linked_at' => date('Y-m-d H:i:s'),
            ], true);
        } catch (\Throwable $e) {
            return 0;
        }

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    public function end(int $idLink, int $idEmployee, string $reason): bool
    {
        $this->db->update(self::TABLE, [
            'status' => self::ENDED,
            'ended_by_employee' => (int) $idEmployee,
            'ended_at' => date('Y-m-d H:i:s'),
            'end_reason' => pSQL($reason),
        ], '`id_ts_partner_network` = ' . (int) $idLink . ' AND `status` = \'' . self::ACTIVE . '\'', 1, true);

        return $this->db->Affected_Rows() === 1;
    }

    /** @return array<string, mixed>|null */
    public function find(int $idLink): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_ts_partner_network` = ' . (int) $idLink);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * One agrégateur's producers, active first, with what the partner may
     * read of each: name, kind, verification, whether it is on sale — never
     * its prices, terms or stock.
     *
     * @return array<int, array<string, mixed>>
     */
    public function networkOf(int $idAggregator, int $idLang): array
    {
        return $this->rows($this->select($idLang) . '
              WHERE n.`id_aggregator` = ' . (int) $idAggregator . '
              ORDER BY n.`status` = \'' . self::ACTIVE . '\' DESC, `name` ASC');
    }

    /** @return array<int, array<string, mixed>> every link, for the employee */
    public function all(int $idLang, int $limit = 300): array
    {
        return $this->rows($this->select($idLang) . '
              ORDER BY n.`status` = \'' . self::ACTIVE . '\' DESC, `aggregator_name` ASC, `name` ASC
              LIMIT ' . max(1, min(1000, $limit)));
    }

    private function select(int $idLang): string
    {
        return 'SELECT n.`id_ts_partner_network`, n.`id_aggregator`, n.`id_producer`, n.`status`, n.`linked_at`,
                       n.`ended_at`, n.`end_reason`,
                       p.`code`, p.`partner_kind`, p.`verification_status`, p.`active`,
                       COALESCE(NULLIF(TRIM(pl.`display_name`), \'\'), p.`legal_name`) AS `name`,
                       COALESCE(NULLIF(TRIM(a.`display_name_fallback`), \'\'), a.`legal_name`) AS `aggregator_name`,
                       a.`code` AS `aggregator_code`,
                       (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
                         WHERE o.`id_ts_cooperative` = p.`id_ts_cooperative` AND o.`status` = \'approved\' AND o.`active` = 1) AS `approved_offers`
                  FROM `' . _DB_PREFIX_ . self::TABLE . '` n
                  JOIN `' . _DB_PREFIX_ . 'ts_cooperative` p ON p.`id_ts_cooperative` = n.`id_producer`
                  JOIN `' . _DB_PREFIX_ . 'ts_cooperative` a ON a.`id_ts_cooperative` = n.`id_aggregator`
                  LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` pl
                         ON pl.`id_ts_cooperative` = p.`id_ts_cooperative` AND pl.`id_lang` = ' . (int) $idLang;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
