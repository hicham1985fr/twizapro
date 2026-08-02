# P10 — The `stock_available` boundary

> **⚠️ SUPERSEDED IN PART — read `P15_STOCKAVAILABLE_BOUNDARY.md` first.**
>
> This document is kept as written, because it records what was true when it
> was written and the reasoning still holds. But its central claim — that
> TWIZA writes **nothing** to `stock_available` — was superseded by the
> governance decision ADR-190 (P15): the write is permitted under `advisory`,
> through a publication a named employee approved, via PrestaShop own API.
>
> Still true, and enforced: no SQL write anywhere; exactly one file calls the
> API (ADR-191); nothing writes unattended (ADR-201); more than one shop is
> refused (ADR-200).

## 1. Still deferred

P9 deferred `stock_available` synchronisation and said the condition ADR-097
named — reservations existing — was met but the answer was still no (ADR-126).

**P10 does not change that answer**, even though the ledger now decreases for
real. It is deferred again, for a reason that is now stronger rather than
weaker (ADR-140).

## 2. Why

TWIZA's ledger and PrestaShop's `stock_available` count different things.

The ledger counts units in a batch at a location, with an expiry, belonging to
a cooperative. `stock_available` counts a number per product per shop, which
the merchant edits by hand, which quickorder reads, and which 596 existing
orders were placed against.

Writing to it would mean:

- TWIZA overwriting a number the merchant maintains;
- two systems both believing they own one column;
- a customer-visible quantity that jumps whenever a TWIZA batch changes;
- and no way to tell, afterwards, which system wrote what.

The right time to synchronise is when TWIZA is the **sole** authority for a
product — which is a migration decision, not a side effect of a fulfillment
phase.

## 3. What is enforced

- No P10 file contains a write to `stock_available`. Four source scans check
  it, in the diagnostics and in the test suite.
- No P10 file calls a `StockAvailable` writer.
- No P10 file rewrites a product quantity.
- The verification runs compare the `stock_available` md5 before and after and
  assert it byte-identical.

Fingerprint, unchanged across every P10 run:

```
77 rows · 19 581 units · 628dec40e47a9d0e4229cf3fa32ee90c
```

## 4. What P10 *does* change

The TWIZA ledger balance falls when goods leave, and P7A's physical and
sellable figures fall with it. That is internal to TWIZA. Nothing
customer-facing outside the accepted P8.5 contract publishes it.

## P11 — deferred a third time

P9 deferred it, P10 deferred it again when the ledger began to fall for real,
and P11 changes nothing about it (ADR-150).

Replenishment gives the strongest reason yet to *want* synchronisation — a
planner that knew PrestaShop's number could reconcile the two. It is also the
strongest reason not to: three systems would then have an opinion about one
column.

Enforced in P11 by four source scans in the diagnostics, matching scans in the
test suite, and a `stock_available` md5 compared before and after every
verification run.

Fingerprint unchanged across every P11 run:
`77 rows · 19 581 units · 628dec40e47a9d0e4229cf3fa32ee90c`.
