# P10 — Stock consumption

## 1. All of it, or none of it

An order allocated across three batches posts three `sale_out` movements
inside **one** transaction. If the third fails, the first two are rolled back
and the ledger is exactly as it was.

There is no path that leaves an order half-consumed, because half-consumed is
a state nobody can act on: the customer has nothing, the shelf is short, and
no record says which (ADR-133).

## 2. Sequence

1. `START TRANSACTION` — exactly one, for the whole operation.
2. Lock the fulfillment.
3. Lock the reservation; it must be `confirmed`.
4. Lock the items, ascending.
5. Lock the allocations, ascending.
6. Lock the batches, then the locations, ascending.
7. **Check every allocation before writing anything.**
8. Post one `sale_out` per allocation.
9. Recompute consumed totals from the movements.
10. Compare against the plan.
11. Items → `consumed`; fulfillment → `completed`.
12. Reservation `confirmed` → `consumed`.
13. `COMMIT`.

The locking order is the same shape and the same direction the reservation
service uses, on purpose: a reservation and a fulfillment touching the same
batch queue behind each other instead of deadlocking.

## 3. Everything is checked before anything is written

Batch present, not blocked, not expired, location present and active, and the
allocated units still physically there per the ledger.

Checking as we go would post the first two movements and then discover the
third batch is blocked — the rollback that follows is correct but avoidable
noise.

## 4. The plan and the ledger are compared

`plannedTotal` comes from the allocations. `consumedTotal` is recomputed from
the movements that were actually written. They are computed from different
places on purpose: if they disagree, the write did something other than what
was intended, and the whole operation is abandoned rather than reported as a
success.

## 5. An employee, never `system`

Every one of these transitions is a person asserting a physical fact — that
goods left the building — and no unattended process is in a position to assert
it. Both the consumption service and `postSaleWithinTransaction` refuse a
`system` actor.

## 6. The reservation transitions in the same transaction

`confirmed → consumed` happens before the `COMMIT`, alongside the last
movement. Splitting them would leave a window in which the stock has gone from
the ledger and the reservation still holds it back — the double subtraction
P10.11 exists to prevent (ADR-134).

## 7. No reallocation

A blocked batch is refused, not swapped. The obvious move is to find another
batch, and the obvious move is wrong: the customer was told they had **these**
units, and moving the promise silently is how a cooperative loses a sale it
was told it had made (ADR-137).

The allocation still points at the blocked batch afterwards. A live
verification asserts exactly that.

## 8. No silent partial

If only part of the allocated stock is available, consumption is **refused**,
the reservation stays `confirmed`, and the failure is typed. There is no
backorder fulfillment and no partial completion.

## Consumption is never undone (P13)

A consumed reservation is never moved back to confirmed or released.
`CancellationExecutionService` refuses it by name with `reservation_consumed`,
and refuses a post-consumption case outright with `post_consumption_needs_return`
— goods that have left come back through a customer return, or they do not come
back, and either way a status change is neither.
