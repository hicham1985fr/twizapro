<?php
/**
 * TWIZA Solidarity — holding stock back, under a lock, without moving any.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE QUOTE IS NEVER TRUSTED.                                            │
 * │                                                                         │
 * │  A P8 quote said five were sellable at some instant. By the time the    │
 * │  customer presses the button, three may be free — because somebody      │
 * │  else reserved two, or because a batch was blocked. Reserving against   │
 * │  the QUOTED number would hand out stock that is not there (ADR-127).    │
 * │                                                                         │
 * │  So everything is recomputed inside the transaction, under the locks,   │
 * │  and the quote is kept only to be REPORTED alongside the current        │
 * │  figures — so a refusal can say what changed rather than merely "no".   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * IT WRITES NO MOVEMENT. Not one. The ledger is untouched, the physical count
 * is untouched, and `stock_available` is never so much as read (ADR-118).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Reservation;

use Twiza\Solidarity\Domain\Availability\AvailabilityPolicy;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Domain\Cart\FulfillmentPolicy;
use Twiza\Solidarity\Domain\Cart\PlanPayload;
use Twiza\Solidarity\Domain\Reservation\AllocationPolicy;
use Twiza\Solidarity\Domain\Reservation\ReservationOutcome;
use Twiza\Solidarity\Domain\Reservation\ReservationStatus;
use Twiza\Solidarity\Domain\Reservation\ReservationTtlPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextRepository;
use Twiza\Solidarity\Infrastructure\Persistence\ReservationRepository;

final class ReservationService
{
    /** @var ReservationRepository */
    private $reservations;

    /** @var CartContextRepository */
    private $contexts;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReservationRepository $reservations = null,
        ?CartContextRepository $contexts = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->reservations = $reservations ?: new ReservationRepository();
        $this->contexts = $contexts ?: new CartContextRepository();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    public function clock(): Clock
    {
        return $this->clock;
    }

    /**
     * Hold the stock a cart context asked for.
     *
     * @return array<string, mixed> always an outcome, never an exception
     */
    public function reserve(int $idCartContext, ?string $idempotencyKey = null): array
    {
        try {
            return $this->attempt($idCartContext, $idempotencyKey);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            return self::outcome(ReservationOutcome::UNEXPECTED_ERROR,
                get_class($e) . ': ' . substr($e->getMessage(), 0, 180));
        }
    }

    /** @return array<string, mixed> */
    private function attempt(int $idCartContext, ?string $idempotencyKey): array
    {
        /* ONE instant for the whole request: the expiry evaluation, the TTL
           and the availability comparison all use it (ADR-100). */
        $now = $this->clock->now();

        $context = $this->contexts->findContext($idCartContext);

        if ($context === null) {
            return self::outcome(ReservationOutcome::CONTEXT_NOT_FOUND, 'No such cart context.');
        }

        $plans = $this->contexts->plansFor($idCartContext);

        if ($plans === []) {
            return self::outcome(ReservationOutcome::PLAN_MISSING, 'That context has no item plan.');
        }

        $plan = $plans[0];

        /* `immediate_only` is the only policy P9 implements. The others need
           backorders, promise dates or split shipments — machinery that does
           not exist, and pretending otherwise would leave a customer waiting
           on it (ADR-108). */
        if (!FulfillmentPolicy::isSupported((string) $context['fulfillment_policy'])) {
            return self::outcome(ReservationOutcome::POLICY_NOT_SUPPORTED,
                'Only ' . FulfillmentPolicy::IMMEDIATE_ONLY . ' can be reserved in P9.');
        }

        if (!CartContextStatus::isPresentable((string) $context['context_status'])) {
            return self::outcome(ReservationOutcome::CONTEXT_NOT_RESERVABLE,
                'The context is ' . (string) $context['context_status'] . '.');
        }

        /* The key is DERIVED, never taken from a caller: it must be stable for
           the same context and plan and different for anything else, and a
           caller-supplied key could be neither (the P5 discipline). */
        $key = $idempotencyKey ?? self::derivedKey($idCartContext, $plan);
        $payloadHash = self::payloadHash($idCartContext, $context, $plan);

        /* ── Idempotency, before any locking ────────────────────────────── */

        $existing = $this->reservations->findByIdempotencyKey($key);

        if ($existing !== null) {
            if (!hash_equals((string) $existing['payload_hash'], $payloadHash)) {
                /* Same key, different request. Refused rather than treated as
                   a replay: honouring it would silently hold a different
                   quantity than the caller believes. */
                return self::outcome(ReservationOutcome::IDEMPOTENCY_CONFLICT,
                    'That key was used for a different request.',
                    (int) $existing['id_ts_stock_reservation']);
            }

            return self::outcome(ReservationOutcome::ALREADY_RESERVED, 'Already reserved.',
                (int) $existing['id_ts_stock_reservation']);
        }

        $required = (int) $plan['requested_quantity'];
        $idProduct = (int) $plan['id_product'];
        $idAttribute = (int) $plan['id_product_attribute'];
        $idSalesPoint = (int) ($context['pickup_sales_point_id'] ?? 0);

        /* ══════════════ Everything below is under one transaction ═══════ */

        $this->db->execute('START TRANSACTION');

        try {
            /* 1. The context, locked, so it cannot be consumed underneath us. */
            $this->contexts->findByTokenHashForUpdate((string) $context['context_token_hash']);

            /* 2. A live reservation for this context already? One context
                  holds stock once; a second would double-count it. */
            $live = $this->reservations->findHoldingForContext($idCartContext, $now, true);

            if ($live !== null) {
                $this->db->execute('ROLLBACK');

                return self::outcome(ReservationOutcome::DUPLICATE_ACTIVE_RESERVATION,
                    'This context already holds a reservation.',
                    (int) $live['id_ts_stock_reservation']);
            }

            /* 3. Read the candidates ONCE, unlocked, only to learn WHICH rows
                  to lock. Nothing is decided from this read. */
            $preview = $this->reservations->candidates($idProduct, $idAttribute, $now, $idSalesPoint);

            /* 4. Lock, in a deterministic order: batches then locations, both
                  ascending. Two requests taking the same rows in the same
                  order queue; two taking them in opposite orders deadlock
                  (ADR-120). */
            $this->reservations->lockRows(
                array_column($preview, 'id_ts_stock_batch'),
                array_column($preview, 'id_ts_storage_location')
            );

            /* 5. And lock every reservation already holding those batches, so
                  a concurrent release cannot change the arithmetic between
                  our count and our insert. */
            $this->reservations->lockAffectedReservations(array_column($preview, 'id_ts_stock_batch'), $now);

            /* 6. NOW recompute. This is the read that decides. */
            $candidates = $this->reservations->candidates($idProduct, $idAttribute, $now, $idSalesPoint);
            $ranked = AllocationPolicy::rank($candidates);
            $result = AllocationPolicy::allocate($ranked, $required);

            $currentSellable = 0;
            $currentReserved = 0;
            $currentFree = 0;

            foreach ($candidates as $row) {
                $currentSellable += (int) $row['balance'];
                $currentReserved += (int) $row['reserved'];
                $currentFree += max(0, (int) $row['free']);
            }

            /* 7. Under `immediate_only` a shortfall refuses the WHOLE
                  reservation. Silently reserving four of six would leave the
                  customer expecting six (ADR-120). */
            if ($result['shortfall'] > 0) {
                $this->db->execute('ROLLBACK');

                $quoted = (int) $plan['quoted_sellable_candidate'];

                /* Two different refusals, and the difference matters: stock
                   held by others is a queue, stock that stopped being
                   sellable is an availability change (ADR-127). */
                $code = ($currentSellable < $quoted && $currentReserved === 0)
                    ? ReservationOutcome::AVAILABILITY_CHANGED
                    : ReservationOutcome::INSUFFICIENT_FREE_STOCK;

                return self::outcome($code,
                    sprintf('Asked for %d; %d free.', $required, $currentFree),
                    0,
                    [
                        'quote_sellable' => $quoted,
                        'current_sellable' => $currentSellable,
                        'current_reserved' => $currentReserved,
                        'current_free' => $currentFree,
                        'shortfall' => $result['shortfall'],
                    ]);
            }

            /* ── 8. Write it ────────────────────────────────────────────── */

            $idReservation = $this->reservations->create([
                'code' => $this->reservations->nextCode($now),
                'id_ts_cart_context' => $idCartContext,
                'id_cart' => self::nullableId($context['id_cart'] ?? null),
                'id_ts_order_context' => null,
                'reservation_status' => ReservationStatus::ACTIVE,
                'sales_channel' => (string) $context['sales_channel'],
                'availability_policy_version' => AvailabilityPolicy::VERSION,
                'allocation_policy_version' => AllocationPolicy::VERSION,
                'idempotency_key' => $key,
                'payload_hash' => $payloadHash,
                'expires_at' => ReservationTtlPolicy::expiryFor($now, (string) $context['sales_channel']),
                'confirmed_at' => null,
                'released_at' => null,
                'release_reason' => null,
                'created_by_actor_type' => 'system',
                'created_by_actor_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($idReservation <= 0) {
                /* Almost certainly the unique key on `idempotency_key`: a
                   concurrent identical request won the race. That is the
                   correct outcome, not an error. */
                $this->db->execute('ROLLBACK');
                $raced = $this->reservations->findByIdempotencyKey($key);

                return $raced === null
                    ? self::outcome(ReservationOutcome::UNEXPECTED_ERROR, 'The reservation could not be stored.')
                    : self::outcome(ReservationOutcome::ALREADY_RESERVED, 'Already reserved.',
                        (int) $raced['id_ts_stock_reservation']);
            }

            $idItem = $this->reservations->createItem([
                'id_ts_stock_reservation' => $idReservation,
                'id_ts_cart_item_plan' => (int) $plan['id_ts_cart_item_plan'],
                'id_product' => $idProduct,
                'id_product_attribute' => $idAttribute,
                'requested_quantity' => $required,
                'reserved_quantity' => $result['allocated'],
                'unreserved_quantity' => $result['shortfall'],
                'reservation_result' => ReservationOutcome::RESERVED,
                'created_at' => $now,
            ]);

            if ($idItem <= 0) {
                $this->db->execute('ROLLBACK');

                return self::outcome(ReservationOutcome::UNEXPECTED_ERROR, 'The reservation line could not be stored.');
            }

            foreach ($result['allocations'] as $allocation) {
                $written = $this->reservations->createAllocation(array_merge($allocation, [
                    'id_ts_stock_reservation' => $idReservation,
                    'id_ts_stock_reservation_item' => $idItem,
                    'created_at' => $now,
                ]));

                if ($written <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::outcome(ReservationOutcome::UNEXPECTED_ERROR, 'An allocation could not be stored.');
                }
            }

            $this->db->execute('COMMIT');

            return self::outcome(ReservationOutcome::RESERVED, 'Reserved.', $idReservation, [
                'reserved_quantity' => $result['allocated'],
                'allocations' => count($result['allocations']),
                'quote_sellable' => (int) $plan['quoted_sellable_candidate'],
                'current_sellable' => $currentSellable,
                'current_reserved' => $currentReserved,
                'current_free' => $currentFree,
                /* Said on every success, because a reservation is the one
                   thing in this module most likely to be mistaken for a
                   stock operation. */
                'ledger_changed' => false,
                'movement_created' => false,
            ]);
        } catch (\Throwable $e) {
            $this->db->execute('ROLLBACK');

            throw $e;
        }
    }

    /**
     * A key that is stable for the same request and different for any other.
     *
     * Derived from the context and the plan, never from the clock — a key
     * containing a timestamp would make every retry a new reservation, which
     * is the exact opposite of what a key is for (the P5 rule).
     *
     * @param array<string, mixed> $plan
     */
    public static function derivedKey(int $idCartContext, array $plan): string
    {
        return 'RSV-' . $idCartContext . '-' . substr(hash('sha256', implode('|', [
            (string) $idCartContext,
            (string) $plan['id_ts_cart_item_plan'],
            (string) $plan['id_product'],
            (string) $plan['id_product_attribute'],
            (string) $plan['requested_quantity'],
        ])), 0, 32);
    }

    /**
     * What this reservation is FOR, hashed.
     *
     * Compared on a repeated key so that the same key describing a different
     * request is caught rather than honoured.
     *
     * @param array<string, mixed> $context
     * @param array<string, mixed> $plan
     */
    public static function payloadHash(int $idCartContext, array $context, array $plan): string
    {
        return PlanPayload::hash([
            'plan_version' => (string) ($context['plan_version'] ?? PlanPayload::PLAN_VERSION),
            'context_reference' => (string) $idCartContext,
            'id_product' => (int) $plan['id_product'],
            'id_product_attribute' => (int) $plan['id_product_attribute'],
            'requested_quantity' => (int) $plan['requested_quantity'],
            'sales_channel' => (string) $context['sales_channel'],
            'origin_sales_point_id' => self::nullableId($context['origin_sales_point_id'] ?? null),
            'pickup_sales_point_id' => self::nullableId($context['pickup_sales_point_id'] ?? null),
            'kiosk_device_id' => null,
            'fulfillment_mode' => (string) $context['fulfillment_mode'],
            'fulfillment_policy' => (string) $context['fulfillment_policy'],
            'origin_region_id' => self::nullableId($context['origin_region_id'] ?? null),
            'availability_policy_version' => (string) $context['availability_policy_version'],
            'availability_calculated_at' => PlanPayload::normaliseTimestamp((string) $context['availability_calculated_at']),
            'quoted_status' => (string) $plan['quoted_status'],
            'quoted_physical_quantity' => (int) $plan['quoted_physical_quantity'],
            'quoted_sellable_candidate' => (int) $plan['quoted_sellable_candidate'],
            'quoted_future_supply_type' => null,
            'quoted_preparation_days_min' => null,
            'quoted_preparation_days_max' => null,
            'quoted_is_delivery_promise' => false,
            'expires_at' => PlanPayload::normaliseTimestamp((string) $context['expires_at']),
        ]);
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function outcome(string $code, string $message, int $idReservation = 0, array $extra = []): array
    {
        return array_merge([
            'outcome' => $code,
            'granted' => ReservationOutcome::isGranted($code),
            'message' => $message,
            'id_ts_stock_reservation' => $idReservation,
            /* Repeated on EVERY outcome, granted or refused. A reservation is
               the thing in this module most likely to be read as a stock
               movement, and it never is (ADR-118). */
            'ledger_changed' => false,
            'movement_created' => false,
        ], $extra);
    }

    private static function nullableId($value): ?int
    {
        if ($value === null || $value === '' || (int) $value <= 0) {
            return null;
        }

        return (int) $value;
    }
}
