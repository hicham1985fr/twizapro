<?php
/**
 * TWIZA Solidarity — finding the sale a customer is holding a receipt for.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY, AND SCOPED TO ONE COUNTER.                                 │
 * │                                                                        │
 * │  Every read here joins the fulfillment's own sales point AND the       │
 * │  `pos_counter` channel. A showroom cannot take back what a different   │
 * │  showroom sold: the units would go into a shelf that never held them,  │
 * │  and the cooperative's settlement would be reversed against the wrong  │
 * │  point. The back office can move a case; a cashier cannot.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

final class CounterReturnRepository
{
    /** The counter's own channel, as the order context records it. */
    private const CHANNEL = 'pos_counter';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /**
     * A completed counter sale at this point, by order number or reference.
     *
     * BOTH, because a customer hands over a receipt and a cashier types what
     * is on it: `FOWRKZGGJ` is what the paper says and `5803` is what the
     * back office says, and refusing either would make somebody look the
     * other one up.
     *
     * @return array<string, mixed>|null
     */
    public function findCounterSale(string $needle, int $salesPointId): ?array
    {
        $needle = trim($needle);

        if ($needle === '' || $salesPointId < 1) {
            return null;
        }

        $row = $this->db->getRow(
            'SELECT f.`id_ts_order_fulfillment`, f.`code`, f.`id_order`,
                    f.`id_ts_order_context`, f.`id_ts_stock_reservation`,
                    f.`fulfillment_status`, f.`completed_at`,
                    o.`reference`, o.`total_paid`, o.`date_add`
               FROM `' . _DB_PREFIX_ . 'ts_order_fulfillment` f
               JOIN `' . _DB_PREFIX_ . 'ts_order_context` oc
                 ON oc.`id_ts_order_context` = f.`id_ts_order_context`
               JOIN `' . _DB_PREFIX_ . 'orders` o ON o.`id_order` = f.`id_order`
              WHERE f.`id_ts_sales_point` = ' . $salesPointId . '
                AND oc.`sales_channel` = \'' . pSQL(self::CHANNEL) . '\'
                AND (o.`reference` = \'' . pSQL($needle) . '\'
                     OR f.`id_order` = ' . (int) $needle . ')
              ORDER BY f.`id_ts_order_fulfillment` DESC'
        );

        return is_array($row) && $row !== [] ? $row : null;
    }

    /**
     * What was on it, as the order recorded it.
     *
     * The same rule the receipt obeys: never re-priced. A cashier looking at
     * what came back has to see the figures the customer was charged.
     *
     * @return array<int, array<string, mixed>>
     */
    public function linesFor(int $idOrder): array
    {
        if ($idOrder < 1) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT `product_name`, `product_reference`, `product_quantity`,
                    `unit_price_tax_incl`, `total_price_tax_incl`
               FROM `' . _DB_PREFIX_ . 'order_detail`
              WHERE `id_order` = ' . $idOrder . '
              ORDER BY `id_order_detail` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Cases already open against this sale.
     *
     * Shown so a cashier does not open a second one for a bag that is already
     * halfway through the back office — `CancellationCaseService` would
     * recognise the replay and return the first case, but a screen that said
     * nothing would leave two people believing they had each started one.
     *
     * @return array<int, array<string, mixed>>
     */
    public function casesFor(int $idOrder): array
    {
        if ($idOrder < 1 || !$this->tableExists('ts_cancellation_case')) {
            return [];
        }

        $rows = $this->db->executeS(
            'SELECT `id_ts_cancellation_case`, `code`, `case_status`,
                    `cancellation_type`, `reason_note`, `created_at`
               FROM `' . _DB_PREFIX_ . 'ts_cancellation_case`
              WHERE `id_order` = ' . $idOrder . '
              ORDER BY `id_ts_cancellation_case` DESC'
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
