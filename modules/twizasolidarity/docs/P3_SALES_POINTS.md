# P3 — Sales Points

Module `twizasolidarity` 0.4.0 · schema 3 · 2026-07-31

A **sales point** is a physical place that belongs to TWIZA's operation: a shop,
a depot, a pickup counter, or something that is several of those at once. P3
creates the entity, its administration screen and its integrity rules. It does
**not** give it stock, products, cooperatives or orders — those belong to later
phases.

---

## 1. What a sales point is, and is not

It is **not** a PrestaShop `ps_store` row and **not** a Multistore `ps_shop`.
`ts_sales_point` carries no `id_shop` and no `id_store`, and nothing in P3 reads
or writes either core table. The reasoning is in [ADR-033](DECISIONS.md).

The distinguishing question is not *what is this place called* but *what is it
allowed to do*. That is the whole design, and it is why the type and the
capabilities are separate columns.

---

## 2. Type — descriptive only

| Value | Label (fr / ar / en) |
|---|---|
| `shop` | Boutique / متجر / Shop |
| `depot` | Dépôt / مستودع / Depot |
| `pickup_point` | Point de retrait / نقطة استلام / Pickup point |
| `hybrid` | Hybride / مختلط / Hybrid |

The type is a **label for a human reading a list**. Nothing branches on it. A
test asserts that no file outside `PointType` compares the type to decide
behaviour, so the rule cannot erode quietly.

`PointType::suggestedCapabilities()` is a **form preset**: on the create form, a
button ticks the boxes a human would typically expect for the chosen type. The
administrator sees the result and submits it, and the save path reads only the
submitted checkboxes. Removing the button would change nothing about what any
sales point is allowed to do.

---

## 3. Capabilities — the part that decides

Six explicit booleans. These are the **stable contract** later phases read.

| Capability | Column | Means |
|---|---|---|
| Sell in store | `can_sell_in_store` | serves customers over the counter |
| Store stock | `can_store_stock` | may hold stock, and therefore may have storage locations |
| Fulfil orders | `can_fulfill_orders` | may pick and pack an order |
| Receive stock | `can_receive_stock` | may take an inbound delivery |
| Handle pickup | `can_handle_pickup` | may hand an order to a customer |
| Handle returns | `can_handle_returns` | may accept a returned item |

Two rules bind the set:

1. **At least one capability must be enabled.** A point that can do nothing is
   not a sales point.
2. **`can_fulfill_orders` and `can_receive_stock` each require
   `can_store_stock`.** A point cannot pick from, or receive into, stock it does
   not hold.

Withdrawing `can_store_stock` from a point that fulfils or receives is refused,
and `Capabilities::dependantsLeftDangling()` names exactly which capabilities the
change would break, so the message can say what to fix.

See [ADR-034](DECISIONS.md).

---

## 4. Status and the activation invariant

| Status | Meaning | May be active |
|---|---|---|
| `draft` | being prepared, not operational | no |
| `active` | operational | **yes** |
| `temporarily_closed` | closed for a known period | no |
| `suspended` | stopped pending a decision | no |
| `archived` | withdrawn from the operation | no |

**The invariant: only a point whose status is `active` may carry `active = 1`.**
It is enforced in the validator, in `setActive()`, and reported by the health
page — three places, because a half-applied update is exactly the failure this
guards against.

Permitted transitions are explicit (`SalesPointStatus::transitions()`). Notably
`archived → draft` is allowed and `archived → active` is not: a returning point
is re-checked and re-activated deliberately, in two steps.

---

## 5. Archiving — there is no delete

The Back Office offers **no delete control for a sales point**, and
`SalesPointRepository` **exposes no delete method**. Removal is `archive()`,
which sets the status to `archived` and **always** forces `active = 0` in the
same statement.

A point that is the configured default fulfilment point cannot be archived or
deactivated until the default is moved. See [ADR-036](DECISIONS.md) and
[ADR-039](DECISIONS.md).

---

## 6. Geography

Every sales point requires a **region**, and may narrow it with a province and a
city. The chain must be consistent: the province must belong to the chosen
region, the city must belong to the chosen region, and if both are set the city
must belong to the chosen province. Each is a separate, separately-worded
refusal.

Geography deletion is guarded in the other direction too: a region, province or
city that a sales point references cannot be deleted. `regionUsage()`,
`provinceUsage()` and `cityUsage()` each now return a `sales_points` count, and
the deletion is reported as `blocked_in_use` with that count rather than
cascading. There are no database foreign keys anywhere in this module
([ADR-031](DECISIONS.md)).

Latitude and longitude are optional and validated for range.

---

## 7. Contact and locale

`legal_name`, `phone`, `email`, two address lines and a postal code are all
optional; the email is format-checked when supplied. `timezone` defaults to
`Africa/Casablanca` and must be a recognised identifier — it is checked against
`timezone_identifiers_list()`, not a regular expression.

Translated per language: `name` (required in the store default language),
`short_description`, and `customer_instructions`.

---

## 8. Schema

`ts_sales_point` — `UNIQUE (code)`; indexed on region, province, city, status,
active, type, `can_store_stock` and `can_fulfill_orders`, because those are the
columns P4 and P5 will filter on.

`ts_sales_point_lang` — `PRIMARY KEY (id_ts_sales_point, id_lang)`.

Full definitions in [P3_MIGRATION.md](P3_MIGRATION.md).

---

## 9. What P3 deliberately does not contain

No quantity, no stock level, no product, no cooperative, no batch, no price, no
ownership mode, no order. `SalesPointValidator::forbiddenFields()` rejects such a
key if a form ever posts one, and a test asserts no such column exists in any of
the five P3 tables.

No hook is registered. No front controller and no front-office template exist.
The module remains Back Office only.

---

## 10. Related

- [P3_STORAGE_LOCATIONS.md](P3_STORAGE_LOCATIONS.md)
- [P3_OPENING_HOURS.md](P3_OPENING_HOURS.md)
- [P3_MIGRATION.md](P3_MIGRATION.md)
- [P3_INTEGRITY_RULES.md](P3_INTEGRITY_RULES.md)
- [DECISIONS.md](DECISIONS.md) — ADR-033 to ADR-039
