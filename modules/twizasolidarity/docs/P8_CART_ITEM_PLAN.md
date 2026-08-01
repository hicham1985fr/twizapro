# P8 — Cart item plan

Module `twizasolidarity` 0.8.0 · schema 7 · 2026-08-01

---

## 1. A frozen answer

One row per product line, recording what availability said **at one instant**.

Every `quoted_*` column is a snapshot. Re-reading them later tells you what the
customer was shown — which is exactly what a dispute needs, and exactly what a
fulfilment decision must **not** use.

## 2. What it deliberately does not hold

| Absent | Why |
|---|---|
| `id_ts_stock_batch` | Choosing which units serve this line is allocation, and allocation is P9. Recording a guess here would be a decision made by the wrong phase (ADR-102). |
| Cooperative allocation | Same reason. The batch snapshot already records where stock came from; nothing needs to be decided at quote time. |
| Location allocation | Same reason. |
| `quantity_reserved` | Nothing is held. See [P8_CART_CONTEXT.md](P8_CART_CONTEXT.md). |
| Any mutable fulfilment result | A plan is a record of a moment, not a workspace. |

## 3. `quoted_is_delivery_promise` is always 0

A preparation range is not a delivery promise (ADR-092b), and P8 makes no
promises at all.

The column exists to keep saying so, and the enforcement is stronger than a
default value: the canonical payload **hard-codes** the flag to `false` rather
than reading it from the row. If a future edit ever sets that column to 1, the
payload hash stops matching and attachment refuses — which is the loudest
available way to find out that something started making delivery promises.

Diagnostic 24 fails if any plan is ever marked as a promise.

## 4. The combination sentinel

`id_product_attribute = 0` means "the product itself", never NULL — the same
sentinel P4 and P7A use. MariaDB treats NULLs as distinct in a unique index, so
a NULL here would quietly disable constraints elsewhere. Diagnostic 28 fails if
one appears.

## 5. One plan per context, for now

Structurally the schema permits **many** plans per context: the foreign key is
a plain index, deliberately not a unique one. A context holding several lines is
perfectly sensible.

What cannot handle it today is `quickorder`, which posts exactly one product
(see [P8_QUICKORDER_CONTRACT.md](P8_QUICKORDER_CONTRACT.md)).

**This is a quickorder limitation, not a TWIZA domain rule.** It is enforced
where it belongs — at attachment, as a line-count comparison rather than an
assumption — and reported by diagnostic 2 if a context ever grows a second plan
while single-line mode is in force.

## 6. Snapshots, not truth

`quoted_sellable_candidate` means "there was this much a moment ago". It does
not mean the stock is still there, and it never meant it was yours.

The figure comes from the canonical availability policy (ADR-098), and the
policy version travels with it so that a figure produced under V1 can never be
compared with one produced under V2 by accident.

---

## What P9 reserves against

The reservation item copies the plan's product, combination and quantity, and
a diagnostic fails on any divergence.

**The quoted figures are never used to decide.** `quoted_sellable_candidate`
said what was sellable at one instant; the reservation recomputes under lock
and keeps the quote only to report what changed (ADR-127).
