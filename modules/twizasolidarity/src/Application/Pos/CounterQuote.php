<?php
/**
 * TWIZA Solidarity — what the customer standing at the counter owes.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PRESTASHOP PRICES. THIS CLASS ASKS, AND WRITES THE ANSWER DOWN.       │
 * │                                                                        │
 * │  Every figure here comes out of `Product::getPriceStatic()` — the same  │
 * │  engine the cart uses — called in the counter customer's own context:  │
 * │  their id, the sales point's address, the line's quantity. Nothing in  │
 * │  this file reads a price column, applies a tax rate or grants a        │
 * │  reduction, and ADR-020's boundary is unchanged: the module owns the   │
 * │  supply side and PrestaShop owns what a customer pays.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS EXISTS AT ALL
 *
 * The counter screen asked the cashier for « what the customer handed over »
 * while showing them no amount to collect — and `TillPolicy::tenderCovers()`
 * then compared their answer against a total they had never seen. A refusal
 * looked arbitrary, and a short drawer had no explanation on the screen that
 * caused it.
 *
 * WHY IT IS READ-ONLY, ABSOLUTELY
 *
 * `CounterCustomer::id()` and `addressId()` create what they cannot find,
 * which is correct for a sale and wrong for a quote: merely LOOKING at a
 * basket would bring a customer record and an address into being. This class
 * uses `existingId()` and `existingAddressId()`, and prices against the shop's
 * default tax address when the point has not sold anything yet.
 *
 * WHAT IT DELIBERATELY DOES NOT INCLUDE
 *
 * Shipping. A counter sale is handed over across the counter, and the eleven
 * counter orders that exist all carry `total_shipping` 0. That is measured,
 * not assumed — and because it is a measurement rather than a guarantee, the
 * integrity check `pos_quote_disagrees_with_order` compares what was quoted
 * against what was charged on every counter order and reports any that differ.
 * The day a carrier starts charging, that check says so instead of a cashier
 * discovering it.
 *
 * THE ONE FLOAT, AND WHERE IT DIES
 *
 * `getPriceStatic()` returns a float; PrestaShop's API leaves no choice. It is
 * fixed to a scale-6 string on the line it arrives — by `sprintf('%.6F')`, not
 * by a cast and not by `round()` — and every figure after that is a string
 * summed by `CounterQuotePolicy`. Exactly the pattern `CounterCustomer` uses
 * for `getOrderTotal()`.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Pos;

use Twiza\Solidarity\Domain\Pos\CounterQuotePolicy;

final class CounterQuote
{
    /** @var CounterCustomer */
    private $customer;

    public function __construct(?CounterCustomer $customer = null)
    {
        $this->customer = $customer ?: new CounterCustomer();
    }

    /**
     * Price a basket, a kiosk list, or a single line about to be rung.
     *
     * @param array<int, array<string, mixed>> $lines
     *
     * @return array{priced: bool, total: string, lines: array<int, array<string, mixed>>}
     */
    public function forLines(array $lines, int $idSalesPoint): array
    {
        if ($lines === []) {
            return ['priced' => true, 'total' => CounterQuotePolicy::normalise('0'), 'lines' => []];
        }

        $idCustomer = $this->customer->existingId();
        $idAddress = $this->customer->existingAddressId($idSalesPoint);

        $priced = [];
        $totals = [];
        $complete = true;

        foreach ($lines as $line) {
            $idProduct = (int) ($line['id_product'] ?? 0);
            $idAttribute = (int) ($line['id_product_attribute'] ?? 0);
            $quantity = max(1, (int) ($line['quantity'] ?? 1));

            $unit = $this->unitPrice($idProduct, $idAttribute, $quantity, $idCustomer, $idAddress);

            if ($unit === null) {
                /* A line PrestaShop will not price is not quoted as zero. Zero
                   is a price — « this article is free » — and showing it would
                   invite a cashier to collect a total that is short by
                   whatever the article actually costs. */
                $complete = false;
                $priced[] = ['unit' => null, 'line' => null] + $line;

                continue;
            }

            $lineTotal = CounterQuotePolicy::lineTotal($unit, $quantity);
            $totals[] = $lineTotal;
            $priced[] = ['unit' => $unit, 'line' => $lineTotal] + $line;
        }

        return [
            'priced' => $complete,
            'total' => CounterQuotePolicy::sum($totals),
            'lines' => $priced,
        ];
    }

    /** What one article costs this customer today, tax included. */
    public function unitPrice(
        int $idProduct,
        int $idAttribute,
        int $quantity,
        int $idCustomer,
        int $idAddress
    ): ?string {
        if ($idProduct < 1) {
            return null;
        }

        /* ── PRESTASHOP CALLS die() HERE, NOT throw ──
           `Product::priceCalculation()` ends the request outright when
           there is no employee in the context and no cart id was given:
           « If no employee is assigned in the context, cart ID must be
           provided to this method. » No try/catch survives that.

           On the counter screen the cashier is always in the context, so
           this never fires there. It fires on the command line, in a cron,
           and in any future caller that forgets — and an unpriced line is
           a recoverable answer where a dead page is not. */
        $context = \Context::getContext();

        if (!isset($context->employee)) {
            return null;
        }

        try {
            $price = \Product::getPriceStatic(
                $idProduct,
                true,                                   /* tax included — what is handed over */
                $idAttribute > 0 ? $idAttribute : null,
                CounterQuotePolicy::SCALE,
                null,
                false,
                true,                                   /* reductions apply, as they would in the cart */
                max(1, $quantity),                      /* quantity discounts are priced, not ignored */
                false,
                $idCustomer > 0 ? $idCustomer : null,
                null,                                   /* no cart: this quote creates nothing */
                $idAddress > 0 ? $idAddress : null
            );
        } catch (\Throwable $e) {
            return null;
        }

        if ($price === null || $price === false || !is_numeric($price)) {
            return null;
        }

        /* THE FLOAT DIES HERE. */
        return CounterQuotePolicy::normalise(sprintf('%.6F', $price));
    }
}
