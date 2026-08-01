# P9 — Batch allocation

Module `twizasolidarity` 0.9.0 · schema 9 · 2026-08-01

---

## 1. What an allocation is

One row saying: *this many units, from that batch, in that location, serve this
reservation line — and here is why those units.*

It is the table `free_to_reserve` subtracts from, so its accuracy is what stops
two customers being sold the same jar.

## 2. Why batch ids are not on the item

A line can be served by several batches. Putting a batch id on the item would
mean either a nullable column that is usually wrong, or a comma-separated list
nobody can join on.

## 3. Immutable while holding

Allocations are never rewritten while a reservation holds, and **releasing does
not delete them** (ADR-125).

They are the record of what was held for whom. The reservation's status is what
stops them counting; a deleted allocation is a question nobody can answer
afterwards.

## 4. `allocation_rank` and `allocation_reason`

So a person reading one row can see why *these* units and not others, without
re-deriving the whole ranking.

Ranks number the allocations actually **made** — a candidate with nothing free
is skipped without consuming a rank, so they run 1..n with no gaps for a reader
to wonder about.

## 5. No reallocation after confirmation

If a batch is blocked after an order was placed against it, P9 does **not**
silently move the order elsewhere. Three diagnostics report it as a warning and
a person decides. Automatic reallocation is a fulfilment exception workflow, and
inventing one here would move a customer's goods without anybody knowing.

## 6. Invariants

- `allocated_quantity > 0` — a zero allocation says nothing.
- The allocations of a line sum **exactly** to its `reserved_quantity`.
- Ranks are unique within a reservation.
- Product and combination match the plan snapshot exactly.
- Live allocations never exceed the ledger balance for their batch and
  location.

Each is a diagnostic; the last is the one that matters.

---

## P10 — allocations are copied, never re-run

At planning time every allocation is copied into
`ts_fulfillment_allocation` with its batch, location, quantity, rank and
reason intact, plus the `id_ts_batch_allocation` it came from.

`ALLOCATION_POLICY_V1` is **not** re-run at planning or at consumption. Neither
service references `AllocationPolicy` at all, and tests assert it.

If an allocated batch becomes blocked, expired or short, the operation is
refused and **the allocation still points at the same batch**. No automatic
reallocation, ever, in P10 (ADR-137).

A diagnostic compares the snapshot against its source in both directions; it
is expected empty forever, and the day it is not is the day somebody edited an
allocation by hand.
