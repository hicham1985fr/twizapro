# P13 — Migration to schema 13

## What it creates

Seven tables: `ts_cancellation_case`, `ts_return_authorization`,
`ts_customer_return`, `ts_customer_return_item`, `ts_return_inspection`,
`ts_return_inspection_finding`, `ts_settlement_reversal`.

## What it reverses

Nothing. There are no orders in the TWIZA workflow to reverse — but even if
there were, deciding that an order should be undone is something a person does
with their name on it, not something a migration does while nobody is looking
(ADR-172).

## One source of DDL

`upgrade/upgrade-1.3.0.php` contains **no `CREATE TABLE` of its own**. It reads
the table list from `SchemaInstaller::TABLES_BY_SCHEMA_VERSION[13]` and hands
the work to `SchemaInstaller`, which runs the same `sql/install.sql` a fresh
install runs. Two copies of DDL drift; one copy cannot.

## Steps, in order

1. **Schema.** Create the seven tables. Every `CREATE TABLE` is
   `IF NOT EXISTS`, and the END STATE is verified rather than the absence of an
   error — "no error was returned" and "the table is there" are different
   claims.
2. **Tabs.** Install the Back Office tabs, idempotently.
3. **Hooks.** Re-assert the three accepted in P8.5 so an upgraded shop ends
   where a fresh install ends. **P13 adds no hook — least of all one on an
   order status** (ADR-183).
4. **Record the version**, last.

## A code change, not a data change

The migration also activates three ledger movement types that shipped as
reserved names in P5 — `customer_return_in`, `return_quarantine_in`,
`return_damaged_in`. No movement of any type is written by the migration.

## Rollback

The migration tracks which tables it CREATED versus which already existed, and
on failure drops only the ones it made. A table it merely adopted is left
alone: an upgrade that deletes a table it did not create is worse than one that
fails.

## Idempotency

- every `CREATE TABLE` is `IF NOT EXISTS`;
- the schema version is recorded only when it is not already recorded;
- a hook is registered only when it is not already registered;
- **no `INSERT`** anywhere, so a second run cannot double a row;
- proven live by rewinding `ps_module.version` to 1.2.0 and re-running
  `cli/upgrade.php` — the tables stayed empty and schema 13 was recorded once.

`ModuleVersionReconciler::EXPECTED_SCHEMA_VERSIONS` gained `13`, so a shop that
has migrated is coherent rather than reporting a version unknown to the code.
