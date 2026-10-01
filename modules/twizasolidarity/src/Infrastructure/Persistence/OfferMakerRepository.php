<?php
/**
 * TWIZA Solidarity — intermediaries' maker declarations, and the maker an
 * employee records on the offer (ADR-309).
 *
 * The partner's reads carry it in the WHERE clause. Approving writes the
 * offer and closes the declaration in ONE transaction, guarded by the
 * declaration's status — so a maker is never on an offer without the
 * approved declaration it came from.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Offer\MakerDeclaration;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class OfferMakerRepository
{
    public const TABLE = 'ts_offer_maker_declaration';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public function clientKeyUsed(string $key): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `client_key` = \'' . pSQL($key) . '\'') > 0;
    }

    /** @param array<string, mixed> $row validated, the proof already stored */
    public function create(array $row): int
    {
        try {
            $ok = $this->db->insert(self::TABLE, [
                'code' => pSQL('MKR-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)))),
                'id_ts_cooperative' => (int) $row['id_ts_cooperative'],
                'id_ts_cooperative_product_offer' => (int) $row['id_offer'],
                'maker_partner_id' => empty($row['maker_partner_id']) ? null : (int) $row['maker_partner_id'],
                'status' => MakerDeclaration::SUBMITTED,
                'maker_name' => pSQL((string) $row['maker_name']),
                'maker_locality' => $row['maker_locality'] === '' ? null : pSQL((string) $row['maker_locality']),
                'production_type' => pSQL((string) $row['production_type']),
                'note' => $row['note'] === '' ? null : pSQL((string) $row['note']),
                /* No proof for a network producer (ADR-321): NULL, not empty. */
                'proof_stored_name' => (string) $row['proof_stored_name'] === '' ? null : pSQL((string) $row['proof_stored_name']),
                'proof_original_name' => (string) $row['proof_original_name'] === '' ? null : pSQL((string) $row['proof_original_name']),
                'proof_mime_type' => (string) $row['proof_mime_type'] === '' ? null : pSQL((string) $row['proof_mime_type']),
                'proof_size_bytes' => (string) $row['proof_stored_name'] === '' ? null : (int) $row['proof_size_bytes'],
                'proof_sha256' => (string) $row['proof_sha256'] === '' ? null : pSQL((string) $row['proof_sha256']),
                'declared_by_customer' => (int) $row['customer'],
                'declared_at' => date('Y-m-d H:i:s'),
                'client_key' => pSQL((string) $row['client_key']),
            ], true);
        } catch (\Throwable $e) {
            return 0;
        }

        return $ok ? (int) $this->db->Insert_ID() : 0;
    }

    /**
     * The partner's offers, each with the maker on record and its latest
     * declaration.
     *
     * @return array<int, array<string, mixed>>
     */
    public function offersOf(int $idPartner, int $idLang): array
    {
        return $this->rows('SELECT o.`id_ts_cooperative_product_offer` AS `id_offer`, o.`code`, o.`status`,
                    o.`maker_name`, o.`maker_partner_id`, o.`production_type`, o.`maker_verified_at`,
                    COALESCE(pl.`name`, CONCAT(\'#\', o.`id_product`)) AS `product_name`,
                    d.`code` AS `declaration_code`, d.`status` AS `declaration_status`, d.`maker_name` AS `declared_maker`,
                    d.`production_type` AS `declared_type`, d.`declared_at`, d.`review_reason`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
               LEFT JOIN `' . _DB_PREFIX_ . self::TABLE . '` d
                      ON d.`id_ts_offer_maker_declaration` = (SELECT MAX(x.`id_ts_offer_maker_declaration`)
                           FROM `' . _DB_PREFIX_ . self::TABLE . '` x
                          WHERE x.`id_ts_cooperative_product_offer` = o.`id_ts_cooperative_product_offer`)
              WHERE o.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND o.`status` <> \'archived\'
              ORDER BY `product_name` ASC');
    }

    /** Is this offer the partner's own? */
    public function ownsOffer(int $idPartner, int $idOffer): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer . ' AND `id_ts_cooperative` = ' . (int) $idPartner) > 0;
    }

    /** @return array<int, array<string, mixed>> the employee's queue: open first */
    public function queue(int $idLang, int $limit = 200): array
    {
        return $this->rows('SELECT d.*, o.`code` AS `offer_code`, o.`maker_name` AS `current_maker`,
                    (SELECT m.`code` FROM `' . _DB_PREFIX_ . 'ts_cooperative` m WHERE m.`id_ts_cooperative` = d.`maker_partner_id`) AS `maker_partner_code`,
                    COALESCE(pl.`name`, CONCAT(\'#\', o.`id_product`)) AS `product_name`,
                    c.`code` AS `partner_code`, c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(c.`display_name_fallback`), \'\'), c.`legal_name`) AS `partner_name`
               FROM `' . _DB_PREFIX_ . self::TABLE . '` d
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o ON o.`id_ts_cooperative_product_offer` = d.`id_ts_cooperative_product_offer`
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = d.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              ORDER BY d.`status` = \'' . MakerDeclaration::SUBMITTED . '\' DESC, d.`declared_at` DESC
              LIMIT ' . max(1, min(500, $limit)));
    }

    public function openCount(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `status` = \'' . MakerDeclaration::SUBMITTED . '\'');
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` WHERE `id_ts_offer_maker_declaration` = ' . (int) $id);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** Write the maker onto the offer and close the declaration — both, or neither. */
    public function approve(int $id, int $idEmployee): bool
    {
        $declaration = $this->find($id);

        if ($declaration === null) {
            return false;
        }

        $this->db->execute('START TRANSACTION');
        $now = date('Y-m-d H:i:s');

        $this->db->update(self::TABLE, ['status' => MakerDeclaration::APPROVED, 'reviewed_by_employee' => (int) $idEmployee,
            'reviewed_at' => $now], '`id_ts_offer_maker_declaration` = ' . (int) $id . ' AND `status` = \'' . MakerDeclaration::SUBMITTED . '\'', 1);

        if ($this->db->Affected_Rows() !== 1) {
            $this->db->execute('ROLLBACK');

            return false;
        }

        $ok = $this->db->update('ts_cooperative_product_offer', [
            'maker_name' => pSQL((string) $declaration['maker_name']),
            'production_type' => pSQL((string) $declaration['production_type']),
            'maker_partner_id' => empty($declaration['maker_partner_id']) ? null : (int) $declaration['maker_partner_id'],
            'maker_verified_at' => $now,
            'updated_at' => $now,
        ], '`id_ts_cooperative_product_offer` = ' . (int) $declaration['id_ts_cooperative_product_offer']
            . ' AND `id_ts_cooperative` = ' . (int) $declaration['id_ts_cooperative'], 1, true);

        $this->db->execute($ok ? 'COMMIT' : 'ROLLBACK');

        return (bool) $ok;
    }

    public function reject(int $id, int $idEmployee, string $reason): bool
    {
        $this->db->update(self::TABLE, ['status' => MakerDeclaration::REJECTED, 'reviewed_by_employee' => (int) $idEmployee,
            'reviewed_at' => date('Y-m-d H:i:s'), 'review_reason' => pSQL($reason)],
            '`id_ts_offer_maker_declaration` = ' . (int) $id . ' AND `status` = \'' . MakerDeclaration::SUBMITTED . '\'', 1);

        return $this->db->Affected_Rows() === 1;
    }

    /** The maker verified on an offer, or '' — what the approval gate reads. */
    public function verifiedMakerOf(int $idOffer): string
    {
        return (string) $this->db->getValue('SELECT `maker_name` FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
             WHERE `id_ts_cooperative_product_offer` = ' . (int) $idOffer . ' AND `maker_verified_at` IS NOT NULL');
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
