<?php
/**
 * TWIZA Solidarity — the piece of paper the customer walks out with.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY FIGURE ON A RECEIPT COMES OUT OF THE ORDER. NOTHING IS PRICED   │
 * │  AGAIN.                                                                │
 * │                                                                        │
 * │  `CounterQuote` asks PrestaShop what an article costs TODAY, which is  │
 * │  right for a screen about to sell it and catastrophic for a document   │
 * │  about a sale that already happened. Reprinting a receipt from a quote │
 * │  would put last month's sale on paper at this month's price — and the  │
 * │  customer holding the original would be holding a different document   │
 * │  with the same number on it.                                           │
 * │                                                                        │
 * │  So: `order_detail` for the lines, `orders` for the totals,            │
 * │  `ts_pos_discount` for the reduction, `ts_till_movement` and           │
 * │  `ts_till_tender` for what was handed over. All of them written once,  │
 * │  at the moment of the sale, and never touched again.                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE TAX LINE, AND WHY IT IS READ RATHER THAN LOOKED UP
 *
 * Owner decision, 2026-09-14: print the prices as charged, WITH THE RATE
 * STATED EXPLICITLY. 972 products currently resolve to 0% — recorded as
 * deliberate but temporary on 2026-09-08 — and a receipt that silently
 * omitted the rate would be the document that makes that temporary state
 * permanent by never being questioned.
 *
 * The rate comes from `order_detail.tax_rate` and the name from
 * `order_detail.tax_name`, so a receipt reprinted after the rate changes
 * still says what applied ON THE DAY. A receipt that read its rate from
 * configuration would rewrite history every time the shop's tax group moved.
 *
 * WHAT IS DELIBERATELY NOT ON IT
 *
 * The discount's REASON and its AUTHORIZER. Those exist so TWIZA can review
 * its own counters; they are not the customer's business, and « authorized by
 * Hicham Hamami because the article was slightly damaged » on a receipt is an
 * internal note handed to a stranger.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Pos;

use Twiza\Solidarity\Infrastructure\Persistence\CounterReceiptRepository;

final class CounterReceipt
{
    /** @var CounterReceiptRepository */
    private $repository;

    public function __construct(?CounterReceiptRepository $repository = null)
    {
        $this->repository = $repository ?: new CounterReceiptRepository();
    }

    /**
     * Everything a receipt shows, for one counter order.
     *
     * @return array<string, mixed> `found => false` when there is nothing to print
     */
    public function forOrder(int $idOrder, int $idLang = 0): array
    {
        if ($idOrder < 1) {
            return ['found' => false];
        }

        $order = $this->repository->counterOrder($idOrder);

        /* ── A COUNTER RECEIPT, FOR A COUNTER SALE ──
           `counterOrder()` joins the cart context on `sales_channel`, so an
           online order cannot be printed on counter stationery by putting its
           id in the address bar. It would carry a sales point it was never
           sold at. */
        if ($order === null) {
            return ['found' => false];
        }

        $lines = $this->repository->linesFor($idOrder);
        $discount = $this->repository->discountFor($idOrder);
        $payment = $this->repository->paymentFor($idOrder);

        return [
            'found' => true,
            'order' => $order,
            'lines' => $lines,
            /* ── THE RATES THAT ACTUALLY APPLIED, AND WHAT THEY CAME TO ──
               Plural: a basket may mix tax groups, and a receipt claiming
               one rate for a sale that carried two would be wrong on paper
               in a way nothing later could correct.

               READ from `order_detail_tax`, never derived. The first draft
               computed the tax as « with minus without » and printed the
               pre-discount total as the base; at 0% both were right by
               accident, and at a real rate the base would be a figure the
               customer was never charged on. */
            'taxes' => $this->repository->taxesFor($idOrder),
            'discount' => $discount,
            'payment' => $payment,
            'point' => $this->repository->salesPointFor($idOrder, $idLang),
            'shop' => [
                'name' => (string) \Configuration::get('PS_SHOP_NAME'),
                'email' => (string) \Configuration::get('PS_SHOP_EMAIL'),
            ],
        ];
    }

}
