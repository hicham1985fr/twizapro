# P14 — Parity measurement

## Comparing

`StockParityService::compare()` reads both sides and classifies every row
either knows about. It is **read-only in every branch** — it writes nothing to
`stock_available`, and nothing to the snapshot table either.

The key set is the union of both sides. A product TWIZA holds and the shop has
no row for is as much a finding as the reverse.

Every result carries `stock_available_written => false`,
`stock_available_rows_changed => 0` and `ledger_changed => false`, so a caller
can assert the absence rather than trust a comment.

## Recording

`measure()` compares and then **records** what both systems said: both figures,
the classification, the magnitude, the risk, the mode and the policy version,
frozen as they were on the day.

Both figures are kept even when they agree. A snapshot that only stored
disagreements could not show a gap closing, and a gap that is the same size
next month is a different problem from one that doubles (ADR-188).

The derived values are stored rather than recomputed on read, so a historical
row keeps the meaning it had when it was taken rather than the meaning today's
code would give it.

`divergentOnly` records just the gap and skips the rest — useful on a large
catalogue where a full run would be mostly `not_tracked_by_twiza`.

## Idempotency

The operation key is derived from the **run, the product, the combination and
the shop** — never from the clock:

```
ts_par_<sha256(run|product|attribute|shop)[0:40]>
```

`uq_ts_stock_parity_operation` enforces it. A row cannot be measured twice
inside one run, and a diagnostic counts duplicates in case the index is ever
lost.

Two `measure()` calls are two RUNS, not one replayed run — measuring again is a
new observation, not a repeat of the old one.

## What is written, and where

One INSERT, into `ts_stock_parity_snapshot`. The repository contains exactly
one `->insert(`, no `->update(` at all, and one `->delete(` which is the fixture
cascade and is named `deleteRunForFixture`.

There is no operator-facing delete for a snapshot: it is a record of what was
measured, and removing it would remove the evidence that a gap once existed.

## Live measurement

Verified against the live store: 77 `stock_available` rows compared, all
classified `not_tracked_by_twiza` on a clean shop. With a TWIZA batch opened at
12 against a shop figure of 199, the row classified
`prestashop_publishes_more`, magnitude 187, risk `oversell` — and the
`stock_available` fingerprint `628dec40…` was byte-identical before and after,
including every column of the table and not only `quantity`.
