# P10 — Migration, schema 9 → 10

## 1. Versions

```
twizasolidarity code   0.9.0 → 1.0.0
ps_module.version      0.9.0 → 1.0.0
TS_MODULE_VERSION      0.9.0 → 1.0.0
TS_SCHEMA_VERSION      9     → 10
quickorder             1.4.2 → 1.4.2   (unchanged)
```

**1.0.0 is not a platform release.** It is a technical version for the module
after one complete order-to-ledger cycle exists. It claims nothing about
readiness.

## 2. Run through `cli/upgrade.php` only

No upgrade function was invoked directly at any point.

## 3. Additive and idempotent

Three new tables, `CREATE TABLE IF NOT EXISTS`. Nothing dropped, altered,
truncated or deleted. No P1–P9 table or row touched.

Verified: a second `--dry-run` reports *no pending upgrades, all preconditions
pass*. The tab step was added after the first run, so the module row was
rewound through `Module::upgradeModuleVersion()` and the CLI re-run — the
schema-version registry still holds **exactly one** row for schema 10.

## 4. Created vs adopted

Pre-existing tables are recorded as **adopted** in the install journal;
only tables this run created are tracked for rollback. A rollback drops
exactly what it made and nothing else.

## 5. The version is recorded last

After the end state is verified table by table — `tableExists()` on every
declared table, not "no error was returned". Recording it first would leave a
shop claiming schema 10 with tables that were never created.

## 6. It back-fills nothing

There are 596 orders in this shop and **not one** was placed against a
reservation, so not one has allocations a fulfillment could be built from.

Inventing plans for them would mean guessing which batch served an order that
shipped months ago — and then posting `sale_out` against that guess. Legacy
orders stay outside TWIZA, permanently (ADR-136).

The migration writes no movement, no `stock_available` row, and registers no
new hook.

## 7. Fresh-install parity

One `sql/install.sql`, used by both the fresh installer and the migration.
Parity is structural rather than asserted at runtime.

`SchemaInstaller::TABLES_BY_SCHEMA_VERSION['10']` names the three tables in
dependency order, and all three appear in both `OWNED_TABLES` and
`BUSINESS_TABLES` — an uninstall must never drop them, because a fulfillment
is the record of which units served a real customer.
