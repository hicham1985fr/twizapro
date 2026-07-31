# P3 — Integrity Rules

Module `twizasolidarity` 0.4.0 · schema 3 · 2026-07-31

P3 adds **19 read-only checks** to the health page, taking it from 18 to **37**.
P3.5 adds **4 schema-conformance checks**, taking it to **41**.
P4 adds **24 offer checks**, taking it to **65** — see
[P4_INTEGRITY_RULES.md](P4_INTEGRITY_RULES.md).

---

## 1. Why these exist

This module has **no database foreign keys and no cascades**
([ADR-031](DECISIONS.md)). Referential integrity is enforced by the repositories
at write time. The health page is the counterweight: it re-derives, by reading
only, whether the rules actually hold — after an import, a manual SQL fix, a
half-applied migration, or a bug.

**Everything here reports. Nothing repairs.** There is no `repair()`, no
`autoFix()`, no button that changes data. The page tells the operator what is
wrong and the operator decides. Automatic repair is itself a destructive
capability and would need the same treatment as the fixture cleaner — narrow
scope, explicit targets, CLI only, and its own approval.

---

## 2. The 19 checks

### Translations and geography

| Key | Severity | Reports |
|---|---|---|
| `sales_point_missing_default_translation` | error | a sales point with no name in the store default language |
| `sales_point_orphan_translations` | error | translation rows whose parent point or location is gone |
| `sales_point_missing_region` | error | a point pointing at a region that no longer exists |
| `sales_point_missing_province` | error | a point pointing at a province that no longer exists |
| `sales_point_missing_city` | error | a point pointing at a city that no longer exists |
| `sales_point_geography_mismatch` | error | a province or city that belongs to a different region or province than the point claims |

### Status and the activation invariant

| Key | Severity | Reports |
|---|---|---|
| `sales_point_active_without_active_status` | error | `active = 1` on a point whose status is not `active` |
| `sales_point_archived_still_active` | error | an archived point still flagged active |

These two overlap deliberately. The first is the general invariant; the second
names the specific case that would be worst — an archived point still serving
customers — so it is not buried in a generic count.

### Capabilities

| Key | Severity | Reports |
|---|---|---|
| `sales_point_fulfil_without_storage` | error | `can_fulfill_orders` without `can_store_stock` |
| `sales_point_receive_without_storage` | error | `can_receive_stock` without `can_store_stock` |
| `sales_point_storage_without_location` | warning | a storage-capable point with no storage location at all — the case [ADR-038](DECISIONS.md) is designed to make impossible |

### Storage locations

| Key | Severity | Reports |
|---|---|---|
| `storage_location_missing_point` | error | a location whose sales point no longer exists |
| `storage_location_duplicate_code` | error | two locations sharing a code within one point |
| `storage_location_active_under_archived_point` | warning | an active location under an archived point |

### Opening hours

| Key | Severity | Reports |
|---|---|---|
| `sales_point_invalid_hours` | error | a row that `OpeningHours::validateRow()` would refuse: weekday out of range, a closed day carrying times, an open day missing one, or a closing time not later than the opening time |

### Default fulfilment point

| Key | Severity | Reports |
|---|---|---|
| `default_fulfilment_missing` | error | the configured id names a sales point that does not exist |
| `default_fulfilment_inactive` | error | the default is not active |
| `default_fulfilment_cannot_fulfil` | error | the default cannot fulfil orders |

Three checks rather than one, because configuration cannot enforce a rule about a
row it does not join to ([ADR-039](DECISIONS.md)), and the three causes need
three different corrections.

An unset default is **not** a problem: P3 requires no fulfilment decision.

### Housekeeping

| Key | Severity | Reports |
|---|---|---|
| `sales_point_test_fixture_records` | warning | any sales point or storage location whose code carries the `TEST-` marker |

A verification fixture left in production is a trap for whoever reads the data
next. See [ADR-032](DECISIONS.md) and the CLI cleaner in
[DIAGNOSTICS.md](DIAGNOSTICS.md).

---

### Schema conformance (added in P3.5)

Four checks that the **schema** still matches the architecture. Each operational
concern has exactly one authoritative representation ([ADR-040](DECISIONS.md));
a second, contradicting one is not a data problem but a structural one, and it
would silently outrank the correct source the moment something read it.

| Key | Severity | Reports |
|---|---|---|
| `schema_obsolete_default_column` | error | an `is_default_fulfilment` / `is_default_fulfillment` / equivalent column on `ts_sales_point` — the default belongs in `TS_DEFAULT_SALES_POINT_ID` |
| `schema_obsolete_sellable_column` | error | an `is_sellable` / `sellable` column on `ts_storage_location` — sellability belongs to `location_type` |
| `schema_hours_table_missing` | error | `ts_sales_point_hours` is absent — the relational schedule is the only authoritative one |
| `schema_hours_json_column` | error | an `opening_hours` / `hours_json` / `schedule` column, or any JSON/TEXT column on the hours table |

Two things make these different from the other 37:

**They run unconditionally.** The business checks return an empty set when
`ts_sales_point` is missing. The conformance checks run *before* that guard —
a broken schema is exactly when they are needed, so skipping them there would
disable them precisely when they matter.

**They read the live database, not `install.sql`.** Tests assert the same
absences against the schema definition, but a test cannot see a column added to
a production database by hand or by a future migration. `SHOW COLUMNS` can.

Column names are matched **exactly**, not by substring: the hours table's own
primary key is `id_ts_sales_point_hours`, which contains "hours" and is
perfectly correct.

There is deliberately **no** "point type disagrees with capabilities" check. A
"shop" that cannot sell in store is an unusual sales point, not a broken one.
Reporting it would smuggle the type-implies-capability coupling that
[ADR-034](DECISIONS.md) removed back in through the health page. A test asserts
no check reads `point_type`.

---

## 3. Guarantees

**Read-only.** `SalesPointIntegrityRepository` contains no `INSERT`, `UPDATE`,
`DELETE`, `ALTER`, `DROP`, `TRUNCATE` or `REPLACE`, and never calls `execute()`.
A test asserts each of those, with comments stripped so prose cannot be mistaken
for code.

**Survives an older schema.** Every check returns an empty result if
`ts_sales_point` is absent, so the health page still renders on an install that
has not been upgraded to schema 3 — a diagnostics page that crashes on a broken
install is useless precisely when it is needed.

**No SQL in the controller.** The health controller contains no `SELECT`, no
`_DB_PREFIX_` and no `Db::getInstance()`. All queries live in the repository.

---

## 4. Related

- [DIAGNOSTICS.md](DIAGNOSTICS.md) — the health page and the CLI tools
- [P2_INTEGRITY_RULES.md](P2_INTEGRITY_RULES.md) — the 18 checks P3 builds on
- [DECISIONS.md](DECISIONS.md) — ADR-031, ADR-032, ADR-038, ADR-039
