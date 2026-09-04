<?php
/**
 * TWIZA Solidarity — what may be sold, and why the rest may not.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  READ-ONLY. THIS SERVICE WRITES NOTHING, ANYWHERE.                      │
 * │                                                                         │
 * │  Not a movement. Not a batch. Not `stock_available`. Not a projection   │
 * │  table, because there isn't one — availability is DERIVED from the      │
 * │  ledger on every call, and a stored copy would eventually disagree      │
 * │  with it (ADR-086).                                                     │
 * │                                                                         │
 * │  It does not reserve, does not allocate, does not synchronise, and      │
 * │  nothing in PrestaShop consults it (ADR-094).                           │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * What it produces is an ANSWER WITH ITS WORKING SHOWN: seventeen on hand,
 * seven sellable, and a reason for each of the ten that are not. A total
 * nobody can account for is worse than no total.
 *
 * NO DECISION IS TAKEN HERE. Every question of eligibility belongs to
 * `AvailabilityEligibilityPolicy`; this service fetches rows, hands each to
 * the policy, and totals what comes back. When it judged rows itself it kept
 * a second, shorter copy of the rules for the summary, and the two answers
 * diverged in production (ADR-098). An `if` about a batch, a location or an
 * expiry date does not belong in this file.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Availability;

use Twiza\Solidarity\Domain\Offer\OfferLeadTime;
use Twiza\Solidarity\Domain\Availability\AvailabilityBreakdown;
use Twiza\Solidarity\Domain\Availability\AvailabilityClassification;
use Twiza\Solidarity\Domain\Availability\AvailabilityEligibilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;
use Twiza\Solidarity\Domain\Availability\AvailabilityResult;
use Twiza\Solidarity\Domain\Availability\AvailabilityStatus;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Availability\PreparationEstimate;
use Twiza\Solidarity\Domain\Availability\SupplyOption;
use Twiza\Solidarity\Domain\Availability\SupplyOptionType;
use Twiza\Solidarity\Infrastructure\Persistence\AvailabilityRepository;

final class AvailabilityService
{
    /** @var AvailabilityRepository */
    private $repository;

    /** @var Clock */
    private $clock;

    public function __construct(?AvailabilityRepository $repository = null, ?Clock $clock = null)
    {
        $this->repository = $repository ?: new AvailabilityRepository();
        /* Injectable, so a test asserts about the rules rather than about
           today's date (ADR-092). */
        $this->clock = $clock ?: new Clock();
    }

    public function clock(): Clock
    {
        return $this->clock;
    }

    public function repository(): AvailabilityRepository
    {
        return $this->repository;
    }

    /**
     * Answer one availability question.
     *
     * Two grouped queries for the stock and the offers, plus at most two
     * catalogue lookups. Never one query per batch (ADR-095).
     */
    public function answer(AvailabilityQuery $query): AvailabilityResult
    {
        /* ONE instant for the whole request. Asked once, here, and passed
           down — never re-read per row, and never read inside a repository
           or in SQL (ADR-100). */
        $computedAt = $this->clock->now();
        $today = substr($computedAt, 0, 10);
        $breakdown = new AvailabilityBreakdown();
        $notes = [];

        if (!$query->isValid()) {
            return new AvailabilityResult(
                $query,
                AvailabilityStatus::INVALID_CATALOGUE_REFERENCE,
                0,
                0,
                $breakdown,
                [],
                null,
                $computedAt,
                $today,
                ['No product was asked about.']
            );
        }

        /* A question about a product that no longer exists is not an
           availability answer at all, and saying "unavailable" would imply
           the catalogue is fine and the stock is not. */
        $catalogueValid = $this->repository->productExists($query->idProduct())
            && $this->repository->combinationBelongsTo($query->idProductAttribute(), $query->idProduct());

        if (!$catalogueValid) {
            return new AvailabilityResult(
                $query,
                AvailabilityStatus::INVALID_CATALOGUE_REFERENCE,
                0,
                0,
                $breakdown,
                [],
                null,
                $computedAt,
                $today,
                ['The product or combination asked about does not resolve in the catalogue.']
            );
        }

        $rows = $this->repository->balances($query, 0);

        $physical = 0;
        $sellable = 0;

        foreach ($rows as $row) {
            /* The policy decides. This loop only counts. */
            $classification = AvailabilityEligibilityPolicy::classify($row, $today);

            /* Physical means physical: every unit the ledger holds, wherever
               it is and whatever state it is in. A negative balance is a
               defect, and it is REPORTED rather than clamped away. */
            $physical += $classification->quantity();

            if ($classification->countsAsSellable()) {
                $sellable += $classification->quantity();
            }

            /* One aggregation step, shared with the summary, so the two paths
               cannot drift in how they add up what the policy said. */
            $breakdown->absorb($row, $classification);

            if ($classification->warnings() !== []) {
                $notes[] = sprintf('Batch %s is near its expiry date.', (string) ($row['batch_code'] ?? ''));
            }
        }

        /* Supply options: what could be supplied, which is a different
           question from what is in stock (ADR-091). */
        [$options, $preparation] = $this->supplyOptions($query, $sellable);

        $hasOrdinary = false;
        $hasMadeToOrder = false;

        foreach ($options as $option) {
            if ($option->isMadeToOrder()) {
                $hasMadeToOrder = true;
            } elseif ($option->type() === SupplyOptionType::COOPERATIVE_SUPPLY) {
                $hasOrdinary = true;
            }
        }

        $status = AvailabilityStatus::decide(
            $sellable,
            $physical,
            $query->requestedQuantity(),
            $hasOrdinary,
            $hasMadeToOrder,
            true
        );

        if ($status === AvailabilityStatus::PHYSICALLY_PRESENT_NOT_SELLABLE) {
            $notes[] = sprintf(
                '%d unit(s) are on hand and none may be sold under %s.',
                $physical,
                AvailabilityPolicy::VERSION
            );
        }

        return new AvailabilityResult(
            $query,
            $status,
            $physical,
            $sellable,
            $breakdown,
            $options,
            $preparation,
            $computedAt,
            $today,
            $notes
        );
    }

    /**
     * Physical and sellable totals per sales point.
     *
     * Offered so a manager can ask "and where else is it?" without the service
     * silently widening a single-point question — a query restricted to one
     * sales point stays restricted (P7A.8).
     *
     * @return array<int, array<string, mixed>>
     */
    public function salesPointSummary(int $idProduct): array
    {
        $evaluationDate = $this->clock->today();
        $rows = $this->repository->salesPointRows($idProduct);
        $points = [];

        foreach ($rows as $row) {
            $id = (int) $row['id_ts_sales_point'];

            if (!isset($points[$id])) {
                $points[$id] = [
                    'id_ts_sales_point' => $id,
                    'point_code' => (string) ($row['point_code'] ?? ''),
                    'physical' => 0,
                    'sellable' => 0,
                    'excluded' => 0,
                    'excluded_by_reason' => [],
                    'policy_version' => AvailabilityPolicy::VERSION,
                ];
            }

            /* The SAME policy, over the SAME row shape, at the SAME instant as
               the detailed answer. This total used to be computed by a SQL
               CASE WHEN reading CURDATE(); it disagreed with the detail
               whenever the clock was not the database server's (ADR-100). */
            $classification = AvailabilityEligibilityPolicy::classify($row, $evaluationDate);
            $quantity = $classification->quantity();

            $points[$id]['physical'] += $quantity;

            if ($classification->countsAsSellable()) {
                $points[$id]['sellable'] += $quantity;
            } else {
                $points[$id]['excluded'] += $quantity;
                $reason = $classification->reason();
                $points[$id]['excluded_by_reason'][$reason]
                    = ($points[$id]['excluded_by_reason'][$reason] ?? 0) + $quantity;
            }
        }

        return array_values($points);
    }

    /**
     * Answer for several products at once, for an administration list.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  A SUMMARY IS A COMPACT VIEW. IT IS NOT A SECOND POLICY (ADR-099).  │
     * │                                                                     │
     * │  It may show less than the detailed answer. It may never DECIDE     │
     * │  differently. Every figure below comes from the same policy over    │
     * │  the same row shape at the same instant; summarising is dropping    │
     * │  detail, not re-judging.                                            │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * This method once carried its own six-condition boolean, and the row it
     * was given had no catalogue columns to check — so it counted 7 units
     * sellable for a product whose snapshot no longer resolved, where the
     * detailed answer counted 0 (ADR-098).
     *
     * Still one grouped query for all the products, not one per product
     * (ADR-095). Keyed by product then by combination, because a batch of the
     * 250ml bottle is not stock of the 1L one (ADR-096).
     *
     * @param int[] $productIds
     *
     * @return array<int, array<string, mixed>> keyed by product id
     */
    /**
     * Physical and sellable totals for EVERY product the ledger holds.
     *
     * THE authoritative sellability figure, per (product, combination), and the
     * only one P15 publishes from. It classifies through
     * `AvailabilityEligibilityPolicy` exactly like `summariseProducts()` and
     * `answer()` do — one policy, reached three ways, with no fourth
     * implementation anywhere (ADR-098, ADR-189).
     *
     * Added because the P14 coexistence comparison had written its own SQL and
     * was counting stock at a deactivated sales point as sellable. It was
     * about to be published to `stock_available`.
     *
     * One grouped query, not one per product (ADR-095). Keyed
     * `product:combination`, because a batch of the 250ml bottle is not stock
     * of the 1L one (ADR-096).
     *
     * @return array<string, array{physical: int, sellable: int, excluded: int,
     *                             id_product: int, id_product_attribute: int}>
     */
    public function sellableTotals(int $idSalesPoint = 0): array
    {
        /* ONE instant for the whole read. A row classified against a different
           moment from its neighbour is how a report contradicts itself
           (ADR-100). */
        $evaluationDate = $this->clock->today();
        $out = [];

        foreach ($this->repository->allTrackedBalances($idSalesPoint) as $row) {
            $idProduct = (int) $row['id_product_snapshot'];
            $idAttribute = (int) $row['id_product_attribute_snapshot'];
            $key = $idProduct . ':' . $idAttribute;

            if (!isset($out[$key])) {
                $out[$key] = ['physical' => 0, 'sellable' => 0, 'excluded' => 0,
                    'id_product' => $idProduct, 'id_product_attribute' => $idAttribute];
            }

            $classification = AvailabilityEligibilityPolicy::classify($row, $evaluationDate);
            $quantity = $classification->quantity();

            $out[$key]['physical'] += $quantity;

            if ($classification->countsAsSellable()) {
                $out[$key]['sellable'] += $quantity;
            } else {
                $out[$key]['excluded'] += $quantity;
            }
        }

        return $out;
    }

    public function summariseProducts(array $productIds, int $idSalesPoint = 0): array
    {
        $evaluationDate = $this->clock->today();
        $rows = $this->repository->balancesForProducts($productIds, $idSalesPoint);
        $out = [];

        foreach ($rows as $row) {
            $id = (int) $row['id_product_snapshot'];
            $attribute = (int) $row['id_product_attribute_snapshot'];

            if (!isset($out[$id])) {
                $out[$id] = self::emptySummary($id);
            }

            if (!isset($out[$id]['by_combination'][$attribute])) {
                $out[$id]['by_combination'][$attribute] = ['physical' => 0, 'sellable' => 0];
            }

            $classification = AvailabilityEligibilityPolicy::classify($row, $evaluationDate);
            $quantity = $classification->quantity();

            $out[$id]['physical'] += $quantity;
            $out[$id]['by_combination'][$attribute]['physical'] += $quantity;
            $out[$id]['by_bucket'][$classification->bucket()]
                = ($out[$id]['by_bucket'][$classification->bucket()] ?? 0) + $quantity;

            if ($classification->countsAsSellable()) {
                $out[$id]['sellable'] += $quantity;
                $out[$id]['by_combination'][$attribute]['sellable'] += $quantity;
            } else {
                $out[$id]['excluded'] += $quantity;
                $reason = $classification->reason();
                $out[$id]['excluded_by_reason'][$reason]
                    = ($out[$id]['excluded_by_reason'][$reason] ?? 0) + $quantity;
            }

            foreach ($classification->warnings() as $warning) {
                $out[$id]['warnings'][$warning] = ($out[$id]['warnings'][$warning] ?? 0) + $quantity;
            }
        }

        return $out;
    }

    /**
     * The shape every summary row has, whether or not anything filled it.
     *
     * Named once so a caller can rely on the keys existing — a summary that
     * sometimes omits `excluded_by_reason` invites the `?? 0` that hides a
     * genuine zero behind a missing key.
     *
     * @return array<string, mixed>
     */
    private static function emptySummary(int $idProduct): array
    {
        $buckets = [];

        foreach (AvailabilityClassification::buckets() as $bucket) {
            $buckets[$bucket] = 0;
        }

        return [
            'id_product' => $idProduct,
            'physical' => 0,
            'sellable' => 0,
            'excluded' => 0,
            'excluded_by_reason' => [],
            'by_bucket' => $buckets,
            'by_combination' => [],
            'warnings' => [],
            'policy_version' => AvailabilityPolicy::VERSION,
        ];
    }

    /* ═══════════════════════════ Future supply ═══════════════════════════ */

    /**
     * What could supply this, if anything.
     *
     * A production capacity is deliberately NOT read as a quantity: a
     * cooperative that can make 200 jars a month has no jars today, and
     * totalling capacity into an availability figure would be the single most
     * misleading thing this service could do (ADR-091).
     *
     * @return array{0: SupplyOption[], 1: PreparationEstimate|null}
     */
    private function supplyOptions(AvailabilityQuery $query, int $sellableTotal): array
    {
        $offers = $this->repository->supplyOffers($query);
        $options = [];
        $preparation = null;

        /* Offers come back combination-specific first (the repository orders
           `id_product_attribute` DESC), so an exact offer is always preferred
           to the product-level one when both exist. */
        foreach ($offers as $offer) {
            $mode = (string) $offer['default_supply_mode'];

            /* A combination question answered by a product-level offer is a
               POSSIBILITY, not a promise: nobody registered that size, its
               lead time or its price. It is offered, and it is labelled
               (ADR-101). Present stock is never a fallback — physical units
               match the exact snapshot or they are not counted at all. */
            $fallback = $query->isCombinationSpecific()
                && (int) ($offer['id_product_attribute'] ?? 0) === 0;

            /* ── an offer that has not said WHEN ─────────────────────────────
               `preparation_days_min`/`max` are nullable, and OfferLeadTime
               models undeclared as a first-class state. This service used to
               hand the raw pair straight to PreparationEstimate, whose
               constructor takes strict ints — so an offer that had simply
               never declared a lead time did not degrade, it threw, and the
               whole availability answer for that product was lost.

               Undeclared must not silently become zero either: zero days is a
               same-day promise, and nobody made it.

               So: goods physically present need no preparation, and reporting
               zero for them states a fact rather than a promise. An offer with
               nothing in stock AND no declared lead time cannot answer "when",
               so it is not offered as a supply option at all. */
            $lead = OfferLeadTime::state(
                OfferLeadTime::toStorage($offer['preparation_days_min'] ?? null),
                OfferLeadTime::toStorage($offer['preparation_days_max'] ?? null));

            if ($lead !== OfferLeadTime::STATE_DECLARED && $sellableTotal <= 0) {
                continue;
            }

            $preparationEstimate = $lead === OfferLeadTime::STATE_DECLARED
                ? new PreparationEstimate(
                    (int) OfferLeadTime::toStorage($offer['preparation_days_min'] ?? null),
                    (int) OfferLeadTime::toStorage($offer['preparation_days_max'] ?? null))
                : new PreparationEstimate(0, 0);

            /* Only the in-stock option carries a quantity, and only when this
               query actually found sellable stock. */
            $option = new SupplyOption(
                (int) $offer['id_ts_cooperative_product_offer'],
                (string) $offer['code'],
                (int) $offer['id_ts_cooperative'],
                (string) ($offer['cooperative_name'] ?? ''),
                SupplyOptionType::forOffer($mode, $sellableTotal > 0),
                $mode,
                $sellableTotal > 0 ? $sellableTotal : 0,
                $preparationEstimate,
                $fallback
            );

            $options[] = $option;

            /* The range is the union across options: the honest answer to
               "how long might this take" is the widest, not the best. */
            $preparation = $preparation === null
                ? $option->preparation()
                : $preparation->merge($option->preparation());

            /* Only ONE in-stock option may carry the quantity, or a caller
               summing the options would double-count the same stock. */
            if ($sellableTotal > 0) {
                $sellableTotal = 0;
            }
        }

        return [$options, $preparation];
    }
}
