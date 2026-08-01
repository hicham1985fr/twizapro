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

final class CartPlanService
{
    /** @var CartContextRepository */
    private $contexts;

    /** @var AvailabilityService */
    private $availability;

    /** @var Clock */
    private $clock;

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

        if (SalesChannel::requiresDevice($channel) && (string) ($request['kiosk_device_id'] ?? '') === '') {
            /* A kiosk order with no device is untraceable back to a machine,
               and a kiosk estate that cannot say which machine sold what is
               not one anybody can run. */
            return self::refusal('kiosk_device_required', 'A kiosk quote must name its device.');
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
            'availability_policy_version' => (string) $context['availability_policy_version'],
            'availability_calculated_at' => PlanPayload::normaliseTimestamp((string) $context['availability_calculated_at']),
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
