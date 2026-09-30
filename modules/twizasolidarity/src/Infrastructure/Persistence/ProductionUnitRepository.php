<?php
/**
 * TWIZA Solidarity — a production unit's workshop declarations and floor
 * price proposals (ADR-314).
 *
 * A partner's reads carry it in the WHERE clause. Every decision is guarded
 * by the status it was read in. Applying a floor writes the offer and closes
 * the proposal in one transaction, or does neither.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\ProductionUnit\ProductionUnitRules as R;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProductionUnitRepository
{
    public const WORKSHOPS = 'ts_partner_workplace_declaration';
    public const FLOORS = 'ts_offer_floor_declaration';

    /** create*() answer these instead of an id */
    public const LIVE_ALREADY = -1;
    public const CLIENT_KEY_USED = -2;

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    public function clientKeyUsed(string $key): bool
    {
        return (int) $this->db->getValue('SELECT
              (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::WORKSHOPS . '` WHERE `client_key` = \'' . pSQL($key) . '\')
            + (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::FLOORS . '` WHERE `client_key` = \'' . pSQL($key) . '\')') > 0;
    }

    /* ═══════════════════════════ the workshop ═══════════════════════════ */

    /** @param array<string, mixed> $w validated */
    public function createWorkshop(array $w): int
    {
        return $this->insert(self::WORKSHOPS, 'WSH', 'uq_ts_workshop_live', [
            'id_ts_cooperative' => (int) $w['id_ts_cooperative'],
            'status' => R::SUBMITTED,
            'locality' => pSQL((string) $w['locality']),
            'premises' => pSQL((string) $w['premises']),
            'surface_m2' => (string) $w['surface'] === '' ? null : (int) $w['surface'],
            'equipment' => pSQL((string) $w['equipment']),
            'people_total' => (int) $w['people'],
            'people_women' => (string) $w['women'] === '' ? null : (int) $w['women'],
            'processes' => (string) $w['processes'] === '' ? null : pSQL((string) $w['processes']),
            'declared_by_customer' => (int) $w['customer'],
            'declared_at' => date('Y-m-d H:i:s'),
            'client_key' => pSQL((string) $w['client_key']),
        ]);
    }

    /** @return array<int, array<string, mixed>> one partner's workshop declarations, newest first */
    public function workshopsOf(int $idPartner, int $limit = 20): array
    {
        return $this->rows('SELECT * FROM `' . _DB_PREFIX_ . self::WORKSHOPS . '`
             WHERE `id_ts_cooperative` = ' . (int) $idPartner . '
             ORDER BY `declared_at` DESC, `id_ts_partner_workplace_declaration` DESC LIMIT ' . max(1, min(100, $limit)));
    }

    /** @return array<string, mixed>|null the workshop TWIZA relies on: the latest one it checked */
    public function verifiedWorkshopOf(int $idPartner): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::WORKSHOPS . '`
             WHERE `id_ts_cooperative` = ' . (int) $idPartner . ' AND `status` = \'' . R::VERIFIED . '\'
             ORDER BY `reviewed_at` DESC, `id_ts_partner_workplace_declaration` DESC');

        return is_array($row) && $row !== [] ? $row : null;
    }

    /* ═══════════════════════════ the floor ═════════════════════════════ */

    /** @param array<string, mixed> $f validated; floor '' asks for none */
    public function createFloor(array $f): int
    {
        return $this->insert(self::FLOORS, 'FLR', 'uq_ts_offer_floor_live', [
            'id_ts_cooperative' => (int) $f['id_ts_cooperative'],
            'id_ts_cooperative_product_offer' => (int) $f['id_offer'],
            'status' => R::SUBMITTED,
            'floor_price' => (string) $f['floor'] === '' ? null : pSQL((string) $f['floor']),
            'note' => (string) $f['note'] === '' ? null : pSQL((string) $f['note']),
            'declared_by_customer' => (int) $f['customer'],
            'declared_at' => date('Y-m-d H:i:s'),
            'client_key' => pSQL((string) $f['client_key']),
        ]);
    }

    /**
     * The partner's APPROVED offers, each with its price, the floor in force
     * and its latest proposal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function floorsOf(int $idPartner, int $idLang): array
    {
        return $this->rows('SELECT o.`id_ts_cooperative_product_offer` AS `id_offer`, o.`code`, o.`purchase_price`,
                    o.`minimum_accepted_price`, o.`currency_iso`,
                    COALESCE(pl.`name`, CONCAT(\'#\', o.`id_product`)) AS `product_name`,
                    d.`id_ts_offer_floor_declaration` AS `declaration_id`, d.`code` AS `declaration_code`,
                    d.`status` AS `declaration_status`, d.`floor_price` AS `declared_floor`, d.`declared_at`, d.`review_reason`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
               LEFT JOIN `' . _DB_PREFIX_ . self::FLOORS . '` d
                      ON d.`id_ts_offer_floor_declaration` = (SELECT MAX(x.`id_ts_offer_floor_declaration`)
                           FROM `' . _DB_PREFIX_ . self::FLOORS . '` x
                          WHERE x.`id_ts_cooperative_product_offer` = o.`id_ts_cooperative_product_offer`)
              WHERE o.`id_ts_cooperative` = ' . (int) $idPartner . '
                AND o.`status` = \'' . OfferStatus::APPROVED . '\'
              ORDER BY `product_name` ASC');
    }

    /* ═══════════════════════════ the employee ══════════════════════════ */

    /** @return array<int, array<string, mixed>> workshop declarations: waiting first, then the latest */
    public function workshopQueue(int $limit = 200): array
    {
        return $this->rows('SELECT d.*, c.`code` AS `partner_code`,
                    COALESCE(NULLIF(TRIM(c.`display_name_fallback`), \'\'), c.`legal_name`) AS `partner_name`
               FROM `' . _DB_PREFIX_ . self::WORKSHOPS . '` d
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = d.`id_ts_cooperative`
              ORDER BY d.`status` = \'' . R::SUBMITTED . '\' DESC, d.`declared_at` DESC
              LIMIT ' . max(1, min(500, $limit)));
    }

    /** @return array<int, array<string, mixed>> floor proposals: waiting first, then the latest */
    public function floorQueue(int $idLang, int $limit = 200): array
    {
        return $this->rows('SELECT d.*, o.`code` AS `offer_code`, o.`purchase_price`, o.`minimum_accepted_price` AS `floor_now`,
                    COALESCE(pl.`name`, CONCAT(\'#\', o.`id_product`)) AS `product_name`,
                    c.`code` AS `partner_code`,
                    COALESCE(NULLIF(TRIM(c.`display_name_fallback`), \'\'), c.`legal_name`) AS `partner_name`
               FROM `' . _DB_PREFIX_ . self::FLOORS . '` d
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o ON o.`id_ts_cooperative_product_offer` = d.`id_ts_cooperative_product_offer`
               JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = d.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                      ON pl.`id_product` = o.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
                     AND pl.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
              ORDER BY d.`status` = \'' . R::SUBMITTED . '\' DESC, d.`declared_at` DESC
              LIMIT ' . max(1, min(500, $limit)));
    }

    public function openCount(): int
    {
        return (int) $this->db->getValue('SELECT
              (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::WORKSHOPS . '` WHERE `status` = \'' . R::SUBMITTED . '\')
            + (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::FLOORS . '` WHERE `status` = \'' . R::SUBMITTED . '\')');
    }

    /** @return array<string, mixed>|null */
    public function find(string $table, int $id): ?array
    {
        $key = $table === self::WORKSHOPS ? 'id_ts_partner_workplace_declaration' : 'id_ts_offer_floor_declaration';
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . ($table === self::WORKSHOPS ? self::WORKSHOPS : self::FLOORS) . '`
             WHERE `' . $key . '` = ' . (int) $id);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * Close a declaration from `submitted`, guarded by that status (and, for
     * the partner's own withdrawal, by its owner).
     */
    public function close(string $table, int $id, string $to, int $idEmployee, string $reason, int $idPartner = 0): bool
    {
        $key = $table === self::WORKSHOPS ? 'id_ts_partner_workplace_declaration' : 'id_ts_offer_floor_declaration';
        $set = ['status' => pSQL($to)];

        if ($idEmployee > 0) {
            $set += ['reviewed_by_employee' => (int) $idEmployee, 'reviewed_at' => date('Y-m-d H:i:s'),
                'review_reason' => $reason === '' ? null : pSQL($reason)];
        }

        $this->db->update($table === self::WORKSHOPS ? self::WORKSHOPS : self::FLOORS, $set,
            '`' . $key . '` = ' . (int) $id . ' AND `status` = \'' . R::SUBMITTED . '\''
            . ($idPartner > 0 ? ' AND `id_ts_cooperative` = ' . (int) $idPartner : ''), 1, true);

        return $this->db->Affected_Rows() === 1;
    }

    /**
     * Write the floor onto the offer and close the proposal — both, or
     * neither. The offer is locked first, and the proposal refused when the
     * price in force is BELOW the proposed floor: that is a price revision.
     *
     * @return string '' when applied, else why not: 'decided', 'below', 'offer'
     */
    public function applyFloor(int $id, int $idEmployee, string $note): string
    {
        $row = $this->find(self::FLOORS, $id);

        if ($row === null || (string) $row['status'] !== R::SUBMITTED) {
            return 'decided';
        }

        $this->db->execute('START TRANSACTION');

        try {
            /* executeS, not getRow: getRow appends « LIMIT 1 » AFTER « FOR UPDATE »,
               which MySQL refuses — found by the first demo apply. */
            $locked = $this->db->executeS('SELECT `purchase_price`, `minimum_accepted_price`, `status`
                 FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
                 WHERE `id_ts_cooperative_product_offer` = ' . (int) $row['id_ts_cooperative_product_offer'] . '
                   AND `id_ts_cooperative` = ' . (int) $row['id_ts_cooperative'] . ' LIMIT 1 FOR UPDATE');
            $offer = is_array($locked) ? ($locked[0] ?? null) : null;

            if (!is_array($offer) || $offer === [] || (string) $offer['status'] !== OfferStatus::APPROVED) {
                $this->db->execute('ROLLBACK');

                return 'offer';
            }

            $floor = $row['floor_price'];

            if ($floor !== null && \Twiza\Solidarity\Domain\Offer\ProducerPriceFloor::refuse((string) $offer['purchase_price'], (string) $floor) !== '') {
                $this->db->execute('ROLLBACK');

                return 'below';
            }

            $now = date('Y-m-d H:i:s');
            $this->db->update(self::FLOORS, [
                'status' => R::APPLIED,
                'floor_before' => $offer['minimum_accepted_price'] === null ? null : pSQL((string) $offer['minimum_accepted_price']),
                'reviewed_by_employee' => (int) $idEmployee,
                'reviewed_at' => $now,
                'review_reason' => $note === '' ? null : pSQL($note),
            ], '`id_ts_offer_floor_declaration` = ' . (int) $id . ' AND `status` = \'' . R::SUBMITTED . '\'', 1, true);

            if ($this->db->Affected_Rows() !== 1) {
                $this->db->execute('ROLLBACK');

                return 'decided';
            }

            $ok = $this->db->update('ts_cooperative_product_offer', [
                'minimum_accepted_price' => $floor === null ? null : pSQL((string) $floor),
                'updated_at' => $now,
            ], '`id_ts_cooperative_product_offer` = ' . (int) $row['id_ts_cooperative_product_offer'], 1, true);

            $this->db->execute($ok ? 'COMMIT' : 'ROLLBACK');

            return $ok ? '' : 'offer';
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return 'offer';
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function insert(string $table, string $prefix, string $liveIndex, array $row): int
    {
        $row['code'] = pSQL($prefix . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3))));

        try {
            $ok = $this->db->insert($table, $row, true);
        } catch (\Throwable $e) {
            return $this->duplicateAnswer($e->getMessage(), $liveIndex);
        }

        if ($ok === false) {
            return $this->duplicateAnswer((string) $this->db->getMsgError(), $liveIndex);
        }

        return (int) $this->db->Insert_ID();
    }

    private function duplicateAnswer(string $message, string $liveIndex): int
    {
        if (stripos($message, $liveIndex) !== false) {
            return self::LIVE_ALREADY;
        }

        if (stripos($message, '_client') !== false) {
            return self::CLIENT_KEY_USED;
        }

        return 0;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
