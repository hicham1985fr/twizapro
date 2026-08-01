# P4.5 — Nullable Persistence Audit

Module `twizasolidarity` 0.5.0 · schema 4 · audited 2026-07-31

Every optional numeric, decimal, date and text column in the module, with the
write path that produces it and whether that path preserves SQL `NULL`.

---

## 1. The failure this audits

PrestaShop's `Db::insert()` and `Db::update()` write **`''`** for a PHP `null`
unless `$null_values = true` is passed. The column type then silently coerces
that empty string:

| Column type | `''` becomes | Reads as |
|---|---|---|
| `INT` | `0` | a real quantity of zero |
| `DECIMAL` | `0.000000` | a real price of zero |
| `TIME` | `00:00:00` | **opens at midnight** |
| `DATE` | `0000-00-00` | an invalid date |
| `TEXT` | `''` | empty rather than absent |

Reproduced empirically on this database (scratch table, dropped afterwards):

```
row 1 (no flag): opens_at='00:00:00'  note=''    maxq='0'
row 2 (flag)   : opens_at=NULL        note=NULL  maxq=NULL
```

The `TIME` case is the dangerous one: a **closed** day would persist as opening
at midnight, and nothing downstream could tell that apart from a shop that
genuinely opens at 00:00.

---

## 2. The audit table

| Table | Column | Type | PHP input | Repository method | `$null_values` | Stored as | Test |
|---|---|---|---|---|---|---|---|
| `ts_offer_price_history` | `old_price` | DECIMAL(20,6) | `null` on the opening row | `OfferRepository::save()` | **yes** | `NULL` | 110, 133 |
| `ts_offer_price_history` | `reason` | VARCHAR | `null` when not given | `OfferRepository::save()` | **yes** | `NULL` | 133 |
| `ts_cooperative_product_offer` | `maximum_quantity` | INT | `null` when unbounded | `OfferRepository::save()` | **yes** | `NULL` | 133 |
| `ts_cooperative_product_offer` | `production_capacity_quantity` | INT | `null` when unknown | `OfferRepository::save()` | **yes** | `NULL` | 133 |
| `ts_cooperative_product_offer` | `production_capacity_period` | VARCHAR | `null` when unknown | `OfferRepository::save()` | **yes** | `NULL` | 133 |
| `ts_cooperative_product_offer` | `notes_internal` | TEXT | `null` when empty | `OfferRepository::save()` | **yes** | `NULL` | 133 |
| `ts_sales_point_hours` | `opens_at` | TIME | `null` on a closed day | `SalesPointRepository::writeHours()` | **yes** | `NULL` | 133 |
| `ts_sales_point_hours` | `closes_at` | TIME | `null` on a closed day | `SalesPointRepository::writeHours()` | **yes** | `NULL` | 133 |
| `ts_sales_point` | `id_ts_geo_province` | INT | `null` when not narrowed | `SalesPointRepository::save()` | **yes** | `NULL` | 133 |
| `ts_sales_point` | `id_ts_geo_city` | INT | `null` when not narrowed | `SalesPointRepository::save()` | **yes** | `NULL` | 133 |
| `ts_sales_point` | `latitude` / `longitude` | DECIMAL(10,7) | `null` when unmapped | `SalesPointRepository::save()` | **yes** | `NULL` | 133 |
| `ts_sales_point` | `legal_name`, `phone`, `email`, `address_line2`, `postal_code` | VARCHAR | `null` when blank | `SalesPointRepository::save()` | **yes** | `NULL` | 133 |
| `ts_sales_point_lang` | `short_description`, `customer_instructions` | TEXT | `null` when blank | `SalesPointRepository::writeTranslations()` | **yes** | `NULL` | — |
| `ts_storage_location_lang` | `description` | TEXT | `null` when blank | `SalesPointRepository::saveLocation()` | **yes** | `NULL` | — |
| `ts_cooperative` | `external_source` / `external_id` | VARCHAR / INT | `null` when unlinked | `CooperativeRepository::save()` | **yes** | `NULL` | 133 |
| `ts_cooperative` | `id_ts_geo_province`, `id_ts_geo_city`, `latitude`, `longitude`, and eight optional contact fields | mixed | `null` when blank | `CooperativeRepository::save()` | **yes** | `NULL` | 133 |
| `ts_cooperative_lang` | `short_description` | TEXT | `null` when blank | `CooperativeRepository::save()` | **yes** | `NULL` | — |
| `ts_geo_city` | `id_ts_geo_province`, `code`, `postal_code`, `latitude`, `longitude` | mixed | `null` when absent | `GeographyRepository::saveCity()` | **yes** | `NULL` | 133 |

**Result: every write path that can carry a NULL already passes the flag.** No
column in the module persists an intended NULL as a misleading zero.

### P5 additions — audited, both correct

| Table | Column | Type | `$null_values` | Stored as |
|---|---|---|---|---|
| `ts_stock_batch` | `production_date`, `expiry_date` | DATE | **yes** | `NULL`, never `0000-00-00` |
| `ts_stock_batch` | `supplier_lot_reference`, `block_reason`, `notes_internal`, `created_by_employee` | mixed | **yes** | `NULL` |
| `ts_stock_movement` | `correlation_key`, `reference_type`, `reference_id`, `reference_line_id`, `reverses_movement_id`, `reason_code`, `reason_note`, `actor_id` | mixed | **yes** | `NULL`, never `0` |

A `reference_id` of `0` would read as "row 0"; a `0000-00-00` expiry would read
as a real date. Both are reported by `stock_intended_null_as_zero`.


---

## 3. Writes that do NOT pass the flag, and why that is correct

| Write | Table | Why the flag is irrelevant |
|---|---|---|
| `CooperativeRepository::archive()`, `setActive()` | `ts_cooperative` | writes `status`, `active`, `updated_at` only — all `NOT NULL` |
| `OfferRepository::changeStatus()`, `setEligibility()`, `setActive()` | `ts_cooperative_product_offer` | writes `status`, `eligibility_status`, `active`, `updated_at` only |
| `SalesPointRepository::archive()`, `changeStatus()`, `setActive()` | `ts_sales_point` | same shape |
| `SalesPointRepository::saveLocation()` | `ts_storage_location` | the table has **no nullable column** |
| `GeographyRepository::saveRegion()`, `saveProvince()` | `ts_geo_region`, `ts_geo_province` | neither table has a nullable column |
| `GeographyRepository::writeTranslations()` | `*_lang` | an empty value is `continue`d before the insert, so no NULL is ever offered |

These are safe **today** because of what those tables contain. A nullable
column added to any of them later would need the flag, which is why test 133
asserts the payload writes by name rather than trusting a blanket rule.

---

## 4. Intentional sentinels — deliberately NOT changed

| Value | Meaning | Why it is not a lost NULL |
|---|---|---|
| `ts_cooperative_product_offer.id_product_attribute = 0` | the offer covers the whole product | `NOT NULL DEFAULT 0`. MariaDB treats NULLs as distinct in a UNIQUE index, so NULL here would permit unlimited duplicate general offers ([ADR-043](DECISIONS.md)) |
| `ts_offer_price_history.changed_by_employee = 0` | a CLI, migration or system change | employee ids start at 1, so 0 cannot collide with a real employee. Exposed as `OfferRepository::ACTOR_SYSTEM` |
| `id_ts_geo_province = 0` / `id_ts_geo_city = 0` **on input** | "not narrowed" | normalised to `NULL` before storage; the `0` exists only in the form payload |

The lost-NULL diagnostic (`offer_intended_null_stored_as_zero`) checks
`maximum_quantity`, `production_capacity_quantity` and closed days carrying
times — and deliberately does **not** check `id_product_attribute`.

---

## 5. Run-time guard

`offer_intended_null_stored_as_zero` reports, on the health page:

- an offer with `maximum_quantity = 0` — impossible legitimately, since the
  minimum is at least 1;
- an offer with `production_capacity_quantity = 0` — validation refuses a
  capacity below 1, so a stored 0 can only be a lost NULL;
- a row in `ts_sales_point_hours` marked closed that still carries times.

A test cannot see a value inserted by hand after deployment. This can.

---

## 6. Related

- [P4_5_PRICE_HISTORY_IMMUTABILITY.md](P4_5_PRICE_HISTORY_IMMUTABILITY.md)
- [P4_PRICING.md](P4_PRICING.md)
- [DECISIONS.md](DECISIONS.md) — ADR-043, ADR-052
