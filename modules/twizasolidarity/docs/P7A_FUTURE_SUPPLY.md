# P7A — Future Supply

Module `twizasolidarity` 0.7.1 · schema 6 · 2026-08-01

---

## 1. Future supply is not availability

"A cooperative could make this" is a different sentence from "this is in
stock", and P7A never lets the second be inferred from the first (ADR-091).

Supply options are reported **alongside** the stock figures, never added to
them.

## 2. The four kinds

| Type | Meaning |
| --- | --- |
| `in_stock_candidate` | sellable stock exists under this offer right now |
| `cooperative_supply` | an ordinary offer; the cooperative holds or can send it |
| `made_to_order` | it would be made on request — **not stock** |
| `unavailable` | no eligible offer at all |

Only `in_stock_candidate` carries a quantity, and only one option ever does — a
caller summing the options must not double-count the same stock.

## 3. Eligibility

An offer is an option only when it is `active`, `approved` and `eligible`, and
its cooperative is `active`, `approved` and `verified`. An offer under an
ineligible cooperative is not an option however good the offer looks, and
`availability_active_offer_ineligible_cooperative` reports the combination.

## 4. Production capacity is not stock

An offer may declare it can produce 200 units a month. That cooperative has
**no units today**. Totalling capacity into an availability figure would be the
single most misleading thing this service could do, so:

- capacity is never read as a quantity — the service does not reference
  `production_capacity_quantity` at all, and a test asserts that;
- nothing is deducted from a capacity;
- no cooperative is chosen;
- no replenishment request is created.

## 5. Preparation is not delivery

`preparation_days_min` / `preparation_days_max` come straight from the offer.
The estimate says what it is, every time it is rendered:

```
No sellable stock.
Made-to-order supply may be possible.
Preparation estimate: 5–8 calendar days.
Delivery time not included.
```

`PreparationEstimate::toArray()` carries `is_delivery_promise: false`. Merging
two estimates takes the **union**, not the average: the honest answer to "how
long might this take" is the widest, not the best (ADR-092b).

An inverted range (`max < min`) is repaired rather than propagated as a
negative duration, and `availability_offer_invalid_preparation_range` reports
the underlying data.

## 6. Verified live

```
made-to-order offer, no stock, capacity 200/month
  physical 0 · sellable 0
  status                    made_to_order
  made_to_order_possible    true
  future_supply_possible    false   ← it is not ordinary supply
  preparation               5–8 calendar days. Delivery time not included.
  capacity counted as stock no
```

## 7. Related

- [P4_CAPACITY_AND_PREPARATION.md](P4_CAPACITY_AND_PREPARATION.md) — where the numbers come from
- [P7A_AVAILABILITY_SERVICE.md](P7A_AVAILABILITY_SERVICE.md) — how the status is decided
- ADR-091, ADR-092b in [DECISIONS.md](DECISIONS.md)

---

## Amended by P7A.5 — a product-level offer is not a guaranteed combination offer

A cooperative may register one offer for "argan oil" and none for the 250ml
bottle. Asked about the 250ml, that offer is a plausible route and nothing
more: nobody has promised that size, its lead time or its price.

- **Present stock is never approximated.** Physical units are matched on the
  exact `id_product_attribute_snapshot`, always. There is no such thing as
  approximate stock.
- **Future supply prefers the exact offer.** The repository orders offers with
  `id_product_attribute DESC`, so a combination-specific offer comes first.
- **A product-level offer answering a combination question is marked.**
  `product_level_fallback: true`, `guaranteed_for_combination: false`.

The marker is a fact about the **match**, not about the offer: the same offer
is exact for a product-level question and a fallback for a combination one.

The admin template shows a warning badge on a fallback, translated into French
and Arabic. Rendering it beside an exact offer with no distinction is how "we
can probably get that" becomes "we have that" in the mind of whoever is
reading. A diagnostic fails if any option is ever both a fallback and
guaranteed.

See ADR-101.
