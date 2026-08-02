# P14 — Migration to schema 14

## What it creates

One table: `ts_stock_parity_snapshot`.

## What it does NOT touch

`stock_available`. Not one row, not one column, not one quantity. P5 promised
that (ADR-061), P7A restated it (ADR-097), and the phase whose entire subject
is that table keeps it (ADR-186).

It also measures nothing retrospectively. A snapshot is taken by an operator
asking for one, not by a migration running while nobody is looking.

## Steps, in order

1. **Schema.** Create the table, `IF NOT EXISTS`, and verify the END STATE
   rather than the absence of an error.
2. **Tabs.** Idempotent. P14 adds no tab — the panel lives on the existing
   health screen, because coexistence is a health question.
3. **Hooks.** Re-assert the three accepted in P8.5. **P14 registers none** — a
   hook on a stock update is how a coexistence phase becomes a synchronisation
   phase by accident.
4. **Seed the mode** at `observe`, and only when absent. A shop that has
   already chosen must not be overwritten by an upgrade.
5. **Record the version**, last.

## Rollback

The migration tracks which tables it CREATED versus which already existed, and
on failure drops only the ones it made.

## Idempotency

- the `CREATE TABLE` is guarded;
- the schema version is recorded only when it is not already recorded;
- a hook is registered only when it is not already registered;
- the mode is seeded only when absent;
- **no `INSERT`** anywhere, so a second run cannot double a row;
- proven live by rewinding `ps_module.version` to 1.3.0 and re-running
  `cli/upgrade.php` — the table stayed empty, schema 14 was recorded once, the
  mode stayed `observe`, and the `stock_available` fingerprint was unchanged.

`ModuleVersionReconciler::EXPECTED_SCHEMA_VERSIONS` gained `14`.

## Version coherence

`code=1.4.0 row=1.4.0 TS_MODULE_VERSION=1.4.0 TS_SCHEMA_VERSION=14 registry=14`.
quickorder remains 1.4.2 and is not touched.
