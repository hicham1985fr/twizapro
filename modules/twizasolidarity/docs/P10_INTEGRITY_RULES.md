# P10 — Integrity rules

Fifty read-only checks in `FulfillmentIntegrityRepository`. **SELECT only** —
a diagnostic that repaired something would be a repair nobody asked for,
running on a screen somebody opened because they were already worried.

Empty before schema 10: an empty set is the right answer, not fifty errors
about missing tables.

## The one that matters most

**`duplicate_sale_for_allocation`** — stock that left the ledger twice for one
order. A shelf that is short, a cooperative that will be paid for goods it did
not sell, and a discrepancy nobody can explain three months later (ADR-128).

Every other check describes bookkeeping that is wrong. That one describes
stock that is gone.

## Structure (1–12)

fulfillment without order · without order context · without reservation ·
reservation not confirmed · **duplicate fulfillment per context** · payload
hash mismatch · fulfillment without item · item without fulfillment · item
without order detail · item without reservation item · allocation without
item · allocation without source

## Vocabulary (13–22)

invalid type · invalid status · invalid delivery mode · **type contradicts
delivery mode** · mode differs from the order context · invalid item status ·
`partially_completed` written · `partially_consumed` written · invalid failure
code · allocation with no reason

## Quantities (23–32)

product mismatch · combination mismatch · requested mismatch · planned below
requested · planned above what the reservation held · allocations do not sum
to planned · non-positive allocation · **snapshot diverged from the
reservation** · consumed above planned · completed with partial quantity

## Movements (33–41)

completed without movement · sale without fulfillment · **wrong sign** · no
allocation line · **duplicate sale for allocation** · quantity differs from
allocation · **batch or location differs from allocation** · invalid reason ·
invalid actor

## Reservations (42–46)

**consumed too early** · **confirmed despite full consumption (the double
subtraction)** · consumed with no fulfillment · confirmed but never planned ·
failed fulfillment with movements

## Boundaries (47–50)

Source scans, expected empty forever:

`p10_stock_available_write` · `p10_product_modification` ·
`p10_unapproved_hook` · `p10_out_of_scope_entity`

They are cheap, and they are the only thing that notices a boundary being
crossed by somebody who did not read the ADR.

## Totals

| | |
|---|---|
| P1–P9 checks | 337 |
| P10 checks | 50 |
| **Total** | **387 / 0 problems** |
