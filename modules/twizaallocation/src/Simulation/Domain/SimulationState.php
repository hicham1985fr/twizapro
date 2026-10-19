<?php
/**
 * TWIZA Solidarity — the whole world of one experiment.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  §18 OF THE BRIEF: Policy B MUST NOT INHERIT HISTORY PRODUCED BY        │
 * │  POLICY A. `copy()` is what makes the comparison valid, and a test      │
 * │  proves that mutating a clone leaves the original untouched.            │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Everything is in memory. No table, no fixture, no PrestaShop object.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Simulation\Domain;

final class SimulationState
{
    /** @var array<string, SimSeller> */
    private $sellers = [];

    /** @var array<int, SimOffer> */
    private $offers = [];

    /** @var array<string, bool> synthetic product id → active */
    private $products = [];

    /** @var SimulationClock */
    private $clock;

    public function __construct(?SimulationClock $clock = null)
    {
        $this->clock = $clock ?: new SimulationClock();
    }

    public function clock(): SimulationClock
    {
        return $this->clock;
    }

    public function addSeller(SimSeller $seller): void
    {
        $this->sellers[$seller->id] = $seller;
    }

    public function addOffer(SimOffer $offer): void
    {
        $this->offers[] = $offer;
    }

    public function addProduct(string $productId, bool $active = true): void
    {
        $this->products[$productId] = $active;
    }

    public function productIsActive(string $productId): bool
    {
        return $this->products[$productId] ?? false;
    }

    public function seller(string $id): ?SimSeller
    {
        return $this->sellers[$id] ?? null;
    }

    /** @return array<string, SimSeller> */
    public function sellers(): array
    {
        return $this->sellers;
    }

    /**
     * Every offer for a product — the candidate set BEFORE any filtering.
     *
     * Deterministically ordered by seller id so two runs enumerate candidates
     * identically; an unordered candidate set makes a tie-break unreproducible
     * however deterministic the comparator is (the ADR-122 lesson).
     *
     * @return array<int, SimOffer>
     */
    public function offersForProduct(string $productId): array
    {
        $out = [];

        foreach ($this->offers as $offer) {
            if ($offer->productId === $productId) {
                $out[] = $offer;
            }
        }

        usort($out, static function (SimOffer $a, SimOffer $b) {
            return strcmp($a->sellerId, $b->sellerId);
        });

        return $out;
    }

    /** Total value allocated across every seller — the denominator of a fair share. */
    public function totalAllocatedValue(): float
    {
        $sum = 0.0;

        foreach ($this->sellers as $s) {
            $sum += $s->allocatedValue;
        }

        return $sum;
    }

    public function totalAllocatedCount(): int
    {
        $n = 0;

        foreach ($this->sellers as $s) {
            $n += $s->allocatedCount;
        }

        return $n;
    }

    /**
     * An exact clone, sharing nothing mutable.
     *
     * The clock is rebuilt at the same instant rather than shared, because a
     * shared clock would let one policy's run advance another's.
     */
    public function copy(): self
    {
        $c = new self(new SimulationClock($this->clock->now()));

        foreach ($this->sellers as $s) {
            $c->addSeller($s->copy());
        }

        foreach ($this->offers as $o) {
            $c->addOffer($o->copy());
        }

        foreach ($this->products as $id => $active) {
            $c->addProduct($id, $active);
        }

        return $c;
    }
}
