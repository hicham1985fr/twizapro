# P10 — Planning

## 1. Planning moves no stock

Not one movement. Not one `stock_available` row. Not one product quantity. Not
one reservation status change. Every outcome carries
`'ledger_changed' => false` so a caller can assert it rather than trust it.

If planning also consumed, an order that failed to be prepared would have
taken stock off the shelf that nobody ever handed to anyone (ADR-129).

## 2. Planning chooses nothing

The batches come from the confirmed reservation, exactly as it froze them.
`FulfillmentPlanningService` does not reference `AllocationPolicy` at all, and
a test asserts it.

A planner entitled to re-run the allocation is entitled to a **different
answer** than the one the customer was given — and the customer would never
know their jar had been swapped (ADR-130).

## 3. Sequence

1. Lock the order context.
2. Replay check — an existing plan for this context.
3. Lock the reservation; it must be `confirmed`.
4. Match order lines to reservation items, **exactly**.
5. Read the frozen allocations; verify each item's allocations sum to what was
   reserved for it.
6. Resolve the single sales point.
7. Write fulfillment → items → allocation snapshots.
8. Commit.

Locking uses `executeS`, never `getRow`: PrestaShop appends `LIMIT 1` to
`getRow`, and `FOR UPDATE LIMIT 1` is a syntax error MySQL reports as 1064.

## 4. The line match is total

Product **and** combination **and** quantity. Every item paired, no line left
over. Two identical lines pair one-to-one rather than both onto the first.

A partial match would produce a plan that serves some lines and silently
ignores others. Matching on product alone would happily serve the wrong line
of a two-line order — and the customer would receive the right jar against the
wrong promise.

## 5. One sales point

Allocations spanning two sales points are refused as `location_missing`. P10
has no cross-point shipment workflow, so a plan whose units sit in two points
is not a plan it can execute — and inventing a transfer here would move stock
nobody authorised.

## 6. Idempotency

The operation key is **derived**: `ts_plan_<order context>_<payload hash>`.
No clock, no random, no counter. Two hook invocations racing on the same order
compute the same key, and the unique index on `id_ts_order_context` lets
exactly one through.

| Situation | Result |
|---|---|
| Same context, same payload | `already_planned`, the same fulfillment |
| Same context, **different** payload | `planning_conflict` — refused |
| Second fulfillment for the same context | refused by the unique index |

A changed payload is not a retry. Something changed under a plan the customer
already agreed to, and silently replacing it would serve them a different
order than the one they placed.

## 7. Trigger

Planning runs in `actionValidateOrder`, **after** the reservation confirms and
only when the confirmation succeeded.

A planning failure is logged as `fulfillment_planning_failed` and **the order
continues untouched**. The order exists, the customer has committed, and an
unplanned fulfillment is a reconciliation task — the reservation is still
confirmed and still holding the stock, so nothing has been given away
(ADR-136).

Legacy orders get no fulfillment. There is no order context, so there is no
confirmed reservation, so there are no allocations to plan against.
