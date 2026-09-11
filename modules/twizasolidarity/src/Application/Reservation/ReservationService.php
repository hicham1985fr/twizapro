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

        /* ┌────────────────────────────────────────────────────────────────┐
           │  THIS USED TO READ `$plan = $plans[0];`.                       │
           │                                                                │
           │  Everything around it was already plural — the reservation     │
           │  ITEM table, the fulfilment ITEM table, the planner's          │
           │  `matchLines()` that pairs items against order lines. One      │
           │  assignment held the whole module to a single article, and a   │
           │  basket with a second line would have had it silently          │
           │  ignored: reserved one, sold two.                              │
           └────────────────────────────────────────────────────────────────┘

           ONE LINE PER ARTICLE, ENFORCED HERE TOO. `addLine()` refuses a
           duplicate, but a reservation must not depend on the writer of the
           row it reads. Two lines for the same article draw from the same
           candidate rows, so each would be satisfiable alone and both
           together would allocate the same units twice — a shortfall the
           arithmetic never reports. */
        $seen = [];

        foreach ($plans as $candidatePlan) {
            $pair = (int) $candidatePlan['id_product'] . ':' . (int) $candidatePlan['id_product_attribute'];

            if (isset($seen[$pair])) {
                return self::outcome(ReservationOutcome::BASKET_MALFORMED,
                    'That basket holds product ' . (int) $candidatePlan['id_product'] . ' twice.');
            }

            $seen[$pair] = true;
        }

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
        $key = $idempotencyKey ?? self::derivedKeyForBasket($idCartContext, $plans);
        $payloadHash = self::basketPayloadHash($idCartContext, $context, $plans);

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

            /* 3. Read the candidates for EVERY line ONCE, unlocked, only to
                  learn which rows to lock. Nothing is decided from this read.

                  The previews are gathered for all lines before anything is
                  locked, because the lock has to be taken in ONE global
                  ascending order. Locking line by line — line A takes batch
                  7, then line B takes batch 3, while a second basket takes
                  them the other way round — is the textbook deadlock, and it
                  would appear only under two simultaneous baskets, which is
                  to say in a busy showroom and never in a test (ADR-120). */
            $previewBatches = [];
            $previewLocations = [];

            foreach ($plans as $line) {
                $preview = $this->reservations->candidates(
                    (int) $line['id_product'], (int) $line['id_product_attribute'], $now, $idSalesPoint);

                foreach ($preview as $row) {
                    $previewBatches[(int) $row['id_ts_stock_batch']] = true;
                    $previewLocations[(int) $row['id_ts_storage_location']] = true;
                }
            }

            $batchIds = array_keys($previewBatches);
            $locationIds = array_keys($previewLocations);
            sort($batchIds);
            sort($locationIds);

            /* 4. Lock, in that one deterministic order: batches then
                  locations, both ascending. */
            $this->reservations->lockRows($batchIds, $locationIds);

            /* 5. And lock every reservation already holding those batches, so
                  a concurrent release cannot change the arithmetic between
                  our count and our insert. */
            $this->reservations->lockAffectedReservations($batchIds, $now);

            /* 6. NOW recompute, line by line. This is the read that decides.

                  Each line is allocated independently and that is sound
                  because no two lines can draw from the same rows: a batch
                  carries one product AND one combination, `candidates()`
                  filters on both exactly, and a basket holding the same
                  article twice was refused above. */
            $allocated = [];
            $currentSellable = 0;
            $currentReserved = 0;
            $currentFree = 0;

            foreach ($plans as $line) {
                $required = (int) $line['requested_quantity'];
                $candidates = $this->reservations->candidates(
                    (int) $line['id_product'], (int) $line['id_product_attribute'], $now, $idSalesPoint);
                $result = AllocationPolicy::allocate(AllocationPolicy::rank($candidates), $required);

                $lineSellable = 0;
                $lineReserved = 0;
                $lineFree = 0;

                foreach ($candidates as $row) {
                    $lineSellable += (int) $row['balance'];
                    $lineReserved += (int) $row['reserved'];
                    $lineFree += max(0, (int) $row['free']);
                }

                $currentSellable += $lineSellable;
                $currentReserved += $lineReserved;
                $currentFree += $lineFree;

                /* 7. Under `immediate_only` a shortfall refuses the WHOLE
                      basket, not the line. Reserving two of three articles
                      and telling the customer at the counter which one they
                      cannot have is a partial order, and a partial order is
                      what `immediate_and_backorder` is for — a policy this
                      phase still does not implement (ADR-108, ADR-120). */
                if ($result['shortfall'] > 0) {
                    $this->db->execute('ROLLBACK');

                    $quoted = (int) $line['quoted_sellable_candidate'];

                    /* Two different refusals, and the difference matters:
                       stock held by others is a queue, stock that stopped
                       being sellable is an availability change (ADR-127). */
                    $code = ($lineSellable < $quoted && $lineReserved === 0)
                        ? ReservationOutcome::AVAILABILITY_CHANGED
                        : ReservationOutcome::INSUFFICIENT_FREE_STOCK;

                    return self::outcome($code,
                        sprintf('Asked for %d; %d free.', $required, $lineFree),
                        0,
                        [
                            /* The figures are the FAILING LINE's, not the
                               basket's. « 12 free » summed over three
                               articles would be true and useless: the
                               question is which article stopped the sale. */
                            'id_ts_cart_item_plan' => (int) $line['id_ts_cart_item_plan'],
                            'id_product' => (int) $line['id_product'],
                            'id_product_attribute' => (int) $line['id_product_attribute'],
                            'quote_sellable' => $quoted,
                            'current_sellable' => $lineSellable,
                            'current_reserved' => $lineReserved,
                            'current_free' => $lineFree,
                            'shortfall' => $result['shortfall'],
                        ]);
                }

                $allocated[] = ['plan' => $line, 'result' => $result];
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

            /* One reservation, one ITEM per line, and that item's own
               allocations under it. The tables were always shaped this way;
               only the writer assumed there would be one of them. */
            $reservedTotal = 0;
            $allocationCount = 0;

            foreach ($allocated as $entry) {
                $line = $entry['plan'];
                $result = $entry['result'];

                $idItem = $this->reservations->createItem([
                    'id_ts_stock_reservation' => $idReservation,
                    'id_ts_cart_item_plan' => (int) $line['id_ts_cart_item_plan'],
                    'id_product' => (int) $line['id_product'],
                    'id_product_attribute' => (int) $line['id_product_attribute'],
                    'requested_quantity' => (int) $line['requested_quantity'],
                    'reserved_quantity' => $result['allocated'],
                    /* Always 0 here: a shortfall on any line refused the whole
                       basket several steps ago. The column is written from the
                       arithmetic rather than hard-coded, so if that ever stops
                       being true the row says so instead of lying. */
                    'unreserved_quantity' => $result['shortfall'],
                    'reservation_result' => ReservationOutcome::RESERVED,
                    'created_at' => $now,
                ]);

                if ($idItem <= 0) {
                    $this->db->execute('ROLLBACK');

                    return self::outcome(ReservationOutcome::UNEXPECTED_ERROR,
                        'The reservation line could not be stored.');
                }

                foreach ($result['allocations'] as $allocation) {
                    $written = $this->reservations->createAllocation(array_merge($allocation, [
                        'id_ts_stock_reservation' => $idReservation,
                        'id_ts_stock_reservation_item' => $idItem,
                        'created_at' => $now,
                    ]));

                    if ($written <= 0) {
                        $this->db->execute('ROLLBACK');

                        return self::outcome(ReservationOutcome::UNEXPECTED_ERROR,
                            'An allocation could not be stored.');
                    }

                    ++$allocationCount;
                }

                $reservedTotal += (int) $result['allocated'];
            }

            $this->db->execute('COMMIT');

            return self::outcome(ReservationOutcome::RESERVED, 'Reserved.', $idReservation, [
                'reserved_quantity' => $reservedTotal,
                'allocations' => $allocationCount,
                /* New, and the reason the rest of these numbers are sums. */
                'lines' => count($allocated),
                'quote_sellable' => array_sum(array_map(static function (array $entry): int {
                    return (int) $entry['plan']['quoted_sellable_candidate'];
                }, $allocated)),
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
     * A key for a whole basket, and the SAME key as before for a single line.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  FOUR RESERVATIONS ALREADY EXIST ON THIS SHOP.                     │
     * │                                                                    │
     * │  Their `idempotency_key` was derived from one plan. If this        │
     * │  function returned something else for a one-line context, a retry  │
     * │  of any of them would compute a key nothing answers to and make a  │
     * │  SECOND reservation holding the same stock — the precise failure   │
     * │  an idempotency key exists to prevent, introduced by the change    │
     * │  that was meant to make baskets possible.                          │
     * │                                                                    │
     * │  So one line delegates, byte for byte, and a test pins it.         │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * For a basket the lines are sorted before hashing: the same basket read
     * back in a different row order must key the same, and `plansFor()` makes
     * no ordering promise this function may rely on.
     *
     * @param array<int, array<string, mixed>> $plans
     */
    public static function derivedKeyForBasket(int $idCartContext, array $plans): string
    {
        if (count($plans) === 1) {
            return self::derivedKey($idCartContext, $plans[array_key_first($plans)]);
        }

        $parts = [];

        foreach ($plans as $plan) {
            $parts[] = implode('|', [
                (string) $plan['id_ts_cart_item_plan'],
                (string) $plan['id_product'],
                (string) $plan['id_product_attribute'],
                (string) $plan['requested_quantity'],
            ]);
        }

        sort($parts);

        return 'RSV-' . $idCartContext . '-' . substr(hash('sha256',
            (string) $idCartContext . '|' . implode('||', $parts)), 0, 32);
    }

    /**
     * What a whole basket is FOR, hashed — and unchanged for a single line.
     *
     * Same reasoning as `derivedKeyForBasket()`: a stored `payload_hash` that
     * stopped matching would turn every retry of an existing reservation into
     * an `idempotency_conflict`, which reads as « somebody is attacking this »
     * and would in fact be « we changed the hash ».
     *
     * @param array<string, mixed>            $context
     * @param array<int, array<string, mixed>> $plans
     */
    public static function basketPayloadHash(int $idCartContext, array $context, array $plans): string
    {
        if (count($plans) === 1) {
            return self::payloadHash($idCartContext, $context, $plans[array_key_first($plans)]);
        }

        $hashes = [];

        foreach ($plans as $plan) {
            $hashes[] = self::payloadHash($idCartContext, $context, $plan);
        }

        sort($hashes);

        return hash('sha256', implode('|', $hashes));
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
            /* ── THE DEVICE, WHICH THIS USED TO HARD-CODE TO NULL ──
               Harmless while kiosks were a vocabulary and nothing else: no
               context on this shop names a device, so nothing stored moves.
               It stops being harmless the moment two machines stand in the
               same showroom, because two baskets with identical contents on
               different kiosks would hash identically and a repeated key
               would be read as a replay of the other machine's request. */
            'kiosk_device_id' => self::nullableString($context['kiosk_device_id'] ?? null),
            'fulfillment_mode' => (string) $context['fulfillment_mode'],
            'fulfillment_policy' => (string) $context['fulfillment_policy'],
            'origin_region_id' => self::nullableId($context['origin_region_id'] ?? null),
            /* The LINE's own instant, for the same reason as
               `CartPlanService::buildPayload()`: a basket is quoted line by
               line. Measured before changing: 0 of the 10 plans on this shop
               differ from their context, so no stored hash moves. */
            'availability_policy_version' => (string) ($plan['availability_policy_version']
                ?? $context['availability_policy_version']),
            'availability_calculated_at' => PlanPayload::normaliseTimestamp(
                (string) ($plan['availability_calculated_at'] ?? $context['availability_calculated_at'])),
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

    private static function nullableString($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
    private static function nullableId($value): ?int
    {
        if ($value === null || $value === '' || (int) $value <= 0) {
            return null;
        }

        return (int) $value;
    }
}
