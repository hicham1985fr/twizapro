<?php
/**
 * TWIZA Solidarity — where every physical unit went.
 *
 * The whole point of P7A: a total nobody can account for is worse than no
 * total. Every unit counted physically appears in exactly one disposition
 * bucket, and the buckets reconcile back to the physical total — a diagnostic
 * checks that they do (ADR-089).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Availability;

use Twiza\Solidarity\Domain\SalesPoint\LocationType;

final class AvailabilityBreakdown
{
    /** @var array<string, int> location type => quantity */
    private $byLocationType = [];

    /** @var array<int, array{id:int, code:string, physical:int, sellable:int}> */
    private $bySalesPoint = [];

    /** @var array<int, array{id:int, name:string, physical:int, sellable:int}> */
    private $byCooperative = [];

    /** @var array<string, int> reason => excluded quantity */
    private $excludedByReason = [];

    /** @var array<string, int> classification bucket => quantity */
    private $byClassificationBucket = [];

    /** @var array<string, int> non-blocking observation => quantity */
    private $warnings = [];

    public function __construct()
    {
        foreach (LocationType::all() as $type) {
            $this->byLocationType[$type] = 0;
        }

        foreach (AvailabilityClassification::buckets() as $bucket) {
            $this->byClassificationBucket[$bucket] = 0;
        }
    }

    /**
     * Take one classified row into every axis at once.
     *
     * THE single place a classification becomes a total. Both the detailed
     * service and the multi-product summary call this, so their numbers are in
     * parity by construction rather than by two additions that happen to agree
     * today (ADR-099).
     *
     * @param array<string, mixed>       $row            the factual grouped row
     * @param AvailabilityClassification $classification the policy's verdict on it
     */
    public function absorb(array $row, AvailabilityClassification $classification): void
    {
        $quantity = $classification->quantity();

        /* The location-type axis stays keyed on the ACTUAL location type, not
           on the classification bucket: `accepted_on_hand` means "physical
           stock in sellable locations", which includes stock a batch rule
           later held back. The two axes answer different questions. */
        $this->addLocationType((string) ($row['location_type'] ?? ''), $quantity);

        $this->addClassificationBucket($classification->bucket(), $quantity);

        $sellable = $classification->countsAsSellable() ? $quantity : 0;

        if (!$classification->countsAsSellable()) {
            $this->addExclusion($classification->reason(), $quantity);
        }

        $this->addSalesPoint(
            (int) ($row['id_ts_sales_point'] ?? 0),
            (string) ($row['point_code'] ?? ''),
            $quantity,
            $sellable
        );

        $this->addCooperative(
            (int) ($row['id_ts_cooperative_snapshot'] ?? 0),
            (string) ($row['cooperative_name'] ?? ''),
            $quantity,
            $sellable
        );

        foreach ($classification->warnings() as $warning) {
            $this->warnings[$warning] = ($this->warnings[$warning] ?? 0) + $quantity;
        }
    }

    private function addClassificationBucket(string $bucket, int $quantity): void
    {
        if (!isset($this->byClassificationBucket[$bucket])) {
            $this->byClassificationBucket[$bucket] = 0;
        }

        $this->byClassificationBucket[$bucket] += $quantity;
    }

    /** @return array<string, int> */
    public function byClassificationBucket(): array
    {
        return $this->byClassificationBucket;
    }

    /** @return array<string, int> */
    public function warnings(): array
    {
        return $this->warnings;
    }
    public function addLocationType(string $type, int $quantity): void
    {
        if (!array_key_exists($type, $this->byLocationType)) {
            $this->byLocationType[$type] = 0;
        }

        $this->byLocationType[$type] += $quantity;
    }

    public function addSalesPoint(int $id, string $code, int $physical, int $sellable): void
    {
        if (!isset($this->bySalesPoint[$id])) {
            $this->bySalesPoint[$id] = ['id' => $id, 'code' => $code, 'physical' => 0, 'sellable' => 0];
        }

        $this->bySalesPoint[$id]['physical'] += $physical;
        $this->bySalesPoint[$id]['sellable'] += $sellable;
    }

    public function addCooperative(int $id, string $name, int $physical, int $sellable): void
    {
        if (!isset($this->byCooperative[$id])) {
            $this->byCooperative[$id] = ['id' => $id, 'name' => $name, 'physical' => 0, 'sellable' => 0];
        }

        $this->byCooperative[$id]['physical'] += $physical;
        $this->byCooperative[$id]['sellable'] += $sellable;
    }

    /** Record why a quantity is not sellable. `included_sellable` is not an exclusion. */
    public function addExclusion(string $reason, int $quantity): void
    {
        if ($quantity <= 0 || AvailabilityReason::isIncluded($reason)) {
            return;
        }

        if (!isset($this->excludedByReason[$reason])) {
            $this->excludedByReason[$reason] = 0;
        }

        $this->excludedByReason[$reason] += $quantity;
    }

    public function quantityOfLocationType(string $type): int
    {
        return (int) ($this->byLocationType[$type] ?? 0);
    }

    /** @return array<string, int> */
    public function byLocationType(): array
    {
        return $this->byLocationType;
    }

    /** @return array<int, array<string, mixed>> */
    public function bySalesPoint(): array
    {
        return array_values($this->bySalesPoint);
    }

    /** @return array<int, array<string, mixed>> */
    public function byCooperative(): array
    {
        return array_values($this->byCooperative);
    }

    /** @return array<string, int> */
    public function excludedByReason(): array
    {
        return $this->excludedByReason;
    }

    public function totalExcluded(): int
    {
        return array_sum($this->excludedByReason);
    }

    public function totalByLocationType(): int
    {
        return array_sum($this->byLocationType);
    }

    /**
     * Does the breakdown account for exactly the physical total?
     *
     * If this is ever false, the report is lying about something, and a
     * diagnostic says so rather than the number quietly being wrong.
     */
    public function reconciles(int $physicalTotal, int $sellableCandidate): bool
    {
        if ($this->totalByLocationType() !== $physicalTotal) {
            return false;
        }

        if ($sellableCandidate + $this->totalExcluded() !== $physicalTotal) {
            return false;
        }

        $pointPhysical = 0;
        foreach ($this->bySalesPoint as $row) {
            $pointPhysical += (int) $row['physical'];
        }

        return $pointPhysical === $physicalTotal;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'by_location_type' => $this->byLocationType,
            'by_sales_point' => $this->bySalesPoint(),
            'by_cooperative' => $this->byCooperative(),
            'by_classification_bucket' => $this->byClassificationBucket,
            'excluded_by_reason' => $this->excludedByReason,
            'total_excluded' => $this->totalExcluded(),
            'warnings' => $this->warnings,
        ];
    }
}
