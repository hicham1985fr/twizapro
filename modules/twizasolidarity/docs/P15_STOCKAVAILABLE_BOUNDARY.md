# P15 — the `stock_available` boundary, as it now stands

This document supersedes the "TWIZA writes nothing to `stock_available`" clause
of `P9_STOCKAVAILABLE_BOUNDARY.md` and `P10_STOCKAVAILABLE_BOUNDARY.md`. Those
documents are not edited; they record what was true when they were written, and
this one records what changed and under what conditions.

---

## The rule, stated exactly

> TWIZA writes `stock_available` only in `advisory` mode, only through a
> publication a named employee approved, only via
> `StockAvailable::setQuantity()`, and never by SQL.

Four clauses. Removing any one of them is a breach.

## What is still absolutely true

- **There is no `INSERT`, `UPDATE`, `DELETE` or `REPLACE` against
  `stock_available` anywhere in this module.** Not in the writer, not in a
  repository, not in a migration, not in a test fixture. This was true before
  P15 and it is still true after it. Both the test suite (topic 511) and the
  runtime diagnostics (`coexistence_module_writes_stock_available`) assert it,
  and they read the shipped source.
- **In `observe`, nothing is written.** `permitWrite('observe')` returns
  `allowed => false` with reason `twiza_does_not_write_stock_available`.
- **TWIZA never creates a `stock_available` row.** PrestaShop makes these when a
  product is made. A product with no row is not a product the shop publishes.
- **A row driven by Advanced Stock Management is left entirely alone.**
- **TWIZA never writes on its own initiative.** No hook, no cron, no listener.

## What changed

| Before P15 | After P15 |
| --- | --- |
| No file calls the `StockAvailable` API. | Exactly one file does: `Infrastructure/PrestaShop/StockAvailableWriter`. |
| `permitWrite()` returns `false` for every mode. | It returns `true` for `advisory`, and `false` for the other three. |
| One implemented mode: `observe`. | Two: `observe` (default) and `advisory`. |

The scan that used to say "nobody calls the API" now says "exactly one file
does, and it is the writer" — a **stronger** claim than the old one, because the
old one never had to say where.

## The door

```
StockPublicationService::apply()
        │  mode is advisory?            → StockAvailableCoexistencePolicy::permitWrite()
        │  publication is approved?     → StockPublicationStatus::isApplicable()
        │  line says apply?             → StockPublicationPolicy::decide()   (at plan time)
        │  shop still where we left it? → StockPublicationPolicy::stillApplicable()
        ▼
StockAvailableWriter::publish()
        │  product id valid?  quantity non-negative?
        │  not ASM-driven?    row exists?
        │  already at target? → return a no-op, write nothing
        ▼
StockAvailable::setQuantity()      ← PrestaShop performs the write
        ▼
        read the quantity back and confirm it landed
```

Five gates before the call, and a read-back after it.

## Why through PrestaShop's API

A raw `UPDATE` would have been three lines shorter and would have left the row's
cache stale, the `actionUpdateQuantity` hook unfired, no stock movement
recorded, and shop-group stock sharing ignored. Every module listening for that
hook — including the ones that email customers about restocks — would have
believed nothing happened (ADR-191).

It also means the module's oldest invariant survives: TWIZA still writes no SQL
against PrestaShop's stock table. It asks PrestaShop to change it.

## Why the read-back is not optional

`StockAvailable::setQuantity()` returns nothing an application can trust. It
returns early and silently when the product is driven by Advanced Stock
Management, and `false` only for a malformed product id. "No error" and "the
quantity is now what I asked for" are different claims. `publish()` only ever
reports the second, and has a distinct code — `quantity_did_not_change` — for
the case where PrestaShop reported no error and the figure did not move.

## What would count as a regression

- any SQL write against `stock_available` appearing anywhere;
- a second file calling the `StockAvailable` API;
- `permitWrite()` returning `true` for a mode other than `advisory`;
- a migration setting the mode to `advisory`;
- a hook registered on `actionUpdateQuantity`;
- `apply()` accepting a status other than `approved`;
- a line written without its `previous_quantity` recorded first.

Each of these fails a test, a diagnostic, or both.
