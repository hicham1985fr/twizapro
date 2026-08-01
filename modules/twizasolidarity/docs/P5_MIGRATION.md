# P5 — Migration to schema 5

Module `twizasolidarity` 0.5.0 → 0.6.0 · schema 4 → 5 · 2026-08-01

---

## 1. What changes

| | Before (P4.5) | After (P5) |
|---|---|---|
| Module version | 0.5.0 | **0.6.0** |
| Schema version | 4 | **5** |
| Owned tables | 16 | **18** |
| Business tables | 15 | **17** |
| Back Office tabs | 5 | **6** |
| Configuration keys | 4 | **4** — unchanged |
| Integrity checks | 68 | **105** |
| Registered hooks | 0 | **0** |
| Tests | 138 / 1915 | **161 / 2331** |

Two tables are added. **Nothing is dropped, altered, renamed or deleted**, and
no P1–P4 table or row is modified.

---

## 2. The two new tables

```
ts_stock_batch      the batch: offer link, six frozen snapshots, optional lot
                    and dates, status. NO quantity column.
ts_stock_movement   the ledger: signed delta, idempotency key and payload
                    fingerprint, correlation, reference, reversal link, actor.
```

Indexes worth naming: `UNIQUE (code)` on the batch; **`UNIQUE (idempotency_key)`**
on the movement — the guarantee that a retry cannot post twice; and composite
indexes on (batch, location) because that is what every balance query groups by.

**No foreign keys and no cascades**, as everywhere in this module.
`quantity_delta` is a **signed `INT`**, never `UNSIGNED`, or an outflow could
not be expressed.

---

## 3. The migration steps

`upgrade/upgrade-0.6.0.php`, function `upgrade_module_0_6_0()`:

1. **Journal what already exists** as *adopted*.
2. **Create the schema-5 tables**, then verify the end state.
3. **Install the stock ledger tab** (`AdminTsStockLedger`), labelled
   *Registre des stocks* / *سجل المخزون* / *Stock ledger*.
4. **Record schema version 5**, last.

Errors go through `TwizaSolidarity::addUpgradeError()` — never the protected
`$_errors` property, which is a fatal from an upgrade function (P4.5).

**Verified live: applied, then re-run twice. Both re-runs were no-ops**, and the
registry holds exactly one row for schema 5.

---

## 4. A rollback defect found before the live run, and fixed

P5's mandatory gate required proving the created/adopted rollback contract by
**execution**, in isolation, without using the store database as disposable.

That proof — against an in-memory `Db` double, touching no database at all —
found a real defect:

> `SchemaInstaller::install()` journalled created tables **only after every
> statement had succeeded**. A statement failing half way through returned
> `false` *before* recording anything as created. `rollbackFailedInstall()`
> drops precisely what the journal reports, so it would have dropped
> **nothing** — leaving the tables that attempt had already created stranded in
> the database.

The `"only"` half of the P1 promise held (nothing wrongly dropped); the `"rolls
back"` half did not.

Fixed by journalling on **every** exit path — success, statement failure and
throw. Re-proven: with one table pre-existing and a failure induced late in the
file, 13 tables were journalled as created and removed, the adopted table and
the registry survived, one error message was collected, and no fatal occurred.

The harness lives at `tests/InMemoryDb.php` and the assertion at test 141.

---

## 5. Additive and idempotent

No `DROP TABLE`, `DROP COLUMN`, `ALTER TABLE`, `TRUNCATE` or `DELETE FROM`
appears in the migration — asserted with comments stripped.

---

## 6. Uninstall

Standard uninstall **retains** both tables. A stock ledger is business history
of the same kind as the price journal: an operational act must not destroy it.

---

## 7. Verified live

- migration 4 → 5 applied; two further runs were no-ops;
- 18 `ts_*` tables, 390 tables total;
- 6 tabs, 4 configuration keys, **0 hooks**;
- 105 integrity checks, 0 problems after fixture cleanup;
- no foreign key on either new table; `quantity_delta` is `int(11)` signed;
- **`stock_available` and every product fingerprint identical** before and after.

---

## 8. Related

- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [P4_MIGRATION.md](P4_MIGRATION.md)
- [P4_5_MIGRATION_FAILURE_PATHS.md](P4_5_MIGRATION_FAILURE_PATHS.md)

---

## 9. Version-state note (P5.75)

Applied by calling `upgrade_module_0_6_0($module)` directly, with the same
consequence as P4: schema 5, the history row, `TS_SCHEMA_VERSION=5` and
`TS_MODULE_VERSION=0.6.0` were all written correctly, and
`PREFIX_module`.`version` was not — it is written only by
`Module::upgradeModuleVersion()`, which nothing called.

P5.75 completed the lifecycle. `upgrade_module_0_6_0()` was first proven to be a
safe no-op against the schema it had already created, then PrestaShop re-ran it
through `runUpgradeModule()` and wrote the row. No table, tab, configuration
key or history row was duplicated, and the ledger was untouched — it was empty
at the time, and remains so.

P5.5 needed no migration at all, which is exactly why a module version and a
schema version cannot be derived from each other (ADR-069).