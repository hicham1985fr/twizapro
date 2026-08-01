# P3 — Storage Locations

Module `twizasolidarity` 0.4.0 · schema 3 · 2026-07-31

A **storage location** is a named place *inside* a sales point where stock will
live: the sellable shelf, the receiving bay, the quarantine bin. P3 creates the
place and its purpose. **It holds no quantity.**

---

## 1. Scope

`ts_storage_location` describes a place and nothing else:

| Column | Purpose |
|---|---|
| `id_ts_sales_point` | the point it belongs to |
| `code` | unique **within that point** |
| `location_type` | what the place is for — see §3 |
| `active` | whether it is in use |
| `position` | display order |
| `created_at` / `updated_at` | timestamps |

Plus translated `name` (required in the store default language) and
`description`.

**No quantity, no product, no batch, no reservation, no price.**
`SalesPointValidator::forbiddenFields()` rejects a posted `quantity`,
`stock_level`, `id_product`, `id_ts_cooperative` or `batch` key outright, and a
test asserts no such column exists. The reasoning is in
[ADR-035](DECISIONS.md): a quantity column with no product, no unit and no
movement history would be wrong the day it was added, and would be read by
something before P4 defined what it means.

---

## 2. A location belongs to a storage-capable point

A storage location may only exist under a sales point with `can_store_stock`
enabled. The validator refuses otherwise, with the message *"This sales point
cannot store stock, so it cannot have storage locations."*

A **new active** location may not be attached to an **archived** point. Existing
locations under a point that is later archived are left alone — they are reported
by the health page, not silently changed.

---

## 3. Location types, and what may be sold

| Type | Label (fr / ar) | Sellable |
|---|---|---|
| `sellable` | Stock vendable / مخزون قابل للبيع | **yes** |
| `receiving` | Zone de réception / منطقة الاستلام | no |
| `quarantine` | Quarantaine / الحجر | **never** |
| `damaged` | Marchandise endommagée / بضاعة تالفة | **never** |
| `display` | Exposition / صالة عرض | no |
| `returns` | Retours / المرتجعات | **never** |
| `general` | Stockage général / تخزين عام | no |

**Only `sellable` is sellable.** `LocationType::sellableTypes()` returns exactly
one entry.

Three types are additionally listed by `neverSellableTypes()` — `quarantine`,
`damaged`, `returns`. The distinction matters: `receiving`, `display` and
`general` are *not sellable today* and a later phase could reasonably decide
otherwise; `quarantine`, `damaged` and `returns` are **never** sellable and a
later phase must not. Stating it as data rather than as a comment means P4 cannot
make quarantined stock available by forgetting to check.

**There is no `is_sellable` column, and there must never be one**
([ADR-040](DECISIONS.md)). `location_type` is the single authoritative source.

### Four questions that are easy to conflate

| Question | Answered by | Where it lives |
|---|---|---|
| Is this *kind* of place sellable? | `LocationType::isSellable()` | `location_type` |
| Is this particular place in use? | the `active` flag | `ts_storage_location.active` |
| Could sellable stock live here **right now**? | `SellableEligibility::isEligible()` | **derived** — never stored |
| Is there actually stock here? | **P4** | nothing in P3 stores a quantity |

`SellableEligibility` requires all four of: the type is `sellable`, the location
is active, its sales point is active, and its sales point can store stock. It
returns *every* failing reason rather than the first, so the operator sees the
whole gap. It is recomputed on every read and never written back — caching it
into a column would create the second representation ADR-040 forbids.

The Back Office shows both, under names that cannot be mistaken for columns:
`sellable_by_type` and `sellable_eligible_now`.

---

## 4. The MAIN location

When a sales point is saved with `can_store_stock` enabled, a single default
location is created **in the same transaction as the point**:

- code `MAIN`, type `sellable`, active
- named `Stock principal` (fr), `المخزون الرئيسي` (ar), `Main stock` (en)

Creation is **idempotent**. `ensureMainLocation()` looks the location up by
(sales point, code) and returns early if it exists, so re-saving a point does not
create a second one and does not resurrect a `MAIN` that was deliberately removed
or renamed. `UNIQUE (id_ts_sales_point, code)` backs the rule in the schema.

The check runs on **every** save, so a point created without `can_store_stock`
and granted it later gets its `MAIN` on that save.

`MAIN` is a starting point, not a fixture: it can be renamed, deactivated,
retyped, or deleted once nothing references it. Nothing treats the code as
special after creation. See [ADR-038](DECISIONS.md).

---

## 5. Deletion — the only one in P3

An **unused** storage location may be deleted. This is the single deletion the
module offers, and it is guarded on four fronts:

1. **POST only** — a GET cannot reach it.
2. **The `delete` permission** on the tab, checked separately from `edit`.
3. **An explicit confirmation token** (`confirm_delete=1`).
4. **Usage re-checked inside the transaction**, under
   `SELECT … FOR UPDATE`, so a reference created between the check and the
   delete cannot be missed.

The outcome is a `DeletionOutcome`, not a boolean: `deleted`, `blocked_in_use`
(with the blocking counts), `not_found`, or `failed`.

`locationUsage()` is the **single registration point** where later phases add
their reference counts. **P5 registered `stock_movements`**: a location the
ledger has ever touched can no longer be deleted — **even at a zero balance** —
because the movements name it, and removing it would make that history
unreadable. Verified live: deletion returned `blocked_in_use` with
`{"stock_movements":1}`.

> The locking read uses `executeS()`, not `getValue()`. PrestaShop appends
> `LIMIT 1` to `getValue()` and `getRow()`, which is a syntax error after
> `FOR UPDATE` — the defect found and fixed in P2.5.

---

## 6. Codes

`^[A-Z0-9][A-Z0-9_-]{1,31}$` — 2 to 32 characters, uppercase letters, digits,
dash or underscore, starting with a letter or digit.

Unique **within the sales point**, not globally: two points may each have a
`QUAR`. Enforced by `UNIQUE (id_ts_sales_point, code)` and re-checked in the
validator so the message is readable rather than a driver error.

---

## 7. Related

- [P3_SALES_POINTS.md](P3_SALES_POINTS.md)
- [P3_INTEGRITY_RULES.md](P3_INTEGRITY_RULES.md)
- [DECISIONS.md](DECISIONS.md) — ADR-035, ADR-038

---

## Location type and sellability (P7A)

The location type finally does the work it was defined for. Availability policy
V1 counts stock as sellable **only** in a location of type `sellable`:

| Type | Sellable in V1 | Reported as |
| --- | --- | --- |
| `sellable` | ✅ | counted |
| `general` | ❌ | `location_general_non_sellable` |
| `display` | ❌ | `location_display` |
| `receiving` | ❌ | `location_receiving` |
| `quarantine` | ❌ | `location_quarantine` |
| `damaged` | ❌ | `location_damaged` |
| `returns` | ❌ | `location_returns` |

`LocationType::neverSellableTypes()` — quarantine, damaged, returns — remains
the hard floor asserted by the test suite. Policy V1 is stricter still, and
excludes `general` and `display` as well (ADR-088).

The location must also be **active**, and its sales point active and able to
store stock, or the quantity is excluded under `location_inactive`,
`sales_point_inactive` or `sales_point_without_storage_capability`.
