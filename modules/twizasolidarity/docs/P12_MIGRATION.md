# P12 — Migration to schema 12

## What it creates

Five tables: `ts_settlement_period`, `ts_settlement_statement`,
`ts_settlement_line`, `ts_settlement_adjustment`, `ts_settlement_payment`.

## One source of DDL

`upgrade/upgrade-1.2.0.php` contains **no `CREATE TABLE` of its own**. It reads
the table list from `SchemaInstaller::TABLES_BY_SCHEMA_VERSION[12]` and hands
the work to `SchemaInstaller`, which runs the same `sql/install.sql` a fresh
install runs.

Parity between an upgraded shop and a fresh one is therefore structural rather
than something an audit has to keep re-establishing. Two copies of DDL drift;
one copy cannot.

## Steps, in order

1. **Schema.** Create the schema-12 tables. Every `CREATE TABLE` is
   `IF NOT EXISTS`, so a second run changes nothing.
1b. **Relax `payload_hash`.** Guarded by `SHOW COLUMNS`: if the column is
   already nullable, nothing happens. Additive, idempotent, data-preserving.
2. **Tabs.** Install the Back Office tabs, idempotently.
3. **Hooks.** Re-assert the three hooks accepted in P8.5 —
   `actionValidateOrder`, `actionQuickOrderBeforeValidateOrder`,
   `displayProductAdditionalInfo` — so an upgraded shop ends where a fresh
   install ends. **P12 adds no hook.**
4. **Record the version**, last.

The version is recorded **after** the tables and the tabs exist, so a
half-finished migration is never remembered as done.

## Rollback

The migration tracks which tables it CREATED versus which already existed
(`$preExisting`), and on failure removes only the ones it made. A table it
merely adopted is left alone — an upgrade that deletes a table it did not
create is worse than an upgrade that fails.

Failures are reported through `addUpgradeError()` and the install journal, not
swallowed.

## `payload_hash`

The column shipped as `CHAR(64) NOT NULL`. Combined with PrestaShop's
`Db::insert()` converting `''` to NULL only when `$null_values` is true, that
made **every calculation fail** on a constraint violation.

The fix was not a fake hash. It was admitting that an unapproved statement
genuinely has no fingerprint, and letting the column say so. Step 1b relaxes it
to `CHAR(64) NULL DEFAULT NULL`; calculation writes a literal PHP `null`.

## Idempotency

- every `CREATE TABLE` is `IF NOT EXISTS`;
- the column relaxation checks the column first;
- **no `INSERT`** anywhere, so a second run cannot double a seeded row;
- proven live by rewinding `ps_module.version` and re-running
  `cli/upgrade.php`.

## Schema 12 was not superseded

The P12.5 parity audit found zero differences between fresh install and live.
No correction was needed, so **no schema version was manufactured**. Inventing
13 to record "we looked and it was fine" would put a migration in every shop's
history that changes nothing.

See [P12_5_SCHEMA_PARITY_AUDIT.md](P12_5_SCHEMA_PARITY_AUDIT.md).
