<?php
/**
 * TWIZA Solidarity — the scenario families, built from nothing.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY ENTITY HERE IS SYNTHETIC AND SAYS SO. Ids are `SIM-` strings,   │
 * │  never integers, so a simulated seller can never be joined to a real    │
 * │  cooperative by accident. Nothing is written to any table.             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Regions are ABSTRACT — `REGION-A`, `REGION-B` — because the architecture
 * review proved real geography cannot support locality allocation yet:
 * `ts_geo_province` and `ts_geo_city` are empty and 580 of 788 customer
 * addresses have `city = "-"`. The simulation answers "what happens if
 * locality is preferred", not "who is really nearest".
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Simulation;

use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;
use Twiza\Solidarity\Domain\Offer\OfferEligibility;
use Twiza\Solidarity\Domain\Offer\OfferStatus;
use Twiza\Solidarity\Domain\Offer\SupplyMode;
use Twiza\Solidarity\Simulation\Domain\SimDemand;
use Twiza\Solidarity\Simulation\Domain\SimOffer;
use Twiza\Solidarity\Simulation\Domain\SimSeller;
use Twiza\Solidarity\Simulation\Domain\SimulationClock;
use Twiza\Solidarity\Simulation\Domain\SimulationState;

final class ScenarioCatalogue
{
    public const PRODUCT = 'SIM-PRODUCT-1';
    public const CATEGORY = 'SIM-CAT-1';

    /** Every family the brief requires, keyed by its letter. */
    public static function families(): array
    {
        return [
            'A' => 'single eligible seller',
            'B' => 'ineligible high-score seller never wins',
            'C' => 'same-region vs different-region',
            'D' => 'zero-order seller',
            'E' => 'low vs high historical turnover',
            'F' => 'low vs high historical allocation COUNT (not turnover)',
            'G' => 'synthetic rating present and absent',
            'H' => 'objective reliability, separate from rating',
            'I' => 'different lead times',
            'J' => 'different capacities / workload',
            'K' => 'physical stock vs made-to-order',
            'L' => 'seller becomes ineligible mid-run',
            'M' => 'exact tie',
            'N' => 'starvation detection',
            'O' => 'new entrant after history exists',
            'P' => 'dominant incumbent vs smaller sellers',
            'Q' => 'capacity saturation forces a move',
        ];
    }

    public static function approvedSeller(string $id, string $region, int $joinedAt = 0): SimSeller
    {
        return new SimSeller($id, $region, CooperativeStatus::APPROVED, VerificationStatus::VERIFIED, $joinedAt);
    }

    public static function approvedOffer(
        string $sellerId,
        string $supplyMode = SupplyMode::CONSIGNMENT,
        int $stock = 1000,
        int $capacity = 0
    ): SimOffer {
        $o = new SimOffer($sellerId, self::PRODUCT, self::CATEGORY,
            OfferStatus::APPROVED, OfferEligibility::ELIGIBLE, $supplyMode);
        $o->physicalStock = $stock;
        $o->declaredCapacity = $capacity;
        $o->leadTimeDaysMin = 1;
        $o->leadTimeDaysMax = 5;

        return $o;
    }

    /** A world with N approved sellers, all stock-backed, all in REGION-A. */
    public static function uniformWorld(int $sellers, string $region = 'REGION-A'): SimulationState
    {
        $state = new SimulationState(new SimulationClock(0));
        $state->addProduct(self::PRODUCT, true);

        for ($i = 1; $i <= $sellers; ++$i) {
            $id = sprintf('SIM-SELLER-%02d', $i);
            $state->addSeller(self::approvedSeller($id, $region));
            $state->addOffer(self::approvedOffer($id));
        }

        return $state;
    }

    /**
     * A deterministic demand stream.
     *
     * NO `rand()`, NO `mt_rand()`, NO `shuffle()`. Variation comes from an
     * explicit seed run through a reproducible linear congruential generator,
     * so the same seed gives the same stream on any machine and in any PHP
     * build — which `mt_rand()` does not guarantee across versions.
     *
     * @param array<int, string> $regions
     * @param array<int, float>  $values
     *
     * @return array<int, SimDemand>
     */
    public static function demandStream(
        int $count,
        int $seed,
        array $regions = ['REGION-A'],
        array $values = [100.0],
        string $productId = self::PRODUCT,
        int $hoursApart = 6
    ): array {
        $out = [];
        $x = $seed;

        for ($i = 0; $i < $count; ++$i) {
            /* Numerical Recipes LCG — small, exact in 32 bits, and reproducible. */
            $x = (1664525 * $x + 1013904223) % 4294967296;
            $region = $regions[$x % count($regions)];
            $x = (1664525 * $x + 1013904223) % 4294967296;
            $value = $values[$x % count($values)];

            $out[] = new SimDemand(
                sprintf('SIM-DEMAND-%06d', $i + 1),
                $productId,
                1,
                $region,
                $i * $hoursApart * 3600,
                $value
            );
        }

        return $out;
    }

    /** The declared seed of a stream, for the report. */
    public static function describeStream(int $count, int $seed): array
    {
        return ['count' => $count, 'seed' => $seed, 'generator' => 'LCG(1664525, 1013904223, 2^32)'];
    }
}
