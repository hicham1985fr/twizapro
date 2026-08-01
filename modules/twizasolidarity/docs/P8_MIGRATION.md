# P8 — Migration 6 → 7

Module `twizasolidarity` 0.7.1 → 0.8.0 · schema 6 → 7 · 2026-08-01

---

## 1. What it does

Creates four empty tables:

```
ts_cart_context
ts_cart_item_plan
ts_order_context
ts_order_context_failure
```

Installs the tabs (idempotent), registers `actionValidateOrder`, and records
schema version 7 **last**.

## 2. What it does not do

**It moves no stock.** No movement, no batch, no `stock_available` row.

**It back-fills nothing.** There is nothing to back-fill: every order that
already exists was placed before this contract did, and inventing contexts for
596 historical orders would be fabricating records of quotes that never
happened.

**It touches no P1–P7 table or row.** Additive only — a test scans the script
for `DROP TABLE`, `TRUNCATE`, `DELETE FROM`, `ALTER TABLE` and `DROP COLUMN`
and fails on any of them.

## 3. How it was run

```bash
php modules/twizasolidarity/cli/upgrade.php
```

Never by calling `upgrade_module_0_8_0()` directly. That would run the migration
and update the module's own bookkeeping but **not** `PREFIX_module.version`,
which only `Module::upgradeModuleVersion()` writes — the exact state that left
the row at 0.4.0 for two phases in P5.75 (ADR-070).

## 4. Idempotency

Every statement is `CREATE TABLE IF NOT EXISTS`, and a test asserts that the
count of `CREATE TABLE IF NOT EXISTS` equals the count of `CREATE TABLE` across
the whole file — so a new table added without the guard fails the suite.

An interrupted migration **will** be re-run, and re-running must be harmless.

## 5. Created versus adopted

Before creating anything, the script records which of the four tables already
existed and journals them as **adopted**.

The rollback then drops **only** what this run created. Dropping a table that
was already there would destroy data on the strength of a guess about how it got
there.

## 6. The version is recorded last

Only after every table has been verified to exist — by querying for it, not by
trusting that the statement returned no error. "No error was returned" and "the
table is there" are different claims, and only the second is the one that
matters.

A version recorded early is a version that lies about a half-finished migration,
and the next upgrade would skip the work believing it was done.

## 7. What happened on the first run

The lifecycle reported `success=false` while every effect had in fact been
applied: four tables created, module row at 0.8.0, schema 7 recorded, hook
registered.

The cause was in the log, and it was mine:

> `Hook with the name actionValidateOrder has been registered by
> TwizaSolidarity, but the corresponding method hookActionValidateOrder [is
> missing]`

The migration registered the hook before the handler had been written.
PrestaShop warns about a registered hook with no method, and the lifecycle
surfaced that as a failed upgrade.

The fix was to write `hookActionValidateOrder`, not to change the migration. The
sequencing lesson is worth keeping: **register a hook in the same change that
implements it**, or the module spends a window advertising a listener it does
not have.

## 8. Fresh-install parity

The four tables are in `sql/install.sql` as well as in the schema-7 map, so a
fresh install produces exactly the same structure as an upgraded one. A test
asserts both lists.

## 9. Metadata after the run

| | |
|---|---|
| `MODULE_VERSION` (code) | `0.8.0` |
| `PREFIX_module.version` | `0.8.0` |
| `TS_MODULE_VERSION` | `0.8.0` |
| `SCHEMA_VERSION` (code) | `7` |
| `TS_SCHEMA_VERSION` | `7` |
| `ts_schema_version` registry | `7` |
