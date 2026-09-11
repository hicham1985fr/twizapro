<?php
/**
 * TWIZA Solidarity — what the counter screen needs to read, and nothing else.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS DOES NOT DECIDE WHAT IS SELLABLE.                                │
 * │                                                                        │
 * │  `AvailabilityService::sellableTotals()` already answers that, against │
 * │  one evaluation instant, through the eligibility policy, with          │
 * │  quarantined and expired stock excluded. Writing a second SQL          │
 * │  definition of « sellable » for a screen is how two numbers for the    │
 * │  same word end up on two pages.                                        │
 * │                                                                        │
 * │  So this supplies LABELS for ids the availability service has already  │
 * │  classified, and reads back sales that already happened.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PosRepository
{
    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Names, references and prices for product/combination pairs.
     *
     * One query for the whole shelf, not one per line: a counter screen is
     * opened all day and a per-row lookup would be a query storm on the one
     * page that has to feel instant.
     *
     * NO PRICE. The first version of this method called
     * `Product::getPriceStatic()` to put a price on the counter screen, and
     * the module's own boundary check refused it: this module computes no
     * customer price and no tax, and reading the catalogue price is the first
     * step towards recomputing it (SSP boundaries; the guard has now caught
     * this nine times).
     *
     * The cashier is not left guessing. PrestaShop prices the cart, and the
     * order created by the sale carries the amount — which the history table
     * on the same screen reads back from `orders.total_paid`, a recorded fact
     * rather than a computation of ours.
     *
     * @param array<int, array{id_product:int, id_product_attribute:int}> $pairs
     *
     * @return array<string, array{name:string, reference:string, active:int,
     *                             combination:string}>
     */
    public function labels(array $pairs, int $idLang): array
    {
        if ($pairs === []) {
            return [];
        }

        $productIds = [];

        foreach ($pairs as $pair) {
            $productIds[(int) $pair['id_product']] = true;
        }

        $rows = $this->db->executeS(
            'SELECT p.`id_product`, p.`reference`, p.`active`, pl.`name`
               FROM `' . _DB_PREFIX_ . 'product` p
               LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl
                 ON pl.`id_product` = p.`id_product` AND pl.`id_lang` = ' . (int) $idLang . '
              WHERE p.`id_product` IN (' . implode(',', array_map('intval', array_keys($productIds))) . ')'
        );

        $byProduct = [];

        foreach ((array) $rows as $row) {
            $byProduct[(int) $row['id_product']] = $row;
        }

        $out = [];

        foreach ($pairs as $pair) {
            $idProduct = (int) $pair['id_product'];
            $idAttribute = (int) $pair['id_product_attribute'];
            $key = $idProduct . ':' . $idAttribute;
            $row = $byProduct[$idProduct] ?? null;

            $out[$key] = [
                /* A product that is gone leaves its stock behind. The ledger
                   snapshots the id, so the shelf can still hold units of
                   something the catalogue no longer has — say so rather than
                   print an empty cell. */
                'name' => $row === null
                    ? '#' . $idProduct . ' — not in the catalogue'
                    : (string) ($row['name'] ?? ('#' . $idProduct)),
                'reference' => $row === null ? '' : (string) $row['reference'],
                'active' => $row === null ? 0 : (int) $row['active'],
                'combination' => $idAttribute > 0 ? $this->combinationName($idAttribute, $idLang) : '',
            ];
        }

        return $out;
    }

    /** The attribute names of one combination, joined for display. */
    private function combinationName(int $idProductAttribute, int $idLang): string
    {
        $rows = $this->db->executeS(
            'SELECT al.`name`
               FROM `' . _DB_PREFIX_ . 'product_attribute_combination` pac
               INNER JOIN `' . _DB_PREFIX_ . 'attribute_lang` al
                 ON al.`id_attribute` = pac.`id_attribute` AND al.`id_lang` = ' . (int) $idLang . '
              WHERE pac.`id_product_attribute` = ' . (int) $idProductAttribute
        );

        $names = [];

        foreach ((array) $rows as $row) {
            $names[] = (string) $row['name'];
        }

        return implode(' / ', $names);
    }

    /**
     * Counter sales already made at one point, newest first.
     *
     * Identified by what they ARE — an `immediate_store` fulfilment whose
     * order context was opened on the `pos_counter` channel — and not by a
     * flag somebody would have had to remember to set.
     *
     * @return array<int, array<string, mixed>>
     */
    public function recentSales(int $idSalesPoint, int $limit = 20): array
    {
        $rows = $this->db->executeS(
            'SELECT f.`id_ts_order_fulfillment`, f.`code`, f.`id_order`, f.`fulfillment_status`,
                    f.`completed_at`, f.`created_at`, f.`created_by_actor_id`,
                    oc.`sales_channel`, o.`total_paid` AS `order_total`, o.`reference` AS `order_reference`,
                    e.`firstname` AS `employee_firstname`, e.`lastname` AS `employee_lastname`
               FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
               INNER JOIN `' . _DB_PREFIX_ . 'ts_order_context` oc
                 ON oc.`id_ts_order_context` = f.`id_ts_order_context`
               LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = f.`id_order`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = f.`created_by_actor_id`
              WHERE f.`id_ts_sales_point` = ' . (int) $idSalesPoint . '
                AND oc.`sales_channel` = \'pos_counter\'
              ORDER BY f.`id_ts_order_fulfillment` DESC
              LIMIT ' . max(1, min(100, $limit))
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many counter sales this point completed today, and their total.
     *
     * Today by `completed_at`, because that is the moment the goods left — a
     * sale started before midnight and handed over after it belongs to the day
     * the customer walked out with it.
     *
     * @return array{count:int, total:float}
     */
    public function todayAt(int $idSalesPoint): array
    {
        $row = $this->db->getRow(
            'SELECT COUNT(*) AS `n`, COALESCE(SUM(o.`total_paid`), 0) AS `total`
               FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
               INNER JOIN `' . _DB_PREFIX_ . 'ts_order_context` oc
                 ON oc.`id_ts_order_context` = f.`id_ts_order_context`
               LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = f.`id_order`
              WHERE f.`id_ts_sales_point` = ' . (int) $idSalesPoint . '
                AND oc.`sales_channel` = \'pos_counter\'
                AND f.`completed_at` IS NOT NULL
                AND DATE(f.`completed_at`) = CURDATE()'
        );

        return ['count' => (int) ($row['n'] ?? 0), 'total' => (float) ($row['total'] ?? 0)];
    }

    /**
     * The points a counter may be opened at.
     *
     * The same three conditions `PosSaleService` enforces, so the screen never
     * offers a point the service would refuse. The list is the convenience;
     * the service is the rule (both, deliberately).
     *
     * @return array<int, array<string, mixed>>
     */
    public function counterPoints(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT sp.`id_ts_sales_point`, sp.`code`, sp.`legal_name`, sp.`point_type`, spl.`name`
               FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                 ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang . '
              WHERE sp.`active` = 1 AND sp.`status` = \'active\' AND sp.`can_sell_in_store` = 1
              ORDER BY sp.`code`'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Points that hold stock but may not sell it over a counter.
     *
     * Shown when the counter list is empty, because « no sales point » and
     * « seven warehouses, none of them a shop » are different problems with
     * different answers, and a blank screen says neither.
     *
     * @return array<int, array<string, mixed>>
     */
    public function nonCounterPoints(int $idLang): array
    {
        $rows = $this->db->executeS(
            'SELECT sp.`id_ts_sales_point`, sp.`code`, sp.`legal_name`, sp.`point_type`,
                    sp.`active`, sp.`status`, sp.`can_sell_in_store`, spl.`name`
               FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                 ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang . '
              WHERE sp.`can_sell_in_store` = 0 OR sp.`active` = 0 OR sp.`status` <> \'active\'
              ORDER BY sp.`code`'
        );

        return is_array($rows) ? $rows : [];
    }
}
