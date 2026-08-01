# P4 — Capacity, Order Limits and Preparation

Module `twizasolidarity` 0.5.0 · schema 4 · 2026-07-31

Three quantity-shaped and date-shaped fields that are easy to mistake for stock
and for delivery dates. They are neither.

---

## 1. Four concepts, kept apart

| Concept | Question it answers | Where | Phase |
|---|---|---|---|
| **Production capacity** | what *could* be produced in a period | `production_capacity_quantity` + `_period` | P4 — planning only |
| **Order limit** | how much may be asked at once from this offer | `minimum_quantity` / `maximum_quantity` | P4 — enforced |
| **Stock** | what physically exists | *(nothing in P4)* | P5 |
| **Availability** | what may be sold right now | *(nothing in P4)* | P7 |

Only the order limit is enforced in P4, and it constrains an **order line**, not
an inventory. That is why an entity which stores no quantity is nonetheless
allowed to have `minimum_quantity` and `maximum_quantity` columns.

---

## 2. Production capacity

Optional. `day`, `week` or `month`.

**It is never decremented, never reserved against, never consulted to decide
whether something can be sold, and never summed into an availability figure.**
It exists so a buyer can have a conversation with a cooperative. See
[ADR-047](DECISIONS.md).

Rules:

- both the quantity and the period, or neither — a number with no period says
  nothing, and a period with no number says less;
- the quantity, when given, must be at least 1;
- the period must be one of the three known values.

Capacity never gates activation: an offer with no capacity recorded can be
perfectly active.

---

## 3. Order limits

- `minimum_quantity >= 1` — always present;
- `maximum_quantity` optional; when present, `>= minimum_quantity` and `>= 1`.

Equal bounds are valid ("exactly 12 or nothing"). These bound what may be
*asked of the offer*; they say nothing about what exists.

---

## 4. Preparation delay

`preparation_days_min` and `preparation_days_max`, in **calendar days**.

This is **how long the cooperative needs to prepare goods**. It is **not a
delivery promise** ([ADR-048](DECISIONS.md)): it excludes transport, handling,
carrier lead time, weekends and holidays, and **P4 computes no delivery date and
shows nothing to a customer**. A test asserts that no file derives a
`delivery_date`, `estimated_delivery` or `promise_date` from these fields.

Rules:

- both are whole numbers, `>= 0`;
- `max >= min`;
- a stocked offer may legitimately be `0`–`0`;
- **a `made_to_order` offer requires `max >= 1`** — goods that do not exist
  until ordered take non-zero time to make.

Working days and holidays are deliberately absent. Introducing a calendar here
would mean a second, half-built one when carriers arrive; a later delivery
promise composes this window with transport and a proper working-day calendar.

---

## 5. Supply mode

`consignment`, `purchased`, `made_to_order`.

The column is `default_supply_mode`, not `supply_mode`, and the name is the
point: it is the arrangement *this offer proposes*, not the ownership of any
physical goods. **P5 copies it onto each `StockBatch` and freezes it there**
([ADR-045](DECISIONS.md)) — a batch received on consignment stays consignment
even if the offer is later renegotiated.

**No supply mode creates stock.** `made_to_order` permits a later absence of
stock; it does not make an offer available.

---

## 6. Related

- [P4_COOPERATIVE_PRODUCT_OFFERS.md](P4_COOPERATIVE_PRODUCT_OFFERS.md)
- [DECISIONS.md](DECISIONS.md) — ADR-045, ADR-047, ADR-048

---

## How P7A reads these numbers

**Preparation days** are quoted, as a range, with a fixed disclaimer:

```
Preparation estimate: 5–8 calendar days.
Delivery time not included.
```

`PreparationEstimate` carries `is_delivery_promise: false`, and merging two
ranges takes the union rather than the average — the honest answer to "how long
might this take" is the widest (ADR-092b). An inverted range is repaired rather
than propagated, and `availability_offer_invalid_preparation_range` reports the
underlying data.

**Production capacity is never read at all.** `AvailabilityService` does not
reference `production_capacity_quantity`, and a test asserts that it does not.

A cooperative that can make 200 units a month has **no units today**. Totalling
capacity into an availability figure would be the single most misleading thing
that service could do — so capacity informs a human decision about supply, and
never a number about stock (ADR-091).

## P11 — how capacity and preparation are actually used

**Preparation** became a ranking criterion, and the most important one after
combination match. Shortest **maximum** first, then minimum: the worst case is
what a shelf actually waits for; the best case is a hope (ADR-145).

**Capacity** is informational only. A request exceeding a stated capacity
produces a warning, and that is all. Nothing splits the order, reserves
capacity, or decrements it.

**Absent capacity means UNKNOWN, not zero.** Treating an unstated capacity as
zero would exclude every cooperative that has not filled the field in
(ADR-148). `capacityWarning()` returns `known => false` and `exceeds => false`
in that case, and a test asserts both.
