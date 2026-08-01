# P12.5 — Schema parity audit

**Question:** does a shop that was UPGRADED to schema 12 have the same financial
tables as a shop INSTALLED fresh at schema 12?

If it does not, two shops running the same code disagree about what a
settlement is, and the disagreement surfaces the first time somebody is paid.

**Answer:** yes, exactly. Zero differences, across all five tables, on every
attribute compared.

---

## How it was audited

Not by reading. The fresh-install SQL in `sql/install.sql` was replayed into
throwaway tables named `zz_parity_*`, then compared against the live tables
column by column with `SHOW COLUMNS`, `SHOW INDEX` and `SHOW TABLE STATUS`.
The throwaway tables were dropped afterwards.

Comparing the documents would have proved that two files agree. Comparing the
databases proves that two databases agree, which is the thing that matters.

Attributes compared per column: **name, ordinal position, type (including
display width and precision), signed/unsigned, NULL rule, default value,
collation, extra**. Per table: **every index, its uniqueness, its column list
and column order, the storage engine, and the charset**.

```
  ts_settlement_period           cols=12 idx=4  col-diff=0 idx-diff=0 engine=same charset=same
  ts_settlement_statement        cols=23 idx=6  col-diff=0 idx-diff=0 engine=same charset=same
  ts_settlement_line             cols=20 idx=6  col-diff=0 idx-diff=0 engine=same charset=same
  ts_settlement_adjustment       cols=11 idx=3  col-diff=0 idx-diff=0 engine=same charset=same
  ts_settlement_payment          cols=11 idx=3  col-diff=0 idx-diff=0 engine=same charset=same

  parity differences: 0   money-column problems: 0
  FRESH INSTALL AND LIVE SCHEMA ARE IDENTICAL
```

**No schema correction was required, so no schema version was manufactured.**
The schema is still 12. Inventing 13 to record "we looked and it was fine"
would put a migration in every shop's history that changes nothing, and the
next person reading the list would spend an afternoon working out what it did.

### Why there is only one place DDL is written

The 1.2.0 migration contains no `CREATE TABLE` of its own. It declares the
target schema and hands the work to `SchemaInstaller`, which reads the same
`sql/install.sql` a fresh install reads. Parity is therefore not something the
audit has to keep re-establishing — it is structural. Two copies of DDL drift;
one copy cannot.

---

## The five tables

All five: **InnoDB**, **utf8mb4_uca1400_ai_ci**, on both fresh and live.

### `ts_settlement_period`

| Column | Type | Null | Default |
|---|---|---|---|
| `id_ts_settlement_period` | int(10) unsigned | NOT NULL | — |
| `code` | varchar(32) | NOT NULL | — |
| `period_start` | datetime | NOT NULL | — |
| `period_end` | datetime | NOT NULL | — |
| `period_status` | varchar(24) | NOT NULL | `draft` |
| `policy_version` | varchar(32) | NOT NULL | — |
| `opened_by_employee` | int(10) unsigned | NOT NULL | — |
| `opened_at` | datetime | NOT NULL | — |
| `closed_by_employee` | int(10) unsigned | NULL | NULL |
| `closed_at` | datetime | NULL | NULL |
| `created_at` | datetime | NOT NULL | — |
| `updated_at` | datetime | NOT NULL | — |

| Index | Kind | Columns |
|---|---|---|
| `PRIMARY` | PRIMARY | `id_ts_settlement_period` |
| `uq_ts_settlement_period_code` | UNIQUE | `code` |
| `idx_ts_settlement_period_status` | KEY | `period_status` |
| `idx_ts_settlement_period_window` | KEY | `period_start`, `period_end` |

`opened_at` is NOT NULL, which is why a DRAFT period records the instant its
window was *proposed* and `openDraft()` overwrites it with the instant it was
actually opened. The screen shows nothing in that column while the period is a
draft. A nullable column would have read better — it was not worth a schema
version to get it.

### `ts_settlement_statement`

| Column | Type | Null | Default |
|---|---|---|---|
| `id_ts_settlement_statement` | int(10) unsigned | NOT NULL | — |
| `code` | varchar(32) | NOT NULL | — |
| `id_ts_settlement_period` | int(10) unsigned | NOT NULL | — |
| `id_ts_cooperative_snapshot` | int(10) unsigned | NOT NULL | — |
| `statement_status` | varchar(24) | NOT NULL | `draft` |
| `currency_iso` | char(3) | NOT NULL | `MAD` |
| `policy_version` | varchar(32) | NOT NULL | — |
| `gross_amount` | **decimal(20,6)** | NOT NULL | `0.000000` |
| `adjustment_amount` | **decimal(20,6)** | NOT NULL | `0.000000` |
| `net_amount` | **decimal(20,6)** | NOT NULL | `0.000000` |
| `eligible_quantity` | int(10) unsigned | NOT NULL | `0` |
| `line_count` | int(10) unsigned | NOT NULL | `0` |
| `calculated_at` | datetime | NOT NULL | — |
| `reviewed_by_employee` | int(10) unsigned | NULL | NULL |
| `reviewed_at` | datetime | NULL | NULL |
| `approved_by_employee` | int(10) unsigned | NULL | NULL |
| `approved_at` | datetime | NULL | NULL |
| `payment_status` | varchar(32) | NOT NULL | `unpaid` |
| `paid_at` | datetime | NULL | NULL |
| `payment_reference` | varchar(128) | NULL | NULL |
| **`payload_hash`** | **char(64)** | **NULL** | **NULL** |
| `created_at` | datetime | NOT NULL | — |
| `updated_at` | datetime | NOT NULL | — |

| Index | Kind | Columns |
|---|---|---|
| `PRIMARY` | PRIMARY | `id_ts_settlement_statement` |
| `uq_ts_settlement_statement_code` | UNIQUE | `code` |
| `uq_ts_settlement_statement_scope` | UNIQUE | `id_ts_settlement_period`, `id_ts_cooperative_snapshot`, `currency_iso` |
| `idx_ts_settlement_statement_cooperative` | KEY | `id_ts_cooperative_snapshot` |
| `idx_ts_settlement_statement_status` | KEY | `statement_status` |
| `idx_ts_settlement_statement_payment` | KEY | `payment_status` |

`uq_ts_settlement_statement_scope` is what makes "one cooperative, one period,
one currency, one statement" a fact rather than an intention. Without it, two
statements could each hold part of what one cooperative is owed, and whichever
was paid first would look complete.

### `ts_settlement_line`

| Column | Type | Null | Default |
|---|---|---|---|
| `id_ts_settlement_line` | int(10) unsigned | NOT NULL | — |
| `id_ts_settlement_statement` | int(10) unsigned | NOT NULL | — |
| `id_ts_stock_movement` | int(10) unsigned | NOT NULL | — |
| `id_ts_stock_batch` | int(10) unsigned | NOT NULL | — |
| `id_ts_fulfillment_allocation` | int(10) unsigned | NULL | NULL |
| `id_ts_order_fulfillment` | int(10) unsigned | NULL | NULL |
| `id_order` | int(10) unsigned | NULL | NULL |
| `id_order_detail` | int(10) unsigned | NULL | NULL |
| `id_ts_cooperative_snapshot` | int(10) unsigned | NOT NULL | — |
| `id_product_snapshot` | int(10) unsigned | NOT NULL | — |
| `id_product_attribute_snapshot` | int(10) unsigned | NOT NULL | `0` |
| `quantity` | int(10) unsigned | NOT NULL | — |
| `unit_purchase_price` | **decimal(20,6)** | NOT NULL | — |
| `currency_iso` | char(3) | NOT NULL | `MAD` |
| `line_amount` | **decimal(20,6)** | NOT NULL | — |
| `supply_mode_snapshot` | varchar(16) | NOT NULL | — |
| `eligibility_reason` | varchar(48) | NOT NULL | — |
| `policy_version` | varchar(32) | NOT NULL | — |
| `occurred_at` | datetime | NOT NULL | — |
| `created_at` | datetime | NOT NULL | — |

| Index | Kind | Columns |
|---|---|---|
| `PRIMARY` | PRIMARY | `id_ts_settlement_line` |
| **`uq_ts_settlement_line_movement`** | **UNIQUE** | **`id_ts_stock_movement`** |
| `idx_ts_settlement_line_statement` | KEY | `id_ts_settlement_statement` |
| `idx_ts_settlement_line_batch` | KEY | `id_ts_stock_batch` |
| `idx_ts_settlement_line_cooperative` | KEY | `id_ts_cooperative_snapshot` |
| `idx_ts_settlement_line_occurred` | KEY | `occurred_at` |

`uq_ts_settlement_line_movement` is the single most important index in the
module. It is on `id_ts_stock_movement` **alone** — not on
(statement, movement) — because a movement must be settled once in the whole
system, not once per statement. If it were composite, the same sale could be
paid on two statements and both would look correct.

### `ts_settlement_adjustment`

| Column | Type | Null | Default |
|---|---|---|---|
| `id_ts_settlement_adjustment` | int(10) unsigned | NOT NULL | — |
| `id_ts_settlement_statement` | int(10) unsigned | NOT NULL | — |
| `adjustment_type` | varchar(32) | NOT NULL | — |
| `amount` | **decimal(20,6)** | NOT NULL | — |
| `currency_iso` | char(3) | NOT NULL | `MAD` |
| `reason_code` | varchar(48) | NOT NULL | — |
| `reason_note` | varchar(255) | NULL | NULL |
| `reference_type` | varchar(24) | NULL | NULL |
| `reference_id` | int(10) unsigned | NULL | NULL |
| `created_by_employee` | int(10) unsigned | NOT NULL | — |
| `created_at` | datetime | NOT NULL | — |

| Index | Kind | Columns |
|---|---|---|
| `PRIMARY` | PRIMARY | `id_ts_settlement_adjustment` |
| `idx_ts_settlement_adjustment_statement` | KEY | `id_ts_settlement_statement` |
| `idx_ts_settlement_adjustment_type` | KEY | `adjustment_type` |

There is no `updated_at` and no `updated_by`, because there is no update. An
adjustment is appended; a wrong one is answered by another adjustment.

### `ts_settlement_payment`

| Column | Type | Null | Default |
|---|---|---|---|
| `id_ts_settlement_payment` | int(10) unsigned | NOT NULL | — |
| `id_ts_settlement_statement` | int(10) unsigned | NOT NULL | — |
| `amount` | **decimal(20,6)** | NOT NULL | — |
| `currency_iso` | char(3) | NOT NULL | `MAD` |
| `payment_method` | varchar(32) | NOT NULL | — |
| `payment_reference` | varchar(128) | NULL | NULL |
| `paid_at` | datetime | NOT NULL | — |
| `recorded_by_employee` | int(10) unsigned | NOT NULL | — |
| `notes_internal` | text | NULL | NULL |
| `operation_key` | varchar(64) | NOT NULL | — |
| `created_at` | datetime | NOT NULL | — |

| Index | Kind | Columns |
|---|---|---|
| `PRIMARY` | PRIMARY | `id_ts_settlement_payment` |
| `uq_ts_settlement_payment_operation` | UNIQUE | `operation_key` |
| `idx_ts_settlement_payment_statement` | KEY | `id_ts_settlement_statement` |

Note what is **not** here: no account number, no IBAN, no BIC, no sort code, no
card field, no token, no credential of any kind. `payment_reference` holds a
reference somebody typed off a bank statement. `notes_internal` is a note.
There is nothing in this table that could be used to move money.

---

## `payload_hash`, specifically

The brief asks this to be proved rather than asserted.

### NULL before approval

Live: `Type=char(64) Null=YES Default=NULL`. Fresh install: identical.

`SettlementCalculationService` writes a literal PHP `null` when it creates a
statement. Not `''`, and not `'0'`.

This matters more than it looks. PrestaShop's `Db::insert()` takes a
`$null_values` flag; with it **true**, an empty string is converted to SQL
NULL, and with it **false** an empty string stays an empty string. P12 hit this
in the worst possible way: the column was originally `NOT NULL`, the insert
passed `''`, and every single calculation failed on a constraint violation.

The fix was not to pass a fake hash. It was to admit that **an unapproved
statement genuinely has no fingerprint**, and let the column say so.

### Required after approval — through the domain, not the column

The column is nullable, so the database will not stop an approved statement
from having a NULL hash. That guarantee lives in
`SettlementApprovalService::approve()`, which computes the hash inside the same
transaction that moves the status to `approved`. There is no path that sets one
without the other.

The test suite asserts that the ONLY settlement file writing a non-null
`payload_hash` is `SettlementApprovalService.php`, by scanning the sources —
so a future service that started setting one would fail the suite rather than
quietly acquire the power to freeze a figure.

### Never an empty string, never zero

`sql/install.sql` declares `CHAR(64) NULL DEFAULT NULL`. There is no
`DEFAULT ''` and no `NOT NULL DEFAULT ''`. The suite asserts the absence of
both, in the settlement statement's own DDL rather than in the first
`payload_hash` column it finds — five tables in this schema carry a column by
that name, and four of them are correctly `NOT NULL`.

An empty string here would be the worst of the three options: it looks like a
value, it compares unequal to every real hash, and it would let an approved
statement pass a `!== null` check while carrying no fingerprint at all.

---

## Money columns

Every one of the seven, on both fresh and live:

| Table | Column | Type |
|---|---|---|
| `ts_settlement_statement` | `gross_amount` | decimal(20,6) |
| `ts_settlement_statement` | `adjustment_amount` | decimal(20,6) |
| `ts_settlement_statement` | `net_amount` | decimal(20,6) |
| `ts_settlement_line` | `unit_purchase_price` | decimal(20,6) |
| `ts_settlement_line` | `line_amount` | decimal(20,6) |
| `ts_settlement_adjustment` | `amount` | decimal(20,6) |
| `ts_settlement_payment` | `amount` | decimal(20,6) |

No `FLOAT`, no `DOUBLE`, no `DECIMAL` at a different scale. Six decimal places
because a dirham has two and a unit price does not: a cooperative selling at
0.166667 per unit is not selling at 0.17, and 3 000 units of the difference is
real money.

---

## What this audit does not cover

- Row data. The tables were empty at audit time, and remain so.
- Foreign key constraints. There are none, in this or any TWIZA table, by the
  same decision the rest of the module follows: PrestaShop's own schema does
  not use them, and adding them on one side of a join produces a database that
  behaves differently from the one every other module expects.
- The four earlier `payload_hash` columns in other tables, which belong to
  P8.5, P9, P10 and P11 and are correctly `NOT NULL` for their own reasons.

See also [P12_MIGRATION.md](P12_MIGRATION.md),
[P12_FINANCIAL_ARITHMETIC.md](P12_FINANCIAL_ARITHMETIC.md),
[P12_SETTLEMENT_STATEMENTS.md](P12_SETTLEMENT_STATEMENTS.md).
