# Domain Model — conceptual, P0

> **No tables are created in P0.** This document fixes vocabulary, responsibilities, relations,
> states and invariants so that P1+ implementation is mechanical rather than exploratory.
>
> **Implementation status (updated 2026-07-31, end of P2).**
> Implemented: **Cooperative** and the geography entities (Region, Province/Prefecture, City),
> which P0 had folded into the Cooperative record rather than modelling separately.
> Everything else remains conceptual.
>
> Two P2 decisions supersede text below:
> - **`default_ownership_model` is NOT a Cooperative field** (ADR-029). Ownership belongs to the
>   offer and, authoritatively, to the stock batch. The entry in §1 is superseded.
> - **`id_cm_cooperative` is not a foreign key.** It is implemented as the informational pair
>   `external_source` + `external_id`, with no database FK at all (ADR-025).
> - Geography is a first-class three-level hierarchy, not three columns on the cooperative
>   (ADR-024). See `P2_GEOGRAPHY.md`.
>
> Naming convention proposed for P1: tables `PREFIX_ts_<entity>`, ObjectModel classes
> `Ts<Entity>`, PSR-4 namespace `Twiza\Solidarity\`.

---

## Legend

- **V1** — required for the first release.
- **V1-min** — required, but only in a reduced form.
- **Deferred** — modelled now, built later.

---

## 1. Cooperative — *V1* — ✅ **implemented in P2** (see `P2_COOPERATIVES.md`)

**Responsibility.** The legal and commercial counterparty that supplies goods and receives
settlements. Distinct from the *editorial* cooperative already owned by `cooperativemaker`.

**Key fields.** `id_ts_cooperative`, `id_cm_cooperative` (nullable link to the editorial record in
`qb0j_cooperative`), `code` (unique, human-readable), `legal_name`, `ice` / `rc` (Moroccan
identifiers), `id_city`, `id_province`, `id_region`, `contact_phone`, `contact_email`, `iban`
(nullable), `default_ownership_model`, `settlement_period` (`monthly` | `on_delivery`),
`active`, `date_add`, `date_upd`. Multilingual: `public_name`, `short_description`.

**Relations.** 1–N `CooperativeProduct`, 1–N `StockBatch`, 1–N `CooperativeSettlement`,
0–1 editorial `Cooperative`, N–1 geography.

**States.** `draft → active → suspended → archived`. Never deleted.

**Invariants.**
- `code` is unique and immutable once a batch references the cooperative.
- A cooperative with any non-zero batch or unsettled line cannot be `archived`.
- Geography is mandatory (principle 5); a product's geography is *derived* from its cooperative,
  never stored on the product (principle 4).

> **Why not reuse `qb0j_cooperative`?** That table belongs to `cooperativemaker`, whose
> `sql/uninstall.sql` executes `DROP TABLE` on all three of its tables. Storing supply and
> settlement data there means an unrelated module uninstall destroys financial history. See
> ADR-004.

---

## 2. CooperativeProductOffer — *V1* — ✅ **implemented in P4** (see `P4_COOPERATIVE_PRODUCT_OFFERS.md`)

**Responsibility.** "Cooperative X can supply catalogue product P (optionally
combination C) on these acquisition, preparation and eligibility terms."

**Key fields** — as built, verified against `SHOW CREATE TABLE` on 2026-07-31:

`id_ts_cooperative_product_offer`, `code` (UNIQUE), `id_ts_cooperative`,
`id_product`, `id_product_attribute` (**0 = whole product**, never NULL),
`purchase_price` DECIMAL(20,6), `currency_iso` (MAD), `minimum_quantity`,
`maximum_quantity`, `preparation_days_min`, `preparation_days_max`,
`production_capacity_quantity`, `production_capacity_period`,
`default_supply_mode`, `status`, `eligibility_status`, `active`,
`notes_internal`, `created_at`, `updated_at`.
UNIQUE `(id_ts_cooperative, id_product, id_product_attribute)`.

Price changes are journalled append-only in `ts_offer_price_history`.

**Relations.** N–1 `Cooperative`, N–1 PrestaShop `Product`/`Combination`
(**no foreign key**), 1–N price-history rows. From P5: 1–N `StockBatch`.

**States.** `draft`, `pending_review`, `approved`, `suspended`, `archived` —
separate from eligibility (`unchecked`, `eligible`, `ineligible`, `expired`,
`blocked`).

**Invariants.**
- Unique on (`id_ts_cooperative`, `id_product`, `id_product_attribute`), with
  `0` — not NULL — for a product-level offer ([ADR-043](DECISIONS.md)).
- A combination must belong to its own product; a product with no combinations
  may only carry a product-level offer.
- `active = 1` requires approved **and** eligible **and** a price > 0 **and** an
  approved, verified, active cooperative **and** a resolvable product.
- **No quantity, no batch, no sales point, no storage location.**
- The selling price is **never** stored here (principle 2), and the acquisition
  price is internal ([ADR-051](DECISIONS.md)).
- Archived, never deleted; archiving forces `active = 0`.

> **Superseded P0 sketch.** The original model called this `CooperativeProduct`
> with `ownership_model`, `default_acquisition_price` and `lead_time_days`. As
> built: the entity is an **offer**, not a product ([ADR-042](DECISIONS.md));
> ownership is `default_supply_mode`, a default that P5 copies and freezes onto
> each batch ([ADR-045](DECISIONS.md)); and the lead time is a two-ended
> preparation window that is explicitly not a delivery promise
> ([ADR-048](DECISIONS.md)). The fields above are the schema.

---

## 2b. Original P0 sketch — CooperativeProduct

**Responsibility.** "Cooperative X can supply product P (combination C) at acquisition price A,
under ownership model M." The bridge between the national catalogue and a specific supplier.

**Key fields.** `id_ts_cooperative_product`, `id_ts_cooperative`, `id_product`,
`id_product_attribute` (0 = applies to the base product), `ownership_model`
(`consignment` | `purchased` | `made_to_order`), `default_acquisition_price` (DECIMAL(20,6)),
`currency` (MAD), `lead_time_days` (for `made_to_order` / replenishment), `min_order_qty`,
`active`.

**Relations.** N–1 `Cooperative`, N–1 PrestaShop `Product`/`Combination`, 1–N `StockBatch`.

**States.** `active` / `inactive`.

**Invariants.**
- Unique on (`id_ts_cooperative`, `id_product`, `id_product_attribute`).
- `default_acquisition_price` is a *default*; the authoritative price for a sale is always the one
  frozen on the `StockBatch` (principle 3 — price varies **between batches**, not just between
  cooperatives).
- The selling price is **never** stored here (principle 2).

---

## 3. SalesPoint — *V1* — ✅ **implemented in P3** (see `P3_SALES_POINTS.md`)

**Responsibility.** A physical place in TWIZA's network: where it is, what it is
equipped to do, and where things are stored inside it.

**Key fields** — as built, verified against `SHOW CREATE TABLE` on 2026-07-31:

`id_ts_sales_point`, `code` (UNIQUE), `point_type`, `legal_name`, `phone`,
`email`, `address_line1`, `address_line2`, `postal_code`, `id_ts_geo_region`,
`id_ts_geo_province`, `id_ts_geo_city`, `latitude`, `longitude`, `timezone`,
`can_sell_in_store`, `can_store_stock`, `can_fulfill_orders`,
`can_receive_stock`, `can_handle_pickup`, `can_handle_returns`, `status`,
`active`, `created_at`, `updated_at`. Multilingual (`ts_sales_point_lang`):
`name`, `short_description`, `customer_instructions`.

Opening hours are **relational rows** in `ts_sales_point_hours`, one per
(sales point, weekday) — not a field on this table.

**Relations.** 1–N `StorageLocation`, 1–N opening-hours rows. From later phases:
1–N `StockBatch` (through storage), 1–N `KioskDevice`, 1–N `OrderFulfillment`.

**States.** `draft`, `active`, `temporarily_closed`, `suspended`, `archived`.

**Invariants.**
- **Only a point whose status is `active` may carry `active = 1`.**
- `point_type` is **descriptive**. It grants nothing. What a point may do is
  decided by the six capability booleans, and by them alone (ADR-034, ADR-040).
- `can_fulfill_orders` and `can_receive_stock` each require `can_store_stock`.
- At least one capability must be enabled.
- **There is no default-fulfilment column.** The default sales point is the
  single configuration key `TS_DEFAULT_SALES_POINT_ID`, so "exactly one" is
  structural rather than an invariant anything has to maintain (ADR-039,
  ADR-040).
- There is **no delete**. A sales point is archived, and archiving always forces
  it inactive (ADR-036).
- A sales point is **not** a PrestaShop shop, **not** a `ps_store` row, and has
  no price list (ADR-002, ADR-033).

> **Superseded P0 sketch.** The original model proposed `opening_hours` as a
> JSON column, `is_default_fulfilment` as a boolean, and a three-value `type`
> that implied what a point could do. None of the three was built, and none is
> permitted: see ADR-034, ADR-037, ADR-039 and ADR-040 for why each was
> rejected. This note records the history — the fields above are the schema.

---

## 4. StorageLocation — *V1-min* — ✅ **implemented in P3** (see `P3_STORAGE_LOCATIONS.md`)

**Responsibility.** A named place inside a sales point where stock will live:
the sellable shelf, the receiving bay, the quarantine bin.

**Key fields** — as built, verified against `SHOW CREATE TABLE` on 2026-07-31:

`id_ts_storage_location`, `id_ts_sales_point`, `code` (UNIQUE within the point),
`location_type`, `active`, `position`, `created_at`, `updated_at`.
Multilingual (`ts_storage_location_lang`): `name`, `description`.

**No quantity, no product, no batch, no price** — and no `is_sellable` column.

**Relations.** N–1 `SalesPoint`. From P4: 1–N `StockBatch`.

**Invariants.**
- **Sellability is decided by `location_type` and nothing else** (ADR-035,
  ADR-040). Exactly one of the seven types — `sellable` — qualifies.
  `quarantine`, `damaged` and `returns` are declared **never** sellable, so a
  later phase cannot make them available by forgetting to check.
- A location may only exist under a point with `can_store_stock`.
- Every storage-capable sales point gets one `MAIN` location, type `sellable`,
  created **eagerly in the same transaction as the point** and exactly once
  (ADR-038). `MAIN` is a starting point, not a fixture: it may be renamed,
  deactivated, retyped or deleted once nothing references it.
- A location may be deleted only when nothing references it, re-checked inside
  the transaction under `SELECT … FOR UPDATE`.

**Three questions that are easy to conflate**, kept apart deliberately and
modelled by `SellableEligibility` (derived, never stored):

| Question | Answered by |
| --- | --- |
| Is this *kind* of place one where sellable stock may live? | `location_type` |
| Is this particular place in use? | `active` |
| Could sellable stock operationally live here *right now*? | type + location active + point active + point can store stock |
| Is there actually stock here? | **P4.** P3 stores no quantity at all. |

> **Warehouse is deliberately NOT a separate entity in V1.** A central warehouse
> is a `SalesPoint` whose capabilities include `can_store_stock` and
> `can_receive_stock` but not `can_sell_in_store`, holding non-`sellable`
> locations. See ADR-003. (The P0 sketch described this as "type `depot` with
> `is_sellable = 0` locations"; the capability set is what actually decides, and
> the location type is what actually governs sellability.)


---

## 5. StockBatch — *V1* — ✅ **implemented in P5** (see `P5_STOCK_BATCHES.md`)

**Responsibility.** A quantity of goods received under one cooperative offer,
with its economics **frozen at creation**.

**Key fields** — as built, verified against `SHOW CREATE TABLE` on 2026-08-01:

`id_ts_stock_batch`, `code` (UNIQUE), `id_ts_cooperative_product_offer`,
`id_ts_cooperative_snapshot`, `id_product_snapshot`,
`id_product_attribute_snapshot` (**0 = whole product**),
`purchase_price_snapshot` DECIMAL(20,6), `currency_iso_snapshot`,
`supply_mode_snapshot`, `supplier_lot_reference`, `production_date`,
`expiry_date`, `status`, `block_reason`, `notes_internal`,
`created_by_employee`, `created_at`, `updated_at`.

**There is NO quantity column.** The quantity of a batch is
`SUM(quantity_delta)` over its movements ([ADR-053](DECISIONS.md)).

**States.** `draft`, `open`, `blocked`, `closed`, `archived`. `depleted` is
derived from the balance and `available` needs P6/P7 — neither is stored.

**Invariants.**
- The six `*_snapshot` values are copied from the offer at creation and
  **never re-read** ([ADR-054](DECISIONS.md)).
- `purchase_price_snapshot > 0`, currency `MAD`.
- `expiry_date >= production_date` when both are present; both are real SQL
  NULL when absent, never `0000-00-00`.
- A batch holding stock cannot be archived.
- No delete: archiving keeps the batch and its movements.

> **Superseded P0 sketch.** The original model put `qty_received`,
> `qty_on_hand`, `qty_reserved`, `qty_sold`, `qty_returned` and
> `qty_written_off` on the batch. **None was built.** Mutable quantity columns
> are exactly what an append-only ledger exists to replace: every one of those
> figures is a query over `ts_stock_movement`. See ADR-053.

---

## 5b. Original P0 sketch — StockBatch

**Responsibility.** The atomic unit of owned stock. **The heart of the model.** Each batch freezes
one acquisition price for one quantity of one product from one cooperative at one location.

**Key fields.** `id_ts_stock_batch`, `batch_ref` (unique), `id_ts_cooperative`, `id_product`,
`id_product_attribute`, `id_ts_sales_point`, `id_ts_storage_location`, `ownership_model`,
`acquisition_price_ht` / `acquisition_price_ttc` (DECIMAL(20,6), **frozen at receiving**),
`qty_received`, `qty_on_hand`, `qty_reserved`, `qty_sold`, `qty_returned`, `qty_written_off`,
`received_at`, `expiry_date` (nullable), `production_date` (nullable), `id_ts_quality_inspection`,
`status`.

**Derived.** `qty_available = qty_on_hand − qty_reserved`.

**Relations.** N–1 `Cooperative`, N–1 `SalesPoint`, N–1 `StorageLocation`, 1–N `StockMovement`,
1–N `StockReservation`, 1–N `FulfillmentItem`, 1–N `SettlementItem`.

**States.** `pending_inspection → available → depleted`, plus `quarantined`, `rejected`, `expired`.

**Invariants.**
- `qty_on_hand ≥ 0` and `qty_reserved ≥ 0` and `qty_reserved ≤ qty_on_hand` — enforced by the
  ledger, verified under a row lock (`SELECT … FOR UPDATE`).
- `acquisition_price_*` is **immutable** after the batch leaves `pending_inspection`.
- A batch in `pending_inspection` or `quarantined` contributes **zero** availability.
- Every change to a quantity field MUST have a matching `StockMovement` row — the ledger is the
  audit trail, the batch columns are the running balance.
- `made_to_order` batches may legitimately be created with `qty_received = 0` and are produced
  against a `ReplenishmentRequest`.

---

## 6. StockMovement — *V1* — ✅ **implemented in P5** (see `P5_STOCK_LEDGER.md`)

**Responsibility.** One immutable entry in the append-only stock ledger.

**Key fields** — as built:

`id_ts_stock_movement`, `id_ts_stock_batch`, `id_ts_storage_location`,
`movement_type`, `quantity_delta` (**signed INT**), `idempotency_key`
(**UNIQUE**), `payload_fingerprint`, `correlation_key`, `reference_type`,
`reference_id`, `reference_line_id`, `reverses_movement_id`, `reason_code`,
`reason_note`, `actor_type`, `actor_id`, `occurred_at`, `created_at`.

**Invariants.**
- **Append-only**: no update, no ordinary delete, no Back Office edit
  ([ADR-053](DECISIONS.md)).
- `quantity_delta != 0`, and its sign must match its type
  ([ADR-055](DECISIONS.md)).
- `idempotency_key` is UNIQUE **in the schema**, so a retry cannot post twice
  ([ADR-057](DECISIONS.md)).
- An outflow is refused unless the balance, recomputed inside the transaction
  under a row lock, stays ≥ 0 ([ADR-058](DECISIONS.md)).
- A transfer writes two correlated movements summing to zero, within one sales
  point ([ADR-060](DECISIONS.md)).
- A mistake is corrected by a compensating movement, once only
  ([ADR-062](DECISIONS.md)).

---

## 6b. Original P0 sketch — StockMovement

**Responsibility.** Append-only ledger. Every quantity change in the system, with its cause.

**Key fields.** `id_ts_stock_movement`, `id_ts_stock_batch`, `type`, `quantity` (signed),
`qty_after` (balance snapshot), `id_order` (nullable), `id_order_detail` (nullable),
`id_ts_fulfillment_item` (nullable), `id_ts_reservation` (nullable), `id_employee` (nullable),
`reason_code`, `note`, `created_at`.

**Types.** `receipt`, `inspection_accept`, `inspection_reject`, `reserve`, `release`, `sale`,
`return`, `transfer_out`, `transfer_in`, `write_off`, `adjustment`, `expiry`.

**Invariants.**
- **Append-only.** No `UPDATE`, no `DELETE`, ever. Corrections are new `adjustment` rows.
- `SUM(quantity)` per batch must reconcile with the batch's balance columns. A reconciliation
  report is part of P18.
- Written inside the same transaction as the batch balance update.

---

## 7. StockReservation — *V1*

**Responsibility.** A temporary hold on batch quantity between "customer decided" and "order
created". This is what makes it safe to allocate stock *before* `quickorder` runs.

**Key fields.** `id_ts_reservation`, `token` (opaque, random, unguessable), `id_cart` (nullable —
unknown until the cart exists), `id_ts_stock_batch`, `id_product`, `id_product_attribute`,
`quantity`, `status`, `expires_at`, `id_order` (nullable, set on consumption), `channel`
(`web` | `kiosk` | `counter`), `id_ts_sales_point` (nullable), `created_at`.

**States.** `held → consumed` | `released` | `expired`.

**Invariants.**
- A `held` reservation always has a future `expires_at` (default 15 minutes, matching the
  15-minute window `quickorder` already uses for its pack cart rules).
- Transition `held → consumed` happens exactly once and only inside `actionValidateOrder`.
- Expired reservations are released by a garbage-collector; releasing is idempotent.
- Sum of `held` quantities per batch must equal `batch.qty_reserved`.

---

## 8. CartContext — *V1*

**Responsibility.** The per-cart metadata PrestaShop has nowhere to put: which channel, which
sales point, which kiosk session, which delivery promise the customer accepted.

**Key fields.** `id_ts_cart_context`, `id_cart` (unique, nullable until the cart exists),
`plan_token` (unique, the value handed to the front end), `channel`, `id_ts_sales_point`,
`id_ts_kiosk_device`, `id_ts_kiosk_session`, `delivery_mode` (`pickup_now` | `pickup_later` |
`ship`), `promised_delivery_min_days`, `promised_delivery_max_days`, `promise_accepted_at`,
`id_order` (nullable), `status`, `created_at`, `expires_at`.

**States.** `open → committed` | `abandoned` | `expired`.

**Invariants.**
- `plan_token` is server-generated, never derived from client input, and is the **only** thing the
  front end sends back (ADR-007).
- Once `status = committed`, `id_order` is set and the context is immutable.
- The accepted delivery promise is stored here **and** copied into `OrderFulfillment` so it
  survives cart cleanup (ADR-014).

---

## 9. CartItemPlan — *V1*

**Responsibility.** The per-line allocation decision: for this product and quantity, which batches
serve it immediately and which quantity is deferred.

**Key fields.** `id_ts_cart_item_plan`, `id_ts_cart_context`, `id_product`,
`id_product_attribute`, `quantity_requested`, `quantity_immediate`, `quantity_deferred`,
`allocation` (JSON: `[{id_batch, qty, acquisition_price, mode}]`), `id_ts_reservation`
(for the immediate part), `computed_at`.

**Relations.** N–1 `CartContext`, 1–N `StockReservation`.

**Invariants.**
- `quantity_immediate + quantity_deferred = quantity_requested`.
- Every entry in `allocation` with `mode = immediate` references a batch with a live reservation.
- A plan is **advisory until committed**; re-validated at `actionValidateOrder` before consumption.

---

## 10. OrderFulfillment — *V1*

**Responsibility.** One execution unit of a PrestaShop order: "these lines, from this sales point,
in this mode, on this schedule". A single order may have several.

**Key fields.** `id_ts_order_fulfillment`, `id_order`, `id_ts_sales_point`, `mode`
(`handover_now` | `pickup_later` | `ship` | `supply_then_ship`), `status`,
`promised_from`, `promised_to`, `handed_over_at`, `id_employee`, `channel`, `created_at`.

**States.** `planned → awaiting_supply → ready → handed_over` | `shipped` | `cancelled`.

**Relations.** N–1 PrestaShop `Order`, N–1 `SalesPoint`, 1–N `FulfillmentItem`,
0–1 `ReplenishmentRequest`.

**Invariants.**
- The PrestaShop `Order` is **never** split (principle 9 + ADR-010). Splitting happens here only.
- The union of all `FulfillmentItem` quantities per `id_order_detail` must equal that order
  detail's `product_quantity`.
- A fulfilment cannot reach `handed_over` while any of its items is unallocated.

---

## 11. FulfillmentItem — *V1*

**Responsibility.** The line that finally binds **`order_detail` ↔ `StockBatch`** — the answer to
"which cooperative's batch, at which acquisition cost, satisfied this sale?"

**Key fields.** `id_ts_fulfillment_item`, `id_ts_order_fulfillment`, `id_order_detail`,
`id_product`, `id_product_attribute`, `id_ts_stock_batch` (nullable while deferred),
`id_ts_cooperative`, `quantity`, `unit_sale_price_ttc` (copied from `order_detail`),
`unit_acquisition_price` (copied from the batch — **frozen**), `margin_amount` (derived),
`status`, `id_ts_settlement_item` (nullable).

**States.** `pending → allocated → delivered` | `returned` | `cancelled`.

**Invariants.**
- One `order_detail` may map to **several** `FulfillmentItem` rows — this is how a single order
  line is served from two different cooperatives, or split immediate/deferred (ADR-008, ADR-009).
- `unit_acquisition_price` is copied, never joined at read time: a batch price must not be able to
  retroactively change a settled margin.
- A `delivered` item is immutable except through a `returned` counterpart.

---

## 12. QualityInspection — *V1-min*

**Responsibility.** The gate between "goods physically arrived" and "goods are sellable".

**Key fields.** `id_ts_quality_inspection`, `id_ts_stock_batch`, `id_employee`, `inspected_at`,
`result` (`accepted` | `partially_accepted` | `rejected`), `qty_accepted`, `qty_rejected`,
`criteria` (JSON checklist), `note`, `photo_path` (nullable).

**Invariants.**
- No batch reaches `available` without an inspection record (even a trivial "accepted all" one).
- `qty_accepted + qty_rejected = qty_received`.
- V1-min = a fixed 4-item checklist; configurable criteria are deferred.

---

## 13. StockShipment — *V1-min*

**Responsibility.** Physical movement of batches between a cooperative and a sales point, or
between two sales points.

**Key fields.** `id_ts_stock_shipment`, `direction` (`inbound` | `transfer`), `id_ts_cooperative`
(nullable), `id_ts_sales_point_from` (nullable), `id_ts_sales_point_to`, `status`, `shipped_at`,
`received_at`, `carrier_note`, `lines` (1–N of product/qty).

**States.** `draft → in_transit → received` | `partially_received` | `cancelled`.

**Invariants.**
- Receiving a shipment is what *creates* `StockBatch` rows (inbound) or moves them (transfer).
- Transfers generate a paired `transfer_out` / `transfer_in` movement; totals must net to zero.

---

## 14. ReplenishmentRequest — *V1-min*

**Responsibility.** "Sales point S needs N units of product P" — generated by a deferred order
line or by a low-stock rule.

**Key fields.** `id_ts_replenishment_request`, `id_ts_sales_point`, `id_product`,
`id_product_attribute`, `quantity_requested`, `quantity_fulfilled`, `id_ts_cooperative`
(chosen supplier, nullable while unassigned), `id_ts_order_fulfillment` (nullable — the customer
demand that triggered it), `priority`, `needed_by`, `status`.

**States.** `open → assigned → in_transit → fulfilled` | `cancelled`.

**Invariants.**
- A request tied to a customer fulfilment cannot be cancelled while that fulfilment is live.
- Fulfilling a request resolves into a `StockShipment`.

---

## 15. CooperativeSettlement — *V1-min*

**Responsibility.** A periodic statement of what TWIZA owes a cooperative.

**Key fields.** `id_ts_settlement`, `id_ts_cooperative`, `period_from`, `period_to`,
`total_amount`, `total_lines`, `status`, `generated_at`, `paid_at`, `payment_reference`, `note`.

**States.** `draft → issued → paid` | `disputed` | `cancelled`.

**Invariants.**
- Only `delivered` fulfilment items enter a settlement (a reserved or shipped-but-undelivered item
  is not yet owed).
- Periods per cooperative must not overlap.
- An `issued` settlement is immutable; corrections are a new settlement with negative lines.
- `consignment` items are owed **on sale**; `purchased` items were owed **on receipt** and must be
  excluded from sale-time settlement (they belong to a purchase invoice instead).

---

## 16. SettlementItem — *V1-min*

**Responsibility.** One settled fulfilment line.

**Key fields.** `id_ts_settlement_item`, `id_ts_settlement`, `id_ts_fulfillment_item`,
`id_ts_stock_batch`, `quantity`, `unit_acquisition_price`, `line_amount`, `commission_amount`,
`net_amount`.

**Invariants.**
- A `FulfillmentItem` appears in **at most one** settlement (unique constraint) — this is the
  double-payment guard.
- A return after settlement produces a negative `SettlementItem` in the next period, never an edit.

---

## 17. KioskDevice — *V1*

**Responsibility.** A registered physical screen, bound to exactly one sales point.

**Key fields.** `id_ts_kiosk_device`, `code`, `label`, `id_ts_sales_point`, `role`
(`order_entry` | `display_wall`), `secret_hash` (hash of the pairing secret — **never** the secret
itself), `last_seen_at`, `ip_allowlist` (nullable), `active`.

**Invariants.**
- The device's sales point is decided **server-side** from the device identity; a kiosk request may
  never name its own sales point (privilege escalation guard).
- Secrets are stored hashed and are per-device — not one shared global token (this is the fix for
  the current shared `QUICKORDER_KIOSK_TOKEN` model, R10).
- `role = display_wall` devices are read-only and cannot create orders.

---

## 18. KioskSession — *V1*

**Responsibility.** One customer's interaction at a kiosk; the privacy boundary on a shared device.

**Key fields.** `id_ts_kiosk_session`, `id_ts_kiosk_device`, `session_token`, `started_at`,
`last_activity_at`, `ended_at`, `end_reason` (`completed` | `timeout` | `manual_reset`),
`id_cart` (nullable), `id_order` (nullable).

**States.** `active → completed` | `timed_out` | `reset`.

**Invariants.**
- Only **one** `active` session per device at a time; starting a new one force-ends the previous.
- Personal data (name, phone, address) is **never** persisted in the session — it is forwarded to
  `quickorder` and lives only in the resulting order (ADR-015).
- Idle timeout (default 90s) hard-clears the screen and releases reservations.
- After `completed`, the screen must show no customer identity beyond an order reference.

---

## 19. Badge — *Deferred (P16)*

**Responsibility.** A certification or distinction attached to a cooperative or a product
(`bio`, `women-led`, `fair-trade`, `geographic-indication`).

**Key fields.** `id_ts_badge`, `code`, `type`, `icon`, `requires_evidence` (bool), `active`;
multilingual `label`, `description`.

**Invariants.** A badge with `requires_evidence = 1` may only be displayed while a valid, unexpired
`BadgeEvidence` exists.

---

## 20. BadgeEvidence — *Deferred (P16)*

**Responsibility.** The document that justifies a badge.

**Key fields.** `id_ts_badge_evidence`, `id_ts_badge`, `id_ts_cooperative`, `id_product`
(nullable), `document_path`, `issuer`, `issued_at`, `expires_at`, `verified_by`, `verified_at`,
`status` (`pending` | `verified` | `expired` | `revoked`).

**Invariants.** Expiry is enforced at read time — an expired evidence silently hides its badge
rather than requiring a cron.

---

## Relationship overview

```
Cooperative ──1:N── CooperativeProduct ──N:1── Product/Combination (PrestaShop)
     │                      │
     │                      └──1:N── StockBatch ──N:1── StorageLocation ──N:1── SalesPoint
     │                                   │                                          │
     │                                   ├──1:N── StockMovement (append-only)       │
     │                                   ├──1:N── StockReservation                  │
     │                                   ├──0:1── QualityInspection                 │
     │                                   └──1:N── FulfillmentItem                   │
     │                                                  │                           │
     └──1:N── CooperativeSettlement ──1:N── SettlementItem                          │
                                                        │                           │
CartContext ──1:N── CartItemPlan ─ ─ ─(commit)─ ─ ─► OrderFulfillment ──────────────┘
     │                                                  │            ──N:1── Order (PrestaShop)
     ├──N:1── KioskSession ──N:1── KioskDevice ──N:1── SalesPoint
     │
     └──N:1── SalesPoint                            ReplenishmentRequest ──1:N── StockShipment
```

## V1 / deferred summary

| Entity | V1 | Note |
| --- | --- | --- |
| Cooperative | ✅ **done (P2)** | `ts_cooperative` + `_lang` |
| Geography: Region / Province / City | ✅ **done (P2)** | Not in the original P0 list; extracted from Cooperative |
| CooperativeProduct | ✅ | Core — P4 |
| SalesPoint, StorageLocation | ✅ | Warehouse folded into SalesPoint |
| StockBatch, StockMovement, StockReservation | ✅ | Core |
| CartContext, CartItemPlan | ✅ | The quick-order bridge |
| OrderFulfillment, FulfillmentItem | ✅ | Core |
| KioskDevice, KioskSession | ✅ | Ordering kiosk |
| QualityInspection | V1-min | Fixed checklist |
| StockShipment, ReplenishmentRequest | V1-min | Manual assignment |
| CooperativeSettlement, SettlementItem | V1-min | Consignment only |
| Badge, BadgeEvidence | ❌ | P16 |
| Fair-allocation policy | ❌ | P17 — needs real data first |

---

## Stock operations (P5.5)

Two ledger operations are **not** single movements, and the model says so
explicitly.

**Transfer.** One operation, two movements sharing a `correlation_key`. It is
created as a pair and corrected as a pair. Correcting it writes a second pair —
`correction_in` at the original source, `correction_out` at the original
destination — under a derived correlation key
`transfer-correction:<original>`, each side naming the original movement it
reverses. The original movements are never touched. A stored pair that is not
sound is refused, never half-corrected.

**Opening.** One operation per batch, for the batch's whole life. It declares
stock that already exists; it is not receiving, implies no availability, and
writes nothing to `stock_available`. Its provenance is one of three
reference/actor pairs — `opening`+`employee`, `migration`+`migration`,
`fixture`+`fixture` — and never `system`. The opening movement and the
`draft → open` transition are one transaction, so a batch is never open without
one.

Neither operation added a table or a column: both are expressed with the
existing `correlation_key`, `idempotency_key`, `payload_fingerprint`,
`reverses_movement_id`, `reference_type` and `actor_type` fields. Schema stays
at 5.

See [P5_5_TRANSFER_CORRECTION.md](P5_5_TRANSFER_CORRECTION.md) and
[P5_5_OPENING_BALANCE.md](P5_5_OPENING_BALANCE.md).

---

## Receiving (P6)

```
Cooperative ──< Shipment >── SalesPoint
                   │
                   ├──< ShipmentItem >── Offer          (what is expected)
                   │
                   └──< ReceivingSession                (one active at a time)
                            │
                            └──< ReceivingLine ── ShipmentItem
                                     │                  (what arrived)
                                     ├── QualityInspection
                                     │        └──< Finding
                                     │
                                     └── on commit ──> StockBatch ──> receipt_in
```

**Shipment.** An expectation and an arrival, never stock. Carries no
authoritative total: expected is the sum of its items, received is derived from
the lines of committed sessions.

**ShipmentItem.** Names an **offer**, not a product — the offer fixes the
economics the batch will freeze. Its lot and dates are what the cooperative
said it was sending.

**ReceivingSession.** One attempt to receive. Its `idempotency_key` is the
identity of the whole commit: every batch code and movement key is derived from
it. One active per shipment; several may be committed.

**ReceivingLine.** What was counted for one item in one session, and what was
decided about it. Holds the invariant
`accepted + quarantined + rejected = received`, with shortage and excess
derived. Its `*_snapshot` columns freeze what was on the goods that actually
arrived.

**QualityInspection.** One per line, with a decision that must describe the
line's quantities. **Finding** is a closed vocabulary of ten codes and four
severities; a critical one cannot sit alongside full acceptance.

**Dispositions.** `accepted` → an `open` batch in a sellable or general
location. `quarantined` → a `blocked` batch in a quarantine location.
`rejected` → nothing at all.

Neither the shipment, the session, the line nor the inspection is stock. Only a
committed session is, and then only its accepted and quarantined quantities.

---

## Availability (P7A)

```
                    ┌── AvailabilityPolicy V1 ──┐
                    │  sellable location only    │
AvailabilityQuery ──┤  open batch, not expired   ├──> AvailabilityResult
  product           │  active point that stores  │      status
  combination (0=all)                            │      physical_on_hand
  availability point  ← WHERE THE GOODS ARE      │      sellable_candidate
  origin region/city  ← WHERE THEY CAME FROM     │      breakdown + reasons
  requested quantity                             │      supply options
                    └── Clock (injected) ────────┘      policy version
```

**Not an entity.** Availability has no table and no identity. It is a question
asked of the ledger and an answer that is forgotten — the module's only read
model.

**Twelve named quantities, never one `available`.** `physical_on_hand` counts
every unit the ledger holds; `sellable_candidate` counts what policy V1 would
let a shop sell; and quarantined, display, damaged, returns, general,
receiving, blocked and expired each have their own figure.

**Two geographies, deliberately separate.** Origin is about the cooperative;
availability is about the storage location. There is no ambiguous `region_id`
(ADR-093).

**One decider (P7A.5).** `AvailabilityEligibilityPolicy` is the only place any
of this is decided — batch, location and sales-point eligibility, expiry,
product and combination matching, quantity classification, exclusion reasons
and sellable-candidate determination. It performs no query, holds no state,
mutates nothing and reads no clock; the evaluation date is passed in, so one
instant covers a whole request (ADR-098, ADR-100).

**`AvailabilityClassification`** is the verdict on one grouped row: the
quantity, whether it counts physically, whether it counts as sellable, its
bucket, its single reason and any warnings. Once the policy has spoken no
caller reinterprets the raw row — doing so is how a second policy starts.

**Two axes, deliberately not collapsed.** The *place* axis records where stock
physically is; the *disposition* axis records what may be done with it. Five
units of a blocked batch in a sellable location are sellable-location stock on
one and `excluded_other` on the other. Both total the same physical quantity.

**One quantity, one reason.** A quarantined, blocked, expired batch in a closed
sales point is reported once, under the first and most useful reason. Reporting
all four would make the exclusion totals add to four times the quantity.

**The summary is a compact view, not a second policy.** It may report less. It
may never report differently (ADR-099).

**Future supply sits beside stock, never inside it.** A made-to-order offer is
reported as `made_to_order`, never as availability, and a production capacity
is never read as a quantity (ADR-091).

**Every unit leaves with a reason**, and the breakdown reconciles back to the
physical total — the result says whether it does (ADR-089).

## Cart and order context (P8)

```
  Product + quantity          ┌── AvailabilityService (P7A canonical policy) ──┐
        │                     │                                                │
        ▼                     ▼                                                │
  CartPlanService ──► CartContext ──► CartItemPlan ──► PlanPayload ──► hash ────┘
        │                  │                                  │
        │                  │                                  ▼
        └──────────────────┴──────────────────────────► PlanToken (returned once)
                           │
   quickorder POST ────────┤
                           ▼
              actionValidateOrder ──► OrderAttachmentService ──► OrderContext
                                                │
                                                └──► AttachmentFailure (if refused)
```

**A context is not a reservation.** It records what a customer was *told* and
what they *asked for*. It holds nothing, and there is no column that could grow
into a holding (ADR-102).

**A plan is immutable.** Twenty-two canonical fields, one SHA-256 digest,
rebuilt and verified server-side at attachment. The client supplies only the
token, which says *which* plan to rebuild (ADR-103).

**A token names a plan and encodes nothing.** Thirty-two random bytes; only the
hash is stored (ADR-104).

**A context is consumed at most once**, and the database enforces it with two
unique keys rather than a PHP check that could race (ADR-105).

**An order outlives every failure of ours.** Attachment is bookkeeping; the
order is the business (ADR-106).

**Snapshots, not truth.** `quoted_sellable_candidate` means "there was this
much a moment ago". Fulfilment decisions must use the ledger, never a quote.

## Reservations and allocation (P9)

```
  CartContext + CartItemPlan
        │
        ▼
  ReservationService  ── under lock ──►  free_to_reserve = ledger − live allocations
        │                                        │
        ▼                                        ▼
  StockReservation ──► ReservationItem ──► BatchAllocation (batch, location, rank, reason)
        │
        ├─ active     holding, no order yet
        ├─ confirmed  an order owns it — STILL HOLDING
        └─ released / expired / cancelled / failed — holding nothing
```

**A reservation is not a movement.** It reduces what anybody else may reserve
and reduces nothing else: the ledger balance, the physical count and
`stock_available` are untouched (ADR-118).

**`consumed` is P10's word.** Declared so the vocabulary is stable, never
written by P9 — stock becomes consumed when it leaves the ledger.

**Four numbers, four meanings.** `physical_on_hand` (what the ledger holds),
`sellable_candidate` (what policy V1 permits), `actively_reserved` (what live
claims hold), `free_to_reserve` (what the next customer may take).

**Allocation is deterministic**: expiry ascending with no expiry last, then
batch age, then batch id, then location id — a total comparator, because
`usort` is not stable (ADR-122).

## P10 — Fulfillment

```
OrderContext ──1:1── OrderFulfillment ──1:n── FulfillmentItem ──1:n── FulfillmentAllocation
                            │                        │                        │
                    StockReservation          OrderDetail            BatchAllocation (source)
                     (confirmed)                                      Batch + StorageLocation
                                                                             │
                                                                        sale_out movement
```

- A **fulfillment** explains how an order is served. It holds no quantity.
- A **fulfillment item** is one order line, matched exactly on product,
  combination and quantity.
- A **fulfillment allocation** is which units, frozen at planning time. It is
  not a duplicate of `BatchAllocation`: that answers *what is held now*, this
  answers *what this order was planned against* (ADR-130).
- `consumed_quantity` on both is **derived** from the movements (ADR-128).
- One fulfillment per order context, one per reservation, one snapshot per
  source allocation, one item per order line — all enforced by unique indexes.

## P11 — Replenishment

```
ReplenishmentPolicy ──1:n── ReplenishmentNeed
   (product+combination+point)          │
                                        │ optional
ReplenishmentRequest ──1:n── ReplenishmentRequestItem ──0:1── CooperativeProductOffer
   (sales point)                        │                          (frozen terms)
                                        │
                              ReplenishmentShipmentLink ──── StockShipmentItem (P6)

StockShipmentItem ──0:1── ShipmentRemainderClosure   (append-only)
```

- A **policy** is a threshold. It names no cooperative and no price (ADR-141).
- A **need** is an immutable calculation with every input stored beside the
  answer (ADR-142).
- A **request** is a conversation, not a purchase (ADR-144).
- A **request item** freezes commercial terms at approval — evidence of what
  was agreed, not an amount owed (ADR-147).
- A **link** is what makes conversion idempotent at the database level.
- A **closure** is a person saying the rest is not coming (ADR-146).

Nothing here is stock.

## P11.5 — expected inbound, classified

```
StockShipment (P6) ──┬── expected_at ─┐
                     ├── shipped_at ──┼── ExpectedInboundAgePolicy ──► freshness
                     ├── arrived_at ──┤        (pure, injected date)      counts_as_supply
                     └── created_at ──┘                                  reason
                     ╌╌ updated_at ╌╌ audit display only, never an input
```

Freshness is a **derived classification**, not stored state. Nothing writes
it, so nothing can be edited into disagreeing with the dates it came from.

## Settlement (P12, closed in P12.5)

**SettlementPeriod** — a window and a status. `draft → open → calculating →
ready_for_review → approved → locked → archived`. Windows are half-open and may
not overlap while live; gaps are permitted.

**SettlementStatement** — what one cooperative is owed for one period in one
currency, enforced by a unique key rather than by convention. Immutable from
approval, fingerprinted by a SHA-256 payload hash that is NULL before approval
and never rewritten afterwards.

**SettlementLine** — one `sale_out` movement, priced from the batch snapshot.
UNIQUE on the movement **alone**, so one sale cannot be paid on two statements.

**SettlementAdjustment** — append-only. The amount is always positive; the type
carries the sign.

**SettlementPayment** — a record that somebody paid, elsewhere. Append-only,
idempotent on (statement, amount, reference), refused if it would exceed the
net. The statement's `payment_status` is derived from these rows and never
assigned.

Full detail: [P12_SETTLEMENT_POLICY.md](P12_SETTLEMENT_POLICY.md),
[P12_SETTLEMENT_PERIODS.md](P12_SETTLEMENT_PERIODS.md),
[P12_SETTLEMENT_STATEMENTS.md](P12_SETTLEMENT_STATEMENTS.md),
[P12_SETTLEMENT_LINES.md](P12_SETTLEMENT_LINES.md),
[P12_ADJUSTMENTS.md](P12_ADJUSTMENTS.md), [P12_PAYMENTS.md](P12_PAYMENTS.md).

## Reversal (P13)

**CancellationCase** — a decision record, not an action. Eight categories, each
naming a different point in the order's life. Approval freezes a payload hash
and unlocks an execution that is a separate step.

**ReturnAuthorization** — permission for a quantity to come back. Creates no
stock and no credit; expiry withdraws permission and touches no ledger.

**CustomerReturn / CustomerReturnItem** — goods physically arriving, against
the exact ALLOCATION they left on. Invariant:
`accepted + quarantined + damaged + rejected = returned`.

**ReturnInspection / ReturnInspectionFinding** — the judgement that decides
where units go. A critical finding cannot coexist with a sellable restock.

**SettlementReversal** — a credit against an original settlement line, priced
from that line, append-only, one per return movement, approved by an employee,
and settled on a DIFFERENT statement.

Full detail: [P13_CUSTOMER_RETURNS.md](P13_CUSTOMER_RETURNS.md),
[P13_RETURN_INSPECTION.md](P13_RETURN_INSPECTION.md),
[P13_APPROVED_STATEMENT_BOUNDARY.md](P13_APPROVED_STATEMENT_BOUNDARY.md).

## Coexistence (P14)

**CoexistenceMode** — four declared, one built. `observe` measures and changes
nothing; the other three are refused at runtime.

**ParityClassification** — eight ways two stock figures can relate, of which
five are divergences. Each carries the risk a customer would face: `oversell`,
`undersell`, or none.

**StockAvailableCoexistencePolicy** — who owns which number, and
`permitWrite()`, which is false in every mode.

**StockParitySnapshot** — what both systems said on one day, per row, per run.
Append-only, with no operator-facing delete.
