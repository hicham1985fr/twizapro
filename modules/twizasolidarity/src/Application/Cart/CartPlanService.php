<?php
/**
 * TWIZA Solidarity — turning an availability answer into a quote.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A QUOTE IS NOT A RESERVATION. NOTHING IS HELD (ADR-102).              │
 * │                                                                         │
 * │  This service writes no movement, touches no batch, and does not so     │
 * │  much as look at `stock_available`. Two customers can quote the last    │
 * │  jar within the same second and both quotes are honest: each is a       │
 * │  faithful record of what availability said at one instant, and neither  │
 * │  is a claim about what will still be true when they press the button.   │
 * │                                                                         │
 * │  `sellable_now` at quote time means "there was stock a moment ago",     │
 * │  never "this stock is yours". P8 deliberately does not prevent two      │
 * │  identical quotes, because preventing them would BE a reservation, and  │
 * │  reservation is P9's problem with P9's locking.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Cart;

use Twiza\Solidarity\Application\Availability\AvailabilityService;
use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Domain\Cart\FulfillmentMode;
use Twiza\Solidarity\Domain\Cart\FulfillmentPolicy;
use Twiza\Solidarity\Domain\Cart\PlanPayload;
use Twiza\Solidarity\Domain\Cart\PlanToken;
use Twiza\Solidarity\Domain\Cart\SalesChannel;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextRepository;
use Twiza\Solidarity\Infrastructure\Persistence\KioskDeviceRepository;

final class CartPlanService
{
    /**
     * The most different articles one basket may hold.
     *
     * See `addLine()`: every line's candidate rows are locked inside one
     * reservation transaction, so an unbounded basket is an unbounded lock
     * set. Twenty is a number a counter will not reach and a script will.
     */
    public const MAX_BASKET_LINES = 20;

    /**
     * What each kiosk refusal means, in the words of the job it implies.
     *
     * Keyed by `KioskDeviceRepository`'s own constants so the two cannot drift
     * into saying different things about the same state.
     */
    public const KIOSK_REFUSAL_MESSAGES = [
        KioskDeviceRepository::REFUSAL_UNKNOWN =>
            'No kiosk is registered under that key.',
        KioskDeviceRepository::REFUSAL_NOT_IN_SERVICE =>
            'That kiosk is registered but not in service.',
        KioskDeviceRepository::REFUSAL_OTHER_POINT =>
            'That kiosk belongs to a different sales point.',
        KioskDeviceRepository::REFUSAL_NO_POINT =>
            'A kiosk quote must say which sales point it is standing in.',
    ];

    /** @var CartContextRepository */
    private $contexts;

    /** @var AvailabilityService */
    private $availability;

    /** @var Clock */
    private $clock;

    /** @var KioskDeviceRepository|null */
    private $devices;

    public function __construct(
        ?CartContextRepository $contexts = null,
        ?AvailabilityService $availability = null,
        ?Clock $clock = null
    ) {
        $this->contexts = $contexts ?: new CartContextRepository();
        $this->clock = $clock ?: new Clock();
        /* The SAME clock reaches availability, so the quote's instant and the
           availability calculation's instant are one instant, not two
           readings a few milliseconds apart (ADR-100). */
        $this->availability = $availability ?: new AvailabilityService(null, $this->clock);
    }

    /**
     * The device registry, made only when a kiosk actually asks.
     *
     * Lazy and not a constructor argument, deliberately: every existing
     * caller builds this service with three arguments, and a fourth required
     * one would be a change to every one of them for a dependency that only
     * two of the five sales channels ever reach.
     */
    private function deviceRegistry(): KioskDeviceRepository
    {
        if ($this->devices === null) {
            $this->devices = new KioskDeviceRepository();
        }

        return $this->devices;
    }
    public function clock(): Clock
    {
        return $this->clock;
    }

    /**
     * Quote one product line and issue a token for it.
     *
     * @param array<string, mixed> $request
     *
     * @return array<string, mixed> the outcome; `token` is present ONLY on success
     *                              and is the only time the plaintext ever exists
     */
    public function quote(array $request): array
    {
        $idProduct = (int) ($request['id_product'] ?? 0);
        $idAttribute = (int) ($request['id_product_attribute'] ?? 0);
        $quantity = (int) ($request['quantity'] ?? 0);
        $channel = (string) ($request['sales_channel'] ?? SalesChannel::ONLINE_WEB);
        $mode = (string) ($request['fulfillment_mode'] ?? FulfillmentMode::HOME_DELIVERY);
        $policy = (string) ($request['fulfillment_policy'] ?? FulfillmentPolicy::IMMEDIATE_ONLY);

        /* ── Refuse before doing any work ───────────────────────────────── */

        if ($quantity <= 0) {
            return self::refusal('quantity_not_positive', 'A quote needs a quantity of at least one.');
        }

        if ($idProduct <= 0) {
            return self::refusal('product_required', 'A quote needs a product.');
        }

        if (!SalesChannel::isSupported($channel)) {
            /* Declared-but-unsupported channels are refused rather than
               stored. A context on a channel with no submission path could
               never be consumed — an orphan by construction. */
            return self::refusal('channel_not_supported',
                SalesChannel::isValid($channel)
                    ? 'That sales channel is declared but not yet operational.'
                    : 'That sales channel does not exist.');
        }

        if (!FulfillmentMode::isValid($mode)) {
            return self::refusal('fulfillment_mode_invalid', 'That fulfilment mode does not exist.');
        }

        if (!FulfillmentPolicy::isSupported($policy)) {
            return self::refusal('fulfillment_policy_not_supported',
                'Only "' . FulfillmentPolicy::IMMEDIATE_ONLY . '" is implemented; the others need reservation.');
        }

        if (SalesChannel::requiresDevice($channel)) {
            $deviceKey = (string) ($request['kiosk_device_id'] ?? '');

            /* A kiosk order with no device is untraceable back to a machine,
               and a kiosk estate that cannot say which machine sold what is
               not one anybody can run. */
            if ($deviceKey === '') {
                return self::refusal('kiosk_device_required', 'A kiosk quote must name its device.');
            }

            /* ── AND THE MACHINE MUST BE ONE THAT EXISTS ──
               Naming a device was all P8 could ask for, because no registry
               said which devices there were: the column took whatever string
               arrived. `ts_kiosk_device` (schema 35) is that statement, so the
               question can now be the real one — is this a commissioned
               machine, and is it standing in the showroom whose shelf this
               basket is about to promise?

               A machine in one showroom quoting against another's stock
               promises goods in a town the customer is not standing in. */
            $refusal = $this->deviceRegistry()->refusalFor($deviceKey,
                (int) (self::nullableId($request['pickup_sales_point_id'] ?? null) ?? 0));

            if ($refusal !== '') {
                /* FOUR CODES, NOT ONE. « Register this machine », « put it in
                   service », « it belongs to another showroom » and « it has
                   no showroom » are four different jobs for whoever is
                   standing in front of the dark screen. */
                return self::refusal($refusal, self::KIOSK_REFUSAL_MESSAGES[$refusal]
                    ?? 'That kiosk may not take an order here.');
            }
        }

        /* ── Ask availability. ONE instant for the whole request ────────── */

        $now = $this->clock->now();
        /* The argument order matters and is easy to get wrong: quantity is
           the SEVENTH parameter, not the third. The third is the sales
           point the goods would be taken FROM, which is a different
           question entirely (ADR-093). */
        $query = new AvailabilityQuery(
            $idProduct,
            $idAttribute,
            (int) (self::nullableId($request['pickup_sales_point_id'] ?? null) ?? 0),
            0,
            (int) (self::nullableId($request['origin_region_id'] ?? null) ?? 0),
            0,
            $quantity
        );

        if (!$query->isValid()) {
            return self::refusal('product_required', 'That product reference is not usable.');
        }

        $answer = $this->availability->answer($query);

        if ($answer->status() === \Twiza\Solidarity\Domain\Availability\AvailabilityStatus::INVALID_CATALOGUE_REFERENCE) {
            return self::refusal('catalogue_reference_invalid',
                'That product or combination does not resolve in the catalogue.');
        }

        /* ── Freeze it ──────────────────────────────────────────────────── */

        $token = PlanToken::generate();
        $tokenHash = PlanToken::hash($token);
        $expiresAt = PlanToken::expiryFor($now, $channel);

        $preparation = $answer->preparation();
        $futureSupply = null;

        foreach ($answer->supplyOptions() as $option) {
            if (!$option->isPresentStock()) {
                $futureSupply = $option->type();
                break;
            }
        }

        $context = [
            'id_cart' => null,
            'context_token_hash' => $tokenHash,
            'context_status' => CartContextStatus::QUOTED,
            'sales_channel' => $channel,
            'origin_sales_point_id' => self::nullableId($request['origin_sales_point_id'] ?? null),
            'kiosk_device_id' => self::nullableString($request['kiosk_device_id'] ?? null),
            'fulfillment_mode' => $mode,
            'fulfillment_policy' => $policy,
            'origin_region_id' => self::nullableId($request['origin_region_id'] ?? null),
            'pickup_sales_point_id' => self::nullableId($request['pickup_sales_point_id'] ?? null),
            'availability_policy_version' => $answer->policyVersion(),
            'availability_calculated_at' => $answer->computedAt(),
            'plan_version' => PlanPayload::PLAN_VERSION,
            'expires_at' => $expiresAt,
            'consumed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $idContext = $this->contexts->createContext($context);

        if ($idContext <= 0) {
            return self::refusal('context_not_persisted', 'The quote could not be stored.');
        }

        /* The payload is built from what we just stored, and hashed. The
           hash is a fact about the plan, computed here and NEVER accepted
           from a caller (ADR-103). */
        $payload = self::buildPayload($idContext, $context, [
            'id_product' => $idProduct,
            'id_product_attribute' => $idAttribute,
            'requested_quantity' => $quantity,
            'quoted_status' => $answer->status(),
            'quoted_physical_quantity' => $answer->physicalOnHand(),
            'quoted_sellable_candidate' => $answer->sellableCandidate(),
            'quoted_future_supply_type' => $futureSupply,
            'quoted_preparation_days_min' => $preparation === null ? null : $preparation->minDays(),
            'quoted_preparation_days_max' => $preparation === null ? null : $preparation->maxDays(),
        ]);

        $planHash = PlanPayload::hash($payload);

        $idPlan = $this->contexts->createPlan([
            'id_ts_cart_context' => $idContext,
            'id_product' => $idProduct,
            'id_product_attribute' => $idAttribute,
            'requested_quantity' => $quantity,
            'quoted_status' => $answer->status(),
            'quoted_physical_quantity' => $answer->physicalOnHand(),
            'quoted_sellable_candidate' => $answer->sellableCandidate(),
            'quoted_future_supply_type' => $futureSupply,
            'quoted_preparation_days_min' => $preparation === null ? null : $preparation->minDays(),
            'quoted_preparation_days_max' => $preparation === null ? null : $preparation->maxDays(),
            /* Always 0. A preparation range is not a delivery promise
               (ADR-092b), and P8 makes no promises at all. */
            'quoted_is_delivery_promise' => 0,
            'availability_policy_version' => $answer->policyVersion(),
            'availability_calculated_at' => $answer->computedAt(),
            'plan_payload_hash' => $planHash,
            'created_at' => $now,
        ]);

        if ($idPlan <= 0) {
            $this->contexts->markFailed($idContext, $now);

            return self::refusal('plan_not_persisted', 'The quote line could not be stored.');
        }

        /* ── THE MACHINE SAYS IT IS ALIVE ──
           Written here and not when somebody opens its settings page: a
           showroom manager looking at a dark screen asks « when did it last
           do anything? », and a timestamp that moved because an employee
           edited a label answers a different question.

           After the plan is stored, so a device that quoted is a device that
           produced something; and its failure costs nothing — a heartbeat is
           not worth refusing a sale over. */
        if (SalesChannel::requiresDevice($channel)) {
            $this->deviceRegistry()->touch((string) ($request['kiosk_device_id'] ?? ''));
        }

        return [
            'accepted' => true,
            /* The ONLY time the plaintext exists outside the caller's hand.
               It is not stored, not logged, and not returned again. */
            'token' => $token,
            'token_fingerprint' => PlanToken::fingerprint($tokenHash),
            'id_ts_cart_context' => $idContext,
            'id_ts_cart_item_plan' => $idPlan,
            'plan_payload_hash' => $planHash,
            'expires_at' => $expiresAt,
            'availability_policy_version' => $answer->policyVersion(),
            'availability_calculated_at' => $answer->computedAt(),
            'quoted_status' => $answer->status(),
            'quoted_sellable_candidate' => $answer->sellableCandidate(),
            'quoted_physical_quantity' => $answer->physicalOnHand(),
            /* Stated in the payload, every time, so no caller can read a
               sellable figure as a holding. */
            'reservation_state' => 'not_reserved',
            'is_delivery_promise' => false,
        ];
    }

    /**
     * Quote a second article into a basket that is already open.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THE SCHEMA WAS ALWAYS A BASKET. NOTHING USED IT.                  │
     * │                                                                    │
     * │  `ts_cart_context` holds the facts a basket shares — channel,      │
     * │  mode, policy, sales point, device, token, expiry — and            │
     * │  `ts_cart_item_plan` holds one row per LINE, each with its own     │
     * │  quote and its own payload hash. `ts_stock_reservation_item` and   │
     * │  `ts_fulfillment_item` are plural for the same reason.             │
     * │                                                                    │
     * │  What was missing was a way to make the second row, and a          │
     * │  reservation that looked past the first.                           │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * WHY A TOKEN AND NOT AN ID
     *
     * The plaintext token is the caller's proof that this basket is theirs. A
     * bare context id is a number a kiosk visitor could increment, and adding
     * a line to somebody else's basket is a way to change what they are about
     * to buy. Every other reader of a context works this way.
     *
     * WHAT THE LINE MAY NOT CHANGE
     *
     * Channel, fulfilment mode, policy, sales point, device and region come
     * from the CONTEXT and are not read from the request. They are facts about
     * the basket, not the article: a basket half collected at a counter and
     * half delivered is a different feature, and silently letting a second
     * line redefine them would produce one.
     *
     * WHAT IT DOES NOT EXTEND
     *
     * The expiry. A token's lifetime is a security property — 600 seconds at a
     * kiosk, which stands in a public place — and a basket that pushed it back
     * with every added line would never expire while somebody kept shopping.
     * A basket is finished inside the window its first line opened.
     *
     * @param array<string, mixed> $request
     *
     * @return array<string, mixed>
     */
    public function addLine(string $token, array $request): array
    {
        $idProduct = (int) ($request['id_product'] ?? 0);
        $idAttribute = (int) ($request['id_product_attribute'] ?? 0);
        $quantity = (int) ($request['quantity'] ?? 0);

        if (!PlanToken::isWellFormed($token)) {
            return self::refusal('token_malformed', 'That is not a basket token.');
        }

        if ($quantity <= 0) {
            return self::refusal('quantity_not_positive', 'A line needs a quantity of at least one.');
        }

        if ($idProduct <= 0) {
            return self::refusal('product_required', 'A line needs a product.');
        }

        $context = $this->contexts->findByTokenHash(PlanToken::hash($token));

        if ($context === null) {
            return self::refusal('context_not_found', 'No basket answers to that token.');
        }

        $now = $this->clock->now();
        $idContext = (int) $context['id_ts_cart_context'];

        /* ── The basket must still be open ──
           QUOTED only, and not the wider « presentable » set a reservation
           accepts: once a context is SUBMITTED the customer has pressed the
           button, and once it is ATTACHED_TO_CART a PrestaShop cart is
           already mirroring it. Adding a line after either would change what
           somebody is in the middle of buying. */
        if ((string) $context['context_status'] !== CartContextStatus::QUOTED) {
            return self::refusal('context_not_open',
                'That basket is ' . (string) $context['context_status'] . ' and no longer takes lines.');
        }

        if (PlanToken::hasExpired((string) $context['expires_at'], $now)) {
            return self::refusal('context_expired', 'That basket has expired.');
        }

        $existing = $this->contexts->plansFor($idContext);

        /* ── One line per article ──
           A second line for the same product is not a bigger order, it is two
           claims on the same shelf: the reservation allocates each line from
           the same free stock and would hand out the same units twice. The
           caller re-quotes with the total instead. */
        foreach ($existing as $line) {
            if ((int) $line['id_product'] === $idProduct
                && (int) $line['id_product_attribute'] === $idAttribute
            ) {
                return self::refusal('line_already_in_basket',
                    'That article is already in this basket; change its quantity instead.');
            }
        }

        /* ── A ceiling, because the reservation locks every line's rows in
              one transaction ──
           An unbounded basket is an unbounded lock set held for as long as it
           takes to allocate it, which is how one shopper stops a shop. Twenty
           is not a law of nature; it is a number a showroom counter will not
           reach and a script will. */
        if (count($existing) >= self::MAX_BASKET_LINES) {
            return self::refusal('basket_full',
                'A basket holds at most ' . self::MAX_BASKET_LINES . ' different articles.');
        }

        /* ── Ask availability, against the context's own sales point ──
           Same third-argument trap as `quote()`: the point the goods would be
           TAKEN FROM, and the quantity is the seventh parameter. */
        $query = new AvailabilityQuery(
            $idProduct,
            $idAttribute,
            (int) (self::nullableId($context['pickup_sales_point_id'] ?? null) ?? 0),
            0,
            (int) (self::nullableId($context['origin_region_id'] ?? null) ?? 0),
            0,
            $quantity
        );

        if (!$query->isValid()) {
            return self::refusal('product_required', 'That product reference is not usable.');
        }

        $answer = $this->availability->answer($query);

        if ($answer->status() === \Twiza\Solidarity\Domain\Availability\AvailabilityStatus::INVALID_CATALOGUE_REFERENCE) {
            return self::refusal('catalogue_reference_invalid',
                'That product or combination does not resolve in the catalogue.');
        }

        $preparation = $answer->preparation();
        $futureSupply = null;

        foreach ($answer->supplyOptions() as $option) {
            if (!$option->isPresentStock()) {
                $futureSupply = $option->type();
                break;
            }
        }

        $line = [
            'id_product' => $idProduct,
            'id_product_attribute' => $idAttribute,
            'requested_quantity' => $quantity,
            'quoted_status' => $answer->status(),
            'quoted_physical_quantity' => $answer->physicalOnHand(),
            'quoted_sellable_candidate' => $answer->sellableCandidate(),
            'quoted_future_supply_type' => $futureSupply,
            'quoted_preparation_days_min' => $preparation === null ? null : $preparation->minDays(),
            'quoted_preparation_days_max' => $preparation === null ? null : $preparation->maxDays(),
            /* This line's own instant, which is later than the first line's
               and is what its hash must freeze. */
            'availability_policy_version' => $answer->policyVersion(),
            'availability_calculated_at' => $answer->computedAt(),
        ];

        $planHash = PlanPayload::hash(self::buildPayload($idContext, $context, $line));

        $idPlan = $this->contexts->createPlan(array_merge($line, [
            'id_ts_cart_context' => $idContext,
            /* Always 0. A preparation range is not a delivery promise. */
            'quoted_is_delivery_promise' => 0,
            'plan_payload_hash' => $planHash,
            'created_at' => $now,
        ]));

        if ($idPlan <= 0) {
            /* The CONTEXT is not failed here, unlike `quote()`. There, a plan
               that will not store leaves a context with no line — an orphan.
               Here the basket already holds lines the customer chose, and
               throwing them away because the fourth would not store would be
               a worse answer than « that one did not go in ». */
            return self::refusal('plan_not_persisted', 'That line could not be added to the basket.');
        }

        return [
            'accepted' => true,
            /* No token. The caller already holds it; reissuing it on every
               line would put it in one more log for no gain. */
            'id_ts_cart_context' => $idContext,
            'id_ts_cart_item_plan' => $idPlan,
            'plan_payload_hash' => $planHash,
            'lines' => count($existing) + 1,
            'expires_at' => (string) $context['expires_at'],
            'availability_policy_version' => $answer->policyVersion(),
            'availability_calculated_at' => $answer->computedAt(),
            'quoted_status' => $answer->status(),
            'quoted_sellable_candidate' => $answer->sellableCandidate(),
            'quoted_physical_quantity' => $answer->physicalOnHand(),
            'reservation_state' => 'not_reserved',
            'is_delivery_promise' => false,
        ];
    }
    /**
     * Change what a line in an open basket asks for.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THIS OPERATION WAS NAMED BY A REFUSAL BEFORE IT EXISTED.          │
     * │                                                                    │
     * │  `addLine()` refuses a second line for the same article with       │
     * │  « change its quantity instead » — and until now there was no way  │
     * │  to. The terminal's basket found it: a cashier who taps the same   │
     * │  tile twice meant two, and was told to do something impossible.    │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * IT RE-QUOTES. Availability was ANSWERED for the old quantity, so the
     * status, the sellable candidate, the policy version and the instant it
     * was computed all describe a question nobody is asking any more. Writing
     * a new `requested_quantity` beside the old answer would leave a row that
     * contradicts itself and a payload hash that freezes a pairing which no
     * longer exists.
     *
     * A quantity of zero is NOT a removal. `removeLine()` says that, and a
     * caller that meant to remove must say so — silently turning a mistyped
     * zero into a deletion is how a basket loses a line nobody dropped.
     *
     * @param array<string, mixed> $request
     *
     * @return array<string, mixed>
     */
    public function setLineQuantity(string $token, array $request): array
    {
        $idProduct = (int) ($request['id_product'] ?? 0);
        $idAttribute = (int) ($request['id_product_attribute'] ?? 0);
        $quantity = (int) ($request['quantity'] ?? 0);

        if (!PlanToken::isWellFormed($token)) {
            return self::refusal('token_malformed', 'That is not a basket token.');
        }

        if ($quantity <= 0) {
            return self::refusal('quantity_not_positive',
                'A line needs a quantity of at least one. Remove it instead.');
        }

        $context = $this->contexts->findByTokenHash(PlanToken::hash($token));

        if ($context === null) {
            return self::refusal('context_not_found', 'No basket answers to that token.');
        }

        $now = $this->clock->now();
        $idContext = (int) $context['id_ts_cart_context'];

        /* The same gate `addLine()` keeps, for the same reason: once a context
           is submitted or attached, somebody is in the middle of buying it. */
        if ((string) $context['context_status'] !== CartContextStatus::QUOTED) {
            return self::refusal('context_not_open',
                'That basket is ' . (string) $context['context_status'] . ' and no longer takes changes.');
        }

        if (PlanToken::hasExpired((string) $context['expires_at'], $now)) {
            return self::refusal('context_expired', 'That basket has expired.');
        }

        $plan = null;

        foreach ($this->contexts->plansFor($idContext) as $line) {
            if ((int) $line['id_product'] === $idProduct
                && (int) $line['id_product_attribute'] === $idAttribute
            ) {
                $plan = $line;
                break;
            }
        }

        if ($plan === null) {
            return self::refusal('line_not_in_basket', 'That article is not in this basket.');
        }

        /* ── ASK AVAILABILITY AGAIN, FOR THE NEW NUMBER ──
           The same query `addLine()` builds, with the same third-argument
           trap: the point the goods would be TAKEN FROM, quantity seventh. */
        $query = new AvailabilityQuery(
            $idProduct,
            $idAttribute,
            (int) (self::nullableId($context['pickup_sales_point_id'] ?? null) ?? 0),
            0,
            (int) (self::nullableId($context['origin_region_id'] ?? null) ?? 0),
            0,
            $quantity
        );

        if (!$query->isValid()) {
            return self::refusal('product_required', 'That product reference is not usable.');
        }

        $answer = $this->availability->answer($query);

        if ($answer->status() === \Twiza\Solidarity\Domain\Availability\AvailabilityStatus::INVALID_CATALOGUE_REFERENCE) {
            return self::refusal('catalogue_reference_invalid',
                'That product or combination does not resolve in the catalogue.');
        }

        $preparation = $answer->preparation();
        $futureSupply = null;

        foreach ($answer->supplyOptions() as $option) {
            if (!$option->isPresentStock()) {
                $futureSupply = $option->type();
                break;
            }
        }

        $line = [
            'id_product' => $idProduct,
            'id_product_attribute' => $idAttribute,
            'requested_quantity' => $quantity,
            'quoted_status' => $answer->status(),
            'quoted_physical_quantity' => $answer->physicalOnHand(),
            'quoted_sellable_candidate' => $answer->sellableCandidate(),
            'quoted_future_supply_type' => $futureSupply,
            'quoted_preparation_days_min' => $preparation === null ? null : $preparation->minDays(),
            'quoted_preparation_days_max' => $preparation === null ? null : $preparation->maxDays(),
            'availability_policy_version' => $answer->policyVersion(),
            'availability_calculated_at' => $answer->computedAt(),
        ];

        $planHash = PlanPayload::hash(self::buildPayload($idContext, $context, $line));

        $written = $this->contexts->replacePlanQuote(
            (int) $plan['id_ts_cart_item_plan'],
            $idContext,
            array_merge($line, ['plan_payload_hash' => $planHash])
        );

        if (!$written) {
            return self::refusal('plan_not_persisted', 'That line could not be changed.');
        }

        return [
            'accepted' => true,
            'id_ts_cart_context' => $idContext,
            'id_ts_cart_item_plan' => (int) $plan['id_ts_cart_item_plan'],
            'plan_payload_hash' => $planHash,
            'expires_at' => (string) $context['expires_at'],
            'availability_policy_version' => $answer->policyVersion(),
            'availability_calculated_at' => $answer->computedAt(),
            'quoted_status' => $answer->status(),
            'quoted_sellable_candidate' => $answer->sellableCandidate(),
            'quoted_physical_quantity' => $answer->physicalOnHand(),
            'reservation_state' => 'not_reserved',
            'is_delivery_promise' => false,
        ];
    }

    /**
     * Take one line out of an open basket.
     *
     * NOTHING IS RELEASED, because nothing was held: a basket holds quotes,
     * and stock is reserved only when the sale is rung. Removing a line frees
     * no units and needs no compensating movement.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  AND THE LAST LINE DOES NOT GO AT ALL.                             │
     * │                                                                    │
     * │  The first draft said « the last line may go too, and the context  │
     * │  stays » — reasoning that an empty basket is one a cashier is      │
     * │  still building. That was WRONG, and the module has said so since  │
     * │  P4: `cart_context_without_plan` is a SEVERITY_ERROR, and          │
     * │  `quote()` fails a context outright rather than leave one with no  │
     * │  line — it calls that an orphan.                                   │
     * │                                                                    │
     * │  The integrity checks found it within minutes of the first probe.  │
     * │  The SECOND draft cancelled the context instead — and that was     │
     * │  wrong too: the check has NO STATUS FILTER, so a cancelled empty   │
     * │  context trips it just the same.                                   │
     * │                                                                    │
     * │  So the last line is REFUSED, and the refusal names what the       │
     * │  cashier meant: clear the sale. `cancelBasket()` keeps the plan    │
     * │  and closes the context, and no orphan is ever created.            │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * @param array<string, mixed> $request
     *
     * @return array<string, mixed>
     */
    public function removeLine(string $token, array $request): array
    {
        $idProduct = (int) ($request['id_product'] ?? 0);
        $idAttribute = (int) ($request['id_product_attribute'] ?? 0);

        if (!PlanToken::isWellFormed($token)) {
            return self::refusal('token_malformed', 'That is not a basket token.');
        }

        $context = $this->contexts->findByTokenHash(PlanToken::hash($token));

        if ($context === null) {
            return self::refusal('context_not_found', 'No basket answers to that token.');
        }

        if ((string) $context['context_status'] !== CartContextStatus::QUOTED) {
            return self::refusal('context_not_open',
                'That basket is ' . (string) $context['context_status'] . ' and no longer takes changes.');
        }

        $idContext = (int) $context['id_ts_cart_context'];
        $existing = $this->contexts->plansFor($idContext);
        $plan = null;

        foreach ($existing as $line) {
            if ((int) $line['id_product'] === $idProduct
                && (int) $line['id_product_attribute'] === $idAttribute
            ) {
                $plan = $line;
                break;
            }
        }

        if ($plan === null) {
            return self::refusal('line_not_in_basket', 'That article is not in this basket.');
        }

        /* ── THE LAST LINE DOES NOT GO ──
           A context with no plan is an orphan by the module's own
           definition — `cart_context_without_plan` is a SEVERITY_ERROR
           WITH NO STATUS FILTER, so even a cancelled empty context trips
           it, and no empty one has existed in the module's whole life.

           So emptying a basket is not a sequence of removals ending in
           one that leaves nothing: it is `cancelBasket()`, which keeps
           the plan and closes the context. Refused by name, the way
           `addLine()` refuses a duplicate and names the alternative. */
        if (count($existing) <= 1) {
            return self::refusal('last_line_in_basket',
                'That is the only article in this basket; clear the sale instead.');
        }

        if (!$this->contexts->deletePlan((int) $plan['id_ts_cart_item_plan'], $idContext)) {
            return self::refusal('plan_not_removed', 'That line could not be removed.');
        }

        $left = count($this->contexts->plansFor($idContext));

        return [
            'accepted' => true,
            'id_ts_cart_context' => $idContext,
            'lines' => $left,
        ];
    }

    /**
     * Rebuild the canonical payload for a stored context and plan.
     *
     * Used at quote time and again at attachment time — the SAME function, so
     * a hash that verified when issued cannot fail later for a reason that is
     * really a second implementation of the serialisation (ADR-103).
     *
     * @param array<string, mixed> $context
     * @param array<string, mixed> $plan
     *
     * @return array<string, mixed>
     */
    public static function buildPayload(int $idContext, array $context, array $plan): array
    {
        return [
            'plan_version' => (string) ($context['plan_version'] ?? PlanPayload::PLAN_VERSION),
            'context_reference' => (string) $idContext,
            'id_product' => (int) $plan['id_product'],
            'id_product_attribute' => (int) $plan['id_product_attribute'],
            'requested_quantity' => (int) $plan['requested_quantity'],
            'sales_channel' => (string) $context['sales_channel'],
            'origin_sales_point_id' => self::nullableId($context['origin_sales_point_id'] ?? null),
            'pickup_sales_point_id' => self::nullableId($context['pickup_sales_point_id'] ?? null),
            'kiosk_device_id' => self::nullableString($context['kiosk_device_id'] ?? null),
            'fulfillment_mode' => (string) $context['fulfillment_mode'],
            'fulfillment_policy' => (string) $context['fulfillment_policy'],
            'origin_region_id' => self::nullableId($context['origin_region_id'] ?? null),
            /* ── THE LINE'S OWN INSTANT, NOT THE CONTEXT'S ──
               A context with one line was quoted once and the two agree. A
               BASKET is quoted line by line: the second article is asked
               about later, against a shelf that may have moved, and a payload
               claiming it was priced at the first line's instant would be
               false about the one fact this hash exists to freeze.

               Measured before changing it: of the 10 plans on this shop, 0
               differ from their context on either column, so no stored hash
               moves. The fallback keeps a row written before the plan columns
               existed verifiable. */
            'availability_policy_version' => (string) ($plan['availability_policy_version']
                ?? $context['availability_policy_version']),
            'availability_calculated_at' => PlanPayload::normaliseTimestamp(
                (string) ($plan['availability_calculated_at'] ?? $context['availability_calculated_at'])),
            'quoted_status' => (string) $plan['quoted_status'],
            'quoted_physical_quantity' => (int) $plan['quoted_physical_quantity'],
            'quoted_sellable_candidate' => (int) $plan['quoted_sellable_candidate'],
            'quoted_future_supply_type' => self::nullableString($plan['quoted_future_supply_type'] ?? null),
            'quoted_preparation_days_min' => self::nullableId($plan['quoted_preparation_days_min'] ?? null),
            'quoted_preparation_days_max' => self::nullableId($plan['quoted_preparation_days_max'] ?? null),
            /* Hard-coded false, not read from the row. If a future edit ever
               sets that column to 1, the hash stops matching and attachment
               refuses — which is the loudest possible way to find out that
               something started making delivery promises. */
            'quoted_is_delivery_promise' => false,
            'expires_at' => PlanPayload::normaliseTimestamp((string) $context['expires_at']),
        ];
    }

    /** @return array<string, mixed> */
    private static function refusal(string $code, string $message): array
    {
        return [
            'accepted' => false,
            'refusal_code' => $code,
            'message' => $message,
            'reservation_state' => 'not_reserved',
        ];
    }

    private static function nullableId($value): ?int
    {
        if ($value === null || $value === '' || (int) $value <= 0) {
            return null;
        }

        return (int) $value;
    }

    private static function nullableString($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
