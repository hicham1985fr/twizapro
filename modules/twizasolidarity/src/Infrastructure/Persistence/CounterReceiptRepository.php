<?php
/**
 * TWIZA Solidarity — reading what a counter sale recorded, for its receipt.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY, AND THE CHANNEL IS CHECKED IN ONE PLACE ON PURPOSE.        │
 * │                                                                        │
 * │  `counterOrder()` and `salesPointFor()` join `ts_cart_context` on the  │
 * │  channel; without that, putting any order id in the address bar would  │
 * │  print an online sale on counter stationery, under a sales point it    │
 * │  was never sold at.                                                    │
 * │                                                                        │
 * │  `linesFor()`, `discountFor()` and `paymentFor()` DO NOT, and that is  │
 * │  deliberate rather than forgotten: `CounterReceipt::forOrder()` calls  │
 * │  `counterOrder()` FIRST and returns `found => false` when it is null,  │
 * │  so the three details are never reached for an order that failed the   │
 * │  check. Repeating the join in each would be three more places for it   │
 * │  to be written differently, and a reader comparing them would have to  │
 * │  prove they agreed.                                                    │
 * │                                                                        │
 * │  What that costs: these three are public, and a future caller that     │
 * │  used one WITHOUT asking `counterOrder()` first would read the details │
 * │  of any order at all. The suite asserts the order of those calls in    │
 * │  `forOrder()` for exactly that reason.                                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * MONEY LEAVES HERE AS A STRING AND ARRIVES AS ONE, as everywhere else.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

final class CounterReceiptRepository
{
    /** The counter's own channel, as `CartContext` writes it. */
    private const CHANNEL = 'pos_counter';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /**
     * The order, if it is a counter sale at all.
     *
     * @return array<string, mixed>|null
     */
    public function counterOrder(int $idOrder): ?array
    {
        if ($idOrder < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT o.`id_order`, o.`reference`, o.`date_add`,
                    o.`total_products`, o.`total_products_wt`,
                    o.`total_discounts`, o.`total_paid`, o.`id_currency`,
                    c.`origin_sales_point_id`,
                    CONCAT(e.`firstname`, \' \', e.`lastname`) AS `sold_by`
               FROM `' . _DB_PREFIX_ . 'orders` o
               JOIN `' . _DB_PREFIX_ . 'ts_cart_context` c ON c.`id_cart` = o.`id_cart`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_till_movement` m ON m.`id_order` = o.`id_order`
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = m.`recorded_by_employee`
              WHERE o.`id_order` = ' . $idOrder . '
                AND c.`sales_channel` = \'' . pSQL(self::CHANNEL) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The lines AS THE ORDER RECORDED THEM, with the tax that applied.
     *
     * Not re-priced. `order_detail` carries the unit price, the line total and
     * the rate at the moment of the sale, which is what a reprint has to show
     * — a receipt reassembled from today's catalogue would put last month's
     * sale on paper at this month's price.
     *
     * @return array<int, array<string, mixed>>
     */
    public function linesFor(int $idOrder): array
    {
        if ($idOrder < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT d.`product_name`, d.`product_reference`, d.`product_quantity`,
                    d.`unit_price_tax_incl`, d.`unit_price_tax_excl`,
                    d.`total_price_tax_incl`, d.`total_price_tax_excl`,
                    d.`tax_rate`, d.`tax_name`
               FROM `' . _DB_PREFIX_ . 'order_detail` d
              WHERE d.`id_order` = ' . $idOrder . '
              ORDER BY d.`id_order_detail` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * The reduction, if there was one.
     *
     * The REASON and the AUTHORIZER are read too, and the template is what
     * decides not to print them: they are TWIZA's record of its own counters,
     * not the customer's business. Keeping the decision in one place — the
     * template — means a future internal copy of the receipt can show them
     * without a second query being written.
     *
     * @return array<string, mixed>|null
     */
    public function discountFor(int $idOrder): ?array
    {
        if ($idOrder < 1 || !$this->tableExists(CounterDiscountRepository::TABLE)) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT d.`amount`, d.`sale_before`, d.`reason`,
                    CONCAT(e.`firstname`, \' \', e.`lastname`) AS `authorized_by`
               FROM `' . _DB_PREFIX_ . CounterDiscountRepository::TABLE . '` d
               LEFT JOIN `' . _DB_PREFIX_ . 'employee` e
                 ON e.`id_employee` = d.`authorized_by_employee`
              WHERE d.`id_order` = ' . $idOrder
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * What was handed over, and what went back.
     *
     * Null when no drawer was open: the sale is real and the receipt is real,
     * and the payment block simply has nothing to say. The template prints
     * nothing rather than inventing « paid in cash », which of a sale nobody
     * counted would be a claim this module spent 1.27.0 learning not to make.
     *
     * @return array<string, mixed>|null
     */
    public function paymentFor(int $idOrder): ?array
    {
        if ($idOrder < 1 || !$this->tableExists(TillRepository::MOVEMENT_TABLE)) {
            return null;
        }

        $movement = $this->db->getRow(
            'SELECT `id_ts_till_movement`, `amount`, `tender_amount`, `change_amount`,
                    `cash_amount`, `payment_method`
               FROM `' . _DB_PREFIX_ . TillRepository::MOVEMENT_TABLE . '`
              WHERE `id_order` = ' . $idOrder
        );

        if (!is_array($movement) || $movement === []) {
            return null;
        }

        $movement['tenders'] = [];

        if ($this->tableExists(TillRepository::TENDER_TABLE)) {
            $tenders = $this->db->executeS(
                'SELECT `payment_method`, `amount`, `reference`
                   FROM `' . _DB_PREFIX_ . TillRepository::TENDER_TABLE . '`
                  WHERE `id_ts_till_movement` = ' . (int) $movement['id_ts_till_movement'] . '
                  ORDER BY `id_ts_till_tender` ASC'
            );

            $movement['tenders'] = is_array($tenders) ? $tenders : [];
        }

        return $movement;
    }

    /**
     * Where the sale physically happened.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  `legal_name` IS WHAT A RECEIPT WANTS, AND IT MAY BE EMPTY.    │
     * │                                                                │
     * │  Found by printing one: sales point 272 has no legal name at   │
     * │  all, and the receipt showed a blank line where the shop's     │
     * │  identity belongs. A legal entity's name is not something this │
     * │  module may invent, so the read carries the point's TRANSLATED │
     * │  name too and the template falls back to it, then to the code. │
     * │                                                                │
     * │  A name a customer can recognise beats a blank line; neither   │
     * │  is a substitute for the registered name, which somebody has   │
     * │  to enter.                                                     │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<string, mixed>|null
     */
    public function salesPointFor(int $idOrder, int $idLang = 0): ?array
    {
        if ($idOrder < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT s.`code`, s.`legal_name`, s.`address_line1`, s.`postal_code`,
                    l.`name` AS `display_name`
               FROM `' . _DB_PREFIX_ . 'orders` o
               JOIN `' . _DB_PREFIX_ . 'ts_cart_context` c ON c.`id_cart` = o.`id_cart`
               JOIN `' . _DB_PREFIX_ . 'ts_sales_point` s
                 ON s.`id_ts_sales_point` = c.`origin_sales_point_id`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` l
                 ON l.`id_ts_sales_point` = s.`id_ts_sales_point`
                AND l.`id_lang` = ' . max(0, $idLang) . '
              WHERE o.`id_order` = ' . $idOrder . '
                AND c.`sales_channel` = \'' . pSQL(self::CHANNEL) . '\''
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * The tax PrestaShop actually charged, by rate.
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  `order_detail_tax`, NOT A SUBTRACTION ON THE LINES.           │
     * │                                                                │
     * │  The first version of this receipt computed the tax as         │
     * │  « line with tax minus line without » and printed the base as  │
     * │  the pre-discount total. At 0% both were right by accident. At │
     * │  a real rate the base would be a figure the customer was never │
     * │  charged on — a discount reduces what is taxed, and how much   │
     * │  is PrestaShop's arithmetic, not this module's.                │
     * │                                                                │
     * │  `total_amount` is what PrestaShop wrote down after            │
     * │  everything. It is read, not recomputed.                       │
     * └────────────────────────────────────────────────────────────────┘
     *
     * @return array<int, array<string, mixed>>
     */
    public function taxesFor(int $idOrder): array
    {
        if ($idOrder < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT d.`tax_rate`, d.`tax_name`,
                    SUM(t.`total_amount`) AS `tax`
               FROM `' . _DB_PREFIX_ . 'order_detail` d
               LEFT JOIN `' . _DB_PREFIX_ . 'order_detail_tax` t
                 ON t.`id_order_detail` = d.`id_order_detail`
              WHERE d.`id_order` = ' . $idOrder . '
              GROUP BY d.`tax_rate`, d.`tax_name`
              ORDER BY d.`tax_rate` DESC'
        );

        return is_array($rows) ? $rows : [];
    }

    private function tableExists(string $table): bool
    {
        $found = $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($found) && $found !== [];
    }
}
