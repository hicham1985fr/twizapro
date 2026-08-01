# P12 — Integrity rules

Fifty read-only checks in `SettlementIntegrityRepository`, run with the rest of
the diagnostics. **507 checks / 0 problems** on a clean store.

They never write. There is no `->execute(`, no `->insert(`, no `->update(`, no
`->delete(` and no transaction in the file — only `executeS()` and
`getValue()`.

## What they cover

**Structure.** All five tables present; the three unique keys present;
`payload_hash` nullable; every money column `DECIMAL(20,6)`.

**Lines against their evidence.** Movement exists; movement is a `sale_out`;
quantity matches the movement; batch matches the movement; cooperative matches
the batch; price matches the batch snapshot; currency matches; amount equals
quantity × price; no movement settled twice.

**Statements against their parts.** Gross equals the lines; adjustments equal
the adjustment rows; net equals gross plus adjustments; payment total equals
the payment rows; payment status matches what is recorded; one statement per
(period, cooperative, currency).

**Approval.** Every approved statement has a non-null hash; the hash still
matches; no adjustment is dated after its statement's approval.

**Periods.** No two live periods overlap; no statement outside a period; no
line whose `occurred_at` falls outside its period's window.

**Boundaries.** No settlement row references a cooperative, batch, movement or
fulfillment that has gone.

## The four source scans

These are the ones that matter most, because the defect they look for is a
**line of code**, not a bad row. A bad row can be found tomorrow; a line of
code that writes bad rows keeps writing them.

| Check | Looks for |
|---|---|
| `settlement_created_stock` | any INSERT/UPDATE against `ts_stock_batch`, `ts_stock_movement` or `stock_available`, any `UPDATE product SET`, any use of `StockLedgerService` |
| `settlement_bank_execution_or_credentials` | `iban`, `swift`, `bic`, `bank_account`, `account_number`, `routing_number`, `curl_`, `fsockopen`, `file_get_contents('http` |
| `settlement_float_arithmetic` | `(float)`, `floatval(`, `round($…amount/price/total)` |
| `settlement_customer_pii` | customer name, email, phone, address fields |

All four **strip comments first**, via `token_get_all`. A rule described in a
docblock used to satisfy the scan that was looking for it — the comment
contained the very word being searched for, so the file appeared to be doing
the thing the comment said it never did.

All four are **word-anchored**: `\b(INSERT\s+INTO|UPDATE|DELETE\s+FROM)\b`.
An unanchored `UPDATE` matches inside `updated_at`, which is how the
`stock_available_written_by_twiza` guard passed vacuously from P5 to P11.

## Usage guards

`movementUsage`, `batchUsage`, `fulfillmentUsage` and `cooperativeUsage` report
whether a settlement record depends on a row, so nothing upstream can be
deleted out from under a financial record.
