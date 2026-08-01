# P9 — Migration 8 → 9

Module `twizasolidarity` 0.8.1 → 0.9.0 · schema 8 → 9 · 2026-08-01

---

## 1. What it does

Creates three empty tables — `ts_stock_reservation`,
`ts_stock_reservation_item`, `ts_batch_allocation` — re-asserts the three
accepted hooks, and records schema 9 **last**.

## 2. What it does not do

**No back-fill.** No order that already exists was placed against a
reservation, and inventing one would fabricate a claim nobody made.

**No stock movement**, no `stock_available` row, no new hook. Additive only —
a test scans the script for `DROP TABLE`, `TRUNCATE`, `DELETE FROM` and
`ALTER TABLE`.

## 3. How it was run

```bash
php modules/twizasolidarity/cli/upgrade.php
```

Never by calling `upgrade_module_0_9_0()` directly: that updates the module's
own bookkeeping but not `PREFIX_module.version`, which only
`Module::upgradeModuleVersion()` writes (ADR-070).

## 4. Created versus adopted

Pre-existing tables are journalled as **adopted** and the rollback drops only
what this run **created**. Dropping a table that was already there would
destroy data on the strength of a guess about how it got there.

## 5. The version is recorded last

Only after every table has been verified to exist — by querying for it, not by
trusting that the statement returned no error. A version recorded early lies
about a half-finished migration, and the next upgrade would skip the work.

## 6. Idempotency

Every statement is `CREATE TABLE IF NOT EXISTS`. Re-running the CLI reports
`nothing pending`, and an interrupted migration will be re-run.

## 7. Uninstall protection

All three tables are in `OWNED_TABLES` and `BUSINESS_TABLES`. A reservation
records a claim a customer was given and the units it was met from; an
uninstall must not silently destroy that (ADR-021).

## 8. Metadata after the run

| | |
|---|---|
| `MODULE_VERSION` | `0.9.0` |
| `PREFIX_module.version` | `0.9.0` |
| `TS_MODULE_VERSION` | `0.9.0` |
| `SCHEMA_VERSION` | `9` |
| `TS_SCHEMA_VERSION` | `9` |
| registry | `9` |
| `quickorder` | `1.4.2`, unchanged |
