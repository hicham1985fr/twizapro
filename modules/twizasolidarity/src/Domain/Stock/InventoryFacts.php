<?php
/**
 * TWIZA Solidarity — five questions about a quantity, and why they are five.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  GOODS SITTING IN A TWIZA WAREHOUSE ARE NOT TWIZA'S GOODS.             │
 * │                                                                        │
 * │  That single sentence is why these facts are modelled apart, and the   │
 * │  architecture already keeps them apart:                                │
 * │                                                                        │
 * │   SUPPLY PROVENANCE  ts_stock_batch.id_ts_cooperative_snapshot         │
 * │                      captured at reception, never updated              │
 * │   PHYSICAL LOCATION  ts_stock_movement.id_ts_storage_location          │
 * │                      → ts_storage_location.id_ts_sales_point           │
 * │   SALES CHANNEL      ts_stock_reservation.sales_channel and the cart / │
 * │                      order context — a property of the SALE            │
 * │   FULFILMENT EXECUTOR  the platform (P17-D4)                           │
 * │   OPERATIONAL ACTOR  ts_stock_movement.actor_type / actor_id           │
 * │                                                                        │
 * │  The batch carries NO location. Location lives on the ledger, so one   │
 * │  batch can stand in several places at once and its history is          │
 * │  reconstructable — without a second quantity anywhere.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THIS CLASS ADDS NO STORAGE
 *
 * Every fact above already exists and is already governed. What was missing
 * was not a table but a NAME for the distinction, and a place to pin the two
 * conservation rules so a later phase cannot quietly break them.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Stock;

final class InventoryFacts
{
    public const VERSION = 'p17d5-inventory-facts-1.0.0';

    /* ── the five questions ───────────────────────────────────────────── */

    /**
     * WHO PROVIDED IT.
     *
     * Deliberately not called "owner": the model evidences who supplied the
     * goods, and legal title is a commercial question this schema has never
     * been asked. `SUPPLY_PROVENANCE` says exactly what the batch snapshot
     * proves and no more (see the owner decision D1).
     */
    public const FACT_SUPPLY_PROVENANCE = 'supply_provenance';

    /** WHERE IT PHYSICALLY IS — derived from the ledger, never from the batch. */
    public const FACT_PHYSICAL_LOCATION = 'physical_location';

    /** THROUGH WHICH CHANNEL it may be sold — a property of the sale. */
    public const FACT_SALES_CHANNEL = 'sales_channel';

    /** WHO PERFORMED the customer fulfilment. The platform, today (P17-D4). */
    public const FACT_FULFILMENT_EXECUTOR = 'fulfilment_executor';

    /** WHICH AUTHENTICATED PARTY performed one specific action. */
    public const FACT_OPERATIONAL_ACTOR = 'operational_actor';

    /** @return string[] */
    public static function facts(): array
    {
        return [self::FACT_SUPPLY_PROVENANCE, self::FACT_PHYSICAL_LOCATION,
            self::FACT_SALES_CHANNEL, self::FACT_FULFILMENT_EXECUTOR,
            self::FACT_OPERATIONAL_ACTOR];
    }

    /**
     * Where each fact is evidenced today.
     *
     * @return array<string,string>
     */
    public static function sources(): array
    {
        return [
            self::FACT_SUPPLY_PROVENANCE => 'ts_stock_batch.id_ts_cooperative_snapshot',
            self::FACT_PHYSICAL_LOCATION => 'ts_stock_movement.id_ts_storage_location',
            self::FACT_SALES_CHANNEL => 'ts_stock_reservation.sales_channel',
            self::FACT_FULFILMENT_EXECUTOR => 'platform (P17-D4: no cooperative executes)',
            self::FACT_OPERATIONAL_ACTOR => 'ts_stock_movement.actor_type/actor_id',
        ];
    }

    /**
     * Are two of these facts the same question?
     *
     * Never. The method exists so that any code tempted to answer one with
     * another has to say so out loud, and so a mutation that collapses two
     * has something to fail against.
     */
    public static function areSameFact(string $a, string $b): bool
    {
        return $a === $b;
    }

    /* ── conservation: the two rules that must never bend ─────────────── */

    /**
     * PROVENANCE CONSERVATION.
     *
     * Moving goods into a TWIZA sales point must not change who supplied
     * them. The batch snapshot is insert-only, so the architecture already
     * guarantees this — and this predicate exists so a test can state the
     * rule rather than merely trusting the column.
     *
     * A change is only legitimate when there is no provenance yet to lose.
     */
    public static function provenanceSurvivesMove(
        ?int $provenanceBefore,
        ?int $provenanceAfter
    ): bool {
        if ($provenanceBefore === null || $provenanceBefore <= 0) {
            return true;
        }

        return $provenanceAfter === $provenanceBefore;
    }

    /**
     * QUANTITY CONSERVATION for a move between two locations.
     *
     * A transfer relocates goods; it does not create or destroy them. The sum
     * across locations must be unchanged, and the quantity that left one
     * place must be the quantity that arrived in the other.
     */
    public static function transferConservesQuantity(
        int $totalBefore,
        int $totalAfter,
        int $movedOut,
        int $movedIn
    ): bool {
        if ($movedOut <= 0 || $movedIn !== $movedOut) {
            return false;
        }

        return $totalBefore === $totalAfter;
    }

    /**
     * A reception ADDS goods, and adds exactly what was received.
     *
     * Distinguished from a transfer because the total legitimately grows —
     * the units are entering the system rather than moving inside it.
     */
    public static function receptionConservesQuantity(
        int $totalBefore,
        int $totalAfter,
        int $received
    ): bool {
        return $received > 0 && $totalAfter === $totalBefore + $received;
    }

    /* ── the two decision problems, kept apart ────────────────────────── */

    /**
     * Choosing who serves a CUSTOMER ORDER.
     *
     * The original solidarity allocation problem. Not implemented, and not
     * implemented here.
     */
    public const PROBLEM_CUSTOMER_ORDER_ALLOCATION = 'customer_order_allocation';

    /**
     * Choosing who RESTOCKS a sales point.
     *
     * A different question with a different subject: the demand comes from a
     * shelf, not from a customer, and the outcome is goods in a warehouse
     * rather than goods with a buyer.
     */
    public const PROBLEM_REPLENISHMENT_SUPPLY = 'replenishment_supply';

    /**
     * Are these the same decision?
     *
     * No — and merging them would produce one "give the order to a seller"
     * function answering two questions that have different inputs, different
     * outputs and, eventually, different governed policies.
     */
    public static function problemsAreSeparate(): bool
    {
        return self::PROBLEM_CUSTOMER_ORDER_ALLOCATION !== self::PROBLEM_REPLENISHMENT_SUPPLY;
    }

    /* ── fulfilment modes: declared, never inferred ───────────────────── */

    /** Stock already at TWIZA, executed by the platform. The path that exists. */
    public const MODE_TWIZA_STOCK = 'twiza_stock';

    /** The cooperative prepares and hands over itself. NOT YET GOVERNED. */
    public const MODE_DIRECT_COOPERATIVE = 'direct_cooperative';

    /**
     * Which mode applies to a supply arrangement?
     *
     * ┌────────────────────────────────────────────────────────────────┐
     * │  NOTHING DECLARES THIS TODAY, AND IT MUST NOT BE GUESSED.      │
     * │                                                                │
     * │  "A batch exists, therefore TWIZA fulfils" and "no batch,      │
     * │  therefore the cooperative fulfils" are both forbidden: an     │
     * │  empty shelf is an operational accident, not a commercial      │
     * │  arrangement. Mode is a business policy and needs an owner      │
     * │  decision (D2/D3) and a home on a governed entity.             │
     * └────────────────────────────────────────────────────────────────┘
     */
    public static function modeIsDeclarable(): bool
    {
        return false;
    }

    /**
     * May the presence or absence of stock decide the mode?
     *
     * No, under any circumstances.
     */
    public static function mayInferModeFromStock(): bool
    {
        return false;
    }
}
