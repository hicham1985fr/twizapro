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
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Availability;

use Twiza\Solidarity\Domain\Availability\AvailabilityBreakdown;
use Twiza\Solidarity\Domain\Availability\AvailabilityPolicy;
use Twiza\Solidarity\Domain\Availability\AvailabilityQuery;
use Twiza\Solidarity\Domain\Availability\AvailabilityReason;
use Twiza\Solidarity\Domain\Availability\AvailabilityResult;
use Twiza\Solidarity\Domain\Availability\AvailabilityStatus;
use Twiza\Solidarity\Domain\Availability\Clock;
use Twiza\Solidarity\Domain\Availability\PreparationEstimate;
use Twiza\Solidarity\Domain\Availability\SupplyOption;
use Twiza\Solidarity\Domain\Availability\SupplyOptionType;
use Twiza\Solidarity\Domain\SalesPoint\SalesPointStatus;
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
        $computedAt = date('Y-m-d H:i:s');
        $today = $this->clock->today();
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
            $balance = (int) $row['balance'];
            $locationType = (string) $row['location_type'];

            /* Physical means physical: every unit the ledger holds, wherever
               it is and whatever state it is in. A negative balance is a
               defect, and it is REPORTED rather than clamped away. */
            $physical += $balance;
            $breakdown->addLocationType($locationType, $balance);

            $reason = $this->judge($row, $balance);
            $counts = AvailabilityReason::isIncluded($reason);

            if ($counts) {
                $sellable += $balance;
            } else {
                $breakdown->addExclusion($reason, $balance);
            }

            $breakdown->addSalesPoint(
                (int) $row['id_ts_sales_point'],
                (string) $row['point_code'],
                $balance,
                $counts ? $balance : 0
            );

            $breakdown->addCooperative(
                (int) $row['id_ts_cooperative_snapshot'],
                (string) ($row['cooperative_name'] ?? ''),
                $balance,
                $counts ? $balance : 0
            );

            if (!$counts && $this->clock->isNearExpiry($row['expiry_date'] ?? null)) {
                $notes[] = sprintf('Batch %s is near its expiry date.', (string) $row['batch_code']);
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
        $rows = $this->repository->salesPointSummary($idProduct);
        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'id_ts_sales_point' => (int) $row['id_ts_sales_point'],
                'point_code' => (string) $row['point_code'],
                'physical' => (int) $row['physical'],
                'sellable' => max(0, (int) $row['sellable']),
            ];
        }

        return $out;
    }

    /**
     * Answer for several products at once, for an administration list.
     *
     * One grouped query for the stock of all of them, then the policy applied
     * in PHP — not one query per product (ADR-095).
     *
     * @param int[] $productIds
     *
     * @return array<int, array{physical:int, sellable:int}> keyed by product id
     */
    public function summariseProducts(array $productIds, int $idSalesPoint = 0): array
    {
        $rows = $this->repository->balancesForProducts($productIds, $idSalesPoint);
        $out = [];

        foreach ($rows as $row) {
            $id = (int) $row['id_product_snapshot'];
            $balance = (int) $row['balance'];

            if (!isset($out[$id])) {
                $out[$id] = ['physical' => 0, 'sellable' => 0];
            }

            $out[$id]['physical'] += $balance;

            if ($this->judgeSummaryRow($row) && $balance > 0) {
                $out[$id]['sellable'] += $balance;
            }
        }

        return $out;
    }

    /* ═══════════════════════════ The policy ═══════════════════════════ */

    /**
     * Why this balance is, or is not, sellable.
     *
     * The order of the checks is the order a person would use: is there
     * anything there; is the place right; is the place open; is the batch in a
     * state to sell; has it expired; does the catalogue still know what it is.
     *
     * @param array<string, mixed> $row
     */
    private function judge(array $row, int $balance): string
    {
        if ($balance <= 0) {
            return AvailabilityReason::NEGATIVE_OR_ZERO_BALANCE;
        }

        $locationType = (string) $row['location_type'];

        if (!AvailabilityPolicy::isSellableLocationType($locationType)) {
            return AvailabilityPolicy::reasonForLocationType($locationType);
        }

        if ((int) $row['location_active'] !== 1) {
            return AvailabilityReason::LOCATION_INACTIVE;
        }

        if ((string) $row['point_status'] !== SalesPointStatus::ACTIVE || (int) $row['point_active'] !== 1) {
            return AvailabilityReason::SALES_POINT_INACTIVE;
        }

        if ((int) $row['can_store_stock'] !== 1) {
            return AvailabilityReason::SALES_POINT_WITHOUT_STORAGE_CAPABILITY;
        }

        $batchReason = AvailabilityPolicy::reasonForBatchStatus((string) $row['batch_status']);

        if ($batchReason !== null) {
            return $batchReason;
        }

        if ($this->clock->hasPassed($row['expiry_date'] ?? null)) {
            return AvailabilityReason::BATCH_EXPIRED;
        }

        /* The batch froze a product and a combination. If the catalogue no
           longer has them, the goods exist but cannot be sold as that. */
        if ((int) ($row['product_found'] ?? 0) <= 0) {
            return AvailabilityReason::INVALID_PRODUCT_SNAPSHOT;
        }

        $attribute = (int) $row['id_product_attribute_snapshot'];

        if ($attribute > 0
            && ((int) ($row['combination_found'] ?? 0) <= 0
                || (int) ($row['combination_product'] ?? 0) !== (int) $row['id_product_snapshot'])) {
            return AvailabilityReason::INVALID_COMBINATION_SNAPSHOT;
        }

        return AvailabilityReason::INCLUDED_SELLABLE;
    }

    /**
     * The same policy, for the reduced row the multi-product query returns.
     *
     * @param array<string, mixed> $row
     */
    private function judgeSummaryRow(array $row): bool
    {
        return AvailabilityPolicy::isSellableLocationType((string) $row['location_type'])
            && (int) $row['location_active'] === 1
            && (string) $row['point_status'] === SalesPointStatus::ACTIVE
            && (int) $row['can_store_stock'] === 1
            && AvailabilityPolicy::isSellableBatchStatus((string) $row['batch_status'])
            && !$this->clock->hasPassed($row['expiry_date'] ?? null);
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

        foreach ($offers as $offer) {
            $mode = (string) $offer['default_supply_mode'];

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
                new PreparationEstimate(
                    (int) $offer['preparation_days_min'],
                    (int) $offer['preparation_days_max']
                )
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
