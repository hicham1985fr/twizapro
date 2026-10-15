<?php
/**
 * TWIZA Solidarity — producers' specialities: what may be named, what was
 * declared, what counts (ADR-318).
 *
 * A speciality names a catalogue category that is ACTIVE and has no active
 * child — the finest the catalogue offers; a parent would cover everything
 * under it and match nothing more precisely. The list that counts is
 * `ts_cooperative_category`; only an employee's approval writes it, together
 * with closing the declaration, or neither.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Speciality\SpecialityRules as R;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SpecialityRepository
{
    public const DECLARATIONS = 'ts_speciality_declaration';
    public const HELD = 'ts_cooperative_category';

    public const LIVE_ALREADY = -1;
    public const CLIENT_KEY_USED = -2;

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * The categories a speciality may name, grouped by their TRADE.
     *
     * A speciality is a trade, or a kind of work inside one: the active leaf
     * categories under the shop root's active children (the trades, ADR-334),
     * a trade with no sub-category being its own leaf. Two branches under the
     * root are not trades and are left out (owner, 2026-10-15): the univers
     * (`TS_UNIVERSE_ROOT_CATEGORY`) and the commercial families with their
     * collections and shelves (`TS_TAG_ROOT_CATEGORY`) — they listed « Hicham
     * Test », « TWIZA Gift » and every trade's name a second time. Before,
     * this was every active leaf of the whole tree.
     *
     * @return array<int, array{id: int, name: string, parent: string}> parent = the trade's name
     */
    public function selectable(int $idLang): array
    {
        $shop = (int) \Context::getContext()->shop->id;
        $root = (int) \Configuration::get('PS_HOME_CATEGORY');
        $notTrades = array_values(array_filter([
            (int) \Configuration::get('TS_TAG_ROOT_CATEGORY'),
            (int) \Configuration::get('TS_UNIVERSE_ROOT_CATEGORY'),
        ]));
        $rows = (array) $this->db->executeS('SELECT c.`id_category` AS `id`, l.`name`, tl.`name` AS `trade`
               FROM `' . _DB_PREFIX_ . 'category` t
               JOIN `' . _DB_PREFIX_ . 'category_lang` tl ON tl.`id_category` = t.`id_category` AND tl.`id_lang` = ' . (int) $idLang . ' AND tl.`id_shop` = ' . $shop . '
               JOIN `' . _DB_PREFIX_ . 'category` c ON c.`nleft` BETWEEN t.`nleft` AND t.`nright`
               JOIN `' . _DB_PREFIX_ . 'category_lang` l ON l.`id_category` = c.`id_category` AND l.`id_lang` = ' . (int) $idLang . ' AND l.`id_shop` = ' . $shop . '
              WHERE t.`id_parent` = ' . $root . ' AND t.`active` = 1'
                . ($notTrades !== [] ? ' AND t.`id_category` NOT IN (' . implode(',', $notTrades) . ')' : '') . '
                AND c.`active` = 1
                AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . 'category` k WHERE k.`id_parent` = c.`id_category` AND k.`active` = 1)
              ORDER BY t.`position` ASC, t.`id_category` ASC, l.`name` ASC');

        return array_map(static function (array $r): array {
            return ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'parent' => (string) $r['trade']];
        }, $rows);
    }

    /** @return int[] a partner's APPROVED specialities */
    public function heldBy(int $idPartner): array
    {
        return array_map('intval', array_column((array) $this->db->executeS('SELECT `id_category` FROM `' . _DB_PREFIX_ . self::HELD . '`
             WHERE `id_ts_cooperative` = ' . (int) $idPartner . ' ORDER BY `id_category`'), 'id_category'));
    }

    /**
     * ADR-319 — specialities SUGGESTED from what the partner already offers:
     * the selectable categories its offered products sit in, that it does
     * not hold and has no declaration waiting for, with how many of its
     * products are in each. A suggestion only: the producer declares it,
     * TWIZA approves it (ADR-318).
     *
     * @return array<int, array{id: int, products: int}>
     */
    public function suggestedFor(int $idPartner, int $idLang): array
    {
        $selectable = array_column($this->selectable($idLang), 'id');

        if ($selectable === []) {
            return [];
        }

        $rows = (array) $this->db->executeS('SELECT cp.`id_category` AS `id`, COUNT(DISTINCT o.`id_product`) AS `products`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               JOIN `' . _DB_PREFIX_ . 'category_product` cp ON cp.`id_product` = o.`id_product`
              WHERE o.`id_ts_cooperative` = ' . (int) $idPartner . ' AND o.`status` <> \'archived\'
                AND cp.`id_category` IN (' . implode(',', array_map('intval', $selectable)) . ')
                AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . self::HELD . '` h
                                 WHERE h.`id_ts_cooperative` = o.`id_ts_cooperative` AND h.`id_category` = cp.`id_category`)
                AND NOT EXISTS (SELECT 1 FROM `' . _DB_PREFIX_ . self::DECLARATIONS . '` d
                                 WHERE d.`id_ts_cooperative` = o.`id_ts_cooperative` AND d.`id_category` = cp.`id_category`
                                   AND d.`status` = \'' . R::SUBMITTED . '\')
              GROUP BY cp.`id_category`
              ORDER BY `products` DESC, cp.`id_category` ASC');

        return array_map(static function (array $r): array {
            return ['id' => (int) $r['id'], 'products' => (int) $r['products']];
        }, $rows);
    }

    /** @return int[] a product's categories */
    public function categoriesOfProduct(int $idProduct): array
    {
        return array_map('intval', array_column((array) $this->db->executeS('SELECT `id_category` FROM `' . _DB_PREFIX_ . 'category_product`
             WHERE `id_product` = ' . (int) $idProduct), 'id_category'));
    }

    /**
     * Of these partners, the ones whose approved specialities do NOT cover
     * the product — what the employee is warned about.
     *
     * @param int[] $partners
     *
     * @return int[]
     */
    public function outside(int $idProduct, array $partners): array
    {
        $partners = array_values(array_filter(array_map('intval', $partners)));

        if ($partners === []) {
            return [];
        }

        $categories = $this->categoriesOfProduct($idProduct);
        $covered = $categories === [] ? [] : array_map('intval', array_column((array) $this->db->executeS(
            'SELECT DISTINCT `id_ts_cooperative` FROM `' . _DB_PREFIX_ . self::HELD . '`
              WHERE `id_ts_cooperative` IN (' . implode(',', $partners) . ')
                AND `id_category` IN (' . implode(',', $categories) . ')'), 'id_ts_cooperative'));

        return array_values(array_diff($partners, $covered));
    }

    /** @param array<string, mixed> $d validated */
    public function create(array $d): int
    {
        try {
            $ok = $this->db->insert(self::DECLARATIONS, [
                'code' => pSQL('SPC-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)))),
                'id_ts_cooperative' => (int) $d['id_ts_cooperative'],
                'id_category' => (int) $d['id_category'],
                'action' => pSQL((string) $d['action']),
                'status' => R::SUBMITTED,
                'note' => (string) $d['note'] === '' ? null : pSQL((string) $d['note']),
                'declared_by_customer' => (int) $d['customer'],
                'declared_at' => date('Y-m-d H:i:s'),
                'client_key' => pSQL((string) $d['client_key']),
            ], true);
        } catch (\Throwable $e) {
            return $this->duplicate($e->getMessage());
        }

        return $ok ? (int) $this->db->Insert_ID() : $this->duplicate((string) $this->db->getMsgError());
    }

    public function clientKeyUsed(string $key): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::DECLARATIONS . '`
             WHERE `client_key` = \'' . pSQL($key) . '\'') > 0;
    }

    /** @return array<int, array<string, mixed>> a partner's declarations, newest first, with the category's name */
    public function declarationsOf(int $idPartner, int $idLang, int $limit = 30): array
    {
        return $this->rows($this->select($idLang) . ' WHERE d.`id_ts_cooperative` = ' . (int) $idPartner . '
             ORDER BY d.`declared_at` DESC, d.`id_ts_speciality_declaration` DESC LIMIT ' . max(1, min(200, $limit)));
    }

    /** @return array<int, array<string, mixed>> the employee's queue: waiting first */
    public function queue(int $idLang, int $limit = 200): array
    {
        return $this->rows($this->select($idLang) . '
             ORDER BY d.`status` = \'' . R::SUBMITTED . '\' DESC, d.`declared_at` DESC LIMIT ' . max(1, min(500, $limit)));
    }

    public function openCount(): int
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::DECLARATIONS . '` WHERE `status` = \'' . R::SUBMITTED . '\'');
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::DECLARATIONS . '` WHERE `id_ts_speciality_declaration` = ' . (int) $id);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** Close from `submitted` (the partner's withdrawal names its owner). */
    public function close(int $id, string $to, int $idEmployee, string $reason, int $idPartner = 0): bool
    {
        $set = ['status' => pSQL($to)];

        if ($idEmployee > 0) {
            $set += ['reviewed_by_employee' => (int) $idEmployee, 'reviewed_at' => date('Y-m-d H:i:s'),
                'review_reason' => $reason === '' ? null : pSQL($reason)];
        }

        $this->db->update(self::DECLARATIONS, $set, '`id_ts_speciality_declaration` = ' . (int) $id
            . ' AND `status` = \'' . R::SUBMITTED . '\'' . ($idPartner > 0 ? ' AND `id_ts_cooperative` = ' . (int) $idPartner : ''), 1, true);

        return $this->db->Affected_Rows() === 1;
    }

    /** Approve: write the held list and close the declaration — both, or neither. */
    public function approve(int $id, int $idEmployee): bool
    {
        $d = $this->find($id);

        if ($d === null || (string) $d['status'] !== R::SUBMITTED) {
            return false;
        }

        $this->db->execute('START TRANSACTION');

        try {
            if (!$this->close($id, R::APPROVED, $idEmployee, '')) {
                $this->db->execute('ROLLBACK');

                return false;
            }

            $partner = (int) $d['id_ts_cooperative'];
            $category = (int) $d['id_category'];
            /* The one writer of the held list (VendorProfileRepository), on the
               same connection, inside this transaction. */
            $held = new VendorProfileRepository($this->db);
            $ok = (string) $d['action'] === R::ADD
                ? $held->addCategory($partner, $category, (int) $d['declared_by_customer'], (int) $idEmployee)['ok']
                : $held->removeCategory($partner, $category)['ok'];

            $this->db->execute($ok ? 'COMMIT' : 'ROLLBACK');

            return $ok;
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return false;
        }
    }

    private function select(int $idLang): string
    {
        $shop = (int) \Context::getContext()->shop->id;

        return 'SELECT d.*, COALESCE(l.`name`, CONCAT(\'#\', d.`id_category`)) AS `category_name`, c.`code` AS `partner_code`,
                       COALESCE(NULLIF(TRIM(c.`display_name_fallback`), \'\'), c.`legal_name`) AS `partner_name`
                  FROM `' . _DB_PREFIX_ . self::DECLARATIONS . '` d
                  JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = d.`id_ts_cooperative`
             LEFT JOIN `' . _DB_PREFIX_ . 'category_lang` l ON l.`id_category` = d.`id_category`
                   AND l.`id_lang` = ' . (int) $idLang . ' AND l.`id_shop` = ' . $shop;
    }

    private function duplicate(string $message): int
    {
        if (stripos($message, 'uq_ts_speciality_live') !== false) {
            return self::LIVE_ALREADY;
        }

        return stripos($message, 'uq_ts_speciality_client') !== false ? self::CLIENT_KEY_USED : 0;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
