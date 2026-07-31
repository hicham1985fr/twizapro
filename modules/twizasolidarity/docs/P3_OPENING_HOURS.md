# P3 — Opening Hours

Module `twizasolidarity` 0.4.0 · schema 3 · 2026-07-31

Basic weekly opening hours for a sales point. **One interval per weekday.**

---

## 1. The model

`ts_sales_point_hours`, one row per (sales point, weekday):

| Column | Purpose |
|---|---|
| `id_ts_sales_point` | the point |
| `weekday` | **ISO**: 1 = Monday … 7 = Sunday |
| `opens_at` / `closes_at` | `TIME`, both NULL when closed |
| `is_closed` | the day is a closed day |
| `position` | display order |

`UNIQUE (id_ts_sales_point, weekday)` — the database refuses a second interval
on the same day, so no code path can create one. See [ADR-037](DECISIONS.md).

**These rows are the only authoritative schedule** ([ADR-040](DECISIONS.md)).
There is no `opening_hours` JSON column, on this table or any other, and none
may be added. JSON is legitimate as form input, as an API or view payload, and
in test fixtures — never as the stored schedule. `opens_at` and `closes_at` are
`TIME` columns, so they cannot hold a document even by accident, and the
`schema_hours_json_column` diagnostic reports any JSON or TEXT column that
appears on the hours table.

A sales point with no hours rows at all is valid. Hours are optional
information; nothing in P3, P4 or P5 computes against them.

---

## 2. Validation rules

`OpeningHours::validateRow()` refuses each of these, with its own message:

| Refused | Why |
|---|---|
| weekday outside 1–7 | there is no day 0 and no day 8 |
| `is_closed = 1` with a time set | a closed day has no hours; storing both is a contradiction someone will later read the wrong way |
| open day missing either time | an interval needs both ends |
| a time that is not `HH:MM` | includes `25:00`, which `strtotime` would otherwise accept as tomorrow |
| `closes_at` ≤ `opens_at` | a zero-length day is refused, and so is an overnight interval — which in a one-row-per-day model would mean "closes yesterday" |

`validateWeek()` applies the above to every row **and** refuses a second row for
a day already present, so the unique index is never reached with a duplicate.

---

## 3. Labels

Weekday labels are translated in the FR and AR catalogues (`Monday` → `Lundi` /
`الاثنين`, and so on). The stored value is always the ISO number; the label is a
presentation concern.

---

## 4. Known limitation

A shop that closes at midday is currently recorded as **one continuous
interval** — the model cannot express `09:00–13:00, 15:00–19:00`.

This is a deliberate, documented limitation rather than an oversight. Nothing
reads these values yet, and adding split intervals later is an **additive**
change: drop the unique index, keep the `position` column that is already there.
Building the multi-interval form now would mean a validator and a UI that
nothing exercises.

---

## 5. Related

- [P3_SALES_POINTS.md](P3_SALES_POINTS.md)
- [DECISIONS.md](DECISIONS.md) — ADR-037
