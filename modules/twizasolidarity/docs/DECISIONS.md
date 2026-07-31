# Architecture Decision Log

All records below are **proposed** — none is accepted until reviewed. Date: 2026-07-31.

---

### ADR-001 — Back-office controller style

- **Context.** PS 8.2 supports both legacy `ModuleAdminController` and Symfony
  `FrameworkBundleAdminController`. In this store, *every* custom module (`cooperativemaker`,
  `twizacontent`, `orderworkflowphases`, `landingpagecod`) uses the legacy style; only two
  PrestaShop-official modules use Symfony. There is no test suite and no staging environment.
- **Decision.** Use **legacy `ModuleAdminController` + `ObjectModel` + `HelperList`/`HelperForm`**
  for all V1 back-office screens.
- **Alternatives.** (a) Symfony controllers with Doctrine entities, routes and services — modern,
  better for PS9, but requires cache rebuilds on every route change (risky in production without
  git), diverges from every other module here, and multiplies the debugging surface. (b) Hybrid.
- **Consequences.** Faster, lower-risk delivery; consistent with the codebase; RTL/Arabic behaves
  the same as existing screens. Cost: a future PS9 migration is more work. Grids will not get the
  modern filtering UX for free.
- **Status.** proposed

---

### ADR-002 — SalesPoint vs PrestaShop Multistore

- **Context.** Multistore is **off** (single shop). Principle 2 requires one national price;
  Multistore's entire purpose is per-shop catalogues, prices and configuration.
- **Decision.** `SalesPoint` is an **independent entity**. Multistore stays off.
- **Alternatives.** (a) Enable Multistore, one shop per sales point — would fragment the catalogue,
  duplicate 41 carriers and all configuration per shop, break the single-order principle, and
  force `quickorder` to become shop-aware. (b) Reuse the native `qb0j_store` "physical stores"
  entity (currently **0 rows**) — it has address/geo/hours fields but *no stock semantics*, no
  storage locations and an entangled BO screen.
- **Consequences.** Full control of the model; no impact on existing orders. Cost: sales points do
  not appear on the native "store locator". A one-way sync into `qb0j_store` for the public store
  locator can be added later if the front end needs it.
- **Status.** proposed

---

### ADR-003 — Warehouse as a separate entity in V1

- **Context.** PS Advanced Stock Management is **off**; `qb0j_warehouse` has 0 rows. TWIZA needs
  "stock that exists but is not sellable on the spot" (back room, central depot).
- **Decision.** **No separate `Warehouse` entity in V1.** A warehouse is a `SalesPoint` of type
  `depot` whose `StorageLocation` rows have `is_sellable = 0`.
- **Alternatives.** (a) A distinct `Warehouse` entity — a second location hierarchy to allocate
  from, plan against and report on, for zero current business value. (b) Enable native ASM — an
  invasive, poorly-maintained subsystem that would take ownership of `StockAvailable`.
- **Consequences.** One location hierarchy, one allocation algorithm. `is_sellable` is the single
  flag separating immediate from deferred. Cost: if TWIZA later needs true multi-warehouse
  logistics, `SalesPoint.type` will be carrying more meaning than its name suggests.
- **Status.** proposed

---

### ADR-004 — Reuse `Supplier` / `Manufacturer` / `cooperativemaker` as the Cooperative?

- **Context.** Three candidates already exist: native `Supplier` (2 rows, both demo data
  — "Fashion supplier", "Accessories supplier"; **0 products** linked), native `Manufacturer`
  (2 rows, one of which is literally *"Coopérative Al Qods"* — cooperatives are already being
  modelled informally as manufacturers), and `cooperativemaker`'s `qb0j_cooperative` (9 rows,
  12 product links, editorial only: name/description/link_rewrite/territoire).
- **Decision.** Build an **independent `TsCooperative`** entity, with a nullable
  `id_cm_cooperative` foreign key to the editorial record so the public-facing content stays where
  it is and is not duplicated.
- **Alternatives.**
  - *Reuse `Supplier`.* **Pros:** native BO screen, `product_supplier` already stores a per-supplier
    reference and price, native supply orders exist. **Cons:** `product_supplier` holds *one* price
    per (product, supplier, currency) — it cannot express per-batch acquisition price (principle 3);
    no geography beyond an address; no ownership model; supplier semantics are entangled with the
    ASM/supply-order subsystem we deliberately keep off; and a shop employee editing a supplier in
    the native screen could silently corrupt settlement data.
  - *Reuse `Manufacturer`.* **Cons:** even thinner — no price, no geography, no ownership. It is a
    *brand*, not a counterparty.
  - *Extend `cooperativemaker`'s table.* **Cons — decisive:** its `sql/uninstall.sql` runs
    `DROP TABLE` on all three tables. Uninstalling an editorial module would destroy supply and
    settlement history. It also has no `id_shop`, no legal identifiers, no bank details.
- **Consequences.** Clean ownership and no cross-module data destruction. Cost: two cooperative
  records to keep aligned — mitigated by the FK plus a BO "link/unlink" action and a consistency
  report. `Manufacturer` may still be used purely for public branding.
- **Status.** proposed

---

### ADR-005 — Synchronising the TWIZA ledger with `StockAvailable`

- **Context.** `PS_ADVANCED_STOCK_MANAGEMENT = 0`, `depends_on_stock = 0` on all 77
  `stock_available` rows — so `StockAvailable` is a plain, directly-writable aggregate. Core
  already decrements it inside `validateOrder()` and restores it on cancellation. `quickorder`'s
  own pre-check reads it (`submit.php:313`).
- **Decision.** **The TWIZA batch ledger is the detailed source of truth; `StockAvailable` remains
  the aggregate mirror**, kept in sync one-way (TWIZA → `StockAvailable`) via
  `StockAvailable::setQuantity()`. TWIZA does **not** disable core's own decrement; instead the
  reconciliation runs *after* the order, setting the aggregate to
  `SUM(batch.qty_on_hand − batch.qty_reserved)` across all sellable locations.
- **Alternatives.** (a) Let `StockAvailable` stay authoritative and treat batches as reporting —
  breaks per-batch allocation and settlement. (b) Intercept and suppress core's decrement — needs
  an override. (c) Enable ASM and use `depends_on_stock = 1` — hands control to a subsystem we do
  not want.
- **Consequences.** Front-office availability, `quickorder`'s pre-check and every existing module
  keep working unchanged, because they all read `StockAvailable`. Risk: transient divergence
  between core's decrement and TWIZA's recalculation under concurrency. Mitigation: recalculate
  from the ledger (absolute `setQuantity`, never a relative delta) and run a nightly reconciliation
  report (P18).
- **Status.** proposed

---

### ADR-006 — Transactions and locking for reservations

- **Context.** All tables are InnoDB, so transactions and row-level locks are available.
  Reservation must be safe against two customers racing for the last unit.
- **Decision.** Reserve inside an explicit transaction:
  `START TRANSACTION` → `SELECT … FROM ts_stock_batch WHERE … ORDER BY <allocation policy> FOR UPDATE`
  → verify `qty_on_hand − qty_reserved ≥ needed` → `UPDATE` balances → `INSERT` movement →
  `INSERT` reservation → `COMMIT`. Batches are locked in a **deterministic order**
  (`id_ts_stock_batch ASC`) to prevent deadlocks. Lock scope is a single product's batches, held
  for milliseconds.
- **Alternatives.** (a) Optimistic concurrency with a `version` column and retry — more code, and
  retries under contention are exactly the last-unit case. (b) `GET_LOCK()` named advisory locks —
  serialises more than necessary and does not survive a connection drop cleanly. (c) No locking —
  guarantees overselling.
- **Consequences.** Correct under concurrency; requires that the commit path never holds a lock
  across an HTTP call or a hook that might. Deadlock retry (up to 3×) must be built in.
- **Status.** proposed

---

### ADR-007 — Cart metadata without touching core tables

- **Context.** PrestaShop has no extension point on `cart` or `orders`, and principle 15/16 forbid
  core edits and overrides. `quickorder` currently abuses `orders.note` (free text) for this.
- **Decision.** An own table `ts_cart_context` keyed by `id_cart` (nullable, `UNIQUE`) plus a
  server-issued `plan_token` (`UNIQUE`). The browser carries **only the token**. When the cart is
  created, the token is resolved and `id_cart` is back-filled.
- **Alternatives.** (a) Add columns to `qb0j_cart` — a core table modification; breaks on upgrade.
  (b) Serialise JSON into `orders.note` — already in use by `quickorder`, unstructured, unqueryable
  and would collide with its writes. (c) PHP session — lost for kiosk/anonymous flows and not
  queryable from the back office. (d) `Configuration` keys — obviously wrong.
- **Consequences.** No core table touched, fully queryable, survives uninstall as inert data. The
  token must be treated as a capability: unguessable, single-use, short-lived.
- **Status.** proposed

---

### ADR-008 — Binding `order_detail` to stock batches

- **Context.** One sold line may legitimately draw from several batches (different cooperatives,
  different acquisition prices), which is precisely what settlement needs to know.
- **Decision.** **`FulfillmentItem` is the join.** It carries `id_order_detail`,
  `id_ts_stock_batch`, `quantity`, and a **frozen copy** of both `unit_sale_price_ttc` and
  `unit_acquisition_price`. One `order_detail` → 1..N `FulfillmentItem`.
- **Alternatives.** (a) A single `id_ts_stock_batch` column on a TWIZA-side extension of
  `order_detail` — cannot represent a split line. (b) Store the allocation as JSON on the order —
  unqueryable, un-joinable for settlement reports.
- **Consequences.** Margin and settlement are exact per batch. Prices are copied, not joined, so a
  later batch correction cannot retroactively rewrite a settled margin.
- **Status.** proposed

---

### ADR-009 — Immediate + deferred quantity within one product line

- **Context.** A customer at a sales point orders 5 units; 2 are on the shelf, 3 must be supplied.
- **Decision.** Keep **one** `order_detail` with `quantity = 5`, and create **two**
  `FulfillmentItem` rows under **two** `OrderFulfillment` records: one `handover_now` (qty 2,
  allocated to a batch) and one `supply_then_ship` / `pickup_later` (qty 3, batch null until
  supplied, linked to a `ReplenishmentRequest`).
- **Alternatives.** (a) Two cart lines for the same product — PrestaShop merges identical
  (product, combination) cart rows, so this is not reliably expressible. (b) Two separate orders —
  violates principle 9's spirit and doubles COD collection and customer confusion.
- **Consequences.** The customer sees one clean order line; operations sees two tasks. Requires the
  front end to present a per-line split promise ("2 now, 3 within X days") and to record acceptance.
- **Status.** proposed

---

### ADR-010 — Split `order_detail`, or keep it and split `FulfillmentItem`?

- **Context.** Direct consequence of ADR-009.
- **Decision.** **Never split `order_detail`.** Keep PrestaShop's order exactly as `quickorder`
  produced it; all splitting lives in `FulfillmentItem`.
- **Alternatives.** Splitting `order_detail` post-creation would require rewriting a core table
  after the fact, recomputing order totals and taxes, and would desynchronise invoices, the BO
  order page, `orderworkflowphases`, `whatsappnotifier` and every existing consumer.
- **Consequences.** Zero blast radius on existing modules — the decisive argument. Cost: the BO
  order page needs a TWIZA panel (via `displayAdminOrderTabContent`) to show the fulfilment split,
  because the native line view will not reveal it.
- **Status.** proposed

---

### ADR-011 — Minimum change required in `quickorder`

- **Context.** Principle 12/13 forbid duplicating or prematurely modifying `quickorder`.
- **Decision.** **Zero changes in V1's first increment.** Use the core `actionValidateOrder` hook,
  and read `ts_plan_token` from `Tools::getValue()` inside it — the hook fires within the same
  request, so the POST field is still reachable. `twizasolidarity` injects the hidden field itself
  through the already-registered `displayProductAdditionalInfo` hook. Later, in P8, propose an
  explicit `actionQuickOrderPlaced` hook (~5 additive lines) to make the contract explicit and
  refactor-proof.
- **Alternatives.** (a) Modify `quickorder` immediately — forbidden in P0 and unnecessary.
  (b) Override `PaymentModule` — forbidden, and a stale `ets_marketplace` override already occupies
  that class. (c) Fork `quickorder` — duplicates the logic principle 12 forbids duplicating.
- **Consequences.** `quickorder` stays untouched and independently upgradable. Cost: the V1 coupling
  is implicit (a POST field name), which must be documented loudly and covered by an integration
  test before P9 ships.
- **Status.** proposed

---

### ADR-012 — Preventing "PrestaShop order created, then stock allocation fails"

- **Context.** The single most dangerous failure mode. `quickorder` has no rollback (risk R3).
- **Decision.** **Reserve before, commit inside, never veto.** Stock is reserved *before* the
  submit POST, so by the time `validateOrder()` runs the quantity is already secured. Inside
  `actionValidateOrder`, TWIZA only *converts* a reservation into a fulfilment — an operation that
  cannot fail for stock reasons. The hook is wrapped in a total `try/catch`: any unexpected error
  is logged, the context is marked `committed_unallocated`, and a back-office queue lists the order
  for manual allocation. **An exception must never escape into `validateOrder()`.**
- **Alternatives.** (a) Allocate after the order and accept failures — leaves silent inconsistency.
  (b) Add a pre-`validateOrder` veto hook — requires modifying `quickorder` and would let TWIZA
  block a sale the customer already committed to. (c) Two-phase commit across the order and the
  ledger — not expressible with `validateOrder()`'s single-shot API.
- **Consequences.** Overselling is prevented at the reservation step, not at order time. The worst
  case degrades to a back-office task instead of a lost order. Requires a reliable reservation
  garbage collector, otherwise abandoned carts sterilise stock.
- **Status.** proposed

---

### ADR-013 — Kiosk device roles and the naming collision

- **Context.** `quickorder` already ships `modules/quickorder/kiosk/` — a token-authenticated
  **display wall** for the confirmation team. TWIZA's kiosk is a **customer-facing ordering
  terminal**. Same word, two very different security profiles.
- **Decision.** Model an explicit `KioskDevice.role`: `display_wall` (read-only, existing behaviour)
  vs `order_entry` (can create orders). TWIZA's terminals are `order_entry` and live under
  `twizasolidarity`; the existing `quickorder` wall is left untouched and may later be registered
  as a `display_wall` device. Per-device hashed secrets replace the single shared token for
  `order_entry` devices.
- **Alternatives.** (a) Extend `quickorder`'s kiosk — forbidden, and it has no device model.
  (b) Reuse the shared `QUICKORDER_KIOSK_TOKEN` — one leaked token would grant order creation on
  every terminal.
- **Consequences.** Clear separation of privilege. Cost: two "kiosk" concepts must be named
  distinctly in the UI and documentation to avoid operator confusion.
- **Status.** proposed

---

### ADR-014 — Persisting the delivery promise the customer accepted

- **Context.** For deferred lines the customer accepts a delay ("within 7 days"). That acceptance
  is a commercial commitment and must be provable later; carts are purged over time.
- **Decision.** Record the promise **twice**: on `CartContext` at acceptance time
  (`promised_delivery_min_days`, `promised_delivery_max_days`, `promise_accepted_at`), and copy it
  onto each `OrderFulfillment` (`promised_from`, `promised_to`) at commit. The fulfilment copy is
  the durable record. Additionally append a short human-readable line to the customer-visible order
  detail through `displayOrderDetail`.
- **Alternatives.** (a) Store it only on the cart — lost on cart cleanup. (b) Write it into
  `orders.note` — collides with `quickorder`'s own write of that exact field. (c) Recompute it later
  from lead times — the promise would silently change if lead times change.
- **Consequences.** Auditable, survives cart purges, and per-fulfilment (correct, since different
  lines can have different promises).
- **Status.** proposed

---

### ADR-015 — Privacy on a shared kiosk

- **Context.** A single screen in a public sales point is used by successive customers. Order data
  includes name, phone and address. The store's default language is Arabic and the audience is
  general public.
- **Decision.** (1) No customer personal data is ever persisted in `KioskSession` — it is forwarded
  to `quickorder` and lives only in the resulting order. (2) A 90-second idle timeout hard-resets
  the screen, clears all client state and releases reservations. (3) After completion the screen
  shows only an order reference and a masked phone (`06••••••42`). (4) The kiosk never renders order
  history, customer search or any lookup by phone. (5) `order_entry` devices are bound server-side
  to one sales point and cannot query beyond it. (6) A visible "Finish / إنهاء" button ends the
  session immediately.
- **Alternatives.** (a) Require customer login — unusable in the target context. (b) Rely on the
  clerk to reset manually — fails in practice.
- **Consequences.** Meaningfully limits exposure on a shared device. Cost: no "resume my order"
  convenience on the kiosk.
- **Status.** proposed

---

### ADR-016 — Idempotency of `quickorder` submissions

- **Context.** `quickorder` today creates two orders for two rapid identical POSTs (risk R2). This
  is a pre-existing defect, not one TWIZA introduces, but TWIZA amplifies its cost by attaching
  stock and settlement records to orders.
- **Decision.** For V1, TWIZA defends **only itself**: the `plan_token` is single-use, enforced by
  a conditional `UPDATE` whose affected-row count decides whether this is the real commit.
  Duplicate PrestaShop orders are detected and surfaced in a back-office list; TWIZA never
  auto-cancels an order. A proper idempotency key inside `quickorder` is proposed as **separate,
  explicitly-approved work**, not bundled into this project.
- **Alternatives.** (a) Fix `quickorder` now — out of scope in P0 and would violate principle 13.
  (b) Ignore duplicates — leaves double stock consumption and double settlement.
- **Consequences.** TWIZA's ledger stays correct even when PrestaShop has a duplicate order. The
  duplicate itself remains a business/operations problem until `quickorder` is fixed.
- **Status.** proposed

---

### ADR-017 — Catalogue data quality preconditions

- **Context.** Discovered during the P0 audit: **65 of 69 products** are assigned to the tax rules
  group *"US-DC Rate (6%)"* (demo leftover) while Morocco's groups (20% / 14% / 10% / 0%) exist and
  are unused; 4 products have no tax group at all. **Zero products** have a `reference`, `ean13` or
  `upc`. Only 16 of 69 products are active. Product features exist but are used on 0 products.
- **Decision.** Treat these as **preconditions owned by the business, not by this module.** TWIZA
  will not mass-update store data (forbidden by the safety rules). However: (a) settlement and
  margin figures computed on the current tax configuration will be wrong, so P12 must not be
  accepted until taxes are corrected; (b) batch identification in V1 uses TWIZA's own `batch_ref`
  rather than product barcodes, so the missing EAN/UPC does **not** block V1 — but in-store barcode
  scanning is impossible until references are populated.
- **Alternatives.** (a) Auto-correct the tax groups — an unapproved mass update on production data.
  (b) Block the project until the catalogue is clean — disproportionate; only P12 truly depends on it.
- **Consequences.** V1 can proceed. Two explicit gates are added to the roadmap: taxes before P12,
  product references before in-store scanning.
- **Status.** proposed
