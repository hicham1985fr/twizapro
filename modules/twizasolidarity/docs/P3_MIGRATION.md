# P3 — Migration to schema 3

Module `twizasolidarity` 0.3.0 → 0.4.0 · schema 2 → 3 · 2026-07-31

---

## 1. What changes

| | Before (P2.5) | After (P3) |
|---|---|---|
| Module version | 0.3.0 | **0.4.0** |
| Schema version | 2 | **3** |
| Owned tables | 9 | **14** |
| Business tables | 8 | **13** |
| Back Office tabs | 3 | **4** |
| Configuration keys | 3 | **4** |
| Integrity checks | 18 | **41** (37 business + 4 schema conformance, added in P3.5) |
| Registered hooks | 0 | **0** |

Five tables are added. **Nothing is dropped, altered, renamed or deleted.**

---

## 2. The five new tables

```
ts_sales_point            the point: code, type, six capabilities, geography,
                          timezone, status, active flag, contact, coordinates
ts_sales_point_lang       name, short description, customer instructions
ts_sales_point_hours      one interval per weekday, UNIQUE (point, weekday)
ts_storage_location       code unique within its point, type, active, position
ts_storage_location_lang  name, description
```

Indexes worth naming, because P4 and P5 will filter on them:
`UNIQUE (code)` on the point; `UNIQUE (id_ts_sales_point, code)` on the
location; `UNIQUE (id_ts_sales_point, weekday)` on the hours; and single-column
indexes on region, province, city, status, active, type, `can_store_stock` and
`can_fulfill_orders`.

**No foreign keys and no cascades** — anywhere, as since P2
([ADR-031](DECISIONS.md)). Referential integrity is enforced by the repositories
and reported by the health page.

---

## 3. `install.sql` holds the cumulative schema

`sql/install.sql` is **not** a delta. It contains all 14 `CREATE TABLE IF NOT
EXISTS` statements, so a **fresh install and an upgraded install converge on the
same schema**. A test asserts that every table the schema registry maps is
created by `install.sql`, and that the counts agree — the two paths cannot drift.

---

## 4. The migration steps

`upgrade/upgrade-0.4.0.php`, function `upgrade_module_0_4_0()`:

1. **Journal what already exists.** Each schema-3 table that is already present
   is recorded as **adopted**, not created — so a rollback will not drop a table
   the module did not make.
2. **Create the schema-3 tables**, then **verify the end state** by checking each
   table exists, rather than trusting the statements returned success.
3. **Install the sales points tab** (`AdminTsSalesPoints`), labelled
   *Points de vente* / *نقاط البيع* / *Sales points*.
4. **Install the configuration key** `TS_DEFAULT_SALES_POINT_ID`, empty.
5. **Record schema version 3** in the append-only `ts_schema_version` registry
   and mirror it into `TS_SCHEMA_VERSION`.

The version is recorded **last**. A migration that fails part-way leaves the
registry at 2, so the upgrade is retried rather than skipped.

---

## 5. Additive and idempotent

**Additive.** The migration file contains no `DROP TABLE`, no `DROP COLUMN`, no
`ALTER TABLE`, no `TRUNCATE` and no `DELETE FROM`. A test asserts each of those
strings is absent from the file with comments stripped, so prose describing the
rule cannot be mistaken for the rule being broken.

**Idempotent.** Every `CREATE TABLE` is `IF NOT EXISTS`. The schema registry is
append-only and checks `hasVersion()` before recording. The tab installer and
the configuration installer both check before they write. `ensureMainLocation()`
looks up by (point, code) and returns early.

Running the migration a second time was verified live: it succeeded and changed
nothing.

---

## 6. Scoped rollback

If any step fails, the migration drops **only the tables that this run actually
created** — in reverse order, from `$createdTables`, which excludes everything
recorded as adopted in step 1. A table that already existed is never dropped by a
failed upgrade.

---

## 7. Uninstall

Unchanged in policy ([UNINSTALL_POLICY.md](UNINSTALL_POLICY.md)). Standard
uninstall removes the module's **technical registrations** — tabs, configuration
keys except the schema mirror — and **retains all business data**, now including
the five P3 tables. Destructive purge remains **not implemented**.

`TS_DEFAULT_SALES_POINT_ID` is classified `remove`: it is a pointer, not data.
The sales points it pointed at survive.

---

## 8. Verified live

On the production database, 2026-07-31:

- migration 2 → 3 applied successfully; a second run was a no-op
- 14 `ts_*` tables present, 386 tables total
- 4 tabs, 4 configuration keys, **0 hooks**
- 41 integrity checks, 0 problems
- schema fingerprints (MD5 of the table definitions) identical before and after
  for every store table
- store data untouched by the module: customers 1071, products 69, legacy
  `cooperative` 9 / `cooperative_lang` 27 / `cooperative_product` 12

> **One change was not ours.** During the phase a real customer placed order
> **#900** through `quickorder` (2026-07-31 22:57). It moved orders 595 → 596,
> `qo_notifications` 540 → 541 and `stock_available` 19,582 → 19,581 units — the
> exact signature of a sale on a live shop. TWIZA takes orders while it is being
> developed, so these three counters are expected to move on their own. No other
> store counter changed, and nothing in P3 writes to any of them.

A verified database backup was taken before any modification, via
`/home/u811419378/twiza-backups/backup-db.sh`.

---

## 9. Related

- [P3_SALES_POINTS.md](P3_SALES_POINTS.md)
- [P3_STORAGE_LOCATIONS.md](P3_STORAGE_LOCATIONS.md)
- [P2_MIGRATION.md](P2_MIGRATION.md) — the 1 → 2 migration this one follows
- [INSTALLATION.md](INSTALLATION.md)

---

## 10. Version-state note (P5.75)

This is the **last** migration whose `PREFIX_module`.`version` was written,
because it was the last one driven through `Module::initUpgradeModule()` and
`runUpgradeModule()`. That is why the module row read `0.4.0` — the version this
migration installed — until P5.75, while the code had moved on to `0.6.0`.

Nothing about this migration was wrong. The two that followed used a different
harness. See
[P5_75_MODULE_VERSION_RECONCILIATION.md](P5_75_MODULE_VERSION_RECONCILIATION.md)
and ADR-070.