<?php
/**
 * TWIZA Solidarity — a cooperative's own stock, and what is still on its way.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  TWO NUMBERS THAT ARE NEVER ADDED TOGETHER.                            │
 * │                                                                        │
 * │    physical    counted at TWIZA, derived from the ledger               │
 * │    in transit  declared as sent, not yet counted                       │
 * │                                                                        │
 * │  A single "total" column would be the most requested feature on this   │
 * │  page and the most misleading: it would let a cooperative believe      │
 * │  TWIZA can sell units nobody has opened a box to confirm.              │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Inventory;

use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeInventoryRepository;

final class CooperativeInventoryView
{
    public const VERSION = 'p17d8-cooperative-inventory-1.0.0';

    /** @var CooperativeInventoryRepository */
    private $repository;

    public function __construct(?CooperativeInventoryRepository $repository = null)
    {
        $this->repository = $repository ?? new CooperativeInventoryRepository();
    }

    /**
     * Everything this cooperative may be told about its own goods.
     *
     * @return array<string,mixed>
     */
    public function build(CooperativeContext $context, int $idLang): array
    {
        if (!$context->isGranted()) {
            return self::empty();
        }

        /* The policy decides, not this class — the same shape SSP-2 uses, so
           there is one answer to "may this actor look at this". */
        $mayRead = CooperativeAccessPolicy::mayRead(
            $context, OwnedResource::STOCK_BATCH, $context->idCooperative());

        if (!$mayRead['allowed']) {
            return self::empty();
        }

        $id = CooperativeAccessPolicy::scopeValue($context);

        if ($id < 1) {
            return self::empty();
        }

        $physical = $this->repository->physicalByPoint($id, $idLang);
        $transit = $this->repository->inTransitByPoint($id, $idLang);
        $sellable = $this->repository->sellableByPoint($id, $idLang);

        return [
            'granted' => true,
            'physical' => $physical,
            'in_transit' => $transit,
            'sellable' => $sellable,

            /* Totals are reported SEPARATELY and never summed together. */
            'physical_units' => self::sum($physical, 'physical_quantity'),
            'in_transit_units' => self::sum($transit, 'declared_quantity'),
            'points' => self::distinctPoints($physical),

            /* A FOURTH total, and still nothing is added to anything else.
               `public_sellable` is what a shop could offer today; it is not
               physical minus transit, and it is not physical at all — the
               eligible base already excludes quarantined, closed and expired
               batches and non-sellable locations. */
            'sellable_units' => self::sum($sellable, 'public_sellable'),
            'reserved_units' => self::sum($sellable, 'actively_reserved'),

            /* Kept apart from the public figure so an over-reservation is
               visible rather than rounded away (§9). */
            'has_oversell' => self::hasOversell($sellable),

            /* §31 — a negative balance is surfaced, not hidden. The page can
               then say so instead of showing a confident wrong number. */
            'has_negative' => self::hasNegative($physical),
        ];
    }

    /**
     * Is this cooperative out of stock of this product at this point?
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  A FACT, AND ONLY A FACT (§15).                                │
     * │                                                                │
     * │  "There are zero units here" is evidence. It is not a request  │
     * │  for twenty more, and it names no cooperative to supply them.  │
     * │  Replenishment policy is a separate, already-existing domain    │
     * │  that this deliberately does not call.                          │
     * └────────────────────────────────────────────────────────────────┘
     */
    public static function isOutOfStock(?int $physicalQuantity): bool
    {
        return $physicalQuantity !== null && $physicalQuantity <= 0;
    }

    /**
     * Does knowing a point is empty tell us how much to send?
     *
     * No. The quantity comes from a governed replenishment policy or from an
     * authorised human — never from this view (§19).
     */
    public static function suggestsQuantity(): bool
    {
        return false;
    }

    /** Does this view name a cooperative to supply anything? Never (§23). */
    public static function selectsSupplier(): bool
    {
        return false;
    }

    /**
     * The version of the arithmetic behind `public_sellable`.
     *
     * Not stored anywhere — it names the derivation so a later simulation
     * can say which rules produced a historical figure (§29). The
     * eligibility half is still `AVAILABILITY_POLICY_V1`; this version
     * covers only the subtraction P9 defined and this view groups.
     */
    public const DERIVATION_VERSION = 'online-sellable-v1';

    /** @return array<string,mixed> */
    public static function empty(): array
    {
        return [
            'granted' => false,
            'physical' => [],
            'in_transit' => [],
            'sellable' => [],
            'physical_units' => 0,
            'in_transit_units' => 0,
            'sellable_units' => 0,
            'reserved_units' => 0,
            'points' => 0,
            'has_negative' => false,
            'has_oversell' => false,
        ];
    }

    /** @param array<int,array<string,mixed>> $rows */
    private static function sum(array $rows, string $field): int
    {
        $total = 0;

        foreach ($rows as $row) {
            $total += (int) ($row[$field] ?? 0);
        }

        return $total;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private static function distinctPoints(array $rows): int
    {
        $points = [];

        foreach ($rows as $row) {
            $points[(int) ($row['id_ts_sales_point'] ?? 0)] = true;
        }

        return count($points);
    }

    /**
     * Is more held than exists anywhere in this cooperative's stock?
     *
     * Read from `raw_sellable`, never from `public_sellable` — the floored
     * figure cannot be negative by construction, so asking it this question
     * would always answer no.
     *
     * @param array<int,array<string,mixed>> $rows
     */
    private static function hasOversell(array $rows): bool
    {
        foreach ($rows as $row) {
            if ((int) ($row['raw_sellable'] ?? 0) < 0) {
                return true;
            }
        }

        return false;
    }

    /** @param array<int,array<string,mixed>> $rows */
    private static function hasNegative(array $rows): bool
    {
        foreach ($rows as $row) {
            if ((int) ($row['physical_quantity'] ?? 0) < 0) {
                return true;
            }
        }

        return false;
    }
}
