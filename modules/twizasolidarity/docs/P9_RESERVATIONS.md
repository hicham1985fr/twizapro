# P9 — Reservations

Module `twizasolidarity` 0.9.0 · schema 9 · 2026-08-01

---

## 1. The one sentence

**A reservation reduces what anybody else may reserve, and reduces nothing
else.**

```
  ledger_balance      unchanged
  physical_on_hand    unchanged
  stock_available     never written
  free_to_reserve     ledger_balance − allocations of holding reservations
```

It is a temporary **claim** on quantity the ledger already holds — not a
movement, not a promise of payment, and not proof that anything has been sold
(ADR-118).

There is deliberately no `quantity_delta` column in any of the three tables.
That column belongs to the ledger, and putting one here would make this a
second, quieter ledger nobody reconciles.

## 2. The three tables

| Table | Holds |
|---|---|
| `ts_stock_reservation` | one claim, for one cart context: status, TTL, idempotency key, policy versions |
| `ts_stock_reservation_item` | what was asked for and what was held, per product line |
| `ts_batch_allocation` | which units, from which batch, in which location, and why |

Batch ids live in **allocations**, never on the item. A line can be served by
several batches; squeezing that onto the item would mean either a nullable
column that is usually wrong or a list nobody can join on.

## 3. `holding()` is the most consequential list in the phase

```php
ReservationStatus::holding()  →  ['active', 'confirmed']
```

Anything on it stops another customer buying those units. Anything **missing**
from it silently frees stock somebody is counting on (ADR-119).

`pending` is deliberately absent: a reservation with no allocations holds
nothing, and treating it as a hold would sterilise stock on the strength of an
unfinished write.

## 4. `confirmed` is not `consumed`

| Status | Means | Written by |
|---|---|---|
| `active` | holding, no order yet | P9 |
| `confirmed` | an order exists and owns this claim; **still holding** | P9 |
| `consumed` | the stock has **left the ledger** | **P10 only** |

Confirming is a statement about bookkeeping. The jar is still on the shelf,
still counted by the ledger, and still held back from everybody else. It leaves
when a `sale_out` movement is posted, and P9 writes none — a diagnostic fails
if anything ever sets `consumed` (ADR-118).

## 5. Idempotency

The key is **derived**, from the context and the plan, never supplied by a
caller and never containing a clock reading. A key with a timestamp in it would
make every retry a new reservation, which is the opposite of what a key is for.

- Same key, same payload → the same reservation, `already_reserved`.
- Same key, **different** payload → `idempotency_conflict`, refused. Honouring
  it would silently hold a different quantity than the caller believes.
- A unique index on the key makes it true under concurrency, not merely likely.

## 6. Partial reservation

Under `immediate_only` — the only policy P9 implements — a shortfall refuses
the **whole** reservation (ADR-120). Quietly reserving four of six would leave
the customer expecting six.

The allocation function still reports the shortfall; deciding whether it is
acceptable belongs to the fulfilment policy, not to the allocator.

## 7. What P9 never does

No `sale_out`. No stock movement. No `stock_available` write. No hook of its
own. No front-office output. No fulfilment or shipment entity. No customer
personal data. Six source-scanning diagnostics keep it that way.

## 8. Related

[P9_BATCH_ALLOCATION.md](P9_BATCH_ALLOCATION.md) ·
[P9_ALLOCATION_POLICY.md](P9_ALLOCATION_POLICY.md) ·
[P9_LOCKING_AND_CONCURRENCY.md](P9_LOCKING_AND_CONCURRENCY.md) ·
[P9_EXPIRY_AND_RELEASE.md](P9_EXPIRY_AND_RELEASE.md) ·
[P9_QUICKORDER_LIFECYCLE.md](P9_QUICKORDER_LIFECYCLE.md)
