# P10 — Failure and retry

## 1. Sixteen typed failures

| Group | Codes |
|---|---|
| Reservation | `reservation_missing`, `reservation_not_confirmed`, `reservation_already_consumed` |
| Plan | `order_line_mismatch`, `allocation_missing`, `allocation_sum_mismatch` |
| Units | `batch_missing`, `location_missing`, `batch_blocked`, `batch_expired`, `location_inactive`, `insufficient_physical_stock` |
| Write | `movement_conflict`, `partial_write_rolled_back` |
| Callers disagreeing | `planning_conflict`, `operation_conflict` |

Every one of these is a **refusal**, and a refusal in P10 means the ledger was
not touched. There is no code for "half of it worked", because there is no
path that leaves half of it worked.

## 2. Retryable vs needs a person

`FulfillmentFailure::retryable()` — a blocked batch may be unblocked, an
inactive location reactivated, short stock replenished, a movement conflict
may be a lost race.

`needsOperator()` — everything else. An order-line mismatch will still be a
mismatch tomorrow, and retrying it forever is how a queue fills with work
nobody looks at.

Every failure is in exactly one of the two sets, and a test asserts the
partition.

## 3. The first failure is kept

`recordFailure()` uses `COALESCE`, so a retry that fails differently does not
overwrite the original reason. The first one is what actually happened first,
and losing it means losing the only account of how the operation got here
(the P9 release-reason discipline, ADR-124).

## 4. The failure survives the rollback

The rollback undoes everything, including any status write. So the failure is
recorded in its own statement **afterwards** — otherwise the one row
explaining why nothing happened would vanish along with the nothing that
happened.

## 5. Retry is safe

- Replay with the same operation key and the same payload is idempotent.
- The same key with a changed payload conflicts.
- Retries never duplicate a `sale_out`: the derived key plus the unique index
  make a second write impossible, and the service also refuses outright if any
  allocation already has a movement.
- A completed fulfillment replays as `already_completed` and posts nothing.

## 6. No exception may endanger the order

`actionValidateOrder` fires after the order row exists. The whole hook body is
wrapped, including the error logging, and nothing is rethrown. A failure there
does not "fail the attachment" — it would tear through the middle of order
creation for an order the customer has already placed (ADR-106).
