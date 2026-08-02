# P10 — The `sale_out` movement

## 1. Promoted, and still refused by hand

`sale_out` moved from *reserved* to *usable* in P10, exactly as P6 promoted
`receipt_in`. Both are still refused by the generic `StockLedgerService::post()`.

**Being a valid movement type and being postable by hand are different
permissions.** A hand-posted sale is stock leaving the ledger with no order
behind it, no allocation to consume and no reservation to close — the exact
discrepancy the ledger exists to prevent (ADR-131).

The only path is `postSaleWithinTransaction()`, which opens no transaction and
takes no lock, because the caller owns both.

## 2. Rules

| Property | Value |
|---|---|
| Sign | always negative; passed positive and negated by the policy |
| Quantity | exactly the allocation's `allocated_quantity` |
| Batch / location | from the allocation, never re-chosen |
| `reference_type` | `fulfillment` |
| `reference_id` | the OrderFulfillment |
| `reference_line_id` | the **FulfillmentAllocation** |
| `reason_code` | `fulfillment_handover` / `_pickup` / `_dispatch` |
| Actor | `employee`, required, non-zero |

### Why the line is the allocation and not the item

One documented convention, chosen once. The allocation is what the movement is
one-to-one with. An item served from two batches produces two movements, and
pointing both at the item would make them indistinguishable — which is
precisely the case where telling them apart matters (ADR-130).

## 3. Idempotency

```
idempotency_key = ts_fulfil_<fulfillment>_alloc_<allocation>_<transition>
correlation_key = ts_fulfil_<fulfillment>_<transition>
```

**Derived, never generated.** No clock, no random, no counter. Two callers
racing to hand over the same order compute the same key, and the unique index
lets exactly one win. A generated key would let both win, and the customer's
jar would leave the ledger twice.

The transition is part of the key because a pickup and a handover of the same
allocation are different physical claims. If a plan ever legitimately produced
both, silently collapsing them into one key would hide that rather than refuse
it.

The correlation key makes *"all the movements of that handover"* a query
rather than a reconstruction — which is what a rollback investigation needs.

## 4. What refuses a sale

- an unconfirmed reservation;
- an unplanned fulfillment;
- a positive delta;
- a non-`fulfillment` reference;
- a missing fulfillment or allocation id;
- a `system` actor;
- a blocked, closed or archived batch;
- an inactive location;
- an insufficient balance at that batch and location;
- an idempotency key already used for different work;
- the generic ledger form, always.

## What a sale_out becomes in P12

Money owed.

A `sale_out` on a `consignment` or `made_to_order` batch, inside an open
period's half-open window, becomes exactly one settlement line — priced from
the batch snapshot, quantity taken as the absolute value of the negative
delta.

A `sale_out` with a **positive** delta is refused as `movement_sign_invalid`
rather than settled as though the sign had been a typo.

`uq_ts_settlement_line_movement` is UNIQUE on the movement alone, so one
`sale_out` is settled once in the whole system — not once per statement
(ADR-157).

A `sale_out` that falls inside an already-approved period is **not** appended
to it. It stays unsettled and waits for the next open period covering it
(ADR-166).

## What a sale_out becomes when goods come back (P13)

Nothing. It stays exactly as it was.

The reverse path adds a separate positive movement on a separate batch, and
records a settlement reversal beside the original settlement line. The
`sale_out` is not reduced, not marked, and never carries a
`reverses_movement_id` (ADR-172).

A diagnostic — `sale_out_reversed_or_deleted` — watches for a sale with a
non-negative delta or a reversal pointer, and four test topics assert the
absence of any UPDATE or DELETE against `ts_stock_movement` across the whole
reverse path.
