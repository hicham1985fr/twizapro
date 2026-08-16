# P17-D3 — Fulfilment → cooperative attribution

**Status:** accepted · **Contract:** `p17d3-fulfilment-attribution-1.0.0`
**Schema:** 29 (unchanged) · **Module:** 1.19.0 (unchanged)

---

## 1. The central question, and the answer

> When an order line is fulfilled, can TWIZA prove which cooperative performed
> that fulfilment, from immutable historical evidence?

**For stock-backed fulfilment: yes — and the evidence already existed.**

```
ts_fulfillment_item
  → ts_fulfillment_allocation.id_ts_stock_batch     NOT NULL
    → ts_stock_batch.id_ts_cooperative_snapshot     NOT NULL, INSERT-ONLY
```

P17-D0 called this a *reconstruction*, because it assumed the last hop read the
**offer**, whose owner can change. It does not need to. The batch carries the
cooperative captured **at receipt**, in the same idiom as
`purchase_price_snapshot` and `supply_mode_snapshot`, and it is written only by
`StockRepository::createBatch()` — no `UPDATE` anywhere touches it.

## 2. Therefore: no new table (ADR-255)

Copying an immutable fact into a second immutable place would create two answers
that can disagree, and the copy would be the one nobody could audit. §14 asks
for the smallest structure that preserves history; the smallest is **none**.

What this phase adds is a **read model**, a **vocabulary**, and **diagnostics**.

## 3. The `ts_cooperative_snapshot` finding

P17-D0 recorded a suspected dangling reference: the name implies a table, and no
such table exists.

**Re-measured: there is nothing to repair.** `id_ts_cooperative_snapshot` is a
snapshot **column** on `ts_stock_batch` (and on `ts_settlement_line` /
`ts_settlement_statement`), `NOT NULL`, holding a cooperative id. No prerequisite
phase is required, and §10's stop-condition does not fire.

## 4. Grain — the allocation

One order line's units can be drawn from two batches owned by two different
cooperatives. Answering per **order** — or even per **line** — would force one to
be dropped, and the one dropped would be whichever the query reached second.

The **allocation** is the finest grain at which the evidence is unambiguous, and
it carries its own `consumed_quantity`, so partial and multi-cooperative
fulfilment are representable without inventing anything.

## 5. What the evidence means — C, not D

§7 lists five candidate meanings. This is **C: whose stock was consumed**.

That is *not* proof the cooperative performed the work — a sales point can ship
goods received from a cooperative that never touched the order. The evidence
kind is named `stock_batch_consumed` and `meaningOf()` says so in words.

`operator_confirmed` and `made_to_order_confirmed` are **declared with no
producer**, so a fact needing them is refused by construction rather than
quietly answered with the stock evidence.

## 6. Assignment ≠ fulfilment

`compare()` yields `MATCH` / `MISMATCH` / `NO_ASSIGNMENT` / `UNKNOWN`.

A mismatch is **measured, never repaired**: it is the only signal that the two
records ever differed, and no automatic repair could know which is wrong.
`attribution_mismatch_auto_repaired` guards that boundary.

`NO_ASSIGNMENT` is a live state here — 603 order lines, zero assignments.

## 7. Stocked vs made-to-order

`ts_fulfillment_allocation.id_ts_stock_batch` is **NOT NULL**, so *every*
fulfilment consumption names a batch. There is no batchless fulfilment path, and
fulfilment planning contains **no made-to-order branch**.

So made-to-order goods, if they exist, must be **received as a batch first** —
acquiring the same immutable cooperative snapshot. The only supply mode present
on any batch today is `purchased`.

**This is not proof that made-to-order execution is attributable** — it is proof
that no *unattributable* fulfilment path currently exists.
`attribution_fulfilled_item_without_evidence` will report one the moment it does.

## 8. Historical policy — no backfill

Reported separately, as §16 requires:

| | count |
|---|---|
| fulfilment items | **0** |
| allocations | **0** |
| provable from batch snapshot | **0** |
| fulfilled items without allocation | **0** |

There is no fulfilment history at all, so nothing was backfilled and no
backfill code exists. The read model derives, it does not persist.

## 9. P17-D1 fact integration — DEFERRED

No execution fact was promoted. §20 requires identity + event + timestamp +
grain + semantics for each candidate, and with **zero fulfilments** none can be
proven end-to-end. `fulfilled_assignments` and `fulfilled_gmv_ttc` stay refused.

Also kept separate per §21: `lead_time_at_assignment` is a **declared** term;
any future `measured_fulfilment_duration` is a different fact, and their
difference is not "seller delay" until responsibility for both timestamps is
established.

## 10. Limitations

1. **The evidence proves whose stock, not whose hands.**
2. **No execution facts are measurable yet** — zero fulfilments.
3. **Live execution-path verification is DEFERRED**: creating a fulfilment emits
   `SALE_OUT` rows into the **append-only** stock ledger and moves batch
   quantities, and the ledger's governance forbids deleting them. Shape and
   immutability are verified read-only against the real database instead.
4. **One mutation survives for want of data** — replacing the per-allocation
   quantity with the whole line's is unobservable while no allocation exists.
5. **No BO surface was built** — §24 says build one only if attribution needs a
   human fact; it does not.

## 11. Related

- [P17D2_ASSIGNMENT_SNAPSHOT.md](P17D2_ASSIGNMENT_SNAPSHOT.md)
- [P17D1_SELLER_PERFORMANCE_FACTS.md](P17D1_SELLER_PERFORMANCE_FACTS.md)
- [P10_FULFILLMENT_MODEL.md](P10_FULFILLMENT_MODEL.md)
- [P5_STOCK_BATCHES.md](P5_STOCK_BATCHES.md)
