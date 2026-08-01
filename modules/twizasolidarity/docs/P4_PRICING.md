# P4 — Acquisition Pricing and Price History

Module `twizasolidarity` 0.5.0 · schema 4 · 2026-07-31

---

## 1. One price, and it is internal

`purchase_price` is **what TWIZA pays the cooperative**. It is never shown to a
customer, never used as a selling price, and the selling price is never stored
in this module at all. `selling_price`, `retail_price`, `price_ttc` and
`customer_price` are rejected as payload keys by
`OfferValidator::forbiddenFields()`.

---

## 2. Precision: DECIMAL(20,6), never a float

The column is `DECIMAL(20,6)`. There is no `FLOAT` or `DOUBLE` anywhere in the
P4 schema, and a test asserts it.

A binary float cannot represent `0.1` exactly. An acquisition price that
survives arithmetic into a settlement total must not drift, and the drift only
shows up once there is enough money involved to notice. The scale matches
PrestaShop's own price precision, so no conversion is needed at the boundary.

`OfferValidator::formatPrice()` renders to exactly six decimals for storage, and
`normalisePrice()` rounds to the column's scale — so the value written and the
value compared are the same value.

---

## 3. Currency: stored explicitly, must be MAD

`currency_iso` is `MAD` in V1 and validation refuses anything else. **No currency
conversion is implemented.**

The column is stored even though it is constant today, and that is deliberate: a
frozen price with an *implicit* currency becomes ambiguous the day a second
currency appears, and the historical rows would be unrecoverable. Storing it now
costs three bytes and removes a future archaeology problem.

---

## 4. Price history is append-only

`ts_offer_price_history` records every change:

| Column | |
|---|---|
| `old_price` | **NULL on the first row** — this is how "opening price" is expressed |
| `new_price` | the price after the change |
| `currency_iso` | as at the time of the change |
| `changed_by_employee` | who |
| `reason` | optional free text |
| `changed_at` | when |

**Append-only means append-only.** There is no `UPDATE` and no `DELETE` against
this table anywhere in the module — except the fixture cleaner removing a
`TEST-` offer together with its history — and the Back Office offers no control
that could produce one. See [ADR-046](DECISIONS.md).

A save that does not change the price appends nothing: the journal records
*changes*, not saves.

### 4.1 A PrestaShop trap worth knowing

`Db::insert()` writes `''` for a PHP `null` unless `$null_values = true` is
passed, and a `DECIMAL` column reads `''` back as `0.000000`.

Without that flag the opening row would claim the price rose from zero, and the
"opening price" semantics would be silently lost. **This was found in live
verification, not by reading the code** — the first run stored `0.000000` where
NULL was intended. The same flag matters for `maximum_quantity` and the capacity
columns, where a null would otherwise become `0` and read as "maximum below
minimum".

---

## 4.2 Immutability, and its limit

The journal is append-only through every application path, and the module's
Back Office offers no control that could edit or remove a row. It is **not**
database-level immutability: the module's database user holds `UPDATE` and
`DELETE` on its own tables, so direct SQL can still alter history. What the
module provides instead is detection — see
[P4_5_PRICE_HISTORY_IMMUTABILITY.md](P4_5_PRICE_HISTORY_IMMUTABILITY.md).

A change made without an employee session records
`changed_by_employee = 0`, exposed as `OfferRepository::ACTOR_SYSTEM`. Employee
ids start at 1, so it cannot collide with a real one.

---

## 5. What P5 must do with this

P5 does exactly this: `StockBatch.purchase_price_snapshot` is copied from the
offer at creation and **never re-read** ([ADR-054](DECISIONS.md)). Verified
live — editing the offer from `8.400000` to `99.990000` left the batch reading
`8.400000`.

It must **not** walk the price history to re-price an old batch. The history
exists so a human can reconstruct what was agreed and when — not as a lookup
table for pricing goods after the fact.

---

## 6. Diagnostics

| Check | Reports |
|---|---|
| `offer_missing_initial_price_history` | an offer with no opening row |
| `offer_price_history_out_of_sync` | the newest journal entry disagrees with the offer's current price |
| `offer_orphan_price_history` | history rows whose offer is gone |
| `offer_active_invalid_price` | an active offer priced at or below zero, or in the wrong currency |

The second is the one that catches a price changed by something other than
`save()` — the failure this whole table exists to make visible.

---

## 7. Related

- [P4_COOPERATIVE_PRODUCT_OFFERS.md](P4_COOPERATIVE_PRODUCT_OFFERS.md)
- [DECISIONS.md](DECISIONS.md) — ADR-046, ADR-051

## What P12 does with a price

Nothing that changes it, and nothing that reads it.

Settlement prices a line from `ts_stock_batch.purchase_price_snapshot` — the
price agreed when those specific units were received — and never from the
current offer price or the product price (ADR-156).

Changing an offer price changes what the NEXT receipt will snapshot. It changes
nothing already settled, and nothing not yet settled either: the price travels
with the goods, not with the offer.

Tests assert that no settlement file joins `ts_cooperative_product_offer` or
`product`, and a mutation that swaps the batch snapshot for the current offer
price is caught. See [P12_SETTLEMENT_LINES.md](P12_SETTLEMENT_LINES.md).
