# P10 — Reconciliation

`FulfillmentReconciliationService`

## 1. It never guesses

It will create a plan when an exact confirmed reservation exists and the order
lines still match, because that is a computation with one answer — and the
planner re-verifies everything itself, so this is asking rather than deciding.

It will **not**:

- choose allocations;
- post a `sale_out`;
- reallocate;
- edit an order line;
- touch a product quantity.

Everything it declines to do is something a person has to decide, and a repair
that decides for them is how a shop ends up with stock movements nobody can
account for (ADR-139).

## 2. Sixteen detections

1. confirmed reservation without fulfillment
2. fulfillment without order context
3. fulfillment linked to the wrong reservation
4. item without order detail
5. item product/attribute mismatch
6. allocation sum mismatch
7. snapshot diverged from the reservation allocation
8. completed fulfillment without movements
9. `sale_out` without fulfillment
10. duplicate `sale_out` for an allocation
11. reservation consumed without complete movements
12. complete movements with the reservation still confirmed
13. consumed quantity invalid
14. ready with an ineligible allocation
15. failed fulfillment with movements
16. legacy order given a fulfillment

`detect()` is **SELECT only** and always safe to run. It is called by a screen
somebody opened because they were already worried; it must not also change
something. A test asserts the method body contains no write verb.

## 3. Two repairs, both idempotent

**Plan a missing fulfillment.** The planner re-verifies the reservation, the
lines and the allocations, and refuses if anything has moved.

**Complete a status the movements already earned.** The shape a crash between
`COMMIT` and the next statement would leave. This writes **no** movement — it
records what the ledger already proves.

Only when unambiguous: if `consumed !== planned`, it is skipped. A partial
consumption is exactly the case where a person must look, and completing it
here would declare an order served that is not.

`repair()` returns `'movements_created' => 0` and `'ledger_changed' => false`.
There is no branch that makes either untrue.
