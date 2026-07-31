# P3.5 — As-Built Evidence Matrix

Module `twizasolidarity` 0.4.0 · schema 3 · audited 2026-07-31 · HEAD `2e68a843`

Every row below was established by reading the **live database** and the
**executable code**, not the documentation. Where the two disagreed, the
database and the code were taken as the source of truth and the documentation
was corrected.

Method:

- schema — `SHOW CREATE TABLE` and `SHOW COLUMNS` against the production
  database, plus `sql/install.sql` for what an install produces;
- code — `grep` across every `.php`, `.sql` and `.tpl` file in the module,
  excluding `tests/` and `docs/`;
- configuration — `SELECT name, value FROM <prefix>configuration WHERE name LIKE 'TS_%'`.

---

## 1. The matrix

| Concern | Database representation | Domain representation | Application service | BO form | Diagnostics | Tests | Authoritative source |
| --- | --- | --- | --- | --- | --- | --- | --- |
| **Default fulfilment** | **none** — no column on any table. Value in `<prefix>configuration.TS_DEFAULT_SALES_POINT_ID`, currently `''` | — (no domain class; it is a pointer, not a concept) | `DefaultFulfilmentService::CFG_KEY`, `evaluate()`, `set()`, `clear()`, `isDefault()`, `blocksStatusChange()` | `salespoints.tpl` select + `submitTsDefaultFulfilment`; posts an id, never a boolean | `default_fulfilment_missing`, `default_fulfilment_inactive`, `default_fulfilment_cannot_fulfil`, `schema_obsolete_default_column` | 56, 57, 58, 72, 73, 74, 75, 94, 95 | **`TS_DEFAULT_SALES_POINT_ID`** (configuration) |
| **Sellability** | `ts_storage_location.location_type VARCHAR(24)`. **No** `is_sellable` column | `LocationType::SELLABLE`, `isSellable()`, `sellableTypes()`, `neverSellableTypes()` | `SellableEligibility::reasons()` / `isEligible()` — **derived, never stored** | derived view keys `sellable_by_type` and `sellable_eligible_now`; no input field writes sellability | `schema_obsolete_sellable_column` | 54, 76, 77, 78, 79, 95 | **`LocationType`** (from `location_type`) |
| **Point type** | `ts_sales_point.point_type VARCHAR(24)` + index `idx_ts_sales_point_type` | `PointType` — `all()`, `isValid()`, `default()`, `labels()`, `suggestedCapabilities()` | none | `<select name="point_type">`; presets applied client-side, on create only, by explicit click | **none, by design** — no check reads `point_type` | 49, 80, 81, 93 | **descriptive label only** — grants nothing |
| **Capabilities** | six columns: `can_sell_in_store`, `can_store_stock`, `can_fulfill_orders`, `can_receive_stock`, `can_handle_pickup`, `can_handle_returns`, each `TINYINT(1)`; indexed on `can_store_stock`, `can_fulfill_orders` | `Capabilities::all()`, `fromArray()`, `validate()`, `dependencies()`, `dependantsLeftDangling()` | consumed by `DefaultFulfilmentService::evaluate()` | six checkboxes; `processSave()` reads each with `Tools::getValue($capability)` | `sales_point_fulfil_without_storage`, `sales_point_receive_without_storage`, `sales_point_storage_without_location` | 47, 48, 80, 81, 82, 95 | **the six `can_*` columns** |
| **Opening hours** | `ts_sales_point_hours`: `id_ts_sales_point`, `weekday`, `opens_at TIME`, `closes_at TIME`, `is_closed`, `position`; `UNIQUE (id_ts_sales_point, weekday)`. **No JSON or TEXT column** | `OpeningHours::weekdays()`, `validateRow()`, `validateWeek()`, `labels()` | none | seven rows of inputs; `submitTsHours` | `sales_point_invalid_hours`, `schema_hours_table_missing`, `schema_hours_json_column` | 55, 83, 84, 85, 95 | **`ts_sales_point_hours` rows** |
| **MAIN location** | a normal row in `ts_storage_location` with `code = 'MAIN'`; `UNIQUE (id_ts_sales_point, code)` | `SalesPointRepository::MAIN_LOCATION_CODE`, `mainLocationNames()` | — | listed like any other location; no protection badge | `sales_point_storage_without_location` | 50, 51, 95 | **the row itself** — no flag marks it special |
| **Archive / active status** | `ts_sales_point.status VARCHAR(24)` + `ts_sales_point.active TINYINT(1)` | `SalesPointStatus` — `canBeActive()`, `isArchived()`, `transitions()`, `canTransition()` | `DefaultFulfilmentService::blocksStatusChange()` | status select + activate/deactivate + archive; **no delete control** | `sales_point_active_without_active_status`, `sales_point_archived_still_active`, `storage_location_active_under_archived_point` | 45, 46, 60 | **`status`**, with `active` constrained by it |

---

## 2. The four questions, answered

### 2.1 Is default fulfilment represented only by configuration? — **Yes**

`SHOW CREATE TABLE <prefix>ts_sales_point` returns 25 columns:

```
id_ts_sales_point, code, point_type, legal_name, phone, email,
address_line1, address_line2, postal_code, id_ts_geo_region,
id_ts_geo_province, id_ts_geo_city, latitude, longitude, timezone,
can_sell_in_store, can_store_stock, can_fulfill_orders, can_receive_stock,
can_handle_pickup, can_handle_returns, status, active, created_at, updated_at
```

There is no `is_default_fulfilment`, no `is_default_fulfillment`, and no
equivalent boolean — on this or any other module table. `TS_DEFAULT_SALES_POINT_ID`
exists in `configuration` and is currently empty, which is a valid state: P3
requires no fulfilment decision.

The only occurrence of the string `is_default_fulfilment` in executable code is a
comment in `DefaultFulfilmentService.php` explaining why the column was rejected.

### 2.2 Is sellability represented only by `LocationType`? — **Yes**

`ts_storage_location` has 8 columns:

```
id_ts_storage_location, id_ts_sales_point, code, location_type,
active, position, created_at, updated_at
```

No `is_sellable`. Sellability is `LocationType::isSellable()`, which returns
true for exactly one of seven types.

**One drift was found and fixed.** The Back Office computed a *derived* view
variable named `is_sellable`. Nothing persisted it, but the name is
indistinguishable from a column and would have been the first thing a future
reader tried to add to the schema. It is now `sellable_by_type`, and it is
accompanied by `sellable_eligible_now`, because the two answer different
questions:

| Question | Depends on |
| --- | --- |
| Is this *kind* of place sellable? | `location_type` alone |
| Is this place in use? | `active` |
| Could sellable stock live here *now*? | type + location active + point active + point can store stock |
| Is there stock here? | **P4.** P3 stores no quantity. |

The third is `SellableEligibility`, which is derived on every read and never
written.

### 2.3 Are capabilities independent from `PointType`? — **Yes**

Every executable reference to `point_type` / `PointType`, in full:

| Location | Use | Allowed? |
| --- | --- | --- |
| `sql/install.sql:164,194` | column + index | schema |
| `PointType.php` | the vocabulary itself | definition |
| `SalesPointValidator.php:84` | `PointType::isValid()` | **validation** — allowed |
| `SalesPointRepository.php:90` | `WHERE point_type = …` | **filtering** — allowed |
| `SalesPointRepository.php:193` | writes the submitted value | persistence of a label |
| `salespoints.tpl:151` | displays the value | **display** — allowed |
| `salespoints.tpl:215–217` | `<select>`, marks the current value selected | **display** — allowed |
| `AdminTsSalesPointsController.php:155` | reads the submitted value | input |
| `AdminTsSalesPointsController.php` `typePresets()` | builds form presets | **preset before confirmation** — allowed |

Capabilities are resolved by `Capabilities::fromArray($data)`, where `$data`
comes from `Tools::getValue($capability)` per checkbox. Nothing re-reads the
type afterwards. A "shop" saved with `can_sell_in_store = 0` validates cleanly —
asserted by test 80.

**One drift was found and fixed.** `PointType::suggestedCapabilities()` was
documented in ADR-034 and `P3_SALES_POINTS.md` as pre-filling the creation form,
but **no production code called it** — only a test did. Documentation described
behaviour that did not exist. It is now genuinely wired: a button on the create
form, client-side, that ticks checkboxes when clicked. The administrator sees
and submits them. Test 81 asserts `processSave()` never mentions
`suggestedCapabilities`.

### 2.4 Are opening hours stored relationally? — **Yes**

`ts_sales_point_hours` has 7 columns and a `UNIQUE (id_ts_sales_point, weekday)`
index. `opens_at` and `closes_at` are `TIME`. There is no JSON, LONGTEXT or TEXT
column on the table, and no `opening_hours` column on `ts_sales_point`.

`SalesPointRepository::TABLE_HOURS = 'ts_sales_point_hours'`; `hours()` selects
from it, and saving deletes the point's rows and re-inserts the submitted week.
Nothing serialises a schedule.

---

## 3. Contradictions found

| # | Contradiction | Where | Severity | Resolution |
| --- | --- | --- | --- | --- |
| 1 | `DOMAIN_MODEL.md` §3 listed `opening_hours (JSON)` and `is_default_fulfilment (bool)` under **Key fields**, and "Exactly one sales point may be `is_default_fulfilment`" under **Invariants** | documentation only | **High** — this is what the review read | §3 rewritten to the built schema; the rejected design kept as a labelled historical note |
| 2 | `DOMAIN_MODEL.md` §4 listed `is_sellable (bool — counts toward immediate availability)` under **Key fields** | documentation only | **High** | §4 rewritten; the three-questions table added |
| 3 | The BO computed a derived view variable named `is_sellable` | `AdminTsSalesPointsController.php`, `salespoints.tpl` | **Medium** — nothing persisted, but the name invites a column | renamed `sellable_by_type`; `sellable_eligible_now` added |
| 4 | ADR-034 and `P3_SALES_POINTS.md` said `suggestedCapabilities()` pre-fills the creation form; nothing called it | code vs documentation | **Medium** — documentation described absent behaviour | wired as an explicit client-side preset; ADR-034 amended |
| 5 | 24 Back Office strings had no FR/AR translation unit | translation catalogues | **Low** | all 26 (24 + 2 new) added; catalogues now 402 units each |

**No contradictory column was found in the database.** The schema was already
correct on all four questions.

---

## 4. Consequence for the corrective-migration decision

P3.5.2 specifies a corrective migration path *if the column exists*: version
0.4.1 / schema 4, an ADR documenting the destructive exception, a verified
backup, and proof no data depends on the column.

**The column does not exist**, so none of that applies. Creating schema 4 to
drop a column that was never there would add a migration that must be run,
verified and carried forever in exchange for nothing. The module remains
**0.4.0 / schema 3**.

What replaces it is enforcement: the absence is now asserted by tests 73, 76,
84 and 95 against `install.sql`, and watched at run time by four
schema-conformance diagnostics that read `SHOW COLUMNS` on the live database.
Tests cannot see a column added by hand after deployment; the diagnostics can.

---

## 5. Related

- [DECISIONS.md](DECISIONS.md) — ADR-040, and ADR-034/035/037/039
- [P3_5_TEST_BOUNDARY_AUDIT.md](P3_5_TEST_BOUNDARY_AUDIT.md)
- [P3_INTEGRITY_RULES.md](P3_INTEGRITY_RULES.md)
