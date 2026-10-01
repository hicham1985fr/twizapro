<?php
/**
 * TWIZA Solidarity — revendeurs' selling links and the orders they brought
 * (ADR-315).
 *
 * The revendeur reads the NUMBERS of its orders — date, reference, quantity,
 * value, state, commission — and nothing about the customer: no name, no
 * address, no telephone, no city (owner, 2026-09-30). That is enforced here,
 * in the one query it reads through.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Cooperative\PublicVisibility;
use Twiza\Solidarity\Domain\SellerLink\SellerLinkRules;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SellerLinkRepository
{
    public const LINKS = 'ts_seller_link';
    public const ATTRIBUTIONS = 'ts_order_attribution';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /** @return array<string, mixed>|null a partner's link, enabled or not */
    public function linkOf(int $idPartner): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::LINKS . '` WHERE `id_ts_cooperative` = ' . (int) $idPartner);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return int the new link's id, or 0 when the partner already has one */
    public function create(int $idPartner, int $idCustomer): int
    {
        for ($try = 0; $try < 5; ++$try) {
            try {
                $ok = $this->db->insert(self::LINKS, [
                    'id_ts_cooperative' => (int) $idPartner,
                    'code' => pSQL(SellerLinkRules::newCode()),
                    'created_by_customer' => (int) $idCustomer,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            } catch (\Throwable $e) {
                $ok = false;
            }

            if ($ok) {
                return (int) $this->db->Insert_ID();
            }

            if ($this->linkOf($idPartner) !== null) {
                return 0;
            }
        }

        return 0;
    }

    /**
     * The link a code names, if it may bring an order: enabled, held by an
     * ACTIVE revendeur — and never a demonstration partner, whose orders
     * would be real customers' (PublicVisibility).
     *
     * @return array<string, mixed>|null
     */
    public function liveByCode(string $code): ?array
    {
        if (!SellerLinkRules::isCode($code)) {
            return null;
        }

        $row = $this->db->getRow('SELECT l.* FROM `' . _DB_PREFIX_ . self::LINKS . '` l
             JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = l.`id_ts_cooperative`
             WHERE l.`code` = \'' . pSQL($code) . '\' AND l.`disabled_at` IS NULL
               AND c.`active` = 1 AND c.`partner_kind` = \'' . PartnerKind::RESELLER . '\''
            . PublicVisibility::notDemoSql('c'));

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** Is this customer a member of the partner — a revendeur buying for itself? */
    public function isMember(int $idCustomer, int $idPartner): bool
    {
        return (int) $this->db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_user`
             WHERE `id_customer` = ' . (int) $idCustomer . ' AND `id_ts_cooperative` = ' . (int) $idPartner . ' AND `active` = 1') > 0;
    }

    /** Keep the code with the order — once; a second call changes nothing. */
    public function attribute(int $idOrder, array $link, string $followedAt): bool
    {
        return (bool) $this->db->execute('INSERT IGNORE INTO `' . _DB_PREFIX_ . self::ATTRIBUTIONS . '`
            (`id_order`, `id_ts_cooperative`, `id_ts_seller_link`, `code_snapshot`, `followed_at`, `attributed_at`)
            VALUES (' . (int) $idOrder . ', ' . (int) $link['id_ts_cooperative'] . ', ' . (int) $link['id_ts_seller_link'] . ',
                    \'' . pSQL((string) $link['code']) . '\', \'' . pSQL($followedAt) . '\', \'' . date('Y-m-d H:i:s') . '\')');
    }

    /**
     * The orders a partner's link brought, as NUMBERS only.
     *
     * @return array<int, array<string, mixed>>
     */
    public function ordersOf(int $idPartner, int $idLang, int $limit = 100): array
    {
        return $this->rows('SELECT a.`attributed_at`, o.`reference`,
                    (SELECT SUM(d.`product_quantity`) FROM `' . _DB_PREFIX_ . 'order_detail` d WHERE d.`id_order` = o.`id_order`) AS `quantity`,
                    GREATEST(o.`total_products_wt` - o.`total_discounts_tax_incl`, 0) AS `value`,
                    COALESCE(sl.`name`, \'\') AS `state_name`,
                    (SELECT COALESCE(SUM(x.`amount`), 0) FROM `' . _DB_PREFIX_ . 'ts_commission_accrual` x
                      WHERE x.`id_order` = o.`id_order` AND x.`id_ts_cooperative_snapshot` = a.`id_ts_cooperative`
                        AND x.`trigger_event` IN (\'attributed_delivered\', \'attributed_reversed\')) AS `commission`
               FROM `' . _DB_PREFIX_ . self::ATTRIBUTIONS . '` a
               JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = a.`id_order`
               LEFT JOIN `' . _DB_PREFIX_ . 'order_state_lang` sl ON sl.`id_order_state` = o.`current_state` AND sl.`id_lang` = ' . (int) $idLang . '
              WHERE a.`id_ts_cooperative` = ' . (int) $idPartner . '
              ORDER BY a.`attributed_at` DESC LIMIT ' . max(1, min(500, $limit)));
    }

    /** @return array<string, string> orders, value and commission, summed */
    public function totalsOf(int $idPartner): array
    {
        $row = $this->db->getRow('SELECT COUNT(*) AS `orders`,
                COALESCE(SUM(GREATEST(o.`total_products_wt` - o.`total_discounts_tax_incl`, 0)), 0) AS `value`
             FROM `' . _DB_PREFIX_ . self::ATTRIBUTIONS . '` a
             JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = a.`id_order`
             WHERE a.`id_ts_cooperative` = ' . (int) $idPartner);
        $commission = (string) $this->db->getValue('SELECT COALESCE(SUM(`amount`), 0) FROM `' . _DB_PREFIX_ . 'ts_commission_accrual`
             WHERE `id_ts_cooperative_snapshot` = ' . (int) $idPartner . ' AND `trigger_event` IN (\'attributed_delivered\', \'attributed_reversed\')');

        return ['orders' => (string) ($row['orders'] ?? '0'), 'value' => (string) ($row['value'] ?? '0'), 'commission' => $commission];
    }

    /**
     * What the accrual pass reads: every attributed order, when it first
     * reached one of the DELIVERED states, and when it first reached one of
     * the UNDONE states after that (ADR-316).
     *
     * @param int[] $delivered
     * @param int[] $undone
     *
     * @return array<int, array<string, mixed>>
     */
    public function forAccrual(array $delivered, array $undone): array
    {
        $deliveredIn = implode(',', array_map('intval', $delivered ?: [0]));
        $undoneIn = implode(',', array_map('intval', $undone ?: [0]));

        return $this->rows('SELECT a.`id_order`, a.`id_ts_cooperative`,
                GREATEST(o.`total_products_wt` - o.`total_discounts_tax_incl`, 0) AS `basis`,
                (SELECT MIN(h.`date_add`) FROM `' . _DB_PREFIX_ . 'order_history` h
                  WHERE h.`id_order` = a.`id_order` AND h.`id_order_state` IN (' . $deliveredIn . ')) AS `delivered_at`,
                (SELECT MIN(h2.`date_add`) FROM `' . _DB_PREFIX_ . 'order_history` h2
                  WHERE h2.`id_order` = a.`id_order` AND h2.`id_order_state` IN (' . $undoneIn . ')
                    AND h2.`date_add` >= (SELECT MIN(h3.`date_add`) FROM `' . _DB_PREFIX_ . 'order_history` h3
                                            WHERE h3.`id_order` = a.`id_order` AND h3.`id_order_state` IN (' . $deliveredIn . '))) AS `undone_at`
             FROM `' . _DB_PREFIX_ . self::ATTRIBUTIONS . '` a
             JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = a.`id_order`
             ORDER BY a.`id_order` ASC');
    }

    /** @return array<int, array<string, mixed>> every link, for the employee */
    public function all(): array
    {
        return $this->rows('SELECT l.*, c.`code` AS `partner_code`,
                COALESCE(NULLIF(TRIM(c.`display_name_fallback`), \'\'), c.`legal_name`) AS `partner_name`,
                IFNULL(c.`external_source`, \'\') = \'' . PublicVisibility::DEMO_MARKER . '\' AS `is_demo`,
                (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . self::ATTRIBUTIONS . '` a WHERE a.`id_ts_seller_link` = l.`id_ts_seller_link`) AS `orders`
             FROM `' . _DB_PREFIX_ . self::LINKS . '` l
             JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = l.`id_ts_cooperative`
             ORDER BY l.`created_at` DESC');
    }

    public function disable(int $idLink, int $idEmployee, string $reason): bool
    {
        $this->db->update(self::LINKS, ['disabled_by_employee' => (int) $idEmployee, 'disabled_at' => date('Y-m-d H:i:s'),
            'disable_reason' => pSQL($reason)], '`id_ts_seller_link` = ' . (int) $idLink . ' AND `disabled_at` IS NULL', 1);

        return $this->db->Affected_Rows() === 1;
    }

    /** @return array<string, mixed>|null */
    public function find(int $idLink): ?array
    {
        $row = $this->db->getRow('SELECT * FROM `' . _DB_PREFIX_ . self::LINKS . '` WHERE `id_ts_seller_link` = ' . (int) $idLink);

        return is_array($row) && $row !== [] ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $sql): array
    {
        $rows = $this->db->executeS($sql);

        return is_array($rows) ? $rows : [];
    }
}
