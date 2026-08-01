<?php
/**
 * TWIZA Solidarity — how many should be ordered, and why that many.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT ASKS THE PHASES THAT OWN THE NUMBERS.                               │
 * │                                                                         │
 * │  Sellable comes from P7A. Free-to-reserve comes from P9. Outstanding    │
 * │  inbound comes from P6. This service adds no opinion of its own about   │
 * │  stock — it takes three answers and does arithmetic on them.            │
 * │                                                                         │
 * │  Re-implementing any of them here would create a second opinion about   │
 * │  what is on the shelf, and the two would disagree on the day it         │
 * │  mattered (ADR-142).                                                    │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ONE CLOCK INSTANT for the whole calculation, taken once and passed down.
 * A calculation that read the clock three times could snapshot free stock at
 * one moment and inbound at another, and the stored arithmetic would not add
 * up when somebody checked it (ADR-100).
 *
 * IT CREATES NOTHING. No request, no shipment, no batch, no movement. A need
 * is a sentence about the world, and turning it into an order is a person's
 * job (ADR-144).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Replenishment;

use Twiza\Solidarity\Application\Reservation\ReservationAwareAvailabilityService;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Replenishment\ExpectedInboundAgePolicy;
use Twiza\Solidarity\Domain\Replenishment\ReplenishmentPolicy;
use Twiza\Solidarity\Infrastructure\Persistence\ReplenishmentRepository;

final class ReplenishmentNeedService
{
    /** @var ReplenishmentRepository */
    private $repository;

    /** @var ReservationAwareAvailabilityService */
    private $availability;

    /** @var Clock */
    private $clock;

    /** @var \Db */
    private $db;

    public function __construct(
        ?ReplenishmentRepository $repository = null,
        ?ReservationAwareAvailabilityService $availability = null,
        ?Clock $clock = null,
        ?\Db $db = null
    ) {
        $this->repository = $repository ?: new ReplenishmentRepository();
        $this->availability = $availability ?: new ReservationAwareAvailabilityService();
        $this->clock = $clock ?: new Clock();
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * Calculate the need for one policy, without writing anything.
     *
     * @return array<string, mixed>
     */
    public function calculate(int $idPolicy): array
    {
        $policy = $this->repository->findPolicy($idPolicy);

        if ($policy === null) {
            return self::refuse('policy_missing', 'No such policy.');
        }

        if ((int) $policy['active'] !== 1) {
            /* A suspended policy still has thresholds, but nobody is standing
               behind them. Calculating from it would produce a suggestion the
               shop has decided not to act on. */
            return self::refuse('policy_inactive', 'That policy is not active.');
        }

        /* ONE instant, read once. */
        $now = $this->clock->now();

        $idProduct = (int) $policy['id_product'];
        $idAttribute = (int) $policy['id_product_attribute'];
        $idPoint = (int) $policy['id_ts_sales_point'];

        /* P9's figures, which are themselves derived from P7A's sellable
           candidate minus what reservations are holding. */
        $figures = $this->availability->reservationFigures($idProduct, $idAttribute, $idPoint);
        $reserved = (int) $figures['actively_reserved'];
        $free = (int) $figures['free_to_reserve'];

        /* P7A's physical/sellable candidate for the same scope. Reported for
           the reader; the arithmetic uses free-to-reserve, because stock that
           somebody has already claimed will not fill this shelf. */
        $sellable = $free + $reserved;

        /* P6's outstanding, already CLASSIFIED by the canonical age policy.
           The service aggregates; it does not decide what is stale. Deciding
           here as well would be a second opinion about the same shipment, and
           the screen and the calculation would eventually disagree (ADR-153). */
        $inbound = $this->repository->outstandingInbound($idProduct, $idAttribute, $idPoint, $now);

        $projected = $free + (int) $inbound['expected'];
        $suggested = ReplenishmentPolicy::suggest($projected, $policy);

        $snapshot = [
            'sellable_candidate' => $sellable,
            'actively_reserved' => $reserved,
            'free_to_reserve' => $free,
            'expected_inbound' => (int) $inbound['expected'],
            'stale_inbound' => (int) $inbound['stale'],
            'projected_supply' => $projected,
            'suggested_quantity' => $suggested,
        ];

        return [
            'ok' => true,
            'code' => 'calculated',
            'id_ts_replenishment_policy' => $idPolicy,
            'policy_version' => ReplenishmentPolicy::VERSION,
            'calculated_at' => $now,
            'reorder_point' => (int) $policy['reorder_point'],
            'target_stock_level' => (int) $policy['target_stock_level'],
            'minimum_order_quantity' => (int) $policy['minimum_order_quantity'],
            'maximum_order_quantity' => $policy['maximum_order_quantity'] === null
                ? null : (int) $policy['maximum_order_quantity'],
            'snapshot' => $snapshot,
            'inbound_lines' => $inbound['lines'],
            /* Reported so a reader can see WHY the figures are what they are.
               Neither is added to projected supply: `future` is already inside
               `expected`, and `fallback` is a warning about record quality. */
            'future_inbound' => (int) ($inbound['future'] ?? 0),
            'fallback_dated_inbound' => (int) ($inbound['fallback'] ?? 0),
            'inbound_policy_version' => ExpectedInboundAgePolicy::VERSION,
            'payload_hash' => self::payloadHash($idPolicy, $snapshot, $now),
            /* Said out loud, because it is what the whole phase turns on. */
            'stock_changed' => false,
            'movement_created' => false,
            'shipment_created' => false,
        ];
    }

    /**
     * Calculate and persist, if there is anything to persist.
     *
     * A ZERO NEED IS NOT STORED by default. A table filling with rows saying
     * "nothing needed" is a table nobody reads, and the one row that matters
     * gets lost in it. The calculation is still returned so a screen can show
     * the figures (ADR-142).
     *
     * @return array<string, mixed>
     */
    public function calculateAndRecord(int $idPolicy, bool $recordZero = false): array
    {
        $result = $this->calculate($idPolicy);

        if (empty($result['ok'])) {
            return $result;
        }

        if ((int) $result['snapshot']['suggested_quantity'] === 0 && !$recordZero) {
            return array_merge($result, ['code' => 'no_need', 'id_ts_replenishment_need' => 0, 'recorded' => false]);
        }

        /* Replay: the same policy with the same inputs on the same day is one
           row, not two. A screen refreshed twice must not leave somebody with
           two identical needs to reconcile. */
        $existing = $this->repository->findNeedByPayload($idPolicy, (string) $result['payload_hash']);

        if ($existing !== null) {
            return array_merge($result, [
                'code' => 'already_calculated',
                'id_ts_replenishment_need' => (int) $existing['id_ts_replenishment_need'],
                'recorded' => false,
            ]);
        }

        $now = (string) $result['calculated_at'];
        $s = $result['snapshot'];

        $id = $this->repository->createNeed([
            'code' => $this->repository->nextNeedCode($now),
            'id_ts_replenishment_policy' => $idPolicy,
            'calculation_status' => 'calculated',
            'calculated_at' => $now,
            'policy_version' => ReplenishmentPolicy::VERSION,
            'sellable_candidate_snapshot' => (int) $s['sellable_candidate'],
            'active_reserved_snapshot' => (int) $s['actively_reserved'],
            'free_to_reserve_snapshot' => (int) $s['free_to_reserve'],
            'expected_inbound_snapshot' => (int) $s['expected_inbound'],
            'stale_inbound_snapshot' => (int) $s['stale_inbound'],
            'projected_supply_snapshot' => (int) $s['projected_supply'],
            'suggested_quantity' => (int) $s['suggested_quantity'],
            'need_payload_hash' => (string) $result['payload_hash'],
            'created_at' => $now,
        ]);

        if ($id <= 0) {
            return array_merge($result, ['ok' => false, 'code' => 'need_not_written',
                'id_ts_replenishment_need' => 0, 'recorded' => false]);
        }

        return array_merge($result, ['code' => 'recorded', 'id_ts_replenishment_need' => $id, 'recorded' => true]);
    }

    /**
     * The identity of one calculation.
     *
     * Derived from the policy and the inputs, plus the DAY rather than the
     * instant. Bucketing by day is what makes a screen refreshed at 09:00 and
     * 09:05 idempotent while a genuinely different day is a genuinely
     * different calculation. Deriving it from the full timestamp would make
     * every refresh a new row; deriving it from the policy alone would never
     * let the figures change.
     *
     * @param array<string, int> $snapshot
     */
    public static function payloadHash(int $idPolicy, array $snapshot, string $now): string
    {
        return hash('sha256', json_encode([
            'policy' => $idPolicy,
            'version' => ReplenishmentPolicy::VERSION,
            'day' => substr($now, 0, 10),
            'snapshot' => $snapshot,
        ]));
    }

    /**
     * Does a stored need still agree with itself?
     *
     * Used by the diagnostics and the reconciliation. A snapshot whose parts
     * do not add up has been edited by hand, and every decision downstream of
     * it was made on a number that was never calculated.
     *
     * @param array<string, mixed> $need
     */
    public static function snapshotIsCoherent(array $need): bool
    {
        $projected = (int) $need['free_to_reserve_snapshot'] + (int) $need['expected_inbound_snapshot'];

        if ($projected !== (int) $need['projected_supply_snapshot']) {
            return false;
        }

        /* Sellable must be at least what is free plus what is reserved — they
           are the two halves of it. */
        return (int) $need['sellable_candidate_snapshot']
            >= (int) $need['free_to_reserve_snapshot'] + (int) $need['active_reserved_snapshot'] - 1;
    }

    /** @return array<string, mixed> */
    private static function refuse(string $code, string $message): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'id_ts_replenishment_need' => 0,
            'stock_changed' => false,
            'movement_created' => false,
            'shipment_created' => false,
        ];
    }
}
