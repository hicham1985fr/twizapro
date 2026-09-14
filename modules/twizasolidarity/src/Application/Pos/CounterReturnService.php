<?php
/**
 * TWIZA Solidarity — goods coming back over the counter they went out over.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS IS A DOOR INTO P13. IT IS NOT A SECOND RETURNS MACHINE.          │
 * │                                                                        │
 * │  P13 already has the whole of it: a cancellation case, an              │
 * │  authorization, the goods arriving, an inspection, a commit that puts  │
 * │  units back in the ledger, and a financial reversal that credits the   │
 * │  cooperative. Every one of those has a policy, a repository, integrity │
 * │  checks and a screen.                                                  │
 * │                                                                        │
 * │  What it did NOT have was a way in from a counter, where the customer  │
 * │  is standing with the goods and a receipt. That is all this adds.      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY NOTHING LEAVES THE DRAWER — OWNER DECISION, 2026-09-14
 *
 * The alternative was « cash back now », which is what a shop usually does
 * and what this module cannot honestly do: a `customer_return` is
 * post-consumption, so `CancellationType::requiresApproval()` is true, and
 * the goods have to be INSPECTED before anybody knows whether they are
 * sellable, damaged, or not the article that left. Paying before that is
 * paying for something nobody has looked at.
 *
 * So the counter's job is exactly two things: take the goods, and open the
 * case. The money is settled through P13 afterwards, by somebody who has seen
 * what came back. This service therefore touches NO till, writes NO movement,
 * and the suite asserts that it cannot.
 *
 * WHAT THE CASHIER IS TOLD, AND WHY IT MATTERS
 *
 * « The case is open; no money changes hands here. » A screen that took goods
 * back and said nothing would leave a customer waiting at a counter for a
 * refund that was never going to arrive there.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Pos;

use Twiza\Solidarity\Application\Reversal\CancellationCaseService;
use Twiza\Solidarity\Domain\Reversal\CancellationType;
use Twiza\Solidarity\Infrastructure\Persistence\CounterReturnRepository;

final class CounterReturnService
{
    /**
     * The reason a counter return is opened under.
     *
     * ONE CODE, DELIBERATELY. P13's reason codes are a back-office vocabulary
     * for cases that arrive many ways; a cashier holding a bag has one answer
     * — « the customer brought it back » — and offering them a list would be
     * asking a question whose answer nobody at the counter can improve on.
     * The cashier's own words go in the NOTE, which is free text.
     */
    public const REASON = 'counter_return';

    /** @var CounterReturnRepository */
    private $repository;

    /** @var CancellationCaseService */
    private $cases;

    public function __construct(
        ?CounterReturnRepository $repository = null,
        ?CancellationCaseService $cases = null
    ) {
        $this->repository = $repository ?: new CounterReturnRepository();
        $this->cases = $cases ?: new CancellationCaseService();
    }

    /**
     * The sale a customer is holding a receipt for.
     *
     * @return array<string, mixed> `found => false` when it is not a counter
     *                              sale at this counter
     */
    public function findSale(string $needle, int $idSalesPoint): array
    {
        $needle = trim($needle);

        if ($needle === '' || $idSalesPoint < 1) {
            return ['found' => false];
        }

        $sale = $this->repository->findCounterSale($needle, $idSalesPoint);

        /* ── AT THIS COUNTER, NOT ANY COUNTER ──
           A showroom cannot take back what a different showroom sold: the
           units would go into a shelf that never held them, and the
           cooperative's settlement would be reversed against the wrong point.
           The back office can move a case; a cashier cannot. */
        if ($sale === null) {
            return ['found' => false];
        }

        return [
            'found' => true,
            'sale' => $sale,
            'lines' => $this->repository->linesFor((int) $sale['id_order']),
            /* Shown so a cashier does not open a second case for a bag that
               is already halfway through the back office. */
            'cases' => $this->repository->casesFor((int) $sale['id_order']),
        ];
    }

    /**
     * Take the goods and open the case.
     *
     * @return array{ok: bool, message: string, id?: int, code?: string}
     */
    public function takeBack(string $needle, int $idSalesPoint, int $idEmployee, string $note): array
    {
        if ($idEmployee < 1) {
            return ['ok' => false, 'message' => 'A return must name the employee who took it back.'];
        }

        if (trim($note) === '') {
            /* The reason CODE is fixed; the note is not. « Customer brought it
               back » is why every one of these exists and says nothing — what
               a later inspector needs is what the customer SAID. */
            return ['ok' => false, 'message' => 'Say what the customer brought it back for.'];
        }

        $found = $this->findSale($needle, $idSalesPoint);

        if (empty($found['found'])) {
            return ['ok' => false,
                'message' => 'No sale with that number was rung at this counter.'];
        }

        $sale = $found['sale'];

        $result = $this->cases->open(
            (int) $sale['id_order'],
            /* Post-consumption, so `requiresApproval()` is true and nothing
               moves until somebody has looked at what came back. */
            CancellationType::CUSTOMER_RETURN,
            self::REASON,
            $idEmployee,
            [
                'id_ts_order_context' => (int) $sale['id_ts_order_context'],
                'id_ts_stock_reservation' => (int) $sale['id_ts_stock_reservation'],
                'id_ts_order_fulfillment' => (int) $sale['id_ts_order_fulfillment'],
            ],
            trim($note)
        );

        if (empty($result['ok'])) {
            return ['ok' => false, 'message' => (string) ($result['message'] ?? 'The case could not be opened.')];
        }

        $idCase = (int) ($result['id_ts_cancellation_case'] ?? 0);

        /* ── AND IT IS SUBMITTED, NOT LEFT IN DRAFT ──
           A case `open()` leaves in `draft` reads to the back office as
           something somebody started and did not finish. The cashier
           taking the bag IS the finish: the goods are in the shop and a
           person has to look at them.

           IT STOPS AT `pending_review`, and that is the whole of the
           owner's decision. Approving is the act that lets stock and
           money move, and it belongs to somebody who has seen what came
           back — not to the counter that was handed it.

           A failure here is reported and the case still stands: goods
           that are already behind the counter are not un-taken by a
           status that would not move. */
        $submitted = $this->cases->submitForReview($idCase, $idEmployee);
        $pending = !empty($submitted['ok']);

        /* ── WHAT P13 SAYS ABOUT ITSELF, CARRIED THROUGH UNCHANGED ──
           `money_moved`, `ledger_changed` and `stock_created` are on
           every case result because the whole design of P13 rests on a
           case being a DECISION and not an action. Passing them up is
           how the counter screen can say « nothing moved » without this
           service asserting it on P13's behalf. */
        return [
            'ok' => true,
            'message' => (string) ($result['message'] ?? 'The case is open.'),
            'id' => $idCase,
            'code' => (string) ($result['code'] ?? ''),
            /* False when the status would not move. The screen says so
               rather than implying somebody has been asked to look. */
            'pending_review' => $pending,
            'money_moved' => (bool) ($result['money_moved'] ?? false),
            'stock_created' => (int) ($result['stock_created'] ?? 0),
        ];
    }
}
