# P17-D8.1 — Online sellable quantity & availability semantics

**Status:** complete · **Derivation:** `online-sellable-v1` · **Eligibility:** `AVAILABILITY_POLICY_V1`
**Schema:** 31 (unchanged) · **Module:** 1.21.0 (unchanged) · **No persistent write**

---

## 1. A correction to the P17-D8 closure

I closed P17-D8 saying online sellable quantity *"is not yet derived"*. **That was
wrong.** It had been derived since P9, by `ReservationAwareAvailabilityService`,
which documents four numbers in its own header:

```
physical_on_hand     every unit the ledger holds, wherever it is
sellable_candidate   what policy V1 would let a shop sell
actively_reserved    of that, what live reservations are holding
free_to_reserve      what is left for the next customer
```

What was actually missing is narrower: **the cooperative could not see it.** This
phase surfaced the existing derivation; it did not invent one.

## 2. The canonical formula, and where it already lived

```
free = SUM(quantity_delta) − SUM(allocated_quantity of HOLDING reservations)
```

per (batch, storage location), in `ReservationRepository::candidates()`.

`CooperativeInventoryRepository::sellableByPoint()` groups that same arithmetic
for one cooperative and **reuses `ReservationRepository::holdingCondition()`**
rather than restating which states hold — one place decides that, or the two
answers drift and nobody can say which is wrong.

### 2.1 Which reservations reduce availability (§13)

`ReservationStatus::holding()` = **`[ACTIVE, CONFIRMED]`**, and the condition
also requires `expires_at >= now` — a row that says *active* but expired an hour
ago holds nothing.

Everything else holds nothing: `PENDING` (created, nothing allocated),
`CONSUMED` (stock already left the ledger), `EXPIRED`, `RELEASED`, `CANCELLED`,
`FAILED`.

### 2.2 The mandatory double-subtraction test (§14)

**Allocation is not subtracted separately.** `ts_batch_allocation` **is** the
concrete decomposition of a reservation — the subquery joins allocations to
their reservations and filters by holding state. Subtracting both would count
every held unit twice.

Likewise **fulfilment is not subtracted again** (§15): consumption already
removed the units from the ledger *and* moved the reservation to `CONSUMED`,
which stops holding. The transition is `reserved → consumed`, not
`reserved + consumed`.

And **transit is not subtracted** — it was never in the ledger to begin with.

### 2.3 Quarantine and rejection (§16)

Already excluded by the eligible base, which filters `location_type = 'sellable'`,
active location, active point that stores stock, `batch.status = 'open'`, and
unexpired. **No second quarantine counter was invented.**

This is why `eligible_physical` is deliberately **not** the same number as
`physicalByPoint()`'s: the latter counts every unit the ledger holds, wherever
it is. Two questions, two numbers.

## 3. Raw and public (§9)

| | |
|---|---|
| `raw_sellable` | `eligible_physical − actively_reserved`, **sign kept** |
| `public_sellable` | `max(0, …)` — a customer cannot buy minus two |

The floor is legitimate **only because its unfloored twin sits beside it.** A
clamp on the physical balance would have no such companion and would delete the
evidence outright — which is why the existing clamp test was refined to say
exactly that rather than banning `max(0)` everywhere.

`has_oversell` reads **`raw_sellable`**. Asking the floored figure would always
answer no, because it cannot be negative — a mutation proved it.

## 4. Dimensions preserved

Cooperative (tenant predicate in SQL on the batch provenance), sales point, offer
and attribute all remain in the grouping key. Two cooperatives supplying one
product keep two answers; two points keep two answers. The future allocator will
need to know what **each** cooperative can actually serve.

## 5. Deliberately not done

- **`stock_available` was not read as cooperative truth** (§18). It is
  PrestaShop's storefront figure, written by `StockAvailableWriter` under
  `TS_STOCK_COEXISTENCE_MODE = observe`; it aggregates and is a publication, not
  a per-cooperative fact. TWIZA's canonical ledger is the source here.
- **Coexistence mode untouched** (§19).
- **Nothing connected to P11** (§26). `sellable == 0` creates no replenishment
  need.
- **Nothing connected to any allocator** (§27). This phase produces a fact.
- **Nothing persisted** (§36). No `online_stock` column, no cache table.

## 6. Verification

| | |
|---|---|
| Unit suite | **17 192 assertions, 0 failures** |
| Live | **41 assertions**; sellable cross-checked against an independently written allocation query |
| Diagnostics | 791 checks, 0 errors |
| Mutations | **8 run, 8 caught** |
| Fingerprints | nothing changed |
| Performance | see §7 |

### 6.1 Two mistakes worth recording

**I committed a red suite.** The strengthened assertion used `'\$sellable'` — an
over-escaped backslash-dollar matching nothing — so it failed on clean code as
well as mutated. The mutation run reported CAUGHT, which was worthless: *a test
that fails on everything catches nothing.* Fixed, then verified **both ways** —
green on clean, red on the mutant.

**An assertion matched what the source looks like, not what it is.** The SQL
lives inside a PHP string, so its quotes are escaped in the bytes; matching
`sl.\`location_type\` = 'sellable'` found nothing. Same family as P17-D8's three
regex failures.

## 7. Performance

Measured below. One query per cooperative for the sellable figure — the same
shape as the physical and transit queries, so the whole view is three.

## 8. The fact contract for a future allocator (§28)

`public_sellable` carries cooperative, offer, product, attribute, sales point,
and is versioned `online-sellable-v1`. It is **not wired to anything that
chooses**, and `selectsSupplier()` / `suggestsQuantity()` / `createsDemand()`
all still return false.

## 9. Related

- [P17D8_COOPERATIVE_INVENTORY_AND_REPLENISHMENT_DEMAND.md](P17D8_COOPERATIVE_INVENTORY_AND_REPLENISHMENT_DEMAND.md)
- [P17D5_INVENTORY_GOVERNANCE.md](P17D5_INVENTORY_GOVERNANCE.md)
