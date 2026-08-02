# P12 — Settlement lines

One line is one `sale_out` movement, priced.

## One movement, one line, system-wide

`uq_ts_settlement_line_movement` is UNIQUE on `id_ts_stock_movement`
**alone** — not on (statement, movement).

A composite key would let the same sale be paid on two statements and both
would look internally correct. The constraint has to be system-wide because the
mistake it prevents is system-wide (ADR-157).

This is why a replayed calculation adds nothing, and why two concurrent
calculations lose the race at the database rather than in application code.

## Where each figure comes from

| Field | Source |
|---|---|
| `quantity` | `ABS(movement.quantity_delta)` |
| `unit_purchase_price` | **`batch.purchase_price_snapshot`** |
| `currency_iso` | `batch.currency_iso_snapshot` |
| `line_amount` | `quantity × unit_purchase_price`, bcmath, scale 6 |
| `supply_mode_snapshot` | `batch.supply_mode_snapshot` |
| `id_ts_cooperative_snapshot` | `batch.id_ts_cooperative_snapshot` |
| `eligibility_reason` | `SettlementPolicy::classify()` |
| `occurred_at` | `movement.occurred_at` |

Everything financial comes from the **batch**, which recorded what was agreed
when those specific units were received. A cooperative that renegotiated last
week did not renegotiate the jars that sold last month (ADR-156).

Settlement joins neither `ts_cooperative_product_offer` nor `product`. Changing
either changes nothing already settled — and nothing not yet settled either,
because the price travels with the goods.

## Traceability

`id_ts_fulfillment_allocation`, `id_ts_order_fulfillment`, `id_order` and
`id_order_detail` are recorded where they are known, so a line can be traced
back to the order it came from. They are nullable: a sale can leave the ledger
without an order behind it, and a line that could not be written without one
would make the ledger the weaker record.

## What cannot be done to a line

There is no `updateLine` and no `deleteLine` on the repository. There is no
form field, in any Back Office state, that edits a quantity or a price
(ADR-164). A wrong line is answered by an **adjustment**, which is signed,
attributed and additive.

## A settled line when goods come back (P13)

It is not modified. A `SettlementReversal` credits it, and the credit is priced
from **this line's** `unit_purchase_price` (ADR-179).

The line is locked while a credit is decided — for READING. Nothing on the
reverse path updates a settlement line, and a test asserts the absence of any
UPDATE or DELETE against the table.

`settlementLineUsage()` now reports the credits against a line, so it cannot be
removed out from under one: a credit whose original is gone is a figure nobody
can check.
