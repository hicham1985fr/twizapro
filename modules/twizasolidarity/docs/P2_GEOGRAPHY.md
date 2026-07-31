# P2 — Geography

> Region → Province/Prefecture → City. Reference data only: no map, no
> geocoding, no external API.

---

## 1. The hierarchy

```
Region  (12 seeded, ISO 3166-2:MA codes)
  └── Province | Prefecture   (added by hand; optional level)
        └── City             (region required, province optional)
```

A **city always belongs to a region**. Its **province is optional** in V1,
because real cooperative addresses often give a city without a clean province,
and forcing the level would push operators into inventing data (ADR-024).

When a province *is* set, it must belong to the **same region** as the city.
That is the invariant that stops the hierarchy from silently contradicting
itself, and it is enforced in three places: the domain validator, the admin
controller, and a standing integrity check.

## 2. Tables

| Table | Purpose |
| --- | --- |
| `<prefix>ts_geo_region` | code, active, position, timestamps |
| `<prefix>ts_geo_region_lang` | `name` per `id_lang` |
| `<prefix>ts_geo_province` | region, code, `area_type`, active, position |
| `<prefix>ts_geo_province_lang` | `name` per `id_lang` |
| `<prefix>ts_geo_city` | region, optional province, code, postal code, lat/lng, active, position |
| `<prefix>ts_geo_city_lang` | `name` per `id_lang` |

All InnoDB, `utf8mb4`, created with `CREATE TABLE IF NOT EXISTS` from the
`PREFIX_` placeholder. **No foreign key constraints and no `ON DELETE CASCADE`
anywhere** — referential integrity is enforced in the application and reported by
diagnostics, so that no delete can ever cascade into business data.

### Province versus prefecture

Morocco distinguishes a *province* (largely rural) from a *préfecture* (largely
urban), but both sit at the same level under a region. They therefore share one
table and are told apart by `area_type` (`province` | `prefecture`) rather than
by two near-identical entities.

`area_type` is a `VARCHAR(16)`, not a SQL `ENUM`: extending an `ENUM` requires an
`ALTER TABLE`, and this project's migrations are additive-only.

## 3. Codes

Every region and province carries a **stable `code`**, unique, uppercase,
matching `/^[A-Z0-9][A-Z0-9_-]{1,31}$/`. A city's code is optional.

Codes never encode a database id. This is what lets a region be renamed,
reordered, deactivated or re-seeded without breaking anything that references it,
and it is why the seeder can be re-run safely.

## 4. Seeded reference data

**Exactly the 12 Moroccan regions** (2015 territorial reform), with official
ISO 3166-2:MA codes:

| Code | French | Arabic |
| --- | --- | --- |
| MA-01 | Tanger-Tétouan-Al Hoceïma | طنجة تطوان الحسيمة |
| MA-02 | L'Oriental | الشرق |
| MA-03 | Fès-Meknès | فاس مكناس |
| MA-04 | Rabat-Salé-Kénitra | الرباط سلا القنيطرة |
| MA-05 | Béni Mellal-Khénifra | بني ملال خنيفرة |
| MA-06 | Casablanca-Settat | الدار البيضاء سطات |
| MA-07 | Marrakech-Safi | مراكش آسفي |
| MA-08 | Drâa-Tafilalet | درعة تافيلالت |
| MA-09 | Souss-Massa | سوس ماسة |
| MA-10 | Guelmim-Oued Noun | كلميم واد نون |
| MA-11 | Laâyoune-Sakia El Hamra | العيون الساقية الحمراء |
| MA-12 | Dakhla-Oued Ed-Dahab | الداخلة وادي الذهب |

Provinces, prefectures and cities are **not** seeded (ADR-028). Morocco has ~75
provinces and prefectures and well over a thousand localities; hand-typing them
into a migration would embed unreviewed data that is then awkward to correct.
They are added from the back office as the business actually needs them, and
**their completeness is explicitly not a P2 acceptance criterion**.

### Seeder idempotency

A region whose `code` already exists is **skipped entirely** — never updated.
A name an administrator has corrected therefore survives every reinstall and
every re-run of the migration. Verified live: running the upgrade a second time
left the count at 12 and changed no row.

## 5. Deletion policy

**Guarded deletion (ADR-030, refining ADR-026).** A geography record may be
permanently deleted **only** when nothing references it. A referenced record can
still only be disabled, and the **12 seeded regions can never be deleted at all**.

The admin screen shows, for every row, how many records still reference it
(cooperatives, provinces, cities). The delete button renders **only** for a row
with zero usages, and for regions only when the code is not seeded — so the
common case never reaches a refusal.

Disabling a referenced row is **allowed** — sometimes that is exactly what you
want during a reorganisation — but it produces a warning, and the standing check
*"Active cooperatives sitting on disabled geography"* keeps reporting it until it
is resolved.

The repository re-checks usage **inside the deletion transaction** under
`SELECT … FOR UPDATE`, so a record cannot be deleted in the window between an
operator reading the screen and clicking the button. Translations and the row go
in that same transaction, so orphan translations cannot exist. Deletion reports
four distinct outcomes — deleted, blocked_in_use, not_found, protected_seed — and
requires POST, the delete permission and an explicit confirmation.

Deleting a **referenced** record is not offered because a region referenced by a
cooperative — which from P5 will be referenced by stock batches and from P12 by
settlements — cannot be removed without either orphaning that chain or cascading
into it. Neither is acceptable. Deleting an **unreferenced** record breaks no
chain, which is why P2.5 permits exactly that and nothing more.

## 6. Coordinates

`latitude` and `longitude` are `DECIMAL(10,7)`, optional on cities and
cooperatives. They must be supplied **as a pair** and must fall in range
(±90 / ±180). A lone coordinate is refused.

There is **no map widget and no geocoding**. Nothing in this module contacts an
external service.

## 7. Translations

Each level has its own `_lang` table with a `name` column.

- The **store default language** name is **required**.
- Other languages are optional; a blank value is not stored, so the display falls
  back rather than showing an empty string.
- Saving rewrites the translation rows for that one record, scoped by its primary
  key.

## 8. Back-office screen

**TWIZA Solidarité → Géographie** (`AdminTsGeography`), with its own employee
permissions.

Three panels — regions, provinces/prefectures, cities — each with a listing and
an inline add/edit form. Provinces and cities can be filtered by region. Every
write action is POST-only, permission-checked and CSRF-protected by the standard
admin token.

The controller contains **no SQL**: every read and write goes through
`GeographyRepository`, which the test suite enforces.

## 9. Known limitations

- Only regions are seeded. Provinces and cities start empty by design.
- There is no bulk import. Adding many cities is manual — acceptable while the
  network is small, and worth revisiting if it grows.
- Position ordering is manual (an integer), with no drag-and-drop.
- The city → province link is optional, so a city can sit directly under a region.
  That is intentional, and the integrity checks treat it as normal, not as a gap.
