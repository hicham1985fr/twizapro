<?php
/**
 * TWIZA Solidarity — did the order charge what the counter screen promised?
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  POS-CASH-2 PUT A FIGURE ON THE SCREEN AND ASKED A CASHIER TO COLLECT  │
 * │  IT. THESE CHECKS ARE WHAT MAKE THAT FIGURE ACCOUNTABLE.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THESE DO NOT RE-PRICE ANYTHING
 *
 * The obvious check — quote the order's lines again and compare — would be
 * WRONG, and dangerously so: a price that changed last week would make every
 * order before it look like a defect. A quote is true at the instant it is
 * made and at no other.
 *
 * So these read only what the ORDER itself recorded, which does not move:
 *
 *   · `pos_counter_order_beyond_goods` — the counter screen shows the goods
 *     and nothing else, because a counter sale is handed across a counter.
 *     Measured on 2026-09-13: all eleven counter orders carry `total_shipping`
 *     0 and `total_discounts` 0. That is a MEASUREMENT, not a guarantee — the
 *     day a default carrier starts charging, or a cart rule reaches a counter
 *     order, this check says so instead of a cashier discovering it from a
 *     short drawer.
 *
 *   · `pos_counter_order_lines_do_not_sum` — the per-line figures the screen
 *     showed must add up to the goods total it showed. If they do not, the
 *     basket and its total were describing two different sales.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Pos\CounterQuotePolicy;

final class PosQuoteIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';

    /** The counter's own channel, as `CartContext` writes it. */
    private const CHANNEL = 'pos_counter';

    /** Scale 6 compared in SQL: below this two DECIMAL(20,6) are the same figure. */
    private const EPSILON = '0.000001';

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?? \Db::getInstance();
    }

    /** @return array<int, array<string, mixed>> */
    public function runAll(): array
    {
        if (!$this->tableExists('ts_cart_context')) {
            return [];
        }

        return [
            $this->orderBeyondGoods(),
            $this->orderLinesDoNotSum(),
        ];
    }

    /**
     * Something other than the goods entered the total.
     *
     * Shipping, a discount, a wrapping charge — anything the counter screen
     * did not show and therefore did not ask the cashier to collect.
     */
    private function orderBeyondGoods(): array
    {
        return $this->count('pos_counter_order_beyond_goods', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . 'orders` o
             JOIN `' . _DB_PREFIX_ . 'ts_cart_context` c ON c.`id_cart` = o.`id_cart`
             WHERE c.`sales_channel` = \'' . pSQL(self::CHANNEL) . '\'
               AND ABS(o.`total_paid` - o.`total_products_wt`) > ' . self::EPSILON,
            'o.`id_order`');
    }

    /** The lines and the goods total describe two different sales. */
    private function orderLinesDoNotSum(): array
    {
        return $this->count('pos_counter_order_lines_do_not_sum', self::SEVERITY_ERROR,
            'FROM `' . _DB_PREFIX_ . 'orders` o
             JOIN `' . _DB_PREFIX_ . 'ts_cart_context` c ON c.`id_cart` = o.`id_cart`
             WHERE c.`sales_channel` = \'' . pSQL(self::CHANNEL) . '\'
               AND ABS(o.`total_products_wt` - (
                   SELECT COALESCE(SUM(d.`total_price_tax_incl`), 0)
                     FROM `' . _DB_PREFIX_ . 'order_detail` d
                    WHERE d.`id_order` = o.`id_order`)) > ' . self::EPSILON,
            'o.`id_order`');
    }

    /* ── plumbing ─────────────────────────────────────────────────────── */

    /** @return array<string, mixed> */
    private function count(string $key, string $severity, string $from, string $idExpression): array
    {
        $rows = (array) $this->db->executeS(
            'SELECT ' . $idExpression . ' AS `id` ' . $from . ' LIMIT 25');

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => count($rows),
            'sample' => implode(', ', array_map('strval', array_column($rows, 'id'))),
            'target' => $idExpression,
            'policy_version' => CounterQuotePolicy::VERSION,
        ];
    }

    private function tableExists(string $table): bool
    {
        $found = $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $table) . '\'');

        return is_array($found) && $found !== [];
    }
}
