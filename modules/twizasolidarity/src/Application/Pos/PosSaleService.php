<?php
/**
 * TWIZA Solidarity — a counter sale, from the shelf to the ledger.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS BUILDS NO NEW MACHINERY. IT IS THE MISSING INPUT TO MACHINERY    │
 * │  THAT HAS NEVER TURNED.                                                │
 * │                                                                        │
 * │  Six services already exist and had, between them, processed zero      │
 * │  rows: the cart plan, the order attachment, the reservation, the       │
 * │  fulfilment plan, its lifecycle and its consumption. Every one was     │
 * │  built, tested and documented against a submission path that was       │
 * │  never written.                                                        │
 * │                                                                        │
 * │  `SalesChannel` says so in as many words: pos_counter is « reserved.   │
 * │  Named so the vocabulary is stable, not because it works », and        │
 * │  `supported()` refuses it because there is « no submission path that   │
 * │  reaches this contract ».                                              │
 * │                                                                        │
 * │  This is that path.                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE SEQUENCE, AND WHY IT IS THAT ORDER
 *
 *   1  quote      the shelf is asked whether it can serve this, now
 *   2  order      PrestaShop learns a sale happened
 *   3  reserve    the units stop being available to anybody else
 *   4  attach     quote and order become one another's context — and the
 *                 cart context is CONSUMED here
 *   5  confirm    the reservation is bound to the order context
 *   6  plan       an immediate_store fulfilment, which has nothing to assemble
 *   7  consume    handover — and only here does `sale_out` reach the ledger
 *
 * Steps 3 and 4 are in that order because `attach()` consumes the context and
 * `reserve()` refuses a consumed one. Written the other way round — which is
 * how this was written first — the sale completes its paperwork and holds no
 * stock. The model is right: stock is held when the customer commits, not
 * after the record-keeping.
 *
 * Step 5 can only sit where it does: before the order exists there is nothing
 * to bind a reservation to, and `plan()` looks for a reservation bound to the
 * ORDER context while `reserve()` holds against the CART one.
 *
 * Nothing before step 7 moves stock. A counter sale looks instantaneous to the
 * customer and is six recorded facts underneath, which is what makes it
 * reconcilable afterwards.
 *
 * WHY immediate_store AND NOT store_pickup
 *
 * `FulfillmentType::IMMEDIATE_STORE` is the only type that may complete
 * directly, without `preparing` and `ready` — it has nothing to assemble
 * (P10 §2). A pickup that skipped those would mean stock left the shelf
 * without anybody having put the order together. At a counter there is no
 * assembly: the customer is holding it.
 *
 * WHAT THIS SERVICE RECORDS, AND WHAT THE TILL RECORDS BESIDE IT
 *
 * This service records a HANDOVER. That has not changed: the seven steps
 * below move stock and close a fulfillment, and none of them is a payment.
 *
 * What HAS changed is that the module no longer leaves the money claim
 * unowned. Owner decision D-1 (POS-CASH-1, 2026-09-13): `validateOrder()` was
 * already asserting that the full amount had been received, and nothing
 * verified it. `complete()` therefore ends by offering the sale to
 * `TillSessionService`, LAST and outside the handover — a drawer that refuses
 * it does not undo a sale whose goods are already across the counter, it only
 * means the day's count will be short by that amount with the report saying
 * so. See `TillPolicy::sessionIsMandatory()`, which is false by decision D-2.
 *
 * ONE LINE PER SALE
 *
 * The owner's decision when this was written, and the schema agreed: a cart
 * context holding more than one item plan was a SEVERITY_ERROR.
 *
 * THAT HAS SINCE CHANGED. A context may now hold a basket — `addLine()` puts
 * a second article into an open one and `ReservationService` holds every line
 * or none. This service still sells ONE line, because a counter sale of three
 * articles is a screen question, not a domain one, and nothing is gained by
 * widening the service before the screen that would use it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Pos;

use Twiza\Solidarity\Application\Cart\CartPlanService;
use Twiza\Solidarity\Application\Cart\OrderAttachmentService;
use Twiza\Solidarity\Application\Fulfillment\FulfillmentConsumptionService;
use Twiza\Solidarity\Application\Fulfillment\FulfillmentPlanningService;
use Twiza\Solidarity\Application\Reservation\ReservationLifecycleService;
use Twiza\Solidarity\Application\Reservation\ReservationService;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Domain\Cart\FulfillmentMode;
use Twiza\Solidarity\Domain\Cart\FulfillmentPolicy;
use Twiza\Solidarity\Domain\Cart\PlanToken;
use Twiza\Solidarity\Domain\Cart\SalesChannel;
use Twiza\Solidarity\Domain\Fulfillment\ConsumptionTransition;
use Twiza\Solidarity\Domain\SalesPoint\Capabilities;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointAuthorization;
use Twiza\Solidarity\Application\SalesPoint\SalesPointAccessService;
use Twiza\Solidarity\Application\Till\TillSessionService;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextRepository;

final class PosSaleService
{
    /** The step that failed, so a refusal says where rather than merely that. */
    public const STEP_QUOTE = 'quote';
    public const STEP_CUSTOMER = 'customer';
    public const STEP_ORDER = 'order';
    public const STEP_ATTACH = 'attach';
    public const STEP_RESERVE = 'reserve';
    public const STEP_PLAN = 'plan';
    public const STEP_HANDOVER = 'handover';

    /**
     * May THIS PERSON sell HERE.
     *
     * Its own step, before the shelf is even asked: an operator refused for
     * want of a grant must not read « quote » and go looking at stock.
     */
    public const STEP_AUTHORIZE = 'authorize';

    /**
     * What each step is called on the screen. The code stays the code; the
     * cashier reads « Reservation », translated, rather than « reserve ».
     *
     * @return array<string, string>
     */
    public static function stepLabels(): array
    {
        return [
            self::STEP_AUTHORIZE => 'Permission to sell here',
            self::STEP_QUOTE => 'Price and shelf check',
            self::STEP_CUSTOMER => 'Customer',
            self::STEP_ORDER => 'Creating the order',
            self::STEP_ATTACH => 'Linking the sale to the order',
            self::STEP_RESERVE => 'Holding the stock',
            self::STEP_PLAN => 'Preparation plan',
            self::STEP_HANDOVER => 'Handover',
        ];
    }

    /** @var CartPlanService */
    private $plans;

    /** @var OrderAttachmentService */
    private $attachments;

    /** @var ReservationService */
    private $reservations;

    /** @var FulfillmentPlanningService */
    private $planning;

    /** @var ReservationLifecycleService */
    private $lifecycle;

    /** @var FulfillmentConsumptionService */
    private $consumption;

    /** @var CounterCustomer */
    private $counterCustomer;

    /** @var CartContextRepository */
    private $contexts;

    /** @var string[] */
    private $errors = [];

    /** @var SalesPointAccessService */
    private $access;

    /** @var TillSessionService */
    private $till;

    /** @var AvailabilityService|null read-only, and only for T7 */
    private $availability;

    public function __construct(
        ?CartPlanService $plans = null,
        ?OrderAttachmentService $attachments = null,
        ?ReservationService $reservations = null,
        ?FulfillmentPlanningService $planning = null,
        ?FulfillmentConsumptionService $consumption = null,
        ?ReservationLifecycleService $lifecycle = null,
        ?CounterCustomer $counterCustomer = null,
        ?SalesPointAccessService $access = null,
        ?TillSessionService $till = null
    ) {
        $this->plans = $plans ?: new CartPlanService();
        $this->attachments = $attachments ?: new OrderAttachmentService();
        $this->reservations = $reservations ?: new ReservationService();
        $this->planning = $planning ?: new FulfillmentPlanningService();
        $this->consumption = $consumption ?: new FulfillmentConsumptionService();
        $this->lifecycle = $lifecycle ?: new ReservationLifecycleService();
        $this->counterCustomer = $counterCustomer ?: new CounterCustomer();
        $this->contexts = new CartContextRepository();
        $this->access = $access ?: new SalesPointAccessService();
        $this->till = $till ?: new TillSessionService();
    }

    /**
     * Availability, made only when a pickup order actually asks.
     *
     * Lazy and not a tenth constructor argument, for the reason
     * `CartPlanService::deviceRegistry()` gives: every existing caller
     * builds this service with the arguments it has, and a required one
     * more would be a change to all of them for a dependency that only
     * ONE of the four selling paths reaches.
     */
    private function availability(): AvailabilityService
    {
        if ($this->availability === null) {
            $this->availability = new AvailabilityService();
        }

        return $this->availability;
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Sell one line over the counter.
     *
     * @return array{ok:bool, step:string, message:string, trace:array<string,mixed>}
     */
    public function sell(
        int $idSalesPoint,
        int $idProduct,
        int $idProductAttribute,
        int $quantity,
        int $idEmployee,
        array $tenders = []
    ): array {
        $this->errors = [];
        $trace = [];

        /* An employee, or nothing. `consume()` refuses a `system` actor on its
           own — "a person asserting a physical fact" — and refusing here as
           well means the sale never starts rather than failing at step six
           with five rows already written. */
        if ($idEmployee < 1) {
            return self::refuse(self::STEP_HANDOVER,
                'A counter sale must be recorded by a signed-in employee.', $trace);
        }

        if ($quantity < 1) {
            return self::refuse(self::STEP_QUOTE, 'A sale needs a quantity of at least one.', $trace);
        }

        if ($idSalesPoint < 1) {
            return self::refuse(self::STEP_QUOTE, 'A counter sale must name its sales point.', $trace);
        }

        /* ── THE POINT MUST BE ALLOWED TO SELL OVER A COUNTER ──
           `can_sell_in_store` is a column every sales point already carries and
           that nothing in the module had ever read. The first counter sale in
           this shop's history was served from PILOT-SP-001, a point whose
           `point_type` is `warehouse` and whose `can_sell_in_store` is 0 — a
           stockroom, selling to a walk-in customer, because no code asked.

           It is checked HERE and not only in the screen that lists points,
           because a list is a convenience and a gate is a rule: the id arrives
           in a request, and a filtered dropdown stops nobody who posts a
           different one. */
        if (!$this->pointMaySellInStore($idSalesPoint)) {
            return self::refuse(self::STEP_QUOTE,
                'That sales point is not allowed to sell over a counter.', $trace);
        }

        /* ── MAY THIS PERSON SELL HERE ──
           The POINT is checked first, on purpose: « this building does not
           sell over a counter » is true whatever the operator's grants, and
           telling somebody to go and ask for an authorization that would not
           help sends them to fix the wrong thing. The same ordering the kiosk
           uses for « this machine belongs somewhere else ».

           Then the PERSON. Receiving has been authorized per building since
           P17-D6; selling — the act that takes money and consumes stock — was
           the looser of the two, and asked only whether SOMEBODY was signed
           in. A refusal here is audited by the access service itself. */
        $verdict = $this->access->authorize($idEmployee, $idSalesPoint,
            SalesPointAuthorization::OPERATION_SELL);

        if (!$verdict['allowed']) {
            $trace['authorization'] = $verdict;

            return self::refuse(self::STEP_AUTHORIZE, $verdict['reason'], $trace);
        }

        /* ── 1 · the shelf is asked ── */
        $quote = $this->plans->quote([
            'id_product' => $idProduct,
            'id_product_attribute' => $idProductAttribute,
            'quantity' => $quantity,
            'sales_channel' => SalesChannel::POS_COUNTER,
            'fulfillment_mode' => FulfillmentMode::IMMEDIATE_IN_STORE,
            'fulfillment_policy' => FulfillmentPolicy::IMMEDIATE_ONLY,
            /* BOTH, and they are not the same question (ADR-093).
               `pickup_sales_point_id` is the third argument of AvailabilityQuery
               — the point the goods would be TAKEN FROM — and it is what keeps
               this sale from being served out of another counter's shelf.
               `origin_sales_point_id` records where the sale happened. At a
               counter they coincide; naming only one would still work today
               and break the day a second point exists. The key I first wrote,
               `id_ts_sales_point`, is read by nothing. */
            'pickup_sales_point_id' => $idSalesPoint,
            'origin_sales_point_id' => $idSalesPoint,
        ]);

        $trace['quote'] = $quote;

        if (empty($quote['token']) || empty($quote['id_ts_cart_context'])) {
            return self::refuse(self::STEP_QUOTE,
                (string) ($quote['message'] ?? 'The shelf cannot serve this now.'), $trace);
        }

        return $this->complete(
            (string) $quote['token'],
            (int) $quote['id_ts_cart_context'],
            [['id_product' => $idProduct, 'id_product_attribute' => $idProductAttribute,
                'quantity' => $quantity]],
            $idSalesPoint,
            $idEmployee,
            $trace,
            $tenders
        );
    }

    /**
     * Ring more than one article, or add a line to the one already open.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE COUNTER SOLD ONE ARTICLE AT A TIME UNTIL NOW.                 │
     * │                                                                    │
     * │  Everything a basket needs was built for the kiosk and then for    │
     * │  the kiosk code: `addLine()`, a reservation that holds every line  │
     * │  or none, a cart of N lines, and the seven steps behind            │
     * │  `complete()`. A cashier serving somebody who wants three things   │
     * │  still had to ring three sales.                                    │
     * │                                                                    │
     * │  This assembles what exists. It invents nothing.                   │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * The token it returns is the caller's to hold. It is the same token the
     * kiosk holds in a visitor's cookie: proof that this basket is theirs, and
     * the only thing `attach()` will accept.
     *
     * @return array{ok:bool, token?:string, lines?:int, message:string}
     */
    public function addToBasket(
        int $idSalesPoint,
        ?string $token,
        int $idProduct,
        int $idProductAttribute,
        int $quantity
    ): array {
        if ($quantity < 1) {
            return ['ok' => false, 'message' => 'A sale needs a quantity of at least one.'];
        }

        if (!$this->pointMaySellInStore($idSalesPoint)) {
            return ['ok' => false, 'message' => 'That sales point is not allowed to sell over a counter.'];
        }

        $line = [
            'id_product' => $idProduct,
            'id_product_attribute' => $idProductAttribute,
            'quantity' => $quantity,
        ];

        /* Whether this opens a basket or extends one is decided by whether a
           LIVE context answers to the token — never by the request, which
           cannot be trusted to know. A stale token opens a new basket rather
           than failing, because a cashier with a customer waiting should not
           have to understand what expired. */
        if ($token !== null && $token !== '' && $this->openBasket($token) !== null) {
            $added = $this->plans->addLine($token, $line);

            return empty($added['accepted'])
                ? ['ok' => false, 'message' => (string) ($added['message'] ?? 'That could not be added.')]
                : ['ok' => true, 'token' => $token, 'lines' => (int) ($added['lines'] ?? 0),
                    'message' => 'Added.'];
        }

        $quote = $this->plans->quote(array_merge($line, [
            'sales_channel' => SalesChannel::POS_COUNTER,
            'fulfillment_mode' => FulfillmentMode::IMMEDIATE_IN_STORE,
            'fulfillment_policy' => FulfillmentPolicy::IMMEDIATE_ONLY,
            'pickup_sales_point_id' => $idSalesPoint,
            'origin_sales_point_id' => $idSalesPoint,
        ]));

        if (empty($quote['token'])) {
            return ['ok' => false,
                'message' => (string) ($quote['message'] ?? 'The shelf cannot serve this now.')];
        }

        return ['ok' => true, 'token' => (string) $quote['token'], 'lines' => 1, 'message' => 'Added.'];
    }

    /**
     * Sell the basket a cashier has been building.
     *
     * The lines are NOT re-quoted, unlike a kiosk list: this basket was quoted
     * at this counter, minutes ago at most, by the person about to complete it.
     * Re-quoting would throw away the context `attach()` needs and gain
     * nothing — the reservation recomputes availability under its own locks
     * regardless, which is where staleness is actually caught.
     *
     * @return array{ok:bool, step:string, message:string, trace:array<string,mixed>}
     */
    public function sellBasket(int $idSalesPoint, string $token, int $idEmployee,
        array $tenders = [], ?string $discount = null): array
    {
        $this->errors = [];
        $trace = [];

        if ($idEmployee < 1) {
            return self::refuse(self::STEP_HANDOVER,
                'A counter sale must be recorded by a signed-in employee.', $trace);
        }

        if (!$this->pointMaySellInStore($idSalesPoint)) {
            return self::refuse(self::STEP_QUOTE,
                'That sales point is not allowed to sell over a counter.', $trace);
        }

        /* ── MAY THIS PERSON SELL HERE ──
           The POINT is checked first, on purpose: « this building does not
           sell over a counter » is true whatever the operator's grants, and
           telling somebody to go and ask for an authorization that would not
           help sends them to fix the wrong thing. The same ordering the kiosk
           uses for « this machine belongs somewhere else ».

           Then the PERSON. Receiving has been authorized per building since
           P17-D6; selling — the act that takes money and consumes stock — was
           the looser of the two, and asked only whether SOMEBODY was signed
           in. A refusal here is audited by the access service itself. */
        $verdict = $this->access->authorize($idEmployee, $idSalesPoint,
            SalesPointAuthorization::OPERATION_SELL);

        if (!$verdict['allowed']) {
            $trace['authorization'] = $verdict;

            return self::refuse(self::STEP_AUTHORIZE, $verdict['reason'], $trace);
        }

        $context = $this->openBasket($token);

        if ($context === null) {
            return self::refuse(self::STEP_QUOTE,
                'That basket is no longer open. Start it again.', $trace);
        }

        /* The basket must belong to the counter completing it — the same rule
           a kiosk code obeys, and for the same reason. */
        if ((int) ($context['pickup_sales_point_id'] ?? 0) !== $idSalesPoint) {
            return self::refuse(self::STEP_QUOTE,
                'That basket belongs to a different sales point.', $trace);
        }

        $lines = [];

        foreach ($this->contexts->plansFor((int) $context['id_ts_cart_context']) as $plan) {
            $lines[] = [
                'id_product' => (int) $plan['id_product'],
                'id_product_attribute' => (int) $plan['id_product_attribute'],
                'quantity' => (int) $plan['requested_quantity'],
            ];
        }

        if ($lines === []) {
            return self::refuse(self::STEP_QUOTE, 'That basket is empty.', $trace);
        }

        return $this->complete($token, (int) $context['id_ts_cart_context'],
            $lines, $idSalesPoint, $idEmployee, $trace, $tenders, $discount);
    }

    /**
     * What a cashier is holding, so the screen can show it back.
     *
     * @return array<int, array{id_product:int, id_product_attribute:int, quantity:int}>
     */
    public function basketLines(?string $token): array
    {
        $context = ($token === null || $token === '') ? null : $this->openBasket($token);

        if ($context === null) {
            return [];
        }

        $lines = [];

        foreach ($this->contexts->plansFor((int) $context['id_ts_cart_context']) as $plan) {
            $lines[] = [
                'id_product' => (int) $plan['id_product'],
                'id_product_attribute' => (int) $plan['id_product_attribute'],
                'quantity' => (int) $plan['requested_quantity'],
            ];
        }

        return $lines;
    }

    /** Abandon a basket rather than leave it to expire. */
    public function cancelBasket(?string $token): bool
    {
        $context = ($token === null || $token === '') ? null : $this->openBasket($token);

        if ($context === null) {
            return false;
        }

        return $this->contexts->transition((int) $context['id_ts_cart_context'],
            CartContextStatus::QUOTED, CartContextStatus::CANCELLED);
    }

    /**
     * The context behind a token, only while it is still open.
     *
     * @return array<string, mixed>|null
     */
    private function openBasket(string $token): ?array
    {
        if (!PlanToken::isWellFormed($token)) {
            return null;
        }

        $context = $this->contexts->findByTokenHash(PlanToken::hash($token));

        if ($context === null
            || (string) $context['context_status'] !== CartContextStatus::QUOTED
        ) {
            return null;
        }

        return $context;
    }

    /**
     * Serve a list a visitor built on a kiosk.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE LINES ARE RE-QUOTED. THE KIOSK'S QUOTE IS NOT REUSED.         │
     * │                                                                    │
     * │  Two reasons, and the second is the one that decided it.           │
     * │                                                                    │
     * │  The kiosk reserved nothing and told the visitor so, in as many    │
     * │  words. Minutes passed; somebody else may have bought the last     │
     * │  one. Availability at the moment of SALE is the only figure that   │
     * │  means anything, and re-quoting is how you get it.                 │
     * │                                                                    │
     * │  And `attach()` wants the PLAINTEXT token, which exists once, in   │
     * │  the visitor's browser, and is never stored — that is the whole    │
     * │  point of it. The cashier has a code, not a token. Storing the     │
     * │  plaintext so the counter could reuse the context would trade the  │
     * │  one security property this chain has for a saving of nothing.     │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * THE CODE IS SINGLE-USE, and that is enforced by moving the kiosk's own
     * context to `superseded` BEFORE the sale runs. A cashier serving the same
     * list twice is the failure that matters here — the visitor is standing
     * there, and the second person with the same code is not.
     *
     * @return array{ok:bool, step:string, message:string, trace:array<string,mixed>}
     */
    public function sellList(int $idSalesPoint, string $code, int $idEmployee,
        array $tenders = []): array
    {
        $this->errors = [];
        $trace = [];

        if ($idEmployee < 1) {
            return self::refuse(self::STEP_HANDOVER,
                'A counter sale must be recorded by a signed-in employee.', $trace);
        }

        if (!$this->pointMaySellInStore($idSalesPoint)) {
            return self::refuse(self::STEP_QUOTE,
                'That sales point is not allowed to sell over a counter.', $trace);
        }

        /* ── MAY THIS PERSON SELL HERE ──
           The POINT is checked first, on purpose: « this building does not
           sell over a counter » is true whatever the operator's grants, and
           telling somebody to go and ask for an authorization that would not
           help sends them to fix the wrong thing. The same ordering the kiosk
           uses for « this machine belongs somewhere else ».

           Then the PERSON. Receiving has been authorized per building since
           P17-D6; selling — the act that takes money and consumes stock — was
           the looser of the two, and asked only whether SOMEBODY was signed
           in. A refusal here is audited by the access service itself. */
        $verdict = $this->access->authorize($idEmployee, $idSalesPoint,
            SalesPointAuthorization::OPERATION_SELL);

        if (!$verdict['allowed']) {
            $trace['authorization'] = $verdict;

            return self::refuse(self::STEP_AUTHORIZE, $verdict['reason'], $trace);
        }

        $list = $this->findList($code, $idSalesPoint);
        $trace['list'] = $list;

        if (empty($list['ok'])) {
            return self::refuse(self::STEP_QUOTE, (string) $list['message'], $trace);
        }

        $lines = $list['lines'];

        /* ── THE CODE IS SPENT FIRST ──
           Before anything is quoted, ordered or moved. If the sale then fails,
           the visitor's list is gone and they have to pick again — which is
           annoying. Spending it afterwards means that a sale which failed
           halfway leaves a code that still works, and a second cashier can
           serve it while the first is still reading the error. Of the two, only
           one hands out the same goods twice. */
        if (!$this->contexts->transition(
            (int) $list['id_ts_cart_context'],
            CartContextStatus::SUBMITTED,
            CartContextStatus::SUPERSEDED
        )) {
            return self::refuse(self::STEP_QUOTE,
                'That list could not be claimed. It may already have been served.', $trace);
        }

        /* ── RE-QUOTED, AGAINST TODAY'S SHELF ──
           The first line opens the context; the rest join it. `addLine()`
           refuses a duplicate article, which the kiosk already refused — both,
           because a reservation must not depend on the writer of the row it
           reads. */
        $first = array_shift($lines);
        $quote = $this->plans->quote([
            'id_product' => (int) $first['id_product'],
            'id_product_attribute' => (int) $first['id_product_attribute'],
            'quantity' => (int) $first['quantity'],
            'sales_channel' => SalesChannel::POS_COUNTER,
            'fulfillment_mode' => FulfillmentMode::IMMEDIATE_IN_STORE,
            'fulfillment_policy' => FulfillmentPolicy::IMMEDIATE_ONLY,
            'pickup_sales_point_id' => $idSalesPoint,
            'origin_sales_point_id' => $idSalesPoint,
        ]);

        $trace['quote'] = $quote;

        if (empty($quote['token']) || empty($quote['id_ts_cart_context'])) {
            return self::refuse(self::STEP_QUOTE,
                (string) ($quote['message'] ?? 'The shelf cannot serve this now.'), $trace);
        }

        $token = (string) $quote['token'];

        foreach ($lines as $line) {
            $added = $this->plans->addLine($token, [
                'id_product' => (int) $line['id_product'],
                'id_product_attribute' => (int) $line['id_product_attribute'],
                'quantity' => (int) $line['quantity'],
            ]);

            $trace['line_' . (int) $line['id_product']] = $added;

            if (empty($added['accepted'])) {
                return self::refuse(self::STEP_QUOTE,
                    (string) ($added['message'] ?? 'A line of that list cannot be served now.'), $trace);
            }
        }

        return $this->complete(
            $token,
            (int) $quote['id_ts_cart_context'],
            $list['lines'],
            $idSalesPoint,
            $idEmployee,
            $trace,
            $tenders
        );
    }

    /**
     * The kiosk list behind a code, if this counter may serve it.
     *
     * The code is the context's own id, so there is nothing to look up twice
     * and nothing that can drift out of step with it.
     *
     * @return array<string, mixed>
     */
    public function findList(string $code, int $idSalesPoint): array
    {
        $id = (int) preg_replace('/[^0-9]/', '', $code);

        if ($id < 1) {
            return ['ok' => false, 'message' => 'That is not a kiosk code.'];
        }

        $context = $this->contexts->findContext($id);

        if ($context === null || (string) $context['sales_channel'] !== SalesChannel::KIOSK) {
            return ['ok' => false, 'message' => 'No kiosk list answers to that code.'];
        }

        /* ── THE LIST BELONGS TO THIS SHOWROOM ──
           A code read out over the telephone must not let one counter sell
           another showroom's shelf — which is the same reason the kiosk itself
           is bound to one sales point. */
        if ((int) ($context['pickup_sales_point_id'] ?? 0) !== $idSalesPoint) {
            return ['ok' => false, 'message' => 'That list belongs to a different sales point.'];
        }

        if ((string) $context['context_status'] === CartContextStatus::SUPERSEDED) {
            return ['ok' => false, 'message' => 'That list has already been served.'];
        }

        if ((string) $context['context_status'] !== CartContextStatus::SUBMITTED) {
            return ['ok' => false,
                'message' => 'That list is ' . (string) $context['context_status'] . ' and cannot be served.'];
        }

        $lines = [];

        foreach ($this->contexts->plansFor($id) as $plan) {
            $lines[] = [
                'id_product' => (int) $plan['id_product'],
                'id_product_attribute' => (int) $plan['id_product_attribute'],
                'quantity' => (int) $plan['requested_quantity'],
            ];
        }

        if ($lines === []) {
            return ['ok' => false, 'message' => 'That list is empty.'];
        }

        return [
            'ok' => true,
            'message' => '',
            'id_ts_cart_context' => $id,
            'code' => 'K-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT),
            'kiosk_device_id' => (string) ($context['kiosk_device_id'] ?? ''),
            'created_at' => (string) ($context['created_at'] ?? ''),
            'lines' => $lines,
        ];
    }
    /**
     * Steps 2 to 7, for a context that has already been quoted.
     *
     * Factored out when the counter learned to pick up a kiosk code: that path
     * quotes differently — several lines, against today's shelf rather than the
     * visitor's — and then needs exactly this, unchanged. A second copy of an
     * order this delicate is a second place to get it wrong.
     *
     * @param array<int, array{id_product:int, id_product_attribute:int, quantity:int}> $lines
     * @param array<string, mixed>                                                      $trace
     *
     * @return array{ok:bool, step:string, message:string, trace:array<string,mixed>}
     */
    private function complete(
        string $token,
        int $idContext,
        array $lines,
        int $idSalesPoint,
        int $idEmployee,
        array $trace,
        array $tenders = [],
        /* ONLY THE BASKET CARRIES ONE. See `AdminTsPosController`: a
           discount is asked for on the sale being BUILT, not on a shelf row
           whose form already holds a quantity, a cash box, a card box and a
           slip number. A cashier who must discount rings the articles into
           the basket first, which is one press and keeps the shelf legible. */
        ?string $discount = null
    ): array {
        /* ── 2 · PrestaShop learns a sale happened ── */
        $order = $this->counterCustomer->createOrder($lines, $idSalesPoint, $idEmployee, $discount);
        $trace['order'] = $order;

        if (empty($order['id_order'])) {
            return self::refuse(self::STEP_ORDER,
                (string) ($order['message'] ?? 'The order could not be created.'), $trace);
        }

        /* ── 3 · the units stop being available to anybody else ──
           BEFORE the attachment, not after. `attach()` marks the context
           CONSUMED, and `reserve()` only accepts one that is still
           presentable — quoted, submitted or attached_to_cart. Reserving
           afterwards refuses with « the context is consumed », which is what
           the first working run did: order created, context attached, and no
           stock held for it. The model is right and the order I wrote was
           wrong: stock is held when the customer commits, not after the
           paperwork. */
        $reserved = $this->reservations->reserve($idContext, 'pos:' . $order['id_order']);
        $trace['reserve'] = $reserved;

        if (empty($reserved['id_ts_stock_reservation'])) {
            return self::refuse(self::STEP_RESERVE,
                (string) ($reserved['message'] ?? 'The stock could not be reserved.'), $trace);
        }

        /* ── 4 · quote and order become one another's context, and the
               context is consumed ── */
        $attached = $this->attachments->attach(
            $token,
            (int) $order['id_order'],
            (int) $order['id_cart'],
            SalesChannel::POS_COUNTER
        );

        $trace['attach'] = $attached;

        if (empty($attached['id_ts_order_context'])) {
            return self::refuse(self::STEP_ATTACH,
                (string) ($attached['message'] ?? 'The sale could not be attached to its quote.'), $trace);
        }

        /* ── 5 · the reservation is bound to the order it holds stock for ──
           `reserve()` holds stock against the CART context; `plan()` looks for a
           reservation bound to the ORDER context. `confirm()` is the hinge, and
           it is the only step that can be: before the order exists there is
           nothing to bind to, and after the attachment the two contexts finally
           both exist. Leaving it out produced a held reservation and a planning
           step that could not see it — « no reservation is bound to that order
           context » — which is the integrity check
           `reservation_confirmed_without_order_context` reading from the other
           side. */
        $confirmed = $this->lifecycle->confirm($idContext, (int) $attached['id_ts_order_context']);
        $trace['confirm'] = $confirmed;

        if (empty($confirmed['ok'])) {
            return self::refuse(self::STEP_RESERVE,
                (string) ($confirmed['message'] ?? 'The reservation could not be bound to the order.'), $trace);
        }

        /* ── 6 · an immediate_store fulfilment ── */
        $planned = $this->planning->plan(
            (int) $attached['id_ts_order_context'], 'employee', $idEmployee);

        $trace['plan'] = $planned;

        if (empty($planned['id_ts_order_fulfillment'])) {
            return self::refuse(self::STEP_PLAN,
                (string) ($planned['message'] ?? 'The sale could not be planned.'), $trace);
        }

        /* ── 7 · handover — the only step that moves stock ── */
        $consumed = $this->consumption->consume(
            (int) $planned['id_ts_order_fulfillment'],
            ConsumptionTransition::HANDOVER,
            'employee',
            $idEmployee,
            'Counter sale at sales point ' . $idSalesPoint . '.'
        );

        $trace['handover'] = $consumed;

        if (empty($consumed['ok'])) {
            return self::refuse(self::STEP_HANDOVER,
                (string) ($consumed['message'] ?? 'The handover could not be recorded.'), $trace);
        }

        /* ── THE DRAWER, AFTER THE GOODS HAVE GONE ──
           Last, and deliberately unable to fail the sale. By this line the
           stock movement exists, the order exists and the customer is holding
           the article; refusing here would not undo any of that, it would only
           mean the day's count is short with no explanation.

           So the result is put in the trace and the sale still succeeds. What
           happens when no till is open is that the Z report says how many
           sales had no movement — which is the honest failure mode of an
           ADVISORY session (owner decision D-2, `TillPolicy::
           sessionIsMandatory()`). */
        $trace['till'] = $this->till->recordSale(
            $idSalesPoint,
            $idEmployee,
            (int) ($trace['order']['id_order'] ?? 0),
            (string) ($trace['order']['total'] ?? '0'),
            $tenders
        );

        return [
            'ok' => true,
            'step' => self::STEP_HANDOVER,
            'message' => 'Sold and handed over.',
            'trace' => $trace,
        ];
    }

    /**
     * May this point hand goods to somebody standing in front of it?
     *
     * Three conditions, all already recorded, none of them inferred: the point
     * is active, its governance status is `active`, and it declares
     * `can_sell_in_store`. A point that fails any of them is not a counter —
     * it is a warehouse, a closed shop, or a plan.
     *
     * Read straight from the row rather than through `SalesPointRepository`,
     * which loads translations and geography this decision does not need.
     */
    private function pointMaySellInStore(int $idSalesPoint): bool
    {
        $row = \Db::getInstance()->getRow(
            'SELECT `active`, `status`, `' . bqSQL(Capabilities::CAN_SELL_IN_STORE) . '` AS `may_sell`
               FROM `' . _DB_PREFIX_ . 'ts_sales_point`
              WHERE `id_ts_sales_point` = ' . (int) $idSalesPoint
        );

        if (!$row) {
            return false;
        }

        return (int) $row['active'] === 1
            && (string) $row['status'] === 'active'
            && (int) $row['may_sell'] === 1;
    }

    /**
     * @param array<string, mixed> $trace
     *
     * @return array{ok:bool, step:string, message:string, trace:array<string,mixed>}
     */
    private static function refuse(string $step, string $message, array $trace): array
    {
        return ['ok' => false, 'step' => $step, 'message' => $message, 'trace' => $trace];
    }
    /* ═══════════════════ T7 · ORDERS COLLECTED LATER ═══════════════════ */

    public const STEP_NOWHERE = 'nowhere';
    public const STEP_PICKUP = 'pickup';

    /**
     * Order an article this counter does not hold, for collection later.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THIS IS THE SEVEN-STEP SALE, STOPPED AFTER FIVE.                  │
     * │                                                                    │
     * │  Order, reserve, attach, bind, plan — and then nothing. No          │
     * │  handover, because the goods are in another town; no till, because │
     * │  the customer pays when they collect (D-T5). A pickup order that   │
     * │  took money today would be money in a drawer for goods nobody has  │
     * │  moved yet.                                                        │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * ── THE TWO POINTS ARE NOT THE SAME POINT, AND TODAY IS THE DAY ──
     *
     * `PosSaleService::sell()` says of the counter sale: « at a counter they
     * coincide; naming only one would still work today and break the day a
     * second point exists » (ADR-093). Here they part:
     *
     *   pickup_sales_point_id  the shelf the units are TAKEN FROM
     *   origin_sales_point_id  the counter where the customer asked
     *
     * Get them the wrong way round and the reservation holds stock on a
     * shelf that never had any, while the shelf that does keeps offering it.
     *
     * ── ONLY WHAT EXISTS (D-T4) ──
     *
     * An approved offer means a cooperative CAN supply, not that a unit
     * exists. Measured 2026-09-18: of 35 articles a Casablanca cashier can
     * point at, 20 exist nowhere at all. Those are refused here by name, and
     * the screen offers to record the customer's interest instead — a
     * promise nobody can keep is worse than « we will ask them ».
     *
     * @param array{id_product: int, id_product_attribute: int, quantity: int} $line
     *
     * @return array<string, mixed>
     */
    public function orderForPickup(int $idSalesPoint, int $idEmployee, array $line): array
    {
        $trace = [];

        $verdict = $this->access->authorize($idEmployee, $idSalesPoint,
            SalesPointAuthorization::OPERATION_SELL);

        if (!$verdict['allowed']) {
            return self::refuse(self::STEP_AUTHORIZE,
                'This employee may not take an order at that showroom.', $trace);
        }

        $quantity = max(1, (int) ($line['quantity'] ?? 1));
        $holder = $this->shelfHolding((int) $line['id_product'], $quantity);
        $trace['holder'] = $holder;

        if ($holder < 1) {
            /* Named, not generic: « nowhere » is the one refusal this screen
               has an answer for, and the caller offers it. */
            return self::refuse(self::STEP_NOWHERE,
                'No showroom holds enough of that to promise it.', $trace);
        }

        $quote = $this->plans->quote([
            'id_product' => (int) $line['id_product'],
            'id_product_attribute' => (int) ($line['id_product_attribute'] ?? 0),
            'quantity' => $quantity,
            'sales_channel' => SalesChannel::POS_COUNTER,
            'fulfillment_mode' => FulfillmentMode::STORE_PICKUP,
            /* IMMEDIATE_ONLY still: the policy is about backordering, and
               D-T4 says this orders only what already exists. */
            'fulfillment_policy' => FulfillmentPolicy::IMMEDIATE_ONLY,
            'pickup_sales_point_id' => $holder,
            'origin_sales_point_id' => $idSalesPoint,
        ]);

        $trace['quote'] = $quote;

        if (empty($quote['token'])) {
            return self::refuse(self::STEP_QUOTE,
                (string) ($quote['message'] ?? 'That article could not be quoted.'), $trace);
        }

        $token = (string) $quote['token'];
        $context = $this->contexts->findByTokenHash(PlanToken::hash($token));

        if ($context === null) {
            return self::refuse(self::STEP_QUOTE, 'The quote went missing.', $trace);
        }

        $idContext = (int) $context['id_ts_cart_context'];
        $lines = [[
            'id_product' => (int) $line['id_product'],
            'id_product_attribute' => (int) ($line['id_product_attribute'] ?? 0),
            'quantity' => $quantity,
        ]];

        /* THE ORDER IS RUNG AT THE COUNTER THAT TOOK IT, not at the shelf
           the goods come from: the customer asked here and collects here. */
        $order = $this->counterCustomer->createOrder($lines, $idSalesPoint, $idEmployee, null);
        $trace['order'] = $order;

        if (empty($order['id_order'])) {
            return self::refuse(self::STEP_ORDER,
                (string) ($order['message'] ?? 'The order could not be created.'), $trace);
        }

        $reserved = $this->reservations->reserve($idContext, 'pickup:' . $order['id_order']);
        $trace['reserve'] = $reserved;

        if (empty($reserved['id_ts_stock_reservation'])) {
            return self::refuse(self::STEP_RESERVE,
                (string) ($reserved['message'] ?? 'The stock could not be held.'), $trace);
        }

        $attached = $this->attachments->attach($token, (int) $order['id_order'],
            (int) $order['id_cart'], SalesChannel::POS_COUNTER);

        $trace['attach'] = $attached;

        if (empty($attached['id_ts_order_context'])) {
            return self::refuse(self::STEP_ATTACH,
                (string) ($attached['message'] ?? 'The order could not be attached to its quote.'), $trace);
        }

        $confirmed = $this->lifecycle->confirm($idContext,
            (int) $attached['id_ts_order_context']);

        $trace['confirm'] = $confirmed;

        if (empty($confirmed['ok'])) {
            return self::refuse(self::STEP_RESERVE,
                (string) ($confirmed['message'] ?? 'The hold could not be bound to the order.'), $trace);
        }

        /* `FulfillmentType::forDeliveryMode()` reads the context's mode, so
           this plans a STORE_PICKUP without being told to. The type is
           declared, mapped and checked already — it had simply never been
           created by anything. */
        $planned = $this->planning->plan(
            (int) $attached['id_ts_order_context'], 'employee', $idEmployee);

        $trace['plan'] = $planned;

        if (empty($planned['id_ts_order_fulfillment'])) {
            return self::refuse(self::STEP_PLAN,
                (string) ($planned['message'] ?? 'The order could not be planned.'), $trace);
        }

        /* AND IT STOPS HERE. Nothing consumed, nothing in the drawer. */
        return [
            'ok' => true,
            'step' => self::STEP_PLAN,
            'id_order' => (int) $order['id_order'],
            'id_ts_order_fulfillment' => (int) $planned['id_ts_order_fulfillment'],
            'held_at' => $holder,
            'collect_at' => $idSalesPoint,
            'message' => 'The order is placed and the goods are held.',
            'trace' => $trace,
        ];
    }

    /**
     * Hand a held order over, and take the money now (D-T5).
     *
     * The mirror of `orderForPickup()`: that one stopped before the handover
     * and the drawer, and this is the two of them. `ConsumptionTransition`
     * has carried a PICKUP since P10 and nothing had ever used it.
     *
     * @param array<int, array<string, mixed>> $tenders
     *
     * @return array<string, mixed>
     */
    public function collectPickup(int $idFulfillment, int $idSalesPoint, int $idEmployee,
        array $tenders = []): array
    {
        $trace = [];

        $verdict = $this->access->authorize($idEmployee, $idSalesPoint,
            SalesPointAuthorization::OPERATION_SELL);

        if (!$verdict['allowed']) {
            return self::refuse(self::STEP_AUTHORIZE,
                'This employee may not hand an order over at that showroom.', $trace);
        }

        $consumed = $this->consumption->consume($idFulfillment,
            ConsumptionTransition::PICKUP, 'employee', $idEmployee,
            'Collected at sales point ' . $idSalesPoint . '.');

        $trace['pickup'] = $consumed;

        if (empty($consumed['ok'])) {
            return self::refuse(self::STEP_PICKUP,
                (string) ($consumed['message'] ?? 'The goods could not be handed over.'), $trace);
        }

        /* THE DRAWER, AFTER THE GOODS HAVE GONE — the same order the counter
           sale obeys. A till that refuses does not un-hand the goods; it
           means this sale is not counted, which is legal (D-2) and said. */
        $idOrder = (int) ($consumed['id_order'] ?? 0);
        $trace['till'] = $idOrder > 0
            ? $this->till->recordSale($idSalesPoint, $idOrder, $idEmployee, $tenders)
            : null;

        return [
            'ok' => true,
            'step' => self::STEP_PICKUP,
            'id_order' => $idOrder,
            'counted' => is_array($trace['till']) && !empty($trace['till']['ok']),
            'message' => 'The order was collected.',
            'trace' => $trace,
        ];
    }

    /**
     * Which shelf holds enough of an article to promise it.
     *
     * The most, then the lowest id — deterministic, because two cashiers
     * asking the same question a second apart must be sent to the same
     * shelf or they will both promise the last jar.
     *
     * Not a policy class: there is exactly one rule and it is this sentence.
     * When it grows a second — nearest town, oldest stock, fairest to a
     * cooperative — it becomes one.
     */
    private function shelfHolding(int $idProduct, int $quantity): int
    {
        $best = 0;
        $most = 0;

        foreach ($this->availability()->salesPointSummary($idProduct) as $row) {
            $sellable = (int) ($row['sellable'] ?? 0);

            if ($sellable < $quantity) {
                continue;
            }

            $point = (int) ($row['id_ts_sales_point'] ?? 0);

            if ($sellable > $most || ($sellable === $most && $point < $best)) {
                $most = $sellable;
                $best = $point;
            }
        }

        return $best;
    }
}
