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

---

## 9. Usage guards

A batch or storage location with allocation history **cannot be hard-deleted**,
and a cart context with a reservation against it cannot be cleaned up.

| Guard | Counts |
|---|---|
| `StockRepository::batchUsage()` | movements **and** allocations |
| `SalesPointRepository::locationUsage()` | movements, receiving, **and** allocations |
| `CartContextRepository::cartContextUsage()` | item plans, order contexts, **and** reservations |

**Historical allocations count too.** A released reservation's allocations are
kept deliberately — they are the record of what was held for whom (ADR-125) —
and deleting the batch underneath them would turn that record into a dangling
id nobody can resolve.

Cleanup order: allocations → items → reservations → context.

## 10. Back Office

Stock ledger → **Reservations and allocations**. Read-only.

Shows the code, context, cart, order, product, requested/reserved/unreserved,
status (with a `past due` badge computed against the same instant as the rest
of the screen), expiry, channel, release reason, policy version, and every
allocation with its rank, batch, location, quantity and reason.

**No write control of any kind** — no release button, no expire button, no
batch change, no quantity edit, no delete. Expiry runs from the command line
and release requires an explicit typed reason through the service, because a
reservation moved by accident is stock promised to the wrong customer
(ADR-125).

---

## 11. P10 — `confirmed → consumed`

A reservation becomes `consumed` only when **every** planned unit has a
`sale_out` behind it, and only inside the same transaction as the last
movement.

| | |
|---|---|
| Partial consumption | impossible — the operation is all-or-nothing |
| A failed attempt | reservation stays `confirmed` |
| A cancelled fulfillment | reservation stays `confirmed` (ADR-138) |
| Replay | no duplicate movement, no duplicate transition |

A `consumed` reservation no longer holds stock — and it does not need to,
because the ledger balance has already fallen by the same units.

`reservationUsage()` now counts fulfillments and fulfillment items: a
reservation is the provenance of every unit that left for its order, and
removing it would leave the fulfillment unable to say where its plan came
from.

---

## 12. P11 — reservations are supply, not demand, to a planner

Replenishment reads `free_to_reserve` — the figure P9 already computes as
`ledger balance − allocations of holding reservations`.

A reservation therefore **raises** a need rather than lowering one: stock held
for a customer is stock that will not fill the shelf, so the planner sees less
free supply and asks for more.

P11 never creates, releases, confirms or consumes a reservation, and never
reserves anything for a replenishment request. `reservationUsage()` is
unchanged by P11.
