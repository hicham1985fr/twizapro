# P10 — The fulfillment model

## 1. The rule

> **A fulfillment explains how an order is served. A `sale_out` movement
> proves stock physically left.**

Those are two different claims and they are stored in two different places.
The fulfillment is a plan; the ledger is the fact. When they disagree, the
ledger is right and a diagnostic says so.

## 2. What a fulfillment is not

- It does **not** change a product or an order line.
- It does **not** re-choose the seller for the customer. The reservation
  already decided that, under a lock, when the customer was told they had the
  goods.
- It does **not** hold stock. The reservation does that, until consumption.
- It carries **no quantity of its own**. How much was planned is the sum of
  its items; how much left is derived from the movements. A total stored on
  the fulfillment would be a third source of truth and would drift from both.

## 3. Three tables

| Table | Answers |
|---|---|
| `ts_order_fulfillment` | how this order is to be served |
| `ts_fulfillment_item` | how one order line is to be served |
| `ts_fulfillment_allocation` | which units, frozen at planning time |

### Why the allocation snapshot is not duplication

`ts_batch_allocation` belongs to the reservation and answers *"what is held
right now"*. `ts_fulfillment_allocation` answers *"what was this order planned
against"*. The two come apart the moment a reservation changes status.

Reading the live table at consumption time would mean posting `sale_out`
against whatever it says **then** — which is how an order quietly gets served
from a batch nobody planned (ADR-130).

## 4. Types and modes

| Delivery mode (from the order context) | Fulfillment type | Ends with |
|---|---|---|
| `immediate_in_store` | `immediate_store` | `handover` |
| `store_pickup` | `store_pickup` | `pickup` |
| `home_delivery` | `home_delivery_preparation` | `dispatch` |

The mapping is **total and one-to-one**. A fulfillment type is not an
operator's choice — the customer already chose how they would receive the
goods, and the plan follows that choice rather than re-deciding it.

`home_delivery_preparation` is named for what it actually is. Calling it
`home_delivery` would promise a carrier workflow that does not exist and would
make `completed` read as *"the customer has it"* (ADR-135).

**No carrier shipment. No label. No tracking. No route.**

## 5. Statuses

```
draft → planned → preparing → ready → completed
                ↘ planned → completed          (counter sale only)
        planned/preparing/ready → failed
        draft/planned/preparing → cancelled
```

`completed` and `cancelled` are **terminal**. A completed fulfillment has
movements behind it, and a status that could walk back would let a screen say
"still preparing" about goods already in a customer's bag (ADR-132).

`ready → cancelled` is deliberately absent: goods assembled for a customer are
cancelled through the order, not off the shelf.

`failed → completed` is deliberately present: a failed attempt consumed
nothing, so retrying is safe, and that is the whole point of typing the
failure rather than throwing the plan away.

## 6. `partially_completed` and `partially_consumed`

Declared. **Never written by P10.**

The one-line quickorder contract is all-or-nothing, so the code cannot produce
them. They are named here so a later multi-part workflow inherits the
vocabulary instead of inventing a colliding string — and a status the code
cannot reach is safer than one it reaches by accident (ADR-134).

`FulfillmentStatus::writableInP10()` is exactly `all()` minus one, and a test
asserts the gap stays deliberate.

## 7. `consumed_quantity` is derived

There is no setter, no increment, no `+= $take`. Every write goes through
`FulfillmentRepository::recomputeConsumed()`, which SUMs the `sale_out`
movements that actually exist — allocations first, then items from their
allocations.

A counter maintained alongside the ledger drifts from it the first time an
operation is retried, and then the plan and the movements each insist they are
right (ADR-128).

## P11 — what a fulfillment means to a planner

A `sale_out` lowers the ledger, which lowers free-to-reserve, which raises the
next replenishment need. That is the whole connection: P11 reads the
consequence and never touches the mechanism.

P11 creates no fulfillment, changes no fulfillment status and posts no
`sale_out`.

`salesPointUsage()` gained its `fulfillments` entry in P11 — it had been left
commented out through P10 itself, whose guards covered batches, locations,
contexts, reservations and order lines but not the point a fulfillment is
served from.

## Fulfillment and settlement (P12)

A settlement line records `id_ts_fulfillment_allocation`,
`id_ts_order_fulfillment`, `id_order` and `id_order_detail` where they are
known, so a figure can be traced back to the order behind it.

All four are **nullable**. A sale can leave the ledger without an order behind
it, and a line that could not be written without one would make the ledger the
weaker record — which would invert the whole basis of P12.

`fulfillmentUsage()` reports when a fulfillment is behind a settlement line.

## Fulfillment after a cancellation or a return (P13)

**Before `sale_out`.** An approved pre-consumption cancellation sets the
fulfillment to `cancelled`, releases the confirmed reservation with the typed
reason `cancellation_approved`, and KEEPS the allocations — they are the record
of what was held for whom. No movement is created.

**After `sale_out`.** The reservation stays `consumed` and is never moved back.
The fulfillment stays completed. The return records describe what happened
afterwards; a status change is not a reversal (ADR-172).

The execution reads the consumed quantity from the **ledger**, not from the
derived `consumed_quantity` column: if the case says pre-consumption and the
movements say otherwise, the movements win.

A fulfillment ALLOCATION is now undeletable while a return line names it — that
allocation is the thread from returned stock back to the sale that released it.
