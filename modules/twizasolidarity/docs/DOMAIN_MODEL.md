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

## 2. CooperativeProduct (Cooperative offer) — *V1*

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

> **As built, P3 corrected three things in the sketch below.**
>
> - `opening_hours` is **not** a JSON column. It is `ts_sales_point_hours`, one
>   row per (point, weekday), validated — a JSON blob cannot be checked
>   ([ADR-037](DECISIONS.md)).
> - `is_default_fulfilment` is **not** a column. The default lives in the single
>   configuration key `TS_DEFAULT_SALES_POINT_ID`, so "exactly one" is structural
>   rather than an invariant to enforce ([ADR-039](DECISIONS.md)).
> - `type` does **not** decide anything. It is descriptive; six explicit
>   capabilities (`can_sell_in_store`, `can_store_stock`, `can_fulfill_orders`,
>   `can_receive_stock`, `can_handle_pickup`, `can_handle_returns`) are what later
>   phases read ([ADR-034](DECISIONS.md)). A fourth type, `hybrid`, was added.
>
> Status is five-valued (`draft`, `active`, `temporarily_closed`, `suspended`,
> `archived`), not two. Only `active` may carry `active = 1`. There is no delete:
> a sales point is archived ([ADR-036](DECISIONS.md)).

### Original sketch (P0)

**Responsibility.** A physical regional location that holds stock, serves walk-in customers and
acts as a fulfilment node.

**Key fields.** `id_ts_sales_point`, `code`, `id_city`, `id_province`, `id_region`, `address`,
`latitude`, `longitude`, `phone`, `opening_hours` (JSON), `type` (`shop` | `depot` |
`pickup_point`), `is_default_fulfilment` (bool), `active`. Multilingual: `name`, `directions`.

**Relations.** 1–N `StorageLocation`, 1–N `StockBatch` (through storage), 1–N `KioskDevice`,
1–N `OrderFulfillment`.

**States.** `active` / `closed`.

**Invariants.**
- Exactly one sales point may be `is_default_fulfilment` (the online-order origin).
- A sales point with non-zero stock cannot be `closed` without a transfer or write-off.
- A sales point is **not** a PrestaShop shop and has no price list (see ADR-002).

---

## 4. StorageLocation — *V1-min* — ✅ **implemented in P3** (see `P3_STORAGE_LOCATIONS.md`)

> **As built, P3 corrected two things in the sketch below.**
>
> - `is_sellable` is **not** a boolean. It is `location_type`, one of seven
>   values, of which **only `sellable` is sellable** — and `quarantine`,
>   `damaged` and `returns` are listed as **never** sellable, so a later phase
>   cannot make quarantined stock available by forgetting to check
>   ([ADR-035](DECISIONS.md)).
> - The default location is created **eagerly**, inside the same transaction as
>   the sales point, not "on demand". Creating it lazily would hide a write in a
>   read path and leave the operator unable to see it ([ADR-038](DECISIONS.md)).
>   Its code is `MAIN` and it is not protected: it may be renamed, deactivated or
>   deleted once nothing references it.
>
> The entity holds **no quantity** — that is P4's, in its own table keyed by
> (location, product, batch), with movements.

### Original sketch (P0)

**Responsibility.** A subdivision inside a sales point (`sales floor`, `back room`, `cold
storage`). Keeps "sellable on the spot" separate from "present but not on display".

**Key fields.** `id_ts_storage_location`, `id_ts_sales_point`, `code`, `label`,
`is_sellable` (bool — counts toward immediate availability), `active`.

**Relations.** N–1 `SalesPoint`, 1–N `StockBatch`.

**Invariants.**
- Every sales point auto-owns one `default` location with `is_sellable = 1`, created on demand.
- Only `is_sellable = 1` locations contribute to *immediate* availability.

> **Warehouse is deliberately NOT a separate entity in V1.** A central warehouse is simply a
> `SalesPoint` of type `depot` with `is_sellable = 0` locations. See ADR-003.

---

## 5. StockBatch — *V1*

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

## 6. StockMovement — *V1*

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
