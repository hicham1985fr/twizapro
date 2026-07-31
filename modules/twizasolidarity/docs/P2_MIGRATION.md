# P2 — Migration 0.2.0 → 0.3.0 (schema 1 → 2)

> Executed and verified on the development store, 2026-07-31.

---

## 1. What the migration does

`upgrade/upgrade-0.3.0.php`, run automatically by PrestaShop when it detects the
version bump.

| Step | Action | On failure |
| --- | --- | --- |
| 0 | Journal which schema-2 tables already exist → **adopted** | — |
| 1 | Apply `sql/install.sql` (all `CREATE TABLE IF NOT EXISTS`) | roll back only tables this attempt created |
| 2 | Seed the 12 Moroccan regions, skipping any code already present | roll back |
| 3 | Install the two child tabs | roll back |
| 4 | **Record schema 2** and refresh the configuration mirrors | roll back |

Schema version 2 is recorded **only after every step has succeeded**. A partial
run therefore never claims to be complete.

## 2. Guarantees

**Additive only.** The migration creates tables. It contains no `DROP TABLE`, no
`DROP COLUMN`, no `ALTER TABLE`, no `TRUNCATE` and no `DELETE FROM` — asserted by
test 22, which strips comments before scanning so that prose cannot mask code.

**Idempotent.** Every statement is `CREATE TABLE IF NOT EXISTS`; the seeder skips
any region code that already exists; `record()` is idempotent by version; tab
installation adopts by `class_name`. **Verified live**: running the migration a
second time returned `true` and left 12 regions, 2 history rows, 3 tabs and 9
tables — no duplication of any kind.

**It never recreates the technical registry.** `ts_schema_version` is guarded by
`IF NOT EXISTS` and journalled as *adopted*, so its history survives.

**Rollback is scoped.** Only tables this attempt actually created are dropped, via
`SchemaInstaller::dropCreatedTable()`, which is whitelisted to `OWNED_TABLES` and
shape-validated. A table adopted from an earlier attempt is **never** dropped —
it may already hold data.

**Failures are reported.** Each failure appends a module error and writes a
logger entry; nothing is silently swallowed.

## 3. Fresh install produces the same schema

`sql/install.sql` is the **complete current schema**, not a delta. A fresh
install therefore lands directly on schema 2 with all 9 tables, and the installer
runs the same region seeder. Upgrade and fresh install converge on an identical
structure — verified by the uninstall/reinstall cycle in §5.

## 4. Structures created

**9 tables** (1 technical + 8 business):

```
ts_schema_version            (v1, technical, retained on uninstall)
ts_geo_region                ts_geo_region_lang
ts_geo_province              ts_geo_province_lang
ts_geo_city                  ts_geo_city_lang
ts_cooperative               ts_cooperative_lang
```

**3 tabs:** `AdminTwizaSolidarity` (parent, `id_parent = 0`) → `AdminTsCooperatives`,
`AdminTsGeography`.

**3 configuration keys:** `TS_MODULE_VERSION`, `TS_SCHEMA_VERSION`, `TS_LOG_LEVEL`.

**0 hooks.** Unchanged from P1 (ADR-023).

## 5. Controlled verification — evidence

| # | Step | Result | module | schema | ts tables | regions | prov | city | coop | tabs | config | hooks |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | Baseline (P1 state) | — | 0.2.0 | 1 | 1 | — | — | — | — | 1 | 3 | 0 |
| 2 | **Upgrade** | ✅ | 0.3.0 | **2** | **9** | **12** | 0 | 0 | 0 | **3** | 3 | 0 |
| 3 | **Upgrade re-run** | ✅ | 0.3.0 | 2 | 9 | 12 | 0 | 0 | 0 | 3 | 3 | 0 |
| 4 | CRUD verification | ✅ | 0.3.0 | 2 | 9 | 12 | 1 | 1 | 1 | 3 | 3 | 0 |
| 5 | **Standard uninstall** | ✅ | — | 2 | **9** | **12** | **1** | **1** | **1** | **0** | **1** | 0 |
| 6 | **Reinstall** | ✅ | 0.3.0 | 2 | 9 | 12 | 1 | 1 | 1 | 3 | 3 | 0 |

Step 5 is the important row: **uninstall removed the tabs and two configuration
keys, and retained every table, every region, every translation and the archived
cooperative.** Only `TS_SCHEMA_VERSION` survived among the configuration keys, by
policy.

Step 6 confirms the reinstall **adopted** the retained schema: still 12 regions
(not 24), still 2 history rows (not 3), still 3 tabs (not 6).

### Pre-existing store data — unchanged at all five snapshots

orders **595** · customers **1071** · products **69** · stock_available
**77 rows / 19 582 units** · legacy `cooperative` **9** ·
`cooperative_product` **12** · `qo_notifications` **540**.

Total table count moved **373 → 381** (+8) and never further.

Schema fingerprints (column names + types, MD5) of `orders`, `order_detail`,
`customer`, `product`, `stock_available`, `cooperative`, `cooperative_lang`,
`cooperative_product` and `qo_notifications` were **identical in all five
phases** — no pre-existing table was altered, including the legacy module's.

## 6. CRUD verification performed

| Check | Result |
| --- | --- |
| Create province in Rabat-Salé-Kénitra | ✅ |
| Create city inside that province | ✅ |
| Reject a city whose province sits in another region | ✅ refused with the right message |
| Create cooperative with full validation | ✅ no errors |
| Activate while `draft` | ✅ **refused** |
| Approve, then activate | ✅ allowed |
| Deactivate | ✅ |
| Archive | ✅ status `archived`, `active = 0`, **record still present** |
| Repository exposes `delete()` | ✅ **no** |
| Usage guard reports references | ✅ province and city both reported as used |

## 7. Running the migration yourself

Take a verified backup first:

```bash
bash /home/u811419378/twiza-backups/backup-db.sh
```

Then open **Back Office → Modules → Module Manager**. PrestaShop detects the
version change and runs the upgrade. Confirm on the health page that the schema
version reads **2** and the seeded-region count reads **12 / 12**.

⚠️ **From the command line**, `Module::initUpgradeModule()` gates on
`$module->installed` and `$module->database_version`, which the Back Office
populates when it builds the module list and a bare CLI bootstrap leaves null.
A scripted upgrade must set them from the module table first, and must boot the
Symfony kernel into the global `$kernel` (`INSTALLATION.md` §5). This is a
PrestaShop constraint, not a module defect.

## 8. If the migration fails

The module reports the failing step as an error, and the logger records it under
the `TwizaSolidarity` object type. Tables created by that attempt are dropped;
anything adopted is left alone; the schema version is **not** advanced, so the
next attempt starts cleanly.

Inspect leftovers read-only:

```sql
SHOW TABLES LIKE '<prefix>ts\_%';
SELECT * FROM <prefix>ts_schema_version ORDER BY id_ts_schema_version;
```

A retained table is **normal** after a previous install — do not delete it.

## 9. Verification records left on the store

The lifecycle run created three records. They are **deliberately retained and
documented** rather than deleted, because deleting them would require exactly the
destructive path this design refuses to build.

| Record | Identifier | State |
| --- | --- | --- |
| Province | `TEST-KHEMISSET` — "Khémisset (TEST)" | **disabled** (`active = 0`) |
| City | `TEST-TIFLET` — "Tiflet (TEST)" | **disabled** (`active = 0`) |
| Cooperative | `TEST-COOP-01` — "Coopérative de vérification P2" | **archived**, `active = 0` |

All three are inert: a disabled geography row is not offered for selection, and
an archived cooperative can never be active. They can be removed later through a
deliberate administrative action, or renamed and reused as real records.

The integrity report is **clean (0 problems across all 12 checks)** with these
records present.
