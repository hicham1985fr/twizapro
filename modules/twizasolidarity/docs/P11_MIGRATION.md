# P11 — Migration, schema 10 → 11

## 1. Versions

```
twizasolidarity code   1.0.0 → 1.1.0
ps_module.version      1.0.0 → 1.1.0
TS_MODULE_VERSION      1.0.0 → 1.1.0
TS_SCHEMA_VERSION      10    → 11
quickorder             1.4.2 → 1.4.2   (unchanged)
```

Run through `cli/upgrade.php` only. No upgrade function was invoked directly.

## 2. Six new tables

```
ts_replenishment_policy
ts_replenishment_need
ts_replenishment_request
ts_replenishment_request_item
ts_replenishment_shipment_link
ts_shipment_remainder_closure
```

`CREATE TABLE IF NOT EXISTS`, additive only. Nothing dropped, altered,
truncated or deleted. No P1–P10 table or row touched.

All six are **business data** — an uninstall must never drop them, because a
supply conversation is a record of what a cooperative was asked for.

Owned tables: **40** (1 technical + 39 business).

## 3. It infers no policy

It would be easy to look at 69 products and generate a reorder point for each —
and every one of those numbers would be invented. A threshold is somebody's
judgement about how much of a thing a shop should keep, and nobody has made
those judgements yet (ADR-141).

The migration writes no policy, no need, no request, no shipment, no batch, no
movement, no `stock_available` row, and registers no hook.

## 4. Verified

Version recorded **last**, after `tableExists()` confirmed each table. Adopted
vs created tracked separately so a rollback drops only what that run made.

Second dry-run: *no pending upgrades, all preconditions pass*. The schema
registry holds **exactly one** row for schema 11 across two runs — the tab step
was added after the first run, so the module row was rewound through
`Module::upgradeModuleVersion()` and the CLI re-run, which proved it.
