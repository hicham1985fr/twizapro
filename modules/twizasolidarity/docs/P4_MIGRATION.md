# P4 — Migration to schema 4

Module `twizasolidarity` 0.4.0 → 0.5.0 · schema 3 → 4 · 2026-07-31

---

## 1. What changes

| | Before (P3.5) | After (P4) |
|---|---|---|
| Module version | 0.4.0 | **0.5.0** |
| Schema version | 3 | **4** |
| Owned tables | 14 | **16** |
| Business tables | 13 | **15** |
| Back Office tabs | 4 | **5** |
| Configuration keys | 4 | **4** — unchanged |
| Integrity checks | 41 | **65** |
| Registered hooks | 0 | **0** |
| Tests | 96 / 1370 | **123 / 1761** |

Two tables are added. **Nothing is dropped, altered, renamed or deleted**, and
no existing product, cooperative or sales-point row is modified.

---

## 2. The two new tables

```
ts_cooperative_product_offer   the offer: cooperative, product, optional
                               combination, acquisition price, order limits,
                               preparation window, capacity, supply mode,
                               status, eligibility, active
ts_offer_price_history         append-only journal of acquisition price changes
```

Indexes worth naming:

- `UNIQUE (code)`;
- `UNIQUE (id_ts_cooperative, id_product, id_product_attribute)` — the rule that
  requires the `0` sentinel rather than NULL (ADR-043);
- single-column indexes on cooperative, product, combination, status,
  eligibility, active and supply mode, because those are what P5 will filter on.

**No foreign keys and no cascades**, to a TWIZA table or a PrestaShop one
(ADR-031, ADR-041). `purchase_price` and both history prices are
`DECIMAL(20,6)` — never a float (ADR-051).

---

## 3. `install.sql` remains cumulative

`sql/install.sql` contains all **16** `CREATE TABLE IF NOT EXISTS` statements,
so a fresh install and an upgraded install converge. A test derives the expected
count from `TABLES_BY_SCHEMA_VERSION` rather than a literal, so the next
migration cannot make it pass by editing a number.

---

## 4. The migration steps

`upgrade/upgrade-0.5.0.php`, function `upgrade_module_0_5_0()`:

1. **Journal what already exists** — each schema-4 table already present is
   recorded as *adopted*, so a rollback cannot drop a table this run did not
   create.
2. **Create the schema-4 tables**, then **verify the end state** by checking each
   table exists rather than trusting the statements.
3. **Install the offers tab** (`AdminTsCooperativeOffers`), labelled
   *Offres coopératives* / *عروض التعاونيات* / *Cooperative offers*.
4. **Record schema version 4**, last.

The version is recorded last so a part-way failure leaves the registry at 3 and
the upgrade is retried rather than skipped.

---

## 5. Additive and idempotent

No `DROP TABLE`, `DROP COLUMN`, `ALTER TABLE`, `TRUNCATE` or `DELETE FROM`
appears in the migration — asserted by a test with comments stripped.

Every `CREATE TABLE` is `IF NOT EXISTS`; the schema registry checks
`hasVersion()` before recording; the tab installer checks before it writes.

**Verified live: the migration was applied, then run a second time. The second
run succeeded and changed nothing** — the registry holds exactly one row for
schema 4.

---

## 6. A latent defect fixed on the way

PrestaShop 8 declares `ModuleCore::$_errors` as **protected**. The common
`$module->_errors[] = '…'` idiom, which the P1–P3 migrations used, is a **fatal
`Error`** when executed from an `upgrade_module_*()` function — which lives
outside the class.

It only triggers on a **failure path**, which is exactly when the message
matters: the fatal would replace the error it was trying to report. All three
migration files now call the new public
`TwizaSolidarity::addUpgradeError()` instead, and a test asserts no upgrade file
writes to `$_errors` directly.

This was found because the verification harness hit it first. It is a defect
fix, not a change to what any migration does.

---

## 6.1 Failure paths, verified

All three migrations were driven through a controlled failure in P4.5: each
returned `false` without a fatal, collected an operator-facing message, dropped
zero adopted tables and changed zero rows. See
[P4_5_MIGRATION_FAILURE_PATHS.md](P4_5_MIGRATION_FAILURE_PATHS.md).

---

## 7. Uninstall

Unchanged in policy. Standard uninstall removes technical registrations and
**retains all business data**, now including both P4 tables. Destructive purge
remains **not implemented**.

---

## 8. Verified live

On the production database, 2026-07-31:

- migration 3 → 4 applied; a second run was a no-op;
- 16 `ts_*` tables, 388 tables total;
- 5 tabs, 4 configuration keys, **0 hooks**;
- 65 integrity checks, 0 problems after fixture cleanup;
- no foreign key on either new table; `purchase_price` is `decimal(20,6)`;
- **no product, cooperative or sales-point row was modified.**

A verified backup was taken before any modification.

---

## 9. Related

- [P4_COOPERATIVE_PRODUCT_OFFERS.md](P4_COOPERATIVE_PRODUCT_OFFERS.md)
- [P3_MIGRATION.md](P3_MIGRATION.md) — the 2 → 3 migration this one follows
- [INSTALLATION.md](INSTALLATION.md)

---

## 10. Version-state note (P5.75)

This migration was applied by calling `upgrade_module_0_5_0($module)` directly.
The migration itself was correct and complete: schema 4 was created, the history
row was recorded, and `TS_SCHEMA_VERSION` and `TS_MODULE_VERSION` were both
updated to `4` and `0.5.0`.

What did **not** happen is `Module::upgradeModuleVersion()`, which is the only
writer of `PREFIX_module`.`version` and lives inside
`Module::runUpgradeModule()`. The row stayed at `0.4.0`.

P5.75 reconciled it by completing the lifecycle. Re-running
`upgrade_module_0_5_0()` was proven to be a no-op first — it returns `true`,
adopts the existing tables, and duplicates no tab, configuration key, seeded
region or history row. See
[P5_75_MODULE_VERSION_RECONCILIATION.md](P5_75_MODULE_VERSION_RECONCILIATION.md)
§2.8 and ADR-070.