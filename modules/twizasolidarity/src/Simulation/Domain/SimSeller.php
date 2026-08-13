<?php
/**
 * TWIZA Solidarity — a synthetic seller.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  UNMISTAKABLY SYNTHETIC. Every id is a `SIM-` string, never an          │
 * │  `id_ts_cooperative`, so a simulated seller can never be confused with  │
 * │  a real cooperative by a reader or by a query.                         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The governance fields carry the SAME VOCABULARY as production —
 * `CooperativeStatus::APPROVED`, `VerificationStatus::VERIFIED` — because the
 * eligibility decision is made by the real `OfferSupplyEligibility`, not by a
 * copy of it. A synthetic seller therefore has to be describable in the words
 * the production rule already reads.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation\Domain;

final class SimSeller
{
    /** @var string e.g. `SIM-SELLER-03` */
    public $id;

    /** @var string abstract simulation region — REGION-A, never a real ts_geo_region */
    public $region;

    /** @var int */
    public $active = 1;

    /** @var string CooperativeStatus vocabulary */
    public $status;

    /** @var string VerificationStatus vocabulary */
    public $verificationStatus;

    /** Simulation seconds at which this seller joined. Newcomer status is derived, never stored. */
    public $joinedAt = 0;

    /* ── Accumulated history. Written ONLY by the engine, never by a policy. ── */

    /** @var int allocations this seller has received in this run */
    public $allocatedCount = 0;

    /** @var float economic value allocated — a DIFFERENT fact from the count (scenario F) */
    public $allocatedValue = 0.0;

    /** @var int allocations that reached completion */
    public $completedCount = 0;

    /** @var float value that reached completion */
    public $completedValue = 0.0;

    /** @var int|null simulation seconds of the last allocation, null if never */
    public $lastAllocatedAt = null;

    /** @var array<int, array{at: int, value: float}> per-allocation log, for rolling windows */
    public $allocationLog = [];

    /* ── Objective reliability. Synthetic, but measurable-in-principle facts. ── */

    /** @var float 0..1 — of allocations accepted and completed */
    public $completionRatio = 1.0;

    /** @var float 0..1 — of completions delivered within the declared lead time */
    public $onTimeRatio = 1.0;

    /** @var float 0..1 — attributable to the seller, never to a carrier or the customer */
    public $cancellationRatio = 0.0;

    /** @var float 0..1 */
    public $failedFulfilmentRatio = 0.0;

    /**
     * SYNTHETIC FUTURE FACTOR — NOT CURRENTLY MEASURABLE.
     *
     * No rating data exists anywhere on the installation: every review table
     * has zero rows. This field exists so a policy CAN be asked what it would
     * do with a rating, and every policy must still work when it is null.
     *
     * @var float|null 0..5
     */
    public $syntheticRating = null;

    /** @var int workload the seller is currently carrying */
    public $openWorkload = 0;

    public function __construct(
        string $id,
        string $region,
        string $status,
        string $verificationStatus,
        int $joinedAt = 0
    ) {
        $this->id = $id;
        $this->region = $region;
        $this->status = $status;
        $this->verificationStatus = $verificationStatus;
        $this->joinedAt = $joinedAt;
    }

    /** A seller with no allocation yet — scenario D, and the cold-start case. */
    public function hasNeverBeenAllocated(): bool
    {
        return $this->allocatedCount === 0;
    }

    /** Allocations inside a rolling window ending now. `null` days means lifetime. */
    public function allocationsInWindow(int $now, ?int $windowDays): int
    {
        if ($windowDays === null) {
            return $this->allocatedCount;
        }

        $from = $now - ($windowDays * 86400);
        $n = 0;

        foreach ($this->allocationLog as $entry) {
            if ($entry['at'] > $from) {
                ++$n;
            }
        }

        return $n;
    }

    /** Value inside a rolling window. Count and value are deliberately separate (scenario F). */
    public function valueInWindow(int $now, ?int $windowDays): float
    {
        if ($windowDays === null) {
            return $this->allocatedValue;
        }

        $from = $now - ($windowDays * 86400);
        $sum = 0.0;

        foreach ($this->allocationLog as $entry) {
            if ($entry['at'] > $from) {
                $sum += $entry['value'];
            }
        }

        return $sum;
    }

    /** Deep copy — §18 requires every policy to start from an exact clone. */
    public function copy(): self
    {
        $c = new self($this->id, $this->region, $this->status, $this->verificationStatus, $this->joinedAt);
        $c->active = $this->active;
        $c->allocatedCount = $this->allocatedCount;
        $c->allocatedValue = $this->allocatedValue;
        $c->completedCount = $this->completedCount;
        $c->completedValue = $this->completedValue;
        $c->lastAllocatedAt = $this->lastAllocatedAt;
        $c->allocationLog = $this->allocationLog;
        $c->completionRatio = $this->completionRatio;
        $c->onTimeRatio = $this->onTimeRatio;
        $c->cancellationRatio = $this->cancellationRatio;
        $c->failedFulfilmentRatio = $this->failedFulfilmentRatio;
        $c->syntheticRating = $this->syntheticRating;
        $c->openWorkload = $this->openWorkload;

        return $c;
    }
}
