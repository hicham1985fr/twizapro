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
