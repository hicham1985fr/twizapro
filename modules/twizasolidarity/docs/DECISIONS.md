# Architecture Decision Log

Created 2026-07-31 (P0). **Revised 2026-07-31 (P0.5)** following the review verdict
*`P0 PARTIALLY ACCEPTED — SAFETY AND INTEGRATION CLOSURE REQUIRED BEFORE P1`*.

## Status index

| ID | Subject | Status |
| --- | --- | --- |
| 001 | Legacy `ModuleAdminController` for V1 | **accepted** |
| 002 | SalesPoint independent from Multistore | **accepted** |
| 003 | No separate Warehouse in V1 | proposed |
| 004 | Cooperative independent from Supplier | **accepted** |
| 005 | Ledger is truth; `StockAvailable` is a derived mirror | **accepted (corrected in P0.5)** |
| 006 | Transactions and locking for reservations | proposed |
| 007 | Cart metadata without core tables | proposed |
| 008 | `FulfillmentItem` binds `order_detail` to batches | **accepted** |
| 009 | Immediate + deferred within one line | proposed |
| 010 | Never split `order_detail` | **accepted** |
| 011 | Minimum change to `quickorder` | **corrected in P0.5** — proposed |
| 012 | Reservation ↔ order-creation boundary | **corrected in P0.5** — proposed |
| 013 | Kiosk device roles | proposed |
| 014 | Persisting the delivery promise | proposed |
| 015 | Kiosk privacy | proposed |
| 016 | Idempotency of `quickorder` submissions | proposed |
| 017 | Catalogue data-quality gate | **corrected in P0.5** — accepted |
| 018 | ASM remains disabled | **accepted** |
| 019 | Core modification and Overrides prohibited | **accepted** |
| 020 | `StockBatch` freezes acquisition cost | **accepted** |
| 021 | Uninstall policy (three levels) | **accepted (new in P0.5)** |
| 022 | Schema registry table vs configuration-only | **accepted (new in P1)** |
| 023 | Zero hooks in P1 | **accepted (new in P1)** |
| 024 | Geographic hierarchy, province optional | **accepted (new in P2)** |
| 025 | No database FK to the legacy module | **accepted (new in P2)** |
| 026 | Geography is disabled, never deleted | **accepted (new in P2)** |
| 027 | Cooperatives are archived, never deleted | **accepted (new in P2)** |
| 028 | Seed only the 12 regions in P2 | **accepted (new in P2)** |
| 029 | No ownership mode on Cooperative | **accepted (new in P2)** |
| 030 | Guarded deletion of unused reference data | **accepted (new in P2.5)** |
| 031 | Application-enforced integrity: the no-FK strategy | **accepted (new in P2.5)** |
| 032 | CLI-only test-fixture cleanup | **accepted (new in P2.5)** |
| 033 | SalesPoint is not a PrestaShop Store or Multistore shop | **accepted (new in P3)** |
| 034 | Point type describes; capabilities decide | **accepted (new in P3)** |
| 035 | A storage location holds no quantity | **accepted (new in P3)** |
| 036 | A sales point is archived, never deleted | **accepted (new in P3)** |
| 037 | One opening interval per weekday | **accepted (new in P3)** |
| 038 | Every storage-capable point gets a MAIN location, once | **accepted (new in P3)** |
| 039 | The default fulfilment point is configuration, not a column | **accepted (new in P3)** |
| 040 | Single authoritative representation for operational decisions | **accepted (new in P3.5)** |
| 041 | No database foreign key to PrestaShop catalogue tables | **accepted (new in P4)** |
| 042 | An offer, not a seller-owned product | **accepted (new in P4)** |
| 043 | A product-level offer stores 0, not NULL | **accepted (new in P4)** |
| 044 | A combination offer is the more specific one | **accepted (new in P4)** |
| 045 | `default_supply_mode` is a default, frozen later on the batch | **accepted (new in P4)** |
| 046 | Purchase-price history is append-only | **accepted (new in P4)** |
| 047 | Production capacity is not stock | **accepted (new in P4)** |
| 048 | Preparation delay is not a delivery promise | **accepted (new in P4)** |
| 049 | The product selector is bounded from the first line | **accepted (new in P4)** |
| 050 | Catalogue data quality is reported, never repaired | **accepted (new in P4)** |
| 051 | Acquisition price: DECIMAL(20,6), MAD, internal only | **accepted (new in P4)** |
| 052 | Administration completeness is a correctness property | **accepted (new in P4.5)** |
| 053 | The ledger is the source of truth, and append-only | **accepted (new in P5)** |
| 054 | A batch freezes the offer economics | **accepted (new in P5)** |
| 055 | Signed integer deltas from a closed vocabulary | **accepted (new in P5)** |
| 056 | `opening_in` is not a receipt | **accepted (new in P5)** |
| 057 | Idempotency keys, enforced by the database | **accepted (new in P5)** |
| 058 | Negative stock is prevented under a row lock | **accepted (new in P5)** |
| 059 | Deterministic lock ordering | **accepted (new in P5)** |
| 060 | Internal transfers stay within one sales point | **accepted (new in P5)** |
| 061 | No StockAvailable synchronisation before P7 | **accepted (new in P5)** |
| 062 | Corrections are compensating movements | **accepted (new in P5)** |
| 063 | Application-level immutability, stated honestly | **accepted (new in P5)** |

> ADR-002 (*SalesPoint independent from Multistore*, P0) stated the principle.
> **ADR-033 is its implemented form**, and extends it to `ps_store`, which P0 had
> not considered.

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
- **Status.** **accepted** — P0.5 review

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
- **Status.** **accepted** — P0.5 review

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
- **Status.** **accepted** — P0.5 review

---

### ADR-005 — Synchronising the TWIZA ledger with `StockAvailable`

- **Context.** `PS_ADVANCED_STOCK_MANAGEMENT = 0`, `depends_on_stock = 0` on all 77
  `stock_available` rows — so `StockAvailable` is a plain, directly-writable aggregate. Core
  already decrements it inside `validateOrder()` and restores it on cancellation. `quickorder`'s
  own pre-check reads it (`submit.php:313`).
- **Decision (corrected in P0.5).** The **TWIZA stock ledger is the detailed source of truth.**
  `StockAvailable` is a **derived aggregate mirror** — never an input to any TWIZA decision, and
  never a value TWIZA reads back to compute stock.

  **The aggregate counts only stock that is ALL of the following:**

  | Must be | Excluded when |
  | --- | --- |
  | accepted (quality inspection passed) | `pending_inspection`, `inspection_reject` |
  | sellable (in an `is_sellable = 1` storage location) | back-room / depot / display-only locations |
  | not quarantined | `status = quarantined` |
  | not damaged | written off, `status = rejected` |
  | not expired | `expiry_date < today` or `status = expired` |
  | not display-only | location flagged as showroom/demo |
  | **not already reserved** | `qty_reserved` is subtracted |

  Formally: `aggregate(product, combination) = Σ (batch.qty_on_hand − batch.qty_reserved)` over
  batches that are `available`, unexpired, and in a sellable, non-display location.

  **Synchronisation is event-driven, not scheduled.** A single dedicated service —
  `StockAvailableSyncService` — is the **only** writer of `StockAvailable`, and it writes an
  **absolute** value via `StockAvailable::setQuantity()`, never a relative delta. It is invoked:

  1. **immediately after every committed stock movement** (receipt, inspection, sale, return,
     transfer, write-off, adjustment, expiry) — inside the same request, after the ledger
     transaction commits;
  2. **immediately after a reservation is committed or released**, whenever that changes
     `qty_reserved` for a product that is currently published;
  3. through **that one service only** — no other class, controller, hook or migration may call
     `StockAvailable::setQuantity()` or write `qb0j_stock_available` directly.

  **Periodic reconciliation is a safety net, not the synchronisation mechanism.** A scheduled job
  recomputes the expected aggregate, compares it with the stored one, reports every divergence and
  corrects it. A non-empty reconciliation report is treated as a **defect to investigate**, not as
  normal operation. Relying on it for correctness would leave the storefront showing stale
  availability for up to a full cycle, which is exactly the failure this decision prevents.

- **Alternatives.** (a) Let `StockAvailable` stay authoritative and treat batches as reporting —
  breaks per-batch allocation and settlement. (b) Intercept and suppress core's decrement — needs
  an override. (c) Enable ASM with `depends_on_stock = 1` — hands control to a subsystem we
  deliberately keep off (ADR-018). (d) Reconcile only periodically — **rejected in P0.5**: it makes
  the storefront eventually-consistent by design and hides bugs behind a cron.
- **Consequences.** Front-office availability, `quickorder`'s pre-check (`submit.php:313`) and every
  existing module keep working unchanged, because they all read `StockAvailable`. Core continues to
  decrement it inside `validateOrder()`; because TWIZA writes an **absolute** recomputed value
  immediately afterwards, core's decrement is harmlessly overwritten rather than double-counted.
  Cost: every ledger write path must remember to notify the sync service — enforced by routing all
  writes through `StockLedgerService`, which calls it itself.
- **Status.** **accepted** — P0.5 review, with the corrections above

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
- **Status.** **accepted** — P0.5 review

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
- **Status.** **accepted** — P0.5 review

---

### ADR-011 — Minimum change required in `quickorder`

- **Context.** Principle 12/13 forbid duplicating or prematurely modifying `quickorder`. The P0
  version of this record over-claimed: it implied `actionValidateOrder` alone was sufficient to
  establish the integration contract. It is not.
- **Decision (corrected in P0.5).**
  1. **`quickorder` is not modified at all during P1 – P7.** These phases build cooperatives, sales
     points, offers, the ledger, receiving and availability. None of them touches the order path,
     so none of them has any reason to change `quickorder`.
  2. **From P8 only**, a *minimal, explicit* integration change to `quickorder` is **permitted if it
     proves necessary and is separately approved**. It must be additive, must not alter existing
     behaviour, and must leave `quickorder` fully functional when `twizasolidarity` is absent or
     disabled. The candidate change remains a `Hook::exec('actionQuickOrderPlaced', …)` of roughly
     five lines.
  3. **`actionValidateOrder` may be used to attach a created order to a TWIZA context.** That is a
     legitimate and sufficient mechanism for *binding* — and P8 uses it in record-only mode for
     exactly that.

     **But it is explicitly NOT proof of a complete pre-order reservation contract.** It fires
     *after* PrestaShop has already decided to create the order. It cannot veto, it cannot
     participate in a shared transaction, and it gives no guarantee that a reservation created
     earlier in a *different* request is still valid, still held, or has not already been consumed
     by a duplicate submission. Binding ≠ reserving. Those are two separate problems and only the
     first is solved by this hook.
  4. The exact end-to-end sequence — including where revalidation happens and what the transaction
     boundary really is — is **not considered proven until P8 demonstrates it against real traffic**
     in record-only mode. See ADR-012 and the failure matrix in `INTEGRATION_QUICK_ORDER.md`.
- **Alternatives.** (a) Modify `quickorder` now — forbidden and unnecessary. (b) Override
  `PaymentModule` — forbidden, and a stale `ets_marketplace` override already occupies that class
  (see `EXISTING_SYSTEM_RISKS.md` R-04). (c) Fork `quickorder` — duplicates the logic principle 12
  forbids duplicating. (d) Claim the contract is closed on the strength of `actionValidateOrder`
  alone — **rejected in P0.5** as the over-claim this correction exists to remove.
- **Consequences.** `quickorder` stays untouched through seven phases and remains independently
  upgradable. The residual coupling in P8's record-only mode is an implicit POST field name, which
  must be covered by an integration test before P9 attaches any stock effect to it. If P8 shows the
  implicit route is unreliable, the explicit hook is added then — with evidence, not in advance.
- **Status.** proposed *(corrected in P0.5)*

---

### ADR-012 — The reservation ↔ order-creation boundary

- **Context.** The single most dangerous failure mode. `quickorder` has no rollback (risk R3) and
  no idempotency (risk R2). The P0 version of this record claimed the design "cannot fail for stock
  reasons" — an over-claim that P0.5 removes.
- **Decision (corrected in P0.5).**

  **No claim of full atomicity is made.** TWIZA reservation and PrestaShop order creation are
  **two separate units of work** and this project does **not** assert they are atomic. The exact
  sequence is not considered proven until **P8** demonstrates it against real traffic.

  **Target lifecycle** (each step is a distinct, observable state):

  | # | Step | Owner | Failure here means |
  | --- | --- | --- | --- |
  | 1 | Build an **immutable cart plan** (`CartContext` + `CartItemPlan`) | TWIZA | Nothing reserved, nothing lost |
  | 2 | Create a **short-lived reservation** before final submission | TWIZA | Plan exists, no stock held; safe |
  | 3 | **Revalidate immediately before order creation** — reservation still `held`, unexpired, quantities unchanged | TWIZA | Refuse early, before any order exists |
  | 4 | **Create the PrestaShop order** (`quickorder` → `validateOrder()`) | `quickorder` | No order; reservation expires on its own |
  | 5 | **Attach and commit the allocation** (`OrderFulfillment` + `FulfillmentItem` + `StockMovement`) | TWIZA | ⚠️ Order exists, allocation missing — see below |
  | 6 | **Release the reservation on known failure** | TWIZA | Handled explicitly |
  | 7 | **Reconcile uncertain outcomes** through an **idempotent recovery job** | TWIZA | The catch-all |

  **Step 3 is new in this correction.** Reserving early (step 2) is not sufficient on its own: time
  passes while the customer types, the reservation may expire, stock may be adjusted by an operator,
  and a duplicate submission may already have consumed the token. Revalidation immediately before
  step 4 is what makes step 5 usually-trivial — *usually*, not *always*.

  **The unavoidable transaction boundary.** PrestaShop's `validateOrder()` manages its own database
  work and exposes no transaction TWIZA can join. `actionValidateOrder` fires *inside* that work but
  cannot abort it safely, and a `RuntimeException` thrown there would leave a half-created order —
  strictly worse than the problem it tries to solve. Therefore:

  > **Steps 4 and 5 cannot share one transaction. The boundary between them is real, permanent,
  > and cannot be engineered away within PrestaShop 8's API.**

  What follows from accepting that boundary honestly:

  - The window between step 4 and step 5 is **small but non-zero**. A PHP fatal error, an OOM kill,
    a request timeout or a database deadlock inside it produces an order **with no TWIZA
    allocation**. This state is expected, detectable and recoverable — not theoretical.
  - **TWIZA's listener never throws.** It catches everything, logs, and marks the context
    `committed_unallocated`. An exception escaping into `validateOrder()` would damage an order the
    customer has already committed to.
  - **The authoritative record of "a sale happened" is the PrestaShop order.** The authoritative
    record of "which batch served it" is the TWIZA ledger. When they disagree, the order wins and
    TWIZA reconciles toward it.
  - Step 7's recovery job is therefore **not optional** — it is the mechanism that closes the
    boundary after the fact. It must be **idempotent**, keyed on `id_order`, and safe to run
    repeatedly. It is the difference between a bounded inconsistency and a silent one.

  Every case is enumerated in `INTEGRATION_QUICK_ORDER.md` → *Reservation Boundary and Failure
  Matrix*, with its detectable state, authoritative record, recovery action, idempotency key and
  audit evidence.

- **Alternatives.** (a) Allocate after the order with no reservation — reintroduces overselling.
  (b) A pre-`validateOrder` veto hook — needs a `quickorder` change and lets TWIZA block a sale the
  customer already committed to. (c) Two-phase commit across the order and the ledger — not
  expressible with `validateOrder()`'s single-shot API. (d) Claim atomicity and rely on it —
  **rejected in P0.5**: it would hide the boundary instead of monitoring it.
- **Consequences.** Overselling is prevented at step 2/3, not at order time. The worst realistic
  outcome is a back-office reconciliation task, never a lost order or a broken checkout. Costs: a
  reliable reservation garbage collector (or abandoned carts sterilise stock), an idempotent
  recovery job, and a monitored `committed_unallocated` queue whose depth is a health metric.
- **Status.** proposed *(corrected in P0.5 — to be confirmed by P8 evidence)*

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
- **Decision (corrected in P0.5).** These are **data-quality risks owned by the business**, not by
  this module. Their scope is now stated precisely:

  | | |
  | --- | --- |
  | **Do they block P1 infrastructure work?** | **No.** P1 creates module lifecycle, autoload, schema framework, an admin tab and a health page. None of that reads a tax group or a product reference |
  | **Do they block P2 – P11?** | No. These phases model supply, stock and fulfilment in units, not money |
  | **Do they block financial validation?** | **Yes.** Any HT/TTC margin computed on a US-DC 6% tax group is arithmetically wrong, so **P12 (Settlements) cannot be accepted** until taxes are corrected |
  | **Do they block pilot release?** | **Yes.** Going live with cooperatives while their settlement figures are wrong is a trust failure, not a bug |
  | **Do they block in-store barcode scanning?** | Yes (optional part of P15). V1 identifies batches by TWIZA's own `batch_ref`, so scanning is a convenience, not a dependency |

  **No automatic correction is authorised.** Not now, not in a later phase, not as a "migration
  helper". Correcting taxes changes displayed prices and is a commercial decision about whether
  catalogue prices are tax-inclusive. It must be performed by the store owner, on reviewed data,
  with a verified backup taken first.
- **Alternatives.** (a) Auto-correct the tax groups — an unapproved mass update on production data,
  forbidden by the safety rules and by principle 20. (b) Block the entire project until the
  catalogue is clean — **rejected**: disproportionate, since infrastructure work is genuinely
  independent of it.
- **Consequences.** P1 proceeds unblocked. Two explicit, narrower gates stand in the roadmap: taxes
  corrected before **P12 acceptance and before pilot release**; product references populated before
  in-store scanning. Recorded operationally as R-06 in `EXISTING_SYSTEM_RISKS.md`.
- **Status.** **accepted** — P0.5 review, with the scope correction above

---

### ADR-018 — PrestaShop Advanced Stock Management stays disabled

- **Context.** `PS_ADVANCED_STOCK_MANAGEMENT = 0`; `qb0j_warehouse` and `qb0j_stock` are empty; all
  77 `stock_available` rows have `depends_on_stock = 0`. ASM is PrestaShop's own multi-warehouse
  subsystem, with its own supply orders, warehouses and valuation.
- **Decision.** **ASM remains disabled, permanently, for V1.** TWIZA's ledger replaces it entirely.
- **Alternatives.** (a) Enable ASM and model cooperatives as suppliers with warehouses — it cannot
  express per-batch acquisition price, consignment vs purchased ownership, or fair allocation, and
  enabling it flips `depends_on_stock` to 1, handing control of `StockAvailable` to a subsystem
  TWIZA must own (contradicting ADR-005). (b) Enable it for reporting only — the flag is global.
- **Consequences.** One stock model instead of two competing ones. `StockAvailable` stays directly
  writable, which is what makes ADR-005 possible. Cost: TWIZA reimplements receiving and valuation,
  which is the intent. **Enabling ASM later would be a breaking architectural change**, not a
  configuration tweak.
- **Status.** **accepted** — P0.5 review

---

### ADR-019 — PrestaShop core modification and Overrides remain prohibited

- **Context.** Principles 15–17. The store already carries five override files, one of them
  (`override/classes/PaymentModule.php`) belonging to `ets_marketplace` — a module that is
  **installed but inactive**, so the override loads anyway (see `EXISTING_SYSTEM_RISKS.md` R-04).
- **Decision.** `twizasolidarity` **modifies no core file and adds no override**, in any phase.
  Integration is exclusively through hooks, services, controllers and its own tables.
- **Alternatives.** (a) Override `PaymentModule` to control order creation — the classic approach,
  and here it is doubly wrong: forbidden by principle 16, **and the class slot is already occupied**
  by a dormant module's override, so a second one would collide. (b) Patch core to add a hook —
  destroyed by the next PrestaShop update.
- **Consequences.** PrestaShop stays upgradable and every integration point is explicit. Cost: where
  no hook exists — notably a pre-`validateOrder` veto — the capability is simply **unavailable**, and
  the architecture is designed around its absence rather than forcing it (ADR-012). Any future
  proposal to add an override is to be treated as an architectural defect and escalated, not
  implemented.
- **Status.** **accepted** — P0.5 review

---

### ADR-020 — `StockBatch` freezes acquisition cost

- **Context.** Principle 3: acquisition price varies between cooperatives **and between supply
  batches**. Settlements pay cooperatives on the basis of what was actually agreed when goods were
  received, not on today's price list.
- **Decision.** `acquisition_price_ht` / `acquisition_price_ttc` are **captured on the batch at
  receiving and are immutable** once the batch leaves `pending_inspection`. `FulfillmentItem` stores
  a **copy** of the unit acquisition price rather than joining back to the batch at read time.
- **Alternatives.** (a) Read the price from `CooperativeProduct` at settlement time — a later price
  change would silently rewrite past margins and past settlements. (b) Store it only on the batch and
  join at read time — a corrected batch price would retroactively alter an already-issued settlement.
  (c) Weighted-average costing across batches — loses the per-cooperative attribution that fair
  settlement depends on.
- **Consequences.** Margins and settlements are reproducible and auditable years later. A receiving
  error is corrected by an explicit, logged adjustment that leaves a trail — never by editing
  history. Cost: price data is denormalised in two places by design; that duplication *is* the
  audit guarantee, not an accident.
- **Status.** **accepted** — P0.5 review

---

### ADR-021 — Uninstall policy: three distinct levels

- **Context.** Principles 18–19 require safe install and uninstall and forbid destroying business
  data. The P0 roadmap wrongly demanded that uninstall leave the database *identical* to its
  pre-install state — a requirement that would force deleting cooperatives, batches, ledger history
  and settlements, i.e. exactly what principle 19 forbids. Correcting that contradiction is the
  purpose of this record.
- **Decision.** Three separate, clearly-named operations:

  | Level | Operation | Removes | Retains | Availability |
  | --- | --- | --- | --- | --- |
  | 1 | **Disable** | Nothing. Hooks stop firing | Everything | Always |
  | 2 | **Standard uninstall** | Technical registrations only: hook registrations, admin tabs, `TS_*` configuration keys | **All business tables and all rows** — cooperatives, sales points, batches, movements, fulfilments, settlements | Always (the default) |
  | 3 | **Destructive purge** | Business tables and data | Nothing | **Disabled by default.** A separate administrative screen, gated behind an explicit configuration flag plus a typed confirmation, and refused outright while any settlement exists |

  **Reinstall must be non-destructive and idempotent.** On install, the module detects retained
  schema and data and adopts them:
  - every `CREATE TABLE` uses `IF NOT EXISTS`;
  - column additions are guarded by an information-schema check;
  - hook, tab and configuration registration are idempotent — re-registering never duplicates;
  - `ts_schema_version` is read first, and only the missing migrations are applied;
  - **no table is ever recreated or truncated** because it already exists.

  A reinstall onto retained data is therefore a **normal, supported, expected path** — not a
  recovery scenario.
- **Alternatives.** (a) Byte-for-byte database restoration on uninstall — **rejected**: it destroys
  business data and financial history, contradicting principle 19. (b) Always drop everything —
  same objection, worse. (c) Never provide a purge at all — leaves no legitimate decommissioning
  path; level 3 exists precisely so that destruction is deliberate, separate and hard to reach
  by accident.
- **Consequences.** Uninstalling is safe by default, and an operator debugging an installation
  problem cannot destroy a year of settlements with one click. Cost: `ts_*` tables can outlive the
  module on disk. That is intentional — orphan tables are recoverable, deleted settlements are not.
  This decision **supersedes** the P0 acceptance criterion "install → uninstall → reinstall leaves
  the database identical".
- **Status.** **accepted** — P0.5 review (new)

---

### ADR-022 — Schema truth: a registry table, not a configuration key alone

- **Date.** 2026-07-31 (P1).
- **Context.** P1 needs to answer three questions reliably: *which schema version is applied?*,
  *which migrations still need running, in what order?*, and *did a previous installation leave
  structures behind?* The obvious cheap answer is a single `Configuration` key. P1.4 permits a
  table-free alternative only if it is equally reliable.
- **Decision.** Create **one** technical table, `<prefix>ts_schema_version`, as the authoritative
  registry, with `TS_SCHEMA_VERSION` kept as a **fallback mirror**.

  ```
  id_ts_schema_version  INT UNSIGNED AUTO_INCREMENT  PRIMARY KEY
  schema_version        VARCHAR(16)   NOT NULL       KEY idx_schema_version
  module_version        VARCHAR(32)   NOT NULL
  applied_at            DATETIME      NOT NULL       KEY idx_applied_at
  note                  VARCHAR(255)  NOT NULL DEFAULT ''
  ```

  InnoDB (`_MYSQL_ENGINE_`), `utf8mb4` inheriting the server collation, created with
  `CREATE TABLE IF NOT EXISTS` from `sql/install.sql` using the `PREFIX_` placeholder — never a
  hard-coded prefix. It is **append-only**: each applied version adds one row.

  **Resolution order** for the current version, defined explicitly:
  1. newest row in the table (authoritative);
  2. `TS_SCHEMA_VERSION` configuration (fallback, for the case where the table is missing but
     configuration survived);
  3. **neither present → treated as a fresh installation.** `currentVersion()` returns `null` and
     the installer proceeds as a first install. This is the documented behaviour P1.4 requires when
     the value is missing.

- **Alternatives.**
  - *Configuration key only.* **Rejected.** It holds one value, so it cannot express migration
    ordering or history — you can know *that* version 3 is applied but not whether 2 ever ran. Worse,
    a configuration key is exactly what an over-eager uninstall deletes, and then retained business
    schema becomes undetectable: the next install would believe it is starting fresh and re-run
    migrations over existing tables.
  - *Infer from information_schema.* Detects tables but not versions, and cannot distinguish
    "migration 3 applied" from "someone created that table by hand".
  - *A file on disk.* Not transactional, not backed up with the database, and lost on a code rollback
    — the schema would then disagree with the file.
- **Consequences.** The table's mere existence **is** the retained-schema signal, which is what makes
  the reinstall path safe. History is auditable: the health page lists every applied version with its
  module version and timestamp. Cost: one extra table, ~16 kB, holding no customer or business data.
  It is deliberately retained by a standard uninstall (ADR-021).
- **Status.** **accepted** — implemented and verified in P1

---

### ADR-023 — P1 registers zero hooks

- **Date.** 2026-07-31 (P1).
- **Context.** P1.9 permits a hook only when technically required for Back Office assets, for
  displaying the module's own admin page, or for lifecycle compliance. Modules commonly register
  `actionAdminControllerSetMedia` or `displayBackOfficeHeader` reflexively.
- **Decision.** **Register no hook at all.** The admin controller loads its own stylesheet from its
  own `setMedia()`, which needs no hook. The module has no behaviour to attach to the store, so
  there is nothing to hook into.
- **Alternatives.** (a) Register `actionAdminControllerSetMedia` — it fires on *every* Back Office
  page and would load our CSS store-wide to style one page; strictly worse. (b) Register
  `displayBackOfficeHeader` — same objection. (c) Pre-register future business hooks now — forbidden
  by P1 scope and actively dangerous: a registered hook is live code on a production store.
- **Consequences.** Zero blast radius: the module cannot affect any page it does not own. Nothing can
  be duplicated on reinstall because nothing is registered. Enforced by test 13, which fails if any
  source file calls `registerHook()` or if the module class defines a `hookXxx()` method. When P8
  needs `actionValidateOrder`, adding it will be a visible, reviewable change against a baseline of
  zero.
- **Status.** **accepted** — implemented and verified in P1

---

### ADR-024 — Geographic hierarchy: region → province/prefecture → city, with the middle level optional

- **Date.** 2026-07-31 (P2).
- **Context.** Principle 5 binds a cooperative to a city, province and region.
  Morocco has 12 regions, ~75 provinces **and prefectures**, and thousands of
  localities. Real cooperative addresses frequently name a douar or small town
  and a region, with no clean province.
- **Decision.** Three levels, with `id_ts_geo_region` **required** everywhere and
  `id_ts_geo_province` **optional** on both city and cooperative. Province and
  prefecture share one table, discriminated by `area_type`, because they sit at
  the same administrative level.
  When a province *is* given it must belong to the same region — enforced at save
  and re-checked continuously by diagnostics.
- **Alternatives.**
  (a) *Make the province mandatory.* Rejected: operators would invent a value to
  get past the form, which is worse than a null — a wrong province is
  indistinguishable from a right one, whereas a null is honestly unknown.
  (b) *Two entities, `Province` and `Prefecture`.* Rejected: near-identical
  tables, duplicated queries and a pointless union in every join, for a
  distinction that is a label.
  (c) *Flatten to region + free-text city.* Rejected: it cannot express "which
  cooperatives are in this province", which regional reporting will need.
  (d) *Reuse PrestaShop's `state` / `country` tables.* Rejected: `state` is
  tax-and-address machinery tied to carrier zones, and writing TWIZA geography
  into it would entangle two unrelated concerns.
- **Consequences.** The model tolerates partial knowledge, which is what real
  data looks like. Cost: reports grouped by province will silently exclude
  cooperatives that have none, so any such report must say so explicitly.
- **Status.** **accepted** — implemented and verified in P2

---

### ADR-025 — No database foreign key to the legacy `cooperativemaker` module

- **Date.** 2026-07-31 (P2).
- **Context.** `cooperativemaker` owns `<prefix>cooperative` (9 rows). Its
  `sql/uninstall.sql` executes an unconditional `DROP TABLE` on all three of its
  tables (`EXISTING_SYSTEM_RISKS.md` R-03). TWIZA wants to record which legacy
  record a cooperative came from.
- **Decision.** Record the provenance as a loose, **informational** pair —
  `external_source VARCHAR(64) NULL` + `external_id INT UNSIGNED NULL` — with a
  unique index on the pair and **no foreign key of any kind**. A dangling link is
  legal and is reported as a *warning*, never an error. Nothing is imported
  automatically, and the legacy record is never modified or deleted.
- **Alternatives.**
  (a) *A real FK with `ON DELETE RESTRICT`.* It would make `cooperativemaker`'s
  uninstall fail with an opaque SQL error — TWIZA would be silently holding
  another module hostage.
  (b) *A real FK with `ON DELETE CASCADE`.* Catastrophic: uninstalling an
  **editorial** module would delete TWIZA cooperatives, and from P12 their
  settlement history.
  (c) *Copy the legacy rows into TWIZA on install.* Rejected — P2 forbids
  automatic import, and the legacy data is not fit to copy: all 9 Arabic names
  are untranslated duplicates of the French, 8 carry whitespace damage, and there
  is no legal name, ICE or address to carry across.
  (d) *No link at all.* Loses the provenance a human needs during review.
- **Consequences.** The two modules are genuinely independent: either can be
  uninstalled without touching the other. Cost: referential integrity for this
  link is not a database guarantee, so it needs the *broken link* and *duplicate
  link* diagnostics — which exist.
- **Status.** **accepted** — implemented and verified in P2

---

### ADR-026 — Geography records are disabled, never deleted

- **Date.** 2026-07-31 (P2).
- **Context.** A region, province or city can be referenced by cooperatives
  today, and from P3 by sales points, from P5 by stock batches. Someone will
  eventually want to remove a mistaken entry.
- **Decision.** **No delete action exists** for any geography record. The only
  removal-like operation is `active = 0`. The admin screen shows a live usage
  count per row. Disabling a referenced row is **allowed** — it is the correct
  move during a reorganisation — but it warns, and the standing check *"Active
  cooperatives sitting on disabled geography"* keeps reporting the situation
  until it is resolved.
- **Alternatives.**
  (a) *Delete when unused.* Superficially reasonable, but "unused" is a moving
  target: it is true until P3 adds sales points, and the guard must then be
  updated in lockstep or it silently under-reports. A rule that must be revisited
  on every future phase is a rule that will eventually be wrong.
  (b) *Delete with cascade.* Would destroy business data from a geography screen.
  (c) *Delete with a DB-level RESTRICT.* Turns a preventable UX problem into an
  SQL error, and still needs FKs (ADR-025 argues against them here).
- **Consequences.** Geography accumulates rows that are never removed. At the
  scale of Moroccan administrative divisions that is a few hundred rows at most —
  irrelevant. In exchange, no screen in this module can ever destroy a reference.
- **Status.** **accepted** — implemented and verified in P2

---

### ADR-027 — Cooperatives are archived, never hard-deleted

- **Date.** 2026-07-31 (P2).
- **Context.** A cooperative is a supply counterparty. From P5 it will be
  referenced by stock batches carrying frozen acquisition prices; from P12 by
  settlement lines recording what it is owed.
- **Decision.** **No delete method exists** — not in the repository, not in the
  controller, not in the UI. `archive()` is the removal operation: it sets
  `status = archived` and forces `active = 0`, and the record with all its
  history remains. `archived → draft` is a legal transition, so mis-archiving is
  correctable without touching the database by hand.
- **Alternatives.**
  (a) *Hard delete while no stock or settlement references exist.* This is true
  **today** and false from P5. Building the capability now guarantees someone
  uses it later, when the guard has quietly stopped being sufficient.
  (b) *Soft-delete flag separate from `status`.* A second, redundant axis of
  "goneness" that every query must then remember to filter on. `archived` is
  already a status the domain understands.
  (c) *Delete plus an audit trail.* The audit trail is the settlement data being
  deleted; a copy of it in another table is not obviously safer.
- **Consequences.** `ts_cooperative` only ever grows. That is the intent — a
  cooperative that supplied goods in 2026 must still be nameable in 2029 when its
  settlements are audited. Cost: the listing needs a status filter so archived
  records do not clutter daily work, which it has.
- **Status.** **accepted** — implemented and verified in P2

---

### ADR-028 — Seed only the 12 regions in P2

- **Date.** 2026-07-31 (P2).
- **Context.** P2.3 permits seeding provinces and cities **only** from a
  documented, reviewed reference file. No such file exists in this project.
- **Decision.** Seed **exactly the 12 Moroccan regions**, using official ISO
  3166-2:MA codes with French, Arabic and English names. Provinces, prefectures
  and cities are added from the back office as the business needs them.
  **Geographic completeness is explicitly not a P2 acceptance criterion.**
- **Alternatives.**
  (a) *Seed all ~75 provinces and prefectures.* Rejected: I have no reviewed
  source for the current list, and administrative divisions change. Unverified
  data in a migration is worse than no data — it looks authoritative, gets built
  on, and is awkward to correct once referenced.
  (b) *Seed a "top N cities" list.* Same objection, plus an arbitrary cutoff.
  (c) *Seed nothing at all.* Rejected: the 12 regions are stable, officially
  coded, and required on every cooperative — making an operator type them by hand
  invites typos in a mandatory field.
- **Consequences.** The store starts with a correct, minimal, official skeleton
  and grows deliberately. The seeder skips any code already present, so
  administrator corrections survive every reinstall. Cost: entering provinces and
  cities is manual, with no bulk import — acceptable while the network is small.
- **Status.** **accepted** — implemented and verified in P2

---

### ADR-029 — No ownership mode on the Cooperative entity

- **Date.** 2026-07-31 (P2).
- **Context.** Principle 8 defines three ownership models — `consignment`,
  `purchased`, `made_to_order`. It is tempting to put a default on the
  cooperative, since one cooperative often works one way.
- **Decision.** **No ownership field on `ts_cooperative`**, not even a default.
  Ownership is a property of the **offer** (P4) and, authoritatively, of the
  **stock batch** (P5, ADR-020). The validator actively rejects a payload
  carrying `ownership_mode`, and a test asserts the column does not exist.
- **Alternatives.**
  (a) *A `default_ownership_model` column, as sketched in `DOMAIN_MODEL.md`.*
  Rejected on reflection: a default that is only *usually* right is the most
  dangerous kind of data. The same cooperative can supply one product on
  consignment and another outright, and once a default exists, P4 will read it
  when the offer is silent — producing a settlement computed from a guess.
  (b) *Store it and ignore it until P4.* An unused column that looks authoritative
  is exactly how wrong data gets trusted.
- **Consequences.** Ownership lives in one place: the batch, where the money is
  decided. P4 must therefore require it explicitly on every offer, with no
  fallback — which is the correct pressure. This **supersedes** the
  `default_ownership_model` field listed for Cooperative in `DOMAIN_MODEL.md` §1.
- **Status.** **accepted** — implemented and verified in P2

---

### ADR-030 — Guarded deletion of unused reference data

- **Date.** 2026-07-31 (P2.5). **Refines ADR-026.**
- **Context.** ADR-026 said geography records are *disabled, never deleted*. That
  rule is right for data anything depends on, but it is too broad: a mistyped
  province or a leftover verification record that nothing references can only ever
  be disabled, so the tables accumulate permanent clutter and a production
  baseline can never be made genuinely clean. P2 ended with three `TEST-*` records
  that no approved path could remove.
- **Decision.** Deletion becomes **guarded**, not forbidden.

  A region, province or city may be deleted **only** when:
  1. its usage count is **zero** across every registered guard, and
  2. it is not one of the **12 seeded regions**, which are protected
     unconditionally.

  The guard is enforced in the repository, not the UI:
  - usage is **re-checked inside the deletion transaction**, under
    `SELECT … FOR UPDATE`, closing the window between an operator reading the
    screen and clicking delete;
  - translations and the row are removed in that **same transaction**, so a
    half-deleted record with orphan translations cannot exist;
  - only tables the repository owns can reach the delete path;
  - the seeded-code check runs both before and inside the transaction;
  - there is **no cascade** and no unrestricted SQL delete.

  The result is a four-way outcome — `deleted`, `blocked_in_use`, `not_found`,
  `protected_seed` — because a boolean cannot tell an operator why nothing
  happened.

  The Back Office additionally requires POST, the **delete** permission (not
  merely edit), and an explicit confirmation.

  **Cooperatives are excluded.** They remain archive-only (ADR-027).

- **Alternatives.**
  (a) *Keep "never delete".* Rejected: it cannot produce a clean baseline, and it
  pushes people toward direct SQL — the one thing this architecture must not
  encourage.
  (b) *Delete with a `RESTRICT` foreign key.* Would move the guard into the
  database, but ADR-031 explains why FKs are avoided here; it would also surface
  as an opaque SQL error instead of a readable message.
  (c) *Check usage before the transaction only.* This is the tempting shortcut and
  it is wrong: between the check and the delete, another request can attach a
  city. Re-checking under the lock is the whole point.
  (d) *Allow deletion of seeded regions when unused.* Rejected: a seeded region is
  reference data whose stability everything else assumes, and "unused right now"
  is a poor reason to remove an official administrative division.
- **Consequences.** Unused reference data can be cleaned up safely, so a
  production baseline can be genuinely empty of test artefacts. Referenced data is
  still un-deletable, so the ADR-026 guarantee survives where it matters. Cost:
  each future entity that references geography must register its count in the
  usage guard — a single, obvious place, asserted by tests.
- **Status.** **accepted** — implemented and verified in P2.5

---

### ADR-031 — Application-enforced integrity: the no-FK strategy

- **Date.** 2026-07-31 (P2.5). Formalises what ADR-025 and ADR-026 assumed.
- **Context.** This module now owns eight business tables with real relationships
  between them, and one loose relationship to another module's data. None of them
  is expressed as a database foreign key. That deserves an explicit rationale
  rather than being an emergent habit.

#### 1. Why no FK to `cooperativemaker`

`cooperativemaker`'s `sql/uninstall.sql` runs an unconditional `DROP TABLE` on all
three of its tables. A real FK would therefore either:

- **`RESTRICT`** — make that module's uninstall fail with an opaque SQL error,
  meaning TWIZA silently holds another module hostage; or
- **`CASCADE`** — let an *editorial* module's uninstall delete TWIZA cooperatives,
  and from P12 their settlement history.

Neither is acceptable, so the link is a loose `(external_source, external_id)`
pair that is **allowed to dangle** and is reported as a warning (ADR-025).

#### 2. Why no FKs between TWIZA's own tables either

Internal FKs **were** considered — they are cheap, and MySQL enforces them better
than any application can. They were rejected for four reasons:

- **PrestaShop's own convention.** Core carries almost no FKs; `id_product`,
  `id_customer` and friends are plain integers. A module that behaves differently
  surprises every developer who touches it, and interacts badly with tooling that
  assumes core's model (exports, imports, the DB backup tools shipped with the
  shop).
- **Uninstall must retain business data (ADR-021).** Tables that outlive the
  module, in an arbitrary order, with cross-table constraints, make a retained
  schema fragile: a partial cleanup can leave a state the FKs forbid, and the next
  install then cannot proceed.
- **Additive-only migrations (ADR-021).** Adding an FK to a populated table is not
  additive — it fails if any existing row violates it. That would force either a
  destructive cleanup or a schema rewrite, both of which this project forbids.
- **Consistency of the guard.** Half the relationships (the legacy link) cannot be
  FKs at all. Two enforcement mechanisms for the same class of rule is worse than
  one, because reviewers stop knowing which applies where.

#### 3. Risks of application-enforced integrity — stated plainly

- A bug in a repository can write an inconsistent row that the database would have
  refused.
- Direct SQL — by a developer, a migration, or another module — bypasses every
  guard.
- Concurrency can defeat a naive check-then-write.
- Deleting a parent without its children silently orphans them.
- The guarantees live in code, so they are only as good as the tests.

#### 4. Required mitigations — all in force

| Mitigation | Status |
| --- | --- |
| **All writes through repositories** | Enforced; a test asserts controllers contain no SQL |
| **Transactions for multi-table writes** | Guarded deletion and fixture cleanup run in explicit transactions |
| **Validation before commit** | Pure domain validators run before any write |
| **Usage guards** | `regionUsage`, `provinceUsage`, `cityUsage`, `cooperativeUsage` — one registration point each |
| **Integrity diagnostics** | 18 read-only checks, including orphan-translation detection |
| **No SQL in controllers** | Asserted by test |
| **Migration checks** | Additive-only, idempotent, end state verified rather than assumed |
| **Repair tooling before imports** | ⚠️ **Not built.** Required before the first bulk import — see §7 |

#### 5. Operations that must take row locks

Already locking: guarded deletion, fixture cleanup — both `SELECT … FOR UPDATE`
inside the transaction that acts.

**Must lock when built:**

- **P5 stock ledger** — every batch quantity change. This is the highest-risk
  case in the whole project: two concurrent sales of the last unit must not both
  succeed (ADR-006).
- **P9 reservations** — reserve, consume and release, with batches locked in a
  deterministic `id ASC` order to avoid deadlocks.
- **P10 fulfilment** — allocating a batch to an order line.
- **P12 settlements** — a fulfilment item must enter at most one settlement; the
  unique index is the backstop, the lock is the primary guard.

#### 6. When internal `RESTRICT` FKs would be reconsidered

Three conditions, **all** of which must hold:

1. an integrity diagnostic reports a violation that a repository bug caused, in
   production, more than once;
2. the affected relationship is entirely internal to TWIZA — no legacy table
   involved;
3. a migration can add the constraint to already-populated tables without
   deleting or rewriting a single row.

Even then it would be `RESTRICT`, never `CASCADE`, and it would be an *addition*
to the application guard rather than a replacement for it.

**No schema was changed in P2.5 to introduce foreign keys.**

#### 7. The one open mitigation

**Repair tooling does not exist.** Before any bulk import — the legacy cooperative
import is the first candidate — there must be a way to detect and correct
inconsistencies an import introduces. Today diagnostics *detect* but nothing
*repairs*, deliberately. A repair tool is itself a destructive capability, so it
needs the same treatment as the fixture cleaner: narrow scope, explicit targets,
CLI only, and its own approval.

- **Status.** **accepted** — implemented and verified in P2.5

---

### ADR-032 — CLI-only test-fixture cleanup

- **Date.** 2026-07-31 (P2.5).
- **Context.** P2's verification run left an archived cooperative, `TEST-COOP-01`.
  Cooperatives are archive-only (ADR-027), so no approved path could remove it,
  and the production baseline could not be made clean. Weakening ADR-027 to allow
  cooperative deletion would discard the guarantee that protects settlement
  history.
- **Decision.** A **separate maintenance service**, `FixtureCleaner`, that is not
  a delete feature and cannot become one:

  - **not exposed in the Back Office** — no controller calls it, no route reaches
    it, no button triggers it;
  - **refuses any SAPI other than `cli`**;
  - **refuses any code that does not start with the `TEST-` marker** — it cannot
    touch a real cooperative even if asked;
  - **requires the exact code** — there is no wildcard, no pattern argument and no
    "delete all fixtures" mode;
  - **requires the record to be archived, inactive and unlinked**;
  - **requires zero usages**, re-checked inside the transaction that deletes.

  `cooperativeUsage()` is the single registration point where P4 and P5 add their
  reference counts, so the guard strengthens automatically as the schema grows.

- **Alternatives.**
  (a) *Relax ADR-027 to permit deleting unreferenced cooperatives.* Rejected: it
  is true today and false from P5, and a capability built now will be used later
  when the guard has quietly stopped being sufficient.
  (b) *Leave the fixture in production, documented.* This is what P2 did, and the
  review rejected it — correctly. A permanent `TEST-` row in a production table is
  a trap for whoever reads the data next.
  (c) *Delete it with ad-hoc SQL.* Fast, unauditable, and it would contradict every
  rule this project has written about not reaching past the repositories.
  (d) *A Back Office "danger zone" screen.* A destructive capability behind a
  login is still a destructive capability; CLI-only means it cannot be reached by
  a mis-click or a stolen session.
- **Consequences.** The baseline can be made genuinely clean without weakening the
  archive-only rule. Cost: one more CLI entry point to keep out of the web root's
  reach — mitigated by the SAPI check, which fails closed.
- **Status.** **accepted** — implemented and verified in P2.5

---

### ADR-033 — A sales point is not a PrestaShop Store and not a Multistore shop

- **Date.** 2026-07-31 (P3).
- **Context.** PrestaShop already ships two things that look like a physical
  location. `ps_store` is the "store locator" entity: an address, a phone number,
  opening hours as a free-text blob, and a map pin. Multistore's `ps_shop` is a
  separate storefront with its own catalogue, its own URL and its own
  configuration. TWIZA needs neither of those. It needs a place that can be told
  apart by what it is *allowed to do* — sell over the counter, hold stock, pick
  and pack an order, take a delivery, hand over a pickup, accept a return — and
  that later phases can attach stock and fulfilment to.
- **Decision.** `ts_sales_point` is an **independent module entity**. It carries
  no `id_shop`, no `id_store`, and no foreign key or soft pointer to either.
  Nothing in P3 reads `ps_store` or `ps_shop`, and nothing writes to them.
- **Alternatives.**
  (a) *Extend `ps_store` with the capability columns.* Rejected twice over: it
  means altering a core table, which this project has forbidden since P0, and it
  inherits a schema built for a map widget — opening hours as a text blob cannot
  be validated, and there is no place to hang a storage location.
  (b) *Model each sales point as a Multistore shop.* Rejected. Multistore
  partitions the *catalogue and the storefront*; TWIZA's points share one
  catalogue and one storefront and differ only in physical capability. Turning
  Multistore on to get thirty rows would change how every existing query in the
  store resolves its shop context — an enormous blast radius for no gain, on a
  live shop with 595 orders.
  (c) *Reference `ps_store` loosely, as an optional `id_store` column.* Rejected
  as the worst of both: an optional pointer becomes a required one the moment
  something reads it, and it invites two sources of truth for one address.
- **Consequences.** TWIZA owns its own geography, its own opening hours and its
  own capability model, and can validate all three. Cost: a store that already
  uses the PrestaShop store locator would maintain two lists. That is an
  acceptable, visible duplication — and the alternative was an invisible
  coupling. A later phase may add a *display-only* export from sales points to
  the store locator; nothing in P3 depends on it.
- **Status.** **accepted** — implemented and verified in P3.

---

### ADR-034 — Point type describes; capabilities decide

- **Date.** 2026-07-31 (P3).
- **Context.** The obvious model is a type — shop, depot, pickup point — with the
  rules hanging off it: "a depot can hold stock", "a pickup point cannot sell".
  It reads well and it is wrong within a phase or two. The real cases do not
  partition: a shop with a back room holds stock and fulfils web orders; a depot
  with a counter sells; a pickup point at a partner's premises can take a return
  but must never appear as sellable stock.
- **Decision.** Two separate concepts, stored separately:

  - `point_type` — **descriptive only**. It labels the point for a human reading
    a list. **Nothing branches on it.**
  - six explicit boolean capabilities — `can_sell_in_store`, `can_store_stock`,
    `can_fulfill_orders`, `can_receive_stock`, `can_handle_pickup`,
    `can_handle_returns` — which are the **only** thing later phases read.

  `PointType::suggestedCapabilities()` is a **form preset and nothing else**. On
  the create form only, a button ticks the boxes a human would typically expect
  for the chosen type; the administrator sees the result and submits it. The
  save path reads only the submitted checkboxes and never consults the type.
  Two rules bind the set: at least one capability must be enabled, and
  `can_fulfill_orders` and `can_receive_stock` each require `can_store_stock` —
  a point cannot pick from, or receive into, stock it does not hold.

  > **Amended in P3.5.** This paragraph originally said the helper pre-filled
  > the creation form. It did not: nothing in production called it, and only a
  > test did. The behaviour now exists as described, as an explicit client-side
  > preset, and test 81 asserts `processSave()` never reads it. See ADR-040.

- **Alternatives.**
  (a) *Type implies capabilities.* Rejected as above: the first hybrid case
  forces either a new type or a special case, and special cases on a type column
  are how a schema rots.
  (b) *Capabilities only, no type.* Rejected for the operator's sake — a list of
  forty points with six checkboxes each and no label is unreadable.
  (c) *A free-form permission string or a bitmask.* Rejected: neither can be
  queried with an index, and both hide the vocabulary from anyone reading the
  schema.
- **Consequences.** P4 and P5 ask "may this point hold stock?" and get a direct
  answer from an indexed boolean, without knowing what a depot is. Adding a
  seventh capability is an additive migration. Cost: six columns instead of one,
  and an operator who must think about each box rather than pick a label — which
  is the point. A test asserts that no file outside `PointType` compares the type
  to decide behaviour, so the separation cannot erode quietly.
- **Status.** **accepted** — implemented and verified in P3.

---

### ADR-035 — A storage location holds no quantity

- **Date.** 2026-07-31 (P3).
- **Context.** A storage location is where stock will live. The temptation is to
  put the quantity on it now — one column, obviously useful, and P4 would find it
  waiting. That column would immediately be wrong: it has no product, no unit, no
  reservation semantics and no movement history, and it would be read by
  something before P4 defined what it means.
- **Decision.** `ts_storage_location` describes a **place and its purpose only**:
  a code unique within its sales point, a type, an active flag, a position and
  translated names. **No quantity, no product, no batch, no reservation.**
  `SalesPointValidator::forbiddenFields()` rejects a posted `quantity`,
  `stock_level`, `id_product`, `id_ts_cooperative` or `batch` key outright, so a
  later form cannot smuggle one in, and a test asserts no such column exists in
  any of the five P3 tables.

  The type carries the one rule that matters downstream: **only `sellable` is
  sellable.** `quarantine`, `damaged` and `returns` are listed explicitly as
  never sellable, so P4 cannot make stock in a quarantine bin available by
  forgetting to check.

- **Alternatives.**
  (a) *Add `quantity` now and fill it in P4.* Rejected: an unused column is a
  column someone reads. It would also be a lie the moment two products share a
  location.
  (b) *Skip storage locations entirely and let P4 create them.* Rejected: the
  operator needs somewhere to put the stock before there is stock to put, and
  the sellable/non-sellable distinction is an administrative decision, not a
  stock-engine one.
  (c) *A single free-text "zone" field on the sales point.* Rejected: it cannot
  express that quarantine is not sellable, which is the whole reason the entity
  exists.
- **Consequences.** P4 adds quantity in its own table, keyed by (location,
  product, batch), with movements — the only shape that is actually correct. P3's
  tables do not change. Cost: P3 ships a structure with no numbers in it, which
  looks empty until P4 lands.
- **Status.** **accepted** — implemented and verified in P3.

---

### ADR-036 — A sales point is archived, never deleted

- **Date.** 2026-07-31 (P3).
- **Context.** ADR-027 made cooperatives archive-only because deleting one would
  discard history that later phases depend on. A sales point is the same shape of
  problem and worse: from P4 it will carry stock, and from P5 it will appear on
  orders. A sales point deleted in year two orphans every order that was picked
  there.
- **Decision.** The Back Office offers **no delete control for a sales point**,
  and `SalesPointRepository` **exposes no delete method** — there is nothing to
  call, not merely nothing to click. Removal is `archive()`, which sets the
  status to `archived` and **always** forces `active = 0` in the same statement,
  so an archived point can never remain live through a half-applied update.

  Archiving is **reversible**: `archived → draft` is a permitted transition.
  `archived → active` is not — a returning point is re-checked and re-activated
  deliberately, in two steps. A point that is the configured default fulfilment
  point cannot be archived or deactivated at all until the default is moved
  (ADR-039).

  The one deletion P3 permits is a **storage location that nothing references**,
  and it is guarded exactly like ADR-030: POST only, the delete permission, an
  explicit confirmation, and usage re-checked *inside* the transaction under
  `SELECT … FOR UPDATE`.

- **Alternatives.**
  (a) *Allow deleting a sales point that has no stock and no orders.* Rejected
  for the reason ADR-032 gives: the guard is sufficient today and insufficient
  from P5, and by then the button exists.
  (b) *A single `active` flag with no status.* Rejected: "closed for the summer",
  "suspended pending a licence" and "gone" are three different operational facts,
  and collapsing them loses the one the operator needs.
  (c) *Delete the row, keep a copy in an audit table.* Rejected: two tables that
  must agree, and every later join has to know about both.
- **Consequences.** The sales point table only grows. Archived points are hidden
  from the default list view but remain joinable forever, so a P5 order can always
  name the point that fulfilled it. Cost: an operator who created a point by
  mistake must archive it and live with the row. The CLI fixture cleaner removes
  `TEST-` records for exactly this reason, and it cannot touch anything else.
- **Status.** **accepted** — implemented and verified in P3.

---

### ADR-037 — One opening interval per weekday

- **Date.** 2026-07-31 (P3).
- **Context.** Real Moroccan shops close at midday. The honest model is a list of
  intervals per day, which brings overlap detection, ordering, per-interval
  editing, and a form that is a small application. P3 needs opening hours for one
  thing: telling a customer, later, whether a pickup point is open. Nothing in P3,
  P4 or P5 computes against them.
- **Decision.** **One interval per weekday**, enforced by a
  `UNIQUE (id_ts_sales_point, weekday)` index — the database refuses a second
  row, so no code path can create one. Days are ISO: Monday is 1, Sunday is 7. A
  day is either closed (`is_closed = 1`, both times NULL) or open with both times
  set. The closing time must be **strictly later** than the opening time on the
  same day: a zero-length day is refused, and so is an overnight interval, which
  in this model would mean "closes yesterday".
- **Alternatives.**
  (a) *Multiple intervals per day now.* Rejected as premature: it is a real
  requirement for some shops but no code reads these values yet, and the migration
  to add it later is additive — drop the unique index, add a position column.
  Building it now costs a form and a validator that nothing exercises.
  (b) *A free-text hours field, as `ps_store` has.* Rejected: it cannot be
  validated, cannot be translated consistently, and cannot be queried.
  (c) *Allow overnight intervals by storing a day-crossing flag.* Rejected:
  nothing in the plan has a sales point open past midnight, and the flag would be
  a second concept to validate for a case that does not exist.
- **Consequences.** The hours table is trivial to validate and to render, and a
  midday-closing shop is currently recorded as one continuous interval or as two
  points — an acknowledged limitation, written down here rather than discovered
  later. Split intervals are an additive change when a phase actually needs them.
- **Status.** **accepted** — implemented and verified in P3.

---

### ADR-038 — Every storage-capable sales point gets a MAIN location, exactly once

- **Date.** 2026-07-31 (P3).
- **Context.** From P4, stock must land somewhere. If a sales point can hold stock
  but has no storage location, P4 either fails or invents one silently. Requiring
  the operator to create the first location by hand guarantees that some points
  will not have one.
- **Decision.** When a sales point is saved **with `can_store_stock` enabled**,
  the repository creates a single default location, code `MAIN`, type `sellable`,
  in the **same transaction** as the point itself — so a point that exists always
  has somewhere for stock to go. It is named in each installed language:
  `Stock principal` (fr), `المخزون الرئيسي` (ar), `Main stock` (en).

  Creation is **idempotent**: `ensureMainLocation()` looks the location up by
  (sales point, code) and returns early if it is already there, so re-saving a
  point does not create a second one and does not resurrect a `MAIN` the operator
  deliberately removed or renamed. `UNIQUE (id_ts_sales_point, code)` backs the
  rule in the schema, so a concurrent save cannot produce a duplicate either.

  `MAIN` is a **starting point, not a fixture**: it can be renamed, deactivated,
  retyped, or deleted once nothing references it. Nothing in the module treats the
  code `MAIN` as special after creation.

- **Alternatives.**
  (a) *Create it lazily, on first use in P4.* Rejected: it hides a write inside a
  read path, and the operator never sees the location until stock appears in it.
  (b) *Force the operator to create the first location.* Rejected: it is a step
  that adds no decision — of course a stock-holding point has a main stock — and
  skipping it produces a point P4 cannot use.
  (c) *Make `MAIN` undeletable.* Rejected: it would be the only protected business
  row in the module, and a point that stops holding sellable stock has a
  legitimate reason to remove it. Protection belongs to the usage guard, not to a
  hard-coded code.
- **Consequences.** Every storage-capable point is usable by P4 the moment it is
  created. A point created *without* `can_store_stock`, then granted it later, gets
  its `MAIN` on that save — the check runs on every save, not only on insert. The
  health page reports any storage-capable point that has no location at all, which
  is the case this ADR is designed to make impossible.
- **Status.** **accepted** — implemented and verified in P3.

---

### ADR-039 — The default fulfilment point is a configuration value, not a column

- **Date.** 2026-07-31 (P3).
- **Context.** P5 will need a fallback: when nothing else decides which point
  fulfils an order, one point is the default. The instinct is an `is_default`
  column on `ts_sales_point`. That column can be true on two rows at once, and
  keeping it true on exactly one requires a transaction that clears every other
  row on every change — a write across the whole table to record a single fact.
- **Decision.** The default lives in **one configuration key**,
  `TS_DEFAULT_SALES_POINT_ID`, holding one id. Uniqueness is **structural**: a key
  has one value, so there is no state in which two points are the default and no
  invariant to enforce. There is deliberately **no `is_default` column** anywhere
  in the schema that could disagree with it.

  Setting it is validated under a row lock: the target must **exist**, be
  **active**, and have **`can_fulfill_orders`** — reported as `not_found`,
  `not_active` and `cannot_fulfil` rather than a bare failure. The re-read inside
  the transaction uses `executeS()`, not `getValue()`, because PrestaShop appends
  `LIMIT 1` to `getValue()` and `getRow()`, which is a syntax error after
  `FOR UPDATE` (the defect found and fixed in P2.5).

  The default is **not silently reassigned**. While a point is the default, it
  cannot be archived or deactivated: `blocksStatusChange()` refuses, and the
  operator must move the default first. Having no default at all is permitted —
  P3 requires no fulfilment decision — and `clear()` is always allowed.

- **Alternatives.**
  (a) *An `is_default` column.* Rejected as above.
  (b) *A separate one-row settings table.* Rejected: it is `Configuration` with
  extra steps, and it would not be covered by the module's existing configuration
  inventory, uninstall rules or health checks.
  (c) *Derive the default — for example "the oldest active point that can
  fulfil".* Rejected: a rule that changes its answer when unrelated data changes
  is not a default, it is a surprise.
- **Consequences.** One key, one value, no drift possible, and it is already
  covered by the configuration inventory and removed on uninstall. Three health
  checks report a default that has become ineligible — missing, inactive, or no
  longer able to fulfil — because configuration cannot enforce a rule about a row
  it does not join to. Cost: the eligibility rules live in
  `DefaultFulfilmentService` rather than in the schema, which is why they are
  re-checked under a lock rather than trusted.
- **Status.** **accepted** — implemented and verified in P3.

---

### ADR-040 — Single authoritative representation for operational decisions

- **Date.** 2026-07-31 (P3.5).
- **Status.** **accepted** — verified against the live schema and the executable
  code in P3.5, not against documentation.

- **Context.** The P3 review could not answer four questions from the documents
  alone: is the default fulfilment point a column or a configuration key, is
  sellability a boolean or a type, does the point type grant capabilities, and
  are opening hours JSON or rows. That the questions were *askable* is the
  problem this ADR exists to close.

  The audit found the code and schema already correct on all four counts
  (`docs/P3_5_AS_BUILT_AUDIT.md`). The ambiguity came from `DOMAIN_MODEL.md`,
  which still listed the **rejected** P0 design — `opening_hours` (JSON),
  `is_default_fulfilment` (bool), `is_sellable` (bool) — under **Key fields**
  and **Invariants**, with the corrections added as a note above rather than
  applied to the text. A reader looking for the schema found the sketch.

  Two smaller drifts were found in the executable code, described below.

- **Decision.** Every operational decision has **exactly one authoritative
  representation**. Where a second one could exist, its absence is asserted by a
  test *and* watched at run time by a diagnostic.

  | Decision | Authoritative source | Nothing else may represent it |
  | --- | --- | --- |
  | Which point fulfils by default | `TS_DEFAULT_SALES_POINT_ID` (configuration) | no `is_default*` column on any table |
  | Whether a location may hold sellable stock | `location_type` via `LocationType` | no `is_sellable` column |
  | What a sales point may do | the six `can_*` capability columns | `point_type` grants nothing |
  | When a sales point is open | `ts_sales_point_hours` rows | no serialised schedule column |

  Three rules follow, and they are what makes the table above enforceable:

  1. **A descriptive attribute may never grant a permission.** `point_type` may
     be validated, displayed, filtered on, used for analytics, and used to
     *pre-fill a form the administrator then confirms*. It may not decide
     storage, fulfilment, pickup, returns, in-store selling, or order routing.
  2. **A derived value must be named as derived and must not be stored.**
     `SellableEligibility` computes operational eligibility from four facts,
     each stored exactly once elsewhere. Caching it into a column would create
     the second representation this ADR forbids.
  3. **Serialisation is for transport, never for storage.** JSON is legitimate
     as form input, as an API or view payload, and in test fixtures. It is not a
     persisted schedule.

- **What P3.5 actually changed.** The schema needed nothing: there was no
  contradictory column to migrate away, so **no corrective migration was
  created** and the module stays at 0.4.0 / schema 3. Inventing a schema 4 to
  drop a column that does not exist would have been theatre. Two code drifts and
  one documentation defect were fixed:

  - the Back Office computed a view variable literally named `is_sellable`,
    which reads exactly like the forbidden column even though nothing persisted
    it. Renamed to `sellable_by_type`, and joined by `sellable_eligible_now` so
    the two questions are visibly different;
  - `PointType::suggestedCapabilities()` was documented as pre-filling the
    creation form but was **never called by production code**. It is now wired
    as an explicit, browser-side preset button on the create form only — the
    administrator sees the resulting checkboxes and submits them. The save path
    still reads only submitted values, and a test asserts it never consults the
    presets;
  - `DOMAIN_MODEL.md` §3 and §4 were rewritten to state the built schema. The
    rejected design is kept as a short, labelled historical note.

- **Alternatives.**
  (a) *Leave it as documentation.* Rejected — that is exactly the state that
  produced this review. A guarantee no test enforces is a comment.
  (b) *Assert only in tests.* Rejected. Tests read `install.sql`; they cannot
  see a column added to a live database by hand or by a future migration. Hence
  the four run-time schema-conformance diagnostics, which read the actual
  `SHOW COLUMNS` output and run **before** the "does the sales point table
  exist" guard, so a broken schema is described rather than skipped.
  (c) *Also report a point type that disagrees with its capabilities.* Rejected,
  and deliberately so: a "shop" that cannot sell in store is unusual, not
  broken. Flagging it would smuggle the type-implies-capability coupling back in
  through the health page. A test asserts no diagnostic reads `point_type`.
  (d) *Invent schema 4 to formalise the closure.* Rejected — a migration that
  changes nothing still has to be run, verified and lived with forever.

- **Consequences.** Each of the four questions now has one answer, and the
  answer can be checked three ways: by reading the schema, by running the suite,
  and by loading the health page. Cost: two named concepts where a reader might
  expect one (`sellable_by_type` versus `sellable_eligible_now`), which is the
  price of not letting them be confused. Cost: four diagnostics that will read
  `ok` for the lifetime of the project if nothing goes wrong — which is what a
  smoke detector does.

  This ADR **binds later phases**. P4 adds quantity in its own table and must
  ask both `LocationType::isSellable()` *and* the stock ledger; neither answers
  the other's question. P5 reads `TS_DEFAULT_SALES_POINT_ID` and must not add a
  column for speed.

- **Relationship to ADR-034, ADR-035, ADR-037, ADR-039.** Those four decided the
  individual representations and remain accurate — the audit confirmed each is
  implemented as written. ADR-040 does not supersede them. It states the
  principle they share, and adds the enforcement they lacked.

---

### ADR-041 — No database foreign key to PrestaShop catalogue tables

- **Date.** 2026-07-31 (P4). **Status.** **accepted** — implemented and verified.
- **Context.** An offer references `product` and, optionally, `product_attribute`.
  The instinct is a foreign key: the database would then guarantee the reference
  resolves, and refuse to delete a product an offer depends on.
- **Decision.** **No foreign key, and no `REFERENCES` clause, from any TWIZA
  table to any PrestaShop table.** `id_product` and `id_product_attribute` are
  plain unsigned integers.
- **Alternatives.**
  (a) *`FOREIGN KEY … ON DELETE RESTRICT`.* Rejected. It would make TWIZA's data
  able to **block a catalogue operation** — a merchant deleting a discontinued
  product would get an opaque database error from a module they were not
  thinking about. TWIZA does not own the catalogue and must not be able to
  veto changes to it.
  (b) *`ON DELETE CASCADE`.* Rejected, emphatically. Deleting a product would
  silently destroy the offers, and from P5 the stock batches and settlement
  history that hang off them. Financial history must not be a cascade target.
  (c) *`ON DELETE SET NULL`.* Rejected: it turns a diagnosable broken reference
  into a silent one.
- **Consequences.** A product deleted in PrestaShop leaves an offer whose
  reference no longer resolves. That is **detected, reported and blocked from
  activation** — `offer_missing_product` reports it, and
  `activationBlockers()` refuses to let it go live — but it is never
  auto-repaired and never cascade-deleted. The operator decides.
  This also continues ADR-025 and ADR-031: the module has no foreign key
  anywhere, to anything.

---

### ADR-042 — An offer, not a seller-owned product

- **Date.** 2026-07-31 (P4). **Status.** **accepted**.
- **Context.** Marketplace modules usually give each seller their own product
  rows, so a "seller product" has its own price, stock, name and images. TWIZA's
  catalogue is **central**: one product is one product, whoever supplies it.
- **Decision.** The entity is `CooperativeProductOffer` and it means *"this
  cooperative can supply that catalogue product on these terms"*. It is
  deliberately **not** named `CooperativeProduct`, and it carries no name, no
  description, no image and no customer-facing price. The product's name comes
  from PrestaShop; the cooperative's name comes from the cooperative.
- **Alternatives.**
  (a) *A seller-owned product per cooperative.* Rejected: it fragments the
  catalogue, duplicates every translation and image, and makes "the same jar of
  honey" several unrelated products to a customer browsing the shop.
  (b) *Name it `CooperativeProduct`.* Rejected for a reason that sounds small
  and is not: a name containing "Product" invites a later phase to give it a
  price, then a stock level, then a page. The name is a design constraint.
- **Consequences.** An offer is joinable to exactly one catalogue product, and
  the customer never chooses a supplier. Which cooperative supplies a given
  order line is an internal allocation decision that arrives in P5–P9.

---

### ADR-043 — A product-level offer stores 0, not NULL

- **Date.** 2026-07-31 (P4). **Status.** **accepted**.
- **Context.** An offer may cover a whole product or one specific combination.
  Uniqueness must hold on (cooperative, product, combination). The natural
  encoding for "no combination" is `NULL` — and it silently breaks the rule:
  **MariaDB treats NULLs as distinct inside a UNIQUE index**, so
  `UNIQUE(coop, product, attribute)` would permit unlimited duplicate general
  offers for the same cooperative and product.
- **Decision.** `id_product_attribute` is `INT UNSIGNED NOT NULL DEFAULT 0`.
  **0 is the sentinel for "the whole product."** It is PrestaShop's own
  convention for the same thing, which is why it will read correctly to anyone
  who knows the platform.
- **Alternatives.**
  (a) *NULL plus an application-level guard.* Rejected: the guarantee would then
  live only in code that must be remembered, and the index would silently agree
  with a duplicate.
  (b) *A generated normalised key column.* Rejected as more machinery than the
  problem needs, and one more thing that can disagree.
- **Consequences.** The UNIQUE index actually enforces the rule, and
  `idByTriple()` normalises to `max(0, …)` so lookup and index agree. **0 is a
  sentinel, not a foreign key** — there is no `product_attribute` with id 0 —
  and the codebase must not use NULL for the same meaning anywhere else.

---

### ADR-044 — A combination offer is the more specific one

- **Date.** 2026-07-31 (P4). **Status.** **accepted** — rule recorded, resolution deferred.
- **Context.** A cooperative may offer a whole product *and* specific
  combinations of it. Something must eventually decide which applies.
- **Decision.** Both may exist. The rule is **specificity: for a given
  combination, an offer naming that combination outranks the product-level
  offer.** A product-level offer creates no quantity and no default stock for
  any combination.

  P4 **records the rule and does not implement a resolver.** There is no
  purchasing in P4, so a resolution service would be untested machinery whose
  first real caller arrives two phases later.
- **Validation that is enforced now.** A combination must belong to its own
  product; a product with no combinations may only carry a product-level offer;
  and the triple is unique.
- **Consequences.** P5+ implements resolution against this stated rule rather
  than inventing one. The alternative — forbidding overlap — was rejected
  because "this cooperative supplies the 370g jar at a different price" is an
  ordinary commercial fact.

---

### ADR-045 — `default_supply_mode` is a default, frozen later on the batch

- **Date.** 2026-07-31 (P4). **Status.** **accepted**.
- **Context.** Consignment, purchased and made-to-order describe how goods are
  owned and paid for. Put that on the offer and it looks like a permanent fact
  about the goods. It is not: terms get renegotiated, and stock received last
  month under consignment stays consignment forever.
- **Decision.** The column is named **`default_supply_mode`**, not
  `supply_mode`. It is the arrangement *this offer proposes*. When P5 receives a
  `StockBatch`, it must **copy the value onto the batch and freeze it there**.
  Nothing may read the offer to learn how existing goods are owned.
- **Consequences.** Renegotiating an offer changes future batches only, which is
  the only correct behaviour once settlements exist. The name is doing the work:
  a future reader asking "what is the supply mode of this batch?" is pushed
  toward the batch. **No supply mode creates stock** — `made_to_order` permits a
  later absence of stock, but does not make an offer available; availability
  needs stock, and stock is P5.

---

### ADR-046 — Purchase-price history is append-only

- **Date.** 2026-07-31 (P4). **Status.** **accepted**.
- **Context.** The acquisition price is what TWIZA owes a cooperative. Editing it
  in place with no trace means a disputed settlement cannot be reconstructed —
  and the dispute is exactly when the record is needed.
- **Decision.** `ts_offer_price_history`, **append-only**. Every price change
  inserts a row (old, new, currency, employee, optional reason, timestamp). The
  **first row of any offer carries `old_price = NULL`**, which is how "this is
  the opening price" is expressed — not `0`, which would claim the price rose
  from zero. No `UPDATE` and no `DELETE` against the table exists anywhere in
  the module, except the fixture cleaner removing a `TEST-` offer together with
  its history, and the Back Office offers no control that could produce one.
- **Implementation note that matters.** PrestaShop's `Db::insert()` writes `''`
  for a PHP `null` unless `$null_values = true`, and a `DECIMAL` column reads
  `''` back as `0.000000`. The opening row therefore requires that flag —
  without it the "opening price" semantics are silently lost. This was found in
  live verification, not by reading the code.
- **Consequences.** Any acquisition price ever agreed can be reconstructed.
  Saving without changing the price appends nothing, so the journal records
  changes rather than saves. **P5 copies the offer's *current* price onto a
  batch and freezes it**; it must never walk the history to re-price an old
  batch. Two diagnostics watch the invariant: every offer has an opening row,
  and the newest row agrees with the offer's current price.

---

### ADR-047 — Production capacity is not stock

- **Date.** 2026-07-31 (P4). **Status.** **accepted**.
- **Context.** "This cooperative can make about 200 jars a month" is genuinely
  useful for planning, and dangerously close in shape to a stock level. A
  quantity with a period looks subtractable.
- **Decision.** `production_capacity_quantity` and `production_capacity_period`
  are **planning information only**. They are never decremented, never reserved
  against, never consulted to decide whether something can be sold, and never
  summed into availability. Both are optional, and it must be both or neither: a
  number with no period says nothing.

  Four things are kept explicitly apart:

  | Concept | Meaning | Phase |
  | --- | --- | --- |
  | **Capacity** | what could be produced in a period | P4, planning only |
  | **Order limit** | min/max acceptable on one order from this offer | P4, enforced |
  | **Stock** | what physically exists | P5 |
  | **Availability** | what may be sold right now | P7 |

- **Consequences.** No capacity reservation exists and none may be added without
  a decision that supersedes this one. `minimum_quantity` and `maximum_quantity`
  bound an **order line**, not an inventory — which is why they are permitted to
  exist on an entity that stores no quantity.

---

### ADR-048 — Preparation delay is not a delivery promise

- **Date.** 2026-07-31 (P4). **Status.** **accepted**.
- **Context.** `preparation_days_min/max` is the first date-shaped field in the
  system, and every date-shaped field eventually gets shown to a customer.
- **Decision.** It is **how long the cooperative needs to prepare goods**, in
  **calendar days**. It excludes transport, handling, carrier lead time, weekends
  and holidays. **P4 computes no delivery date and shows nothing to a customer.**
  Made-to-order offers require `max >= 1`, because goods that do not exist until
  ordered take non-zero time to make.
- **Consequences.** A later delivery promise composes this with transport and a
  working-day calendar; it does not read this field alone. A test asserts no file
  derives a `delivery_date`, `estimated_delivery` or `promise_date` from it.
  Working days and holidays are deliberately absent: introducing a calendar here
  would mean a second, half-built one when carriers arrive.

---

### ADR-049 — The product selector is bounded from the first line

- **Date.** 2026-07-31 (P4). **Status.** **accepted**.
- **Context.** The store has 69 products. A `SELECT *` dropdown is fine at 69 and
  a catastrophe at 20,000, and the boundary is invisible until it is crossed —
  usually in production, by someone who did not write the form.
- **Decision.** `ProductCatalogue` is a **service**, isolated from the
  controller, with a hard `SEARCH_LIMIT` of 50, a `MIN_SEARCH_LENGTH` of 2, and a
  `listProducts()` that returns `total` and `truncated` so the form can **say it
  is showing a subset** rather than implying it is showing everything.
- **Alternatives.**
  (a) *A full dropdown, "it's only 69 products".* Rejected: correct today, and
  nothing about it would signal when it stopped being correct.
  (b) *A full AJAX autocomplete now.* Deferred, not rejected. It is the right
  end state, and the service boundary is placed so that adding it changes one
  class. At 69 products it would be machinery ahead of need.
- **Consequences.** The Back Office currently shows the first 50 products with a
  visible truncation notice. **A searchable selector is required before the
  catalogue grows**, and `searchProducts()` already exists for it. No public API
  and no front-office endpoint is exposed.

---

### ADR-050 — Catalogue data quality is reported, never repaired

- **Date.** 2026-07-31 (P4). **Status.** **accepted**.
- **Context.** P0 found real problems in the catalogue: 65 of 69 products on a
  US demo tax group, no product carrying a reference, no EAN or UPC anywhere.
  Offers are the first feature to care.
- **Decision.** The offer form and the health page **warn**; P4 **repairs
  nothing**. Only two failures block activation, and both are structural rather
  than editorial:

  | Condition | Effect |
  | --- | --- |
  | product no longer exists | **blocks activation** |
  | combination missing, or belongs to another product | **blocks activation** |
  | product disabled in the catalogue | warns |
  | product or combination has no reference | warns |
  | product has no name in the default language | warns |
  | product uses a flagged tax rules group | warns |

- **Consequences.** A tax group is a **business decision with financial
  consequences**, and a module that silently rewrites one is a module that
  silently changes what customers are charged. Missing references are a
  cataloguing task. Both are surfaced where someone can act on them and left
  alone. If a data-quality gate is later required before activation, it becomes
  an explicit business rule, not a quiet repair.

---

### ADR-051 — Acquisition price: DECIMAL(20,6), MAD, internal only

- **Date.** 2026-07-31 (P4). **Status.** **accepted**.
- **Context.** `purchase_price` is money that will become a settlement figure.
  Three ways to get it wrong: store it as a float, leave the currency implicit,
  or let it leak to a customer.
- **Decision.**
  - **`DECIMAL(20,6)`, never `FLOAT` or `DOUBLE`.** Binary floats cannot
    represent 0.1 exactly; a price that survives arithmetic into a settlement
    total must not drift. The scale matches PrestaShop's own price precision.
  - **`currency_iso` is stored explicitly and must be `MAD`.** V1 is Morocco
    only, so this column is constant today — and that is exactly why it is
    stored: a frozen price with an implicit currency becomes ambiguous the day a
    second currency appears, and the historical rows would be unrecoverable. **No
    currency conversion is implemented.**
  - **The acquisition price is internal.** It is never shown to a customer,
    never used as a selling price, and the selling price is never stored in this
    module. `selling_price`, `retail_price`, `price_ttc` and `customer_price`
    are rejected as payload keys.
- **Consequences.** An active offer requires a price greater than zero; a draft
  may carry zero while it is being prepared. P5 copies the current price onto a
  `StockBatch` and freezes it there (ADR-020).

---

### ADR-052 — Administration completeness is a correctness property

- **Date.** 2026-07-31 (P4.5). **Status.** **accepted**.

- **Context.** P4 shipped an offer form whose product `<select>` was populated
  by a method returning at most 50 rows against a 69-product catalogue. Nineteen
  products were unselectable. The form displayed a truncation notice, and the
  phase report listed the searchable selector as a known limitation.

  It was not a limitation. It was a defect: the feature could not express a
  legitimate business fact — "this cooperative supplies *that* product" — for
  27% of the catalogue. A bound that silently excludes real data is a
  correctness problem wearing a performance problem's clothes.

  `searchProducts()` already existed and **nothing called it**. That is the
  same shape as `PointType::suggestedCapabilities()` in P3.5: a capability
  written, documented as wired, and never connected.

- **Decision.** Four rules, applying beyond this form:

  1. **A bound that excludes data is a defect, not a limitation.** Pagination,
     search and "show more" are acceptable; silently omitting rows is not. If
     an administrative control cannot reach every record it governs, it is
     incomplete regardless of how the notice is worded.
  2. **A capability is not delivered until something calls it.** Unwired code
     is not a feature; it is a plan that reads like one. Where a phase writes a
     method for a later caller, the documentation must say it is unwired.
  3. **The client selects; the server decides.** A JavaScript selector fills a
     hidden field. Every id it produces is revalidated server-side against the
     database on save. Deleting the script must weaken no rule.
  4. **A failure path must be able to report its own failure.** Error
     collection is part of the contract, not incidental — the
     `$module->_errors[]` fatal was invisible precisely because it only fired
     when something had already gone wrong.

- **Alternatives.**
  (a) *Raise the limit to 500 and move on.* Rejected: correct until the
  catalogue grows, and nothing would signal when it stopped being correct —
  which is exactly how the 50 arrived.
  (b) *Load the whole catalogue.* Rejected for the reason ADR-049 gives.
  (c) *A public REST endpoint.* Rejected: the requirement is a Back Office
  form, and a public endpoint would expose the catalogue to anyone.

- **Consequences.** The selector is a bounded, escaped, deterministically
  ordered search on three Back Office actions, each behind an authenticated
  employee, a valid admin token and a `viewAccess()` check. An exact numeric id
  bypasses the minimum length, which is what makes every product reachable
  whatever its name. Ordering ends with the primary key so pagination cannot
  duplicate or skip a row.

  Three diagnostics now watch the closures: the selector service being absent,
  the migration error collector being absent, and an intended NULL persisted as
  a misleading zero. Each fails silently by nature, so each is checked directly
  rather than left to be noticed.

  This ADR **binds later phases**: any P5+ administrative screen listing stock
  batches, movements or settlements must be able to reach every row it governs.

---

### ADR-053 — The ledger is the source of truth, and it is append-only

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Context.** The obvious model is a `quantity` column on the batch that goes
  up and down. It is also the model that cannot answer "how did we get here?",
  and the one where a lost UPDATE silently destroys stock.
- **Decision.** **There is no "set the quantity" operation.** Every change is a
  new, immutable `StockMovement` carrying a signed delta. The quantity of
  anything — a batch, a batch in one location, an offer — is `SUM(quantity_delta)`
  computed on demand. **No mutable quantity or balance column exists anywhere**,
  and a test asserts the absence for both tables.

  Append-only means: no `updateMovement()`, no `deleteMovement()`, no Back
  Office control that edits or removes a row, and no reason field that can be
  rewritten after the fact. The single `DELETE` against the movement table is
  the fixture cascade, reachable only from the CLI cleaner behind the `TEST-`
  marker.
- **Alternatives.**
  (a) *A mutable quantity column.* Rejected: it loses history, and two
  concurrent writes lose stock.
  (b) *A ledger plus a cached balance column.* Rejected for P5. A projection is
  legitimate at scale, but it must be derived, fully rebuildable, and never the
  source of truth — and with zero rows today it would be machinery guarding
  against a performance problem that does not exist.
- **Consequences.** Every quantity is reconstructible from the movements that
  produced it. Cost: a balance is a `SUM` rather than a column read. If a
  projection becomes necessary, it is added as a derived, rebuildable read
  model with its rebuild procedure documented — never as a second truth.

---

### ADR-054 — A batch freezes the offer's economics

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Context.** A batch is received under an offer. If it read the offer's price
  when a settlement was computed, renegotiating the offer would silently rewrite
  what is owed for goods received months earlier.
- **Decision.** At creation a batch **copies and freezes** the cooperative id,
  product id, combination id, purchase price, currency and default supply mode
  from the offer. Every one is a `*_snapshot` column. **Nothing re-reads the
  offer for an existing batch**, and `updateBatch()` cannot write a snapshot
  column — the method simply does not include them.
- **Consequences.** Verified live: editing the fixture offer from `8.400000`
  consignment to `99.990000` purchased left the batch reading `8.400000`
  consignment. An offer may be edited or archived freely without falsifying
  history. Cost: the same values are stored twice, which is the point —
  redundancy is what makes the record independent.

---

### ADR-055 — Signed integer deltas, from a closed vocabulary

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Decision.** `quantity_delta` is a **signed INT**: inbound positive, outbound
  negative, **never zero**. Each of the seven P5 movement types fixes the sign it
  may carry, and a mismatch is refused rather than stored.

  Seven further types — `receipt_in`, `sale_out`, `customer_return_in`,
  `supplier_return_out`, `damage_out`, `quarantine_transfer`, `fulfilment_out` —
  are **named but not usable**. Naming them stops a later phase inventing a
  colliding string; refusing them stops anything posting a movement whose
  workflow does not exist yet.
- **Alternatives.** *A DECIMAL quantity.* Deferred: PrestaShop quantities are
  integers, and weight-based goods need a unit-of-measure model that P5 does not
  have. Adding decimals later is an additive column change; guessing now is a
  half-built feature.

---

### ADR-056 — `opening_in` is not a receipt

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Context.** P5 needs some way to put stock into the ledger, but real
  receiving — with supplier delivery, quality acceptance and quarantine — is P6.
- **Decision.** `opening_in` exists for **verification, initial migration and
  administratively-authorised opening stock**. It is not a receipt from a
  cooperative, and the Back Office says so on the page. It targets only
  `sellable` or `general` locations, requires a reason and an actor, and creates
  the batch and its opening balance in **one transaction**.
- **Consequences.** P6 adds `receipt_in` as the normal path. `opening_in` then
  becomes what it already is: an administrative exception with its own audit
  trail. No bulk import exists, deliberately.

---

### ADR-057 — Idempotency keys, enforced by the database

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Context.** P0 recorded risk R2: `quickorder` has no idempotency guard, so a
  double-submitted form creates two orders today. Once stock hangs off that
  path, a double submit consumes stock twice.
- **Decision.** Every movement carries a **stable** `idempotency_key`, and the
  column is **UNIQUE in the schema**. The guarantee is therefore in the
  database, not in PHP: two concurrent inserts cannot both win.

  Beside it sits a `payload_fingerprint`. **Same key + same payload** is a
  genuine retry and returns the existing movement (`already_applied`). **Same
  key + different payload** is a programming error and is refused
  (`idempotency_conflict`) and logged.

  The fingerprint deliberately excludes the timestamp and the actor: retrying a
  minute later, or from another session, is still the same operation. A key must
  never be derived from the clock — it would change on the retry and defeat the
  mechanism entirely.

  A transfer derives two per-side keys from one operation key, so a retry
  reproduces both and cannot half-apply.
- **Consequences.** Verified live: re-sending the same key with the same payload
  produced no second movement and left the balance at 10; re-sending it with a
  different payload was refused.

---

### ADR-058 — Negative stock is prevented under a row lock

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Context.** The obvious check — `SELECT SUM(...)`, compare, then `INSERT` —
  is wrong under concurrency. Two requests can both read a sufficient balance
  and both write, and the stock goes negative with no error anywhere.
- **Decision.** Every outflow follows a fixed sequence: **open a transaction →
  lock the batch row with `SELECT … FOR UPDATE` → recompute the balance inside
  the transaction → check `balance + delta >= 0` → insert → commit.**
  The balance is recomputed *after* the lock; a value read before it is
  worthless.

  The lock uses `executeS()`, not `getRow()`: PrestaShop appends `LIMIT 1`,
  which is a syntax error after `FOR UPDATE` — the defect found in P2.5.
- **Consequences.** Verified live: with 7 in stock, an attempt to take 8 was
  refused and the balance stayed 7. Cost: every outflow serialises on its batch
  row. That is the correct trade — a batch is exactly the granularity at which
  stock contention is real.

---

### ADR-059 — Deterministic lock ordering

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Context.** A transfer locks two locations. Two transfers between the same
  pair in opposite directions, each locking its own source first, deadlock.
- **Decision.** Locks are always taken in **ascending id order** — batches by
  `id_ts_stock_batch`, then locations by `id_ts_storage_location`. Ordering is
  applied in code (`sort($ids, SORT_NUMERIC)`), not left to the order the caller
  happened to pass.
- **Consequences.** Two operations touching the same rows acquire them in the
  same sequence, so one waits instead of both dying. Every future multi-row
  operation must obey the same rule.

---

### ADR-060 — Internal transfers stay within one sales point

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Context.** A transfer writes an outflow and an inflow at the same instant.
  Between two storage locations of the same depot that is accurate. Between
  Casablanca and Agadir it is a lie: the goods are on a lorry, belonging to
  neither.
- **Decision.** In P5 a transfer may only move stock **between storage locations
  of the same sales point**. A cross-point transfer is refused with an
  explanation.
- **Alternatives.** *Allow it and treat the ledger as administrative.* Rejected:
  the ledger would report stock as present at the destination before it arrived,
  and P7's availability would sell it.
- **Consequences.** Moving goods between sales points needs a shipment workflow
  with goods-in-transit, which is a later phase. Until then the restriction
  keeps the ledger honest about where things physically are.

---

### ADR-061 — No `StockAvailable` synchronisation before P7

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Context.** PrestaShop's `stock_available` drives what customers can buy. The
  tempting move is to mirror the TWIZA ledger into it as soon as the ledger
  exists.
- **Decision.** **P5 writes nothing to `stock_available`.** No hook, no cron, no
  API call, no front-office output. A test scans every module file for a write
  or a `StockAvailable::update()` call, and a run-time diagnostic reports one if
  it ever appears.
- **Why the order matters.** The ledger records **physical quantity**. What may
  be sold is a different number: it excludes quarantined goods, damaged goods,
  returns awaiting inspection, and anything in a non-sellable location. That
  distinction needs quality acceptance (P6) and a sellability decision (P7).
  Mirroring physical quantity into `stock_available` now would publish
  quarantined stock as buyable — the failure would be invisible until a customer
  bought something that should not have been sold.
- **Consequences.** The two systems stay separate until something can correctly
  translate between them. Verified live: an MD5 fingerprint over
  `stock_available` was identical before and after the whole P5 verification.

---

### ADR-062 — Corrections are compensating movements

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Decision.** A wrong movement is **never edited or deleted**. A correction
  posts a **new** movement with the opposite sign, referencing the original
  through `reverses_movement_id`, carrying its own idempotency key, a reason and
  an actor.

  A movement may be reversed **once**. Correcting one side of a transfer
  corrects **both**, because half a transfer is not a state the ledger should be
  able to reach.

  A correction obeys every other rule, including negative-stock prevention:
  reversing an inflow whose goods have since left is **refused**, not silently
  allowed to drive the balance negative.
- **Consequences.** The ledger shows what happened *and* what was corrected,
  which is what an audit needs. Verified live: correcting a −3 adjustment
  returned the balance to 10, a second correction of the same movement was
  refused, and the original row was unchanged.

---

### ADR-063 — Application-level immutability, stated honestly

- **Date.** 2026-08-01 (P5). **Status.** **accepted**.
- **Decision.** The ledger is append-only **through the application**. It is
  **not** tamper-proof against direct SQL: the module's database user holds
  `UPDATE` and `DELETE` on its own tables — PrestaShop requires broad
  privileges, and the fixture cascade needs `DELETE`.
- **What exists instead.** Detection. Diagnostics report negative balances,
  unbalanced transfer pairs, movements reversed twice, corrections that do not
  exactly reverse their original, sign/type mismatches, duplicate idempotency
  keys, and movements created before the batch they belong to.
- **Consequences.** Genuine tamper-evidence would need a separate database user,
  triggers refusing `UPDATE`/`DELETE`, or per-row hash chaining. None is
  implemented. Saying so plainly is better than implying a guarantee the code
  does not make — the same position taken for price history in P4.5.

---

### ADR-064 — A transfer is one logical operation of two movements

- **Date.** 2026-08-01 (P5.5). **Status.** **accepted**.
- **Context.** P5 allowed `correct()` to reverse a single movement, whatever it
  was. Given one side of a transfer it wrote one compensating movement, leaving
  the ledger claiming goods had arrived somewhere they never left. Reproduced
  before the fix.
- **Decision.** A transfer is **one operation represented by two movements**
  sharing a `correlation_key`. The generic single-movement correction path
  **refuses** a transfer side with `transfer_pair_required`, before opening a
  transaction. Transfers are corrected only through `correctTransfer()`, which
  resolves the whole pair.
- **Why refuse rather than redirect.** Silently routing the request to the pair
  path would mean the operator asked for one operation and got another. The
  refusal names the correct operation instead.
- **Malformed pairs.** If the stored pair is not sound — one side, more than
  two, mismatched batches, same location, quantities that do not cancel,
  different correlation keys — automatic correction is **refused entirely** and
  the shape is reported by a diagnostic. A partial compensation would turn one
  broken record into two. There is no automatic repair.
- **Consequences.** Half a transfer is no longer a reachable state through the
  application. Verified live: a single-side correction returned
  `transfer_pair_required` and wrote nothing; a lone injected transfer side
  returned `malformed_transfer` and was flagged by
  `stock_transfer_incomplete_pair`.

---

### ADR-065 — A transfer correction is one atomic compensating pair

- **Date.** 2026-08-01 (P5.5). **Status.** **accepted**.
- **Decision.** Correcting a transfer writes `correction_in` at the original
  source and `correction_out` at the original destination, equal in magnitude,
  in **one transaction**. Either both exist or neither does.
- **Identity.** The operation identity is **derived**, never supplied:
  `transfer-correction:<original-correlation-key>`, with per-side keys
  `<operation-key>:source` and `<operation-key>:destination`. Nothing comes from
  the clock or from which side the operator clicked, so a request through either
  original movement computes the same keys and the second returns the first's
  result. The prefix lives in `IdempotencyKey::TRANSFER_CORRECTION_PREFIX`, read
  by both the service and the integrity SQL.
- **Repeat versus conflict.** A repeat is confirmed by comparing the stored
  `payload_fingerprint` with the fingerprint of what the request would write:
  equal → `already_applied` and the existing pair; different →
  `idempotency_conflict`; only one half present → `malformed_transfer`, not a
  silent completion.
- **Locking.** Batch `FOR UPDATE`, then **both** locations ascending by id, then
  the destination's balance is recomputed inside the transaction. Reversing a
  transfer whose goods have since left the destination is refused with
  `insufficient_stock` rather than allowed to go negative.
- **Consequences.** Verified live: correcting from the OUT id wrote `#32`/`#33`
  and restored 10/0; the same request through the IN id returned
  `already_applied` with the same two ids and no new movement; forcing the
  second insert to fail left neither side behind, and the retry then succeeded.

---

### ADR-066 — One logical opening operation per batch

- **Date.** 2026-08-01 (P5.5). **Status.** **accepted**.
- **Context.** P5 accepted a second `opening_in` with a different idempotency
  key — balance 10 became 15 — and `post()` accepted `opening_in` directly,
  bypassing the opening path entirely. Both reproduced before the fix.
- **Decision.** A batch has **at most one** logical opening operation.
  `openBatchWithOpeningBalance()` is the only way to create one, and `post()`
  refuses `opening_in` outright. The count is taken inside the transaction,
  after the batch lock, so two concurrent requests cannot both pass it.
- **Outcomes.** Same operation re-sent → `already_applied`. Same key, different
  payload → `idempotency_conflict`. A different second opening →
  `opening_conflict`. A later increase is a `manual_adjustment_in`.
- **Transactional consistency.** The movement is inserted **before** the
  `draft → open` transition, both inside one transaction. A batch can therefore
  never be open with no opening movement. For the same reason the Back Office
  refuses a manual `draft → open` status change on a batch that has no opening.
- **Eligibility.** Only `draft` and `open` may receive one. `blocked` is refused
  **explicitly**, not through `BatchStatus::accepts()`, which permits inflow
  into a blocked batch — right for a receipt, wrong for a claim about the past.
- **Consequences.** Verified live: the opening posted once, re-sent
  idempotently, and a different second opening was refused with the balance
  unchanged at 10.

---

### ADR-067 — An opening balance is administrative, not receiving

- **Date.** 2026-08-01 (P5.5). **Status.** **accepted**.
- **Decision.** `opening_in` **declares stock that already exists**. It is never
  a receipt from a cooperative. Three provenances are legitimate, each pinned to
  its own actor: `opening`+`employee`, `migration`+`migration`,
  `fixture`+`fixture`.
- **No unattended creation.** `system` appears in none of them. No unattended
  process may silently bring physical stock into existence; an employee opening
  must additionally name the employee who authorised it.
- **Implies nothing else.** An opening creates no receiving record, no quality
  acceptance, no customer availability, and writes nothing to
  `stock_available` (ADR-061 still holds). P6's receiving will use `receipt_in`,
  which remains reserved and refused by `MovementType::isValid()`.
- **Said out loud in the interface.** The Back Office section is titled
  *Administrative opening balance*, states that it is not supplier receiving,
  requires a reason and an explicit server-checked confirmation, and disappears
  once the batch has its opening — there is no "add another opening" anywhere.
- **Consequences.** The distinction is enforced (service), visible (Back
  Office), and audited (`stock_opening_reference_actor_mismatch` and six other
  read-only checks), rather than being a naming convention.

---

### ADR-068 — Module version metadata must match the declared code

- **Date.** 2026-08-01 (P5.75). **Status.** **accepted**.
- **Decision.** These three must always be equal: the version the code declares
  (`TwizaSolidarity::MODULE_VERSION`), the version PrestaShop has registered
  (`PREFIX_module`.`version`), and the module's own mirror
  (`TS_MODULE_VERSION`). Any disagreement is a defect, not a cosmetic detail.
- **Why it matters.** `PREFIX_module`.`version` is the *only* input to
  `Module::needUpgrade()`. While it read `0.4.0` against code at `0.6.0`,
  PrestaShop believed two upgrades were outstanding and offered them — an
  upgrade that had already happened. Had either script not been idempotent,
  accepting that offer would have re-run a migration on a live store; had
  either returned `false`, `runUpgradeModule()` would have **disabled the
  module**.
- **Consequences.** The equality is enforced by `ModuleVersionReconciler` and
  watched by three read-only checks. Verified live: the row went `0.4.0` →
  `0.6.0`, and `Module::needUpgrade()` now returns null.

---

### ADR-069 — Schema version and module version are separate but coherent

- **Date.** 2026-08-01 (P5.75). **Status.** **accepted**.
- **Decision.** The two remain independent. Code changes without schema changes
  — P5.5 shipped a whole phase with no migration — so a module version is not a
  schema version and the two must not be derived from each other.
- **The authority for each.** `ts_schema_version` is the truth about the
  schema; `TS_SCHEMA_VERSION` is a **mirror** of it, refreshed *from* the
  registry and never from a declared constant. `TwizaSolidarity::SCHEMA_VERSION`
  is what the code expects to find, and a disagreement with the registry is a
  reported defect rather than something to overwrite.
- **Coherence, not equality.** The relationship that must hold is: the schema
  the declared version implies is fully applied. That is what
  `ModuleVersionReconciler::verify()` proves — table by table, column by column,
  index by index — before any metadata is written.
- **Consequences.** Reconciling a module version never advances a schema
  version, and never can: the reconciler contains no `CREATE`, no `INSERT` and
  no reference to the history table.

---

### ADR-070 — A CLI upgrade harness must complete the PrestaShop lifecycle

- **Date.** 2026-08-01 (P5.75). **Status.** **accepted**.
- **Context.** P4 and P5 were applied by scripts that called
  `upgrade_module_0_5_0($module)` and `upgrade_module_0_6_0($module)` directly.
  Those functions do the module's own bookkeeping — schema history,
  `TS_SCHEMA_VERSION`, `TS_MODULE_VERSION` — so everything the module owns was
  correct. But `PREFIX_module`.`version` is written only by
  `Module::upgradeModuleVersion()`, reachable only from
  `Module::runUpgradeModule()` and `loadUpgradeVersionList()`, and nothing
  called either. The row silently kept `0.4.0` for two phases.
- **Decision.** Upgrades run through `cli/upgrade.php`, which drives
  `initUpgradeModule()` → `runUpgradeModule()` → `upgradeModuleVersion()` —
  the same three calls `ModuleManager::upgradeMigration()` makes — or through
  the Module Manager itself. Calling an `upgrade_module_*()` function directly
  is not an upgrade; it is half of one.
- **The CLI gap it closes.** `initUpgradeModule()` gates on `$module->installed`
  and `$module->database_version`, which the Back Office populates when it
  builds the module list and a bare CLI bootstrap leaves null. The script sets
  them from the module table first. It also re-enables the module if a failed
  upgrade disabled it, because on a live store that outcome must never be
  silent.
- **Consequences.** The fix is durable rather than one-off: the next phase
  cannot repeat the mistake by using the tool the module ships. Verified live —
  the lifecycle ran both upgrades idempotently and set the row to `0.6.0`, after
  which the explicit reconciler reported `already_coherent`, having found
  nothing left to do.

---

### ADR-071 — Metadata reconciliation requires schema proof, and writes no history

- **Date.** 2026-08-01 (P5.75). **Status.** **accepted**.
- **Decision.** `ModuleVersionReconciler` writes `PREFIX_module`.`version` and
  `TS_MODULE_VERSION`, and nothing else, and only after proving that every
  schema the declared version implies is already fully applied: 18 tables, one
  history row per version with no duplicate and no gap, every table each
  recorded version introduced, the required columns, and the UNIQUE indexes on
  `code` and `idempotency_key`.
- **Why the index check.** P5 claims a retry cannot post a movement twice
  *because the database refuses it*. If that index were missing the claim would
  be false, and stamping the installation `0.6.0` would be endorsing a guarantee
  that is not enforced. A version number is a claim about what the code
  guarantees, so it may only be written when the guarantees exist.
- **It never writes schema history.** Not one row, ever. History records what
  actually happened, including that schema 3 was applied while the module was
  `0.4.0`. Inventing a row so the metadata looks tidy would destroy the only
  record of the real sequence — the record this phase's root-cause analysis was
  built from.
- **Not a general bypass.** It cannot create a table, run a migration or
  advance a schema version, and refuses outright when anything is incomplete,
  ahead of the code, duplicated or missing. The supported path is the lifecycle
  (ADR-070); this is the guard in front of it and the fallback behind it.
- **Consequences.** Idempotent — a coherent state reports `already_coherent`
  and writes nothing. The gate proved itself during development by refusing on
  a wrong column expectation instead of writing anyway.

---

### ADR-072 — Version diagnostics report; they never repair

- **Date.** 2026-08-01 (P5.75). **Status.** **accepted**.
- **Decision.** The ten version checks on the health page are SELECT-only and
  offer no repair button, matching the ledger's integrity checks (ADR-063).
- **Why.** These values disagree for a *reason*, and the reason is what matters.
  A stale module row after a CLI upgrade means the harness was wrong; a history
  row ahead of the code means the wrong code is deployed; a missing upgrade file
  means the release is incomplete. Each needs a different response, and a button
  that makes all three symptoms disappear would hide all three causes.
- **What they show.** Severity and the actual values — "code declares 0.6.0,
  module row reads 0.4.0" — because "these two disagree" without saying what
  they are is not a diagnostic. No credential, path or key is exposed; only
  version strings and upgrade file names.
- **Consequences.** The mismatch that survived two phases would now be visible
  on the health page the moment it appeared. Verified: with the state doubled to
  what P5.75 found, `module_version_row_mismatch` and
  `module_version_stale_schema_current` both fire; against the real reconciled
  installation, all ten read clean.

---

### ADR-073 — A shipment is not stock

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** `ts_stock_shipment` and `ts_stock_shipment_item` record what a
  cooperative is sending and what arrived at the door. Neither holds a quantity
  any report should sum as stock. What is on hand remains, as ever,
  `SUM(quantity_delta)` over the ledger.
- **No stored totals.** Expected quantity is the SUM of the items; received
  quantity is derived from the receiving lines of **committed** sessions only;
  remaining is the difference. A stored total would be a second source of
  truth, and the two would drift the first time a session failed halfway.
- **Consequences.** A shipment can be created, announced, marked arrived and
  cancelled without a single ledger movement. Verified live: a shipment with an
  item expecting 10 left the movement count at 0.

---

### ADR-074 — A receiving count is not the ledger until commit

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** Everything a receiving session records — counts, dispositions,
  inspections, findings — is a statement about what someone saw on the dock.
  The ledger learns nothing until the session is committed, and then it learns
  it all at once.
- **Enforced by separation, not by intention.** `ReceivingSessionService` owns
  counting and inspection and contains no call that writes a movement or a
  batch. `ReceivingCommitService` is the only writer. A test asserts the first
  never reaches the ledger.
- **Consequences.** A half-finished count is not stock, an abandoned session
  leaves nothing behind, and an inspection decision changes no balance.
  Verified live: after counting 10 with a full set of dispositions, the ledger
  still held 0 movements.

---

### ADR-075 — Accepted and quarantined quantities create separate batches

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** A commit creates one batch per stocked disposition. An accepted
  quantity becomes an `open` batch in a sellable or general location; a
  quarantined quantity becomes a `blocked` batch in a quarantine location. They
  never share a batch.
- **Why.** One may be sold and the other may not, and a single batch cannot be
  both `open` and `blocked`. Merging them would make the quarantine decision
  unenforceable at exactly the moment it matters.
- **Consequences.** Both freeze the same commercial snapshots, so the split
  costs nothing in traceability and gains an enforceable status. Verified live:
  7 accepted and 2 quarantined produced two batches, `open` and `blocked`, both
  frozen at `7.500000` / consignment.

---

### ADR-076 — A rejected quantity creates no stock

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** A rejected quantity produces no batch, no movement and needs no
  location. It is recorded on the receiving line because the count must add up
  and the cooperative must be told, and that is all it does.
- **A line that names a location for wholly rejected goods is refused** — a
  destination for goods that never enter the ledger is a contradiction, not a
  harmless extra field.
- **Returns are a later phase.** If a returns workflow ever needs to move
  rejected goods physically, it will post its own movement type; it will not
  retrofit meaning onto this one.
- **Consequences.** Verified live: receiving 10 with 7 accepted, 2 quarantined
  and 1 rejected increased the ledger by **9**, not 10.

---

### ADR-077 — A receipt commit is atomic, and owns its transaction

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** One transaction covers the whole commit: session lock, shipment
  lock, items ascending, lines ascending, revalidation, every batch, every
  movement, the session status and the shipment status. Any failure rolls back
  all of it.
- **The plan is built before anything is written.** Every disposition of every
  line is resolved and validated first, so a quantity error on the last line
  stops the first line being *written* rather than merely undone.
- **Posting inside an open transaction.** MySQL has no nested transactions: a
  `START TRANSACTION` inside an open one implicitly COMMITS it. So the ledger
  offers `postReceiptWithinTransaction()`, which opens no transaction, takes no
  lock and never rolls back — the caller owns all three. That is also why
  `post()` refuses `receipt_in` outright.
- **Consequences.** Verified live with a `Db` that fails the second movement
  insert: status `failed`, zero movements, zero batches, session still
  `ready_to_commit`, shipment not completed — and the retry afterwards
  succeeded.

---

### ADR-078 — A receipt is `receipt_in`, never `opening_in`

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** `receipt_in` is promoted from reserved to usable and is the only
  movement type receiving posts. It carries `reference_type = receiving`, the
  session id and the receiving line id, and is always positive.
- **An opening is not a receipt.** An opening *declares* stock that already
  exists, administratively (ADR-067); a receipt *records* goods that arrived and
  were inspected. Reusing `opening_in` would erase the distinction the previous
  phase was spent establishing.
- **Neither may be posted through the generic path.** `post()` refuses both:
  each is the tail of an operation with rules the generic path knows nothing
  about.
- **A consequence worth recording.** P5.5's `stock_batch_open_without_opening`
  check assumed an opening was the only way a batch could hold stock, and would
  have flagged every received batch forever. It now accepts either origin. Found
  by running the diagnostics with P6 fixtures in place, not by reading the code.

---

### ADR-079 — Accepted goods go to a sellable or general location only

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** `sellable` and `general` are the only location types an accepted
  quantity may enter. `display` is deliberately excluded, taking the strict
  position the brief offered.
- **Why.** A display shelf is a shop window, not a receiving destination.
  Allowing it would put unsold goods on show before anyone decided they should
  be, and P6 has no policy that says when that is right.
- **Quarantine is exactly `quarantine`,** and every location must be active and
  belong to the shipment's own sales point — goods put away at a different point
  than they arrived at are lost, whatever the ledger says.
- **Expired goods cannot be accepted** into either type. They may be
  quarantined or refused. Near-expiry is a finding, not a refusal.

---

### ADR-080 — An inspection decision must describe the recorded quantities

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** `accept` means accepted = received; `quarantine` means
  quarantined = received; `reject` means rejected = received;
  `partial_accept` means more than one disposition, or accepted < received. A
  decision that contradicts the line is refused, not stored and flagged later.
- **One implementation.** `InspectionDecision::matchesQuantities()` is the only
  place the rule lives, so the service, the validator and the diagnostics all
  reach the same verdict from the same code.
- **Suggesting is not deciding.** The Back Office offers the decision the
  quantities imply, and the service still refuses one that disagrees. An
  interface that silently corrected the inspector would be recording a judgement
  nobody made.
- **Consequences.** Verified live: `accept` against 7 accepted / 2 quarantined /
  1 rejected was refused, naming all four numbers.

---

### ADR-081 — A critical finding cannot coexist with full acceptance

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** If any finding on a line is `critical`, the line may not accept
  everything it received. P6 refuses the combination outright rather than
  implementing the override policy the brief left optional.
- **Why refuse rather than warn.** An override policy needs someone with the
  authority to grant it and a record of who did; neither exists yet, and a
  warning nobody must act on is how a critical finding becomes routine.
- **The finding is not the problem.** The same critical finding is perfectly
  sound when the affected quantity was quarantined or refused — which is the
  point.
- **Consequences.** If an override is ever wanted, it arrives as an explicit,
  recorded decision with an actor, not as a relaxation of this rule.

---

### ADR-082 — Receipt identity is derived, so a replay is safe

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** Every batch code and every movement key a commit creates is
  derived from the session's own idempotency key, the line and the disposition:
  `receipt:<session-key>:l<line>.<disposition>`, and
  `RCV-<shipment>-<A|Q>-<hash>`. Nothing reads the clock or a random source.
- **Why it matters here.** A receiving screen is used on a phone in a warehouse
  doorway. The response gets lost, the operator presses the button again, and a
  replayed commit must find its own earlier work rather than posting a second
  receipt.
- **The hash is never truncated.** The readable prefix is what gets shortened to
  fit the code length; a truncated hash is a collision waiting to happen.
- **Consequences.** Verified live: a replayed commit returned
  `already_committed` with the same two movement ids, no new batch, and the
  original actor and timestamp untouched.

---

### ADR-083 — One active receiving session, several committed ones

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** A shipment may be received across several **committed**
  sessions, but only one may be **active** at a time. The brief offered a
  simpler single-session fallback; it was not needed.
- **Why one active.** Two people counting the same lorry at once would each see
  half the goods and both be sure they were right. The check runs under the
  shipment lock, so two requests cannot both pass it.
- **Cumulative guards.** What has been received is derived from the lines of
  committed sessions only — an open session's counts are somebody's work in
  progress, not a fact. A new session is refused when nothing is outstanding,
  and a cumulative total beyond what was expected needs a recorded reason.
- **Consequences.** Verified live: 5 then 7 against an expected 12 produced
  `partially_received` then `completed`, separate batches per session, and a
  third session was refused.

---

### ADR-084 — Committed receiving records are immutable

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** After a commit, the receiving line quantities, the inspection,
  the findings and the batch snapshots are permanent. Every write path checks
  `SessionStatus::isEditable()` first, the repository has no `updateFinding()`,
  `deleteLine()`, `deleteSession()` or `deleteInspection()`, and the Back Office
  renders a committed session with nothing to click.
- **A replay rewrites nothing.** `describeCommitted()` reads and reports; it
  performs no insert, update, status change or batch resolution, so the actor,
  the timestamps and the inspection recorded by the execution that actually did
  the work are left alone.
- **Correction is a new record.** An incorrect committed receipt is corrected by
  a compensating ledger movement referencing the receiving session — the same
  discipline the ledger has followed since P5 (ADR-062) — or by a receiving
  correction workflow, which P6 does not build.
- **Consequences.** There is no edit form to mis-click, which is the only kind
  of immutability an operator can see.

---

### ADR-085 — A receipt never merges into an existing batch

- **Date.** 2026-08-01 (P6). **Status.** **accepted**.
- **Decision.** Every committed disposition creates its own batch. P6 does not
  look for an existing batch with matching economics, lot and dates to add to.
- **Why.** A recall asks "which goods, from which delivery, on which day". A
  batch that accumulated three deliveries can only answer "some of these". The
  brief lists seven attributes that must force a new batch; never merging
  satisfies all seven and needs no rule about the eighth.
- **The cost, stated.** More batches. That is a reporting inconvenience;
  mixing lots is a traceability failure, and the two are not comparable.
- **Consequences.** Verified live: two sessions against the same shipment item,
  same offer and same lot produced separate batches (#22 and #23), as intended.

---

### ADR-086 — Availability is a read model over the ledger

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** Availability is DERIVED on every call from
  `SUM(quantity_delta)`. There is no availability table, no projection and no
  cache, and P7A added no schema — module 0.7.1 ships with schema still at 6.
- **Why no stored copy.** A second copy of a quantity eventually disagrees with
  the ledger, and then nobody can tell which is right. The module has refused a
  mutable balance since P5 (ADR-053); a "sellable" column would be the same
  mistake wearing a different name.
- **Consequences.** Every answer is as current as the ledger. It also means
  availability cannot be queried without the ledger being reachable, which is
  the correct dependency. Verified: no `INSERT`, `UPDATE`, `DELETE`,
  `insert()`, `update()` or `delete()` appears in any file the phase owns.

---

### ADR-087 — Physical stock is not sellable stock

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** P7A reports twelve named quantities and never a single word
  called `available`. `physical_on_hand` and `sellable_candidate` are different
  numbers, and both are always reported.
- **Why.** Seventeen units on hand can be seven units sellable — the rest
  quarantined, on display, damaged, or in general storage. Collapsing those into
  one figure is how a shop sells goods it is holding for a reason.
- **Consequences.** Every consumer must choose which number it means, which is
  the intent. Verified live: 17 physical, 7 sellable, with the ten excluded
  units each reported under their own reason.

---

### ADR-088 — General and display stock are excluded by policy V1

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** Only a `sellable` location counts. `general`, `display`,
  `receiving`, `quarantine`, `damaged` and `returns` are all excluded.
- **`general` is the deliberate one.** A general store is where things are put
  when nobody has decided what they are for. Publishing it would sell goods on
  the strength of an absent decision, and "it is probably fine" is not a stock
  policy.
- **`display` likewise.** A shop window is not saleable stock; the same jar
  cannot be both the example and the sale.
- **Consequences.** Some real, sound stock is reported unsellable — and
  reported *as such*, under `location_general_non_sellable` and
  `location_display`, with two warning-level diagnostics so nobody is surprised
  by the gap between physical and sellable. Widening this is a V2 decision, not
  an edit to V1.

---

### ADR-089 — Every excluded unit carries a reason, and the totals reconcile

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** Every unit the service looks at leaves with one of eighteen
  closed reasons. A result carries the full breakdown — by location type, by
  sales point, by cooperative, and by exclusion reason — and computes whether
  it reconciles.
- **The identities.** `sum(by_location_type) = physical`,
  `sellable + total_excluded = physical`,
  `sum(by_sales_point.physical) = physical`, and `sellable <= physical`.
- **Why it is a field, not a comment.** If the arithmetic breaks, the result
  says `reconciles: false` and a diagnostic fires, rather than a wrong number
  being quietly reported. A total nobody can account for is worse than no
  total.
- **Consequences.** The report can say "12 physically, 7 sellable; 2
  quarantined and 3 on display" — which was the requirement.

---

### ADR-090 — Availability status is a closed, deterministic vocabulary

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** Seven statuses, decided by one pure function. None of them is
  the word "available".
- **The order is the decision.** A broken catalogue reference is not an
  availability answer at all; sellable stock beats everything; **stock present
  with none sellable** is its own status because it is the honest and most
  easily missed case; and an ordinary offer is reported ahead of a
  made-to-order one, because the weaker promise must not be dressed up as the
  stronger.
- **Consequences.** `physically_present_not_sellable` is the status this
  vocabulary exists for: it is the one a single boolean would have hidden.

---

### ADR-091 — Future supply is not availability, and capacity is not stock

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** Supply options are reported alongside stock, never added to it.
  Only `in_stock_candidate` carries a quantity, and only one option ever does,
  so a caller summing them cannot double-count.
- **Production capacity is never read as a quantity.** A cooperative that can
  make 200 units a month has no units today. Totalling capacity into an
  availability figure would be the single most misleading thing this service
  could do, so it does not reference the field at all.
- **Nothing is chosen or requested.** No cooperative is selected, no capacity
  is deducted, and no replenishment request is created.
- **Consequences.** `made_to_order` never reads as "in stock". Verified live:
  an eligible made-to-order offer with capacity 200/month reported physical 0,
  sellable 0, `made_to_order_possible: true`, `future_supply_possible: false`.

---

### ADR-092 — Expiry is evaluated through an injected clock

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** `Clock` is injected into the service and reads the store's
  timezone, not the server's. Tests fix it at a chosen day.
- **Why.** Expiry decides sellability, so it decides test outcomes. A test that
  reads the real clock passes today and fails on the day a fixture's expiry
  goes past — a test that tells you about the calendar rather than about the
  code.
- **The service changes nothing on finding expired stock.** No batch status is
  updated, no movement is posted, nothing is written. It reports and moves on.
  Near-expiry is metadata, never a refusal, and a batch with no expiry never
  expires — absence of a date is not an expired date.
- **Consequences.** Verified: the same batch is sellable under a clock at
  2026-07-01 and excluded under one at 2026-08-01, with the batch status and
  the movement count unchanged.

---

### ADR-092b — A preparation estimate is not a delivery promise

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** The estimate is the offer's `preparation_days_min/max`, always
  rendered as "N–M calendar days. Delivery time not included." and carrying
  `is_delivery_promise: false` in its payload.
- **Merging takes the union, not the average.** The honest answer to "how long
  might this take" is the widest range, not the most flattering one.
- **Why the wording is fixed in the value object.** A bare range with no unit
  and no disclaimer reads as a delivery date to anyone not looking carefully,
  and the place to prevent that is where the number is produced, not in each
  template that renders it.

---

### ADR-093 — Origin geography and availability geography are independent

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** The query carries `originRegionId` / `originCityId` — about the
  **cooperative** — and `availabilitySalesPointId` — about **where the goods
  are**. There is no `region_id`.
- **Why.** "Made in Fès" and "in stock in Fès" are different questions. One
  ambiguous field would silently answer whichever the implementation felt like,
  and the caller would never know which they had asked.
- **Applied to different tables.** The origin filter joins the cooperative; the
  availability filter joins the storage location. A test asserts both.
- **A restricted query stays restricted.** Asking about one sales point never
  quietly widens to others; other points are a separate summary.

---

### ADR-094 — P7A is read-only, and nothing consults it

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** P7A writes nothing to PrestaShop and PrestaShop reads nothing
  of it. No `stock_available` write, no product or combination quantity change,
  no hook, no cron, no reservation, no allocation, no `sale_out`, no cart or
  order interception, no `quickorder` change, no front-office output.
- **Held in four places.** The payload says `usable_by_checkout: false`; the
  Back Office preview is labelled *Preview only*; test 217 fails on any of the
  above appearing in any file the phase owns; and four runtime diagnostics scan
  for the same things.
- **Why belt and braces.** The most dangerous change to this phase is the one
  that looks helpful — publishing "the right number" to the shop. Four
  independent guards make that change loud instead of quiet.

---

### ADR-095 — Availability is answered with grouped queries, and the budget is measured

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** One grouped query returns every batch/location balance for a
  whole question, with its location, sales point, batch and cooperative context
  joined in; a second returns the eligible offers. A multi-product summary is
  one query for all of them.
- **The budget is a diagnostic, not a comment.** `QUERY_BUDGET` is 6, and
  `availability_query_budget_exceeded` runs the service over every product
  holding stock and fails if any answer costs more. A comment saying "no N+1
  here" stays true-looking after someone adds a loop.
- **No cache.** A cache is a second copy of a truth the ledger owns, needing
  invalidation on every movement, every status change, and every midnight an
  expiry passes. Measured cost is three queries; the instruction was not to
  cache before measuring the need.

---

### ADR-096 — Availability respects P4 product and combination specificity

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** Stock is matched on the exact `id_product_attribute_snapshot`.
  A question about the whole product does not sweep up combination-specific
  batches, and a question about one combination does not see another's.
- **Supply is separate from stock.** A combination question may be *supplied*
  by a combination-specific offer or by the product-level one — but that is a
  supply option, not stock, and it is reported as such.
- **No allocation between offers.** P7A never decides which offer a quantity
  "belongs" to; the batch snapshot already records where it came from.

---

### ADR-097 — StockAvailable synchronisation is deferred until reservation exists

- **Date.** 2026-08-01 (P7A). **Status.** **accepted**.
- **Decision.** No synchronisation with `stock_available` in P7A, and none
  until reservation and allocation exist to make it meaningful.
- **Three reasons, in order of importance.** Quarantined stock is real and must
  not be sellable — a synchronisation that did not understand dispositions
  would publish it, which is precisely what P6's quarantine disposition exists
  to prevent. Nothing is reserved, so two customers could each truthfully be
  told there are seven; `stock_available` is read as a promise, and availability
  without reservation is not one. And `stock_available` is PrestaShop's table:
  writing to it from here makes TWIZA a second author of a number the store
  already owns.
- **Consequences.** The shop's stock figures are untouched by everything TWIZA
  now knows. That is a deliberate, temporary gap, and closing it is a phase of
  its own with its own contract — not a line added to this service.

---

### ADR-098 — One policy implementation serves the detailed answer and the summary

- **Date.** 2026-08-01 (P7A.5). **Status.** **accepted**.
- **Context.** P7A shipped three implementations of the same rules: an ordered
  `if` chain in the detailed service, a reduced six-condition boolean in the
  multi-product summary, and a SQL `CASE WHEN` in the per-sales-point summary.
  Two of them were proven to disagree on the live ledger before a line was
  changed. The summary reported **7 units sellable** for a product whose
  snapshot no longer resolved, where the detailed answer reported **0**.
- **Why it diverged is the interesting part.** Nobody removed a rule from the
  summary. The summary's query simply selected fewer columns — no
  `product_found`, no `combination_found` — and a rule cannot be applied to a
  column that was never fetched. The rules did not rot; the *data* narrowed,
  and the rules went quiet.
- **Decision.** `AvailabilityEligibilityPolicy::classify()` is the only place
  batch eligibility, location eligibility, sales-point eligibility, expiry,
  product and combination matching, quantity classification, exclusion reasons
  and sellable-candidate determination are decided. Every read path calls it,
  over one shared factual row shape built by one shared SELECT list.
- **Consequences.** Adding a rule means adding it once. A caller may not look
  at the raw row after classification — `AvailabilityClassification` carries
  everything a caller needs, because looking again is how a second policy
  starts. A diagnostic scans for eligibility vocabulary outside the policy, and
  another checks that the fetched row still satisfies `requiredFields()`.
- **Rejected.** Keeping the summary's shortcut and "remembering to update both".
  It had already not been remembered once, silently, in production.

---

### ADR-099 — A summary is a compact view, never a second policy

- **Date.** 2026-08-01 (P7A.5). **Status.** **accepted**.
- **Decision.** A summary may report **less** than the detailed answer. It may
  never decide **differently**. Dropping batch codes, locations and offers is
  summarising; reaching a different verdict is a second policy.
- **The contract, stated so it can be checked.** For any product, at one
  instant: same physical total, same sellable total, same excluded total, and
  the same quantity under each exclusion reason. `AvailabilityParityProbe`
  computes both and reports the differences by axis; four diagnostics fail if
  any survive.
- **A summary must also explain itself.** The old one returned two integers.
  A total nobody can account for is worse than no total, so the summary now
  carries the excluded quantity, the reason map, the bucket map, the
  per-combination split and the policy version — the same explanation the
  detailed answer gives, in less detail.
- **Where no claim is made.** The summary is product-wide and the detailed
  answer honours combination specificity (ADR-096). Asked about one
  combination, the probe reports `comparable: false` rather than manufacturing
  a difference, because a check that fails when the code is right teaches
  people to ignore it.

---

### ADR-100 — One evaluation instant per request, chosen by the application

- **Date.** 2026-08-01 (P7A.5). **Status.** **accepted**.
- **Context.** `salesPointSummary()` computed sellability in SQL, ending
  `bt.expiry_date >= CURDATE()`. That reads the **database server's** calendar,
  not the instant the request chose. With the clock frozen at 2026-07-01 —
  before a 2026-07-15 expiry — the detailed answer counted **13 sellable** and
  the summary counted **0**, from the same ledger.
- **Decision.** The application service asks its clock **once**, at the top of
  the request, and passes the resulting date down to every classification.
  Repository methods never instantiate a clock, and SQL never calls one.
  `Clock::now()` returns the full instant; a frozen clock freezes it too.
- **Two problems, one fix.** A frozen clock could not move the SQL, so tests
  could not reach it. And a long report reading the calendar per row can
  straddle midnight, judging its first batch against one day and its last
  against the next — producing a total that reconciles against no instant at
  all.
- **Consequences.** SQL returns facts; PHP decides. A diagnostic scans the
  **string literals** of every availability file for `CURDATE`, `NOW`,
  `CURRENT_DATE`, `CURRENT_TIMESTAMP` and `UNIX_TIMESTAMP` — literals only, so
  a comment explaining why one was removed does not trip the alarm it exists
  to describe. `AvailabilityIntegrityRepository` was found by this check and
  now takes the same clock the service answers with.

---

### ADR-101 — A product-level offer is not a guaranteed offer for a combination

- **Date.** 2026-08-01 (P7A.5). **Status.** **accepted**.
- **Context.** A cooperative may register one offer for "argan oil" and none
  for the 250ml bottle. Asked about the 250ml, that offer is a plausible route
  and nothing more: nobody has promised that size, its lead time or its price.
- **Decision.** Physical stock is **always** matched on the exact snapshot —
  there is no such thing as approximate stock. Future supply prefers an exact
  combination offer; a product-level offer is offered as a possibility, marked
  `product_level_fallback`, and reports `guaranteed_for_combination: false`.
- **It must look different on the screen too.** Rendering a fallback beside an
  exact offer with no distinction is how "we can probably get that" becomes
  "we have that" in the mind of whoever is reading. The admin template shows a
  warning badge, translated into French and Arabic.
- **Consequences.** A diagnostic fails if any option is ever both a fallback
  and guaranteed. The marker is a fact about the *match*, not about the offer:
  the same offer is exact for a product-level question and a fallback for a
  combination one.

---

### ADR-102 — A quote is not a reservation, and P8 mutates no stock

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Decision.** `ts_cart_context` and `ts_cart_item_plan` record what a customer
  was **told** and what they **asked for**. They hold nothing, promise nothing,
  and prevent nobody else from buying the same units.
- **The defining absence.** There is no `quantity_reserved` column, no batch id,
  no cooperative allocation and no location allocation — and diagnostics 41–45
  scan the source so none appears later. Adding one would make this a
  reservation table with a misleading name.
- **Two customers may quote the last jar.** Both quotes are honest: each is a
  faithful record of what availability said at one instant. P8 deliberately does
  **not** prevent two identical quotes, because preventing them *would be* a
  reservation, and reservation needs locking, expiry sweeps and a release path
  that this phase does not have.
- **Consequences.** `sellable_now` at quote time means "there was stock a moment
  ago", never "this stock is yours". Every response the quote service returns —
  including every refusal — carries `reservation_state: not_reserved`, so no
  caller anywhere can read a quote as a holding. Reservation is P9.

---

### ADR-103 — The plan payload is immutable, and the server never trusts a client hash

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Decision.** Twenty-two canonical fields, a fixed order, and one SHA-256
  digest. At attachment the server **rebuilds** the payload from its own stored
  rows, by the same function that built it at quote time, and compares.
- **A hash from a browser proves nothing.** Anyone can hash anything. The only
  thing a client supplies is the token, which says *which* plan to rebuild.
- **The serialisation is deliberately boring.** Fixed key order rather than a
  locale-aware sort; explicit string casts so `1`, `"1"` and `true` are not three
  payloads; an ASCII Unit Separator no field value can forge; NULL and the empty
  string kept distinct, because "no pickup point" and "a pickup point whose code
  is blank" are different plans.
- **No floats, ever.** `PlanPayload` throws on one. `0.1 + 0.2` is not `0.3`, and
  a value that round-trips differently on two builds is a hash that fails for no
  reason a human could debug. A float here is a defect, not a value to format
  around.
- **`quoted_is_delivery_promise` is hard-coded `false` in the payload** rather
  than read from the row. If a future edit sets that column to 1, the hash stops
  matching and attachment refuses — the loudest available way to discover that
  something started making delivery promises (ADR-092b).

---

### ADR-104 — The token is stored hashed, exactly as a password would be

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Decision.** 32 random bytes. Only `sha256(token)` is persisted. The
  plaintext is returned once and stored nowhere.
- **The token carries no business data.** Not an encoded product id, not a signed
  JSON blob, not a timestamp. A token that encodes something can be decoded, and
  one that can be decoded invites being edited and re-presented. Here there is
  nothing to edit: the plan lives on the server and the token only names it.
- **Consequences.** A database dump, a slow-query log or a support screenshot
  reveals nothing replayable. `CartContextRepository` takes a hash in every
  lookup method, which keeps the plaintext out of that layer entirely.
  `random_bytes()` is allowed to throw — a weak token is worse than no token,
  because it would look like it worked.
- **Rejected.** Encrypted JSON as the only verification. It moves the plan to the
  client, and then the client's copy has to be trusted or re-verified anyway.

---

### ADR-105 — A context is consumed at most once, and the database enforces it

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Decision.** `UNIQUE(id_order)` and `UNIQUE(id_ts_cart_context)` on
  `ts_order_context`; `UNIQUE(context_token_hash)` and `UNIQUE(id_cart)` on
  `ts_cart_context`. The context is read `FOR UPDATE` inside one transaction.
- **Why not a PHP check.** It is a race: two concurrent requests both find
  nothing and both insert. Only a unique key makes "once" true under
  concurrency; the lock and the status machine are defence in depth on top.
- **Terminal means terminal.** All four terminal statuses have deliberately
  empty successor lists in `CartContextStatus::allowedFrom()`, so "consumed"
  cannot be walked back to anything.
- **Idempotency is decided by comparison, not by exception.** Re-attaching the
  same order with the same token compares the already-bound context id and
  reports success. It does not catch a duplicate-key error and hope it meant the
  right thing.

---

### ADR-106 — The customer's order survives every TWIZA failure

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Context.** `actionValidateOrder` fires from **inside**
  `PaymentModule::validateOrder()`, after the order row exists and while
  PrestaShop is still finishing it.
- **Decision.** Nothing in the attachment path may abort, roll back, or throw its
  way out. The hook body is wrapped whole; the service's public entry point is
  wrapped again; even the error logging is allowed to fail silently.
- **The reasoning.** An exception there does not "fail the attachment" — it tears
  through the middle of order creation for an order the customer has already
  placed. An unattached order is a nuisance. An order destroyed by our
  bookkeeping would be a disaster.
- **Consequences.** Every failure path ends the same way: the order stands, a row
  goes into `ts_order_context_failure`, and a diagnostic reports it. Twenty named
  failure codes, closed list — a free-text failure reason is a failure nobody can
  count. `token_missing` is classified **benign**, because almost every order on
  this shop is placed by someone who never saw a quote, and counting those
  alongside real refusals would bury every genuine signal.

---

### ADR-107 — Attachment requires an exact OrderDetail match

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Decision.** Product, combination and quantity must match **exactly**. No
  tolerance on quantity, no "close enough" on the combination. Cart, channel and
  line count are checked too.
- **The lines come from `order_detail`, not the cart.** The cart is what was
  *asked for*; `order_detail` is what was *sold*. A pack expansion, or a
  landing-page module rewriting the contents between the two, shows up here as a
  mismatch — which is exactly what this check exists to catch.
- **Consequences.** A plan that does not describe the order is not this order's
  plan, whatever the token said. The refusal is recorded with a specific code so
  the difference between "wrong product" and "wrong quantity" survives into the
  diagnostics.
- **Integration point.** `actionValidateOrder` is a **core** PrestaShop hook.
  Registering it changes nothing about how orders are created; it only asks to be
  told when one is.

---

### ADR-108 — Fulfilment vocabulary is declared in full and supported in part

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Decision.** Name every sales channel, fulfilment mode and fulfilment policy
  this business will need, so the vocabulary does not churn — but mark only the
  ones that actually work as **supported**, and refuse a quote for any other.
- **Supported in P8.** Channels `online_web`, `kiosk`, `assisted_kiosk`. Policy
  `immediate_only` alone.
- **Why refuse rather than store.** A context on a channel with no submission
  path could never be consumed — an orphan by construction. And a policy nothing
  implements would have the customer waiting on machinery that does not exist:
  backorders need reservation, waiting needs a promise date, splitting needs
  allocation.
- **Consequences.** `pos_counter`, `phone_order`, `immediate_and_backorder`,
  `wait_for_complete` and `split_delivery` are declared, labelled *(not
  implemented)*, and rejected at the door. Diagnostics 18 and 21 fail if one ever
  reaches the database.

---

### ADR-109 — No customer personal data in a TWIZA context

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Decision.** No name, phone, email, postal address, IP, request payload or
  payment detail in any of the four context tables. Only `id_cart` and
  `id_order` as references.
- **The reason is operational, not merely legal.** PrestaShop already holds all
  of it and is where an erasure request is honoured. A second copy in TWIZA
  would be a second place to forget — and the forgotten one is always the copy
  nobody remembers exists.
- **Enforced by column NAME, not by content.** Diagnostic 39 walks the columns
  looking for `phone`, `email`, `firstname` and the rest. The realistic failure
  is somebody adding such a column in good faith, not somebody smuggling a
  phone number into a free-text field.
- **Tokens.** Never logged. Never in a URL. Where a human must see one, a
  twelve-character fingerprint **of the hash** — enough to match a row by eye,
  far too little to reverse. The Back Office page was verified to contain no
  64-character hex string at all.

---

### ADR-110 — Reconciliation reports; it does not guess

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Context.** The brief permits an idempotent retry under four conditions,
  the last being *no ambiguity*.
- **Decision.** Ship the read-only, diagnostic-only implementation. No automatic
  attachment, no repair button, and `auto_repair_available: false` even when the
  answer is unambiguous.
- **Why.** The tempting feature — an order with no token, one unconsumed context
  for the same product from the same minute, so bind them — would work most of
  the time. The times it did not, it would bind a customer's order to a
  stranger's quote, silently, and the error would surface weeks later if ever.
  With no token, "this is the right context" is a guess dressed as a lookup, and
  the evidence for it is exactly the evidence that would also be true for the
  wrong customer during a busy hour.
- **Consequences.** `candidatesFor()` returns every exactly-matching context and
  states whether there is precisely one. Two are reported as two. Nothing matches
  on a time window, a phone number, or anything but the exact order line. The
  Back Office panel has no write control of any kind, because a screen that can
  bind an order by hand can bind it to the wrong quote by hand.

---

### ADR-111 — P8 protects context idempotency, not quickorder's order idempotency

- **Date.** 2026-08-01 (P8). **Status.** **accepted**.
- **Context.** `quickorder` 1.4.1 has no idempotency key and no in-flight guard.
  Two rapid POSTs can create two real PrestaShop orders.
- **Decision.** P8 guarantees that exactly **one** of them gets the context. It
  does not prevent the second order.
- **What happens.** The first order consumes the context. The second is refused
  as `duplicate_order_unattached`, with the first order's id in the detail, and
  the context is never attached to both.
- **This is written down rather than hidden.** Somebody will eventually find two
  orders and need to know whether TWIZA caused them. It did not, and the failure
  matrix says so in as many words.
- **The fix is elsewhere.** An idempotency key in `quickorder` itself is a
  separate, separately-approved change. Under P8.9 a minimal patch is authorised
  only when no existing hook safely exposes the required point — and for
  *attachment* one does, so `quickorder` was not modified at all.

---

### ADR-112 — The POST submission token is authoritative

- **Date.** 2026-08-01 (P8.5). **Status.** **accepted**.
- **Context.** P8 bound the plan to the browser through a cookie, because
  quickorder 1.4.1 built its `FormData` field by field and a hidden input was
  never sent. Reproduced before changing anything: tab A quotes 2, tab B quotes
  5, the cookie keeps only B, and tab A's honest submission is refused as
  `quantity_mismatch`.
- **Decision.** The token travels in the POST body of the **exact request that
  creates the order**. `PlanTokenChannel::resolve()` reads the POST field first
  and it always wins.
- **On disagreement.** POST and cookie naming different contexts: the POST is
  used, `cookie_post_mismatch` is recorded, and the cookie is cleared. The code
  is **benign** — the submission carried the right token and the order
  attached, so it is evidence about a stale cookie, not a refusal.
- **Consequences.** One submission, one token, one context. A tab cannot be
  spoken over by another tab, because nothing is shared. Two request fields are
  read anywhere in P8 — `ts_plan_token` and `ts_contract_required` — and both
  are named constants.

---

### ADR-113 — Cookie transport is a deprecated fallback, and it is counted

- **Date.** 2026-08-01 (P8.5). **Status.** **accepted**.
- **Decision.** Keep the cookie working, never prefer it, and record every use.
  `token_transport` is a typed, indexed column on `ts_order_context` and
  `ts_order_context_failure` (schema 8).
- **Why a column and not a note.** Retiring a fallback means answering "is
  anything still using it?", and that is a query. A note would make it a grep,
  and a grep is not a diagnostic.
- **The migration back-fills.** Existing bindings become `legacy_cookie` rather
  than taking the `post` default — a retirement metric that is wrong in the
  *reassuring* direction is worse than no metric.
- **Why keep it at all.** A page cached before this deploy still holds a token
  in a cookie and no field in its form. Removing the fallback would break those
  submissions for no gain; deprecating and counting it retires the transport
  when the number reaches zero, on evidence.

---

### ADR-114 — The TWIZA contract is opt-in, and enforcement is a second switch

- **Date.** 2026-08-01 (P8.5). **Status.** **accepted**.
- **Decision.** Two configuration switches, both default `0`:
  `TS_CONTRACT_ENTRY_POINT` decides whether TWIZA renders anything on a product
  page at all; `TS_CONTRACT_REQUIRED` decides whether a submission from such a
  page must carry a plan.
- **Why two and not one.** The contract can then be rolled out and *observed*
  before it is *enforced*, which is the only safe order on a shop taking real
  orders. Diagnostic 57 fails if enforcement is switched on while nothing is
  issuing tokens.
- **Legacy traffic is never blocked.** A submission without the marker is
  ordinary business — almost all of this shop's traffic — and TWIZA refuses it
  nothing, whatever it does or does not carry. Only a page that TWIZA itself
  rendered under the contract can produce `contract_token_required`.
- **The block publishes no availability.** One hidden input and one listener.
  Not a number, not a badge: a figure on a product page reads as a promise, and
  a quote is not one (ADR-102).

---

### ADR-115 — Quick Order exposes generic extension points, not TWIZA ones

- **Date.** 2026-08-01 (P8.5). **Status.** **accepted**.
- **Decision.** Two additions to `quickorder`, both generic: a
  `quickorder:beforeSubmit` DOM event carrying a `fields` container, and an
  `actionQuickOrderBeforeValidateOrder` PHP hook whose non-empty return vetoes
  the order.
- **No TWIZA anywhere in quickorder.** No name, no field, no class, no
  dependency — asserted by test. With nothing listening, the request body and
  the flow are byte-for-byte what they were.
- **Four rules on the field extension**, each closing a way for a listener to
  hijack an order it does not own: reserved names refused, scalars only, first
  writer wins, and a throwing listener caught.
- **The pre-validation hook is the only cheap refusal.** After
  `validateOrder()` the order exists and can only be recorded (ADR-106). Before
  it, a spent or expired token costs the customer a message and nothing else —
  which finally closes the double-submission gap P8 could only document
  (ADR-111).
- **Verified by execution**, not by reading: the shipped JavaScript block was
  run in Node against a `FormData` stand-in for every case.

---

### ADR-116 — Verification cleanup must survive process interruption

- **Date.** 2026-08-01 (P8.5). **Status.** **accepted**.
- **Context.** P8's verification was piped through `head`. `head` closed the
  pipe, PHP took SIGPIPE and died after creating nine orders and before its
  cleanup ran. The shop sat at 605 orders instead of 596.
- **Decision.** A run writes its identity to disk **before** creating anything,
  records each row the moment it exists, wraps its work in `try/finally`, and
  can be cleaned up by a standalone command that needs nothing from the original
  process.
- **Ownership, never heuristics.** Cleanup matches the exact run marker.
  Never a prefix, never a date range, never "recent test-looking orders" — every
  one of those eventually deletes something real. It refuses again if an
  invoice, slip or return points at the order.
- **Contexts must be claimed explicitly.** The harness does not create them, so
  ownership is declared through `trackContext()` rather than inferred.
  "Contexts newer than X" would, on a live shop, eventually mean a real quote.
- **`--list` exits non-zero while a run is open**, so an interrupted run is
  something CI fails on rather than something a person must remember. And no
  example anywhere pipes a side-effecting script through `head`.

---

### ADR-117 — Reservation cannot rely on browser-session token state

- **Date.** 2026-08-01 (P8.5). **Status.** **accepted**.
- **Decision.** P9 must treat the plan token as an identifier of a
  **submission**, never as a handle the browser holds on a resource.
- **The reasoning, learned the expensive way.** A cookie is one slot per
  browser. Anything built on "the browser is holding this" acquires the
  multi-tab defect for free: a second quote silently invalidates the first, and
  the customer finds out at checkout. A reservation built the same way would not
  merely misattribute an order — it would release stock somebody was still
  buying.
- **Consequences for P9.** A reservation must be keyed on the context, taken
  under a lock, released on an expiry the *server* owns, and never on a signal
  from the client. The token proves *which* plan a request belongs to; it must
  never be the thing that keeps stock alive.

---

### ADR-118 — A reservation is not a ledger movement

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Decision.** A reservation is a temporary **claim** on quantity the ledger
  already holds. It reduces what anybody else may reserve, and reduces nothing
  else: the ledger balance, the physical count and `stock_available` are all
  untouched.
- **No `quantity_delta` column** in any of the three tables. That column
  belongs to the ledger, and one here would make this a second, quieter ledger
  nobody reconciles.
- **`consumed` is P10's word.** It is declared so the vocabulary is stable and
  never written by P9. Stock becomes consumed when it LEAVES the ledger — a
  `sale_out` movement — and saying so earlier would report goods gone while
  they are still on the shelf. A diagnostic fails if anything sets it.
- **Consequences.** Six source-scanning diagnostics and a test suite scan the
  reservation namespace for a movement write, a `sale_out`, a
  `stock_available` write, a hook, front-office output and a fulfilment
  entity. Reading `ts_stock_movement` is allowed — a balance requires it.

---

### ADR-119 — Free-to-reserve subtracts live allocations, evaluated by the clock

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Decision.** `free_to_reserve = ledger_balance − allocations of HOLDING
  reservations`, where holding means `active` or `confirmed` **and** not past
  its expiry.
- **The status column alone is not trusted.** A row that says `active` and
  lapsed an hour ago holds nothing. Expiry is evaluated in the QUERY, against
  the instant of the request — otherwise an abandoned basket would sterilise
  the last jar until a cron happened to run.
- **`pending` is deliberately not holding.** A reservation with no allocations
  holds nothing, and counting it would sterilise stock on the strength of an
  unfinished write.
- **One definition.** `holdingCondition()` is written once and used by every
  subtracting query. Two spellings of "still holding" would eventually
  disagree, which is exactly the failure P7A.5 existed to fix.

---

### ADR-120 — Deterministic lock ordering, and the read that decides is the read that locks

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Decision.** Batches then locations, both ascending by id, then every
  reservation already holding those batches. Candidates are read once
  **unlocked** purely to learn what to lock, and re-read after the locks; only
  the second read decides.
- **Why the order is the whole protection.** Two requests taking the same rows
  in the same order queue behind each other. Two taking them in opposite orders
  deadlock. There is no third option, so the order is asserted by a test rather
  than left to convention.
- **Why the second read.** Computing a free quantity and then inserting against
  it is a race: two requests for the last unit both see one free and both take
  it.
- **`executeS`, never `getRow`.** PrestaShop appends `LIMIT 1` to `getRow()`,
  which lands after `FOR UPDATE` and is a syntax error.
- **Under `immediate_only`, a shortfall refuses the whole reservation.** Quietly
  reserving four of six would leave the customer expecting six.

---

### ADR-121 — The reservation precedes the order, and a known failure releases it

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Context.** Reservation and `validateOrder()` cannot be assumed to share one
  safe transaction. One of them must go first.
- **Decision.** The reservation goes first, because it is the one that can
  safely be **undone**. It is created in
  `actionQuickOrderBeforeValidateOrder` — the last moment a refusal is cheap.
- **Confirmation follows attachment**, never precedes it: confirming against an
  order context that does not exist would leave a confirmed claim pointing at
  nothing.
- **A known failure releases immediately**, with one of seven typed reasons,
  rather than waiting for the TTL. Ten minutes of sterilised stock for a
  failure we already knew about helps nobody.
- **Consequences.** A customer whose stock has gone is told before an order is
  created, not by a support ticket a week later. Legacy traffic reserves
  nothing at all.

---

### ADR-122 — Allocation policy V1 is deterministic and explainable

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Decision.** Expiry ascending with **no expiry last**, then batch creation
  date, then batch id, then location id. Stamped `ALLOCATION_POLICY_V1` on
  every allocation.
- **The comparator is TOTAL.** Every tie is broken and the last tie-break is a
  primary key. `usort` is not stable, so a comparator returning 0 for distinct
  rows reorders them unpredictably — the ordering would be *usually* the same,
  which is the worst kind of the same.
- **It is NOT called FEFO.** Expiry is often NULL, production dates are
  optional and quality state has its own vocabulary; the name would promise a
  discipline the data cannot support.
- **No fairness scoring.** That is P17, and a scoring function invented here
  would quietly become the policy.
- **Each allocation reports its rank and reason**, so one row explains itself
  without re-deriving the whole ranking. A cooperative asking why an order came
  from its batch deserves better than "the query sorted that way".

---

### ADR-123 — Expired reservations do not block stock, with or without a cron

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Decision.** TTL by channel under `RESERVATION_TTL_POLICY_V1`: 10 minutes
  web, 15 kiosk, 20 assisted. An **unknown** channel gets the shortest, not the
  longest — a mistake should hold stock for less time, not more.
- **A missing expiry counts as expired**, never as eternal. A reservation with
  no lifetime is a defect, and the safe reading of a defect is "this holds
  nothing".
- **Correctness does not depend on the command running.** Expiry is evaluated
  in the query. `reservations:expire` exists so the status column AGREES with
  the arithmetic, so the Back Office and the diagnostics do not tell two
  stories. It is idempotent and writes no movement.
- **A TTL is a promise to everybody else.** Too short loses a slow checkout its
  goods; too long lets one abandoned basket sterilise the last jar.

---

### ADR-124 — A confirmed reservation cannot be casually released

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Decision.** `confirmed` has no transition to `released`. The attempt is
  refused as `confirmed_release_blocked` and the limitation is reported.
- **Why.** A confirmed reservation belongs to a real order. Releasing it would
  take back stock the customer has been told is theirs — that is an
  order-cancellation workflow, which P9 does not have and must not improvise.
- **Release is otherwise idempotent, and the FIRST reason wins.** A second call
  reports `already_released` and does not rewrite the original: the first
  reason is what actually happened, and overwriting it would lose the only
  record of why.
- **Fourteen typed reasons.** A free-text reason is one nobody can count.

---

### ADR-125 — Confirmed allocations are immutable in P9

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Decision.** Allocations are never rewritten while a reservation holds, and
  releasing does not delete them. The status is what stops them counting.
- **Why keep them.** They are the record of what was held for whom. A deleted
  allocation is a question nobody can answer afterwards.
- **No reallocation after confirmation.** If a batch is blocked after an order
  was placed against it, P9 does **not** silently move the order to another
  batch. Diagnostics report it as a warning — `allocation_batch_ineligible`,
  `allocation_location_inactive`, `allocation_sales_point_inactive` — so a
  person decides. Automatic reallocation is a fulfilment exception workflow.
- **Warnings, not errors**, on purpose: a batch blocked after confirmation is a
  real operational event, not a data defect.

---

### ADR-126 — No `stock_available` synchronisation before sale-out

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Context.** ADR-097 deferred synchronisation until reservation existed.
  Reservation now exists.
- **Decision.** Still no write, for a different reason. `stock_available` is
  read as *what a shop has*; a reservation changes what the *next customer* may
  take. Publishing `free_to_reserve` would make the storefront figure fall when
  somebody starts a checkout and rise again when their reservation expires — a
  number that moves for reasons nobody can see.
- **What would make it right.** Stock actually leaving the ledger: a `sale_out`
  movement. That is P10.

---

### ADR-127 — The quote is revalidated, never trusted

- **Date.** 2026-08-01 (P9). **Status.** **accepted**.
- **Context.** A P8 quote said five were sellable at some instant. By
  submission, three may be free — somebody else reserved two, or a batch was
  blocked.
- **Decision.** Everything is recomputed inside the transaction under the
  locks. The quote is kept only to be **reported** alongside the current
  figures, so a refusal says what changed rather than merely "no".
- **Two refusals, deliberately different.** `insufficient_free_stock` means
  other reservations hold it — a queue. `availability_changed` means the goods
  stopped being sellable — a stock problem. Collapsing them would lose the only
  distinction that tells somebody what to do next.
- **Never silently reduced.** Under `immediate_only` a shortfall refuses the
  whole reservation.

### ADR-128 — A consumed quantity is derived, never stored

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Context.** A fulfillment item and a fulfillment allocation both carry a
  `consumed_quantity`. The obvious implementation increments it as movements
  are posted.
- **Decision.** There is no setter, no increment and no `+= $take`. Every write
  goes through `recomputeConsumed()`, which SUMs the `sale_out` movements that
  actually exist — allocations first, then items from their allocations.
- **Why.** A counter maintained alongside the ledger drifts from it the first
  time an operation is retried, and then the plan and the movements each insist
  they are right. The ledger is the fact; everything else mirrors it.
- **Consequence.** `duplicate_sale_for_allocation` is the single most important
  diagnostic in P10. Every other check describes bookkeeping that is wrong;
  that one describes stock that is gone twice.

### ADR-129 — Planning creates no movement, and chooses nothing

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Decision.** `FulfillmentPlanningService` writes no `sale_out`, no
  `stock_available` row, no product quantity and no reservation status. It does
  not reference `AllocationPolicy` at all.
- **Why no movement.** If planning also consumed, an order that failed to be
  prepared would have taken stock off the shelf that nobody ever handed to
  anyone.
- **Why no choosing.** A planner entitled to re-run the allocation is entitled
  to a *different* answer than the one the customer was given when they were
  told they had the goods — and the customer would never know their jar had
  been swapped.
- **Consequence.** Every planning outcome carries `'ledger_changed' => false`
  so a caller can assert it rather than trust it.

### ADR-130 — The allocation snapshot is not a duplicate

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Context.** `ts_fulfillment_allocation` copies rows that already exist in
  `ts_batch_allocation`. That looks like denormalisation for its own sake.
- **Decision.** Keep the copy. The reservation's table answers *"what is held
  right now"*; the fulfillment's answers *"what was this order planned
  against"*. The two come apart the moment a reservation changes status.
- **Why.** Reading the live table at consumption time would mean posting
  `sale_out` against whatever it says **then** — which is how an order quietly
  gets served from a batch nobody planned.
- **Reference convention, chosen once.** `reference_type=fulfillment`,
  `reference_id`=the fulfillment, `reference_line_id`=**the allocation**. The
  allocation is what a movement is one-to-one with; an item served from two
  batches produces two movements, and pointing both at the item would make them
  indistinguishable.

### ADR-131 — Ready is not consumed; a person says stock left

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Decision.** Exactly three transitions may create a movement: `handover`,
  `pickup`, `dispatch`. Marking an order preparing or ready creates none.
- **Why.** A prepared order is still TWIZA's stock — on a shelf, countable, and
  still there if the customer never comes. A ledger that says otherwise
  contradicts the back room.
- **An employee, never `system`.** Each transition is a person asserting a
  physical fact, and no unattended process is in a position to assert it.
- **The generic ledger form refuses `sale_out`**, exactly as it refuses an
  opening and a receipt. Being a usable movement type and being postable by
  hand are different permissions.

### ADR-132 — `completed` is terminal

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Decision.** No transition leaves `completed`. Not to `preparing`, not to
  `ready`, not to `cancelled`.
- **Why.** A completed fulfillment has `sale_out` movements behind it. A status
  that could walk backwards would let a screen say "still preparing" about
  goods already in a customer's bag.
- **`ready → cancelled` is also absent.** Goods assembled for a customer are
  cancelled through the order, not off the shelf.
- **`failed → completed` is present.** A failed attempt consumed nothing, so
  retrying is safe — that is the whole point of typing the failure rather than
  throwing the plan away.

### ADR-133 — Consumption is all of it, or none of it

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Decision.** One transaction for the whole operation. An order allocated
  across three batches posts three movements or zero.
- **Why.** Half-consumed is a state nobody can act on: the customer has
  nothing, the shelf is short, and no record says which.
- **Everything is checked before anything is written.** Checking as we go would
  post two movements and then discover the third batch is blocked.
- **The plan and the ledger are compared**, computed from different places. If
  they disagree the operation is abandoned rather than reported as a success.

### ADR-134 — The partial statuses are declared and never written

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Decision.** `partially_completed` and `partially_consumed` exist in the
  vocabulary and are never produced by P10 code.
- **Why declare them.** So a later approved multi-part workflow inherits the
  vocabulary instead of inventing a colliding string.
- **Why never write them.** The one-line quickorder contract is all-or-nothing.
  A status the code cannot reach is safer than one it reaches by accident.
- **Enforced.** `writableInP10()` is `all()` minus one; two diagnostics fire if
  either string ever appears in a row.
- **The reservation transitions inside the same transaction as the last
  movement**, because splitting them leaves a window where the stock has gone
  from the ledger and the reservation still holds it back — the double
  subtraction.

### ADR-135 — Completed does not mean delivered

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Decision.** For home delivery, `completed` means **dispatched from TWIZA
  custody**. The type is named `home_delivery_preparation` for the same reason.
- **Why.** P10 has no carrier integration and no delivery confirmation.
  Recording "delivered" would put a claim in the ledger that nobody in TWIZA is
  in a position to make.
- **Consequence.** Delivery confirmation, carrier APIs, labels and routing stay
  out of scope until a phase owns them.

### ADR-136 — Legacy orders stay outside TWIZA, permanently

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Context.** 596 orders exist. None was placed against a reservation.
- **Decision.** The migration back-fills nothing, and the hook plans only when
  an order context and a confirmed reservation exist.
- **Why.** Building a plan for an old order would mean guessing which batch
  served it — and then posting `sale_out` against the guess.
- **A planning failure must not break the order.** It is logged as
  `fulfillment_planning_failed` and the order continues. The reservation is
  still confirmed and still holding the stock, so nothing has been given away.

### ADR-137 — No automatic reallocation

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Decision.** If an allocated batch is blocked, expired, or short at
  execution time, the operation is **refused** with a typed failure. The
  allocation is preserved, pointing at the same batch.
- **Why.** The obvious move is to find another batch, and the obvious move is
  wrong: the customer was told they had *these* units, and moving the promise
  silently is how a cooperative loses a sale it was told it had made.
- **Consequence.** The Back Office has no batch picker and no quantity field. A
  screen that can serve an order from another batch by hand can serve it from
  the wrong batch by hand.

### ADR-138 — Cancelling a fulfillment does not release the reservation

- **Date.** 2026-08-01 (P10). **Status.** **accepted**, and a stated limitation.
- **Decision.** A cancelled fulfillment leaves its confirmed reservation
  confirmed and still holding the stock.
- **Why.** Releasing it takes back stock the customer has been told is theirs,
  and that belongs to an order-cancellation workflow P10 does not have.
- **It is said out loud.** The service returns
  `reservation_still_confirmed => true` and the Back Office prints it as a
  warning. An operator who cancels reasonably assumes the stock came back; it
  did not, and the screen says so rather than leaving them to find out.
- **Cancellation after a movement is refused outright** — that is a return or a
  compensation, and reversing automatically would put stock back on a shelf
  nobody has physically restocked.

### ADR-139 — Reconciliation reports; it does not guess

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Decision.** `detect()` is SELECT only. `repair()` does exactly two things:
  plan a missing fulfillment when an exact confirmed reservation exists, and
  complete a status the movements have already unambiguously earned.
- **It never** chooses an allocation, posts a `sale_out`, reallocates, edits an
  order line, or touches a product quantity.
- **Why.** Everything it declines to do is something a person has to decide,
  and a repair that decides for them is how a shop ends up with stock movements
  nobody can account for.
- **Only when unambiguous.** If consumed does not equal planned, the repair is
  skipped — a partial consumption is exactly where a person must look.

### ADR-140 — `stock_available` synchronisation is deferred again

- **Date.** 2026-08-01 (P10). **Status.** **accepted**.
- **Context.** P9 deferred it (ADR-126). P10 makes the ledger fall for real,
  which is the strongest argument yet for synchronising — and the strongest
  argument against.
- **Decision.** Still no. TWIZA's ledger and `stock_available` count different
  things; the merchant edits `stock_available` by hand, quickorder reads it,
  and 596 orders were placed against it.
- **Why.** Writing to it would put two systems in charge of one column with no
  way to tell afterwards which wrote what. The right moment is when TWIZA is
  the sole authority for a product — a migration decision, not a side effect of
  a fulfillment phase.
- **Enforced** by four source scans in the diagnostics, matching scans in the
  test suite, and a before/after `stock_available` md5 in every verification
  run.

### ADR-141 — A need belongs to a product, a combination and a point

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Decision.** `ts_replenishment_policy` is keyed on product + combination +
  sales point. The cooperative is deliberately **absent**.
- **Why the combination.** A shop that is out of the 500g jars is out of them
  whatever the 1kg shelf looks like. A policy keyed on product alone could not
  tell them apart and would order the wrong thing.
- **Why not the cooperative.** A need says "this point needs this many of that
  product". Who supplies it is a separate decision, made later, by a person.
  Building the supplier into the need would decide it in advance and call it
  arithmetic.
- **And the migration infers nothing.** Generating a reorder point for each of
  69 products would invent 69 numbers. A threshold is somebody's judgement
  about how much of a thing a shop should keep, and nobody has made those
  judgements yet.

### ADR-142 — The need service asks; it does not compute stock

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Decision.** Sellable comes from P7A, free-to-reserve from P9, outstanding
  inbound from P6. `ReplenishmentNeedService` references neither
  `AvailabilityPolicy` nor `AllocationPolicy` and never sums `quantity_delta`.
- **Why.** Re-implementing any of them would create a second opinion about
  what is on the shelf, and the two would disagree on the day it mattered.
- **One clock instant**, read once. Three readings could snapshot free stock at
  one moment and inbound at another, and the stored arithmetic would not add up
  when somebody checked it.
- **Every input is stored beside the answer.** A stored suggestion with no
  stored inputs is a number nobody can argue with, which is worse than no
  number at all.

### ADR-143 — Stale inbound is excluded, and reported

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Context.** P6 has no way to close the remainder of a partially received
  shipment, so an outstanding quantity counts as expected supply forever.
- **Decision.** `EXPECTED_INBOUND_STALE_DAYS_V1 = 30`. A shipment untouched for
  longer stops counting as supply, and is reported **separately** rather than
  dropped.
- **Why.** A shipment promised two months ago that never arrived is not supply.
  Counting it forever is how a shop convinces itself goods are coming that
  nobody is sending — so it does not order, and then it has nothing, and the
  cooperative that could have supplied it was never asked.
- **A named constant**, not a number buried in a query, so changing it is a
  decision somebody makes rather than an edit somebody makes.
- **Consequence.** Three of the fifty diagnostics exist to catch the ways this
  could silently fail, and they are the three that matter most.

### ADR-144 — Replenishment approval is human

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Decision.** `approve()` requires an employee id and refuses without one. No
  policy calculation, schedule or reconciliation calls it. A draft cannot be
  converted.
- **Why.** A policy can say "you are low". Only a person can commit TWIZA to
  asking a cooperative to make something.
- **The need is recomputed, not trusted.** The shelf may have been restocked
  since the draft was raised. If every line is covered, approval is refused;
  an override needs a written reason.
- **Enforced** by a diagnostic on any approved request with no approving
  employee, and by the Back Office taking the employee from the session rather
  than the form.

### ADR-145 — Offer selection recommends; it does not commit

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Decision.** The service returns a ranked list with an explanation per rank
  and attaches nothing. The result carries `is_decision => false`.
- **Ordering.** Exact combination, then shortest maximum preparation, then
  minimum, then price, then oldest offer, then id.
- **Why price is fourth.** A replenishment exists because a shelf is empty, and
  the cheapest jar that arrives in three weeks does not fill it. Ranking by
  price first would also quietly become the cheapest-cooperative-always rule.
- **No fairness scoring.** Nothing balances work between cooperatives. A
  scoring function invented in a supply phase would become the policy. That is
  P17's to decide.
- **Total comparator**, like P9's: `usort` is not stable, and an unstable
  explanation would differ on every page load.

### ADR-146 — The remainder closure is an append-only side table

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Context.** P11 needs a way to say "the rest of this shipment is not
  coming". P6's shipment lifecycle is accepted and in use.
- **Decision.** A separate append-only table,
  `ts_shipment_remainder_closure`, rather than columns on the shipment.
- **Why.** Adding mutable state to P6 would mean changing a reviewed phase. A
  side table changes nothing that exists.
- **It creates no stock**, alters no committed receiving line, and deletes no
  shipment item. It is refused while a receiving session is open — closing the
  remainder underneath somebody counting would change the arithmetic they are
  working from.
- **One closure per line**, by unique index: closing twice would subtract the
  remainder twice and could drive the outstanding quantity negative.

### ADR-147 — Approved commercial terms are snapshots

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Decision.** Approval freezes the offer, price, currency, supply mode and
  preparation range onto the request line.
- **Why.** When the cooperative later raises its price, the approved request
  keeps saying what was agreed. "What did we agree" and "what does the offer
  say today" are different questions, and only the first one settles a dispute.
- **A frozen price is NOT an amount owed.** Nothing in P11 is a settlement, an
  invoice, a commission or a payment; there are no bank details anywhere. That
  is P12's.
- **Eligibility is revalidated at approval**, not trusted from the draft: it
  can lapse in between.

### ADR-148 — Capacity is informational, and absent means unknown

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Decision.** A request exceeding a stated production capacity produces a
  **warning**. Nothing splits the order, reserves capacity, or decrements it.
- **Absent capacity means UNKNOWN, not zero.** Treating an unstated capacity as
  zero would exclude every cooperative that has not filled the field in.
- **Why.** Capacity is what a cooperative said it can usually make. It is not a
  balance, and P11 has no workflow that could honour a reservation against it.

### ADR-149 — An expected shipment is not stock

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Decision.** Conversion creates a shipment in `expected` with lot reference
  and dates NULL. No batch, no movement, no `stock_available`, no availability
  change.
- **Why NULL.** A lot reference and an expiry are facts about goods that exist.
  These goods do not exist yet, and inventing them would put a fact in the
  record that nobody has observed.
- **Atomic across cooperatives.** Two cooperatives become two shipments in one
  transaction, or none. Half a conversion would leave one cooperative expecting
  an order and the other not, under a request claiming to be converted.

### ADR-150 — Receiving remains the only route to `receipt_in`

- **Date.** 2026-08-01 (P11). **Status.** **accepted**.
- **Decision.** Nothing in P11 posts a movement of any kind. Goods become
  stock where they always have: a committed receiving session.
- **Why.** A supply plan is a statement of intent. If asking for something
  could create it, a shop's ledger would fill with goods nobody had counted.
- **Enforced** by four source scans in the diagnostics, matching scans in the
  test suite, and a `stock_available` md5 compared before and after every
  verification run.
- **And `stock_available` synchronisation stays deferred**, for the third phase
  running (ADR-126, ADR-140). P11 changes nothing about that boundary.

### ADR-151 — `updated_at` is not a supply promise

- **Date.** 2026-08-01 (P11.5). **Status.** **accepted**. Supersedes the
  staleness mechanism of ADR-143, whose *intent* stands unchanged.
- **Context.** P11 measured expected-inbound staleness by
  `ts_stock_shipment.updated_at`. I named the risk in the P11 report and
  shipped it anyway; governance sent it back.
- **The defect, reproduced on the live store.** A shipment expected 40 days
  ago with 7 units outstanding was correctly stale. Changing **only**
  `notes_internal` turned those 7 units back into supply, while `expected_at`
  never moved. A shop would stop ordering because somebody annotated a
  shipment.
- **Decision.** Age is measured from an OPERATIONAL date — expected, shipped
  or arrived. `updated_at` is displayed for audit and used for nothing.
- **Why.** `updated_at` records that a ROW changed. A promise changes when
  something physical changes, and those are different events.
- **Enforced** by six source-scanning diagnostics, because the defect was a
  line of code and no data check could have found it.

### ADR-152 — Expected inbound age uses operational dates, and a future date is not zero

- **Date.** 2026-08-01 (P11.5). **Status.** **accepted**.
- **Precedence.** In transit: `expected_at`, `shipped_at`, `created_at`.
  Arrived, receiving or partially received: `arrived_at` first — an expected
  date from six weeks ago says nothing about a shipment that turned up on
  Tuesday.
- **A future date is `future`, not `fresh` and not clamped.** `age_days` goes
  negative and `days_until_expected` is reported, because clamping to zero
  loses the one number an operator wants.
- **The `created_at` fallback is labelled**, and is not an exemption: a
  shipment created long ago still goes stale. Treating a dateless shipment as
  fresh indefinitely would hide it forever.
- **The threshold is INCLUSIVE**, and says so: exactly thirty days is fresh.
  Ages compare at day granularity, so the time of day never changes an answer.

### ADR-153 — One age policy, pure, and read by everything

- **Date.** 2026-08-01 (P11.5). **Status.** **accepted**.
- **Decision.** `ExpectedInboundAgePolicy` is the only place freshness is
  decided. No database, no clock of its own, no mutation; the evaluation date
  is injected. The repository returns facts, the policy classifies, the
  service aggregates, the Back Office displays, the diagnostics check.
- **Why.** P11 had two constants for one threshold and a comparison in the
  repository. Three places computing staleness three ways is how a screen and
  a calculation come to disagree about one shelf.
- **Consequence.** `ReplenishmentPolicy::STALE_INBOUND_DAYS` delegates rather
  than holding a second copy, and `countsAsSupply()` is read rather than
  recomputed so no caller can reach a different conclusion.

### ADR-154 — Acknowledgement remains operator-recorded

- **Date.** 2026-08-01 (P11.5). **Status.** **accepted**.
- **Context.** `sent_to_cooperative`, `partially_acknowledged` and
  `acknowledged` look like a cooperative confirming something. There is no
  integration behind them.
- **Decision.** They are labelled **operator-recorded** on the screen, require
  an employee, and are never described as a cooperative's confirmation.
- **An acknowledgement cannot refresh an age.** The age policy reads shipment
  dates only and knows nothing about request status. A promised date changes
  through `expected_at` — an explicit, operator-maintained field — and through
  nothing else.
- **Enforced** by a diagnostic requiring an employee behind any acknowledgement
  status, and by tests asserting the policy never mentions acknowledgement.

### ADR-155 — Settlement derives from `sale_out`, and from nothing else

- **Date.** 2026-08-01 (P12, restated P12.5). **Status.** **accepted**.
- **Decision.** A cooperative is owed money because goods LEFT. The only
  evidence that goods left is a `sale_out` movement in the append-only ledger.
  No other movement type, no order status, no invoice, no shipment record
  creates an obligation.
- **Why.** Every other candidate is a statement of intent that can be
  reversed without anything leaving a shelf. An order can be cancelled, a
  status can be clicked back, an invoice can be voided. A `sale_out` is a
  ledger row that says the balance went down, and it is written by exactly
  one place — fulfillment consumption (ADR-141).
- **Consequence.** Eligibility is decided by `occurred_at`, not `created_at`:
  when goods left is a fact about the world; when the row was written is a
  fact about the software. A movement backdated by an operator belongs to the
  period it happened in.
- **Enforced** by `SettlementPolicy::classify()` returning
  `not_a_sale_movement` for every other type, and by tests asserting seven of
  them individually.

### ADR-156 — The batch price snapshot is the financial truth

- **Date.** 2026-08-01 (P12, restated P12.5). **Status.** **accepted**.
- **Decision.** A settlement line is priced from `purchase_price_snapshot` on
  the batch the units came from. Not the current offer price, not the product
  price, not a price looked up at settlement time.
- **Why.** The batch snapshot records what was agreed when those specific
  units were received. A cooperative that renegotiated last week did not
  renegotiate the jars that sold last month.
- **Consequence.** Settlement joins neither `ts_cooperative_product_offer` nor
  `product`. Changing either changes nothing already settled, and nothing not
  yet settled either — the price travels with the goods.
- **Enforced** by tests asserting that no settlement file joins the offer or
  product tables, by a diagnostic, and by a mutation that swaps the snapshot
  for the current offer price and is caught.

### ADR-157 — One movement is settled once, in the whole system

- **Date.** 2026-08-01 (P12). **Status.** **accepted**.
- **Decision.** `uq_ts_settlement_line_movement` is UNIQUE on
  `id_ts_stock_movement` **alone**, not on (statement, movement).
- **Why.** A composite key would let the same sale be paid on two statements
  and both would look internally correct. The constraint has to be
  system-wide because the mistake it prevents is system-wide.
- **Consequence.** A replayed calculation adds nothing; a concurrent
  calculation loses the race at the database rather than in application code.
  Reconciliation still counts lines per movement, because a constraint that
  was dropped during a migration is exactly the situation worth detecting.

### ADR-158 — Purchased supply is excluded from sale-based V1

- **Date.** 2026-08-01 (P12). **Status.** **accepted**.
- **Decision.** Only `consignment` and `made_to_order` settle on sale.
  `purchased` stock is reported as
  `prepaid_or_external_settlement_required` — a distinct reason, not a
  generic exclusion.
- **Why.** Purchased stock was already paid for when it was received. Settling
  it again on sale would pay twice. It is not that purchased stock owes
  nothing; it is that what it owes was settled by a process V1 does not model.
- **Consequence.** A shop selling purchased stock sees an explicit reason on
  every excluded movement rather than silence. Reconciliation distinguishes a
  purchased sale with no line (expected) from an eligible sale with no line
  (a gap).

### ADR-159 — Financial arithmetic is decimal strings, never floats

- **Date.** 2026-08-01 (P12). **Status.** **accepted**.
- **Decision.** Every money figure is a decimal string at scale 6, computed
  with bcmath and stored in `DECIMAL(20,6)`. No float, no double, no `round()`
  on an amount.
- **Why.** A float error does not produce a wrong row. It produces a row that
  is wrong by a centime, sometimes, and nobody finds it until a cooperative
  does its own arithmetic and gets a different answer.
- **Consequence.** Rounding exists only for DISPLAY, ROUND_HALF_UP, at two
  decimals, and never round-trips into storage.
- **Enforced** by a source scan in the production diagnostics, by tests over
  seven files, and by a mutation replacing `bcmul` with float multiplication.

### ADR-160 — An approved statement is immutable

- **Date.** 2026-08-01 (P12, extended P12.5). **Status.** **accepted**.
- **Decision.** Approval computes a SHA-256 payload hash over the statement's
  totals, its lines and its adjustments, inside the same transaction that sets
  the status. After that: no adjustment, no line, no recalculation — not even
  the reconciliation's own "safe" recalculation, which is refused with
  `statement_frozen`.
- **Why.** Approval is the act that turns a calculation into an agreement. An
  agreement that can still move is not one.
- **The hash is never rewritten.** If a stored hash no longer matches the
  recomputed one, that is REPORTED. Rewriting it would hide the change rather
  than report it, which is the opposite of what a fingerprint is for.
- **`payload_hash` is nullable**, because an unapproved statement genuinely
  has no fingerprint. It is NULL, never `''` and never `'0'` — an empty string
  looks like a value and would pass a `!== null` check while meaning nothing.

### ADR-161 — Recording a payment is not executing one

- **Date.** 2026-08-01 (P12, restated P12.5). **Status.** **accepted**.
- **Decision.** TWIZA records that somebody paid. It does not pay. There is no
  bank API, no gateway, no account number, no IBAN and no credential anywhere
  in the module, in the schema or on the screen.
- **Consequence.** Every payment result carries `money_moved => false` and
  `bank_operation_executed => false`, so a caller can assert it rather than
  trust a comment. The Back Office says so in a banner on every state, again
  above the payment table, and once more as a warning AFTER a successful
  recording — because a green "Payment recorded" is precisely where somebody
  would assume a transfer had left the bank.
- **Method labels say where the money moved**: "Bank transfer made outside
  TWIZA", not "Bank transfer".

### ADR-162 — Payments settle the obligation without changing it

- **Date.** 2026-08-01 (P12). **Status.** **accepted**.
- **Decision.** The approved payload hash covers statement totals, lines and
  adjustments. It does **not** cover payments.
- **Why.** The obligation is frozen at approval: this is what TWIZA owes. A
  payment answers that obligation; it does not change what was owed. If
  payments were in the payload, the fingerprint of an agreed figure would move
  every time somebody paid part of it, and "has this changed since we agreed?"
  would become unanswerable.
- **Consequence.** `payment_status` is DERIVED from the sum of payment rows
  against the net, never assigned. A settable status would let a statement be
  marked paid with nothing recorded against it, and the cooperative would have
  no way to show otherwise.
- **Overpayment is REFUSED, not warned about.** Recording more than is owed
  would make a cooperative appear to owe TWIZA money, and no workflow in this
  module can resolve that.

### ADR-163 — Adjustments are append-only and carry their sign in their type

- **Date.** 2026-08-01 (P12). **Status.** **accepted**.
- **Decision.** An adjustment amount is always positive; the TYPE carries the
  sign. There is no update and no delete — a wrong adjustment is answered by
  another adjustment.
- **Why.** A negative amount on a credit would silently become a debit, and
  the row would still read "credit" to anyone scanning the table.
- **Consequence.** `ts_settlement_adjustment` has no `updated_at` and no
  `updated_by`, because there is no update. The repository has no
  `updateAdjustment` and no `deleteAdjustment`.

### ADR-164 — The settlement UI cannot edit a source financial line

- **Date.** 2026-08-02 (P12.5). **Status.** **accepted**.
- **Decision.** `AdminTsSettlements` has no editable price and no editable
  quantity, in any state, for any role. Amounts render as text. There is no
  control to delete a line, edit a movement, change a batch, change a
  cooperative snapshot, or execute a transfer.
- **Why.** A form field over the batch snapshot would make the snapshot
  advisory, and ADR-156 is the guarantee the whole phase rests on.
- **Enforced** by the render harness asserting the ABSENCE of nine control
  names across every rendered state, by a test scanning the template and the
  controller, and by a mutation that adds a price input and is caught.
- **Corrections go through adjustments**, which are signed, attributed and
  additive — a correction that leaves a trail rather than one that replaces
  the original figure.

### ADR-165 — Reconciliation may repair derived state, and nothing else

- **Date.** 2026-08-02 (P12.5). **Status.** **accepted**.
- **Decision.** `SettlementReconciliationService` reports 22 findings, each
  carrying `expected` and `actual` side by side. Its `analyse()` is read-only
  in every branch. It offers exactly three actions, and every one recomputes a
  DERIVED value from rows that already exist: totals from lines, payment
  status from payments, and a no-op that reports a movement is already
  eligible for the next calculation.
- **Forbidden, with no branch that could do it:** create a payment, approve a
  statement, change a price or a quantity, delete a line, touch a `sale_out`,
  modify an Order or a Product, or decide which cooperative an orphaned
  movement belongs to.
- **Why.** Recomputing arithmetic somebody already authorised is not a
  decision. Everything else is a financial judgement that somebody has to put
  their name to.
- **Consequence.** Every result carries four zero counters —
  `payments_created`, `statements_approved`, `prices_changed`,
  `lines_deleted` — so a caller can assert the absence rather than trust it.
  Anything unlisted is refused as `action_not_safe`.

### ADR-166 — A late movement is never silently appended

- **Date.** 2026-08-02 (P12.5). **Status.** **accepted**.
- **Decision.** An eligible sale that falls inside an already-approved period
  is **not** appended to that statement. It remains unsettled, is eligible for
  the next open period whose window covers it, and is reported as
  `late_movement_in_approved_period` — a different finding from a merely
  unsettled sale.
- **Never done:** changing the movement's `occurred_at` to make it fit, or
  reopening an approved statement automatically.
- **Why.** Appending would move an agreed figure after the agreement.
  Rewriting `occurred_at` would falsify when goods left. Reopening
  automatically would make approval provisional.
- **Periods and gaps.** Periods may not overlap while live — the check runs
  both when a period is drafted and again when it is opened, because a draft
  from last week may overlap one opened since. Gaps between periods are
  permitted and are precisely what makes this rule workable: a late movement
  waits for a window that covers it, and if none exists, one is opened.

### ADR-167 — The "not a transfer" notice is a banner, not a tooltip

- **Date.** 2026-08-02 (P12.5). **Status.** **accepted**.
- **Decision.** The notice appears on the settlements screen in every state,
  again above the payment table, and once more as a warning after a payment is
  recorded.
- **Why.** A tooltip is read by whoever already suspects. The person who needs
  the sentence is the one who does not.

### ADR-168 — Statuses are translated at the screen, not in the domain

- **Date.** 2026-08-02 (P12.5). **Status.** **accepted**.
- **Decision.** `PeriodStatus::labels()`, `StatementStatus::labels()`,
  `PaymentStatus::labels()`, `AdjustmentType::labels()` and the payment method
  labels return English. The controller puts them through the translator; the
  template never does.
- **Why.** A status is a domain fact, not a piece of copy. The screen is what a
  Moroccan operator reads, so the screen is where it becomes French or Arabic.
  Keys are never translated — only what a human reads.

### ADR-169 — A period may be drafted before it is opened

- **Date.** 2026-08-02 (P12.5). **Status.** **accepted**.
- **Decision.** `draftPeriod()` creates a period in `draft`, which refuses to
  calculate. `openDraft()` moves it to `open`, re-checking overlap.
- **Why.** An operator can propose next month's boundaries, have somebody look
  at them, and only then let the window start collecting money.
- **`opened_at` is NOT NULL**, so a draft records when its window was proposed
  and `openDraft()` overwrites it with when it was actually opened. The screen
  shows nothing in that column while the period is a draft. A nullable column
  would read better; it was not worth manufacturing a schema version for.

### ADR-170 — A period is approved only when every statement in it is

- **Date.** 2026-08-02 (P12.5). **Status.** **accepted**.
- **Decision.** `approvePeriod()` is refused while any statement in the period
  is unapproved, and it names them. It approves no statement itself.
- **Why.** Approving the period says "these are the figures for this month".
  If one cooperative's statement is still under review, that sentence is not
  yet true. Each statement is approved individually, by the employee who
  checked it.

### ADR-171 — An amount has one spelling

- **Date.** 2026-08-02 (P12.5). **Status.** **accepted**.
- **Context.** `SettlementPolicy::normalise()` trimmed its input and returned
  it. "20", "20.0" and "20.000000" are the same money and were three different
  strings.
- **Consequence of the old behaviour.** Two places in this phase compare
  amounts by IDENTITY rather than by value: the payment idempotency key
  (`sha256` of amount and reference) and the approved payload hash. One
  payment spelled two ways produced two keys and therefore two payment rows;
  one statement whose figures arrived spelled differently produced two hashes.
- **Decision.** `normalise()` pads numeric input to full scale through bcmath.
  Non-numeric input is returned trimmed rather than forced to `0.000000`,
  because turning unreadable input into a confident zero would hide it.
- **Found by** writing the P12.5 idempotency test, not by a failure in
  production — the settlement tables have never held a row on this shop.

### ADR-172 — A reversal never erases the original event

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** The order context stays. The reservation stays. The
  fulfillment stays. The `sale_out` stays. The settlement line stays. The
  approved statement stays, paid or not. P13's seven tables EXPLAIN what
  happened afterwards; not one of them undoes what already happened.
- **Why.** A shop that deletes the sale when goods come back cannot answer
  "how many did we actually sell in July", and a cooperative paid from that
  number cannot check it. Reversal-by-deletion also destroys the only evidence
  that the reversal was justified.
- **Enforced** by four topics asserting the ABSENCE of any UPDATE or DELETE
  against `ts_stock_movement`, `ts_settlement_line`, `ts_settlement_statement`
  and `ts_stock_batch` across every reverse-path file and the controller; by a
  source scan in the production diagnostics; and by
  `sale_out_reversed_or_deleted`, which watches for a sale with a non-negative
  delta or a reversal pointer.

### ADR-173 — Releasing a confirmed reservation requires an approved cancellation

- **Date.** 2026-08-02 (P13). **Status.** **accepted**. **Supersedes part of
  ADR-124.**
- **Context.** P9 refused `confirmed → released` outright and left the edge
  out of the state machine, noting that releasing a confirmed reservation means
  cancelling a customer's order, and that is a workflow rather than a status
  change.
- **Decision.** P13 IS that workflow. The edge now exists, and exactly one
  caller takes it: `CancellationExecutionService`, which checks an APPROVED
  cancellation case first and releases with the typed reason
  `cancellation_approved`.
- **What did NOT change.** `ReservationLifecycleService::release()` still
  refuses a confirmed reservation outright. The guard was never the state
  machine — it was the service.
- **Why not leave the edge closed.** P13 would have had to write the UPDATE by
  hand, and the locking and the `AND status = from` guard live in the
  repository transition. A hand-written UPDATE beside a state machine that
  forbids it is worse than an edge with a guarded caller.
- **Enforced** by a test asserting `ReleaseReason::CANCELLATION_APPROVED` has
  exactly ONE user across every service and controller — a second user would be
  a second route past the guard.

### ADR-174 — An authorization is permission, not stock and not money

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** A `ReturnAuthorization` creates no stock and no financial
  credit. Expiry withdraws the permission and touches the ledger not at all.
- **Why.** Permission was never stock in the first place, so there is nothing
  to take away. An authorization that reserved stock would hold units for goods
  that might never arrive.
- **The ceiling is arithmetic**: `consumed − already authorized`, never
  negative. Three sold and three authorized means a fourth is refused by
  subtraction rather than by somebody noticing.
- **Consequence.** Every result carries `stock_created => 0` and
  `ledger_changed => false`.

### ADR-175 — Returned goods require an inspection before they are stock

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** Arriving is not becoming stock. Units enter the ledger only at
  the commit, and only for dispositions a COMPLETED inspection has approved.
- **A critical finding cannot coexist with a sellable restock.** Not "should be
  reviewed" — cannot. `visible_damage`, `contaminated`, `expired`,
  `missing_parts` and `used_item` each block it. A contaminated or expired item
  on a shelf is a person getting ill, and no operational convenience is worth
  leaving that to somebody's judgement at the end of a long day.
- **Identity mismatches block it for a different reason.** `wrong_product` and
  `wrong_combination` mean what came back is not what left, so putting it into
  the original batch would put somebody else's product under this cooperative's
  name.
- **The decision must describe the numbers.** More than one destination is
  exactly what `partial` means; a single decision for a split is refused, and so
  is `partial` for a single destination.
- **Each destination must be the right KIND of place.** Damaged goods in a
  sellable location is the same failure as an uninspected restock, by another
  route.

### ADR-176 — Return movements are positive, and are the tail of a commit

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** `customer_return_in`, `return_quarantine_in` and
  `return_damaged_in` are all POSITIVE. A return puts units INTO the ledger and
  never takes the original sale back out.
- **Three types, not one**, because where the units land is a different fact
  from the fact that they came back, and one type would lose it.
- **`reference_line_id` is the returned line**, which names the allocation the
  units left on. That is the thread back to the sale, and to the price it was
  settled at; the posting path refuses a movement missing either reference.
- **Refused by the generic path**, like an opening, a receipt and a sale
  (ADR-131). Posted there, a return would create stock with no authorization
  behind it, no inspection deciding where the units may go, and no link to the
  allocation they left on.
- **Rejected units produce neither a batch nor a movement.** The commit loop
  covers accepted, quarantined and damaged; the ABSENCE of `rejected` from that
  loop is the guarantee, and a test asserts that absence.

### ADR-177 — Returned goods create NEW batches, one per disposition

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** Every disposition gets its own batch. Accepted and quarantined
  units must never share one.
- **Why.** They are physically in different places and one of them may never be
  sold. Merging them would make a quarantine decision invisible the moment
  somebody looked at a balance.
- **Everything financial is copied from the ORIGINAL**: cooperative, product,
  purchase price, currency, supply mode. The returned units are the same units
  bought at that price. What is NOT copied is the identity — the new code
  carries the original batch's code inside it, so the origin is readable rather
  than inferred.
- **Status by disposition**: accepted → `open`; quarantined and damaged →
  `blocked`. A blocked batch takes goods IN and lets nothing out, which is
  exactly what "physically here, commercially not available" means. The same
  mapping receiving already uses.
- **A plain post-consumption cancellation expects nothing back.** The goods may
  be lost. Authorizing a return for it would promise stock that is never coming,
  so it is refused with `type_expects_no_return`. If goods are genuinely lost,
  the financial handling is an explicit approved adjustment, not an invented
  return.

### ADR-178 — A financial reversal is a new obligation, never an edit

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** A credit does not reduce the statement's gross, adjustments or
  net; does not touch the line it credits; does not change the payment status;
  does not rewrite the payload hash; does not remove or alter a payment record.
- **A paid statement is never reduced.** The payment record says a specific
  figure was paid. Reducing the figure afterwards makes the payment record
  disagree with what it paid, and neither number can then be trusted.
- **The credit goes downstream**: to the next open period's statement, or a
  supplemental one. Directing it at the statement it reverses is refused as
  `same_statement` — that would be editing that statement by another name.
- **V1 does not net it automatically.** Somebody chooses the statement, and the
  choice is recorded with their employee id.
- **Append-only.** There is no update that changes an amount; a wrong credit is
  answered by another record, the same way a wrong adjustment is.

### ADR-179 — A credit is priced from the ORIGINAL settlement line

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** `amount = quantity × the original line's unit_purchase_price`.
  Not the offer price, not the batch as it stands today, not anything
  recomputed.
- **Why.** The price that was owed is the price that is credited. Anything else
  credits a cooperative a figure it was never charged, and the two sides stop
  agreeing about the same transaction.
- **Enforced** by `FinancialReversalService` joining neither the offers table
  nor the batch table and instantiating no `Product`; by a diagnostic comparing
  the stored price against the line's; and by the arithmetic being bcmath
  through `SettlementPolicy::lineAmount` (ADR-159).

### ADR-180 — One physical return is credited once, in the whole system

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** `uq_ts_settlement_reversal_movement` is UNIQUE on
  `id_ts_stock_movement_return` alone.
- **Why.** The same units coming back once cannot be paid for twice. The
  constraint is system-wide because the mistake it prevents is system-wide.
- **The service checks it BEFORE the quantity ceiling**, so a second attempt on
  a credited movement reports `movement_already_credited` rather than
  incidentally bouncing off a limit and reporting the wrong reason. That
  ordering is asserted by a test, because it is invisible from the outside.

### ADR-181 — No customer PII is copied onto the reverse path

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** `id_order` is an id and nothing else. No name, no email, no
  phone, no address, in any of the seven tables or on the screen.
- **Why.** A return record is an operational and financial artefact. Copying
  the customer's details into it duplicates personal data into a second place
  that has to be protected, corrected and eventually deleted — for no
  operational gain, since PrestaShop already holds it.
- **Enforced** by a test examining all seven `CREATE TABLE` statements and the
  template, and by a source scan in the diagnostics.

### ADR-182 — TWIZA executes no refund

- **Date.** 2026-08-02 (P13). **Status.** **accepted**. **Extends ADR-161.**
- **Decision.** There is no gateway, no bank operation, no card, no credential
  anywhere on the reverse path. A credit is a record of what is owed back, not
  a payment.
- **Consequence.** Every financial result carries `refund_executed => false`,
  `money_moved => false` and `bank_operation_executed => false`, so a caller can
  assert it rather than trust a comment. The Back Office says so in a banner on
  every state, and again as a warning AFTER a credit is approved — a green
  "Credit approved" is exactly where somebody would assume money had gone back.

### ADR-183 — No reversal is triggered by an order status

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** P13 registers no hook and reads no order state, except in the
  RECONCILIATION, which detects an order PrestaShop calls cancelled and
  **suggests** a case. It opens none.
- **Why.** A status can be clicked back and stock cannot. An automatic reversal
  on a status change means one mis-click creates stock that does not exist, or
  credits a cooperative for goods still in a customer's kitchen.
- **Enforced** by tests asserting no `OrderState`, no `getCurrentState(`, no
  `id_order_state` and no `registerHook` outside the reconciliation; by the
  three accepted P8.5 hooks still being the only three; and by a source scan.

### ADR-184 — Reconciliation may repair derived status, and nothing else

- **Date.** 2026-08-02 (P13). **Status.** **accepted**.
- **Decision.** Twenty findings, each carrying expected and actual. Two safe
  actions, both recomputing a derived status from rows that already exist.
- **Never done:** post a movement, approve a credit, execute a refund, alter an
  order, guess how many units came back, or open a case from a status.
- **Three findings deliberately offer no repair**, because the obvious repair
  would be the wrong thing: creating a missing credit is a financial decision;
  posting missing movements is creating stock; and reducing a paid statement is
  precisely what ADR-178 forbids.
- **Consequence.** Every result carries `movements_created`,
  `credits_approved`, `refunds_executed` and `orders_altered` as zero.

### ADR-185 — The returns screen cannot edit a source financial fact

- **Date.** 2026-08-02 (P13). **Status.** **accepted**. **Mirrors ADR-164.**
- **Decision.** `AdminTsReturns` has no control that edits a `sale_out`, edits
  a settlement line, changes a purchase price, deletes financial history, or
  refunds anybody. The original allocation, batch, price and quantity render as
  TEXT.
- **There is no amount field on the credit form.** The amount is computed from
  the original line price, and a field over it would make that price advisory.
- **Enforced** by a render harness asserting the ABSENCE of nine control names
  in every state, and the presence of both banners in every state.
- **The screen states each case's physical and financial effect in words**, so
  an operator can see before pressing anything whether stock can come back and
  whether a credit is possible.

### ADR-186 — Coexistence is a contract, not a synchronisation

- **Date.** 2026-08-02 (P14). **Status.** **accepted**. **Completes the
  deferral in ADR-061 and ADR-097 without reversing either.**
- **Context.** ADR-097 deferred `StockAvailable` synchronisation and said
  closing the gap would be "a phase of its own with its own contract". It gave
  three reasons. Two are now answered: quarantined stock can be told from
  sellable (P6, P7, P13) and units can be reserved (P9). The third — that
  `stock_available` is PrestaShop's table and writing to it makes TWIZA a
  second author of a number the store already owns — is a governance question
  about ownership, not a capability question, and no amount of further code
  answers it.
- **Decision.** P14 writes the contract and measures the gap. **TWIZA still
  writes nothing to `stock_available`, in any mode.**
- **Four modes are DECLARED, one is BUILT.** `observe` is implemented and is
  the default. `advisory`, `authoritative_twiza` and
  `authoritative_prestashop` are declared so the contract is written down and
  reviewable, and every one of them is refused at runtime.
- **Why declare what is not built.** A contract that named only the mode it had
  is not a contract, it is a description. Naming the modes forces the question
  "which of these would write, and who decides that" to be answered on paper
  before anybody writes the code.
- **`permitWrite()` returns false in EVERY mode**, including the implemented
  one — `observe` refuses because writing is forbidden, not because it is
  unbuilt. The answer is a function call a test can pin down rather than an
  assumption spread over a codebase, and a diagnostic asserts it stays false.
- **Enforced** by a test scanning every PHP file in the module for a write or
  an ORM call, and by two source scans in the production diagnostics.

### ADR-187 — An untracked product is not a discrepancy

- **Date.** 2026-08-02 (P14). **Status.** **accepted**.
- **Decision.** Eight classifications, of which only five count as a
  divergence. `not_tracked_by_twiza`, `agreed` and
  `managed_by_advanced_stock_management` do not.
- **Why.** Most of this catalogue is not tracked by TWIZA at all — 77 of 77
  rows on the day P14 shipped. A report calling every one of them a discrepancy
  would be five hundred lines of noise with the one real gap lost in it, and a
  report nobody reads is worth nothing on the day it is right.
- **Advanced Stock Management wins over everything**, including a negative
  ledger. A row PrestaShop's own multi-warehouse module drives belongs to a
  third system, and reporting a difference against it would be reporting on
  that system rather than on either of ours.
- **Risk is named, not signed.** `oversell` is the shop promising more than
  TWIZA can hand over — the one that reaches a customer. `undersell` is a
  cooperative's goods sitting unseen. A report mixing "−3" meaning oversell
  with "−3" meaning a negative ledger would be read wrongly on the day it
  mattered, so the magnitude is always a non-negative size.
- **Consequence.** A divergence is reported to the diagnostics as a WARNING,
  not an error: it is a fact about two systems, not a defect in this module,
  and an error would put the health screen permanently red for the condition
  P14 exists to observe. A negative ledger stays an error, because that one IS
  a defect.

### ADR-188 — A measurement is recorded, so a gap can be tracked

- **Date.** 2026-08-02 (P14). **Status.** **accepted**.
- **Decision.** `ts_stock_parity_snapshot` records what BOTH systems said, per
  row, per run: both figures, the classification, the magnitude, the risk, the
  mode and the policy version.
- **Why both figures, even when they agree.** A snapshot that only kept
  disagreements could not show a gap closing. A gap that is the same size next
  month is a different problem from one that doubles, and neither is visible
  from a single glance at today.
- **Why the derived values are stored** rather than recomputed on read: a
  historical row keeps the meaning it had when it was taken, rather than the
  meaning today's code would give it.
- **Idempotent per run and row**, keyed on (run, product, combination, shop)
  and never on the clock. Two `measure()` calls are two RUNS — measuring again
  is a new observation, not a repeat of the old one.
- **There is no operator-facing delete.** A snapshot is evidence of what two
  systems said on a day, and removing it would remove the evidence that a gap
  once existed. The only delete is `deleteRunForFixture`, named for what it is.

### ADR-189 — One sellability decision, reached by every path

- **Date.** 2026-08-02 (P15). **Status.** **accepted**.
- **Decision.** `AvailabilityEligibilityPolicy` is the only thing in the module
  that decides whether a unit may be sold. Every read reaches it through
  `AvailabilityService`, and no query decides sellability in SQL.
- **What was wrong.** P14's `StockParityRepository::ledgerBalances()` decided it
  itself, in a SQL `CASE`: location type, location active, batch status, expiry.
  Four columns. The authoritative policy decides it from thirteen. The nine it
  did not check included whether the sales point was active, whether it was
  suspended, and whether it could store stock at all.
- **Reproduced before it was fixed**, three ways, on a fixture of ten units:
  with the sales point deactivated, with its storage capability revoked, and
  with it suspended, the coexistence figure said `10` sellable and the authority
  said `0` in every case.
- **Why it mattered here and not in P14.** P14 only reported the number. P15
  publishes it to `stock_available`, where ten unsellable units become ten units
  offered to customers.
- **This is ADR-098 again.** P7A.5 recorded that when the detailed query and the
  summary query each wrote their own SELECT list, the summary's list was shorter
  and the missing columns became missing rules. P14 wrote a third list and lost
  a different set of rules. The fix is the same fix: one list, one policy, and a
  test that counts the readers.
- **`ledgerBalances()` is deleted**, and a comment stands where it was saying
  what it did and why it was wrong — because the next person to want a quick SQL
  total should meet that first.

### ADR-190 — Governance takes the decision ADR-186 deferred

- **Date.** 2026-08-02 (P15). **Status.** **accepted**. **Supersedes** the
  deferral in ADR-186, and the "TWIZA writes nothing to `stock_available`"
  clause of ADR-061 and ADR-097, **for `advisory` mode only**.
- **Decision.** TWIZA may write `stock_available`, under `advisory` mode, and
  only through a publication that a named employee planned, read and approved.
- **What ADR-097 actually said.** Three reasons to defer synchronisation. Two
  were answered by P6, P7, P9 and P13. The third — "`stock_available` is
  PrestaShop's table; writing to it from here makes TWIZA a second author of a
  number the store already owns" — was described as a governance decision about
  ownership, not a technical problem, and was left to governance. ADR-186
  restated that and said the write "is a separate decision with its own
  contract".
- **P15 is that decision arriving.** The phase brief required that any write to
  `stock_available` be deterministic, idempotent, fully explainable, reversible,
  measurable, independently verifiable, protected against duplicate execution
  and demonstrated with live evidence. That list is the contract ADR-097 asked
  for, and it is the condition on which the permission is granted.
- **Recorded as a supersession, not a silent change.** The earlier ADRs are not
  edited. `permitWrite()` still answers for every mode, and it still says no for
  three of them.
- **What did not move.** The ownership. PrestaShop still owns the table, still
  publishes the figure, and still performs every write (ADR-191). TWIZA
  proposes; a person disposes; PrestaShop writes.
- **What is still refused.** `authoritative_twiza` and
  `authoritative_prestashop` remain declared and unbuilt. They differ from
  `advisory` in exactly one respect — that no person decides — and that one
  respect is the whole of the governance P15 was given. Unattended writing is a
  separate decision again.
- **A migration never turns it on.** `upgrade-1.5.0.php` seeds `observe` when
  the key is absent and never sets `advisory`. A shop that upgrades overnight
  must not wake up publishing quantities nobody approved.

### ADR-191 — TWIZA asks PrestaShop to write; it never writes the table

- **Date.** 2026-08-02 (P15). **Status.** **accepted**.
- **Decision.** Every quantity change goes through
  `StockAvailable::setQuantity()`, PrestaShop's own API, called from exactly one
  file: `Infrastructure/PrestaShop/StockAvailableWriter`. There is no `INSERT`,
  `UPDATE` or `DELETE` against `stock_available` anywhere in this module — that
  was true before P15 and is still true after it.
- **Why not a raw `UPDATE`.** It would have been three lines shorter and would
  have left the row's cache stale, the `actionUpdateQuantity` hook unfired, no
  stock movement recorded, and shop-group stock sharing ignored. Every module
  listening for that hook — including the ones that email customers about
  restocks — would have believed nothing happened.
- **Every call reads back.** `setQuantity()` returns nothing an application can
  trust: it returns early and silently when the product is driven by Advanced
  Stock Management, and `false` only for a malformed id. "No error" and "the
  quantity is now what I asked for" are different claims, and the writer only
  ever reports the second.
- **It never creates a row.** PrestaShop makes these when a product is made. A
  product with no `stock_available` row is not a product the shop publishes, and
  TWIZA does not bring one into existence.
- **The boundary narrowed rather than disappeared.** The scans that used to
  assert "nobody calls the API" now assert "exactly one file does, and it is the
  writer" — a stronger claim than the old one, because the old one never had to
  say where.

### ADR-192 — A plan is read, then authorised, then written

- **Date.** 2026-08-02 (P15). **Status.** **accepted**.
- **Decision.** Publishing is four separate acts by named employees: `plan()`,
  `approve()`, `apply()`, `revert()`. `apply()` accepts only an approved plan.
- **Why approval is separate from planning.** The act being authorised changes
  what customers are offered. A single button that computed and wrote in one
  motion would give nobody the chance to read what it was about to do.
- **Every line carries a reason, including the ones that were written.** "Why
  did this quantity change?" and "why did that one not?" are the same question.
  A plan that only explained its refusals would leave an operator unable to
  check the half that actually moved.
- **A plan is a photograph.** Between the photograph and the write, an order may
  have been placed, another module may have adjusted the row, or somebody may
  have typed a number by hand. Each line is re-read at apply time and skipped —
  never overwritten — if the shop has moved. Overwriting silently would make
  TWIZA the cause of a discrepancy it was built to measure.
- **One plan open at a time.** Two would each hold a `previous_quantity` read at
  a different moment, and the second would record as "previous" a number the
  first had just put there.
- **Applying asks for a typed word.** `APPLY`, in a text box. The one action in
  the module whose effect a customer can see should not be reachable by a stray
  double-click.

### ADR-193 — A revert restores only what the publication still owns

- **Date.** 2026-08-02 (P15). **Status.** **accepted**.
- **Decision.** Every applied line stores `previous_quantity`, and `revert()`
  restores it — but only for rows that still hold exactly what the publication
  put there.
- **Why the condition.** If somebody has changed the row again since, restoring
  would overwrite THEIR number with a figure from before their change. A revert
  that undoes a stranger's work is not a revert.
- **A refused line is recorded, not silently skipped.** The line keeps its
  `failure` text saying the shop moved, and the publication does not claim
  `reverted` unless every line came back.
- **`applying` is revertible too.** An apply that died halfway is exactly the
  case where somebody needs to put the quantities back, and refusing because the
  run never finished would leave them with no way to do it.
- **Reversibility is stored, not recomputed.** The quantity to restore is on the
  line, written when the line was planned. Recomputing it later from figures
  that have since moved would restore the wrong number.

### ADR-194 — The claim is persisted before the first quantity moves

- **Date.** 2026-08-02 (P15). **Status.** **accepted**.
- **Decision.** `apply()` opens one transaction, reads the publication row `FOR
  UPDATE`, verifies the status is `approved`, and immediately writes the status
  `applying` — before any quantity is touched. Only then does it lock the lines
  and write.
- **Why the lock is not enough on its own.** The writes fire PrestaShop's
  `actionUpdateQuantity` hook. A third-party listener that opens its own
  transaction would implicitly commit ours and release the row lock, because
  MySQL has no nested transactions. The lock is the primary protection; it is
  not a protection this module can guarantee alone.
- **So the claim is the backstop.** If the lock is ever lost that way, the
  `applying` status has already been persisted, and a concurrent request reads a
  status that `apply()` does not accept. It refuses instead of writing
  everything a second time.
- **Three layers, not one.** The row lock, the claim, and a `UNIQUE` operation
  key per line with an `applied` flag checked under that lock. The writer adds a
  fourth by short-circuiting a row already at the target quantity.
- **`FOR UPDATE` uses `executeS()`.** PrestaShop appends `LIMIT 1` to
  `getRow()`, and `... FOR UPDATE LIMIT 1` is a syntax error — the trap this
  codebase fell into in P9, P10 and P12 (ADR-118).

### ADR-195 — A diagnostic that fires on a supported configuration is a defect

- **Date.** 2026-08-02 (P15). **Status.** **accepted**.
- **Decision.** There is no diagnostic check for "this shop is in advisory
  mode", and none was kept.
- **Why one was written and then removed.** It seemed useful to surface, on the
  health screen, that a shop can now change customer-facing figures. But
  `integrityProblemCount()` counts warnings as problems, so the check left the
  health screen permanently unclean for a configuration the module supports and
  an operator chose deliberately.
- **The cost of that.** A screen that is never clean is a screen nobody reads.
  One permanent warning teaches an operator to ignore the next real one.
- **Where the information lives instead.** The coexistence panel names the
  active mode, in words, directly above the publication panel, and the
  publication panel says whether writing is available. Neither is a finding.
- **What the diagnostics DO check about the new boundary**: that no file outside
  the writer calls the `StockAvailable` API; that no mode other than `advisory`
  permits a write, which is what a quiet edit to `permitWrite()` would look
  like; that both publication tables and both unique keys exist; that no
  publication is stuck `applying`; and that no line claims to be applied or
  restored without recording when, or to what.

### ADR-196 — The published quantity is read from the database, not from an entity

- **Date.** 2026-08-02 (P16). **Status.** **accepted**.
- **Decision.** `StockAvailableWriter::currentQuantity()` reads
  `stock_available.quantity` through `StockParityRepository`, and never through
  `new StockAvailable($id)`.
- **What was wrong.** `ObjectModel` construction goes through PrestaShop's
  `EntityMapper`, which keeps loaded entities in a static array for the life of
  the request (`ObjectModel::$cache_objects`). A `ROLLBACK` does not evict it,
  and neither does `Cache::flush()` — it is a plain PHP array, not the cache
  layer.
- **Reproduced on this installation**, one process, one row: raw SQL said 99,
  `getQuantityAvailableByProduct()` said 99, `new StockAvailable(1184)` said
  **106** — the value a rolled-back transaction had tried to write.
- **Why it was fixed in P16 rather than left.** Narrow in production today: each
  admin POST is one action in one request, and the entity cache starts empty.
  But recovery decides whether a crashed run already wrote a row by asking this
  exact question, and a read that can disagree with the database is not a
  foundation to put that decision on.
- **The id still comes from `getStockAvailableIdByProductId()`**, which is a
  plain query and applies PrestaShop's own shop and shop-group restrictions — so
  a shop group that shares stock keeps resolving to the row it always did. Only
  the quantity read changed.
- **It reads through the class that already owns that table.** Not a second
  reader alongside `shopQuantities()` — the same class, asked for one row. Two
  answers to "what does PrestaShop say for this row" is the shape ADR-189 was
  written about.

### ADR-197 — Recovery finishes the publication that exists; it never makes another

- **Date.** 2026-08-02 (P16). **Status.** **accepted**.
- **Decision.** `recover()` works on the publication whose code it was given,
  under that code, and the only row it creates is an attempt record. There is no
  call to `nextCode()`, no insert into the publication table, and no new line —
  asserted structurally by a test, not only by reading.
- **What strands a publication, and what does not.** `apply()` runs in one
  transaction, so an ordinary crash leaves nothing: MySQL rolls the claim, the
  line updates and the quantity writes back together and the publication is
  `approved` again. **Reproduced first**, and it is why P16 is small.
  What does strand is ADR-194's case — a third-party listener on
  `actionUpdateQuantity` opens its own transaction, implicitly committing ours,
  and the process then dies.
- **Two shapes, both reproduced live.** (B) the line was written and marked:
  `apply()` refuses it and only `revert()` can touch it, which abandons the
  publication. (C) the line was written and NOT marked: `apply()` refuses it
  **and** `revert()` restores nothing, because a revert only restores lines
  marked applied. The quantity sits on the shop front with nothing recording
  it. On the fixture the shop was left at 10 instead of 199 and the module had
  no way to correct it.
- **The rule that makes (C) recoverable.** `stillApplicable()` is right for an
  apply and wrong for a recovery: it asks "has the shop moved since the plan",
  and in (C) it has — because this publication moved it. So recovery classifies
  a line its own way: a row already holding the target is **adopted** (marked
  applied, not written again), a row untouched since the plan is written, and a
  row at any other value was moved by somebody else and is skipped.
- **Adopting is what makes it revertible.** That is the whole fix: the stranded
  line becomes a recorded one, and `revert()` can reach it.
- **The honest limit.** If a third party happened to set exactly the quantity
  this publication intended, recovery adopts their value and a later revert
  would move it to `previous_quantity` — undoing a change that was not ours,
  which ADR-193 exists to prevent. Accepted knowingly: the alternative is a
  committed customer-facing quantity the module can neither finish nor undo.
  Adopted lines carry their own reason so an operator can see which rows were
  adopted rather than written.
- **A claim now carries a time.** Until P16 it said only THAT a run had started.
  Recovery takes a claim over, and taking one over from a run that is merely
  slow is how two processes end up writing the same rows — so an `applying`
  publication must have stood for a grace period (default 300s) before it can be
  recovered. A `partially_applied` one waits for nothing: its apply returned.
- **Retry is the same operation.** `partially_applied → applying` is the one
  transition P16 added. A publication that finished leaving failed lines behind
  would otherwise be stranded one level below the ones P16 was built to rescue.
- **Operator-driven only.** No cron, no hook, no automatic recovery — least of
  all one on `actionUpdateQuantity`, the hook whose listeners cause the
  interruption in the first place.

### ADR-198 — A declaration that disagrees with the code is worse than none

- **Date.** 2026-08-02 (P16). **Status.** **accepted**.
- **Decision.** `ParityIntegrityRepository::keys()` is verified against the
  checks the file actually produces, in both directions, by a test that reads
  the source.
- **What was wrong.** P15 added six checks to `runAll()` and none of them to
  `keys()`. The test pinned `count($keys) === 20`, which stayed green for a
  whole phase while the declared list quietly described two thirds of the file.
- **Why the count alone was never enough.** A magic number tests that somebody
  updated a number, not that the number is true. The list is now checked against
  the `result()` and `staticResult()` calls in the file — every key declared must
  be produced, and every key produced must be declared.
- **Both emitters, deliberately.** The first version of the check knew only
  about `staticResult()` and reported nine correctly-declared keys as
  undeclared. A scanner that knows about one of two code paths is the same class
  of defect it is looking for.
- **And every key must have a label.** A check with no words on the health
  screen is a machine code shown to an operator at the moment they have to
  decide something.

### ADR-199 — The module reads its own source once

- **Date.** 2026-08-02 (P17). **Status.** **accepted**.
- **Decision.** `Infrastructure\Source\ModuleSourceIndex` is the only class that
  walks the module's own source tree. Diagnostics that judge the shipped code
  ask it for the raw, comment-stripped or comment-and-string-stripped form of a
  file; none of them opens, walks or tokenises anything itself.
- **What was wrong, measured before it was touched.** The health screen took
  **875.6 ms**, of which `integrityChecks()` was **1 037 ms** when run alone —
  86% of the page. Fourteen diagnostics run on it; eight walked the module tree
  and re-tokenised the same 2 483 KB separately.
- **The worst of it was quadratic, and it was mine.**
  `ParityIntegrityRepository::rawSource($basename)` — added in P15 to fix a
  scanner that was reading its own documentation as a breach — walked the WHOLE
  tree to find one file by name, and was called once per file inside a loop over
  every file. 211 files became roughly **44 500 directory visits per page load**.
  That single repository cost **494 ms for thirty checks**, while repositories
  running fifty database checks cost forty.
- **Result.** Health screen **875.6 → 308.4 ms**; `integrityChecks()`
  **1 037.6 → 351.6 ms**; `ParityIntegrity` **494 → 52 ms**. The index reports
  212 files read, 3 directory walks, 0 read more than once.
- **An optimisation that changes an answer is a defect**, so the answers were
  fingerprinted. All 597 checks — key, severity, count and sample — hashed
  before and after: `5b12fbe40ea7701bb48fb42fc6d5e048` both times, and the files
  diff identically line for line.
- **And the scanners were proven to still bite.** A raw SQL write against
  `stock_available` and a `StockAvailable::setQuantity()` call were written into
  the live module tree; both boundary scans caught both, and the tree verified
  clean once they were removed.
- **Keyed by path, not by basename.** The old map lost one of any two files
  sharing a name; the new list judges both.
- **Two read-only checks guard it.** `module_source_walked_outside_index` reads
  the shipped source and reports any file other than the index that walks the
  tree — proven to fire when a rogue scanner is added and to return to zero when
  it is removed. `module_source_read_more_than_once` asks the index for its own
  count, which is zero whenever it is used as intended.
- **The walker check found its own search term** the first time it ran, in a
  string literal two lines below itself — the fourth occurrence of that shape in
  this codebase. Fixed the same way as ADR-198: judge the tokens, not the prose.
- **Six diagnostics still tokenise directly**, and were deliberately left alone.
  They read a handful of named files each, not the tree, and the measurements
  show them at 9–30 ms — mostly database work. Converting them would be
  refactoring without a measured justification.
- **Operator visibility was offered and declined.** A timing line on the health
  screen was proposed and rejected by the phase owner; the two checks appear on
  the existing integrity table instead, which is where an operator already looks.
  No display was added.
- **No schema change, no version change, no write.** P17 moved reading, not
  judging.

### ADR-200 — On more than one shop, TWIZA publishes nothing

- **Date.** 2026-08-02 (P18). **Status.** **accepted**. Supersedes no earlier
  decision: no ADR ever claimed multi-shop was supported, and none is rewritten.
- **Decision.** `plan()`, `apply()` and `recover()` refuse on any installation
  with more than one shop. Measuring is not refused, but reports that its
  figures are not trustworthy there.
- **What is actually wrong.** `stock_available` is keyed by (product,
  combination, **shop**). TWIZA's ledger is not: a batch sits at a storage
  location belonging to a sales point, and a sales point is not a shop.
  `AvailabilityService` and `AvailabilityRepository` do not contain the string
  `id_shop` at all. The comparison therefore joins a shop-less number to a
  shop-keyed table.
- **Reproduced before anything was written**, against the real repository with
  an injected connection — no live data touched:
  - `shopQuantities()` keyed its map on (product, combination) only. Given shop
    1 holding **199** and shop 2 holding **7** for the same product, it returned
    **one** entry — quantity 7, shop 2. Shop 1 became invisible to the
    comparison entirely.
  - the per-line operation key is derived from `id_shop`, so a plan could only
    ever address whichever shop survived that collision.
  - a tracked product with no row at all fell back to `id_shop => 1`,
    hard-coded.
- **The consequence** on a two-shop store: TWIZA's sellable figure published
  into an arbitrary shop, the other shop silently untouched and unreported.
- **Why it refuses rather than fixes.** Making the ledger shop-aware is not a
  bug fix — it is a modelling decision about whether a sales point maps to a
  shop, to several, or to none, and it would change what a batch means. That is
  a phase with its own contract, not something to invent inside a safety patch.
  Until somebody takes that decision, the honest behaviour is the one this
  module uses everywhere else: refuse what it cannot do correctly, and say why
  (ADR-186, ADR-190).
- **The shop count, not the feature flag.** Two shop rows resolve
  `stock_available` per shop whether or not `PS_MULTISHOP_FEATURE_ACTIVE` is on,
  so the rows are what the decision reads. It is a pure function of two numbers
  — no clock, no configuration, no database — and testable without a shop.
- **Read from the shop table, not `Shop::getShops()`**, which filters by the
  active context and would answer 1 on a multi-shop store viewed from inside one
  shop — exactly the reading that would keep the defect invisible.
- **Checked at apply time as well as at plan time.** A shop can be added between
  the two, and the approval an operator gave was for an installation that no
  longer exists.
- **Measuring survives.** Knowing the two systems disagree is useful even where
  the module may not act, so `compare()` still runs and now reports `shops` and
  `measurement_trustworthy` — the figures are simply marked as not a
  shop-by-shop answer.
- **A defect introduced and caught during the phase.** The first version asked
  `$this->repository->shopCount()`, and `$this->repository` is the PUBLICATION
  repository, which has no such method — a fatal on every plan, apply and
  recover. The static suite could not see it; the live installation showed it on
  the first call. It asks the parity service now, which owns the repository that
  reads that table.
- **Nothing else changed.** No schema, no version, no migration, no new write
  path, and the ledger still has no shop dimension — P18 added none.

### ADR-201 — `authoritative_twiza` is refused, on evidence

- **Date.** 2026-08-02 (P19). **Status.** **accepted**.
- **Relationship to ADR-190.** ADR-190 reserved the authoritative modes for an
  explicit governance decision and deferred it. P19 is that decision. ADR-190 is
  not rewritten and not superseded — its deferral is **discharged**: the
  decision it asked for has now been taken, and the answer is no.
- **Decision.** `authoritative_twiza` and `authoritative_prestashop` remain
  declared and unbuilt. Nothing was implemented.
- **Ground 1 — there is nothing to be authoritative about.** Every ledger table
  is empty: 0 cooperatives, 0 sales points, 0 storage locations, 0 offers, 0
  batches, 0 movements, 0 tracked products. PrestaShop publishes 77 rows and
  19 581 units. "Authoritative" means this system's number is the truth; there
  is no number.
- **Ground 2 — the attended path has never run.** 0 publications, 0 lines, 0
  recoveries, 0 parity snapshots, 0 parity runs, mode `observe`. Removing the
  human from a path that has never executed with the human is not a graduation.
- **Ground 3 — it would do nothing today.** All 77 rows classify as
  `not_tracked_by_twiza`, so the policy refuses every one. The mode would write
  zero rows while removing the only safeguard distinguishing it from advisory.
- **Ground 4 — it cannot be triggered without undoing a prior refusal.** No
  listener on `actionUpdateQuantity`, no scheduled task, no cron registration.
  The two candidate triggers are the hook whose third-party listeners cause the
  failure P16 recovers from — refused in writing by `upgrade-1.6.0.php` — and a
  scheduler, which is what every migration since 1.5.0 was written to prevent.
- **What it would have cost.** Six ADRs affected, four of them safety
  invariants: ADR-192 (read, then authorise, then write) voided; ADR-193's
  revert without the human who would notice; ADR-194's claim guarding a run
  nobody started; ADR-200's shop question unanswerable by an operator who is
  not there.
- **The transition has no schema gate.** The mode is a Configuration value, so
  it is one `updateValue` away. That is why the refusal is enforced by a check
  rather than left to the absence of code.
- **Enforced, not merely stated.** `coexistence_unattended_mode_implemented`
  counts modes that are implemented AND would write with no person deciding.
  Advisory is excluded deliberately — it writes only what an operator approved,
  and a check that fired on the supported configuration is how a health screen
  stops being read (ADR-195). Zero while this decision stands.
- **Reconsideration is possible and conditional.** Six preconditions are listed
  in `P19_AUTHORITATIVE_ASSESSMENT.md`. They are what would make the question
  answerable, not a promise of a different answer.

### ADR-202 — TWIZA V1 is a centrally managed marketplace

- **Date.** 2026-08-02 (P19.5). **Status.** **accepted**.
- **Decision.** TWIZA V1 is a **managed marketplace**. Cooperatives are business
  entities operated by authorized TWIZA employees. They receive no self-service
  account and no Back Office access in V1.
- **This names what was already built; it does not change it.** The model was
  settled implicitly in P2 and every phase since has depended on it. Naming it
  matters because an unnamed model can be extended in a direction it cannot
  support.
- **The evidence it rests on**, measured against the implementation:
  `ActorType` admits `employee`, `system`, `migration`, `fixture` and **no
  cooperative**; 24 of 56 owned tables carry a human identity and every human
  column is `*_by_employee`; `ts_settlement_statement` has
  `reviewed_by_employee` and `approved_by_employee` and **no cooperative
  acceptance column**; **zero** queries scope by the user's cooperative;
  `verification_status` is set from an employee's form.
- **What is forbidden in V1.** No cooperative may verify itself, approve its own
  settlement, or publish stock outside the governance path accepted in EXEC-P15
  … EXEC-P19.
- **Deferred, not refused.** A cooperative portal is not rejected. It is
  deferred until operational evidence justifies the identity, authorization,
  tenant-isolation and bilateral-settlement changes it requires.
- **It cannot arrive incidentally.** Introducing cooperative identity requires
  its own governance phase. It would need ADR-190, ADR-192, ADR-193, ADR-201 and
  ADR-155 superseded, `ActorType` widened across 24 tables, and the settlement
  lifecycle changed from unilateral approval to bilateral agreement.
- **What stays true either way.** The ledger and its accounting invariants are
  independent of who acts. ADR-020, ADR-027, ADR-029 and ADR-200 remain correct
  and gain weight.
- **The V1 limit is staffing, not architecture.** Each cooperative adds manual
  operator work. Saturation of operators — not a failure of the system — is the
  signal that would justify revisiting this decision.
- **No historical ADR is modified by this one.**

---

### ADR-203 — Controlled cooperative self-service extends ADR-202; it does not replace it

- **Date.** 2026-08-08 (SSP-0). **Status.** **accepted**.
- **Relationship to ADR-202.** **Extends it. ADR-202 is not superseded, not
  rewritten and not weakened.** ADR-202 named the product model and deferred
  self-service *explicitly rather than forbidding it*. SSP-0 is the governance
  phase ADR-202 said would be required.
- **Decision.** TWIZA remains the marketplace authority. It owns the canonical
  customer-facing catalogue, the retail price, the tax configuration and the
  publication path. Approved cooperatives gain a **bounded** self-service
  surface limited to two things: **proposing candidate products**, and
  **managing their own supply offers**.
- **What ADR-202 said that stays true.** Every approval remains an employee
  decision. No cooperative verifies itself, approves its own settlement, or
  publishes stock. The Back Office remains TWIZA's administrative surface, and
  no cooperative receives an `Employee` account.
- **Why this is an extension and not a reversal.** ADR-202 rests on four
  measured facts. Three are untouched by this decision: every approval column
  is still `*_by_employee`, the settlement statement still has no counterparty
  acceptance column, and the publication path is still plan/approve/apply by a
  named person. Only the fourth changes — *zero queries scope by the user's
  cooperative* — and changing it is precisely what a tenant boundary is
  (ADR-204).
- **The V1 limit ADR-202 identified was staffing.** That remains the reason
  this is worth doing: each cooperative added manual operator work, and the
  surface defined here removes the data-entry half of that work without moving
  a single approval.
- **What remains refused.** `authoritative_twiza` (ADR-201). Multi-shop
  (ADR-200). Bilateral settlement (ADR-155). Cooperative-set retail prices
  (ADR-207). Automatic catalogue creation (ADR-207).

---

### ADR-204 — Self-service is a bounded context that does not write ledger or accounting internals

- **Date.** 2026-08-08 (SSP-0). **Status.** **accepted**.
- **Decision.** The cooperative-facing world **reads** from the existing model
  and **requests** into it. It never writes a row in a ledger, receiving,
  reservation, fulfilment, settlement, return or publication table, and it
  never writes `stock_available`.
- **Therefore `ActorType` is not widened.** No new value is added, in SSP-1 or
  in any phase that follows within this workstream. An act performed by a
  cooperative produces a *request*; the act that touches the ledger is still
  performed by an employee or by the system, and is still recorded as such.
- **This corrects a cost estimate, not a decision.** ADR-202 stated that
  cooperative identity "would need `ActorType` widened across 24 tables". The
  SSP-0 audit measured it: **`ActorType` is used in exactly three tables** —
  `ts_stock_movement`, `ts_stock_reservation`, `ts_order_fulfillment` — and all
  three are ledger tables whose actor semantics must not change. The remaining
  human-identity columns are **29 `*_by_employee` approval columns across 20
  tables**, and those describe who *approved*, which under this decision is
  still an employee. **The migration ADR-202 priced is not required.**
  ADR-202's *conclusion* was right; its *estimate* was high, and that is worth
  recording because a cost nobody rechecks becomes a reason nobody revisits.
- **Why a bounded context rather than new actor values.** Widening `ActorType`
  would make every existing accounting guarantee ambiguous: "a named employee
  approved this" would still parse but would no longer mean what EXEC-P15 …
  EXEC-P19 proved it meant. Keeping the cooperative outside those tables keeps
  every one of those guarantees literally true.
- **The invariant that makes this checkable.** No SQL written for the
  self-service surface may `INSERT`, `UPDATE` or `DELETE` in a ledger or
  accounting table. This is a static property and is intended to be tested as
  one.

---

### ADR-205 — Three approvals, and none of them implies another

- **Date.** 2026-08-08 (SSP-0). **Status.** **accepted**. **Freezes the model.**
- **Decision.** Three independent governance decisions, each with its own
  record, reviewer, timestamp and reason. They are never collapsed, however
  convenient a single screen would be.

| | Question | Owner |
| --- | --- | --- |
| **A. Cooperative approval** | May this organisation participate in TWIZA? | `ts_cooperative.status` + `verification_status` |
| **B. Product proposal approval** | Does TWIZA want this candidate product in its canonical catalogue? | `ts_product_proposal.status` (future) |
| **C. Offer approval** | May this cooperative supply this canonical product on these terms? | `ts_cooperative_product_offer.status` + `eligibility_status` |

- **Non-implication, stated explicitly.** A implies neither B nor C. B implies
  neither A nor C. **An approved product proposal never produces an approved
  offer** — it may produce a `draft` one (ADR-207), which then passes the
  ordinary review.
- **This is not a preference; the code already depends on it.**
  `AvailabilityRepository::supplyOffers()` gates supply on **six conjunct
  conditions** — `offer.active`, `offer.status = approved`,
  `offer.eligibility_status = eligible`, `cooperative.active`,
  `cooperative.status = approved`, `cooperative.verification_status =
  verified`. Collapsing A into C would make three of the six redundant and
  would silently retire the three diagnostics written to catch exactly that
  confusion: `offer_active_cooperative_unapproved`,
  `offer_active_cooperative_unverified`, `offer_active_not_approved`.
- **One offer per cooperative per product per combination.** The existing
  unique index `uq_ts_offer_coop_product_attr` stands. Representing several
  supply modes by several concurrent offers is **not** introduced; if
  operations ever need it, that is a separate governance decision.

---

### ADR-206 — Cooperative business-entity data is a distinct class from buyer personal data

- **Date.** 2026-08-08 (SSP-0). **Status.** **accepted**. **Extends ADR-109;
  does not modify it.**
- **What ADR-109 protects.** Buyer personal data. TWIZA's context tables store
  no customer name, phone, email, postal address or IP, because PrestaShop
  already holds all of it and PrestaShop is where an erasure request is
  honoured. **That rule is unchanged and unweakened.**
- **Decision.** Cooperative legal and business identity is a **different data
  class**, and storing it does not breach ADR-109. It includes: legal name,
  ICE, registration number, tax identifier, legal address, cooperative
  documents, and representative contact details where legitimately required.
- **Distinct does not mean public.** Every item is governed by: least
  privilege; tenant isolation; TWIZA-reviewer access only where required;
  secure storage outside the web root for documents; auditability of every
  read that matters; **no exposure to another cooperative**; and no public
  exposure unless deliberately intended.
- **Why the distinction has to be written rather than assumed.** A rule that
  says "store no personal data" and a system that must store a
  representative's phone number will be reconciled by somebody — and if the
  reconciliation is not on record, it will be improvised differently each time.
- **A cooperative representative is a natural person.** Their contact details
  are collected because a business relationship requires a reachable
  counterparty, retained only while the relationship is live, and never shown
  to another cooperative.

---

### ADR-207 — An approved proposal does not create a product; an employee does

- **Date.** 2026-08-08 (SSP-0). **Status.** **accepted**.
- **Decision.** When TWIZA approves a cooperative's product proposal, the
  module **does not `INSERT` into `ps_product`**. A TWIZA employee creates or
  selects the canonical catalogue product by hand, links `resulting_id_product`
  on the proposal, and only then is the proposal `materialized`.
- **Then, and only then**, the accepted proposal terms may seed a
  `CooperativeProductOffer` with status **`draft`**. It is not approved. It
  passes the ordinary independent review (ADR-205 C).
- **Retail price.** TWIZA alone sets the customer-facing price, manually, when
  the canonical product is created or reviewed. The cooperative's figure is a
  **requested purchase price** and never becomes a selling price. **No
  seller-specific public prices** are introduced.
- **Why manual, when automation is obviously possible.** Three measured
  reasons. **(1)** The module has never written to `ps_product` — zero
  `INSERT`, `UPDATE` or `DELETE` against it in 236 files; `ProductCatalogue`
  is read-only with twelve public methods and no writer. Crossing that boundary
  is a decision, not an implementation detail. **(2)** The store is live: 69
  products, 596 orders, 1072 customers. **(3)** **All 16 active products sit on
  a US-DC 6% tax rules group.** A product created by code would inherit
  whatever default is in place and would produce arithmetically wrong
  settlements the moment it sold. A person creating a product sees the tax
  field; a script does not.
- **Traceability is mandatory.** proposal → `resulting_id_product` → draft
  offer must be reconstructable in both directions, permanently. Proposals are
  never deleted, including rejected ones — a rejection is evidence of a
  decision.
- **Not permanent.** Automated materialization is deferred, not refused. It
  becomes reconsiderable when the catalogue tax configuration is corrected and
  a materialization has been performed by hand enough times for the rules to be
  known rather than guessed.

---

### ADR-208 — A product's inactivity is derived, not a state written onto the offer

- **Date.** 2026-08-08 (SSP-0). **Status.** **accepted**. **Constrains SSP-3;
  changes nothing today.**
- **The gap, measured.** `AvailabilityRepository::supplyOffers()` **does not
  join `ps_product` at all**, and `AvailabilityEligibilityPolicy` requires
  `product_found` — existence — but never `product.active`. A product TWIZA
  has deactivated therefore still yields supply options and still classifies
  its stock as eligible. No diagnostic reports it.
- **Decision.** `product.active` becomes part of operational eligibility, and
  it is **derived at read time** — not cascaded into `OfferStatus`, and not
  written into `eligibility_status`.
- **Why derived rather than mutated.** A deactivation is frequently temporary
  and is performed in PrestaShop, outside this module's transaction. Mutating
  `OfferStatus` on an event the module does not own would (a) destroy the
  cooperative's real commercial state, which nothing then restores when the
  product is switched back on, (b) require a listener on a core action the
  module deliberately does not hook, and (c) silently rewrite P4 semantics —
  which SSP-0 is forbidden to do. Deriving it costs one join and one condition,
  and is reversible by definition.
- **`CooperativeStateCascade` is not a precedent for the other choice.** It
  mutates offers when a *cooperative* changes state, because that state is
  owned by this module and the change is an act of governance. Product
  activity is owned by PrestaShop and is an act of merchandising. Different
  owner, different mechanism.
- **Required before SSP-3 ships.** The eligibility read is corrected and a
  diagnostic reports active offers whose product is inactive. Neither is
  implemented in SSP-0.

---

### ADR-209 — No financial visibility while the catalogue's tax configuration is known unreliable

- **Date.** 2026-08-08 (SSP-0). **Status.** **accepted**. **A gate, not a fix.**
- **Evidence.** **16 of 16 active products use the `US-DC Rate (6%)` tax rules
  group** on a Moroccan store. Recorded since P12 and unresolved.
- **Decision.** Financial visibility for cooperatives — earnings, statements,
  entitlements, any participation in the settlement workflow — **must not be
  enabled** while that remains true. This blocks **SSP-7** at minimum.
- **What it does not block.** Identity, tenant authorization, audit, catalogue
  browsing, draft offers, offer submission and review, product proposals, and
  non-financial onboarding. Those compute no money and are unaffected.
- **Why a gate rather than a correction.** Tax configuration is business data
  on a live store with 596 orders. Correcting it changes what customers are
  charged. It is the owner's decision, and this module does not correct
  business data automatically (ADR-127).
- **How the gate clears.** The active catalogue carries a correct Moroccan tax
  rules group, and `offer_product_tax_quality_warning` returns zero for every
  offer that would appear in a cooperative-visible statement.

---

### ADR-210 — One active membership per customer; more than one is refused, not resolved

- **Date.** 2026-08-08 (SSP-1). **Status.** **accepted, and it defers a decision
  rather than taking one.**
- **The question SSP-0 did not answer.** D2 fixed the *shape* of cooperative
  identity — `Customer` ↔ `ts_cooperative_user` ↔ `ts_cooperative` — and said
  nothing about its *cardinality*. May one person act for two cooperatives?
- **Decision.** The storage permits the pair to exist more than once per
  customer; the **resolver refuses to resolve** a customer holding more than one
  active membership, returning `ambiguous_membership`. It does not pick the
  first, the newest, or the higher role.
- **Why refuse rather than choose.** Choosing here would answer a product
  question with an implementation detail, and the answer would be invisible —
  nobody reads a resolver to discover a governance decision. Refusing makes the
  open question visible at the exact moment it starts to matter.
- **Precedent, and the closest one in the module.** `ShopScopePolicy` meets an
  installation with two shops and refuses to publish rather than guessing which
  shop a quantity belongs to (ADR-200). Same shape, same answer.
- **What the schema deliberately does NOT do.** `uq_ts_cooperative_user_pair`
  is on (customer, cooperative) and not on customer alone. A unique index on
  the customer would *decide* the question in DDL, and reversing a DDL decision
  costs a migration. The index that would settle it is the one not written.
- **It is visible, not silent.** `access_customer_multiple_active_memberships`
  reports every affected customer as an **error**, because those people are
  locked out right now — not merely inconsistent.
- **What would resolve it.** Either "a person acts for exactly one cooperative"
  — in which case add the unique index on `id_customer` and delete the
  ambiguous branch — or "a person may act for several" — in which case SSP-2
  needs a cooperative *selector*, and that selector needs its own rule, because
  a selection arriving from the browser must be validated against membership
  and can never establish a context by itself.
- **Until then, the operable model is one active membership per customer**, and
  the back office cannot create a second by accident: a grant to a second
  cooperative succeeds at the storage layer and immediately shows up as an
  error in diagnostics.
- **No historical ADR is modified by this one.**

---

### ADR-211 — One active cooperative membership per customer, enforced by the database

- **Date.** 2026-08-08 (SSP-2). **Status.** **accepted.** **This is the
  product-owner decision ADR-210 refused to take.**
- **Relationship to ADR-210.** ADR-210 made the resolver refuse an ambiguous
  customer rather than guess, and named the two ways the question could be
  settled. The product owner has now settled it. ADR-210 is not rewritten: its
  refusal remains correct and remains in the code, as the answer to a state the
  database now prevents but a restored dump could still produce.
- **Decision.**
  - a **customer** holds at most **one** active cooperative membership;
  - a **cooperative** may have **any number** of customer users;
  - revoked memberships are retained without limit, and never create an
    ambiguous live context;
  - **no cooperative switcher** exists in V1.
- **Enforced by the engine, not by remembering.** A partial unique index would
  say this in one line and MySQL has none. `ts_cooperative_user` gains a
  generated column that holds the customer id **while the row is live** and
  NULL once it is not, with a UNIQUE index over it — and a UNIQUE index ignores
  NULLs. So a second live membership is refused by MariaDB, while any number of
  revoked ones coexist.
- **Verified on this installation before it was written.** Second active insert
  refused with 1062; two revoked rows for the same customer accepted;
  reactivating a second row while one is live also refused; a different
  customer unaffected. Reproduced again in the live SSP-2 verification, where
  the refusal held even when the service layer was bypassed entirely.
- **Three layers, and they fail in a useful order.** The back office looks up
  the customer and shows who they are already attached to; the service refuses
  with that cooperative's name; the index refuses whatever reaches it. The
  first two exist so an operator reads a sentence instead of a duplicate-key
  error. Only the third is the guarantee.
- **The migration enforces; it does not repair.** If a shop already has a
  customer with two live memberships, `upgrade-1.8.0` **refuses and names
  them**. Choosing which of somebody's two accesses to withdraw is an
  operator's decision with a person on the other end of it, and a migration is
  the worst possible place to take it.
- **Concurrency.** Two simultaneous grants for the same customer cannot both
  succeed: the unique index serialises them and the loser receives 1062, which
  the service reports as a refusal. No application-level lock is needed, and
  none is taken.
- **What would reopen it.** A cooperative federation, or a person legitimately
  representing two cooperatives. Both would need a selector, and a selector
  needs its own rule — a selection arriving from a browser must be validated
  against membership and can never establish a context by itself.
- **No historical ADR is modified by this one.**

---

### ADR-212 — Supply eligibility is one function, and every operational consumer calls it

- **Date.** 2026-08-11 (SSP-3A). **Status.** **accepted.**
  **ADR-208 is NOT rewritten** — this records what closing it actually required.
- **What ADR-208 decided, and still decides.** `product.active` is part of
  operational eligibility and is **derived at read time**, never cascaded into
  `OfferStatus` and never written into `eligibility_status`. SSP-3A implements
  that decision unchanged. Nothing in ADR-208 is superseded, softened or
  reinterpreted.
- **What ADR-208 assumed, and what implementation found.** It described the gap
  through one consumer — `AvailabilityRepository::supplyOffers()`, which does
  not join `ps_product` at all — and specified "the eligibility read is
  corrected". Measurement before writing any code found **five** places that
  answer the eligibility question, not one. Four ignored `product.active`
  entirely; the fifth, the SSP-2 read model, had the right answer in a private
  expression it shared with nobody.
- **The fifth was nearly missed.**
  `ReplenishmentOfferSelectionService::validateSelection()` re-checks
  eligibility at **approval** time, not selection time. Fixing only the readers
  that *list* offers would have left a request approvable against an offer that
  selection had already begun refusing.
- **Decision.** The rule becomes a single pure domain policy,
  `OfferSupplyEligibility`, and **every** operational consumer calls it. No
  consumer may restate the conditions, in SQL or in PHP.
- **The contract is the anti-drift mechanism, not the class.** A shared class
  that different callers feed different columns drifts exactly like duplicated
  SQL did — the P7A lesson (ADR-098). So `requiredFields()` names the eight
  facts, a row missing any of them is **refused** rather than defaulted, and the
  refusal has its own reason (`eligibility_row_incomplete`). Fail closed and say
  which fact was missing.
- **The join is LEFT, deliberately.** A deleted catalogue product must arrive as
  NULL and be refused as `product_missing`, not vanish from the result set with
  no explanation. An INNER JOIN would turn "this offer's product is gone" into
  "this offer does not exist", which is a different and worse sentence.
- **Filter or annotate, decided per consumer, not globally.** Availability and
  replenishment selection must not *return* an ineligible offer, so they filter.
  The back office and the cooperative space must still *show* it, with a named
  reason — visibility is not eligibility. An operator who cannot see a blocked
  offer cannot unblock it, and a cooperative whose offer silently disappeared
  opens a support ticket.
- **Historical reason codes are mapped, not replaced.** `validateSelection()`
  keeps reporting `offer_not_eligible` and `cooperative_not_eligible` to its
  existing callers; the two new refusals surface under their own names because
  nothing reported them before. No existing test was weakened to accept a
  renamed code.
- **A second implementation is an ERROR, watched at runtime.**
  `offer_eligibility_rule_duplicated` flags any file that tests both an offer's
  eligibility state and a cooperative's verification — that combination is the
  rule. Source is read through `ModuleSourceIndex` (ADR-199) with comments
  stripped (ADR-165). The check's own first draft violated ADR-199 and topic 561
  caught it.
- **Behaviour changed on purpose, on explicit product-owner authorisation.** An
  inactive catalogue product is no longer an operationally eligible supply
  source. Authorised for SSP-3A only; it authorises no offer transition, no
  seller write and no inventory write.
- **Proved without touching the catalogue.** The defect was reproduced against a
  product that was **already** inactive (#1137). Product #1253 was never
  deactivated to demonstrate a rule, and is still active and still 66.
- **No schema, no version, no migration.** Nothing persistent changed, so
  nothing was bumped and no empty upgrade file was manufactured.

---

### ADR-213 — A cooperative proposes a revision; the approved offer keeps supplying

- **Date.** 2026-08-12 (SSP-3B). **Status.** **accepted.**
  **Extends ADR-208 and ADR-212; supersedes neither.**
- **Decision.** Model B. A cooperative's proposed commercial terms are written
  to `ts_cooperative_product_offer_revision`, a separate row. The offer itself
  is not written while a revision is pending, so its approved terms keep
  supplying and TWIZA promotes the proposal in SSP-4 or does not.
- **The alternative is not expressible, and that is the evidence.**
  Mutate-and-re-review needs `approved → pending_review`, which
  `OfferStatus::transitions()` has never contained and SSP-0 §2 deliberately
  excluded. Adding it is not a small edit: leaving `approved` makes
  `OfferStatus::canBeActive()` false, `active` must go to 0, and
  `OfferSupplyEligibility` then returns `offer_inactive` — so **all five
  SSP-3A consumers would drop the offer the instant a cooperative asked for a
  different price**. The model that looked like the cautious one inverts the
  invariant it was meant to protect.
- **Nothing in SSP-3A changes.** A revision supplies none of the eight facts in
  `requiredFields()`, no consumer joins its table, and the canonical policy has
  never heard of it. The contract ADR-212 closed stays closed.
- **Historical money was already safe, and needed nothing.**
  `purchase_price` freezes into `purchase_price_snapshot` at receiving commit;
  `StockRepository::updateBatch()` writes a whitelist that contains no
  `*_snapshot` column; settlement prices from the batch snapshot under an
  ERROR-level check; reservations and fulfilment carry no price at all.
  Approving a revision cannot reach a figure that has already been agreed.
- **Model C — immutable offer versions — is not built.** It buys nothing the
  batch snapshot does not already provide, and would force every SSP-3A
  consumer to resolve "the current approved version". It remains the documented
  escape hatch if terms ever need effective dating, which no requirement states.
- **Full proposed term set, not field deltas.** Every other proposed-or-frozen
  fact in this module is stored whole — batch snapshots, settlement lines,
  publication lines, `quoted_purchase_price`. A delta table needs a decoder per
  field and makes staleness harder to detect, not easier.
- **One pending revision per offer, enforced by MariaDB**, using the pattern
  ADR-211 proved on this installation: a generated STORED column holding the
  offer id while the revision is pending and NULL once it is not, with a UNIQUE
  index over it. Verified live: the service refuses with a named reason, and a
  hand-written INSERT that bypasses the service entirely is refused with 1062.
- **Identity is not revisable.** Product, combination, cooperative and code are
  absent from the proposable set — changing one would contradict
  `uq_ts_offer_coop_product_attr` and silently reinterpret every batch and
  settlement line that snapshotted the old identity. A different product is a
  different offer, which the unique key already models.
- **Schema 19, module 1.9.0, additive, no backfill.** An offer with no
  revisions means none was ever proposed, which is true of every offer on every
  shop today. Fabricating one per offer would be inventing history a review
  screen would then present as evidence.

---

### ADR-214 — Authorization gains an action, and can only refuse further

- **Date.** 2026-08-12 (SSP-3B). **Status.** **accepted.**
  **Extends ADR-204 and ADR-210. SSP-1 semantics are unchanged.**
- **The gap, measured.** `CooperativeRole::mayReach()` answers *role ×
  resource*. It cannot express "an operator may edit a draft but may not submit
  it", because reaching a resource is not doing a particular thing to it. The
  SSP-3B governance review found this and called it the phase's largest
  structural finding; the product owner's D2/D3 then required exactly that
  distinction.
- **Decision.** `CooperativeAction` adds a small closed vocabulary — view,
  create, edit, submit, withdraw — and `CooperativeAccessPolicy::mayPerform()`
  answers *role × resource × action*.
- **Strictly narrower than `mayWrite()`, never wider.** `mayPerform()` runs the
  whole of the existing gate first and only then asks the extra question, so no
  path exists where an action grants something the resource gate would have
  refused. A test asserts the implication in both directions.
- **Domain words, not HTTP verbs.** `POST` is not a permission, and an audit row
  reading `outcome=denied reason=action_not_permitted_for_role` is only useful
  beside an action called `submit`.
- **Absent means refused.** A resource with no entry in the matrix grants
  nothing to anybody, so adding a resource type never accidentally grants an
  action on it. Unknown role, unknown resource and unknown action all deny.
- **Not a redesign.** `mayRead()`, `mayWrite()` and `mayList()` keep their exact
  SSP-1 answers, and SSP-2's surface is untouched.
- **Why not controller conditionals.** D3 forbade them by name, and the reason
  is older than this phase: a rule spread across entry points is a rule the next
  entry point forgets. The controller compares no role; a test asserts it.

---

### ADR-215 — The customer-facing path narrows three times and never reaches the offer writer

- **Date.** 2026-08-12 (SSP-3B). **Status.** **accepted.**
  **Extends the SSP-1 tenant invariant; supersedes nothing.**
- **The hazard.** `OfferRepository::save()` writes the whole offer row —
  `status`, `eligibility_status` and `active` included — from its `$data`
  argument. It is the employee-facing writer and it is correct for the back
  office. A customer-facing path holding a reference to it is one careless call
  away from letting a form approve its own offer.
- **Decision.** No customer-facing class may reach it, directly or through a
  collaborator. `OfferRevisionRepository` reads the base offer with its own
  named-column SELECT rather than borrowing the employee repository.
- **Three independent narrowings, not one.** The controller reads eight named
  fields from the request; the validator extracts the same eight and reports
  anything forbidden that was sent; the repository builds its INSERT from a
  closed list. A field added to the markup still reaches no column.
- **The tenant is never one of them.** An identifier may name a row; it can
  never establish the cooperative that judges it. Ownership is re-checked in the
  service against the session-derived context, and a foreign row is reported as
  *not found* rather than *not permitted* — a refusal must not confirm that
  somebody else's row exists.
- **Proven by behaviour, not by shape.** Source scans left four defects
  invisible until a double could seed a read and record a write: deleting the
  ownership re-check, scoping on a request value, writing a column outside the
  whitelist, and collapsing an empty capacity to zero. Topic 620 measures the
  statement that reaches SQL and the row that would reach MySQL.

---

### ADR-216 — A stale revision is refused, never merged

- **Date.** 2026-08-12 (SSP-3B). **Status.** **accepted.**
  **Same reasoning as ADR-210, applied to terms instead of tenancy.**
- **The problem a full snapshot creates.** Approved terms are price 60 and
  capacity 100; a cooperative proposes 80 and leaves capacity alone; TWIZA then
  lowers capacity to 50; somebody approves the proposal. A naive promotion
  restores capacity 100 — a value nobody currently intends.
- **Decision.** The revision stores `base_fingerprint`, a hash of the base
  offer's revisable terms taken at creation. SSP-4 recomputes it under lock and
  **refuses on mismatch**. There is no merge screen and no field-level
  reconciliation.
- **Why refuse.** Merging chooses on the cooperative's behalf. ADR-210 declined
  to pick a cooperative for an ambiguous customer for the same reason: guessing
  on somebody's behalf is worse than stopping and saying so.
- **Why a fingerprint and not `updated_at`.** `CooperativeStateCascade` writes
  `updated_at` when it clears `active` after a cooperative is suspended — a
  governance act that changes no term under review. Keying staleness on it would
  refuse revisions for the wrong reason and teach reviewers to ignore the
  refusal.
- **What it covers, exactly.** The eight revisable terms and nothing else.
  Identity cannot go stale because it cannot be revised; `status`,
  `eligibility_status` and `active` are excluded deliberately, so a suspension
  does not invalidate every pending proposal.
- **NULL is not zero, and the hash says so.** An unstated capacity and a
  capacity of zero produce different fingerprints. Pilot 1 paid for that class
  of defect once already, in `production_capacity_quantity`.

---

### ADR-217 — SSP-3B ends with proposals nobody can approve, and that is the boundary

- **Date.** 2026-08-12 (SSP-3B). **Status.** **accepted.**
- **Decision.** SSP-3B ships the cooperative's side only: create, edit, submit,
  withdraw. TWIZA's review — approve, reject, conflict, promotion onto the offer
  and the operational price-history transition — is SSP-4 and is **not**
  implemented.
- **A submitted revision waiting for a reviewer who does not exist yet is the
  correct resting state for this phase**, not an unfinished implementation. The
  accepted roadmap has placed TWIZA offer review in SSP-4 since SSP-0, and the
  product owner reaffirmed the separation.
- **The three review states are declared and reached by nothing.** Terminality
  is a persistence fact: the unique index that allows one pending revision per
  offer has to know which states are pending, and a state the domain has never
  heard of cannot be classified. Declaring is not implementing — no command,
  controller or repository path produces `approved`, `rejected` or `conflict`,
  and the repository's `transition()` writes a closed column list that excludes
  `decided_by_employee`, `decided_at` and `decision_reason`.
- **Price-history attribution needs no schema change, and gets none.** A
  cooperative never writes a price; it writes a revision. `ts_offer_price_history`
  records the price becoming operational, which happens because an employee
  approved it — so the existing employee attribution is truthful.
  `ActorType` is not widened (ADR-204 holds), and the provenance column the
  governance review offered is **deferred**: it would couple this phase to an
  SSP-4 writer that does not exist, and speculative coupling is what the review
  said to avoid.

---

### ADR-218 — A promotion is one transaction, and the fingerprint is read from the locked row

- **Date.** 2026-08-13 (SSP-4). **Status.** **accepted.**
  **Extends ADR-213 and ADR-216; supersedes neither.**
- **The invariant.** It must be impossible to hold a revision marked
  `approved` whose terms never reached the offer, and equally impossible to
  hold an offer carrying promoted terms whose revision is still `submitted`.
  One transaction, or neither.
- **The order, and it is the same order everywhere.**
  BEGIN → lock the **revision** → lock the **offer** → re-read both under the
  locks → recompute the fingerprint from the locked offer → compare → validate
  → write eight columns → journal the price only if it moved → close the
  revision guarded by its expected status → COMMIT.
  Revision before offer: the revision is what the reviewer named, the offer is
  what it points at. Two reviewers taking them in opposite orders would
  deadlock at best (ADR-059). `executeS()`, never `getRow()`, because
  PrestaShop appends `LIMIT 1` after `FOR UPDATE` (ADR-118).
- **Why the fingerprint is recomputed INSIDE the lock.** A comparison made
  before it proves the offer was unchanged at a moment that has already passed;
  a back-office edit can land between that read and the write. The only reading
  that can justify a promotion is one taken from the row the promotion is about
  to overwrite, while it is held. A diagnostic asserts the ordering **within
  the method**, after a first version compared file positions across methods
  and reported correct code as broken.
- **Replay writes nothing and rewrites nothing.** The close is guarded by
  `revision_status = 'submitted'` in its own WHERE clause, so a reviewer who
  loses a race writes zero rows and is told `already_decided` — with the
  **first** decision's employee and timestamp returned unchanged. Approve after
  reject, reject after approve, review after conflict and any decision on a
  withdrawn revision are all refused the same way.
- **A decision names an employee or it does not happen.** `approve()` and
  `reject()` refuse before opening a transaction when no employee is supplied.
- **Rejection takes no fingerprint.** It changes nothing, so a moved base
  cannot make it unsafe — and refusing a stale revision as a conflict instead
  would take the decision away from a reviewer who has already read it and said
  no. A rejection reason is required and may not be blank: it is what the
  cooperative reads, and "no" without a sentence is a support ticket.

---

### ADR-219 — Price-history provenance: the employee is still the actor

- **Date.** 2026-08-13 (SSP-4). **Status.** **accepted.**
  **Resolves the D10 deferral recorded in ADR-217. ADR-204 holds.**
- **What SSP-3B decided, and why it deferred.** It declined to add the column
  because nothing in that phase wrote a price; adding it would have coupled the
  phase to a writer that did not exist. SSP-4 is that writer.
- **Decision.** `ts_offer_price_history` gains a nullable
  `id_ts_offer_revision`. Schema 20, module 1.10.0, additive.
- **It is provenance, not identity.** The actor is unchanged and remains
  truthful: a cooperative proposes a number, and the price becomes operational
  because a **named employee approved it**. `changed_by_employee` is that
  employee. `ActorType` is **not** widened.
- **Nullable, and never backfilled.** Every row written before SSP-4, and every
  row the back-office form writes directly, keeps NULL — which is the truth:
  those prices came from no proposal. The migration refuses if the column is
  not nullable, and refuses if the row count moves at all. Inventing a revision
  id for a historical price would be provenance nobody could check.
- **One row, and only when the price moved.** A revision that changes only the
  capacity promotes the capacity and journals nothing. A price journal entry
  for a price that did not change would be a fabricated commercial event.
- **What it buys.** A settlement question — *why did this cooperative's price
  change on that date* — now resolves from the journal to the revision to the
  cooperative's own proposal and its SSP audit trail, without anybody
  reconstructing it from timestamps.

---

### ADR-220 — Approving terms is not granting eligibility

- **Date.** 2026-08-13 (SSP-4). **Status.** **accepted.**
  **ADR-208 and ADR-212 are untouched and remain canonical.**
- **Decision.** A promotion writes exactly the eight revisable commercial
  terms. It never writes `status`, `eligibility_status` or `active`, never
  reactivates a cooperative, a product or an offer, and never touches identity.
- **Why this needed saying.** "TWIZA approved this offer's new terms" and "this
  offer can supply" are two different sentences, and the tempting shortcut is
  to let the first imply the second. It does not: an offer whose catalogue
  product is inactive stays operationally ineligible after an approval, for
  exactly the reason it was before — `OfferSupplyEligibility` decides, from the
  same eight facts, and it has never heard of a revision.
- **The narrow writer is the mechanism.** `OfferPromotionRepository` builds its
  UPDATE from a literal eight-column list and lives in its own class,
  employee-side, so a customer-facing path holding a reference to it is a
  visible fact rather than a possibility. `OfferRepository::save()` — which
  writes the whole row including governance state — is unreachable from the
  review path, asserted by a test and by a diagnostic (ADR-215).
- **The promotable set and the fingerprinted set are the same set**, held
  against each other by a test. A column that could be promoted but not
  fingerprinted could be overwritten by a stale proposal without the staleness
  ever being noticed.

---

### ADR-221 — Materialisation is linking, and the boundary is now code

- **Date.** 2026-08-13 (SSP-5). **Status.** **accepted.**
  **Implements D1 and ADR-207 unchanged. Neither is reopened.**
- **Decision.** SSP-5 ships the product-proposal workflow with materialisation
  as **linking**: an employee creates or chooses the canonical product in
  PrestaShop's own catalogue screens and enters its id, and the module records
  it. **No branch of this module inserts into `ps_product`.**
- **The three reasons ADR-207 measured are still true**, and the third is the
  one that matters most: every active product sits on a US-DC 6% tax rules
  group. A product created by code inherits whatever default is in place and
  settles wrongly the first time it sells. A person creating a product sees the
  tax field; a script does not.
- **What is now enforced rather than promised.** A diagnostic
  (`proposal_module_writes_catalogue`, ERROR) scans the whole module for a
  catalogue write, and a test walks every non-test PHP file for the same. Both
  exempt only the two repositories whose job is to name those statements in
  order to look for them — the exemption topic 9 already used for
  `StockIntegrityRepository`, and it covers naming, never performing.
- **`approved` and `materialized` stay two states**, because a human act in
  another system stands between them. A proposal that TWIZA wants is not a
  catalogue product, and recording it as one would be recording a product that
  does not exist.
- **Not permanent.** Automated materialisation remains deferred, on exactly the
  terms ADR-207 set: it becomes reconsiderable when the catalogue tax
  configuration is corrected and enough materialisations have been done by hand
  for the rules to be known rather than guessed.

---

### ADR-222 — A materialisation conflict is refused, and the alternative is the owner's

- **Date.** 2026-08-13 (SSP-5). **Status.** **accepted, with one question
  returned to the product owner.**
- **The situation.** `uq_ts_offer_coop_product_attr` allows one offer per
  (cooperative, product, combination) — ADR-205 restated it and it stands. If an
  employee links an approved proposal to a product the proposing cooperative
  **already supplies**, there is nowhere to put the seeded offer.
- **Decision.** Materialisation **refuses**, with a named reason
  (`cooperative_already_has_an_offer_for_this_product`) that includes the
  existing offer's code. The proposal stays `approved` and can be materialised
  onto a different product; nothing is written, nothing is overwritten and
  nothing is destroyed.
- **Why refuse rather than link to the existing offer.** Linking would attach a
  proposal to commercial terms nobody proposed — the existing offer's, which
  may differ from the ones TWIZA just approved. That is a claim about what a
  cooperative asked for, and it would be false. The same reasoning ADR-216 used
  for a stale revision: guessing on somebody's behalf is worse than stopping.
- **RETURNED TO THE OWNER.** Whether an approved proposal *may* be linked to an
  existing offer — recording the proposal as that offer's origin without
  changing its terms — is a business question this phase deliberately does not
  answer. The refusal is the fail-closed half of the choice and can be relaxed
  later without rework: the proposal keeps its state, and nothing has to be
  undone.
- **One product, one proposal.** A UNIQUE index on `resulting_id_product`
  additionally prevents two proposals resolving to the same catalogue product,
  which would make that product's provenance ambiguous. NULL is ignored by a
  UNIQUE index, so every unmaterialised proposal coexists.

---

### ADR-223 — SSP-5 accepts no media, and says so rather than improvising one

- **Date.** 2026-08-13 (SSP-5). **Status.** **accepted — a deferral, recorded.**
- **Measured.** The module has **no upload mechanism of any kind**: no
  `$_FILES`, no `move_uploaded_file`, no `ImageManager`, in any file. ADR-206
  requires "secure storage outside the web root for documents" as governance
  and nothing implements it.
- **Decision.** A product proposal carries **text only** — a name, a
  description, a suggested category and the cooperative's own reference. No
  images, no attachments.
- **Why this is sufficient rather than merely convenient.** A reviewer decides
  *whether TWIZA wants to carry this product*. A name, a description, a
  category and the supply terms support that decision; photographs improve it.
  The workflow is not blocked, and asking a cooperative for photographs out of
  band costs one message.
- **Why not build it anyway.** An upload path is not a field. It is MIME and
  extension validation, size limits, generated filenames, executable-content
  prevention, storage outside the web root, a delivery controller that
  re-checks tenancy on every read, retention after rejection, and a backup
  story PRODUCT-P18 would inherit. Adding that quietly, inside a phase about
  proposals, is how a second media platform gets built by accident.
- **RETURNED TO THE OWNER** as a scoped question: if proposal review needs
  images, it is its own small phase with its own governance, and this ADR is
  the record that it was considered and deliberately not improvised.

---

### ADR-224 — Native PrestaShop pricing and tax are authoritative; this module owns supply, not the customer price

- **Date.** 2026-08-13 (TAX/PRICING boundary closure). **Status.** **accepted.**
- **Supersedes the *direction* of** the broad TAX-FIX-1 correction subsystem
  sketched in Gate A. It supersedes no accepted decision and rewrites none:
  ADR-017, ADR-050, ADR-127, ADR-204, ADR-207, ADR-209, ADR-220 and ADR-221 all
  stand unchanged, and the TAX-GOV-1 and TAX-FIX-1 Gate A evidence is preserved
  in full.

- **Context.** TAX-GOV-1 proved that `US-DC Rate (6%)` resolves to **0 %** for
  every Moroccan address and that no order has ever been taxed. TAX-FIX-1
  Gate A then proved something more useful: **PrestaShop's own machinery already
  does the whole job.** `TaxCalculator::removeTaxes()` / `addTaxes()` preserved a
  target TTC exactly, at two decimals, across **16 active products × 4 Moroccan
  rates**, and `classes/Product.php:3969-3978` preserved every discounted price
  without a single `specific_price` row being touched. Nothing was missing that a
  module would have had to supply.

  The risk was therefore never that the arithmetic was hard. It was that a
  correction phase would grow into a **second pricing implementation** living
  inside `twizasolidarity` — a place that has no business knowing what a customer
  pays.

- **Decision.** **Customer-facing catalogue pricing and tax calculation are
  delegated to native PrestaShop pricing APIs and tax-rule mechanisms. TWIZA owns
  the commercial target selling price; `twizasolidarity` does not independently
  calculate the final customer price or VAT.**

  **Three prices, never merged:**

  | | Concept | Owner | Where it lives |
  | --- | --- | --- | --- |
  | 1 | **Cooperative purchase price** — what the cooperative asks to be paid for supplying | the cooperative proposes, TWIZA approves | `ts_cooperative_product_offer.purchase_price`, this module |
  | 2 | **TWIZA commercial selling price** — the final TTC the customer is expected to pay | **the owner**, in the Back Office | `ps_product` / `ps_product_shop`, PrestaShop |
  | 3 | **The tax applied to it** | **PrestaShop** | `tax_rules_group` → `tax_rule` → `TaxCalculator` |

  **No cooperative action may change the public selling price**, directly or
  indirectly. **A cooperative's proposal may not determine** `id_tax_rules_group`,
  the base price, the public TTC, `active`, categories or shop assignment — the
  SSP-5 boundary (ADR-207, ADR-221), restated here as a pricing rule rather than
  only a catalogue one.

- **Alternatives.**
  *(a) A TWIZA pricing/VAT service that computes the TTC and writes the base
  price.* **Rejected.** It duplicates `TaxCalculator` with a second answer that
  drifts the first time PrestaShop changes rounding, and it puts the customer
  price inside a module whose entire boundary (ADR-204) is that it never reaches
  the customer-facing layer.
  *(b) A `target_ttc` column on the offer or the proposal.* **Rejected** — it
  merges concepts 1 and 2, and hands the cooperative a lever on the retail price.
  *(c) Bulk-correcting the catalogue now.* **Rejected**: the fiscal
  classification is accounting data nobody has yet supplied (D4), and ADR-127
  forbids automatic correction of business data.

- **Consequences.**
  - The correct achievement of a target TTC is **native configuration** — set
    the base price and the tax rules group in the Back Office so PrestaShop
    produces the intended amount. Gate A's arithmetic is a **reference table for
    a human**, not a routine to be shipped.
  - **Tax classification remains owner/accountant catalogue configuration.** This
    module neither decides it nor derives it.
  - **Legally exempt must be distinguishable from unconfigured** where accounting
    requires it. `id_tax_rules_group = 0` cannot express that on this
    installation — four products already sit there by accident, carrying 224
    order lines — so an explicit named group is required if exemption is used.
    **Not created here; not assigned here.**
  - **Historical cooperative financial snapshots remain immutable.** A later
    change to a product's selling price or tax group cannot reach
    `purchase_price_snapshot`, because receiving copies it from the offer
    (ADR-020) and settlement reads only the snapshot.
  - `offer_product_tax_quality_warning` **keeps its severity and its wording.**
    It never claimed this module should compute VAT and does not now.
  - **Enforced, not merely stated:** topic 637 walks every non-test PHP file for
    `getPriceStatic`, `TaxCalculator`, `TaxManagerFactory`, `addTaxes`,
    `removeTaxes`, `price_display_method`, a catalogue price read and a
    `product_shop` read; pins money arithmetic to exactly two supply-domain
    policies; and pins the batch snapshot to the offer. **Six mutations, six
    caught.**

---

### ADR-225 — A real allocation opportunity is an append-only historical fact

- **Date.** 2026-08-13 (P17-B). **Status.** **accepted.**
- **Context.** P17-C proved fairness cannot be recomputed from mutable rows: an
  offer's price, a cooperative's status and a batch's stock all move, so a
  fairness figure derived from them changes retroactively. The architecture
  review named the missing artefact — nothing records which cooperatives were
  eligible for a **real** order, and the shop has taken 602 of them.
- **Decision.** The opportunity record is **append-only**, and every candidate
  fact is a **snapshot copied at the instant the customer asked**, never a join
  to a live row. The only mutations permitted are the three outcome timestamps,
  and each is **write-once**: every `UPDATE` carries `IS NULL` in its `WHERE`,
  so a replayed event can fill a value but never move one.
- **Alternatives.** *(a) Derive the candidate pool on demand.* Rejected — it is
  the defect P17-C was written to expose. *(b) Columns on `ps_order_detail`.*
  Rejected: it would make research data an order fact, inside the table the
  shop's invoicing reads, and PrestaShop core tables are not TWIZA's to extend.
- **Consequences.** Three TWIZA-owned tables at schema 22. A later change to an
  offer, a cooperative or the catalogue cannot rewrite what was observed —
  proved by mutation and by a live check that edits an offer and re-reads the
  snapshot. Corrections, if ever needed, must be compensating rows.

---

### ADR-226 — Observation is not assignment, and the code cannot express assignment

- **Date.** 2026-08-13 (P17-B). **Status.** **accepted.**
- **Context.** The cheapest way for an observer to become an allocator is for
  somebody to add one column. P17-B records which cooperatives *could* have
  served a demand; **none was chosen**, and P17-D is where that question is
  even asked.
- **Decision.** No field, method or mode may imply that observing a seller
  means assigning it. The shadow column is named
  **`would_select_id_ts_cooperative`**, which cannot be misread. The repository
  has no `assign()`, `select()`, `allocate()` or `decide()`. The Back Office
  panel is read-only and offers **no action of any kind** — no apply, no
  confirm, no button.
  **`ObservationMode::operationalModes()` returns an empty array**, and a test
  asserts it stays empty, so adding `automatic` means deleting an assertion that
  says why you should not.
- **Consequences.** Enforced by test **and** by an ERROR diagnostic,
  `observation_behaves_like_allocation`, which scans for assignment-shaped
  column names and for an observer reaching an operational writer. Mutations
  that rename the shadow column to `assigned_seller` or add an `assignSeller()`
  method are caught.

---

### ADR-227 — Fairness history starts when observation starts; no backfill is fabricated

- **Date.** 2026-08-13 (P17-B). **Status.** **accepted.**
- **Context.** 602 real orders already exist. It is tempting to derive a
  candidate pool for each of them and start with a full history.
- **Decision.** **No backfill.** A pre-P17-B order has no record of which
  cooperatives were eligible when it was placed, and it cannot be reconstructed
  — offers, statuses and stock have all moved since. Deriving one from today's
  rows would invent a past, and would manufacture seller assignments that never
  happened.
- **Consequences.** Every cooperative starts with `prior_opportunity_count = 0`,
  which is the truth. The migration contains no backfill step and a test asserts
  it contains none. Analysing the historical orders remains available as a
  separate, explicitly governed decision — not a silent migration step.

---

### ADR-228 — The observer is fail-safe: a research record can never break an order

- **Date.** 2026-08-13 (P17-B). **Status.** **accepted.**
- **Context.** Observation runs inside `actionValidateOrder`, on a live shop,
  after the customer has committed. It also runs first, deliberately, so it
  sees the ~99 % of orders that carry no TWIZA plan token and return early.
- **Decision.** Every public entry point of both observers is wrapped in
  `catch (\Throwable)`; neither rethrows, and neither can produce the
  non-empty string the `quickorder` bridge treats as a **veto**. Failures are
  **logged, not swallowed silently**. No observation error may decrement stock,
  refuse an order, reserve capacity, change customer output or create a partial
  assignment.
- **Why not fail loudly.** The order already exists and the customer has already
  paid attention. A research record is not worth one broken order.
- **Consequences.** Proved by mutation: narrowing the catch to `RuntimeException`
  is caught. The observation block sits before the early return, in its own
  `try`, so a failure cannot reach the reservation and fulfilment logic below.
  The observer is switched **OFF** by default, and a row written while off is an
  ERROR diagnostic.

---

### ADR-229 — A capability is `(resource, action)`; there is no second vocabulary

- **Date.** 2026-08-14 (SSP-2B). **Status.** **accepted.**
- **Context.** The marketplace needs to say "may THIS cooperative do this at
  all" — a question `CooperativeAction::matrix()` cannot answer, because it
  answers *role × resource × action*. The obvious move is a new list of
  capability names: `offer.submit`, `product.propose`, and so on.
- **Decision.** **A capability key IS `resource:action`.** `offer.submit` is not
  a new concept — it is `(OFFER_REVISION, SUBMIT)`, which the matrix already
  expresses and `mayPerform()` already evaluates. A parallel string vocabulary
  would be a second source of truth for one question.
- **Consequences.** A test walks `CooperativeAction::matrix()` and asserts every
  `(resource, action)` it grants somebody has a marketplace capability — so a
  future phase cannot add a role permission the capability layer does not cover.

---

### ADR-230 — Marketplace defaults live in code; the table holds only deviations

- **Date.** 2026-08-14 (SSP-2B). **Status.** **accepted.**
- **Decision.** `MarketplaceCapability::defaults()` is authoritative and
  versioned. `ts_cooperative_capability` is **sparse**: a row exists only where
  a cooperative differs. **"Default" is the absence of a row, never a stored
  value**, and a reset is a `DELETE`.
- **Alternatives.** *(a) A row per capability per cooperative.* Rejected: ~20
  rows of no information each, and "what is the default?" becomes a question you
  need a database to answer. *(b) A stored `default` state.* Rejected: it makes
  a deliberately reset cooperative indistinguishable from one nobody touched.
- **Consequences.** An empty table means everybody is on marketplace terms —
  the truth today and the desired steady state. The migration seeds **nothing**,
  and the existing cooperative keeps every permission SSP-2/3B/5 gave it,
  because those permissions are defaults rather than rows.

---

### ADR-231 — Some authority is non-delegable, and an override cannot reach it

- **Date.** 2026-08-14 (SSP-2B). **Status.** **accepted.**
- **Context.** The owner requires that TWIZA be able to **extend** one
  cooperative's permissions, not only narrow them. That is a real need and it
  is granted. It also opens the only hole this layer could have.
- **Decision.** `MarketplaceCapability::nonDelegable()` names the authorities
  TWIZA never hands over: **granting capabilities itself**, verifying or
  suspending a seller, the customer price, the tax configuration, and the
  employee review of offers and proposals. An override naming one is refused
  **at write time and again at read time** — belt and braces, because a default
  can be overridden and a rule cannot.
- **And the capability layer is a CONJUNCTION, never a substitute.** It runs
  before `CooperativeAccessPolicy::mayPerform()` and cannot skip it, so an
  ENABLE never buys an operator an owner-only act and never crosses a tenant
  boundary. Proven by mutation: replacing the policy call with `allowed => true`
  fails six assertions.
- **Consequences.** A cooperative can never grant itself anything: the
  administration service requires an employee id and refuses without one, no
  front controller may reference it (an ERROR diagnostic watches), and the Back
  Office has one capability per submission with no bulk grant.

---

### ADR-232 — A vendor maintains the harmless half of its own record

- **Date.** 2026-08-14 (SSP-2B). **Status.** **accepted.**
- **Decision.** Profile fields are classified in three: **self-service**
  (telephone, email, website, address lines, postcode, display name,
  description) applied directly; **reviewed** (legal name, ICE, registration
  number, tax identifier, **and geography**) proposed and applied only by an
  employee; **governance** (`status`, `verification_status`, `active`, `code`,
  coordinates, external link) not editable and not proposable. An unclassified
  column **fails closed to governance**.
- **Why geography is reviewed rather than self-service.** A telephone number is
  a fact the cooperative knows best and nobody profits from mis-stating. A
  **region** is different: the architecture review established that locality
  will weigh in solidarity allocation, so a self-served region is a lever on
  future opportunity.
- **Consequences.** `writableResources()` gains its fourth entry —
  `COOPERATIVE`, the first widening since SSP-3B — and it is narrowed twice
  more: the action matrix grants only VIEW and EDIT (no CREATE, SUBMIT or
  WITHDRAW), and `ProfileFieldPolicy` keeps governance out of every writer a
  cooperative can call. A proposed change **never overwrites the verified
  value**, and one pending change per field is enforced by the ADR-211
  generated-column pattern.

---

### ADR-233 — Craft specialisation is descriptive; it is never supply eligibility

- **Date.** 2026-08-14 (SSP-2B). **Status.** **accepted.**
- **Context.** A vendor should be able to say what it makes. The temptation is
  to let that answer whether it may supply a product.
- **Decision.** A specialisation is a **declaration**, stored as native
  PrestaShop category ids. It creates no offer, makes no product
  supply-eligible, and is never consulted by `OfferSupplyEligibility`. **An
  approved offer remains the only authority on what a vendor may supply**
  (ADR-205, ADR-212). A cooperative may specialise in a category and remain
  ineligible for every product in it.
- **Consequences.** Enforced three ways: the profile service names no offer
  class at all; `OfferSupplyEligibility` contains no reference to a category;
  and `specialisation_used_as_eligibility` is an **ERROR** diagnostic scanning
  every supply path. Native category ids are reused rather than a second
  taxonomy built.

### ADR-234 — Customer geography is resolved on demand, never copied

- **Date.** 2026-08-14 (P17-B.2). **Status.** **accepted.**
- **Context.** TWIZA needs to know which region an order came from. The obvious
  implementations are a second address table, or a "normalise on save" pass that
  cleans PrestaShop's `address` rows into something matchable.
- **Decision.** Neither. `CustomerLocalityResolver` reads
  `address.id_country`, `address.postcode` and `address.city` at the moment it
  is asked, and **writes nothing** — no normalised city back, no corrected
  postcode, no second copy of the customer. The street address is not parsed at
  all: it carries names and phone numbers, and reading it would turn a research
  record into a duplicate of the customer's personal data.
- **Consequences.** A future data-cleaning workflow is possible and will be a
  separate, governed thing — it will not live behind a method called
  `resolve()`. Enforced by `geo_resolver_writes_address` (**ERROR**), which
  scans the three geography directories for any write to `address`, and by
  topic 658, which drives every resolution the suite can think of and counts
  the rows that would have reached MySQL. The count is zero.

### ADR-235 — Cross-script equivalence is an accepted alias, never a transliteration

- **Date.** 2026-08-14 (P17-B.2). **Status.** **accepted.**
- **Context.** Moroccan addresses arrive in French and in Arabic. An algorithm
  that transliterates `الدار البيضاء` and compares it to `Casablanca` looks like
  the obvious answer.
- **Decision.** The module **transliterates nowhere**. `GeoNormaliser` folds
  case, whitespace, punctuation, Arabic-Indic digits and Latin diacritics —
  changes that make one word comparable to itself — and stops. `الدار البيضاء`
  reaches Casablanca only through a row in `ts_geo_alias` that a person
  accepted.
- **Consequences.** Coverage is lower and every match is defensible.
  Transliteration fails silently in both directions — `سلا`/`Salé` come apart,
  `فاس`/`Fès` come together only under the right table — and a wrong region is
  indistinguishable from a right one forever afterwards. `script()` records
  which script each input was written in, and mixed-script input is refused
  from canonical matching so it must go through an alias somebody decided on.

### ADR-236 — Ambiguity resolves to nothing, and V1 has no authoritative fuzzy match

- **Date.** 2026-08-14 (P17-B.2). **Status.** **accepted.**
- **Context.** Two cities share a name in two regions. A city name is one edit
  away from a canonical entry. Both cases have a tempting answer.
- **Decision.** A name matching more than one place returns `ambiguous`, which
  **carries no region at all** — not the first row, not the lowest id, not the
  most populous. A near-miss returns `unresolved`. `LocalityConfidence::
  resolving()` deliberately omits `ambiguous`, so the class system itself
  refuses to put a region on an ambiguous record.
- **Consequences.** Prefer a false-negative locality over a false geographic
  attribution: an unknown region is visibly unknown, a wrong one is not.
  A near-miss is still available as `CustomerLocalityResolver::suggest()`, a
  method **the resolution path never calls** — so a suggestion cannot become a
  resolution by an edit to a branch. The one exception is evidence rather than
  a tie-break: when a postcode has already fixed a region and exactly one
  same-named city sits in it, the combination is unambiguous and resolves.

### ADR-237 — `00000` is a line of code, not a postcode

- **Date.** 2026-08-14 (P17-B.2). **Status.** **accepted.**
- **Context.** `quickorder/controllers/front/submit.php:487` writes
  `$addr->postcode = '00000'` on every address its one-page checkout creates,
  because that form has no postcode field. 706 of this shop's 853 Moroccan
  addresses carry it. It is five digits and passes every structural test.
- **Decision.** `PostcodeFormat` separates **well-formed** from
  **informative**. `00000` is well-formed and is never acted on. The importer
  refuses to store a mapping for it, `GeoReferenceRepository::storePostcode()`
  refuses independently, and `geo_postcode_placeholder_mapped` is an **ERROR**
  diagnostic for the row that arrives another way.
- **Consequences.** One mapping row for `00000` would resolve 82.8% of this
  shop's Moroccan addresses to a single region at `exact_postcode` confidence,
  and the resulting statistics would look like excellent coverage. It is the
  most expensive single row this phase could acquire, and it is guarded three
  times. Only values traceable to a line of code are listed as placeholders —
  `11111` occurs three times here and may have been typed by a person, so it
  stays informative and simply fails to map.

### ADR-238 — National reference geography is imported, never seeded from memory

- **Date.** 2026-08-14 (P17-B.2). **Status.** **accepted.**
- **Context.** The twelve regions were accepted at P2. `ts_geo_province` and
  `ts_geo_city` are empty, and a resolver without them can resolve almost
  nothing. Writing a Moroccan province list would take minutes.
- **Decision.** **No.** The repository was searched — `RegionSeeder` (the 12
  accepted regions), a prompt hint in `landingpagecod` naming 20 cities,
  editorial copy in `twizacontent`, a third-party sample CSV, and PrestaShop's
  `state` table (**0 rows** for Morocco). None is an authoritative dataset, so
  schema 24 creates `ts_geo_alias` and `ts_geo_postcode` **empty** and the
  phase stops there. `sql/geography/` holds the import templates, generated
  from the parser so they cannot drift.
- **Consequences.** The resolver is correct and currently resolves nothing
  below region level, which the coverage report states plainly rather than
  hiding. A list written from memory would be indistinguishable from an
  accepted one in six months, and every address resolved through it would
  carry that uncertainty silently. The dataset is an owner decision, and the
  phase reports `PARTIAL` rather than manufacturing one.

### ADR-239 — A locality fact carries its provenance, or it is not stored

- **Date.** 2026-08-14 (P17-B.2). **Status.** **accepted.**
- **Context.** The cheap version of this feature stores `id_region` on the
  observation. Six months later somebody asks why an order became Region 6 and
  there is no answer.
- **Decision.** `LocalityResolution` is immutable, private-constructor, and
  every named constructor **takes a reason**; a region offered with a
  non-resolving confidence is dropped rather than stored. The observation
  carries `locality_resolution` (the confidence class), `locality_source`,
  `locality_reason`, `locality_ambiguous` and `locality_resolver_version`
  alongside the ids. `geo_locality_without_provenance` is an **ERROR**.
- **Consequences.** `locality_resolution` changed meaning: it used to hold a
  `LocalityFact` and wrote `same_region` whenever a region resolved, which
  claimed a comparison no seller had taken part in. It now holds the confidence
  class, which is what the column name always said. Nothing was migrated —
  there were zero rows — and the customer/seller comparison stays where it
  belongs, on the candidate.

### ADR-240 — A locality fact is not an allocation priority

- **Date.** 2026-08-14 (P17-B.2). **Status.** **accepted.**
- **Context.** Once `same_region` is computable, a same-region preference is
  one line away. P17-C measured what that line does: locality ahead of fairness
  fragments the marketplace, and no locality weight has been owner-approved.
- **Decision.** P17-B.2 produces **facts only**. `LocalityFact::compare()`
  answers `same_region` / `different_region` / `customer_unresolved` /
  `seller_unresolved` / `unresolved` and nothing else. No weight, no score, no
  rank, no distance — no Haversine, no coordinates, no map API (§19). The
  candidate row carries no `priority`, `rank` or `score` column, which topic
  659 asserts against the rows that would actually reach MySQL.
- **Consequences.** Statistics such as "a same-region candidate was available"
  become measurable, and nothing acts on them. `compare(null, null)` is
  `unresolved` and never `same_region`: two unknowns are not a match, and on
  this shop almost every comparison has at least one unknown side.

### ADR-241 — Observation records what was known when it ran; nothing is backfilled

- **Date.** 2026-08-14 (P17-B.2). **Status.** **accepted.**
- **Context.** Schema 24 adds seven locality columns to
  `ts_allocation_opportunity`. The reflex is to populate them for existing rows.
- **Decision.** Every new column is **nullable and left NULL** for rows already
  recorded, and the migration contains no backfill. NULL means "observed before
  a resolver existed" — a fact about the observation rather than about the
  customer. This holds even though the count is zero today: the rule is
  nullable because backfill is forbidden, not because the count made it
  convenient.
- **Consequences.** Extends ADR-227 (no fabricated fairness history) to
  geography. A future dataset import will improve resolution for observations
  taken **after** it, and historical rows will keep saying that they were taken
  earlier — which is the difference between a research record and a summary.
  Re-resolving history would need its own governance.

### ADR-242 — An order status is evidence of what happened, never of who is answerable

- **Date.** 2026-08-14 (P17-B.1). **Status.** **accepted.**
- **Context.** This store runs a Moroccan cash-on-delivery call-centre workflow
  with 31 order states, 23 of them used across 602 orders and 2549 history
  events. Seven states are cancellations. The temptation is to read a
  cancellation as a failure and a failure as somebody's fault.
- **Decision.** Outcome and attribution are **two separate axes**, recorded in
  separate columns from separate vocabularies. A state maps to an outcome
  always; it maps to a party **only when its own name states one**. Two states
  do — "Blacklist" is a platform decision and "Pas de réponse" is a customer
  one. Five do not, and they are recorded as `undetermined`, which is a value,
  not a gap. The PrestaShop `paid`/`shipped` flags are **rejected as evidence**:
  state 2 "1 Confirmée" carries `paid=1` on a shop where only 248 of 602 orders
  hold money, and state 30 "Payée" carries `paid=0`.
- **Consequences.** 41.2% of this store's orders touch at least one state whose
  meaning the owner has still to settle, and that number is visible rather than
  averaged away. Any future reliability work inherits `undetermined` as a
  first-class input it must handle, instead of inheriting a confident zero.

### ADR-243 — No seller is attributed without an operational record of involvement

- **Date.** 2026-08-14 (P17-B.1). **Status.** **accepted.**
- **Context.** Production holds 602 orders and **zero** order→seller links.
  Exactly two tables could carry one: `ts_order_fulfillment`, which reaches a
  sales point — and a sales point is not a seller, since `ts_sales_point` has no
  owner column and the only one in production is a platform warehouse — and
  `ts_settlement_line`, whose `id_ts_cooperative_snapshot` points at a table
  that **does not exist** in this database. Both are empty.
- **Decision.** Seller attribution requires **three independent conditions**: an
  identified seller, a recorded involvement, and an outcome at or after
  collection. They are checked separately and none is implied by another. The
  governed mapping never proposes `seller` at any confidence, so a status alone
  can never reach the guard. Involvement is **queried and returns its basis**,
  never a bare boolean.
- **Consequences.** No order in this store can presently carry seller
  attribution, and that is the correct answer rather than a limitation. Three
  layers must be weakened together to produce a fabricated seller record; the
  mutation suite removes each in turn and each is caught alone.

### ADR-244 — The outcome log is append-only, and a correction is an append

- **Date.** 2026-08-14 (P17-B.1). **Status.** **accepted.**
- **Context.** Eight of the 31 states await an owner decision. Those decisions
  will change what past orders mean, and the obvious implementation is to
  rewrite the affected rows.
- **Decision.** `ts_order_outcome` is **append-only**: the repository has no
  update and no delete, not by convention but by absence of any method that
  emits either statement, and a source diagnostic enforces it across the whole
  module. Identity — and therefore idempotency — comes from a fingerprint over
  every meaning-bearing field, including the **history event** (16 orders visit
  the same state twice) and the **mapping version** (so a re-reading appends
  beside the old reading rather than replacing it). Uniqueness is enforced by a
  database index, not by an application check two observers could both pass.
  The migration creates the table **empty and backfills nothing**.
- **Consequences.** When the owner settles the ambiguous states, the store gains
  a second reading of its history and keeps the first, and the moment the
  interpretation changed stays legible. Extends ADR-241 from geography to
  outcomes: nothing is backfilled under a mapping version that is about to
  change.

### ADR-245 — Outcome confidence and attribution evidence are separate axes

- **Date.** 2026-08-15 (P17-B.1A). **Status.** **accepted.**
- **Context.** P17-B.1 carried one `MappingConfidence` per entry, and it did two
  jobs: it said how settled the OUTCOME was, and it decided whether the entry
  could NAME a party. The two agreed while every settled outcome also had a
  known party, so the conflation was invisible. The owner then approved seven
  outcomes as settled while approving **no party** for six of them. Promoting
  those entries to SAFE under the old model would have granted them permission
  to name a party — on 24 of 31 states — which is exactly what the approval
  withheld.
- **Decision.** Two fields. `MappingConfidence` keeps the OUTCOME question.
  `AttributionEvidence` (HIGH / MEDIUM / LOW / INSUFFICIENT — the vocabulary the
  P17-B.1G review and the owner's approval were written in) answers whether
  anybody may be named. **HIGH alone may name a party.** MEDIUM may assert that
  *nobody* is answerable, a deliberately lower bar because saying "this is
  nobody's failure" makes no claim about anybody. `MappingConfidence::mayNameAParty()`
  was **removed**, not deprecated. The storage boundary re-reads the level out
  of the governed map rather than trusting its caller.
- **Consequences.** Doubt now survives the recording of certainty. A future
  phase that settles an outcome cannot accidentally settle its attribution, and
  `outcome_named_party_without_evidence` fails loudly if one tries. The cost is
  a sixth field on every map entry; the alternative was a single field forced to
  lie about one axis or the other.

### ADR-246 — A refused mapping is a governed state, not a gap

- **Date.** 2026-08-15 (P17-B.1A). **Status.** **accepted.**
- **Context.** State 30 "Payée" was measured in P17-B.1G as a one-off batch: 58
  events, one operator, nine hours, 43 minutes after that operator gained
  closure permission, never repeated while deliveries continued two more months;
  all 58 orders already held money and 190 money-carrying orders never reached
  it. The owner refused to settle it. The tidy-looking options were to delete
  the entry or to map it to the nearest plausible outcome.
- **Decision.** It stays **in** the map, governed, as `NOT_OBSERVABLE` /
  `REVIEW_REQUIRED`, and its previous `PAYMENT_COLLECTED` claim was
  **withdrawn**. A refusal is recorded as explicitly as an approval, with its
  evidence, and is protected by two dedicated diagnostics, a test that pins all
  four forbidden outcomes, and a live suite that asks production directly.
- **Consequences.** "Nobody has decided" is now a first-class, queryable state
  rather than an absence someone will later mistake for an oversight. The 58
  affected orders remain visibly unsettled instead of quietly acquiring a
  payment history the shop never had. Extends ADR-242: an order status is
  evidence of what happened, and sometimes the honest reading is that it is
  evidence of nothing.

### ADR-247 — A reason is recorded as a separate act from the transition it explains

- **Date.** 2026-08-15 (P17-B.1R). **Status.** **accepted.**
- **Context.** Structured capture is most reliable when demanded at the moment
  of the transition. In this installation every state change funnels through
  `OrderHistory::changeIdOrderState()`, but blocking there is not universal:
  `orderworkflowphases` exempts SuperAdmin and any context with no employee,
  and PrestaShop's native status dropdown offers no field to collect a reason
  in. Both are legitimate production paths used daily.
- **Decision.** The transition is **never refused**. The decision is a separate
  governed act, anchored to the specific `id_order_history` event, and every
  uncaptured cancellation stays visibly outstanding through
  `eventsAwaitingDecision()`. The party is derived from the governed policy and
  the actor from the authenticated context, so neither can be posted.
- **Consequences.** Capture is voluntary and therefore incomplete — a real cost,
  measured rather than hidden. In exchange, no order-management path can be
  broken by this phase, and no event is ever silently lost or invented. If
  capture proves too sparse, making it mandatory is a later decision about ONE
  path rather than a rewrite of this model.

### ADR-248 — Evidence kind carries a ceiling on what it may prove

- **Date.** 2026-08-15 (P17-B.1R). **Status.** **accepted.**
- **Context.** P17-B.1A established that a party may be named only on HIGH
  evidence. Left there, an operator choosing a reason from a dropdown would
  supply the evidence level themselves, and the guarantee would reduce to
  whichever option was clicked.
- **Decision.** How a fact was learned determines the most it can prove.
  Recorded facts — the system's own data, the workflow's own event log — may
  reach HIGH. A person's account, whether their own observation or a customer's
  statement relayed, stops at MEDIUM: enough to assert that nobody is
  answerable, never enough to name somebody. The level is computed from the
  reason and the evidence kind together, never accepted from the caller.
- **Consequences.** No single click can manufacture an attribution, which is
  what makes "insufficient evidence → UNDETERMINED, never SELLER" hold in
  practice rather than on paper. The cost is that genuinely certain operator
  knowledge is recorded as MEDIUM; that is the correct trade when the harm of a
  false attribution is a seller silently losing allocation priority.

### ADR-249 — A fact carries whether it was measured, not just a number

- **Date.** 2026-08-15 (P17-D1). **Status.** **accepted.**
- **Context.** The seller fact layer must eventually feed a solidarity
  allocation policy. Every downstream evidence table is currently empty, so
  almost every fact has no number — and the obvious representation, an integer
  defaulting to 0, would describe a cooperative nobody has ever measured in
  exactly the words used for a cooperative that has never failed. The second
  reading is the flattering one, which is precisely why the collapse would
  never be noticed.
- **Decision.** Facts are returned as `MeasuredValue`, which carries a
  measurement state, the value, and the denominator it was counted against.
  `value()` returns **null** when nothing was measured; there is no
  `valueOrZero()`, no default argument and no numeric cast anywhere in the
  class. "Not measured" is further split three ways: `NO_EVIDENCE_PATH`
  (nothing could ever produce it), `NO_OBSERVATIONS` (the path works, nothing
  has travelled it) and `NOT_APPLICABLE`. A missing row becomes a real zero
  only when the source itself has rows **and** the catalogue says an absence
  honestly means zero.
- **Consequences.** A caller that forgets to ask `isMeasured()` gets null,
  which fails loudly in arithmetic instead of quietly reading as zero. The cost
  is that every consumer — including the future allocator — must handle three
  outcomes rather than one; that is the point, because an allocator taking raw
  integers would reintroduce the collapse at the policy layer.

### ADR-250 — Whether a party can be blamed is computed, never declared

- **Date.** 2026-08-15 (P17-D1). **Status.** **accepted.**
- **Context.** `seller_attributable_failures` is the only fact in the catalogue
  that is negative about a cooperative. On this installation no governed
  evidence can produce it: the activated order-state map names only PLATFORM
  (state 15) and CUSTOMER (state 21), and the reason/party whitelist names only
  CUSTOMER and "nobody". A constant `false` would have recorded that correctly
  — and would have kept suppressing the fact after a later phase made it
  measurable, because nobody would remember to change it.
- **Decision.** `SellerResponsibilityPolicy::partyIsProducible()` asks the two
  governed sources what they are structurally capable of emitting, crossing
  every reason with every evidence kind. The catalogue then derives each
  attribution fact's `status` and `absence_means` from that answer. Nothing
  about producibility is written down as a literal.
- **Consequences.** Seller and carrier facts are refused today and will become
  implemented automatically the moment evidence exists that can name them, with
  no code change and no one having to remember. The cost is that the catalogue
  is not a static table — reading it requires running it — which is why
  `fact_catalogue_incomplete` validates every entry on every diagnostics run.

### ADR-251 — Seller facts are derived, never stored

- **Date.** 2026-08-15 (P17-D1). **Status.** **accepted.**
- **Context.** §15 of the brief invited a snapshot architecture, and a future
  allocator querying facts during order processing is a plausible reason for
  one. Measured first: the whole evidence set is 603 order lines and 2 549
  history events, every aggregate indexed, and one call answers 100
  cooperatives in 26 queries and 140 ms — the same 26 queries it uses for one.
- **Decision.** No fact table, no snapshot, no cache. Every number is derived
  from canonical evidence at the moment it is asked for. Each fact family
  issues one grouped query for the whole cooperative list, so cost scales with
  the number of families and not with the number of cooperatives.
- **Consequences.** A fact cannot drift from its evidence, cannot be stale, and
  cannot be edited into something the evidence does not say — the one failure a
  measurement layer must not have is a stored number nobody can reproduce.
  `fact_snapshot_catalogue_version_missing` is nonetheless registered, reading
  zero, so that if a later phase does introduce a snapshot it must carry the
  catalogue version that produced it.

### ADR-252 — Assignment-time terms live on the assignment row, not in a table

- **Date.** 2026-08-15 (P17-D2). **Status.** **accepted.**
- **Context.** P17-D1 could not answer "what capacity had this cooperative
  declared when it received the work" because the only available values were the
  offer's terms today, and the offer is freely mutable. Capturing them needed a
  home. An append-only snapshot table is the shape this kind of evidence usually
  takes, and it was the obvious first guess.
- **Decision.** Four nullable columns on `ts_order_line_assignment` instead. An
  assignment row already IS one decision: append-only, superseded rather than
  edited, and already carrying `purchase_price_snapshot`,
  `currency_iso_snapshot` and `supply_mode_snapshot` — three snapshots of
  exactly this kind. The terms belong to that decision and can never outlive it.
- **Consequences.** Atomicity comes free: the insert is one statement, so an
  assignment without its snapshot cannot exist and there is no orphan class to
  manage, no second write to keep in step, and no join on every read. The cost
  is that the assignment table grows a column per captured term, which is the
  right trade while the terms are few and belong to exactly one row. A term that
  ever needed its own lifecycle — revisions, multiple observations over time —
  would justify revisiting this.

### ADR-253 — A snapshot is what the decision read, not what the rule required

- **Date.** 2026-08-15 (P17-D2). **Status.** **accepted.**
- **Context.** The phase was framed around capacity and lead time as
  constraints. Reading the code showed they are not:
  `OfferSupplyEligibility::requiredFields()` names eight fields and neither is
  among them, and `AssignmentPolicy::mayAssign()` constrains on the ORDER LINE'S
  quantity, never on the offer's capacity. Both terms are informational — shown
  to the operator in the candidate list and nowhere else.
- **Decision.** Capture them anyway, and say plainly what they are: the values
  the cooperative had declared, and that the operator was shown, at the instant
  of choosing. The snapshot is observed in the single offer read the decision
  already performs, so the persisted values are provably the values the policy
  judged — but no claim is made that they constrained anything. Eligibility
  remains the sole authority and gains no new inputs.
- **Consequences.** "What did they say they could do?" becomes answerable
  truthfully; "were they within capacity?" does not, because nothing ever
  enforced capacity. A later phase that wants capacity to constrain assignment
  must add it to the canonical eligibility component, not to the snapshot — and
  `assignment_capacity_recomputed` watches for a second implementation growing
  outside it. The three source scans this ADR introduced all reported innocent
  files first (the offer ADMIN screen legitimately reads a capacity from the
  request; the assignment row legitimately stores an id whose NAME contains the
  offer table's; the P17-C simulation models capacity on purpose), and each was
  narrowed to what it actually guards — a diagnostic that accuses the innocent
  is one operators learn to ignore.

### ADR-252 — Assignment-time terms live on the assignment row, not in an event table

- **Date.** 2026-08-15 (P17-D2). **Status.** **accepted.**
- **Context.** P17-D1 refused `capacity_at_assignment` and
  `lead_time_at_assignment` because the offer is mutable and applying today's
  terms to past work is rewriting history. Capturing them needed a home. An
  append-only snapshot table is the reflex answer and sounds more rigorous.
- **Decision.** Four nullable columns on `ts_order_line_assignment`. An
  assignment row already IS one decision — append-only, superseded rather than
  edited, and already carrying three snapshot columns of exactly this kind
  (price, currency, supply mode). A separate table would have added an orphan
  class, a second write to keep atomic, and a join to every read, to store facts
  belonging to precisely one row that can never outlive it.
- **Consequences.** The assignment and its evidence are ONE INSERT, so no
  partial state can exist and concurrency needs no new reasoning: the existing
  active-line unique index already decides who wins, and the loser writes
  nothing at all. The cost is that the assignment table grows wider with each
  term a later phase wants to preserve; if that ever becomes many, the table is
  the wrong shape and this decision should be revisited rather than stretched.

### ADR-253 — A snapshot is what the decision read, not what the row says now

- **Date.** 2026-08-15 (P17-D2). **Status.** **accepted.**
- **Context.** The dangerous implementation is the obvious one: create the
  assignment, then read the offer again to record its terms. Between those two
  reads the cooperative may edit the offer, and the row would then claim the
  assignment was made under terms it was never judged against — with no way for
  anybody afterwards to tell.
- **Decision.** `assign()` reads the offer EXACTLY ONCE. That same array is what
  `AssignmentPolicy::mayAssign()` judges and what the repository observes the
  snapshot from. No second query exists anywhere between the decision and the
  record. Capacity and lead time were added to that one SELECT rather than
  fetched separately.
- **Consequences.** The atomicity property is structural rather than
  transactional, which is stronger: there is no window to lose, not merely a
  window held closed by a lock. A test isolates `assign()` and asserts one
  offer read, so a future second read fails the suite rather than silently
  reopening the gap. Also recorded: capacity and lead time do NOT participate
  in eligibility here, so the snapshot preserves what was DECLARED and shown to
  the operator, never a limit that was enforced — and the documentation says so
  rather than letting the reader assume the stronger claim.

### ADR-254 — Absence of a declared lead time is NULL, and zero stays a value

- **Date.** 2026-08-15 (P17-D2.1). **Status.** **accepted.**
- **Context.** `preparation_days_min`/`max` were `NOT NULL DEFAULT 0` on three
  tables, and every write path reached them through `max(0, (int) ($x ?? 0))`.
  `(int) ''` is 0 in PHP, so a blank form field was stored identically to an
  explicit same-day promise. P17-D2 captured the pair faithfully onto each
  assignment and still could not say which of the two it had captured, so it
  refused to read `0–0` as a capability at all — a correct refusal that made a
  real fact unavailable.
- **Decision.** Absence is NULL, everywhere: schema, write paths, read paths,
  snapshot and forms. Zero is KEPT as a meaningful declaration, because the
  offer model already treats same-day as real — a made-to-order offer must
  declare at least one day and everything else may declare none, so banning 0
  would have discarded a fact to avoid an ambiguity. The pair is validated as a
  pair: both blank or both coherent, and `NULL/5`, `5/NULL` and `7/3` are
  REFUSED rather than repaired, because turning `NULL/5` into `0/5` would
  invent the very promise this work removes.
- **Consequences.** A future lead time means what it says. Existing values are
  untouched: no zero was converted in either direction, because under the old
  schema the two states were observationally identical and a conversion would
  have been a guess about intent — the ambiguous population happens to be empty
  here (the one production offer declares 1–3 days), but the rule does not
  depend on that. The cost is that every consumer must now handle NULL, which
  surfaced a real defect in the replenishment comparator: it read `?? 0`, so an
  offer that had declared nothing would have sorted ahead of one promising
  one-day preparation, purely for saying nothing. Silence now sorts last.

### ADR-255 — Fulfilment attribution is read from the batch, and stored nowhere

- **Date.** 2026-08-16 (P17-D3). **Status.** **accepted.**
- **Context.** P17-D0 recorded that the executing cooperative could only be
  obtained by walking fulfilment → item → allocation → batch → offer →
  cooperative, and called that a mutable reconstruction because its last hop
  reads the offer, whose owner can change. The obvious remedy was an
  append-only attribution table capturing the cooperative at fulfilment time.
- **Decision.** No table. Re-tracing the walk showed it never needs the offer:
  `ts_fulfillment_allocation.id_ts_stock_batch` is NOT NULL, and
  `ts_stock_batch.id_ts_cooperative_snapshot` is NOT NULL and written only by
  `createBatch()` — the cooperative captured at receipt, never restated. The
  chain is therefore immutable end to end, and P17-D3 ships a read model over
  it, a vocabulary naming what it proves, and diagnostics guarding the reading.
- **Consequences.** There is exactly one answer to "who fulfilled this", and it
  is the evidence itself rather than a copy of it — two immutable records of the
  same fact can drift, and the copy is always the one nobody audits. The grain
  is the ALLOCATION, so a line fulfilled from two cooperatives' batches stays
  truthfully divided. The cost is that attribution is only as durable as the
  batch row; if a later phase ever needed to delete batches, this decision would
  have to be revisited. `attribution_reads_mutable_offer` fails the build if the
  offer is ever joined back in.

### ADR-256 — The stock evidence proves whose goods, not whose hands

- **Date.** 2026-08-16 (P17-D3). **Status.** **accepted.**
- **Context.** Having established that the consuming cooperative is provable, it
  would be natural to call that "the cooperative that fulfilled the order" and
  start measuring fulfilment performance against it.
- **Decision.** It is named `stock_batch_consumed`, and `meaningOf()` returns
  "the cooperative whose stock was consumed". A sales point can ship goods
  received from a cooperative that never touched the order, so consumption is
  evidence of supply, not of execution. `operator_confirmed` and
  `made_to_order_confirmed` are declared as evidence kinds WITH NO PRODUCER, so
  any fact requiring proof of execution is refused by construction instead of
  being answered with the weaker evidence.
- **Consequences.** No execution fact was promoted in P17-D1; `fulfilled_assignments`
  and `fulfilled_gmv_ttc` remain refused. A later phase that wants to measure
  fulfilment performance must first build evidence of who performed it —
  and the vocabulary already names the two shapes that evidence could take.

### ADR-257 — The executing party is the platform, and no column claims otherwise

- **Date.** 2026-08-16 (P17-D4). **Status.** **accepted.**
- **Context.** P17-D3 proved whose GOODS were consumed and deliberately stopped
  short of claiming whose HANDS did the work. P17-D4 set out to close that gap
  by recording the executing cooperative at completion.
- **Decision.** There is no executing cooperative to record, and none is
  invented. `ts_sales_point` carries no cooperative column, a storage location
  belongs to a sales point rather than to a cooperative, and
  `FulfillmentConsumptionService::consume()` refuses a `system` actor and
  requires an employee. The goods are the cooperative's; the hands are TWIZA's.
  `EXECUTOR_COOPERATIVE` is therefore declared as an executor kind WITH NO
  PRODUCER, and `attribution_executor_without_evidence` fails the build if a
  column or constant ever claims one without the workflow to back it.
- **Consequences.** The supply/execution distinction is now explicit rather than
  implied, and the comparisons answer EXECUTOR_UNKNOWN instead of manufacturing
  a MISMATCH that would blame a cooperative for not performing work it was never
  asked to perform. No P17-D1 execution fact unlocks. A later phase that gives
  cooperatives a genuine fulfilment action — a seller portal handover, a
  cooperative-operated sales point — flips `cooperativeExecutionIsEvidenced()`
  on its own, because it is computed from the producer list rather than asserted.

### ADR-258 — The recorder of a completion is not its executor

- **Date.** 2026-08-16 (P17-D4). **Status.** **accepted.**
- **Context.** Every completion is recorded by an authenticated TWIZA employee,
  and today TWIZA is also the executing party. The two therefore coincide, and
  a single `completed_by` field would appear to capture both.
- **Decision.** They are modelled apart. `recorderProvesExecutor()` returns
  false for every input, the read model reports `recorder` and `executor_kind`
  as separate fields, and `attribution_recorder_treated_as_executor` guards the
  boundary.
- **Consequences.** The day a cooperative gains a fulfilment action, the
  evidence does not silently keep naming the platform — the recorder stays the
  employee who pressed the button and the executor becomes a separate,
  separately-evidenced claim. The cost is two fields where one would do today,
  which is the cheapest moment to pay it.

### ADR-259 — Supply provenance, physical location and sales channel are three facts

- **Date.** 2026-08-16 (P17-D5). **Status.** **accepted.**
- **Context.** The owner clarified that goods stored at a TWIZA sales point may
  still belong to the cooperative, and asked for cooperative and sales-point
  inventory visibility. The obvious reading is that cooperative inventory needs
  its own table with an owner, a location and a quantity.
- **Decision.** No such table. The three facts already live apart: provenance on
  the batch (`id_ts_cooperative_snapshot`, insert-only), location on the ledger
  (`ts_stock_movement.id_ts_storage_location` → sales point), and channel on the
  sale (`ts_stock_reservation.sales_channel`). The batch deliberately carries NO
  location, which is what allows one batch to stand in several places at once and
  makes per-location balances derivable rather than stored.
- **Consequences.** There is one quantity model, so cooperative inventory,
  sales-point inventory and online availability are three READS of the same
  truth rather than three numbers that can drift. Provenance conservation and
  quantity conservation are pinned as predicates and mutation-tested. The cost
  is that every inventory view must aggregate the ledger rather than read a
  cached figure; the ledger is small and indexed, and a cached figure would be
  the one nobody could audit.

### ADR-260 — Fulfilment mode is declared, and stock may never imply it

- **Date.** 2026-08-16 (P17-D5). **Status.** **accepted.**
- **Context.** TWIZA-stock fulfilment (platform executes) and direct cooperative
  fulfilment (cooperative executes) are both intended eventually. It is tempting
  to derive which applies from whether stock happens to be on the shelf.
- **Decision.** Forbidden in both directions. `mayInferModeFromStock()` returns
  false and `modeIsDeclarable()` returns false, because no governed entity
  declares the mode yet and guessing is worse than admitting that. An empty
  shelf is an operational accident; the mode is a commercial arrangement.
- **Consequences.** Direct fulfilment cannot begin until the owner decides
  whether it is permitted, for which offers, and on which entity the declaration
  lives (D-B/D-C). Until then the system says "not declarable" rather than
  silently treating every out-of-stock line as a cooperative's job — which would
  have handed cooperatives work nobody agreed they would do.

### ADR-261 — Enablement is repaired through the native API, and watched thereafter

- **Date.** 2026-08-17 (P17-D5.0). **Status.** **accepted.**
- **Context.** `qb0j_module.active` was 1 while `qb0j_module_shop` held no row.
  `Module::isEnabled()` reads only the latter, so six registered hooks were inert
  and 13 BO tabs kept working — the module looked healthy for three phases. A
  one-row `INSERT` would have fixed the symptom in one line.
- **Decision.** Repair through `Module::enable()` with the Symfony kernel booted
  so the whole supported path runs, not the part that is convenient from a CLI.
  Then add `module_shop_enablement_mismatch`, which reports the incoherent pair
  in both directions and counts the pair rather than the shops, so multistore
  configurations are never punished. The check reports and never repairs.
- **Consequences.** The repair costs a kernel boot and an unavoidable Symfony
  cache clear, which a raw `INSERT` would have avoided — but the missing row was
  itself the residue of something bypassing the supported path, and answering
  that with another bypass would have left the same class of defect one layer
  down. The guard cannot prevent the unknown operation that set `active = 1`; it
  can only make sure the next occurrence is visible within one page load instead
  of three phases. The root cause of the `active = 1` half remains UNKNOWN and is
  recorded as such.

### ADR-262 — Sales-point authorization is a grant, and a SuperAdmin needs one too

- **Date.** 2026-08-17 (P17-D6). **Status.** **accepted.**
- **Context.** Nothing authorised an employee to operate a sales point: every
  `id_ts_sales_point` column sat on an operational document, so
  `ReceivingSessionService::start()` asked only whether the employee id was
  greater than zero. Owner decision D-A made the sales-point actor a TWIZA
  employee needing explicit authorization, with many employees per point and many
  points per employee.
- **Decision.** A dedicated `ts_sales_point_user` relation, not a role, a profile
  or a derived permission — a job title says what kind of work somebody does, not
  which building they may do it in. Cardinality is enforced by a generated
  `active_pair_key` under a unique index, so at most one LIVE grant exists per
  pair while revoked ones accumulate as history. A SuperAdmin does **not** bypass
  it (option B): they may grant themselves any point in one click, so bypassing
  costs a named party on every operational act and buys nothing.
- **Consequences.** Until an administrator grants the first authorization nobody
  may open a receiving session — deliberate, since no grant can be backfilled
  without inventing administrative acts that never happened. The decision cache
  must be request-wide rather than per-instance, or a revocation clears one
  repository while another keeps answering yes; that failure direction is the
  reason the cache is `static`. Every future sales-point operation gets its
  authorization for free by asking `SalesPointAccessService`, and gets it wrong
  only by not asking — which is what `access_authorization_bypassed` watches.

### ADR-263 — The judged sales point comes from the document, never the request

- **Date.** 2026-08-17 (P17-D6). **Status.** **accepted.**
- **Context.** A reception request could naturally carry the sales point it is
  operating on, and reading it there is one line shorter.
- **Decision.** The destination is read from the shipment row under its lock. A
  request may NAME a point; it may never supply the authority to use it. The
  refusal carries its own `UNAUTHORIZED` status rather than reusing `INVALID`.
- **Consequences.** An operator authorized for one point cannot receive into
  another by editing a form field, and the check cannot be fooled by a concurrent
  revocation because it happens under the same lock that guards the transition.
  The cost is that this property lives in one line of one method — exactly the
  kind of line a refactor moves without noticing — so
  `access_receiving_trusts_request` asserts it from the shipped source rather
  than trusting it to stay put.

### ADR-264 — Fulfilment execution mode is a fourth vocabulary, declared on the offer and frozen on the assignment

- **Date.** 2026-08-17 (P17-D6.1). **Status.** **accepted.**
- **Context.** TWIZA must support both platform-executed and cooperative-executed
  fulfilment, and nothing recorded which applied. Three "modes" already existed —
  `SupplyMode` (on what terms TWIZA holds goods), `FulfillmentMode` (how the
  customer receives them) and `SalesChannel` (where the sale originated) — and the
  name "fulfilment mode" was already taken by the delivery method.
- **Decision.** A fourth vocabulary, `FulfilmentExecutionMode`, answering only who
  is expected to carry the fulfilment out, stored on the offer (current commercial
  truth), its revision (proposed and reviewed) and the assignment (frozen at
  acceptance) — the same three places `default_supply_mode` already lives, because
  it is the same kind of fact. NULL means undeclared and there is no SQL DEFAULT.
  Nothing is backfilled. `made_to_order → direct_cooperative` is refused
  explicitly, as is any inference from stock (ADR-260 carried forward).
- **Consequences.** A commercial change can never restate what a past assignment
  meant, because the snapshot is taken from the same offer array the policy
  judged and is never updated afterwards. The field had to join
  `OfferTermsFingerprint` — outside it, two concurrent revisions could each change
  the mode while the stale-base guard reported agreement — which forced the
  fingerprint to V2 so pre- and post-D6.1 hashes cannot compare equal. The cost is
  a fourth mode vocabulary for readers to keep straight; the alternative was one
  vocabulary answering two questions, which is the defect that made this phase
  necessary. Declaring a mode remains an expectation and never evidence: P17-D4
  still answers that no cooperative has executed anything.

### ADR-265 — A dispatch is a declaration, and it writes no stock

- **Date.** 2026-08-20 (P17-D7). **Status.** **accepted.**
- **Context.** A cooperative must be able to say "I have sent these goods to
  TWIZA". The obvious implementation records that as inventory somewhere, since
  the units exist and are moving.
- **Decision.** A dispatch writes one shipment document and one item, and no
  batch or stock movement whatsoever. Goods that have left a cooperative and not
  yet been counted at TWIZA are not TWIZA's stock; the document IS the evidence
  of the in-transit state. The declaration enters EXPECTED rather than IN_TRANSIT
  or ARRIVED, because a sender cannot witness a carrier event and must never be
  able to decide that TWIZA has received something. Who declared it is recorded
  in the SSP audit trail rather than on the shipment: the document names the
  cooperative (supply provenance), the trail names the person (recorder).
- **Consequences.** No schema change was needed — `created_by_employee` was
  already nullable, and a NULL employee now means the cooperative declared it.
  In-transit quantity is derivable from the documents rather than stored, so no
  second inventory balance appears. The cost is that "how much is on its way" is
  a query over shipments rather than a column; the benefit is that it cannot
  drift from the documents that justify it.

### ADR-266 — Every door into the ledger is authorized, not just the first one

- **Date.** 2026-08-20 (P17-D7). **Status.** **accepted.**
- **Context.** P17-D6 authorized `ReceivingSessionService::start()` and stopped
  there. `ReceivingCommitService::commit()` — which creates the batch and writes
  RECEIPT_IN — validated only that an EMPLOYEE actor carried an id, so any
  employee could commit any session at any sales point, and a non-employee actor
  skipped the id check entirely because the guard used `&&`.
- **Decision.** Authorization belongs at every boundary that writes governed
  evidence, not at the boundary that happens to come first in the workflow. The
  commit path now refuses non-employee actors outright and authorizes the
  employee for OPERATION_RECEIVE_COMPLETE at the point read from the session row,
  before the transaction opens. A diagnostic asserts all four properties from the
  shipped source.
- **Consequences.** Every future write path into the ledger must ask the same
  question, and `dispatch_commit_unauthorized` will notice if one stops asking.
  The general lesson is worth more than the fix: gating the entrance to a
  workflow is not gating the workflow, and the step that creates the irreversible
  evidence is the one most worth guarding — it was the one left open for a whole
  phase, and every test still passed.

### ADR-267 — Dispatch authority is a role AND a capability, and the role is operational

- **Date.** 2026-08-21 (P17-D8.3). **Status.** **accepted.** Supersedes the
  owner-only reading recorded in P17-D7.1.
- **Context.** P17-D7.1 gave `ts_stock_shipment:create` to the OWNER role alone,
  by analogy with the rest of the SSP matrix: elsewhere the operator prepares and
  the owner commits, because SUBMIT on a revision or a proposal speaks to TWIZA
  on the cooperative's behalf. P17-D8.2 then activated the capability for the
  pilot and found the analogy had a cost — the cooperative's only member holds
  the OPERATOR role, so nobody could dispatch at all.
- **Decision.** Both roles may declare a dispatch. A revision is a negotiating
  position; loading a van is not. Dispatch is the daily logistics work the
  operator role exists to do, and requiring an owner to sign for it means the
  person holding the boxes cannot say they sent them. Authority stays
  two-dimensional: the ROLE permits the action, and TWIZA's per-cooperative
  `ts_stock_shipment:create` capability — off by default, delegable, revocable
  without a release — decides whether this cooperative may do it at all.
- **Consequences.** The governance did not weaken, it moved dimension: an
  operator whose cooperative has not been enabled is refused exactly as before,
  and the service still asks `CapabilityResolver::may()`, a conjunction of
  capability, membership, governance status, role and row ownership. Nothing
  else widened — SUBMIT and WITHDRAW on revisions and proposals remain
  owner-only, dispatch gained CREATE and not EDIT, and a test now guards that
  boundary so a future convenience cannot quietly ride along. The cost is that
  the matrix no longer has one uniform shape; the benefit is that each row
  reflects what the action actually is.

### ADR-268 — A verifier must not exercise a refusal that a later phase can grant

- **Date.** 2026-08-21 (P17-D8.3). **Status.** **accepted.**
- **Context.** Live verifiers were written to prove refusals: "the capability is
  off, so declare() refuses", "this employee is unauthorized, so the point view
  refuses". Each assertion was true when written. Then P17-D8.2 granted the
  capability and P17-D8.3 let operators dispatch — and both suites silently
  became success paths, creating real shipment rows in production. A third
  verifier revoked a genuine sales-point authorization, because its fixture
  grant-and-revoke cycle picked the same employee and point that had just been
  authorised for real; the audit trail records "P17-D6 live verification" as the
  reason somebody lost access.
- **Decision.** A live verifier may not call a write path whose permission is
  administratively grantable. It asks the read predicate — `mayDeclare()`,
  `isAuthorized()` — and leaves the write path to the unit suite, where a
  doubled database cannot reach production. Where a fixture must grant
  something, it selects an actor that provably holds no live grant, and refuses
  to run rather than borrow a real one.
- **Consequences.** The live suites prove less per run and are safe to run at
  any time, which is the trade that matters for a production store — a
  verification tool that damages the thing it verifies is worse than no tool.
  Behavioural coverage of the write paths moves to the unit suite. Three
  incidents produced this rule and all three are recorded in the phase
  documents; the pattern is that permissions are exactly what later phases
  widen, so any assertion resting on a refusal has a shelf life.

### ADR-269 — Feature admissibility is derived from measurement, never declared

- **Date.** 2026-08-21 (P17-E0). **Status.** **accepted.**
- **Context.** P17-E0 had to decide which inputs a Solidarity Allocation Policy
  V1 may consume. The obvious design gives each registered feature a flag —
  `'admissible' => true` — set by whoever adds it. The failure mode is
  immediate and undetectable: the first feature somebody wants badly enough
  gets the flag, and the registry documents an intention rather than a
  capability. The module already contains a worked example of how this goes
  wrong. `Simulation\NaiveBestPerformancePolicy` ranks sellers on execution
  performance and runs perfectly, because `SimSeller` carries a field named
  `$syntheticRating`. Nothing structural distinguishes that from a production
  policy, and measured on this installation the production equivalent cannot be
  computed at all.
- **Decision.** A registry entry names the governed fact it rests on and
  carries no verdict of its own — no `admissible`, no `verdict`, no `refused`
  key, and a test asserts the ABSENCE of all three. `FeatureAdmissibility`
  resolves the verdict from `SellerFactCatalogue`, which is maintained by the
  measurement phase and knows nothing about allocation. A feature whose fact
  the catalogue refuses is refused, and its reason is read through verbatim
  rather than restated, so the two can never drift apart.
- **Consequences.** Seven of seventeen registered features are refused for V1,
  and every one of them is a performance or reputation signal: acceptance,
  reliability, dispatch speed, delivery speed, fault rate, realised turnover,
  customer rating. That is the finding of the phase rather than a gap in it — a
  V1 that ranks on performance is not buildable here and would have to invent
  the numbers it claimed to measure. The refusals are computed, so they will
  lift on the day the underlying facts become measurable and not one commit
  earlier. What survives is not nothing: turn-taking, value share and
  being-passed-over are all measurable today, because each counts what the
  PLATFORM did rather than what a cooperative achieved.

### ADR-270 — Unknown demands abstention; abstention never removes candidacy

- **Date.** 2026-08-21 (P17-E0). **Status.** **accepted.**
- **Context.** A two-valued gate — usable or not — forces one of two bad
  handlings onto every unmeasured value: invent a default, or throw the feature
  away. Both are wrong for the one fact that carries a number on this
  installation. `seller_region_known` is governed as "absence means UNKNOWN",
  and a proximity feature that scored an unknown region as zero would penalise
  a cooperative for an incomplete profile while calling the result proximity.
  Discarding proximity entirely would throw away the only measurement there is.
- **Decision.** Three verdicts. Where the catalogue governs absence as a
  meaningful ZERO the feature reads it directly, because a cooperative with no
  allocations genuinely has zero allocations — the number is small, not
  missing. Where absence means UNKNOWN the feature is usable but must ABSTAIN:
  that cooperative is left out of that one comparison. `mayDefaultAMissingValue()`
  is false with no override anywhere, and — the part that matters —
  `abstentionExcludesFromCandidacy()` is false, so abstaining on one signal
  never drops a cooperative from the allocation.
- **Consequences.** `requiresAbstention()` is deliberately a separate question
  from `isUsable()`. A caller that only ever asks whether it may use a feature
  will substitute a default for the missing value and reintroduce exactly the
  defect the middle verdict exists to prevent, so the API makes the second
  question unavoidable rather than available. A hard constraint may never
  abstain — "we do not know whether this cooperative may serve" has no safe
  reading but refusal, and encoding that would let a missing profile field
  become a silent commercial exclusion — so it is reported as a defect instead.

### ADR-271 — A diagnostic needle short enough to live inside English must be anchored

- **Date.** 2026-08-21 (P17-E0). **Status.** **accepted.**
- **Context.** `decision_reason_implies_party` looks for a cancellation reason
  and a party name inside one statement, which is the right shape: both names
  in the same file is not proof, both in the same statement is. But the reason
  `other` is five letters and lives inside the word "another". A new file
  describing stock "reserved for another customer" was reported as mapping a
  cancellation reason onto a responsible party. The check was correct in
  intent, wrong in fact, and would have fired again for any future author who
  wrote an ordinary English sentence.
- **Decision.** The reason is anchored at word boundaries. This is a
  strengthening, not a loosening: a genuine mapping writes the reason as a
  quoted code, which carries boundaries on both sides. The fix was proven both
  ways — a mutation restoring the English phrase now SURVIVES, and a mutation
  introducing a real `'other' => 'customer'` mapping is still CAUGHT. Only the
  pair proves anything; the first alone is equally consistent with a check that
  can no longer fire at all.
- **Consequences.** A related limitation was found and deliberately left alone:
  the scan is case-sensitive and searches for reason VALUES, so a mapping
  written with class constants (`CancellationReason::OTHER`) would not be
  caught today. Widening it belongs to the phase that owns those checks, and
  reporting it is more useful than a silent broadening that could cascade
  findings across the module. It is listed among the returned owner items.

### ADR-272 — Fairness is exposure-normalised, and the formula has a bootstrap limit

- **Date.** 2026-08-21 (P17-E1). **Status.** **accepted.**
- **Context.** Owner decision E-A set allocation-count deficit as the primary
  V1 rule, "measured relative to actual eligible opportunities". Four
  formulations were implemented and compared rather than one being assumed.
  The case that separates them: cooperative A has 1 allocation from 2 chances,
  B has 5 from 100. Raw count calls A disadvantaged, and a policy built on it
  would keep handing orders to a cooperative that already wins half of
  everything it is considered for. All three exposure-aware forms call B
  disadvantaged.
- **Decision.** `EXPECTED_SHORTFALL` — expected allocations at the pool's own
  realised rate, minus actual — is recommended for shadow V1. It is stated in
  ASSIGNMENTS OWED, which is a sentence a cooperative can be told; it does not
  divide by zero, unlike the rate form, whose every workaround is a policy
  decision smuggled into a division; and it gives a cooperative with no
  exposure a deficit of exactly zero, so nobody acquires a claim merely by
  registering.
- **Consequences.** A limit was found by measurement and is documented rather
  than patched: at bootstrap, when the pool has made no allocations at all,
  the realised rate is zero and every deficit is zero — including for a
  cooperative eligible fifty times and chosen none. That is why owner decision
  E-C's cold-start tier is a SEPARATE stage running before fairness, not a
  special case inside the formula. `SHARE_GAP` does separate those two cases at
  bootstrap, and choosing between them is returned to the owner as E3 rather
  than settled here. Two further findings follow: raw Gini reports an
  exposure-normalised policy as LESS equal, because it counts allocations
  without asking how often each cooperative was in the running; and on a
  uniform world V1 is metric-for-metric identical to round robin, so the
  machinery earns its place only where cooperatives differ.

### ADR-273 — Unknown geography abstains, and that choice has a measured price

- **Date.** 2026-08-21 (P17-E1). **Status.** **accepted.**
- **Context.** Owner decision E-D: unknown geography must never mean remote,
  different region, zero locality or ineligible, and the candidate remains
  eligible. The conservative implementation is that the locality stage narrows
  to the best-ranked MEASURED candidates plus every abstainer — an abstainer
  earns no rank and no preference, it is simply not removed by a question it
  could not answer.
- **Decision.** Implemented as stated, with abstention decided per
  administrative LEVEL rather than once per candidate, so a pair comparable at
  region level is compared there even when one side has no city. A measured
  "somewhere else" is a rank and sorts last; an abstention is not a rank at all.
- **Consequences.** The price was measured rather than assumed. With two
  sellers the fairness stage alternates and hides everything; with three, the
  probe can see it. Under the approved fairness-first ordering a cooperative
  that withholds its geography gains about one allocation in twenty over one
  that honestly declares a remote address (7 against 6). Under locality-first
  it is decisive: the honest remote seller receives NOTHING (10 / 10 / 0) while
  the withholder is never excluded. So E-D's protection is cheap under the
  approved ordering and expensive under the alternative — which is a second,
  independent argument against locality-first, beyond the fairness cost.
  Production can only compare at REGION level today in any case: the customer
  side resolves city, province and region for 4 of 5 observed opportunities,
  while the seller side has a region and no province and no city.

### ADR-274 — A production diagnostic may inspect the laboratory, never enter it

- **Date.** 2026-08-21 (P17-E1). **Status.** **accepted.**
- **Context.** The P17-E1 diagnostics repository was first written to IMPORT
  the offline policy and run it, because a behavioural check is stronger than
  a source scan: it can prove the tie-break really is order-independent rather
  than merely that it contains a hash. The module's own P17-C firewall
  (`simulation_reachable_from_production`) rejected it on the first run.
- **Decision.** The firewall was upheld and the repository rewritten to
  inspect source only. It was right for two independent reasons, and the
  second is the one that would have hurt: diagnostics run in the BACK OFFICE,
  `SimulationGuard` refuses any non-CLI context, so every behavioural check
  would have thrown a RuntimeException on the very screen it was meant to
  reassure. The first reason stands alone anyway — a production class that
  imports the laboratory is the dependency the firewall exists to forbid,
  whatever its motive.
- **Consequences.** Behavioural assertions moved to the CLI test suite, where
  they can actually run, and the diagnostics keep ten source-shaped checks.
  Two of those are deliberately structural rather than textual: the tie-break
  check requires a digest AND the absence of the shapes that return "whatever
  came first", because an implementation can hash diligently and hand back
  `$candidates[0]` two lines later; and the omitted-check detector derives
  helper-versus-check from whether a method is called anywhere but `runAll()`,
  so a new helper never has to be added to an exemption list somebody would
  forget. The second CLI runner was added to the firewall's exemption list by
  exact filename rather than by pattern, so a third has to be a decision.

### ADR-275 — Product taxation is PrestaShop's; the marketplace consumes it, never creates it

- **Date.** 2026-08-27. **Status.** **accepted.** **Owner decision.**
- **Extends** ADR-224, which delegated customer-facing pricing and tax
  calculation to native PrestaShop. ADR-224 settled the *arithmetic*; this
  settles the *responsibility*, and closes a question that had been reopening
  itself as a roadmap blocker.
- **Context.** Successive audits recorded catalogue tax configuration as a
  blocker "blocking anything computing money". Re-measured on 2026-08-27 the
  catalogue had grown roughly thirteen-fold and the figure quoted everywhere
  was stale: not "16 of 16 active products on a US demo group" but **887 of
  910 active products carrying no tax rule group at all, and 23 on
  `US-DC Rate (6%)`**. More importantly, the classification was wrong in kind.
  Whether a merchant's products carry a tax rule group is a PrestaShop
  catalogue decision belonging to the merchant and their accountant. It is not
  a marketplace question, and treating it as one had put an item on the
  allocation critical path that allocation never touched.
- **Decision.** Product taxation is governed **entirely** by native PrestaShop:
  tax rule groups, tax rules, customer/address resolution, cart and order
  computation, and the standard order financial model. `twizasolidarity` must
  not introduce a parallel tax engine, define marketplace tax rates, infer or
  fabricate a missing tax group, repair tax configuration automatically,
  override PrestaShop's calculation, duplicate tax amounts, or make allocation
  depend on tax configuration in any way. **The absence of a tax rule group is
  never an allocation eligibility condition and never blocks the allocation
  roadmap.**
- **The module already complied, which is why this ratifies rather than
  changes.** Measured before recording: `TaxCalculator`, `TaxManager` and
  `getTaxes` appear in **zero** files; `Domain/Availability`, `Domain/Policy`
  and `Simulation/V1` contain **zero** tax references; `id_tax_rules_group`
  sits in `OfferRevisionValidator`'s **forbidden-fields** list, so a
  cooperative's revision naming it is refused; both tax diagnostics are
  `SEVERITY_WARNING` and `'blocking' => false`; and `SellerFactCatalogue`
  states in its own words that "PrestaShop's stored per-line values are
  authoritative. No tax is recomputed here and no second tax engine exists."
- **Consequences.** Tax leaves the blocker registers and the critical path. The
  remaining-engineering counts to shadow-ready, controlled pilot and
  production-ready are **unchanged at 2 / 4 / 5**, because tax never appeared
  in the dependency graph — the audit that produced those numbers had already
  shown it sitting outside them.

  One distinction is preserved deliberately, because collapsing it would swap
  one error for another. A genuinely invalid financial state on an **actual
  order** remains an operational matter worth surfacing if it is ever found.
  What is closed is the **catalogue** question: products lacking a tax rule
  group is merchant configuration, and no future phase should reopen it absent
  a demonstrated integration defect between this module and PrestaShop
  taxation.

### ADR-276 — Solidarity Allocation Policy V1 parameters are approved and frozen

- **Date.** 2026-08-27. **Status.** **accepted.** **Owner decision.**
- **Context.** P17-E1 returned eight parameter questions with quantified
  recommendations and left them pending. Pending parameters are the state in
  which a policy quietly acquires its defaults from whoever writes the next
  phase, so they are closed here before P17-E2 begins.
- **Decision.** The V1 policy is approved as:

  | | Decision | Approved |
  |---|---|---|
  | E1 | stage ordering | **fairness-first** |
  | E2 | cold-start exposure threshold | **1** |
  | E3 | primary fairness deficit | **`expected_shortfall`** |
  | E3b | `share_gap` | **diagnostic/baseline only — never a V1 driver** |
  | E4 | declared lead time | **excluded from the V1 decision** |
  | E5 | capacity margin beyond hard eligibility | **excluded** |
  | E6 | tie-break | **deterministic — approved** |
  | E7 | fairness window | **lifetime cumulative** |
  | E8 | stochasticity | **deferred** |

- **Verified against the implementation before recording.** All nine already
  match the shipped defaults: `locality_before_fairness=false`,
  `cold_start_threshold=1`, `deficit_formula=expected_shortfall`,
  `use_lead_time=false`, `use_capacity_margin=false`, `sha256` tie-break,
  `fairnessWindow` defaulting to null (lifetime), `share_gap` available but not
  recommended, and no randomness in the policy. The approval and the code do
  not disagree on any point.

  The parameter set has a fingerprint: **`solidarity-v1-offline-1/1743361d8a95`**.
  `identity()` folds the parameters into it, so a later result claiming this
  identity provably ran under these decisions, and any change to a threshold or
  an ordering produces a different one (§21 of the E1 brief).

- **Consequences.** E1–E8 leave the pending register. The two questions that
  needed real judgement rather than assent are settled: bootstrap behaviour
  comes from the **cold-start tier** rather than from `share_gap` inside the
  formula, and V1 proceeds despite being metric-for-metric identical to round
  robin on a uniform world — because that identity is a property of a
  single-seller marketplace, not of the design.

  **This does not switch anything on.** `SolidarityAllocationPolicyV1`
  continues to report `isOperational()` false, `mayAssignSeller()` false and
  `hasWeights()` false, and `TS_ALLOCATION_SHADOW_POLICIES` remains 0.

### ADR-277 — ONBOARD-1 gates P17-E3's meaning, not P17-E2's correctness

- **Date.** 2026-08-27. **Status.** **accepted.** **Owner clarification.**
- **Context.** Successive reports, including this assistant's, listed "a second
  cooperative" as a precondition for P17-E2. That conflated two different
  things and would have delayed buildable work behind an onboarding event.
- **Decision.** **P17-E2 does not depend on ONBOARD-1.** Candidate
  materialisation and production fact loading must be **correct for 0, 1 and N
  candidates**, and all three cases are testable today: zero is the state of
  all seven observed opportunities, one is the current cooperative, and N is
  reachable with synthetic fixtures in the existing offline harness.

  **ONBOARD-1 is a DATA-MATURITY prerequisite for P17-E3** — shadow
  observation and calibration need natural multi-candidate opportunities before
  their output means anything. A shadow run over a single candidate records a
  foregone conclusion.
- **Consequences.** The critical path shortens: E2 may begin once E1–E8 are
  settled (ADR-276), which they now are. The backup cron registration remains
  an **operational safety action to complete as soon as possible**, and is
  explicitly **not** part of E2's business logic — it gates neither the design
  nor the code.

### ADR-278 — The policy input snapshot is namespace-neutral; E3 adapts it

- **Date.** 2026-08-27 (P17-E2). **Status.** **accepted.**
- **Context.** P17-E2 must hand P17-E3 everything Solidarity V1 needs. The
  obvious design builds `Simulation\V1\AllocationCandidate` objects directly,
  since that is what the policy consumes. Production code cannot: the P17-C
  firewall forbids anything under `src/` or `controllers/` from naming the
  `Simulation\` namespace, and the reason is not stylistic — `SimulationGuard`
  refuses to run outside the CLI, so a request-path class importing it would
  throw. ADR-274 already paid for this lesson once, when a diagnostics
  repository imported the laboratory and had to be rewritten.
- **Decision.** E2 produces a **namespace-neutral** snapshot in
  `Domain\Allocation` — `OpportunityInput` and `CandidateSnapshot`, carrying
  `Domain\Facts\MeasuredValue`. P17-E3, which owns orchestration and runs off
  the request path, adapts it to whatever the policy consumes. Duplicating the
  policy's own input types into production would have been the alternative, and
  the two would have drifted the first time either changed.
- **Consequences.** E2 and E3 stay distinct, which the brief required
  explicitly. The snapshot is also stricter than the types it feeds:
  `CandidateSnapshot::factValue()` throws for an unmeasured fact, where
  `MeasuredValue::value()` returns null. That difference is deliberate — null
  in PHP arithmetic is zero, so an unobserved allocation count would silently
  become a measured zero one line later, which is the `?? 0` defect this module
  has spent three phases refusing.

### ADR-279 — The approved policy is domain code, not laboratory code

**Accepted, P17-E4, 2026-09-04.**

`SolidarityV1Policy` and its seven pure collaborators move from
`Simulation\V1` to `Domain\Policy\V1`. The `SimulationGuard` call inside
`choose()` is removed.

**Why.** P17-E4 needs an operational allocator to run the approved policy,
and two things made that impossible: the guard refuses outside the CLI, and
the P17-C firewall forbids anything under `src/` or `controllers/` from
naming `Simulation\` — with no allowlist, deliberately.

The available alternative was an exemption in the firewall at exactly the
point it matters most: operational code. That would have hollowed out the
rule where it does the most work.

V1 was always the approved policy. It lived in the laboratory because that is
where it was written, not because it belonged there. The eight promoted
classes have zero database access, zero Context and zero randomness — they
were already domain-shaped.

**What is preserved.** The identity is `VERSION` plus a hash of the
parameters, so it does not know what namespace it lives in:
`solidarity-v1-offline-1/1743361d8a95`, verified before and after the move.
Nothing about the policy's semantics changed.

**What is lost.** The guard inside `choose()` was redundancy, not coverage:
every offline caller — `ShadowRunner`, `SimulationRun`, `BaselinePolicy` and
both CLIs — already asserts it at its own entry.

**What tightened.** `SimulationPolicyIntegrityRepository` now polices both
directories. "The policy writes nothing, reserves nothing, assigns nothing"
matters *more* in `Domain` than in `Simulation`, because the classes are now
reachable from a request path. The split is acyclic — the laboratory depends
on the domain, never the reverse — and that was verified before moving
anything.

### ADR-280 — Sellable is not the same as uncommitted

**Accepted, P17-E4, 2026-09-04.**

Operational availability at commit time is `governed sellable` minus `the
quantity active assignments have already promised`, evaluated with the
cooperative's stock batch rows locked `FOR UPDATE`.

**Why.** Measured, not theorised. Two order lines released at the same
instant against a cooperative holding one unit both committed. Stock stayed
at 1 and no movement was created — nothing was physically oversold — but two
orders were promised to a seller who can serve one.

The unique active-line index cannot help: these are different lines, so both
commits are legal as far as assignment uniqueness goes.

The cause is structural. Allocation creates no stock movement — fulfilment
does (ADR-241) — so a cooperative still reads as holding one unit after it
has been assigned a line, and the next line sees the same unit.

**Why this is not a second reservation system.** It invents no ledger. It
reads the assignment ledger that already exists and the governed sellable
figure E2 already uses, and subtracts one from the other. Reservations remain
what they are: cart-scoped, pre-order, and untouched by allocation.

**Why the lock.** Without it both transactions read "one free" before either
commits, and the subtraction changes nothing. Removing the lock was mutated
and caught: **four of six races double-allocated.** The lock is row-level and
confined to one cooperative's batches.

**Scope.** Only `twiza_stock` is counted. A `direct_cooperative` line is
governed by declared capacity, not by stock TWIZA holds, and judging it
against stock would be inventing a constraint. See ADR-281.

### ADR-281 — Direct-cooperative allocation lacks a commitment ledger, and says so

**Accepted, P17-E4, 2026-09-04.**

`direct_cooperative` allocation is permitted and is **not** judged against
TWIZA-held stock. The missing prerequisite is recorded rather than guessed
at.

**Why.** `twiza_stock` has a governed answer to "can this cooperative still
serve one more?" — sellable minus committed (ADR-280). `direct_cooperative`
does not: its governing constraint is declared production capacity over a
period, and turning that into an operational answer needs a commitment ledger
that counts outstanding assignments against a capacity window. That ledger
does not exist.

**What was rejected.** Judging a direct-cooperative offer against TWIZA stock
— it holds none, so the check would refuse every such allocation for a reason
that is not true. And blocking the path entirely, which would let a missing
model for one execution mode stop the other.

**The prerequisite, stated plainly.** A capacity-commitment ledger:
outstanding active assignments per cooperative per capacity period, compared
against `production_capacity_quantity` / `production_capacity_period`. Until
it exists, direct-cooperative allocation carries no capacity guarantee, and
this ADR is the record that the gap is known rather than overlooked.

### ADR-282 — An operational refusal is recorded outside the transaction it refused

**Accepted, P17-E4, 2026-09-04.**

A committed allocation writes its assignment and its provenance row inside
one transaction. A **refusal** writes its decision row after the rollback,
deliberately outside it.

**Why.** These are opposite requirements and both are load-bearing.

A decision row naming an assignment that was rolled away would record
something that never happened — so the committed pair must be atomic.

A refusal is the evidence that revalidation stopped a stale winner, that the
unique index settled a race, or that the last unit was already spoken for.
Rolling that away with the attempt it describes would hide precisely the
behaviour worth auditing, and would leave an allocator whose safety machinery
is invisible whenever it works.

**Consequence.** Three rolled-back attempts leave three refusal rows and zero
committed rows. Fairness history counts only committed outcomes
(`OperationalOutcome::isCommitted()` — two of fourteen), so no amount of
retrying can inflate a cooperative's record.

### ADR-283 — Rollout is scoped by execution mode, and defaults to the one that was proved

**Accepted, P17-E5, 2026-09-04.**

`TS_ALLOCATION_OPERATIONAL_MODES` gates which `FulfilmentExecutionMode` the
operational allocator may commit. It defaults to `twiza_stock`, and a missing
or malformed value resolves to that default rather than to "all".

**Why.** P17-E4 proved exactly one execution mode end to end: `twiza_stock`
has governed sellable, scarcity measured against already-committed
assignments, a `FOR UPDATE` row lock, and an oversell race that stopped
double-allocating once that lock existed (ADR-280).

`direct_cooperative` has none of that. Its governing constraint is declared
capacity over a period, and no ledger counts outstanding assignments against
that window (ADR-281). Allocating under it is not *wrong* — it is
*ungoverned*, and the difference only becomes visible after a cooperative has
accepted more than it can make.

**Why a third key rather than reusing the scope.** The existing scope names
opportunities. This names a *kind* of fulfilment, and the two are answering
different questions: an operator narrowing a pilot to two order lines has not
thereby decided which execution modes are safe.

**Why it narrows on malformed input.** A configuration value is the one place
where a typo can silently grant authority. `''`, `'garbage'`, `'ALL'` and
`'*'` all resolve to the proved mode alone. Widening is possible and requires
naming the mode explicitly, which returns a warning citing ADR-281.

**Not a defect and not a phase.** Restricting rollout is a rollout decision.
`twiza_stock` allocation is unaffected, and module engineering closes with
this limitation recorded rather than resolved.

### ADR-284 — Monitoring reads; natural calibration excludes its own test data

**Accepted, P17-E5, 2026-09-04.**

`OperationalHealthRepository` performs no writes and produces no ranking. The
natural-calibration count excludes opportunities whose candidates include a
fixture cooperative.

**Why the read-only rule is an invariant rather than a habit.** A monitoring
query that created an exposure row, a candidate or a reservation would change
the fairness facts the next allocation is judged against. Looking at the
system must not be an event in it — the same reasoning that produced "no
Heisenberg fairness" in P17-E3, applied to the dashboard instead of the
shadow runner. The class contains no `INSERT`, `UPDATE`, `DELETE`, `REPLACE`
or `TRUNCATE`, and the suite snapshots seven tables before and after building
the full report.

**Why calibration excludes fixtures.** It did not, at first, and it reported
`SUFFICIENT` — because a test had just run and left two synthetic
cooperatives behind. Nothing in the shop had changed. Development fixtures
produce exactly the shape the count was looking for: an opportunity with two
or more eligible candidates.

A module that reports fairness calibration achieved on the strength of its own
test data is worse than one that reports nothing, because the number looks
like evidence.

**Consequence.** Fixture cooperatives are excluded by the established `TEST-`
prefix; natural and synthetic counts are reported separately; and where the
candidate evidence is missing entirely the count reports **none** rather than
risk reporting a fixture as natural. Under-claiming is recoverable.
Over-claiming is not.

### ADR-285 — Load-bearing harnesses live in the repository, under tests/

**Accepted, P17-E5, 2026-09-04.**

The harnesses that prove concurrency, oversell, rollback, kill switch and
scope move into `modules/twizasolidarity/tests/harness/`. Convenience tooling
may remain outside and is recorded there.

**Why they must be in the repository.** The unit suite runs against stubs with
no database. It cannot see a transaction, a row lock, a unique index or two
processes racing — six P17-E4 mutations survived everything it could say. The
proofs that close that gap cannot depend on an undocumented script in
somebody's home directory, or the next developer inherits invariants they
cannot re-check.

**Why under `tests/` and not `cli/`.** They delete business rows to clean up
after themselves, and four structural guards correctly object to that inside
`src/`, `controllers/` or `cli/`. `tests/` is excluded from every one of those
scans **by architecture** — `p3_source_files()` skips it and
`ModuleSourceIndex` is never asked for it — so this costs no exemption and
weakens no guard.

**What was rejected.** Exempting the harnesses by filename, which would have
put a hole in four guards to hold code that is not production code; and
leaving them external, which P17-E4 already flagged as a durability risk.

### ADR-289 — The storefront offers no availability filter, and T09 is refused

- **Date.** 2026-09-26 (WAVE A / A3). **Status.** **accepted.**
- **Context.** The CPS asks for it twice: §11.1 lists « Disponibilité » among
  the general filters, and §15 makes it an acceptance test — **T09: a product
  with stock = 0 must not answer the « Disponible immédiatement » filter.** The
  filter existed: 22 rows of `type = 'availability'` in `layered_category`, four
  of them on active categories, and « Catégories · **Disponibilité** ·
  Sélections · Prix » rendered on the Marketplace page a customer reaches from
  the main menu.
- **Decision.** **Refused, and removed.** Migration 1.38.0 deletes every
  availability filter row; no category offers the facet.
- **Why, and it is not that the filter is hard.** ADR-097 then ADR-126 decided
  this module never writes `stock_available`, and ADR-126 gave the reason in
  full: publishing `free_to_reserve` would make the storefront figure fall when
  somebody starts a checkout and rise again when their reservation expires — *a
  number that moves for reasons nobody can see*. The column is therefore not
  maintained as truth by anybody: the module refuses to write it, and the
  ledger it would be derived from (ADR-086) is never projected into it.
  A filter over that column sorts the catalogue by a figure the shop has
  deliberately chosen not to keep. « En stock » and « Non disponible » are
  offered to the customer as facts, and neither is one.
- **This is a refusal, not an omission.** T09 stays red on purpose. Written down
  because the next reader will otherwise re-open it as an oversight and
  implement it — which is exactly how a shop ends up promising availability it
  cannot honour.
- **What would make it right.** Not a filter: a `sale_out` ledger movement
  feeding a published figure, which ADR-126 already names as the condition.
  Until stock actually leaves the ledger and that leaving is published,
  availability is not something this storefront knows.
- **Alternatives rejected.** (a) Leave the filter and accept it is approximate —
  approximate availability is the one kind a customer treats as a promise.
  (b) Show it only where TWIZA holds real stock: that is four products today,
  and a filter that appears on some categories and not others teaches nothing
  except that the shop is inconsistent. (c) Hide it with CSS — the facet would
  still be in the markup and in the filter URLs.
- **Consequences.** The CPS conformance table records T09 as **refused by
  documented decision** rather than failed. `bin/taxonomy/facets-all.php` never
  adds an availability row, so the refusal survives a re-run of the taxonomy
  scripts. Test 968 keeps the migration and this decision from drifting apart.

### ADR-290 — Partner vocabulary follows what the module can operate, not the org chart

- **Date.** 2026-09-27 (WAVE F / F1). **Status.** **accepted.**
- **Context.** `Profils Twiza.xlsx` names seven partner roles. `PartnerKind`
  knew five values and its own comment explained the gap: the other four —
  référenceur, agrégateur, vendeur exposant, exploitant — are paid by
  **commission**, which `SSP_BOUNDARIES.md` §3 excludes from the financial
  model under a heading that reads **frozen**. The wave F brief asked for all
  four to be added. The owner then deferred the commission model itself
  (« ليس الآن », 2026-09-27), so §3 stands.
- **Decision.** **One of the four was admitted: `aggregator`. The other three
  were not.**
- **Why, and the test is not financial.** The rule `PartnerKind` already stated
  is « vocabulary for a role the module refuses to operate is a value that can
  be stored and never honoured ». Applied honestly, that is a question about
  OPERATION, not about payment:
  - an **aggregator holds an offer, ships a batch and is settled on
    `purchase_price`** like any supplier. Its commission is deferred; its
    supplying is not. And it is the second kind after `reseller` that must name
    a producer it is not — the whole subject of ADR-291;
  - a **`referrer` holds no offer and has no public page.** Introducing
    partners is its entire function and a fixed bonus its entire remuneration,
    so the value would have no reader anywhere in the module;
  - an **`exhibitor` and an `operator` attach to a sales point**, and
    `ts_sales_point` has no operator column. They wait for F4.
- **Alternatives rejected.** (a) Add all four as the brief asked — three would
  be storable and unhonoured, which is the defect the rule exists to prevent,
  and the brief wrote that line assuming F2…F4 would follow. (b) Add none and
  keep five — an aggregator would then supply under `unspecified` or, worse,
  under a producing kind, and the page would call a middleman the maker. That is
  precisely what wave A was for.
- **Consequences.** `all()` is six. `producing()` is unchanged at three.
  `intermediary()` is new and holds two. A test asserts
  `producing ∪ intermediary ∪ {unspecified} == all()`, so **a kind added next
  year lands in neither list and the suite fails** — the classification cannot
  be skipped. Test 901 was updated rather than deleted: it had pinned « five
  kinds » and « no vocabulary for aggregator », and the reason for the change is
  recorded in the test itself. The label « Partenaire agrégateur » shipped with
  its FR and AR translations in the same commit.

### ADR-291 — A partner that declares it does not make the goods must name who does

- **Date.** 2026-09-27 (WAVE F / F1). **Status.** **accepted.**
- **Context.** Three sentences from TWIZA's own partner text. The reseller
  owes: « identifier le véritable producteur » and « ne pas présenter comme
  artisanale une production qui ne l'est pas ». TWIZA owes, on the same row:
  « ne pas attribuer au Revendeur la qualité de producteur lorsqu'il ne l'est
  pas ». Wave A answered the third — a reseller's page no longer reads
  « Coopérative partenaire » — and answered neither of the first two. **A
  neutral label is not a producer's name.**
- **Decision.** Two rules, both enforced, both stored in
  `ts_partner_kind_rule` with an `enforcement` dial, both seeded at `block`:
  1. **`requires_actual_producer`** — an offer from a kind in
     `PartnerKind::intermediary()` cannot reach `status = approved` until
     `actual_producer_name` or `actual_producer_partner_id` is set.
  2. **`forbids_unbacked_maker_claim`** — a badge whose catalogue row carries
     `asserts_maker = 1` cannot be **attested** for a product unless a maker is
     on record. No attestation means no publication, so the claim never shows.
- **Why the scope is `intermediary()` and not `!makesWhatItSells()`.** The
  negation reads better and is **wrong by 297 offers.** `UNSPECIFIED` also
  makes nothing as far as the table knows — because **nobody has asked**, and 74
  partners holding 297 offers sit there (measured 2026-09-27). Demanding a
  producer's name from them would answer an unknown with an accusation. A
  reseller and an aggregator are different: each is a POSITIVE declaration that
  somebody else made the goods, and that declaration is what creates the duty.
- **Why only `approved`.** Draft, pending review, suspended and archived all
  say « this is not on sale ». Gating an archive would trap the exact rows an
  employee is trying to take down.
- **Why it is a disclosure rule and not a detection rule.** Nothing inspects a
  product, a photo or a price to guess whether something was really handmade. It
  cannot, and code pretending to would be a worse lie than the one it replaces.
  **An undeclared maker is not proof of fraud; it is a page TWIZA is not
  entitled to put a maker's word on.**
- **Why the declaration is governance-only.** Both columns are listed in
  `ProfileFieldPolicy::governanceFields()` explicitly, not left to the
  fail-closed default. A declaration its own declarer could write is a
  self-certification, and the whole value of the column is that it backs a
  sentence the SHOP prints.
- **Why a table rather than constants.** Both rules ship at `block`, so
  constants would behave identically today. What a constant cannot do is arrive
  as `warn`: the next rule will land on data that already fails it, and easing
  it in must be a decision somebody takes in a screen rather than a release
  somebody ships. A **missing row answers `block`** — fail closed — so a seed
  that failed refuses the first approval instead of quietly publishing an
  unbacked claim.
- **Measured before it was seeded, which is why `block` was safe.** One
  reseller (Changuiti Market, CM-0123) with five approved offers; no aggregator
  yet; « Fait main » is the only maker-asserting badge, it became a CLAIM in
  1.39.0, it carries 40 assignments, and **both attestations in the table are
  withdrawn** — so zero are published. Both rules therefore refuse only what
  comes next, and nothing on the storefront changed.
- **Consequences.** Schema 40: `ts_partner_kind_rule`,
  `ts_cooperative.actual_producer_name`, `.actual_producer_partner_id`,
  `ts_badge.asserts_maker`. One gate class, `ProducerDisclosureGate`, asked by
  **both** offer write paths and by `BadgeAttestationService::refuseApproval()`
  — a copy of the rule in each would be a copy somebody forgets, the lesson
  `BadgePublication` records. **32 of the 40 « Fait main » assignments sit on
  products with no active offer at all** (safran, dattes, cumin, henné,
  couscous) and are refused attestation by the null branch; they overlap the 19
  implausible rows already ⛔ with the owner from A5b. Fifteen mutations were
  run against the guards.

### ADR-292…299 — reserved for the deferred commission model

- **Date.** 2026-09-27. **Status.** **proposed, not accepted.**
- `docs/PARTNER_PROFILES_DESIGN.md` §10 proposes eight decisions for the
  commission engine. The owner deferred that engine, so the numbers are
  **reserved and unused** rather than renumbered: a design document already
  circulated should not have its citations shift underneath it, and this
  project has already been bitten once by a wrong ADR citation propagating into
  a brief (see the correction note below).
- Nothing in F1 depends on any of them. §3 of `SSP_BOUNDARIES.md` is unchanged
  and still frozen: no commission column exists in any owned table, and test
  979 asserts that F1's own files contain no commission, accrual, rate or
  bcmath arithmetic at all.

### Correction — two ADR numbers this project has been citing wrongly

- **Date.** 2026-09-26. **Status.** **correction of record, no decision changed.**
- `PROJECT_OVERVIEW.md` §8 shipped on 2026-09-25 with two wrong citations, and
  they were then quoted back into a work brief:
  - « the storefront publishes no availability (ADR-114) » — **ADR-114 is the
    opt-in TWIZA contract and its second enforcement switch**, an unrelated
    decision. The correct references are **ADR-126**, with ADR-086 and ADR-097
    behind it.
  - « prices belong to PrestaShop (ADR-020) » — **ADR-020 freezes acquisition
    cost on `StockBatch`**. The correct reference is **ADR-224**, « Native
    PrestaShop pricing and tax are authoritative; this module owns supply, not
    the customer price ».
- Both corrected in `PROJECT_OVERVIEW.md`. Recorded here rather than silently
  edited, because a wrong citation propagates: it had already reached a brief,
  and ADR-289 was very nearly written as a reference to a decision that says
  nothing about availability.

### ADR-292 — Commission is recorded, never paid by code: §3 unfrozen for recording only

- **Date.** 2026-09-27. **Status.** **accepted** — the owner, D-F0-1 (« نعم »),
  and the eight recommendations of `PARTNER_PROFILES_DESIGN.md` §12 accepted as
  a whole in the same exchange.
- **What is unfrozen.** Only « No commission model » in `SSP_BOUNDARIES.md` §3.
  « No seller balance » and « no withdrawal workflow » stand word for word: the
  amount a partner is owed is the SUM of append-only rows, never a column, and
  payment is recorded by an employee on the settlement statement as before.
- **The model (schema 45, 1.50.0).**
  - `ts_commission_agreement` — terms written only while `draft`; at signature a
    `terms_fingerprint` fingerprints them and `active_scope_key` (UNIQUE) makes two
    signed agreements for the same partner × rule × scope impossible in the
    database. Ending one dates `valid_to` and frees the key; a draft may be
    discarded because it generated nothing.
  - `ts_commission_accrual` — APPEND-ONLY, no `updated_at`. A refund is a new
    `reversal` row pointing at what it reverses, capped at what remains.
    `operation_key` = `trigger:agreement:source` (UNIQUE): a pass run twice
    records nothing twice. The one write after insert is attaching the row to
    the statement that carries it, once.
  - `ts_settlement_statement.commission_amount` — the commission as its own
    category; `net = gross + adjustments + commission`.
  - `ts_cooperative.activated_at` — written once; a suspended partner brought
    back is not a second referral bonus.
- **Three rules** (`CommissionRule`): `fixed_once` (référenceur),
  `pct_of_purchase_received` on ACCEPTED quantity (agrégateur),
  `pct_of_net_sales_collected` on till money minus till refunds (exposant,
  exploitant; a référenceur « qui participe au suivi des ventes » too).
  bcmath at scale 12 then divided to 6; truncation declared, never rounded.
- **The eight sub-decisions, as accepted.**
  2. activated = approved · verified · active · one approved active offer.
  3. sales commission on COUNTER sales only; a digital channel may be signed and
     accrues nothing until its collection is recorded.
  4. an advance is `advance_paid`, a deduction on the next statement.
  5. the producer's floor price already exists (1.44.0).
  6. the operator's target bonus is `operator_bonus`, an amount an employee
     writes with its reason — not a formula.
  7. the aggregator's ORDER DISTRIBUTION stays deferred (the allocator is off);
     its commission on what TWIZA accepts at reception is recorded.
  8. no public page for exposant / exploitant (already in 1.49.0).
  9. a zero purchase price is recorded as a zero-base line and REPORTED on the
     commissions screen, not refused.
- **Not built, deliberately.** Duplicate-referral fingerprints (design §6.4)
  and the per-(point × category) regime table (§4.5): the scope on the
  agreement answers the same question for the points that exist today. Both can
  be added without touching a recorded row.

### ADR-300 — What the seven partner roles share: the news, a conversation with TWIZA, a problem reported

- **Date.** 2026-09-29. **Status.** **accepted** — the owner chose the first three
  shared functions of the partner space (« موافق، ابدأ بالوظائف 1 و2 و3 »).
- **Context.** Profils Twiza.xlsx binds every role to inform TWIZA
  (« signaler toute rupture ou difficulté », « informer TWIZA de tout changement »,
  « répondre des pertes ou dommages ») and binds TWIZA to answer
  (« informer le Référenceur de leur validation ou rejet », « fournir les retours
  utiles »). Until 1.51.0 none of that had a place: the space's own overview said
  « everything else is arranged with your TWIZA contact ».
- **Decision.** Schema 46, three tables, three sections every role sees:
  - `ts_partner_thread` + `ts_partner_thread_message` — ONE conversation model
    for a MESSAGE and a REPORT (a report is a conversation that starts with a
    category, `ReportType::forKind()` per role). Messages are append-only; a
    UNIQUE `client_key` minted per rendered form makes a double click one
    message. The status says whose turn it is (`awaiting_twiza`,
    `awaiting_partner`, `closed`), not who has read what.
  - The NEWS is not stored: it is read from what already happened (a revision
    decided, a proposal answered, a request to supply, a dispatch counted, a
    reply from TWIZA, a referral registered or activated). Only
    `ts_partner_notice_seen` — until when each PERSON read it — is written, in
    its own table because a membership row is never writable from the space.
  - The overview gains « waiting for you / waiting for TWIZA », counted from
    states the module already records.
  - `partner_thread` is the SIXTH writable resource: VIEW and CREATE for both
    roles (no split — reporting a problem is the work of whoever saw it), behind
    two marketplace capabilities on by default, so TWIZA can pause one partner
    through the existing override.
  - TWIZA answers on « مراسلات الشركاء » (AdminTsPartnerMessages): one queue,
    what waits on TWIZA first; answer, close, reopen, or write first.
- **What it does not do.** Nothing is SENT — no mail, SMS or WhatsApp; test 988
  reads the files for it. A reported stockout withdraws no offer and a reported
  loss moves no stock: TWIZA acts through the screens that own those facts. The
  partner sees « TWIZA », never the employee who answered.

### ADR-301 — The partner's own profile (bank details stored, reviewed), TWIZA's documents, and the activity log; members see each other

- **Date.** 2026-09-29. **Status.** **accepted** — the owner chose functions 6, 7
  and 8 of the shared space (« ابدأ بالوظائف 6 و7 و8 ») and answered two
  questions that touched recorded boundaries:
  1. **Bank details are STORED** (« Store it, subject to review »). This AMENDS
     ADR-161 for one thing only: `ts_cooperative.bank_holder / bank_name /
     bank_rib`, where TWIZA pays a partner. They are REVIEWED fields
     (`ProfileFieldPolicy`): an owner proposes, an employee checks the value
     against the bank document on « ملفات الشركاء للمراجعة » and approves or
     rejects with a reason. The partner's space shows the number masked (last
     four digits); the review screen shows it whole. ADR-161 otherwise stands
     word for word: nothing reads these columns to move money, no bank is
     called, the settlement tables still carry no account number (tests 440,
     441), and a payment is still recorded by hand.
  2. **Members of one partner see each other's names** (« Show the names ») —
     in the team section, the activity log and the conversations. TWIZA is
     still « TWIZA », never an employee's name.
- **Decision.** Schema 47. Sections `profile`, `documents`, `activity` for every
  role; `team` lists names and links to PrestaShop's own password page.
  - Profile: the contact form applies (self-service); the legal-and-bank form
    proposes; SSP-2B's change requests finally have an employee side
    (`ProfileChangeReviewService`). A conflict-of-interest declaration
    (Profils Twiza.xlsx asks it of the référenceur; open to all) is
    append-only in `ts_partner_declaration`.
  - Documents: `ts_partner_document`, for all, one role, or one partner (its
    OWNERS — `COOPERATIVE_DOCUMENT` has been owner-only since SSP-1). Files are
    type-checked by content, ≤ 10 MB, stored under `var/` (refused by the web
    server, twice) with random names, and handed out only by the space
    controller after `PartnerDocumentRules::mayRead()`, always as an
    attachment. Withdrawn, never deleted. Every download is audited.
  - Activity: read from the SSP audit trail (page views left out); every audit
    action now has a label.
- **Nothing is sent.** No mail announces a document, a decision or a change.

### ADR-302 — SSP-7 opens: a partner reads its agreement, and an owner its decided statements

- **Date.** 2026-09-29. **Status.** **accepted** — the owner: « ابدأ بالوظيفتين 4 و5 »,
  after being told these are the two functions that show a partner its money.
- **The gate, both halves.** SSP_BOUNDARIES §6 held SSP-7 on (1) a correct
  tax configuration and (2) explicit governance. (1) ADR-209's own clearing
  test is met: every active product carries « MA Zero Rate (0%) », no US
  group remains, `offer_product_tax_quality_warning` is zero. The 0 % rate is
  deliberate and TEMPORARY (owner, 2026-09-08); statements are built on the
  purchase price frozen on each batch, which that switch does not rewrite.
  (2) The owner's instruction above is the governance.
- **Decision.**
  - `agreement` (every member): how the role is paid, in the words of Profils
    Twiza.xlsx (`RemunerationModel`), the SIGNED commission terms — current
    and ended, never a draft — and, for a supplier, the count of approved
    offers whose prices are its purchase terms.
  - `settlements` (OWNERS — `SETTLEMENT` has been owner-only since SSP-1): the
    DECIDED statements only (approved, disputed, locked, archived), each with
    its goods (product, quantity, frozen unit price — no order number, no
    buyer), its commission lines, its adjustments, and the payments recorded
    (never their internal notes); and the commission recorded but not yet on
    a statement. Sums are SQL on DECIMAL; the page only formats.
- **What it does not do.** No dispute button, no request for payment, no
  balance, no withdrawal: a question about a statement is a message
  (ADR-300). Nothing pays and nothing is sent; ADR-161 stands except as
  ADR-301 amended it. `returns` stays closed.

### ADR-303 — Demonstration partners: `active` means « may work », the marker means « never public »

- **Date.** 2026-09-30. **Status.** **accepted** — the owner: « لا بأس أن تكون
  هناك معطيات ديمو كي نختبر كل الوظائف مع كل الأدوار », then, asked how to
  open the supplier roles, « فلتر ديمو ثم التفعيل ».
- **Context.** Wave A7 hid the demo suppliers with `active = 0` (test 972).
  The partner space opens only for an active partner, so the production-unit,
  artisan, aggregator and reseller spaces could not be tried at all.
- **Decision.** Every storefront read of a partner also refuses the demo
  marker (`PublicVisibility::notDemoSql`, `external_source = TWIZA-DEMO-2026`):
  the directory and the partner page, its related partners, the supplier named
  on a product, the public figures, the nearby offers and the kiosk
  catalogue. With that in place the demo partners are switched on, by the
  seeder only, and each role gets demo rows for every shared function.
- **What it does not change.** Test 972's two `active = 1` filters stay;
  hiding is now two independent locks, not one. No real partner is touched,
  nothing is sent, no storefront order is placed.

### ADR-304 — A proposal names who makes the product, when its partner does not

- **Date.** 2026-09-30. **Status.** **accepted** — the owner: « أضف خانة « من صنعه؟ » في استمارة الاقتراح ».
- **Context.** The maker was recorded once per partner (`ts_cooperative.actual_producer_name`,
  F6), which cannot name the two workshops one revendeur buys from, and a
  revendeur's or agrégateur's proposal said nothing about who makes the product.
- **Decision.** Schema 48: `ts_product_proposal.proposed_maker_name` (VARCHAR 160, NULL).
  Asked only of `PartnerKind::intermediary()`; REQUIRED when such a partner
  submits (a draft may still be finding the name); emptied by the service for
  every other partner, whatever was posted. The reviewing employee reads it.
- **What it does not do.** It does not write `actual_producer_name`, and the
  offer an approved proposal seeds is still gated by `ProducerDisclosureGate`
  on the partner-level name. Carrying the maker onto the offer is a separate
  decision.

### ADR-305 — A référenceur sends a producer's file; TWIZA's acceptance is what records the referral

- **Date.** 2026-09-30. **Status.** **accepted** — the owner: « ابدأ بالمُحيل: إرسال ملف منتِج جديد ».
- **Context.** Profils Twiza.xlsx binds the référenceur to « transmettre un dossier
  exploitable », « éviter les doublons », « obtenir leur accord de mise en relation »
  and « ne promettre ni référencement ni commande », and TWIZA to « informer le
  Référenceur de leur validation ou rejet ». Until now the référenceur could only
  read the partners TWIZA had linked to it.
- **Decision.** Schema 49, `ts_referral_submission`; `partner_referral` is the
  SEVENTH writable resource (VIEW, CREATE, WITHDRAW for owner and operator; no
  EDIT). A file holds the producer's name, kind (artisan, production unit or
  association), craft, locality and a Moroccan phone, and two required
  confirmations (consent; no promise), recorded with their time. The phone and
  the name-in-its-place flag a probable duplicate for the EMPLOYEE (screen
  « ملفات المُحيلين », AdminTsReferrals); the référenceur only reads « may already
  be known ». The same référenceur sending the same phone while it is open is
  refused. An employee starts the study, then accepts by naming the partner the
  file became — only an artisan, production unit or association, and not one
  already referred by another référenceur — which calls `setReferrer`; or
  declines with a reason, or marks it already known. The référenceur reads the
  status and the reason in its space; nothing is sent.
- **What it does not do.** Sending a file creates no partner and records no
  referral; the bonus still accrues only when the linked partner is activated
  (ADR-292). No producer is contacted by the system.

### ADR-306 — A supplier answers a supply request; an employee writes the answer onto the assignment

- **Date.** 2026-09-30. **Status.** **accepted** — the owner, asked how to answer with
  SSP-6 still closed: « ردّ يطبّقه موظّف ».
- **Context.** Profils Twiza.xlsx binds the artisan and the production unit to
  « accepter ou refuser rapidement les commandes ». `AssignmentStatus` has
  declared `accepted` and `declined` since P17-D0 and nothing produced them;
  SSP_AUTHORIZATION defers a partner's operational actions on orders to SSP-6,
  whose gate (order-contract proof, a real order chain) is not cleared.
- **Decision.** Schema 50, `ts_assignment_response`; `supply_response` is the
  EIGHTH writable resource (VIEW, CREATE; no EDIT — a later answer replaces an
  earlier one until applied). In « ما طلبت منكم تويزا توريده » a supplier answers
  each request still `assigned`: I will supply it · by another date (after today,
  within six months) · I cannot, and why (out of stock, no capacity, material
  missing, terms no longer work, other + a word). The line is named by the
  assignment's fingerprint. The order page's assignment panel shows the latest
  answer, and ONE button records it: accepted, or declined — which releases
  the line for another assignment. The partner reads « recorded by TWIZA ».
- **What it does not do.** The partner never writes the assignment; SSP-6
  stays closed. Nothing is sent. No reliability score is computed from the
  answers; they are evidence for a person.
- **Also (same day).** « What TWIZA found on receipt » in the dispatches section:
  counts and findings of each committed receiving, in the supplier's words,
  scoped by the shipment's owner, without internal notes (test 999).

### ADR-307 — A showroom partner reads its sales, counts its shelves and asks for restock; the ledger stays an employee's

- **Date.** 2026-09-30. **Status.** **accepted** — the owner, on the proposed next
  step for the vendeur exposant and the exploitant: « ok ».
- **Context.** Profils Twiza.xlsx binds them to « enregistrer toutes les ventes ·
  actualiser les stocks · participer aux / réaliser les inventaires », and TWIZA to
  « communiquer les relevés de vente · assurer le réassort ». Their section showed
  counts only, from before commission recording (ADR-292) and SSP-7 (ADR-302).
- **Decision.**
  - *Sales statement* (read): each sale and refund of the till sessions held at
    the point over 30 days, with its products; for OWNERS the amount collected
    and this partner's commission on it (accruals by order). No buyer, no order
    number, no supplier, no purchase price. A sale whose order carries no lines
    (POS test fixtures 90001–90003) says so rather than showing nothing.
  - *Shelf count* (schema 51, `ts_point_count` + lines): BLIND — the form never
    shows the ledger's figure; what the ledger held is frozen beside each count,
    and the difference shown after. An employee marks it checked, with a note;
    a real difference is corrected by the employee's own adjustment.
  - *Restock request* (`ts_point_restock` + lines): products known at the point,
    quantities, a word. An employee takes it into an existing replenishment
    request (named by code) or declines it with a reason.
  - `point_report` is the NINTH writable resource (VIEW, CREATE; no split).
    Screen « جرد المرافق وطلبات تزويدها » (AdminTsPointReports).
- **What it does not do.** No stock, ledger, replenishment or publication row is
  written by the partner or by checking a count. Nothing is sent.

### ADR-308 — An agrégateur's network: each producer verified by TWIZA, linked and removed by TWIZA

- **Date.** 2026-09-30. **Status.** **accepted** — the owner: « ابدأ بالمُجمِّع: شبكة المنتِجين ».
- **Context.** PARTNER_PROFILES_DESIGN §12 decision 7 deferred F5 (the agrégateur)
  because it « depends on an allocator that is off ». That dependency is the
  ALLOCATION of orders among a network's producers. The REGISTER of the network
  does not depend on it, and Profils Twiza.xlsx asks for it: « maintenir un
  réseau réel, actif et vérifié », « référencer individuellement chaque
  producteur », « ne pas substituer un producteur sans validation ».
- **Decision.** Schema 52: `ts_partner_network` (one ACTIVE link per pair, by a
  generated unique key; an ended link keeps who ended it and why) and
  `purpose` on `ts_referral_submission`. The agrégateur sends the same producer
  file a référenceur sends (ADR-305), from its own section « شبكة منتِجيكم »
  (`network`, for agrégateurs only). An employee verifies the producer and,
  accepting, LINKS it to the network — no referral, no bonus; or removes a
  linked producer with a reason the agrégateur reads. The agrégateur reads its
  producers: name, role, since, verification, whether on sale — never their
  prices, capacities or stock.
- **What it does not do.** No allocation among the producers: the allocator
  stays off, and decision 7 stands for that part. The per-offer producer
  (`actual_producer_partner_id` on an agrégateur's offer) is not built here.
  Nothing is sent.

### ADR-309 — An intermediary names the maker of each offer, with proof; an employee records it on the offer

- **Date.** 2026-09-30. **Status.** **accepted** — the owner: « 1 » (the revendeur:
  maker per offer and proof of provenance).
- **Context.** Profils Twiza.xlsx binds the revendeur to « identifier le véritable
  producteur », « justifier leur provenance et son droit de les vendre » and « ne
  pas présenter comme artisanale une production qui ne l'est pas ». F1 recorded the
  maker once per PARTNER, which cannot name the two workshops one revendeur buys
  from; ADR-304 put it on the proposal only.
- **Decision.** Schema 53: `ts_offer_maker_declaration`, and `maker_name`,
  `production_type` (handmade · semi_handmade · industrial), `maker_verified_at`
  on the offer. `offer_maker` is the TENTH writable resource — OWNER-only to
  declare (it speaks for the business), a member reads. In « عروض منتجاتكم » a
  revendeur or an agrégateur declares, per offer, who makes it, where, how, and
  attaches a proof (PDF/JPG/PNG, finfo-checked, ≤ 10 MB, stored under var/ —
  403 from the web). In « ملفات الشركاء للمراجعة » an employee opens the proof
  (audited) and records the maker on the offer — the offer write and the
  declaration's close in one transaction — or declines with a reason. The
  approval gate (`ProducerDisclosureGate`) now accepts a maker verified on THAT
  offer; the partner-level name (F1) still answers for the others. A
  proposal's maker (ADR-304) reaches its offer unverified.
- **What it does not do.** The storefront does not yet print the offer's maker
  on the product page; the per-offer producer of an agrégateur is not tied to
  its network (ADR-308). Nothing is sent.

### ADR-310 — A product put out to producers: asked openly, answered privately, accepted into draft offers

- **Date.** 2026-09-30. **Status.** **accepted** — the owner described the model
  (a product is proposed by TWIZA or a partner, put out to the producers of its
  speciality, who answer with their cost, production time, capacity and the
  quantity they can send to a TWIZA facility; TWIZA and its sellers market it;
  from the first order the fair allocator shares the orders among the makers),
  then answered: a producer does NOT see another's price; the revendeur is both
  supplier and seller; the e-marketing specialist is discussed later.
- **Decision.** Schema 54: `ts_supply_call`, `ts_supply_call_recipient` (who was
  asked and why — speciality, already supplies the category, or invited —
  frozen when the call opens), `ts_supply_call_answer` (one LIVE answer per
  producer per call, by a generated unique key). `supply_call_answer` is the
  ELEVENTH writable resource, OWNER-only to answer (a price commits the
  business). Screen « طرح المنتجات على المنتِجين » (AdminTsSupplyCalls): choose a
  catalogue product; the screen suggests suppliers by declared speciality or by
  offers in its categories; the employee asks them and any other supplier, with
  a brief, a quantity and a closing date; then compares the answers side by side
  and ACCEPTS — a DRAFT, inactive offer is seeded with the answered terms and
  takes the usual approval path — or does not retain one, with a reason. Section
  « منتجات مطروحة عليكم » (suppliers): the calls asked of this producer, its own
  answer only, withdraw-and-answer-again while undecided. A producer not
  retained does not answer the same call again: that would make it an auction.
  A producer that already has an offer for the product is refused at accept
  (its terms change by revision).
- **What it does not do.** No producer is contacted outside its space; no
  allocation happens here (the allocator stays off until the owner enables it,
  P17-E5). Specialisations are empty today, so suggestions come from offers.

### ADR-311 — A demonstration partner is never chosen automatically

- **Date.** 2026-09-30. **Status.** **accepted** — the owner: « نعم، ابدأ بالإصلاح »,
  on the defect reported with the allocator's indicators.
- **Context.** ADR-303 switched the demo partners on so every role's space opens,
  keeping them off the storefront by their marker. Their approved offers then
  passed the supply eligibility rule too. The shadow run of 2026-09-30 (allocator
  OFF, nothing written) showed four opportunities that « would select »
  DEMO-C02: switched on, the allocator could have given a real customer's order
  to a demo partner, and a replenishment recommendation could have named one.
- **Decision.** The allocator's single candidate read
  (`AllocationOpportunityObserver::discoverCandidates`, which the operational
  `CandidateMaterialiser` also uses) and the replenishment RECOMMENDATION refuse
  the demo marker (`PublicVisibility::notDemoSql`). A MANUAL assignment and an
  employee's own replenishment selection stay open: a person choosing a demo
  partner for a demo order is deliberate.
- **Verified.** Re-run of the shadow: no demo partner selected in 40
  opportunities; the three real competitive ones unchanged. Test 1005.

### ADR-312 — An artisan or a production unit asks for an advance; TWIZA pays by hand and deducts it

- **Date.** 2026-09-30. **Status.** **accepted** — the owner: « نبدأ بالتسبق المالي »,
  then answered: no ceiling programmed in the system; the artisan AND the
  production unit may ask.
- **Context.** Profils Twiza.xlsx, the artisan's pay: « Acompte possible pour une
  commande personnalisée ou nécessitant l'achat de matières premières ». ADR-292
  decision 4 already chose HOW an advance is counted — an `advance_paid`
  adjustment on the next statement, never an advances table — but the producer
  had no way to ask, and TWIZA no record of what it granted and paid.
- **Decision.** Schema 55: `ts_advance_request`. `advance_request` is the TWELFTH
  writable resource, OWNER-only to read and write (money, like the statements;
  a member is told so). Section « العربون » (artisans and production units only;
  an unclassified partner does not see it). The producer asks AGAINST something
  TWIZA asked of it — an ACCEPTED answer to a product put out (ADR-310) or a live
  supply request — for raw materials or a custom order, any amount above zero;
  the order's worth is frozen beside it for the employee to weigh, and limits
  nothing. One live request per basis, by a generated unique key. Screen
  « عرابين المنتِجين » (AdminTsAdvances), four steps each guarded by the one
  before: approve up to the amount asked (never more) or decline with a reason;
  record the date and reference of the payment TWIZA made BY HAND; deduct it as
  an `advance_paid` adjustment on one of the producer's statements not yet
  approved, through `SettlementApprovalService::addAdjustment` — refused when the
  statement is smaller than the advance, because a statement below zero is a
  debt.
- **Not a balance.** No column holds what is owed or left. « Paid, not yet
  deducted » is a SUM over requests in status `paid`, read when shown
  (SSP_BOUNDARIES §3 stands). No partial deduction: an advance larger than a
  statement waits for a larger one.
- **What it does not do.** Nothing is paid and nothing is sent: the producer
  reads the decision in its space.
- **Verified.** A demo request by DEMO-C03 (1 500 MAD against its accepted
  answer, raw materials) from the browser; approved at 1 200, payment recorded;
  more than asked, a payment before approval, a future payment date and a
  decline after payment refused. The deduction ran once on a TEMPORARY draft
  statement (no real statement is open): the adjustment was `advance_paid`
  1 200, referenced to the request; a statement smaller than the advance and a
  second deduction were refused; the fixture statement, its adjustment and that
  audit row were then removed and the request returned to « paid ». Test 1006.

### ADR-313 — A supplier that declined a line is named as such, and listed last

- **Date.** 2026-09-30. **Status.** **accepted** — the owner: « نعم، ابدأ بالإصلاح ».
- **Context.** After ADR-306 a supplier's « I cannot » releases the line; the
  order page's assignment panel then listed that same supplier among the
  candidates with nothing said, so the natural next click asked it again.
- **Decision.** The panel reads the line's history: a cooperative with a
  DECLINED assignment on that line is shown « declined this line on DATE » and
  moved after the others (the eligibility order is kept within each group). It
  is NOT removed: a manual assignment stays the employee's choice (ADR-311), and
  circumstances change. The automatic allocator is untouched — it decides once
  per order, before any supplier can decline.
- **Verified.** Order 5825, line 7103 (DEMO-C01 declined): DEMO-C02 first,
  DEMO-C01 last with the date, in Arabic and English. Test 1007.

### ADR-314 — A production unit declares its workshop and proposes its lowest accepted price

- **Date.** 2026-09-30. **Status.** **accepted** — the owner: « نعم، ابدأ بالإصلاح ثم وحدة الإنتاج ».
- **Context.** Profils Twiza.xlsx, « Unité de production artisanale »: « Déclarer
  l'atelier, les équipements et les personnes mobilisées », and its pay: « une
  tarification par volume peut être prévue sans descendre sous le prix minimum
  accepté par l'unité ». The floor already existed on the offer
  (`minimum_accepted_price`, 1.44.0) and every price save is refused below it
  (OfferValidator, OfferRevisionValidator) — but only an employee could set it,
  and nothing recorded the workshop.
- **Decision.** Schema 56. `partner_workshop` and `offer_floor` are the
  THIRTEENTH and FOURTEENTH writable resources, OWNER-only to declare, members
  read. Section « ورشتكم » (production units only).
  - The WORKSHOP (`ts_partner_workshop_declaration`): place, premises, surface,
    main equipment, people and how many are women, how the work is done. One
    waiting per partner. An employee marks it CHECKED and must say how (a
    visit, photographs, a call), or not accepted with a reason. The latest
    checked declaration is the workshop TWIZA relies on.
  - The FLOOR (`ts_offer_floor_declaration`): per APPROVED offer, a price or
    empty to remove it. One waiting per offer. An employee APPLIES it — the
    offer's `minimum_accepted_price` is written and `floor_before` kept, in one
    transaction under a row lock — or not, with a reason. A floor ABOVE the
    price in force is refused: the offer would stand under its own floor; that
    is a price revision, which has its own path.
- **Why not through the offer revision.** A revision's terms are fingerprinted
  (`OfferTermsFingerprint`); adding the floor there would have marked every
  revision in flight as stale. A separate declaration, like the maker's
  (ADR-309), leaves them untouched.
- **Found while building it.** `Db::getRow()` appends « LIMIT 1 » after « FOR
  UPDATE », which MySQL refuses; the first apply rolled back. The lock reads
  with `executeS` and « LIMIT 1 FOR UPDATE ».
  The workshop table is named `ts_partner_workplace_declaration`: « workshop »
  contains « shop », which test 530 forbids in any table name.
- **Verified.** DEMO-C01 declared its workshop from the browser (Tamesloht, 9
  people of whom 7 women); checked, with how. Floor 16 on its argan oil (price
  18) applied — a price of 15 is then refused; a floor of 2 500 on a price of
  18 refused with the reason, one of 2 500 on the rug rejected with a reason.
  A member sees the section without forms; an artisan and a revendeur do not
  see it. Test 1008.

### ADR-315 — The revendeur also sells: a selling link, orders it brings, a commission on delivery

- **Date.** 2026-09-30. **Status.** **accepted** — the owner answered: a
  percentage recorded on the statements; the revendeur sees the NUMBERS of the
  orders, never the customer; no direct selling for now. (And: the agrégateur's
  sharing of orders among its network waits for the allocator's pilot.)
- **Context.** The owner's model (ADR-310): TWIZA or its sellers — the
  revendeur among them — market the products. The revendeur's space was a
  supplier's only.
- **Decision.** Schema 57.
  - `ts_seller_link`: one code « r-xxxxxxxx » per revendeur, asked for once
    from its space (`seller_link`, the FIFTEENTH writable resource, owner-only;
    no employee applies it — a code commits nothing). TWIZA may disable it with
    a reason (AdminTsSellerLinks).
  - A visit « ?tw=CODE » on ANY storefront page puts the code and the time — and
    nothing about the visitor — in the shop's own cookie, when the code names an
    active, non-demo revendeur. At order validation the order keeps it in
    `ts_order_attribution` (once, never rewritten), unless 30 days have passed,
    the link died, or the customer is a member of that revendeur. The last link
    followed wins. Both steps run in their own try/catch inside the EXISTING
    `displayHeader` and `actionValidateOrder`: no new hook.
  - Fourth commission rule `pct_of_attributed_sales` (revendeur only), on its
    signed agreement: earned at the order's FIRST entry into delivered (cash on
    delivery — the money exists), on the products after discounts, shipping
    excluded; reversed in full at the first cancellation or refund after it.
    States read: PS_OS_DELIVERED, PS_OS_CANCELED, PS_OS_REFUND — the shop's
    custom states (« Payée », « Términée », the « Annulée » family) are NOT read;
    that waits on the owner's order-state decision.
  - Section « البيع لتويزا » (revendeurs, owners): the link; TWIZA'S CATALOGUE
    found by name — the revendeur markets what TWIZA sells, not only what it
    supplies — each product with its picture, summary and its own link; the
    orders as date, reference, quantity, value, state and commission.
- **Found while building it.** PrestaShop's Cookie throws on « | »: the first
  cookie format would have failed in silence on every visit. It is « code:time ».
- **Verified.** In ONE rolled-back transaction on a real delivered order (5829):
  a link for the real revendeur, the demo revendeur's code refused, a garbage
  code refused, a 31-day-old link expired; the order attributed once; with a 10 %
  agreement the pass earned 50.00 on 500.00, dated on delivery; a second pass
  wrote nothing; a refund afterwards reversed −50.00; the revendeur's read
  carried no customer field. Nothing of it remained. DEMO-C08 asked for its
  link from the browser and searched the catalogue. Test 1010.

### ADR-316 — Which order states earn and undo a revendeur's commission

- **Date.** 2026-10-01. **Status.** **accepted** — the owner: delivered is
  « Delivered » or « Términée »; undone is every cancellation and refund state.
- **Context.** ADR-315 read only the shop's standard states. Measured the same
  day: 602 orders end in the shop's own « Términée » (31) against 495 in
  « Delivered » (5), and about 475 were cancelled in the « Annulée … » family
  against 12 in « Canceled » — the commission would have missed most of them.
- **Decision.** Two configuration lists, `TS_ATTRIBUTION_DELIVERED_STATES` and
  `TS_ATTRIBUTION_UNDONE_STATES`, read by the accrual pass (the standard states
  when a list is empty). The 1.64.0 upgrade filled them once by NAME, never by
  a number in code: PS_OS_DELIVERED + « Términée » → 5,31; PS_OS_CANCELED +
  PS_OS_REFUND + every « Annulée » → 6,7,15,16,17,21,22,23. An employee edits
  them on « روابط بيع معيدي البيع »: only states the shop has, never one state
  in both lists, never an empty « delivered ». A change applies to the next
  pass; a commission already recorded is not rewritten. « Payée » (30) is
  neither — the owner chose not to count it as delivered.
- **Verified.** The upgrade wrote exactly 5,31 and 6,7,15,16,17,21,22,23. In a
  rolled-back transaction, an attributed delivered order earned 50.00 on 500.00
  and an « Annulée - Raison Valable » (17) afterwards reversed −50.00. Test 1011.

### ADR-317 — What the review of ADR-304 … ADR-316 found, and the shop cookie at 30 days

- **Date.** 2026-10-01. **Status.** **accepted** — the owner: « أصلح السبعة مع
  إطالة الحفظ إلى 30 يوماً ».
- **The cookie.** A revendeur is promised 30 days, but the code lived in the
  front-office cookie, `PS_COOKIE_LIFETIME_FO` = 480 h (20 days): an order on
  days 21–30 was never attributed. The owner chose to lengthen the cookie, not
  shorten the promise. 1.65.0 RAISES it to `WINDOW_DAYS × 24` = 720 h (never
  lowers it; the back-office cookie is untouched). Measured afterwards: the
  storefront cookie carries Max-Age=2591999. It also keeps a shopper signed in
  longer — the owner's choice, stated here.
- **Fixed.**
  1. A restock is taken only into a replenishment request of ITS point.
  2. Applying a supplier's answer writes the assignment and the answer in one
     transaction.
  3. A second live answer to a call is « already answered » even when
     `Db::insert()` returns false instead of throwing.
  4. An answer to a CANCELLED call cannot be accepted (a closed call still
     decides its answers).
  5. The role-functions demo step names no point id, takes products the point
     has, and reopens a fresh demo call when the old one has closed.
- **Not fixed (left as they are).** A refusal message in the supply-call
  screen is built with sprintf and stays English; the selling search loads its
  section twice; two demo steps share copied helpers.
- **Verified.** Both restocks deleted and reseeded: C06's taken into a request
  of point 274, C05's declined. Test 1012.

### ADR-318 — A producer's specialities: declared by the producer, approved by TWIZA, warned about on a call

- **Date.** 2026-10-01. **Status.** **accepted** — the owner asked whether the
  system knows a copper artisan is asked about copper and not a rug, and chose:
  catalogue categories; a warning, not a refusal; the producer declares and
  TWIZA approves.
- **Context.** `ts_cooperative_category` existed with a service, but no screen
  wrote it: 0 rows for 153 producers. The argan call's eight producers were
  suggested only because they supply something in « Beauty & Care ». Nothing
  stopped a product being put out to anyone.
- **Decision.** Schema 58: `ts_speciality_declaration` — add or remove a
  catalogue category, one waiting per partner and category. `partner_speciality`
  is the SIXTEENTH writable resource (owner declares, members read). A
  speciality names an ACTIVE category with no active child. An employee's
  approval writes `ts_cooperative_category` and closes the declaration
  together. Section « ملفّكم » (every supplier) shows and declares; « ملفات
  الشركاء للمراجعة » approves or declines with a reason. Putting a product out
  marks each producer whose approved specialities do not cover any of the
  product's categories, and says how many were asked so — it refuses nothing.
- **What it does not do.** It is as precise as the catalogue: three trees sit
  side by side (crafts « Art du Maroc », « Commercial families », « Our
  Universes »), and broad categories (« Craft & Objects », « Beauty & Care »)
  cover unlike crafts. The hammered copper cup (1260) is in « Art du Métal »,
  « Tableware » and « Gifts » — not in « Craft & Objects ».
- **Verified.** DEMO-C03 declared « Craft & Objects » from the browser; after
  approval it was still outside the copper cup; it declared « Art du Métal »,
  which once approved took it off the warning. A référenceur does not see the
  block. Test 1013.

### ADR-319 — Specialities suggested from what a producer already offers

- **Date.** 2026-10-01. **Status.** **accepted** — the owner: « نعم، ابدأ بالتخصّصات المقترَحة ».
- **Context.** After ADR-318, 0 of 153 producers held a speciality; 152 have a
  sign-in and 151 have offers. Declaring from nothing would take weeks.
- **Decision.** In « ملفّكم », a producer sees the selectable categories its
  offered products (any status but archived) sit in — not held, not already
  waiting — with how many of its products are in each, and declares one in a
  click. It stays a DECLARATION that TWIZA approves (ADR-318); nothing is
  approved for it. No schema. Measured: 437 suggestions over 151 producers,
  2.9 each.
- **What it shows.** A product sits in two or three of the catalogue's trees,
  so one product suggests several categories — DEMO-C01's three products give
  eight, « Beauty & Care » twice. That is the catalogue's shape, not the
  suggestion's.
- **Verified.** DEMO-C01 declared « Art du Tapis » from its suggestion; it left
  the list and waits for TWIZA. Test 1014.

### ADR-320 — An employee records the answer a producer gave by telephone

- **Date.** 2026-10-01. **Status.** **accepted** — the owner: « نعم، ابنِ تسجيل الجواب نيابة عن المنتِج ».
- **Context.** The eight producers asked about argan oil (CALL-20260930-2EF003)
  have never signed in: their accounts were made by the migration of
  2026-09-04 with placeholder addresses (`…@cooperatives.twiza.invalid`) and
  no password they know; the two telephone numbers on file look like
  placeholders too. TWIZA will reach them by its own means, and their answers
  will come by telephone or WhatsApp before any account is opened — and only
  the space could record an answer.
- **Decision.** Schema 59: `recorded_by_employee`, `received_via` (telephone,
  WhatsApp, email, visit, other) and `received_on` on `ts_supply_call_answer`.
  On the call's screen, an employee records an answer for a producer that was
  asked and has no live answer, with the SAME rules as the producer's own
  (asked, the call open, one live answer, the same terms, a facility that
  receives stock) plus how and when it was received — a date between the
  call's opening and today. `answered_by_customer` is 0. The producer reads it
  in its space, « recorded by TWIZA from what you told it on DATE », and may
  withdraw it like its own. Audited as the employee's act.
- **Verified.** On the demo call: a producer not asked, one not retained, a
  future date and an unknown channel refused; DEMO-C01's answer recorded « by
  telephone »; a second refused while it waits; DEMO-C01 reads it marked as
  recorded by TWIZA. Test 1015.

### ADR-321 — An agrégateur names the producer of its network that makes each offer

- **Date.** 2026-10-01. **Status.** **accepted** — the owner: « أوكي » to closing
  the programmable gaps of the seven roles.
- **Context.** Profils Twiza.xlsx, Agrégateur: « référencer individuellement
  chaque producteur », « confirmer l'identité du producteur retenu », « ne pas
  substituer un producteur sans validation ». ADR-309 let an intermediary name
  a maker as free text with a proof; an agrégateur's network (ADR-308) was not
  used.
- **Decision.** Schema 60: `maker_partner_id` on the maker declaration and on
  the offer; the declaration's proof columns nullable. An AGRÉGATEUR chooses the
  maker among the ACTIVE producers of its network — a free name or another
  producer is refused — and the proof is optional, since TWIZA verified the
  producer into the network. The approval writes the producer on the offer,
  and is refused if the link has ended meanwhile; a change of producer is a new
  declaration TWIZA reviews. A revendeur is unchanged: free name, proof
  required. The maker remains TWIZA's record of supply — the form no longer
  claims customers are told who made the product (owner, 2026-09-30).
- **Not built.** Sharing an agrégateur's ORDERS among its producers waits for
  the allocator's pilot (owner, 2026-09-30).
- **Verified.** DEMO-C07 proposed an Azilal rug, made into a draft offer, and
  named DEMO-C01 of its network without a proof; TWIZA recorded it. A producer
  outside its network and one whose link ended were refused; the revendeur
  still needs a name and a proof. Test 1016.

### ADR-322 — A point's partner proposes its weekly opening hours; TWIZA applies them

- **Date.** 2026-10-01. **Status.** **accepted** — the owner: « أوكي » to closing
  the programmable gaps of the seven roles.
- **Context.** Profils Twiza.xlsx, Exploitant: « assurer l'ouverture, l'accueil
  et le conseil ». `ts_sales_point_hours` existed and the admin could fill it,
  but no point had any hours, and the partner running the point had no way to
  say them.
- **Decision.** Schema 61: `ts_point_hours_request` — the week an exposant or
  exploitant proposes for a point it runs (each day both times or closed,
  checked by `OpeningHours::validateWeek`, as the admin screen does), one
  waiting per point. Under the existing `point_report` resource (whoever holds
  the shelf may propose). An employee applies it — the proposal is closed
  first, then the week written; a failed write returns it to waiting — or
  declines it with a reason. The point is TWIZA's; its hours are TWIZA's
  decision.
- **Verified.** DEMO-C06 proposed 10:00–20:00 Monday to Saturday, Sunday
  closed, from the browser; a decline without a reason and a second apply were
  refused; applied, the point shows the week. A day with an opening and no
  closing, and a point not run by the partner, were refused. Test 1017.

### ADR-323 — A main tag inherits from a rayon, with manual exceptions

- **Date.** 2026-10-01. **Status.** **accepted** — the owner: « موافق، ابدأ ببناء
  الوراثة مع الاستثناءات اليدوية ».
- **Context.** A main tag (وسم, a category under « Familles commerciales ») was
  put on products by hand or by `bin/taxonomy/families-v2.php` (~980 links,
  tracked by nobody). A new product in « Terroir » did not get « Produits du
  terroir » until somebody remembered, and nothing said why a product carried
  a tag.
- **Decision.** Schema 62, three tables, none ever deleted from.
  `ts_tag_rule`: a tag inherits from a category and its whole subtree
  (nleft/nright), one row per (tag, source), withdrawn with who and when and
  reused when switched back on. `ts_tag_product_override`: `include` (the
  product carries the tag whatever its rayon) or `exclude` (never, even
  inherited — a written reason is required), one live row per (product, tag)
  by a generated key. `ts_tag_inherited`: the engine's ledger of the links
  that exist BECAUSE of a rule. The engine, `TagInheritance::plan()`, is a
  pure function: expected = include OR (covered AND NOT exclude). A covered
  link already there is ADOPTED into the ledger, not written twice; a ledger
  link no longer covered is taken back unless an include holds it; an
  exclusion removes; a link no rule holds and nobody excluded is never
  touched, and a product never loses its default category. Only active
  products are read, as `bin/taxonomy/inherit.php` reads them: an inactive
  product is left exactly as it is until it is switched on and saved.
  Links are written by `Product::addToCategories()` / `deleteCategory()`.
- **When it runs.** At once after a rule or an exception changes, for that
  tag or those products; on a product's save, through
  `actionAfterUpdateProductFormHandler` (the Symfony product page, in use:
  `FormHandler::handleFormUpdate()` fires it after every command of the form,
  `SetAssociatedProductCategoriesCommand` included) and
  `actionAdminProductsControllerSaveAfter` (the legacy page: fired after
  `processSave()`, inside which `updateCategories()` runs). Not
  `actionProductUpdate`: on the legacy path it fires before the categories
  are written. The hook catches every error and is never re-entered. And
  `cli/tag-inheritance.php`: a dry run unless `--apply`, `--tag`, `--product`,
  and `--suppose=SOURCE:TAG` to plan a rule without recording it.
- **Screen.** Catalogue ▸ Main tags, for the selected tag: « Hérité des
  catégories » (path, products covered, recorded by, stop inheriting; the dry
  run « Applying will add N, remove M » and the products that would lose it;
  « Apply inheritance now »), « Exceptions manuelles » (reason, employee,
  date, withdraw), and on the product list why each product carries the tag.
  Adding a tag by hand records an include; removing it from a product a rule
  covers records an exclude and needs a reason — otherwise the next save
  would bring it back. Withdrawing an include leaves the link as an ordinary
  one; withdrawing an exclude hands the product back to its rayon.
- **Consequence the owner should know.** A rule ADOPTS the links
  families-v2 wrote for its rayon. Withdrawing that rule later takes those
  adopted links back too (they are the rule's now); `origin = adopted` in the
  ledger names each one.
- **Not done.** No rule is recorded: which rayon feeds which tag is the
  owner's decision. Gifts and « Pièces Signature » stay manual.
- **Verified.** Schema 62 and 1.70.0 by `cli/upgrade.php`; both hooks
  dispatched as PrestaShop dispatches them, with a rule inside a rolled-back
  transaction — one product added, one adopted, nothing left behind. Dry run
  of three supposed rules (Terroir → Produits du terroir; Beauté & Soin →
  Beauté & Soin; Habillement traditionnel + Cuir + Bijoux → Mode &
  Accessoires): 24 added, 711 adopted, 0 removed. Test 1018.

### ADR-324 — A tag link written outside a product save drops the filter cache

- **Date.** 2026-10-01. **Status.** **accepted** — the owner: « أصلح مشكلة ذاكرة
  فلاتر البحث بعد الوراثة ».
- **Context.** ps_facetedsearch caches its filter blocks, with their counts,
  and drops them on `actionProductSave`. `Product::addToCategories()` and
  `deleteCategory()` fire no hook, so the links ADR-323's engine writes and
  the main-tags screen's direct add or removal left the cached counts stale.
  When the three rules were applied, « Mode & Accessoires » gained fourteen
  products that the filters did not count until something else saved a product.
- **Decision.** `Infrastructure\PrestaShop\FacetCache::invalidate()` asks the
  module through its own `invalidateLayeredFilterBlockCache()`. It does not
  truncate that module's table itself, and it never throws.
  `TagInheritanceService::run()` calls it once per applying run, and only when
  a link was added or removed: adopting writes only the ledger, and a dry run
  writes nothing. `TagCatalogueService::tagProducts()` calls it when it changed
  at least one link.
- **Verified.** Live, with a probe row in `layered_filter_block`: adding a
  product to « Cadeaux & Coffrets » emptied the cache, and removing it emptied
  it again (net change: none). An inheritance run with nothing to do left the
  probe in place. Test 1019.

### ADR-325 — The back office speaks Arabic and French: a service sentence is translated where it is shown

- **Date.** 2026-10-02. **Status.** **accepted** — the owner: « ابدأ بترجمة
  الواجهة العربية للإدارة ».
- **Context.** A systematic audit of the 29 admin controllers, their templates
  and the services they call found English reaching employees three ways:
  (1) controllers that pushed a service's `message` / `error` / `$why` to the
  screen without `t()` — Fulfilments, Returns, Replenishment, Settlements, the
  health screen, Order outcomes, Partner accounts, the offers screen's
  disclosure gate and validator errors, the partner space's revision path;
  (2) sources that went through `t()` but had no unit in either catalogue —
  786 of them, static sentences and sprintf formats alike, in both languages;
  (3) sentences filled in with `sprintf()` before they reach `t()`, which no
  unit can ever match. Refusal CODES (`rejection_reason_required`,
  `capability_not_delegable`, the counter's step names) were printed as they
  stood.
- **Decision.**
  · Every display site translates (`t()` / `tShop()`); refusal codes are
    mapped to sentences in the controller that shows them.
  · `t()` and `tShop()` go through `translateMessage()`: when the exact
    string has no unit, `Infrastructure\PrestaShop\FormattedMessage` finds the
    catalogue FORMAT it was built from (only formats with at least four fixed
    letters; the one with most fixed text wins), translates the format and
    puts the values back, each value translated when it has a unit of its
    own — one level of nesting. Nothing changes for a string with a unit or a
    call with parameters. So a unit for « Asked for %d; %d free. » is what
    turns « Asked for 3; 1 free. » into Arabic, without changing forty
    services' return shapes.
  · Three concatenations became formats (inbound age, two settlement
    findings) so the same mechanism reads them.
- **Not done, deliberately.** Messages still built by concatenation with a
  raw status code (« A cancelled fulfillment cannot be consumed. », about 120
  in the P10–P13 and stock-publication services), exception texts shown as
  `get_class: message`, the describe() tables captioned « (English) », and
  stored data (schema-history notes, order-state names, product and partner
  names) stay as they are.
- **Verified.** Every admin screen rendered from the CLI in Arabic and in
  French and scanned for English: what remains is data and the items above.
  Topics 1021 and 1022.

### ADR-326 — A family's shelves follow its link and the product's Type

- **Date.** 2026-10-02. **Status.** **accepted** — the owner: « ووافق على تنسيق
  الرفوف مع الوراثة ».
- **Context.** Four families have shelves (203: 217–223; 207: 224–230; 214:
  231–237 and « Maquillage » 245; 215: 238–244), filled by
  `bin/catalog/split-family.php` and `split-tapis-textile.php` from the
  product's `Type` feature (id 7), plus an approved `--extra` list for
  products with no Type. ADR-323's engine moves FAMILY links and nothing
  else: a product that lost its family stayed on the family's shelves (an
  « orphan »), and a product that gained one was not shelved until somebody
  re-ran a script. The Type → shelf map lived inside the two scripts.
- **Decision.**
  · **Amendment to ADR-323.** « The engine removes only what it holds » now
    has one extension: a shelf is derived from its family link, so when the
    engine takes a family link away — a rule withdrawn, a product moved to
    another rayon, an exclusion — or the main-tags screen removes it
    directly (`TagCatalogueService::tagProducts(…, false)`), the product
    leaves that family's shelves too. An orphan the run did not cause is
    reported, never removed.
  · **The Type places the product**, within every family it is in that has
    shelves: a mapped Type puts it on its shelf and takes it off any other
    shelf that ranges Types (a changed Type MOVES it); NO Type touches
    nothing (those links came from the owner's approved list, which only
    ever placed products without a Type); a Type the map ranges nowhere
    (« Coffret ») is placed on nothing, and a shelf that ranges other Types
    is taken back as contradicting it. A shelf that ranges no Type
    (« Poufs », « Tentures murales ») is filled by hand only and never
    touched. The DEFAULT category is never removed. Inactive products are
    left as they are, as the engine leaves them.
  · **One path.** `TagInheritanceService::run()` calls
    `ShelfSyncService::sync()` after the family links are reconciled, so a
    rule, an exception, a product's save (both hooks) and the CLI shelve and
    unshelve identically; `tagProducts()` calls the same service. The plan is
    the pure `Domain\Tag\ShelfSync::plan()`; links change through
    `Product::deleteCategory()` / `addToCategories()`, never SQL, and no
    price is read. A shelf error is caught in the run and reported; the
    product save is never broken. The facet cache is dropped once per
    applying run, counting shelf links (ADR-324).
  · **One map.** `Domain\Tag\ShelfMap` holds the shelves (id, slug, Types,
    names). A class rather than a table: each entry is a decision with a
    reason written beside it, the scripts must read it before a shelf exists
    in the database, and the tests read it with no database; a table would
    need a migration and a screen, and would hide the reasons. Shelves are
    identified by id (the engine) and slug (the scripts, the theme's icons),
    never by translated name. The scripts read it and their dry runs are
    byte-identical to before. A map id that is not a child of its family, or
    a Type ranging onto two shelves, stops the sync for that family.
- **Dry run.** `cli/tag-inheritance.php` prints, per family, shelve /
  unshelve / move / kept by default / orphans and a second TOTAL line. On
  2026-10-02: every count 0.
- **Not done.** No migration, no new hook, no version bump. A product that
  gets a Type the map does not know is not placed; the map is extended by
  the owner's decision, in code.
- **Verified.** Inside rolled-back transactions on the live database: a
  withdrawn rule unshelved the products it took off the family, and a Type
  change moved a product between shelves; counts identical after rollback.
  Test 1024 (and 1019, 1023 updated).

### ADR-327 — Badges become their own module: a holder's badge expires, a product's badge can require it, and a partner's badge is never shown to a customer

- **Date.** 2026-10-03. **Status.** **accepted, not yet built** — the owner:
  « أريد البدء بتطوير موديل twizabadges … الشارة لها تاريخ صلاحية طبعا …
  وزن يرجّح ولا يحسم … سيتم إنشاء منتجين واحد يحمل الشارة والآخر لا
  يحملها » and « موافق على اقتراحاتك الثلاثة ».
- **Context.** Badges live inside twizasolidarity (`ts_badge`, `_lang`,
  `_assignment`, `_attestation`; `Domain\Badge`; `Application\Badge`;
  AdminTsBadges; the `actionPresentProduct*` and search hooks). They hold 19
  DESCRIPTIVE product badges on 740 products, and the CLAIMS CERT-ONSSA and
  CERT-BIO, which are assigned to nothing. A claim is published only with an
  attestation that an employee approved; an attestation already carries
  `expires_at`. A badge's holder may be a product, a partner (`cooperative`)
  or a category. No badge has any EFFECT: the allocator reads none.
  The owner wants a badge to be granted to a product or a partner, with a
  name, an icon, eligibility conditions and an expiry, and to be able to
  carry effects, e.g. a partner holding ONSSA gets priority on orders.
- **Decision.**
  1. **A module of its own: `twizabadges`.** It owns the badge, its
     names and icon, who may hold it (product, partner, category), its
     semantics (description or claim), eligibility, attestations, expiry,
     the history of every grant and withdrawal, and the card display
     (at most two pills, `CARD_MAX`). It knows nothing about partners,
     offers or orders. twizasolidarity depends on it; never the reverse.
     A partner holder is a type that twizasolidarity REGISTERS through a
     hook the badges module declares, and that module answers « may this
     be shown here? » for its own type. The first step is a MOVE, with
     nothing changing for a customer; tables keep their data (renamed, with
     a rollback), screens keep their place, translations are copied (an
     XLIFF id is sha1 of its source), tests move with their code.
  2. **Every claim expires.** Eligibility is manual, by attestation
     (certificate number, issuing body, expiry date), or by a rule on
     product data (a feature value, as the 19 descriptive badges already
     are). A claim with no valid attestation is not held: expiry takes the
     badge and every effect away by itself, and an employee is warned
     before the date.
  3. **The badge proves; the owner of a decision decides.** The badges
     module records a badge's EFFECTS as a declarative list — which effect,
     within which catalogue categories — and answers « does holder X carry
     a valid badge B today? ». It never allocates, prices or refuses
     anything itself. Each effect is implemented in the module that owns
     that decision.
  4. **Two kinds of effect.**
     · **Requirement (a gate).** A PRODUCT badge may require a PARTNER
       badge. « Huile d'argan — certifiée ONSSA » and « Huile d'argan » are
       TWO products: only partners holding a valid ONSSA may compete for
       the first; everyone who makes argan oil competes for the second. The
       gate holds at every step of twizasolidarity: a supply call suggests
       only holders and warns when an employee adds another; an offer by a
       non-holder is not approved; stock of the product is received only
       from a holder; the allocator sees only holders. That is what makes
       the badge on the product TRUE for every order.
     · **Weight.** A partner badge that needs no separate product (for
       example « coopérative féminine ») tips the allocation towards its
       holder without deciding it: the allocation stays solidary. It is
       scoped to the categories it concerns. It is added to the allocator
       as an indicator and observed in the shadow run before it touches a
       real order.
  5. **A partner's badge is never shown to a customer.** It is shown in
     the partner's space and the back office, and acts through its effects.
     A product page never names its maker (owner, 2026-09-30); a product
     badge drawn from ONE supplier's certificate would be false the day
     an order goes to another. Only a product badge reaches the shop.
  6. **Expiry of a partner's certificate, decided:**
     · its offers on products that require the badge are SUSPENDED
       automatically, and come back when the certificate is renewed;
     · stock received while the certificate was valid stays sellable — it
       was produced certified;
     · when no partner holds the badge any more, the product is withdrawn
       from sale automatically once its stock is gone.
  7. **The two products are separate products**, with separate prices that
     are not linked. Each names the badge in its title, and each page
     points to the other (« also available without certification »), so
     that neither a customer nor a search engine mistakes one for a
     duplicate.
- **Order of work.** (1) Move the existing badges into `twizabadges`,
  nothing changing for a customer. (2) Partner badges with attestation and
  expiry, and the warning before expiry. (3) The requirement gate across
  supply call, offer approval, receiving and allocation. (4) The weight,
  in the allocator's shadow run first. Each step ships with FR + AR.
- **Not decided here.** The size of a weight; which categories each badge
  concerns (ONSSA: local produce, beauty & care); whether ONSSA and BIO stay
  the only claims. No certificate is recorded without a real number from
  the owner (see the badge catalogue's rule on unattested claims).
- **Step 1 done — 2026-10-03 (twizasolidarity 1.72.0, twizabadges 1.0.0).**
  · `modules/twizabadges` holds the domain, services, repositories, the
    screen (AdminTwizaBadges, same place in الإعداد, the old screen's
    permission rows copied), the storefront hooks (`actionPresentProduct*`,
    the listing prefetch, the category header in `displayHeader`), the
    partial `views/templates/hook/badges.tpl`, the catalogue scripts and their
    ledger, and 224 FR + AR units in `Modules.Twizabadges.Admin`.
  · **The tables kept their names** (`ts_badge`, `_lang`, `_assignment`,
    `_attestation`): no row moved, so there is nothing to roll back in data.
    twizasolidarity's schema history still records schema 39 — history is
    not rewritten. A rename to the module's own prefix is left for when the
    owner decides the prefix.
  · **The extension point.** `actionTwizaBadgesProviders` returns
    `Extension\HolderProvider` objects; twizasolidarity answers with
    `PartnerBadgeProvider` (a partner's table, its name, the maker gate of
    ADR-291). `BadgeEntityType` no longer names `ts_cooperative`.
  · twizasolidarity reads badges (partner page, partner space, diagnostics,
    demo seeder) only after `BadgesModule::available()`; its autoloader
    reaches twizabadges' classes when that module is on disk.
  · Upgrade 1.72.0 installs twizabadges, registers the provider hook,
    unregisters the listing prefetch and deletes AdminTsBadges.
  · **Tests**: the badge topics (960–971 and parts of 979, 980, 983, 1021,
    1026) still run in twizasolidarity's suite, reading twizabadges' files
    through `twiza_badges_dir()`; a harness of twizabadges' own is a later
    step. Tab, hook and template pins moved by one.
  · **Verified.** Suite: 29,985 assertions, 0 failed. The badges drawn on
    49 storefront pages (home, listings, 12 products, category headers, in FR
    and AR) are byte-identical before and after. The new screen renders in AR
    and FR with its 34 badges and names partners through the provider. The
    catalogue-v1 dry run is identical from both locations.
- **Step 2 done — 2026-10-04 (twizabadges 1.1.0).** Every claim expires.
  · A NEW verification of a claim needs the certificate's number or reference
    and its end date; the old ones keep what they had (on this shop, none is
    live). A certificate is RENEWED in one transaction: the verification it
    replaces is withdrawn (« Renewed: <number> until <date> ») and the new
    one written; a renewal must end later than what it replaces.
  · `Domain\BadgeExpiry`: none / valid / expiring (≤ 30 days) / expired.
    The badges screen lists every live certificate ending within 30 days or
    ended, with a renewal form; the partner sees its certificate's end in
    its space and is asked for the renewed one; the diagnostics count
    `badge_attestation_ending`. Nothing is sent outward.
  · CERT-ONSSA and CERT-BIO may now be held by a partner as well as a
    product (scope product + partner); neither is assigned to anyone — a
    certificate is recorded only with a real number from the owner.
  · Verified: the rules exercised on a demo partner's assignment (refusals,
    a verification ending in 10 days listed and seen as « expiring / 10 »
    by the partner, an earlier renewal refused, a later one recorded with
    the old withdrawn) — every row it wrote then removed. Suite 30,029
    assertions, 0 failed; the 49-page storefront snapshot unchanged.
- **Step 3 done — 2026-10-04 (twizabadges 1.2.0).** The requirement gate.
  · `ts_badge.gates_suppliers` (off on every badge): a product carrying such
    a badge is supplied only by a partner holding it, PUBLISHED today — a
    claim while its live verification has not ended. Refused on a badge a
    product and a partner cannot both carry. Set on the badges screen.
  · `Application\SupplierGate` answers; twizasolidarity acts, through
    `BadgesModule::supplierRefusal()` / `admitted()` (no twizabadges, no
    gate):
    – product calls: a suggested producer without the certificate is marked
      and left unticked; the employee may still ask it, and is warned with
      the count after opening (the speciality rule's shape, ADR-318);
    – offer approval: refused on both doors (form and status action);
    – receiving: a line from a non-holder is refused at commit;
    – allocation: a non-holder is NOT_ELIGIBLE (`badge_requirement_unmet`)
      UNLESS it already holds sellable stock at a TWIZA facility — stock
      received while its certificate was valid stays sellable (§6);
    – replenishment: no new supply is asked of a non-holder.
  · An expired certificate suspends its holder at every door by itself, and
    a renewal restores it: nothing is written to the offers.
  · **Caveat for the owner.** The exemption for stock already held means a
    gated product must be a NEW product (« … — certifiée ONSSA »), not an
    existing one switched to gated while non-holders' stock sits in a
    facility.
  · Verified live on product 1655 (an approved real offer, no stock): no
    holder → everyone refused; a demo partner verified → admitted; its
    certificate past → refused; the real partner refused at replenishment
    and NOT_ELIGIBLE in the allocator. Product 1253, whose two suppliers
    hold stock, stayed eligible as designed. Every temporary row removed and
    the gate switched off again. Suite 30,062 assertions, 0 failed.
- **Step 4 done — 2026-10-04 (twizabadges 1.3.0).** The preference.
  · **Shape, chosen by the owner against E-B** (« lexicographic, not
    weighted »): not a weight. Inside the fairness stage, a partner less than
    `badge_band` assignments owed behind the most owed one is NEARLY as owed;
    if any of those holds a preferring badge, the most owed HOLDER is kept.
    Outside the band fairness decides alone. Band: « narrow » = 1.0
    assignment (EXPECTED_SHORTFALL only). Reason `BADGE_PREFERENCE` is
    recorded only when the badge changed the outcome.
  · `ts_badge.allocation_preference` + `preference_category` (subtree; 0 =
    every product), set on the badges screen; `AllocationPreference` answers
    who holds one, valid, for a product; the materialiser carries it as the
    measured fact `FACT.BADGE_PREFERENCE` (1/0) on each candidate.
  · **The approved policy is untouched.** `badge_band` is a PARAMETER, absent
    from the defaults: `solidarity-v1-offline-1/1743361d8a95` stays the
    identity the operational allocator requires, and the band, when passed,
    makes a different identity (`…/2a171b330863`). It is observed with
    `cli/shadow-v1.php --all-observed --compare-badge-band`, which runs both
    and writes nothing. Putting it on real orders = the owner approving the
    new identity (OperationalAllocationService::APPROVED_POLICY_IDENTITY) and
    passing the band to the operational policy.
  · Not registered as an AllocationFeature: the registry is for seller facts
    published by the fact catalogue; a badge is an attested declaration read
    from twizabadges. Test 961 now allows the word « Allocation » in the
    preference service and the catalogue column only; neither writes.
  · Measured: 42 observed opportunities, 4 competitive, 0 would change with
    the band — no badge is marked preferring yet. Suite 30,095 assertions, 0
    failed (topic 1029).
- **Amendment to §5 — 2026-10-04 (owner: « يجب أن تظهر شارات الشريك في
  صفحته العامة »).** A partner's PUBLISHED badges are shown on the partner's
  own public page, as BADGE-1 already did; they are still never shown on a
  product page or a product card. An expired certificate is not published
  and so does not show there either.
  · Demonstration partners stay off the storefront (ADR-303). An employee
    previews one from the partners screen (eye icon): the link carries a
    token bound to that partner and that active employee, keyed by the
    shop's secret (`PartnerPreview`); the page says it is a preview and is
    not indexed. A visitor, or a forged token, still gets 404.
  · Development demo data (owner: « apply demo data to as many partners as
    possible »): `modules/twizabadges/bin/demo-partner-badges.php` gave 202
    active supplying partners DEMO-* badges — 183 « Fournit TWIZA
    aujourd'hui », 157 « Fait main », 78 « Porté par des femmes », 53
    « Emploie des jeunes », 68 « Partenaire vérifié » with 71 demo
    verifications (4 ending within 30 days, 2 ended). No real certification
    badge is used. `--rollback` removes exactly what was written (ledger
    committed). Topic 1030.

- **Addendum — a partner asks for a badge — 2026-10-11 (owner: « يختار
  الشريك الشارة من مكان ما في مساحته الخاصة مخصصة لإرسال طلب الحصول عليها،
  يختار اسم الشارة من لائحة شارات محددة يتم تغذيتها من طرف الإدارة … كل شارة
  لها خانات يجب ملؤها تختلف من شارة إلى أخرى، وهناك خانات مشتركة »).**
  The owner chose: four common boxes (reference, issuer, end date, a note);
  a badge's own boxes of five kinds (short text, date, number, a list, a
  file); a file is one of those boxes; a badge is requestable when an
  employee ticks it.
  · twizabadges 1.4.0: `ts_badge.requestable` (off), `ts_badge_field(_lang)`
    (a list's options one per line, the same order in every language — the
    answer is the option's number), `ts_badge_request` (one WAITING request
    per badge and holder, held by a unique generated key) and
    `ts_badge_request_value`. Files are checked by finfo (PDF/JPG/PNG, 10 MB)
    and kept under `var/twiza-badge-files` with a random name (var/ answers
    403); the back office hands them out as attachments only.
  · A request ASKS. Granting is the `edit` grant (verifying) and goes through
    the existing doors — BadgeAssignmentService, then for a claim
    BadgeAttestationService::approve, or ::renew when a verification is live,
    with the request's reference and end date (correctable by the employee).
    So every check stays: a claim needs a reference and an end date in the
    future, the maker rule, a renewal ending later. A refusal needs a reason
    the partner reads. Claims' requests must carry the reference and end
    date; a description's need not. A holder that already holds the badge
    cannot ask again — except a claim ending within 30 days or ended, whose
    request is its renewal.
  · twizasolidarity: section « Your badges » (every role): its badges and
    states, the requestable ones (open / waiting / held), a form per badge
    (`?badge=`), a refused request handed back box by box, its requests with
    TWIZA's word, withdrawing one still waiting. The partner is the one the
    session resolved; asking takes the grant that edits its profile; the
    space still has no route to a verification. Audit: badge.requested /
    request_withdrawn / request_refused. Nothing is sent to anybody.
  · Trial data left on twiza.pro: « Partenaire vérifié » (DEMO-COOP-VERIFIED)
    requestable with four example boxes; BRQ-1 granted (demo partner 1492),
    BRQ-2 withdrawn and BRQ-3 waiting (demo partner 1495). Tests 1067, 1068.
  · 2026-10-11 (owner: « فعّل الطلب على شارة CERT-ONSSA بخاناتها الحقيقية »):
    CERT-ONSSA is requestable. Its boxes, all required: the kind of act
    (agrément sanitaire / autorisation sanitaire, the two the badge's own
    description names), the establishment's name as on the act, the activity
    and products covered, the date issued, a copy of the act. The common boxes
    carry its number and end date. Still assigned to nothing; still gates
    nothing (gates_suppliers off).

### ADR-328 — A main tag is a collection: products are put in it directly, never inherited; it moves to twizatags

- **Date.** 2026-10-04. **Status.** **accepted** — the owner, after reading
  §3.2, §5 and §7 of « CPS_TWIZA_Taxonomie_Marketplace_Detaille final »:
  « twizatags is the module that forms a collection gathering products of
  different categories — e.g. « Gifts » gathers the products that make a
  good gift »; then, to the four questions: 1. a collection has a cover, a
  text, direct assignment, a manual order and a page with filters — yes;
  2. seasonal collections with a start and an end — yes; 3. « TWIZA Gift »
  and « TWIZA Design » become collections — yes; 4. start from the CPS's
  eight — yes. Marketing tags are not decided and are not part of this.
- **Context.**
  · The CPS (§5) defines a Super Tag / commercial family as a navigation
    layer « assigned directly to the product, many-to-many », separate from
    the craft taxonomy and from the territorial univers (§2: « these two
    layers must stay separate »). Inheritance (§7) is for SEARCH keywords,
    from the most general level down to the product — not for Super Tags.
  · ADR-323 made a main tag inherit from a rayon. A rule is coarser than the
    decision it stands for: §4.2 shows one category (Dinanderie) whose Types
    belong to different families (a tray: Art de la table; a pendant lamp:
    Luminaires). The rule « Art du métal (133) → Tapis & Textile (203) »,
    written on 2026-10-02, put copper cups, ewers and bracelets under rugs.
  · Today: 10 families under « Familles commerciales » (202), 9 rules,
    917 links held by the ledger (143 added, 774 adopted), 22 manual
    exceptions; shelves on four families (ADR-326); placements of a tag on
    the home page, a rayon, a family or a univers (TagContext).
- **Decision.**
  1. **A main tag (Super Tag) is a COLLECTION**: products of any category
     gathered around what the customer wants (offer, set a table, light a
     room), not around what the product is. A product may be in several;
     a collection is never shown as a pill on a product card (§5).
  2. **A product is put in a collection directly**, by an employee. No rule
     from a category, a rayon or a univers puts it there; nothing takes it
     out but an employee. What a parent category or a univers page shows
     (« shop by: Luminaires, Art de la table ») is COUNTED from its products
     at display time and never stored.
  3. **The work is made light by tools, not by inheritance:**
     · bulk: filter products (category, Type, univers, badge, price), tick,
       « add to / remove from collection » — a one-off act, no living rule;
     · a suggestion on a product with no collection: « products of this
       Type are usually in … », computed from existing links, accepted or
       ignored with one click;
     · completeness: the list of active products in no collection.
  4. **A collection stays a PrestaShop category** under « Familles
     commerciales » — not a new entity. It keeps its id, URL, cover image,
     description, SEO fields, ps_facetedsearch filters and the theme's
     listing; the manual order is `category_product.position`. twizatags
     owns what a category does not know: which categories are collections,
     their seasonal window, their placements, their shelves, the tools above.
  5. **Seasonal collections** carry a start and an end. Outside its window a
     collection is not shown (doors, menus, listing) and its page answers as
     an inactive category does; its products are kept. No cron: the window
     is read when the collection is shown.
  6. **TWIZA Gift (201) and TWIZA Design (200) leave « Nos Univers »**:
     TWIZA Gift joins « Cadeaux & Coffrets » (209) — its product moves
     there and its URL redirects (301); TWIZA Design becomes a collection
     under 202 (same id, so its URL keeps working). Univers are origins and
     identities only (Boujaad, Zemmour, Fès…).
  7. **The first list is the CPS's eight** (203–210). « Beauté & Soin »
     (214) and « Produits du terroir » (215) exist with 255 and 216 products
     and their shelves; they are KEPT as they are until the owner decides,
     because removing them would empty pages customers reach. « Hicham
     Test » (249, empty) is the owner's.
  8. **Inheritance is retired, its links are kept (« frozen »).** Every
     link the ledger holds becomes an ordinary direct link: rules are
     withdrawn WITHOUT taking their links back (release reason
     `adr328_frozen`), exceptions are closed, the save hooks stop
     reconciling. The three tables stay, read-only, as history. The copper
     products that rule 203 ← 133 brought into « Tapis & Textile » are
     listed for the owner to move in bulk, not moved silently.
  9. **Shelves (ADR-326) stay**: a shelf is still derived from the product's
     family link and its Type; only the family link's origin changes (direct
     instead of inherited). Placements (TagContext) stay. ADR-324 (facet
     cache dropped on every link change) applies to the bulk tool.
  10. **Module.** twizatags takes from twizasolidarity the main-tags screen,
      the catalogue, placement, shelf and collection code and their tables
      (names kept, data not moved), as twizabadges did (ADR-327). Search
      keywords and their §7 inheritance are a later module (twizakeywords);
      marketing tags are undecided.
- **Supersedes** ADR-323 (inheritance), keeping its tables as history.
  **Amends** ADR-326 (a shelf follows a DIRECT family link).
- **Order of work.** (1) freeze inheritance and list the copper products;
  (2) move the code into twizatags; (3) bulk tool, suggestion, completeness;
  (4) seasonal window; (5) TWIZA Gift / TWIZA Design; (6) storefront:
  collection doors and the « shop by category » chips on a collection page.
  Each step FR + AR, tested, committed on its own.
- **Step 1 done — 2026-10-04 (owner: « نعم، ابدأ بالخطوة الأولى »).**
  `bin/taxonomy/freeze-inheritance.php --apply`: the 9 rules withdrawn, the
  917 ledger rows released as `adr328_frozen`, the 22 exceptions closed; the
  1 928 family and shelf links counted before and after, identical (the
  script stops, writing nothing, if one differs). `--rollback` restores the
  rows from the committed ledger. The screen fills a collection directly;
  `addRule()` and `includeProducts()` refuse. Then, on the owner's « نعم،
  أخرج منتجات النحاس »: the 10 copper products rule 203 ← 133 had added were
  taken out of « Tapis & Textile » (1240, 1242, 1248, 1249, 1252–1255, 1258,
  1260); each was already in its right collections.
- **Step 2 done — 2026-10-04 (owner: « ثم ابدأ بالخطوة الثانية »).**
  twizatags 1.0.0 (`Twiza\Tags`) holds the collections, their placements
  (`ts_tag_placement`, data kept), their shelves (ShelfMap, ShelfSync,
  ShelfSyncService), the screen `AdminTwizaTags` (the rights of AdminTsTags
  copied), the storefront (`ts_tag_strip`, `ts_families`, `ts_shelf_strip`,
  `ts_internal_crumbs`, the tag page, `tag_strip.tpl`) and the shelf sync on
  a product's save, guarded and never re-entered. twizasolidarity 1.73.0
  installs it, hands over the two product-save hooks, deletes AdminTsTags,
  and keeps « Nos Univers » and the Marketplace flag. The inheritance engine
  is deleted; `ts_tag_rule` is read by `RuleHistoryRepository` as history.
  `/module/twizasolidarity/tag` answers 301 to `/module/twizatags/tag`.
  `cli/shelves.php` replaces `cli/tag-inheritance.php` for shelves.
  Verified: 54 storefront pages (FR + AR: home, the families, shelves,
  rayons, univers, 16 tag-in-place pages) byte-identical before and after,
  apart from the tag page's own address; 40 product saves wrote no link; the
  shelf dry run is 0 everywhere; suite 30 046 assertions, 0 failed.
- **Step 3 done — 2026-10-04 (owner: « نعم، ابدأ بالخطوة الثالثة »).**
  On the main-tags screen of twizatags:
  · **bulk:** products filtered by any category, Type, product badge
    (twizabadges' tables, when it is enabled), name, and in / not yet in the
    collection; the count matched is shown and the first 300 listed; « add »
    and « remove » go through `TagCatalogueService::tagProducts()`. No price
    filter: the module reads no price (ADR-326's rule kept).
  · **suggestion:** `Domain\CollectionSuggestion` — a product's peers (same
    Type, else same default category, the product itself excluded) are
    counted per collection; a collection at least 70 % of at least 5 peers
    are in, and this product is not, is offered. Pure, writes nothing.
  · **completeness:** `CompletenessService` lists the active products in no
    collection (2 of 906 on 2026-10-04) and those missing an obvious one (10),
    each with its suggestions as boxes to tick; « Add the ticked
    suggestions » (edit right) fills each collection through tagProducts().
  Measured: the 10 suggestions include edible oils offered « Beauté & Soin »
  because most oils are there — a suggestion, rightly not a rule.
  Note for the next test: ps_facetedsearch drops its cache with TRUNCATE,
  which commits any open transaction; a rolled-back trial of an add is not
  rolled back. One trial link (product 1812 → 209) was removed by hand.
- **Step 4 done — 2026-10-04 (owner: « نعم، ابدأ بالخطوة الرابعة »).**
  twizatags 1.1.0: `ts_tag_season` (one row per collection: `starts_on`,
  `ends_on`, both inclusive and optional, `hidden_by_season`). Outside its
  window a collection is switched off through `Category::update()` — doors,
  menus, filters, sitemap and its own page follow (404) — and its products are
  kept; on the first day it comes back by itself. **The module only undoes
  what it did:** it switches a collection on again only when the season
  switched it off; a person who changes « active » by hand takes it from the
  season (a rename alone does not). No cron: the storefront header applies
  the windows at most once every 600 s, inside a try; saving a window applies
  it at once. A window is cleared by emptying its days, never deleted.
  Verified live on the empty « Hicham Test » (249): ended → off and 404;
  open → on; upcoming → off; end before start refused; cleared → on; then
  restored exactly (active, no row). No real collection was given a season.
- **Step 5 done — 2026-10-04 (owner: « نعم، ابدأ بالخطوة الخامسة »).**
  `modules/twizatags/bin/gift-design.php --apply` (ledger, `--rollback`):
  · **TWIZA Gift (201)** joined « Cadeaux & Coffrets » (209): its one
    product (1244) was already there; its 8 doors (tags placed inside it as a
    univers) were switched off; the category is switched off, never deleted;
    `/fr|ar/201-twiza-gift` answers 301 to `/…/209-cadeaux-coffrets`
    (twizatags 1.2.0, `actionDispatcher`, map in `TS_TAGS_MERGED`).
  · **TWIZA Design (200)** moved from « Nos Univers » (194) to « Familles
    commerciales » (202), last; same id, address and product; its 8 doors
    stay (a door inside a family). It now shows among the collection cards.
  · « Nos Univers » holds the five territorial univers; the public figure
    « univers » reads 5 (it read 7).
  Verified on the storefront, FR and AR: the 301s, TWIZA Design at 200 and
  among the families on the Marketplace page, neither left under Nos Univers;
  the nested tree consistent (0 children outside their parent's bounds).
- **Step 6 done — 2026-10-04 (owner: « ابدأ بالخطوة السادسة: خذ من طريقة
  موقع Etsy في طريقة العرض و البحث »).** Two things Etsy does, in twizatags
  1.3.0 and the theme:
  · **« Parcourir par type »** — Etsy opens a category with round photos of
    what it holds. On a collection with no shelves (a shelved one keeps its
    icon strip), one round photo per Type it holds (a recent product's
    cover), its name and count, most first, scrolling sideways; each opens
    THE SAME page filtered by that Type — the « Type » filter's own `q=`
    (`Domain\FacetQuery`, ps_facetedsearch's grammar), so the chips and the
    left filters agree and the chosen one is marked. Not drawn under two
    Types. The craft categories were measured and rejected as the basis:
    « Maison & Décoration » falls 125 of 125 in « Artisanat & Objets ».
  · **« Affiner par collection »** — Etsy refines a search without losing
    it. On the search page, « All » and each collection the matches fall in,
    with its count; a chip keeps the words typed and adds `tw_c`.
    `CollectionSearchProvider` wraps PrestaShop's own search (same matches,
    same order), filters, and cuts the page; on any failure it answers as the
    shop would. Only a SEARCH query is taken.
  Verified on the storefront, FR and AR, desktop and phone: the chips' link
  equals the filter's link (« Sac »: 28; « صينية »: 12, marked); « huile »:
  115 → Beauté & Soin 94, Terroir 21, Cadeaux 3; pagination keeps `tw_c`.
  Seen, not caused: the search page's `<link rel="prev|next">` in the head
  are malformed (`page=2?page=3`) with or without `tw_c` — left for its own fix.

### ADR-329 — The Marketplace page opens as Etsy opens its home

- **Date.** 2026-10-04. **Status.** **accepted** — the owner: « أريد أن أجعل
  من صفحة الماركت بليس https://twiza.pro/fr/2-accueil نسخة قريبة من الصفحة
  الرئيسية لموقع https://www.etsy.com/fr/ ».
- **Context.** etsy.com/fr (read 2026-10-04): a split hero (a coloured panel
  with a headline and a button, a photo, a side card), « interests » as big
  photo cards, a row of curated cards, a featured theme (heading + button,
  three photo tiles, six products with a price pill), « the deals of the
  day » as a sideways row, local shops, « What is Etsy? ». Our Marketplace
  was a dark photo band, two lists of text chips (families, univers), then
  the full listing with its filters.
- **Decision.** On the Marketplace root, FIRST PAGE and NO FILTER only,
  twizatags (`MarketplaceShowcase`, set as `ts_market`) feeds a full-width
  showcase that takes the photo band's place (theme `tw-market-home.tpl`):
  1. **hero** — the Marketplace category's own description, name and photo
     (BO ▸ Catalogue ▸ Catégories) in a split panel, and a side card for the
     featured collection;
  2. **« Nos collections à la une »** — the four largest other collections;
  3. **« Les univers de nos territoires »** — the territorial univers;
  4. **the featured collection** — in season (ADR-328 §5) when one is, else
     « Cadeaux & Coffrets » by its slug, else the largest: three of its Types
     as photo tiles (each opening the collection filtered by that Type) and
     six of its most bought products with their price;
  5. **« Les plus demandés »** — the ten most bought products, a sideways row;
  6. **« Qu'est-ce que TWIZA ? »** — three columns stating the shop's facts:
     created in Morocco, a solidarity model (each product's speciality called on to supply it), free delivery in
     Morocco paid in cash on delivery.
  The full listing with its filters follows, under « Toutes les créations ».
  Any other page of the listing, or any filter, shows the listing as before.
- **Rules kept.** No id and no catalogue copy in the theme; the featured
  collection by slug, never by id. Prices only through PrestaShop's own
  product presenter (the showcase's queries read none). No maker is named.
  A collection's photo is the best-looking cover among its twelve most
  bought — judged on the ORIGINAL file (short side, less a penalty for an
  extreme ratio), because PrestaShop pads every derived size to a white
  square and 153 of 906 covers are under 600 px — and a photo is shown once
  on the page; products with a cover under 400 px are left out of the rows.
- **Not done.** Etsy's local shops (our partners) are not shown here: the
  business model names no maker beside a product. No new BO field: the hero
  is the category's own; the featured collection follows the seasons.
- **Verified.** FR and AR (right to left), desktop and phone, live.

### ADR-330 — The collections stand under the header, as Etsy's sections

- **Date.** 2026-10-04. **Status.** **accepted** — the owner: « في هيدر
  الصفحة يجب أن تكون هناك قائمة بالوسوم الرئيسية كما في موقع etsy مع الحفاظ
  على القائمة الرئيسية للموقع الخاصة ببريستاشوب ».
- **Decision.** A second row inside the fixed header, under PrestaShop's main
  menu (ps_mainmenu, unchanged): every active collection holding a visible
  product, in the order of the categories in BO ▸ Catalogue ▸ Catégories (so
  the owner orders the bar by moving them, and a seasonal collection appears
  and leaves with its window), the current one — or the one whose shelf is
  being read — underlined. Set by twizatags (`ts_collection_bar`), drawn by
  `collection_bar.tpl`, included in the theme's header.
- **Offsets.** The header is two rows tall only when the bar is there:
  `--tw-top` = header + bar under `:root:has(#tw-catbar)`, else the header
  alone; the body offset and every « below the header » offset (sticky
  product column, the territories' anchors) read it. A page without the bar
  (module off) keeps its old offset. The product landing pages keep their
  own one-line header.
- **Phone.** The bar stays, scrolling sideways; the burger drawer opens over it.
- **Amendment to §6 — 2026-10-04 (owner: « اجعل TWIZA Gift مجموعة مستقلة »).**
  TWIZA Gift is a collection of its own, as TWIZA Design: moved from « Nos
  Univers » to « Familles commerciales », switched on, its 301 to « Cadeaux &
  Coffrets » lifted (`TS_TAGS_MERGED` now empty), the 8 doors step 5 had
  switched off inside it switched back on; product 1244 stays in both.
  `bin/gift-collection.php` (ledger, `--rollback`), TWIZA Design untouched.
  Moving a category made PrestaShop renumber its siblings: the collection
  order was put back (both `category` and `category_shop`), TWIZA Design and
  TWIZA Gift last, before the owner's test category. One product: no filter
  column yet (the facets rule).
- **Amendment to step 6 — 2026-10-04 (owner, after Etsy's hub pages).** The
  « Parcourir par type » circles are a GRID that wraps — eight per row, six
  below 1200 px or beside the filters, four on a phone — so every Type is in
  sight; no sideways scroll. And the collection bar (ADR-330), eleven names
  since TWIZA Gift, runs the full width, starts at its first name when it
  does not fit (auto margins, not justify-content:center, which cut the
  start off) and fits whole at 1440 px and wider.

### ADR-331 — Univers: a module of its own, defined by a geographic scope and categories, with Morocco as the first

- **Date.** 2026-10-04. **Status.** **accepted** — the owner, over several
  messages: « أريد أن أطور موديل العوالم »; « يمكننا أن نتصفح عوالم جهة ما،
  و سيكون التصفح عبر خريطة المغرب SVG … 12 جهة؛ قد يكون العالم مرتبطا بمدينة
  أو بدوار أو قرية »; « أريد أن يكون السلم الجغرافي داخل الموديل و لا يبقى
  داخل الموديل twizasolidarity »; « المدينة أو الجهة تكون صفحة متحكم في
  محتواها بطريقة قالب مسبق التحديد »; « يتم ربط العالم بطريقة تلقائية عندما
  تكون هناك شريك تحت فئة منتج معينة تحت مدينة معينة (مع امكانية الاستثناءات
  و التعيين اليدوي) »; « العوالم الأولى الخمسة الحالية و أيضا Cuivre de
  Fès »; « العالم مثله مثل الوسم الرئيسي مستقل تماما عن الفئات … له صفحة خاصة
  و تحديد جغرافي … قد يضم أكثر من مدينة أو جهة و قد يضم المغرب كاملا … العالم
  الافتراضي الأول هو عالم المغرب »; « شرط الفئة يبقى مع الشرط الجغرافي »;
  « في المرحلة الحالية » the Morocco univers is the Marketplace page.
- **Context.** Measured 2026-10-04: five univers categories under « Nos
  Univers », one product each, no description; a parallel feature « Origine »
  (shown as the « Univers » filter) on 6 products; territory stories in CMS
  pages (Bejaâd, Khémisset, « Nos univers ») unconnected to either; the
  geography (12 regions MA-01…MA-12 + « Non renseignée », 79 provinces,
  1 803 cities with empty latitude/longitude) in twizasolidarity, every one of
  the 205 active partners placed in a province and a city. A dry run of the
  linking rule (partner in the place × product in the category) gave 0–1
  product per univers by city and at most 6 by province: the rugs sit mostly
  in « Artisanat & Objets », and the partners near Bejaâd and Taznakht offer
  clothing and cosmetics — the rule is sound, the data is thin.
- **Decision.**
  1. **A new module, twizauniverse**, owns the univers AND the geography.
  2. **The geographic ladder lives in it**: region → province → city /
     commune → **locality** (new: douar, village, ksar, quarter; FR + AR name,
     its city, optional coordinates). The geography tables move from
     twizasolidarity with their names and data (as ADR-327 and ADR-328 did);
     twizasolidarity reads them through the new module.
  3. **A univers is an entity, not a category** — like a main tag, independent
     of the category tree — with its own page and a **geographic scope**: one
     or more places at any level (localities, cities, provinces, regions), or
     all of Morocco. Scopes nest: a univers whose scope lies inside another's
     is shown inside it. **The first, default univers is « Maroc »**, which
     holds every product, category and univers.
  4. **Membership rule (automatic):** a product is in a univers when a partner
     located INSIDE its scope offers it (approved or draft offer; archived
     ones do not count) AND the product lies in one of the univers' allowed
     categories (with their subtrees). **Manual inclusions and exclusions**
     override the rule, each with who and when. The engine plans before it
     writes (dry run), and keeps a ledger, so a run can be undone.
  5. **The first univers:** the five current ones (Tapis de Boujaad, Tissage
     Zemmour – Khémisset, Tapis d'Azilal, Tapis Beni Ouarain, Tapis de
     Taznakht) and **Cuivre de Fès**. Their categories under « Nos Univers »
     are replaced by the entities; their addresses answer 301 to the new
     pages.
  6. **Region and city pages** are module pages built on ONE predefined
     template whose content is edited in the module, FR + AR: hero (photo,
     name, one line, computed counts), the story, the univers of the place
     (computed), crafts and know-how (cards), products of the place
     (computed), a small map, links to the parent region and neighbours. An
     empty section is not drawn. The owner may supply its theme later.
  7. **Browsing by region on a map of Morocco** (SVG, 12 regions, to be
     supplied by the owner): a region with univers is coloured and counted;
     one without is grey.
  8. **« Maroc » is the Marketplace page** for now (`/2-accueil`).
- **Rules kept.** No maker is named on a product or univers page; a partner's
  location is internal data used to place a product. Nothing is sent outward.
  FR + AR with every string.
- **Order of work.** (1) twizauniverse created; the geography moved into it,
  with the locality level; (2) the univers entity, « Maroc » and the six
  univers, the old categories redirected; (3) the membership engine — dry run,
  apply, exceptions, manual — and the « Origine » filter fed from it;
  (4) region / city pages on the template, and their editor; (5) the map page
  when the SVG arrives. Each step tested, translated and committed on its own.
- **Step 1 done — 2026-10-05 (owner: « نعم، ابدأ بالخطوة الأولى »).**
  twizauniverse 1.0.0 (`Twiza\Universe\Geography`) holds the geography: the
  place classes (normaliser, validator, aliases, postcodes, region adjacency,
  locality resolution, the customer locality resolver), the import (sources,
  crosswalk, importer, `sql/geography/` and its artefacts), the two
  repositories, the region seeder, the screen `AdminTwizaGeography` (the
  rights of AdminTsGeography copied) and the five `geography-*` tools. The
  eight ts_geo_* tables kept their names and data. New: `ts_geo_locality`
  (+ `_lang`) — douar, village, ksar, quarter, other — under a city or
  commune, with optional coordinates, managed in the same screen.
  twizasolidarity 1.74.0 installs it and deletes AdminTsGeography; it keeps
  what is the allocator's (OfferProximity, SellerLocalityCompleteness,
  LocalityLadder), the shared DeletionOutcome and the geography integrity
  checks (they read its own source), and reads the tables in its joins.
  The approved policy identity is unchanged (version + parameters).
  Found on the way: the crosswalk was located by a path relative to its old
  folder; it is found from the new one (a broken import otherwise).
  Verified: 16 storefront pages (FR + AR: home, directory, six partners)
  byte-identical before and after; the geography, partners and sales-point
  screens render in FR and AR; a locality added, disabled and deleted through
  the screen, nothing left; `geography-coverage.php` runs from its new place.
- **Step 2 done — 2026-10-05 (owner: « نعم، ابدأ بالخطوة الثانية »).**
  2a — the entity (twizauniverse 1.1.0, `Twiza\Universe\Universe`): five
  tables (`ts_universe`, `_lang`, `_place`, `_category`, `_product`); a
  scope is any set of places at any level, and containment is ancestry
  (`Scope::holds`, `Scope::inside`) — univers nest without a declared parent.
  Data (`bin/univers-v1.php`, ledger + `--rollback`): « Maroc » (root, the
  whole country, category 2), the five carpet univers on their provinces /
  city with category 134, « Cuivre de Fès » on Fès with category 133; the one
  product of each old univers category kept as a manual member.
  2b — the storefront (1.2.0): `/univers` (the index, region by region, until
  the map of step 5) and `/univers/{rewrite}` (the shop's product list under
  the univers' photo, region, line, count and story, and the univers inside
  it); « Maroc » answers 302 to the Marketplace (§8); an unknown univers 404.
  The Marketplace showcase, the univers list of twizasolidarity and the
  public count read `UniverseDirectory`. `bin/univers-redirects.php` (ledger
  + `--rollback`) switched « Nos Univers » (194) and 195–199 off, set
  `TS_UNIVERSE_REDIRECTS` (194 → the index, each child → its univers, 301 in
  the visitor's language, from `actionDispatcher`) and pointed the main
  menu's « Univers » link at `/univers` (FR + AR).
  Found on the way: a `ProductListingFrontController` is not a
  `ModuleFrontController` — `$this->module` is null until fetched; and a
  `php_self` on it makes `FrontController::init` build the canonical link
  without the rewrite, which throws (500 on the web, fine from the CLI).
  « Cuivre de Fès » has no member yet (the copper products left the univers
  in ADR-328); empty univers are kept off the index and the showcase until
  the membership engine (step 3) fills it. The public count is therefore 5.
  Next: 2c, the back-office univers screen.
- **Step 2c done — 2026-10-05 (owner: « نعم، ابدأ بالخطوة 2c »).**
  twizauniverse 1.3.0: the screen `AdminTwizaUniverse`, beside the geography
  one and with its access rights. The list (scope, categories, products, open
  or not, and « hidden » when nothing is on sale); one univers: per active
  language its name, address, line, story, search-engine title and
  description; its photo; its scope (a region or a province from a list, a
  city, commune or locality found by typing — a place another of its places
  already covers is marked); its admitted categories; its products, added by
  searching name, reference or number. Rules (`UniverseRules`): the code is
  fixed once created; an address is what the route admits (the default
  language's is made from its name without accents, another language's
  defaults to it); « Maroc » keeps the whole country, is never switched off,
  never deleted; a univers an old address leads to is not deleted. The story
  is cleaned on save (`StoryHtml`: p, br, b/strong, i/em, lists, h3,
  blockquote, links in http(s)/mailto/site paths). A photo is checked by its
  content (JPEG/PNG/WebP, ≤ 8 MB, ≥ 1000 px wide) and stored in
  `img/twizauniverse/` — not in the module, which is code. A product the rule
  of step 3 adds is shown and not removable by hand (that will be an
  exclusion). Every write is POST, logged, and answered by a redirect.
  Corrected: the public count counted an empty univers; it now counts what a
  visitor can open (5).
  Verified from the CLI on a throwaway univers (created switched off,
  deleted, nothing left): every action and every refusal; the screen rendered
  in FR and AR. Not verifiable from the CLI: the browser upload itself
  (`move_uploaded_file`) — to be tried once from the screen.
- **Step 3a done — 2026-10-05 (owner: « نعم، ابدأ بالخطوة الثالثة »): the engine, built and NOT applied.**
  twizauniverse 1.4.0. `MembershipRuleQuery` finds, per univers, the products
  offered (approved or draft offer) by a partner that is approved, active and
  not a demonstration partner (the storefront's marker), standing inside the
  scope — its city, and that city's province and region — and lying in an
  admitted category's subtree. Partners have no locality: a scope of
  localities alone finds none. `MembershipPlan` (pure) turns that into what
  to add and take out: a « manual » row is never touched, an excluded
  product never added (and its « rule » row taken out). `MembershipRepository`
  writes a run and its ledger (`ts_universe_run`, `_run_change`) in one
  transaction; only the newest open run can be undone, a row touched since
  is left, a univers deleted since gets nothing back. Exclusions
  (`ts_universe_exclusion`) keep who, when and why; putting a product in by
  hand lifts its exclusion and makes a « rule » row the person's.
  Automatic (owner: « بطريقة تلقائية »): no cron on this host, so every
  request may run it — at most hourly, from actionDispatcher, never breaking
  a page — and the screen runs it for a univers whose scope or categories it
  changes. It starts OFF (`TS_UNIVERSE_AUTO`), and an undo pauses it.
  The screen: per univers, what the rule would add (with the partner behind
  each — employees only) and take out, and « Apply »; « Exclude » on a rule
  row, the exclusions with « Lift »; on the list, the pending changes per
  univers, the automatic switch, the runs with « Undo ». CLI:
  `bin/membership.php` (dry run, --apply, --runs, --rollback).
  Dry run on the real univers: ONE addition in six — #1250 « Tapis
  Boucherouite » (Coopérative Al Qods, Boulemane/Taza) into « Tapis Beni
  Ouarain ». The category condition is what starves it: the univers admit
  134/133 (6 and 11 products) while 13 of 24 rugs and 9 of 13 copper pieces
  sit directly in « Marketplace »; no partner stands in the city of Fès. Not
  applied: the owner decides how to widen the condition.
  Incident in the trial: the automatic-run test ran over ALL univers and put
  #1250 on the public « Tapis Beni Ouarain » page from 01:13:34 for about
  three minutes; undone through its own ledger. Its undo then gave 66 rows
  back to the deleted probe univers (deleted by hand; the undo now refuses).
  The trial's univers, rows and runs are all gone; the ledger is empty.
- **Option 1 done — 2026-10-05 (owner: « نعم، طبّق الخيار الأول »): product types, and the first run.**
  twizauniverse 1.5.0, `ts_universe_feature`: beside its categories a univers
  admits product types — values of a product feature (« Type », « Matière »).
  A product qualifies when it is in an admitted category's subtree OR of an
  admitted type; the geographic condition stands as before, and a univers
  with neither categories nor types finds nothing. Editable in the screen
  (« Admitted product types »; a change is followed by the rule when it runs
  automatically). `bin/univers-types.php` (ledger + `--rollback`, values
  found by feature name and value, never by id): the five carpet univers no
  longer admit « Univers du Tapis » (134), where #1250, a boucherouite, sits;
  they admit Zerbia (Boujaad, Azilal, Beni Ouarain) or Zerbia + Hanbel
  (Zemmour – Khémisset, Taznakht, whose present members are hanbels).
  « Cuivre de Fès » keeps 133 and admits Matière = Cuivre.
  Dry run: one addition — #2021 « Tapis Moderne Élégance Contemporaine »
  (Type Zerbia; a real partner in Afourer, Azilal province; draft offer) into
  « Tapis d'Azilal ». Applied as run 1 (`bin/membership.php --rollback=1`
  undoes it); automatic runs switched ON. Still thin, and why: the partners
  near Boujaad, Beni Ouarain and Taznakht offer no zerbia or hanbel, and no
  partner stands in the city of Fès — the data, not the rule.
- **Step 3b done — 2026-10-05 (owner: « نعم، ابدأ بربط فلتر Origine »).**
  twizauniverse 1.6.0: `ts_universe.id_feature_value`. The product feature
  « Origine » — the theme shows it as the « Univers » filter — now mirrors
  the univers: a product carries a univers' value exactly when it is in that
  univers (rule or hand) and the univers is open. `OriginSync` runs after
  every membership run, every write in the univers screen, every undo, and
  as the hourly repair; it touches only the values mapped to a univers, and
  drops the filter cache after a change, outside any transaction. A univers
  gets its value (named after it, every language) with its first member;
  deleting a univers takes its value off every product first.
  `bin/origin-v1.php` (ledger of every « Origine » row + `--rollback`): the
  five existing values adopted by the five carpet univers, names kept; first
  sync +1 −1 — #2021 now « Azilal »; #2004 « Miel de Daghmous » loses
  « Azilal »: a honey is not in « Tapis d'Azilal », and under a filter named
  « Univers » it showed among its rugs. Its place of origin is not lost: it
  is in the ledger, and belongs to a univers of its own (a terroir one) if
  the owner wants one. Verified: the filter on 203 and the Marketplace in FR
  and AR — « Azilal (2) », filtering shows #1251 and #2021.
  The owner's earlier « migrate the six products as manual members » was
  NOT done for #2004, for the reason above; the other five were members.
  Incident: a ROLLBACK trial of the value creation was committed by
  `FeatureValue::add()` itself; value 159 was removed by hand, nothing
  carried it.
- **Step 4 done — 2026-10-05 (owner: « نعم، ابدأ بالخطوة الرابعة »).**
  twizauniverse 1.7.0. The pages of the places, ONE template (§6):
  `/region/{id}-{name}` and `/ville/{id}-{name}` (FR + AR; the id because
  Morocco has more than one city of a name; a wrong name answers 301).
  Every region has a page (twelve; 60–96 products each, measured); a city
  has one only when it has products (180 cities) or a page published by an
  editor — 1 800 empty city pages would be thin content; a page switched off
  is no page (404). Indexed only with products or written words.
  Drawn top to bottom, each part only when it has something: the hero
  (photo, where it lies, name, line, counts of creations, partners and
  univers, the parent region), the story, its univers (inside a region; for
  a city, holding it or inside it), « crafts and know-how » cards, its
  creations (the shop's listing, sorting and paging), its towns (a region)
  or nearby towns (a city), the regions around (RegionAdjacency). Products
  of a place = offered by a partner standing in it on the membership rule's
  terms (approved, active, never a demo partner; approved or draft offer),
  shown by the shop. Partners are counted, never named. The map waits for
  the SVG (step 5). The /univers index lists the twelve regions and links
  its region headings; a univers page links its region.
  The screen `AdminTwizaPlacePage` (« Pages des lieux », rights of the
  geography screen): the twelve regions and the cities that have a page,
  a city search to start one; per place: on/off, line, story, search-engine
  words, photo (≥ 1000 px), cards (title, text, picture ≥ 600 px, order,
  shown). Texts cleaned on save (StoryHtml); every write POST, logged,
  redirected. Tables `ts_place_page`, `_lang`, `ts_place_card`, `_lang`.
  Verified: region and city pages FR/AR, desktop and phone; the screen's
  every action and refusal on Fès kept switched off (404 throughout); a
  written page with story and cards published for a screenshot at an
  unlinked address (Fès has no products) and deleted at once — no row left.
  Fixed on the way: « Newest » is not a core string (it showed in English):
  the module's own « Newest first », on the univers page too.
- **Step 5 ready — 2026-10-05 (owner: « أكمل »): the map, waiting only for its drawing.**
  Everything around the SVG the owner will supply (§7) is built, so the
  map appears the moment it is uploaded. `RegionMapSvg` (pure) rebuilds an
  uploaded SVG from an allowlist — shapes, groups, titles, geometry and
  paint; no script, style, on*, href, image, foreignObject, url(), DTD or
  entity — unwraps links around regions, turns a size into a viewBox, and
  finds the regions by the ISO codes the geography already holds (MA-01 …
  MA-12; « MA01 », « ma-1 », « MA_12 » read alike); what is missing is
  reported, a drawing with none is refused, an empty file too (PHP 8
  throws on it). `RegionMap` keeps it in img/twizauniverse/ and cleans it
  again on every read; on /univers each region becomes a link to its page,
  titled with its name, univers and creations, COLOURED when it holds
  univers, GREY otherwise (CSS beats the drawing's own fills). The list of
  regions under it now carries the counts too. Upload, inspect (found /
  missing), replace, delete: « Pages des lieux ». No map, no map drawn.
  Tested with a twelve-rectangle stand-in in a temporary folder — never in
  the live one: four regions coloured (Fès-Meknès, Rabat-Salé-Kénitra,
  Béni Mellal-Khénifra, Drâa-Tafilalet), eight grey, scripts and a
  javascript: link removed. Not testable from the CLI: the browser upload.
- **Step 5 done — 2026-10-05 (owner: « في صفحة العوالم يجب إضافة قسم يظهر خارطة المغرب … في ملف morocco-regions-map.zip … »).**
  The owner's kit (a Laravel integration: SVG, regions.json, Blade, CSS,
  JS, a prompt) was read for what serves this shop: the drawing — twelve
  paths, viewBox 0 0 1912 1939, each region wrapped in a link named by its
  slug. `RegionMapSvg` now reads a region from its slug too (the kit's and
  this shop's « l-oriental ») and passes a link's region to its first shape;
  the link, its title and the style are dropped. The drawing is « Régions du
  Maroc 2016 » by Abdelmajid FETTAH, CC BY-SA 4.0, via Wikimedia Commons
  (verified on Commons): kept as received in views/img/map/ with a README,
  installed by `bin/map-v1.php` (ledger + `--rollback`) with the credit the
  licence requires, printed under the map and editable in « Pages des
  lieux » (text + https address).
  /univers has the section « Explorez le Maroc région par région »: the map
  (regions with univers in the accent colour, the others grey, each a link
  to its region page) beside the list of the twelve regions with their
  creations and a link to each of their univers; on a phone, the map first.
  A small script adds a tooltip (name, univers, creations) on pointer and
  keyboard focus and lights the region in the list and the map together;
  without it every region keeps its title and its link.
  Incident: replacing the old regions block, the splice looked for the end
  marker « {/if} » and matched a more indented one inside the block; the
  orphan lines left /univers answering 500 for about ten minutes until it
  was seen. Fixed; test 1045 checks the template's balance. Lesson: look at
  the live page right after a template edit, not at the end.
- **Map credit removed — 2026-10-05 (owner: « قم بإزالة العبارة : Carte : « Régions du Maroc 2016 » … »).**
  The credit under the map was emptied through « Pages des lieux » (logged),
  at the owner's request, after being told that CC BY-SA 4.0 requires the
  author and the licence wherever the drawing is shown. The drawing is still
  in use. Open: either credit it elsewhere in a reasonable manner (a credits
  page linked from the footer satisfies the licence), or replace it with a
  drawing that does not require attribution. `bin/map-v1.php` still holds
  the credit text; re-running it, or filling the screen's field, restores it.

## ADR-326 addendum — « Maison & Décoration » gets its shelves (2026-10-05)

- **Owner:** « طبّق رفوف Maison & Décoration », after asking why the family had
  no « Catégories » filter: ps_facetedsearch lists the CHILDREN of the page's
  category, and 204 had none — its products sit, as everyone's, in the
  coarse business tree under « Univers du Maroc » (« Artisanat & Objets »).
- **Types first.** 47 of the 125 had no `Type`; each was proposed from its
  name and description and approved (`bin/catalog/types-maison-deco.php`,
  ledger + `--rollback`): 13 new values (FR/AR/EN — Tableau, Bougie, Boîte,
  Porte-menu, Salon, Fauteuil, Salle à manger, Pouf, Table, Banc, Revêtement,
  Tajine, Ustensile); 2133, a side table typed « Plateau », became « Table ».
- **Eight shelves** in `ShelfMap` (250–257): Tapis · Coussins & plaids ·
  Vannerie · Table & cuisine · Tableaux & déco murale · Bougies & lumière ·
  Objets & rangement · Mobilier & aménagement — created and filled by
  `split-family.php --family=204` (120 links, `rollback-family-204.json`),
  filters by `facets-family.php` (« Catégories » on 204, the family's set on
  each shelf). Six new icons in the shelf strip, keyed by slug.
- **Not ranged:** the three « Coffret » (as in every family); « Tapis en
  cuir » (1930) and « Cadre photo numérique » (1999, no Type) — the owner's
  questions are still open, with a third: whether the salons and dining sets
  also go into the empty family « Mobilier » (208).
- **Seen, not changed:** three descriptions name a maker (« Coopérative
  Rim », « Belkhir Cuir », « l'artiste Souad »), against the rule that no
  maker is named on a product page; reported to the owner.
- **Owner's answers — 2026-10-05 (« ضع Tapis en cuir في رف الزرابي وأضف الصالونات إلى Mobilier »).**
  « Tapis en cuir » (1930) ranges on « Tapis » in both families it is in
  (ShelfMap: 217 in 203, 250 in 204), linked by ShelfSync (+2, nothing
  taken). The six products of Type « Salon » joined the collection
  « Mobilier » (208), which had none — it now shows in the collection bar
  (`twizatags/bin/salons-mobilier.php`, by Type, ledger + `--rollback`). Only
  the salons: the armchair, the pouf and the dining sets were in the
  question, not in the answer. « Mobilier » has no filter: six products of
  one Type pass only « Style » under the rule. Still open: « Cadre photo
  numérique » (1999); the makers named in three descriptions.
- **ADR-330 addendum — 2026-10-06 (owner: « أحتاج أن تظهر الوسوم التي تظهر في هيدر الصفحة تحت القائمة الرئيسية بشكل مميز … كبطاقات كما تظهر الوسوم عند تصفح وسم رئيسي »).**
  The collection bar under the header is no longer a row of underlined
  links: each collection is the same pill as the tags on a tag page
  (`.tw-tag`: thin border, white, orange tint on hover, solid orange when
  current), on a light cream band, so it reads apart from PrestaShop's main
  menu. 52 px high (48 px under 1080 px); it still scrolls sideways when
  the names do not fit. Classic's « #header a » outranks any class, so the
  pill's colours are restated at #header's weight. Tried in the live page
  by injected CSS before it was written.

## The business tree — 2026-10-06 (owner: « نعم، أوافق على القرارات الأربعة كما أوصيت »)

The CPS (« CPS_TWIZA_Taxonomie_Marketplace_Detaille final ») asks for a tree
of what a product IS, apart from the tags (collections, ADR-328) and the
univers (where it comes from, ADR-331). It now stands under 186:

- **Decision 1 — eleven parents.** The six trades of the 2026-09-26 split,
  the CPS's Art du Textile / Art du Métal / Art de la Terre, Art du Bois,
  Vannerie, Décoration & objets; 28 categories created, 133 and 134 moved
  under the tree (their Arabic names already said so), the empty 187, 188,
  189 and 193 reused.
- **Decision 2 — the tree stops at the category.** The product's Type stays
  a characteristic; the tree does not repeat the 801 Types already entered.
- **Decision 3 — the default category moves.** 783 of 906 active products
  now have their business category as default, so their address and
  breadcrumb follow it; every old address answers 301
  (PS_CANONICAL_REDIRECT = 2 since 2026-10-05).
- **Decision 4 — « Univers du Maroc » is « Art du Maroc »** in French, as in
  Arabic and in its address.

**Placement is read, never guessed:** by Type; a Type two trades share
(Huile, Poudre, Plantes séchées, Ceinture) by the trade the product is
already in; a craft object of no stated matter (Plateau, Mug, Tajine, Lampe,
Boîte) by its Matière. **Additive:** 744 links + 78 parent links (the facet
« category » counts direct links only), no link removed; « Artisanat &
Objets » (213) keeps its 134 as the catch-all. 95 filter rows.
`bin/taxonomy/business-tree.php`, ledger `business-tree.applied.json`
(403 on the web), `--rollback` puts everything back, positions included.

**Not placed — 123, listed for the owner:** 105 with no Type, 11 « Plateau »
and 1 « Lampe » with no matter, 6 « Coffret » (several trades).

The default category is also kept in the shop row, so the script names
`product_shop` — in one function, writing `id_category_default` only.
Test 637 exempts that function and nothing else, and fails if it writes
any other column (tried by mutation). Test 1046 holds the rest.

## The split modules stand alone — 2026-10-06 (owner: « نعم، ابدأ بالخطوتين الأولى والثانية »)

twizabadges, twizatags and twizauniverse had left this module in their code
(ADR-327, 328, 331), but not in their data: this module still created their
16 tables, and twizauniverse and twizacontent still read this module's
tables and files. Both ties are cut.

**1 — one owner per table.** The eight `ts_geo_*`, the four `ts_badge*`
and the four `ts_tag_*` leave `sql/install.sql` and the owned, business and
schema-version lists (versions 24, 39, 43 and 62 now introduce nothing
here; their tables kept their names and data). Each is created by its own
module's install.sql; the three tables of the retired tag inheritance move
to twizatags, which reads their history. The geography is read here every
day, so **twizauniverse is a declared dependency** (`$this->dependencies`);
the badges stay optional behind BadgesModule.

A fresh-install simulation (each module's install.sql, split the way that
module splits it, under a throwaway prefix, compared column by column with
the live tables) found two installs that had never worked, hidden because
the tables already existed: twizauniverse's `ts_geo_alias` was cut off in
the middle of a comment, and two `;` inside `--` comments split this
module's POS statements so `ts_pos_discount` was never created. Both fixed
first, in their own commits; now 98 + 23 + 4 + 5 tables, 0 differences.

**2 — asked, never read.**
- twizauniverse 1.8.0 creates `actionTwizaUniversePartners`; this module
  answers with `PartnerUniverseProvider` (supply, partners, usage) and
  applies its own rules first — which partner is public, which offer
  counts, where a partner stands. The membership rule, the place pages and
  the geography deletion guard use the answer. Checked against the old
  code on every univers, region, province and city: 11 377 comparisons,
  0 differences.
- **No answer is not an empty answer.** If a module registered on the hook
  does not answer (disabled, broken) — or none is registered — the supply
  is NULL: the membership engine plans nothing and writes nothing (it
  would otherwise take every product out of every univers on the next
  hourly run), the place pages show no product, and a place cannot be
  deleted (« partners_unanswered »).
- twizacontent 1.5.0 creates `actionTwizaPublicFigures` and asks; this
  module answers with PublicFiguresService. twizacontent no longer loads a
  file from this module — which also failed silently whenever this module
  had not been loaded first. Figures unchanged (10 · 8 · 906 · 12 · 5).
- The geography screen's blocked-deletion message now reads « label
  (count) » in FR and AR — the labels were untranslated keys, and an Arabic
  count never stands before its noun.

Noted, not changed: « filières » on the home page reads 12 since the
business tree — it counts the categories directly under 186.

Test 1047 holds all of it; 59, 87, 571, 589, 637, 1018, 1040, 1041, 1043 and
the hook lists were restated, not loosened.

- **ADR-331 addendum — « Nos univers » back as the category page; the new pages kept, unpublished — 2026-10-12 (owner: « أعيد صفحة عوالم كما كانت سابقا مع الحفاظ على ما وصلنا إليه في الصفحة الجديدة في صفحة غير منشورة »).**
  Owner's choices: the old page is the category « Nos Univers » (194) with
  its five rug univers; /univers stays open without a menu link; « Territoire »
  goes back to the CMS page « Territoires » (14); the univers, region and city
  pages are hidden from visitors. Done by the two scripts' own ledgers
  (`univers-redirects.php --rollback`, `menu-territoire.php --rollback`):
  194–199 active again (groups untouched: `groupBox` null leaves them), the
  301s removed, the menu links restored. New switch
  `TS_UNIVERSE_PAGES_PUBLIC` (`PageVisibility`, on the univers screen), set
  to 0: /univers/{code}, /region/…, /ville/… answer 404 to a visitor and show
  to an employee logged into the back office (psAdmin cookie), noindex. While
  unpublished, the Marketplace's univers cards are 194's children again. Each
  of the five has 1 product today. Nothing deleted: publishing again is one
  button plus re-running the two scripts with `--apply`. Test 1074.
  · Corrected the same day (owner: « أقصد أن يعود رابط القائمة Univers هو
    content/13-notre-univers »): the menu's « Univers / العوالم » link leads
    to the CMS page « Nos univers » (13) in FR and AR — EN already did. What
    the owner meant by « the page as before » was that link.

### ADR-332 — Keywords become their own module: a word is written once on its source, every word knows its sources, and the engine runs by itself once the owner switches it on

**Context — 2026-10-06 (owner: « حسنا قم بالخطوات الثلاث »).** The third of
three steps after the split modules stood alone: (1) the catalogue scripts
left `bin/` for twizatags, (2) each split module took its own tests, (3) the
search keywords of CPS §7 got a module. What existed: a screen of decisions
(`AdminTsTaxonomy`, two tables, both empty), and an engine run by hand
(`bin/taxonomy/inherit.php`) reading its vocabulary from a PHP file — idle
since 2026-09-29, with 4 206 words waiting on 176 products and 621 links to
take out on 24.

**Decision.**
1. **`twizakeywords`** owns `ts_taxonomy_word` and `ts_taxonomy_exclusion`
   (names and rows kept) and three new tables: `ts_keyword_source` (the
   words each source hands down, per language or all, stamped removed, never
   deleted), `ts_keyword_term` (a term looked for in a product name) and
   `ts_keyword_managed` (every word the engine wrote — the registry that lets
   it take a synonym out, T08, and never a word a person typed).
2. **Sources:** a category (its whole SUBTREE — R4; today identical to the
   direct link, the business tree linked every product to its parents), a
   feature value, a term in the name, and any kind another module answers
   for through `actionTwizaKeywordSources` — the univers, answered by
   twizauniverse 1.9.0. This module reads no other module's table.
3. **The engine** (`KeywordEngine`) is inherit.php's rules, unchanged: union
   of the sources, then the words declared not inheritable, then R8, then a
   diff against `ps_product_tag` that never touches a typed word. **Checked
   on the live catalogue: the same plan, word for word** (kept 15 968, the
   same 4 206 additions on the same 176 products, the same removals).
   A plan is NULL when a provider does not answer — no silence is read as
   « this product is in no univers ».
4. **It is installed OFF** (`TS_KEYWORDS_AUTO = 0`). Switched on, it follows
   a product save (after the form wrote its categories, on both product
   pages) and runs a batch of 60 every 5 minutes, in the back office only.
   « Apply now » writes 120 products per click.
5. **The screen** (`AdminTwizaKeywords`, the old screen's rights inherited,
   the old tab deleted by twizasolidarity 1.76.0): the engine's plan with a
   sample, the sources editor, one product explained, the word flags, R8.
   The product page shows « Tags hérités » read-only with each word's
   sources (CPS §13), through `displayAdminProductsExtra`.
6. Seeded once from inherit.php's vocabulary (`data/seed-vocabulary.php`,
   529 words on 125 sources; three value names exist nowhere in the shop),
   matched EXACTLY — the column's collation ignores accents and the old
   array lookup did not.

**Not done, said:** the Arabic search still finds Arabic words only through
PrestaShop's transliteration (TAXONOMY_PHASE2's open question); the business
categories have no words yet; the 4 206 waiting words are the owner's to
apply.

**Tests:** twizakeywords 982, 1048–1053 (its own suite); twizauniverse 1054;
twizasolidarity 982 keeps the migration's history; mutation: dropping the
« typed by a person » guard fails four assertions.

## ADR-332 addendum — Arabic search: ʿayn and hamza (2026-10-06, owner: « عالج البحث بالعربية »)

**What was believed:** Arabic search failed because PrestaShop transliterates
Arabic (TAXONOMY_PHASE2's open question). **What was measured:** the
transliteration is harmless — the index and a query agree — except for two
letters. PrestaShop's search page (`SearchProductSearchProvider`) calls
`replaceAccentedChars()` on the query BEFORE `Search::find()`, and
`sanitize()` then strips the marks that transliteration produced for ع (ʿ,
U+02BF) and ء (ʾ, U+02BE) as punctuation. The index transliterates once, after
that stripping, so it keeps them. Every Arabic word with ع or ء therefore
found nothing (« عسل » → `sl`, too short; « بجعد », « ماء », « العناية ») or
the wrong thing (« زعفران » → `z fran`, matching any word beginning with
« fran »). 19 of the 89 Arabic words in active product names and short
descriptions; 84 of the 5 846 words in the Arabic index. Words without those
letters (زربية, جلابة, أركان) always worked.

**Decision:** twizakeywords 1.1.0 ships `override/classes/Search.php`:
`sanitize()` carries ʿ and ʾ through as a letters-only token and puts them
back. Nothing else changes — every other string goes to PrestaShop's own
sanitize untouched; no reindex (the index already held the right form).
After: 0 of the 89 words disagree with their index form; عسل → the honeys,
بجعد → the Boujaad rug, ماء, العناية, صناعة found; Latin and French queries
unchanged. Topic 1055 proves it by behaviour; removing the protection fails
three assertions.

**Also:** the « no results » page printed « Search » and « Or start from one
of our families: » in English on BOTH languages — translated (FR + AR) in
`qb0j_translation`, the table the back office's translation screen writes.

**Seen, not changed (the owner's):** the source « Type · Épices » hands down
« safran / زعفران / saffron » to all 36 spices, so a saffron search lists
cumin and pepper after the saffron — the argan mistake of D4 again (an
ingredient is not a type). Moving those three words to a name term
(« safran ») is one edit on the keywords screen. And an old address
`/ar/recherche?s=…` redirects to `/ar/بحث` without the query — no page links
to it; the search form uses `/ar/بحث`.
- **Saffron moved — 2026-10-06 (owner: « ok »).** `twizakeywords/bin/saffron-v1.php --apply`:
  « safran / زعفران / saffron » taken off « Type · Épices » (stamped, kept) and
  given to the name term « safran ». Only those three words were written:
  34 products, +45 words, −261 links (the spices lost them, the 12 products
  whose name says saffron — the saffron itself, soaps, creams, smen, khôl —
  carry them). The engine's other pending words (4 206 / −621) untouched.
  A saffron search, in Arabic and French, now lists those 12 alone. Ledger
  `saffron-v1.applied.json`, `--rollback` puts sources and tags back.
- **Applied and switched on — 2026-10-06 (owner: « طبّق الكلمات المنتظرة وشغّل التلقائية »).**
  `ps_tag` / `ps_product_tag` / the registry saved first to
  `../twiza-tools/backups/tags-before-keywords-apply-20261006-164515.json`
  (48 372 links). Three batches of 60: +4 206 words, −621 links, 0 failures —
  the plan announced, exactly. Plan now empty (17 298 in place, 51 957 links on
  908 products, every active product indexed). `TS_KEYWORDS_AUTO = 1`: the
  engine follows every product save and runs a batch of 60 every 5 minutes
  while the back office is in use.

### ADR-333 — Super Tags: a tag is an index over the categories, chosen among the parent's (twizasupertags)

**Context — 2026-10-06.** The owner switched TWIZA Tags principaux (twizatags,
ADR-328) off — « لم أقتنع تماما بالفكرة » — and kept it aside, data intact.
With it stopped: the collection bar under the header, the shelf sync, the 301s
of merged categories, the collection-narrowed search. The collection
categories (203–210) still answer as ordinary categories with their filter.

**Decision (owner's design, three answers given 2026-10-06).**
1. A **tag** has a name per language and belongs to one **type**; the type
   says where its tags are shown (the Marketplace, the bar under the header,
   the chips of a tag page — switches, filled by the owner).
2. A tag is given to **categories**, never to a product. **A product carries
   the tags of its DEFAULT category** (owner) — not of every category it is
   linked to, because the business tree links each product to its parents too.
3. A category chooses **among its parent's tags**; a top category (directly
   under the shop's home) among all. Taking a tag off a parent takes it off
   every category under it (the screen says how many first); a category moved
   under a parent that lacks one of its tags loses it (« prune », offered on
   the screen when the tree no longer agrees). Every assignment and removal
   is logged with its reason.
4. The tag page's filter is **built by this module** (owner), not borrowed
   from ps_facetedsearch, which only serves category pages.
5. Module name **twizasupertags** (owner).

**Phase 1 done:** tables, rule, screen (« Super Tags » in Setup), FR + AR;
installed with `bin/console`, tables empty. Tried end to end on the live tree
with test rows (186 → 188 → 134: a refusal, the warned counts, the cascade
logged), then the rows deleted. Tests 1056–1057 (its own suite); a mutation
of the rule fails three assertions.

**Waiting on the owner:** the real types and where each shows; one example of
the chips on a tag page. **Next phases:** (2) the field in the category form,
(3) the tag page and its chips, (4) the filter, (5) the places.
- **Phase 2 done — 2026-10-06 (owner: « نعم، ابدأ بالمرحلة الثانية »), twizasupertags 1.1.0.**
  PrestaShop's own category form (create and edit) has a « Super Tags » field
  (`actionCategoryFormBuilderModifier`, shown by the template's `form_rest`):
  every tag as a checkbox, grouped by type, the category's own checked. A
  script (`displayBackOfficeCategory`) shows only what the chosen parent
  carries — all of them under the home — follows the parent as it changes in
  the tree, and unchecks what it hides (tried in Chromium: four parents, four
  right answers). The save (`actionAfter{Create,Update}CategoryFormHandler`)
  checks the rule again: unchecked tags leave with their cascade, the subtree
  is pruned in case the parent changed, the checked ones are given only when
  allowed (a refused one is logged). A deleted category's assignments go
  (`actionCategoryDelete`, children included). Tried on the real form service
  with test rows, then deleted. Test 1058.
- **First types and tags — 2026-10-06 (owner: « أنشئ الأنواع (النوع 1 والنوع ب) والوسوم الرئيسية الخمسة التي جاءت في كراس الورد »).**
  Through the screen: types « Type 1 / النوع 1 » (type_1) and « Type B /
  النوع ب » (type_b), shown nowhere yet; the five Super Tags of the CPS
  (§ table « Super Tags / Familles commerciales »): Tapis & Textile, Maison &
  Décoration, Art de la table, Luminaires, Cadeaux & Coffrets — Arabic names
  taken from the collection categories 203, 204, 205, 206, 209 — all five in
  Type 1. No category carries them yet. A tag's address folds Latin accents
  (maison-decoration), as product addresses do since 2026-10-05.
- **Containers, places, and the first assignments — 2026-10-06 (owner: « ابدأ بالفئة العليا فن النسيج · 1. الشريط تحت الهيدر · 2. النوع أ هي التي تظهر »).**
  The owner called « Art du Textile » a TOP category, but it sits under « Art
  du Maroc », the default category of the 122 products still without a
  business category (figs, olives, clothes): giving « Art du Maroc » a tag so
  its children could choose it would have tagged those 122. So a category can
  be made a **container** (setting `TS_STAG_CONTAINERS`, on the screen; only a
  child of the home): it carries no tag, its children are top and choose
  among all. « Art du Maroc » is the first. Type 1 is « النوع أ / Type A »,
  shown in the bar under the header and as chips. Given: Art du Textile,
  Tapis, Linge de maison ← Tapis & Textile + Maison & Décoration (the CPS's
  example for rugs and textiles); Tissus ← Tapis & Textile. So Tapis & Textile
  holds 52 products (by their default category), Maison & Décoration 47.
- **Phase 3 done — 2026-10-06 (owner: « نعم، ابدأ بالمرحلة الثالثة »), twizasupertags 1.2.0.**
  A tag's page at `/tag/{id}-{name}` — the Arabic address too
  (`/ar/tag/1-الزرابي-والنسيج`, PrestaShop's own rewrite pattern): its
  products (by DEFAULT category, active and visible, sorted and paged by the
  shop), and above them the chips — the active tags of a chips type carried
  by the same categories, each with the products in common; « All » undoes
  the chip; a narrowed page is noindex, an unknown chip is ignored, a wrong
  name 301s, an unknown tag 404s. The bar under the header lists the tags of
  a header type that hold a product, in the collection bar's own row and
  classes, the current one marked; the theme draws it only when the old bar
  is empty. Live: Tapis & Textile 52 (chip Maison & Décoration 47 — page 4
  holds 11, 36 + 11), Maison & Décoration 47; Art de la table, empty, is not
  in the bar. Seen in Chromium, FR, AR and phone width. Test 1059.
  Phase 4 (the filter beside the listing) next.
- **Phase 4 done — 2026-10-06 (owner: « اوكي » to Univers, Type, Matière, Prix), twizasupertags 1.3.0.**
  The filter beside a tag's products: the category page's four facets, in
  its order and with its names (FR Univers · Type · Matière · Prix, AR
  العوالم · النوع · المادّة · السعر), read from the same places — features 6
  « Origine » (kept by twizauniverse), 7 Type, 4 Matière, and the price from
  ps_facetedsearch's own `layered_price_index` (this module computes no
  price). A facet's values are OR'd, facets AND'd; each value is counted with
  the OTHER filters applied, and a value no product carries is not offered;
  a facet with one value and nothing ticked is not drawn. **Every value is a
  link** (`?type=56,59&matiere=64&prix=100-500`): shareable, undone by the
  back button, no JavaScript needed; the price is a GET form whose hidden
  fields carry the chip and the sort. The panel lands in
  `$listing.rendered_facets` and the active chips in
  `rendered_active_filters`, so the theme's « Afficher les filtres » button,
  its phone drawer and the shop's ajax sort/paging work as on a category
  page; the layout is left-column. A filtered page is noindex; values not on
  the page are dropped from the address; a hand-typed price that leaves
  nothing says « Aucune création ne correspond à ces filtres. » with the way
  back. Its stylesheet is `views/css/tag.1.css` — the number is bumped on
  every edit, the CDN ignoring mtime. Live on Tapis & Textile (52), each
  count checked against SQL written apart: Tapis 6, Laine 8, both 1, Azilal
  2, 100–500 Dh 30, with the chip Maison & Décoration 26. Seen in Chromium,
  FR, AR and the phone drawer. Test 1060. Phase 5 (Marketplace placement)
  next.
- **Phase 5 done — 2026-10-06 (owner: « نعم، ابدأ بالمرحلة الخامسة »), twizasupertags 1.4.0.**
  The tags of a type placed « on the Marketplace » show on the shop's root
  category (`PS_HOME_CATEGORY`, no id in the code) as its row of families —
  « Parcourir par famille / تصفّح حسب المجال », the theme's own cards, name
  and count, each opening the tag's page — because the CPS §5 Super Tags ARE
  the commercial families, and that row stood empty since twizatags was
  switched off. Never two rows: twizatags' `ts_families` wins if it is ever
  switched back on. Type A (« النوع أ ») was given the Marketplace place on
  the module's screen (a checkbox, reversible); its names were left as they
  are — visitors never read a type's name. Live in FR, AR and at phone width:
  Tapis & Textile 52, Maison & Décoration 47, above « Nos univers ». Test
  1061. The five phases of the owner's plan are done.
- **The three remaining tags — 2026-10-06 (owner: « أسند الأوسمة الثلاثة الباقية إلى فئاتها »).**
  The CPS places these tags by product TYPE (§4.2, §5); this module places
  them by DEFAULT CATEGORY, so a tag goes only where a whole category is that
  thing. **Art de la table** ← Art de la Terre › Céramique & poterie (bol,
  mug, plateau, poterie) and Art du Métal › Dinanderie (théière, gourde,
  gobelet, mug, tajine), the parents first so the children may choose it:
  14 creations, live in the bar, on the Marketplace and with its filter.
  Zellige (revêtements) and Objets en bois (sculptures) were left out.
  **Luminaires and Cadeaux & Coffrets were NOT assigned**: no category is
  either. The catalogue's one lantern and one lamp, and five of its
  coffrets, sit in « Art du Maroc » (a container, untagged by design); the
  other packs and coffrets are spread over Miel, Cheveux, Savons, Huiles,
  Bijoux and Couscous — tagging those would call 56 honeys gifts. Left to
  the owner: a category for each, or a placement by product.
- **« Catégorie » in the tag filter — 2026-10-06 (owner: « نعم، أضف عامل التصنيف »).**
  First in the panel, as on a category page (FR Catégorie, AR التصنيف): the
  default categories of the page's products — the module's one rule of
  membership — each counted with the other filters applied
  (`?categorie=134,279`). Live: Tapis & Textile ▸ Tapis 24, + Laine 6
  (SQL alike); Art de la table ▸ Dinanderie 10. Test 1062. Found on the way:
  a renamed tag's 301 dropped the address's parameters, so a filtered link
  landed on the bare page — it now carries chip, filters, sort and page.
  Noted, not touched: between 20:02 and 20:03 employee 1 gave Art de la
  table to Art du Textile and Tissus, took Tapis & Textile off Linge de
  maison, and renamed tag 1 « tag Tapis & Textile » in French (its address
  became /fr/tag/1-tag-tapis-textile; the old one 301s).

### ADR-334 — « Art du Maroc » flattened: its twelve trades are top categories, 186 is off

**Status:** done, 2026-10-06 (owner: « قم بجعل جميع التصنيفات الفرعية في التصنيف Art du Maroc تصنيفات عليا و قم بتعطيل التصنيف Art du Maroc »).

The twelve children of 186 — Art de la Terre, Art du Textile, Vannerie,
Cuir, Bijoux, Terroir, Décoration & objets, Beauté & Soin, Habillement
traditionnel, Artisanat & Objets, Art du Métal, Art du Bois — now sit under
the home category (`PS_HOME_CATEGORY`), in their old order, each keeping its
access groups (`Category::update()` resets them to the defaults unless it is
handed `groupBox`; it was). 186 is inactive, not deleted: its page 404s, its
122 default products — each also in another active category — still open,
and their address (`product/art-du-maroc/…`) is unchanged. Every other
product address lost `art-du-maroc/` and the old one 301s
(PS_CANONICAL_REDIRECT=2). The Marketplace keeps its 906 creations; its
« Catégorie » facet lists the twelve. Backup of parents, positions, 186's
state, the Super Tags containers and sample addresses:
`twiza-tools/backups/art-du-maroc-flatten-2026-10-06.json`.

What followed, by the owner's choice when asked:
- **Home page and Univers page — one row** (« صف واحد يقود إلى السوق »):
  « Sélection TWIZA », « Acheter par univers » and the Univers page's cards
  read the marketplace root ITSELF, best sellers from its whole tree —
  reading its children would have drawn twelve rows. twizacontent.
- **« Les créations TWIZA » (CMS 16) — left as it is** (« تركها الآن »): its
  chips are the children of `creations_cat` (still 186) and it links to 186,
  so it has no chips and a link to a 404 until the owner decides.
- The « filières » figure counts the active top categories holding products
  (12, as before) instead of 186's children. twizasolidarity.
- Super Tags: `TS_STAG_CONTAINERS` emptied — the twelve are top categories
  by position now, and choose among all tags as before.
- Not changed: twizatags' offline scripts (`bin/taxonomy/*`) still name 186
  as the business tree's root; twizatags is off.
- **The business-tree script follows — 2026-10-06 (owner: « عدّل سكربت الشجرة المهنية ليعتبر التصنيف الرئيسي جذراً »).**
  `twizatags/bin/taxonomy/business-tree.php` takes `PS_HOME_CATEGORY` as its
  root instead of 186, and never renames it (it is the Marketplace; the
  first run's renaming of 186 stays in its ledger). Moving a category, on
  apply and on rollback, now hands `Category::update()` the groups it has —
  an empty `groupBox` would have reset its access to the three default
  groups. Dry run on the flattened tree: 783 placed, 123 not, the category
  table unchanged. Its `--rollback` undoes its own ledger only, not this
  ADR — the header says where the state before ADR-334 is kept. The older
  one-off scripts beside it (split186, pass2, trades, survey, facets-all,
  export-ar) still name 186: they describe what was done, and are not rerun.
- **« Catégorie » with a single value — 2026-10-06 (owner chose it when asked why the facet vanished under a chip).**
  On « tag Tapis & Textile » with the chip « Maison & Décoration », the two
  tags share only Tapis (Linge de maison lost the first at 20:03), so every
  product came from one category and the one-value rule hid « Catégorie ».
  That rule now spares « Catégorie » alone: it also tells where the page's
  products come from. Univers, Type, Matière keep it. ADR-333.
- **Tapis & Textile back on Linge de maison — 2026-10-06 23:05 (owner: « أعد الوسم Tapis & Textile إلى Linge de maison »).**
  Undoes the back-office removal of 20:03 (log row 15). Tapis & Textile
  holds 52 again; under the chip Maison & Décoration, 47 — Tapis 24, Linge
  de maison 23 — and « Catégorie » shows both.
- **Installed on twiza.ma as it is — 2026-10-06 23:57 (owner: twiza.ma, « التثبيت كما هو الآن »).**
  twizasupertags 1.4.0, copied without `tests/`, installed with
  `bin/console`, container and catalogue caches cleared. Database dumped
  first: `twiza-tools/backups/twiza-ma-before-supertags-20261006-2356.sql.gz`
  (mode 600). Its screen sits under « Catalogue » (no AdminTsParentSetup
  there: twizasolidarity 1.21.0 is installed but off). Tables empty. Pages
  answer as before, a tag address 404s until a tag exists. What twiza.ma
  lacks, accepted by the owner for now: its theme has no styles or slots for
  the bar, the chips, the filter panel or the Marketplace row; no Type (7)
  or Origine (6) feature, so the filter has Catégorie, Matière, Prix; and
  885 of its 897 products have « Univers du Maroc » as default category, so a
  tag on any other category holds nothing until its catalogue is placed.
  Not committed in twiza.ma's own repository.
- **The module carries its own styles — 2026-10-07 (owner: « اجعل الموديل يحمل تنسيقه بنفسه على twiza.ma »), twizasupertags 1.5.0.**
  `ThemeSupport::aware()` asks one thing: does the theme's header.tpl draw
  the module's bar? twiza.pro's does, and its theme also styles the bar, the
  chips and the filter, toggles the facets and draws the Marketplace row —
  there the module adds nothing (checked: no extra file, one bar, one row).
  twiza.ma's copy of the theme does none of it; there the module brings its
  own: `views/css/standalone.N.css` (the theme's rules COPIED from
  twiza.4.css, line numbers noted, plus one rule of its own for the bar's
  place), `views/js/standalone.N.js` (the facets' toggle, and the bar put
  right under whatever header is fixed at the top — twiza.ma's product page
  has its own 56px one, the others 76px), the bar on `displayWrapperTop` and
  the Marketplace row « Parcourir par famille / تصفّح حسب المجال » on
  `displayContentWrapperTop`. A change to a copied rule is made in the theme
  AND in the module, and the file's number bumped. Verified on twiza.ma
  without writing to its database: the module's markup from twiza.pro
  injected into live twiza.ma pages in Chromium — category, home, product,
  phone, FR and AR — bar flush under the header (76→128, product 56→108),
  the category band under the bar, the toggle closing and opening a facet.
  twiza.ma has no tag yet, so nothing shows there until one is made.
- **twiza.ma: Type A and the five tags — 2026-10-07 (owner: « نعم، أنشئ النوع والوسوم الخمسة على twiza.ma »).**
  Through its screen: `type_1` « Type A / النوع أ », placed on the
  Marketplace, under the header and as chips; Tapis & Textile (the CPS's
  name — twiza.pro's French one is still « tag Tapis & Textile », from the
  owner's back-office trial), Maison & Décoration, Art de la table,
  Luminaires, Cadeaux & Coffrets, with twiza.pro's Arabic names. No category
  carries them: on twiza.ma that is the owner's call. Its default language
  is Arabic (twiza.pro's French), so the switched-off English takes the
  Arabic names — as designed. Tag pages answer 200 « no creation yet »;
  the bar and the Marketplace row stay empty until a tag holds a product.
- **twiza.ma: the five tags given to « Univers du Maroc » — 2026-10-07 (owner, when asked how to place them, chose « إسنادها إلى Univers du Maroc »).**
  Asked first because twiza.ma holds no data that tells its products apart:
  885 of 897 sit in « Univers du Maroc » alone, its trade categories hold
  none, and one product has a characteristic. (895 of them are twiza.pro's
  products, same id and name — carrying twiza.pro's placement over was
  offered, and not chosen.) So each tag holds the same 885 creations, its
  page has « Catégorie » and « Prix », its chips the four others at 885.
  Seeing it live showed what the injection could not, fixed in the module
  (standalone.4.css, standalone.6.js): classic draws the notifications
  block — where the theme puts a category's photo band — BEFORE
  displayWrapperTop, so the bar came after the band (the script now moves it
  first); an empty #notifications precedes it (the CSS rule no longer says
  :first-child); landingpagecod's product-page header slides in with a
  transform (the header is measured in the layout, and again on resize).
  Measured twice on eight live pages, FR, AR and phone: the bar 76→128
  (product 56→108), the band or the content right under it.

- **ADR-331 addendum — the univers screen, made professional — 2026-10-10 (owner: « قم بتحسين الأدمن في تجربة المستخدم في موديل twiza univers حصرا، تحسن احترافي »).**
  Seen first in a CLI render of its five screens (FR, AR): a univers could
  be empty for five reasons and the screen showed none of them.
  `UniverseHealth` (pure) names the first thing in the way, in the order a
  univers is built — off, no scope, nothing admitted, partners unknown (a
  silent partner module is never « nobody »), no partner in its scope, no
  admitted offer, rule changes waiting, nothing on sale — and the section
  that fixes it. The list gains a « State » column with « Fix », and
  « Admits » counts types too (« Tapis d'Azilal » read « 0 categories »
  while admitting Zerbia). Each univers opens on a status bar and its five
  steps (its page, its scope, what it admits, partners in its scope —
  counted by the partner module's own `Partners::standsIn` — products on
  sale), each linking to its section. It found a real case at once: « Cuivre
  de Fès », scope the city of Fès, has no partner standing there. Also: the
  page's languages as tabs (JavaScript only; a refused field opens its tab;
  a dot on a tab with no name yet); a new univers' code follows its French
  name until typed (« Tapis d'Azilal » → tapis-d-azilal, the existing
  codes); the category, type, region and province pickers start empty; no
  univers but « Maroc » may admit the root or home category (the whole
  catalogue); the help no longer speaks of « step 3 », and the rule's text
  names types. 34 strings FR+AR. Test 1064. Geography and place pages are
  untouched in this pass.
- **ADR-331 addendum — the geography screen — 2026-10-10 (owner: « نعم، ابدأ بشاشة الجغرافيا »).**
  Measured before: 6 867px, four tables, the provinces' filter in their own
  section, the cities' search in theirs, the localities pointing at « the
  filter above » that did not exist, four forms always open, hundreds of
  red « Delete » buttons, « Not used » in green — and « Edit » reloaded the
  page at its top while the form sat ~6 000px below. Now: one bar on top —
  the four sections with their counts, and ONE GET filter (region; its
  provinces only, narrowed as the region changes; a city name) for the
  provinces, the cities and the localities; each form folded behind its
  button, open when it edits a record or its save was refused; « Edit »
  keeps the filters and lands on its form, with « Cancel »; « Delete » a
  quiet link, its confirmation kept; « Not used » neutral. Filtered on
  Azilal the screen is 3 622px. Test 1065.
- **ADR-331 addendum — the place pages' screen — 2026-10-10 (owner: « نعم، ابدأ بشاشة صفحات الأماكن »).**
  The story box showed `<p>…</p>` under a help saying « paragraphs separated
  by a blank line »: `StoryHtml::editable()` gives a story of plain
  paragraphs back as that text, and `clean()` saves it to the same story —
  checked on all 207 stored texts (place stories, univers stories, cards),
  all plain, all identical after the round trip; bold, links or lists stay
  HTML. Used on the place screen (story, cards) and the univers screen
  (story). The page's languages as tabs (the dot watches the line); each
  craft card folded to one line — position, picture, title, « Hidden » —
  until opened; « Add a card » folded, open when there is none; a card's
  « Delete » now asks first (it deleted at once); each language box carries
  its own direction, so French no longer runs right to left on the Arabic
  screen (both screens). Béni Mellal-Khénifra's page: 3 111px → 1 948px
  with a card open. Test 1066. With this, the three screens of
  twizauniverse have had their pass.

### ADR-335 — The partner space redesigned to recognised standards (WCAG 2.2 AA, Nielsen's heuristics, a dashboard's grouped side navigation)

- **Status:** accepted and built, 2026-10-11 (owner: « قم بإعادة تطوير UI / UX
  الخاصة بمساحة الشركاء بطريقة احترافية ومعايير معترف بها »), in five passes
  the owner approved one by one.
- **Measured before:** 19 section links in one wrapping strip (3 rows on a
  desktop, 11 on a phone, ~790px before any content); links and the active
  item at 3.14:1, the green state 3.58:1, field borders 1.28:1; fields
  spilling past their columns (no border-box); the short description shown as
  `<p style=…>`; five offers drawing five open forms (6 271px); two tables
  with no column labels on a phone; dates read backwards in Arabic.
- **Decisions:**
  1. Shell — sections grouped by task (`SpaceSection::GROUPS`: home, what you
     supply, selling and welcoming, money, with TWIZA, your account) in a
     side navigation on a wide screen and ONE « Menu » disclosure on a phone;
     a skip link; one focus ring; text tokens at ≥ 4.5:1 (`--ts-accent` is for
     bars only), control edges at 3.38:1 (`--ts-field`); still no JavaScript.
  2. Overview — a dashboard: what waits on you first (« up to date » when
     nothing does), four figures as links, news beside what waits on TWIZA and
     the badges in short, shortcuts; the « not available yet » line removed.
  3. Profile and forms — one card per form saying what happens on saving,
     a two-column grid, hints under the box, autocomplete purposes,
     fieldsets with legends. SECURITY: the description is printed `nofilter`
     on the public page and was saved with HTML allowed; it is now cleaned on
     save (`PartnerProse`, the rule of twizauniverse's StoryHtml; 0 of 569
     stored texts were dangerous).
  4. Tables — a row's form folds behind its button, states are pills with
     their word, every cell labelled for the phone, a row's first cell titles
     its card; a quiet button no longer goes white on cream when hovered.
  5. Conversations — avatars, whose turn it is above the reply, dates
     isolated left to right, the whole list row clickable, counted messages.
- **Not done, on purpose:** sticky table headers (the tables sit in a
  horizontal scroll container on narrow screens; they are short).
- **Measured after:** overview on a phone 2 792 → 1 849px; offers 6 271 →
  1 526px (8 226 → 2 876px on a phone); the section starts at ~400px on a
  phone. Tests 1069–1073. Rendered with a CLI harness on demo partners,
  twiza.pro being in maintenance mode that day.

### ADR-336 — The Marketplace as on Etsy, in six approved steps; step 1: the product card

- **Status:** step 1 accepted and live on twiza.pro (2026-10-12). Nothing
  transferred to twiza.ma.
- **Context:** the owner asked for a Marketplace « close to etsy.com in design,
  search logic and display », broken into steps agreed first, each one run
  only on approval: 1 the card, 2 the filter bar and sort, 3 the filters'
  logic, 4 search, 5 the top of the Marketplace, 6 phone / Arabic /
  accessibility / speed. Scope: every listing (Marketplace, categories,
  search, home rails), not the Marketplace alone (owner).
- **Step 1 — the card** (`themes/twiza/templates/_partials/tw-product-card.tpl`,
  the one card every listing renders):
  1. The photo carries it: square, rounded, no frame round the text; the
     first non-cover photo shows on hover (pointer devices only, lazily, so a
     phone never downloads it).
  2. The name on two lines (CSS clamp, no more 42-character cut), the price,
     and beside a struck price the saving in green-deep.
  3. ONE badge (`BadgeDisplayService::CARD_MAX` 2 → 1, test 971 and the
     stylesheet's nth-child guard with it), under the price.
  4. No flag on the photo, no stars — the shop has no reviews and the owner
     asked to hide them; the maker stays hidden as before (owner: « اتركه كما
     هو حاليا »).
  5. « Ajouter au panier » / « Commander » removed from the card, but KEPT
     behind a switch: BO ▸ Twiza Content ▸ « Cartes produit »
     (`TWIZA_CARD_BUTTONS`, off or unset = the Etsy card), the owner's way
     back (« مع إمكانية العودة لإظهارها »).
  6. The grid: four across, three under 1200px, two under 900px — and two on
     a phone everywhere, home rails included (they dropped to one).
- **Step 2 — the filter bar and the sort** (accepted and live, 2026-10-12):
  1. The facet column leaves the page: `custom.4.js ▸ filterDrawer` turns
     #left-column — the same column ps_facetedsearch fills, so every filter,
     its ajax and its URL are unchanged — into a drawer from the start side,
     « Tous les filtres » / « كل عوامل التصفية », a modal dialog (labelled,
     Escape and the scrim close it, Tab stays inside, focus returns to the
     opener), with « Voir les résultats (N) » at its foot. Without
     JavaScript nothing changes: the column stays a column.
  2. Under the title, quick chips — Catégorie, Univers, Prix, Matière, Type
     (« Type de tapis » on the rug shelf) — built from the facets the listing
     actually has, each opening the drawer at its filter and saying how many
     of its values are ticked. The active-filter chips and « Tout effacer »
     were already there and stay.
  3. The listing takes the full width (4 across); closing the drawer after a
     filter lands the visitor on the results, not on the page head.
  4. The sort: Pertinence, Prix le plus bas, Prix le plus élevé, Plus
     récents, Meilleures ventes (the last where the provider offers it — not
     on search). Name and reference sorts dropped. « Plus récents » is
     `product.date_add.desc`, which both providers honour though only
     « new products » lists it.
  - **Left for step 4:** the search page has no filters (its layout has no
    column); it gets the same sort.
- **Step 3 — the filters' logic** (accepted and live, 2026-10-12):
  1. A list longer than six shows six, plus every ticked value, behind
     « Voir plus (N) » / « عرض المزيد (N) »; the choice survives a filter
     click.
  2. A list longer than twelve (today: Type, 80 values) gets a box to find a
     value by typing, accents and case ignored.
  3. The price: Tous les prix, Moins de 100 Dh, 100 à 300, 300 à 1 000,
     Plus de 1 000 — the catalogue's own spread (389 / 246 / 168 / 103 of
     906) — and a typed minimum / maximum, in place of the slider. Sent as
     the module's slider sends it (`q=Prix-Dh-100-300`), so the URL, the
     ajax and the active chip are the module's.
  4. 48 products a page instead of 12 (`PS_PRODUCTS_PER_PAGE`, a setting;
     the old value is in ../twiza-tools/backups/products-per-page-before-20261012.json):
     the Marketplace goes from 76 pages to 19.
  - **Found on the way, not touched:** product 1890 « Parfum Mille Roses »
    is priced 30 000 000 Dh, which stretches the price range to 30 M; the
    owner decides. → Corrected to 300 Dh by the owner the same day (backup
    in ../twiza-tools/backups/product-1890-price-before-20261012.json); the
    price filter now runs to 14 500 Dh.
- **Step 4 — search** (accepted and live, 2026-10-12):
  1. The box: a wider pill (300px, 250 up to 1 366px) with its own button.
     Below 1 240px the header had NO search at all (hidden to keep the menu
     clear); a magnifier now opens the box as a row under the header.
  2. Suggestions while typing, from twizakeywords 1.2.0
     (`/module/twizakeywords/suggest?q=`, read-only JSON): up to 5 of the
     shop's search words (the tags twizakeywords writes, in the script typed),
     up to 4 categories with their product count (one line per name, never an
     empty one), up to 4 products with photo and price from PrestaShop's own
     search, and « Voir les N résultats ». Drawn as an ARIA 1.2 combobox
     (arrows, Enter, Escape), every string by textContent.
  3. Typo tolerance: `PS_SEARCH_FUZZY` 0 → 1 (old value in
     ../twiza-tools/backups/search-fuzzy-before-20261012.json). PrestaShop's
     fuzzy match accepts 8 edits — « xqzw » found 156 products — so the
     twizakeywords Search override keeps its correction only within a typo
     budget: 1 edit up to 4 letters, 2 up to 8, 3 beyond. Measured: tapsi →
     tapis (47), argna → argan, زربيه → زربية (25); xqzw, qwerty → the
     no-results page.
  4. The results page keeps the shop's relevance search and twizatags'
     « Affiner par collection » (ADR-328 §6), with the new card, sort and 48
     a page.
  - **Tried and taken back:** ps_facetedsearch's filters on the search page
    (its « experimental » search mode). It orders by category position, not
    relevance, and it replaced twizatags' collection provider. Taking it
    meant `buildLayeredCategories()`, which REWROTE `layered_category` from
    the template: the 624 hand-built per-family rows (twizatags
    bin/catalog/facets-*.php) became 273 for about two minutes, on
    twiza.pro only, until they were restored row for row from the backup
    taken just before (verified identical). Never call that function, and
    never save the facet template in the BO, without re-running the family
    scripts after.
  - **Data seen, not touched:** many products have French names in Arabic
    (product_lang id_lang 3), so Arabic suggestions show French names.
- **Step 5 — the top of the Marketplace** (accepted and live, 2026-10-12),
  polish, not a rebuild:
  1. « Vus récemment » / « شاهدتها مؤخراً » under the hero for a visitor who
     has opened product pages: each product page leaves id, name, address
     and photo (no price — one remembered for weeks may no longer be true);
     custom.4.js keeps the last 12 in that browser's localStorage only and
     « Effacer » forgets them. Hidden when empty or without JavaScript.
  2. « Les plus demandés » and the other showcase rows take the new card's
     look: square photo at the card's radius, name on two lines, price in
     ink.
  3. PrestaShop pads every thumbnail to a square with white; on the cream
     frame each card was a white box of a different size. `mix-blend-mode:
     darken` gives the padding the frame's cream and leaves the photo as it
     is (cards and showcase rows).
- **Step 6 — the review** (2026-10-12), measured with axe-core 4.10.2
  (WCAG 2.0/2.1/2.2 A+AA), Playwright, FR and AR, 1 366 and 390px, on the
  Marketplace, a family (134), search, best sellers, the drawer open and the
  suggestions open:
  1. Contrast: 65 failures in what this ADR touched → 0. `--muted`
     #7C7167 → #6B6157 (4.45 → 5.66:1 on cream, site-wide); a new
     `--accent-ink` #A8560A (5.25:1) for orange text and focus rings, used by
     everything written for the Marketplace; product names in ink (they
     inherited classic's #7a7a7a, 4.29:1); « Retour en haut », the
     newsletter button and the craft badge readable.
  2. Target size (2.5.8): filter values were 20px links → rows of 28px,
     40px on a touch screen.
  3. No horizontal scroll and no script error on any page measured;
     keyboard: the drawer and the search box trap and return focus as built
     in steps 2 and 4.
  4. Weight: the showcase's product rows asked for 800px photos for cards
     160–236px wide → medium_default; first load 3.2 → 2.8 MB (desktop),
     3.1 → 2.7 MB (phone). LCP 1.6s on the authenticated dev site, whose
     server answers in 0.7–2s (TTFB) — the larger part of the wait.
  - **Left, outside this ADR:** the HOME page still fails contrast in 28
    places, all the brand orange: white on #F0901C buttons (2.41:1), orange
    #D9790F text, prices and links (2.9–3.1:1). Fixing them changes how the
    brand's buttons look, which is the owner's call.

### ADR-337 — The home hero goes full frame when its photos allow it

- **Status:** built 2026-10-12, waiting for photos.
- **Context:** the owner asked for the hero photo to fill the whole frame
  « بطريقة جميلة واحترافية ». The three slides were portrait (896×1194,
  1200×1600, 1080×1350); previewed across a 1440×787 frame they were enlarged
  up to 1.6× and lost two thirds of their height. Shown two previews, the
  owner chose A — photo under the whole hero, dark veil, white text — « after
  uploading landscape photos », which they do not have yet.
- **Decision:** `TwizaContent::heroFullFrame()` measures the three slides (per
  language, uploads first, theme defaults after) and sets `hero_full` only
  when every one is landscape (≥1.3) and ≥1 920px wide (ideal 2400×1350).
  index.tpl then adds `.hero--full`. On a phone the photo becomes a 16:10
  band above the text. The « Accueil » tab states whether it is on and which
  slide blocks it. Nothing changes until the photos are uploaded.
- **Same day — switched on with the existing photos** (owner: « هل يمكنك
  استعمال الصور الحالية بعد إعادة ضبط قياسها »). Each portrait slide was
  turned into a 2400×1350 landscape frame WITHOUT inventing anything: the
  photo itself, sharp, at the frame's height (scale 1.13, 0.84, 1.0) on the
  side away from the text, over an enlarged, blurred, darkened copy of the
  same photo, with a 220px soft seam — one per language (photo right in
  French, left in Arabic), uploaded as the « Accueil » tab's per-language
  slides `hero{1,2,3}__{fr,ar}`. `heroFullFrame()` now reads 2400×1350
  everywhere, so the full-frame hero is on. On a phone the band zooms ×2.3
  onto the sharp side. Tool: ../twiza-tools/hero-landscape.php <src> <out>
  <right|left>. The original slides are untouched; to go back, restore
  `TWIZA_HOME_IMG` from ../twiza-tools/backups/TWIZA_HOME_IMG-before-hero-landscape-20261012.json.

### ADR-332 addendum — search words for the 13 Types that had none (2026-10-12)

- **Owner:** « أضف كلمات البحث للأنواع الجديدة ». No Type had been added that
  day (still 80); 13 had NO search words at all — the Types created for
  Maison & Décoration and Mobilier (ids 160–172: Tableau, Bougie, Boîte,
  Porte-menu, Salon, Fauteuil, Salle à manger, Pouf, Table, Banc,
  Revêtement, Tajine, Ustensile).
- **Done:** 4–7 words each, for every language (id_lang 0), in the style of
  the seeded ones — French spellings, the Moroccan word in Latin letters,
  Arabic, English (e.g. Salon: salon, salon marocain, sedari, صالون, صالون
  مغربي, sofa, Moroccan sofa). Written through twizakeywords'
  SourceRepository and KeywordEngine::apply on the 34 products carrying
  them: +570 tags, 0 removed, reindexed. « boite » refused as a duplicate
  of « boîte ». Measured after: طاجين 0 → 2, شمعة → 5, sedari / صالون → 6,
  candle → 5, لوحة → 8.
- **Undo:** remove the 13 sources' words in BO ▸ Paramètres ▸ Mots-clés et
  héritage (the engine takes the tags back); tags before:
  ../twiza-tools/backups/type-words-before-20261012.json. Script:
  ../twiza-tools/type-words-20261012.php.

### ADR-338 — Product templates: a new module, twizatemplates, in five approved steps

- **Status:** step 1 accepted and live on twiza.pro (2026-10-12). Nothing
  transferred to twiza.ma.
- **Context:** owner, 2026-10-12: many products share their category, Type,
  collections and badges; a TEMPLATE should set them once, and the person
  creating a product fill only what differs (price, photos…).
- **Owner's answers:** a template is chosen in a screen of its own AND in
  PrestaShop's product page; it carries categories and collections, Type and
  the other features, descriptive badges, base texts and fixed settings,
  EVERY part optional; it is COPIED once onto a product — the product keeps
  the record, and « Réappliquer » brings a changed template back after a
  preview; it can be applied to existing products with a preview and undo.
- **Steps:** 1 the templates themselves; 2 « Nouveau produit depuis un
  modèle »; 3 the field in the product page; 4 bulk apply / re-apply with
  preview and undo; 5 tests, FR/AR, review.
- **Step 1, built:**
  1. Module `twizatemplates` 1.0.0 — four tables of its own
     (`ts_product_template`, `_lang`, `_item`, `_product`), « Catalogue ▸
     Modèles de produits » just after « Produits », rights copied from
     « Produits », FR/AR.
  2. A template: names FR/AR (required), on/off, default and other
     categories, collections, one value per feature, badges, summary and
     description FR/AR (plain text), tax / visibility / condition / weight.
     Anything left empty is « not set » and will not touch a product.
  3. « Créer depuis un produit » (ID or reference) fills the form from an
     existing product — categories, features, collections, badges, settings,
     never its name, price, photos or texts — to be named, trimmed and saved.
  4. Boundaries: twizatemplates names no other module's table. It creates
     the hook `actionTwizaTemplateElements`; twizabadges 1.5.0 answers with
     the badges a template may give (descriptive, product-scoped, asserting
     no maker — never a claim such as ONSSA), twizatags 1.4.0 with the
     collections (through TagCatalogueService, so the family's shelves
     follow). A provider that does not answer is shown as missing, never as
     « none ».
  5. Tests 1080–1084 (twizatemplates); all seven suites pass. A trial
     template made from product 1244 proved the round trip and was deleted.
  - **Installing a module with its own translations needs PrestaShop's
    container rebuilt** (var/cache/prod) — until then its screen speaks
    English.
- **Step 2 — a new product from a template** (accepted and live, 2026-10-12,
  twizatemplates 1.1.0):
  1. « Nouveau produit depuis un modèle » — from the templates screen and
     from a button beside « Nouveau produit » on the « Produits » page
     (hook displayDashboardToolbarTopMenu, product list only, for whoever
     may create products AND templates).
  2. Asks only the product's own: names FR/AR, selling price TAX INCLUDED
     (stored without tax through the template's tax rule — the same at
     today's 0 %), quantity, reference, up to 10 photos (checked as
     PrestaShop checks them, the first is the cover), and what completes
     the template's summary and description (plain text, escaped, after the
     template's own).
  3. Made with PrestaShop's own commands, as its product page does:
     AddProduct → UpdateProduct → categories → feature values → stock →
     photos; if one fails the half-made product is deleted. Then the
     collections (twizatags) and badges (twizabadges) through their
     providers, then the product page's save hook — measured: a published
     product got its 117 search words and its family shelf.
  4. Created SWITCHED OFF unless « Publier maintenant » is ticked; an ASCII
     address (the shop rebuilt its accented ones on 2026-10-05). twizakeywords
     only words PUBLISHED products: an unpublished one gets its words when it
     is published from its page, or at the hourly pass.
  5. Measured end to end in the BO as the owner: template from product
     1244 → products #2213 (off) and #2214 (published): price 950, 11
     categories, 4 features, stock 2, cover photo, badge « Zerbia », 5
     collections, link to the template. Both trial products and the trial
     template were then deleted.
  - **Found, not this module's:** deleting a product leaves its rows in
    `ts_badge_assignment` (twizabadges never hears of the delete). The two
    from this trial were removed by hand.
- **Step 3 — the « Modèle » field in the product page** (accepted and live,
  2026-10-12, twizatemplates 1.2.0):
  1. In PrestaShop's product page, « Description » tab, under the related
     products: « Modèle » (the template the product was made from, and when)
     and a box « Appliquer ce modèle à l'enregistrement ». Added through
     actionProductFormBuilderModifier, on an existing product, for whoever
     may see the templates screen.
  2. Applied in actionAfterUpdateProductFormHandler, only when the box was
     ticked and by whoever may edit templates, AFTER PrestaShop saved the
     form, through TemplateApplier (PrestaShop's commands): categories
     ADDED (the default becomes the template's), each named feature set to
     the template's value (others kept), tax/visibility/condition/weight
     set, texts written only where the product has none, collections and
     badges added through their modules; never names, price, photos, stock
     or status. The save hook is fired once more (guarded) so search words
     and shelves follow. The box is never ticked by itself, so a later save
     does not apply again.
  3. Measured in the BO as the owner: a product made from a Type-only
     template, then template « from 1244 » applied from its page → 11
     categories (default 134), 4 features, badge, collections, summary
     written; name and price unchanged; message « Modèle … appliqué ». Trial
     products and templates deleted after.
- **Step 4 — apply to many products, re-apply, undo** (accepted and live,
  2026-10-12, twizatemplates 1.3.0):
  1. From each template in the list: « Appliquer à des produits » and, when
     products were made from it, « Réappliquer (N) ». Products are found by
     category, by a feature value, by name / reference / ID, or « made from
     this template » (re-apply); 200 shown at most.
  2. A PREVIEW per product, nothing written: the categories it would gain,
     the default category from → to, each feature from → to, the badges and
     collections it would gain, texts where it has none, settings. A product
     already carrying everything is shown « rien à changer » and cannot be
     ticked.
  3. A run (two tables of the module's own): batches of 12 per request, the
     page re-posting itself until done; each product's state BEFORE is on
     its row before the template touches it; a product interrupted mid-way
     resumes; nothing-to-change products are skipped, not re-saved.
  4. « Annuler cette application » puts every changed product back: the
     state before written back with PrestaShop's commands, and only the
     collections and badges this run added taken back, through their
     modules (`revert()` added to the providers of twizabadges and
     twizatags).
  5. Bulk needs the right to edit templates AND products.
  6. Measured on three trial products made from a Type-only template, with
     the « from 1244 » template applied: preview right (the one whose
     summary was written was not offered a base text), 3/3 applied, then
     undone — each product compared field by field with its saved state:
     no difference. Trial products, templates and runs deleted.
- **Step 5 — review in Arabic, accessibility, error paths, performance**
  (accepted and done, 2026-10-12, twizatemplates 1.3.1). The module is
  complete.
  1. **Arabic, right to left.** The four screens, the run, and the field in
     the product page were rendered with a temporary SuperAdmin whose back
     office is in Arabic. The owner's account was not touched; the temporary
     account was deleted after. Every screen is `dir=rtl`, with no
     horizontal scroll. Found and fixed:
     - a setting was named by its key (« weight »); it is now named in words;
     - « from → to » now points the way the language reads (← in Arabic).
       The first attempt reused `$to`, the loop's own variable, and printed
       a value id; it was caught in the trial and is guarded by a test.
  2. **axe-core 4.10.2** (WCAG 2.0/2.1/2.2 A+AA) was run on every screen in
     FR and AR. Fixed:
     - the product boxes of the preview had no name (24 × `label`);
     - the BO theme's help text (#959595, 2.99:1), hint (#999), default
       button (#6c868e, 3.86:1) and primary blue (white on #25b9d7, 2.33:1)
       fail inside our panels. They are darkened in the module's own
       stylesheet only (#5c6b70, #3f4d52, #0f7184); the rest of the back
       office stays PrestaShop's.

     Left alone, because they are PrestaShop's: the breadcrumb and the
     « Aide » button.
  3. **Error paths**, none of which creates a product:
     - invalid names, price, quantity and reference are now ALL said in one
       round trip; before, the loop stopped at the first language, and the
       same was true of the template form;
     - a photo over the 2 MB limit, and an 11th photo, are refused;
     - **a text file named .jpg passed `ImageManager::validateUpload`** (it
       trusts the browser's type) and was only refused by PrestaShop after
       the product existed. That product was then deleted whole, as
       designed. It is now read as a picture (`getimagesize`) before
       anything is made;
     - a template deleted while the screen was open is named as such: on
       the creation screen, at the start of a bulk run (it used to say
       « choose a product »), and in the product page. There, the save is
       refused with « Ce modèle n'existe plus… » instead of Symfony's « This
       value is not valid. », and a template gone after the check is now
       flashed rather than silently skipped.
  4. **Performance.** A preview of 200 products, out of 831 or 915
     matching, takes about 1.4 s on the server, with the « narrow the
     search » note shown.
  5. Apply, then undo, on a TEST product whose Type was removed: applied,
     then put back exactly (the feature absent again). Test 1092. All
     7 module suites pass. A short Arabic guide for whoever creates
     products is in `modules/twizatemplates/docs/guide-ar.md`.
  6. Deleting the TEST product left 1 `ts_badge_assignment` orphan, removed
     by hand. This is the known twizabadges gap, and its proposal card is
     still with the owner.

### ADR-327 addendum — a deleted product takes its badges with it (2026-10-12, twizabadges 1.6.0)

Owner, 2026-10-12: « أصلح سطور الشارات اليتيمة عند حذف منتج ».

- **The gap.** An assignment is deliberately a loose link, with no foreign
  key onto PrestaShop's `product`. So deleting a product left its
  `ts_badge_assignment` rows behind. The integrity check listed them as a
  WARNING, and they were removed by hand twice during the twizatemplates
  trials.
- **The fix.** twizabadges answers `actionProductDelete`. PrestaShop fires
  it once the product is gone from every shop, not when it only leaves one
  shop of several. `BadgeAssignmentService::forgetEntity()` takes every
  assignment of the product through `remove()`.
- **A VERIFIED badge is refused there and stays.** This is the rule the
  module already had: the record of who verified what has to survive its
  subject. Such a row is what the integrity check lists as an orphan, on
  purpose. Today 235 product assignments carry an attestation.
- **The hook never blocks the deletion.** A failure is logged
  (PrestaShopLogger, severity 2) and leaves a row the check already
  reports.
- **Scope.** Products only, as asked. A deleted category (14 category
  assignments today) would leave the same litter; not done here.
- **Measured.** Test 1093 runs against rows held in memory: a descriptive
  badge removed, a verified one kept, exactly one DELETE. On the shop, a
  TEST product with a descriptive badge was deleted: 1 row → 0, and every
  orphan check is at 0. All 7 module suites pass.

### ADR-339 — Badges issued by an institution hang on the product's photo as a medal, in five approved steps

Owner, 2026-10-12: « الشارات المؤسساتية (أي الصادرة من مؤسسات) الخاصة بمنتج
معين يجب ان تظهر أيقونتها بشكل مناسب في صورة المنتج، كانها وسام معلق ».

**Owner answers (2026-10-12):**
- A badge is institutional by a dedicated field on the badge, never by
  reading its name.
- The medal is TWIZA-designed: a ribbon, the badge's own symbol, and the
  institution's short name. No institution logos, so no question of the
  rights to use them.
- It appears on the product page's photo and on the product cards.
- Two medals at most.

**Agreed steps:**
1. the field and the back office;
2. the data reaching the product (one query per page);
3. the medal on the product page's photo;
4. the medal on the cards;
5. the review (AR/FR, axe, speed, a trial with a temporary verification).

A medal is a claim. It shows only once TWIZA has verified the badge on that
product. On 2026-10-12 no product carries a verified ONSSA or Bio badge, so
nothing will appear on the shop until one is verified.

- **Step 1 — the field** (accepted and live, 2026-10-12, twizabadges 1.7.0):
  1. `ts_badge.institutional`, and `ts_badge_lang.institution` (the short
     name on the medal, 24 characters at most, per language). Both are empty
     by default. The upgrade only adds the columns: which badges are
     institutional is a catalogue decision.
  2. `refuse()` accepts an institutional badge only when all of these hold;
     otherwise the reason is said, FR/AR:
     - it is a CLAIM, because an institution's word is never shown
       unverified;
     - a product can carry it;
     - the institution is named in every language that names the badge.
  3. Two integrity checks, labelled on the diagnostics screen:
     - `badge_institutional_not_claim` (ERROR: the service was bypassed);
     - `badge_institutional_without_institution` (WARNING).
  4. Marked through the service, not by SQL:
     - CERT-ONSSA: « ONSSA » / « أونسا »;
     - CERT-BIO: « BIO » / « عضوي ». Its badge names no certifying body, so
       none was invented; the owner can change it on the badges screen.
  5. Seen in AR and FR with a temporary SuperAdmin, deleted after. A
     descriptive + institutional save was refused with its reason, and
     nothing was written. The form's Kind / Tone / Icon lists gained their
     labels (axe `select-name`). Pre-existing and left alone: the BO's
     small checkboxes (`target-size`).
  6. **Incident, reverted.** The page holds 345 forms whose button shares
     the name `submitTsBadgeAction`. A probe clicked the first one, which
     approved a partner's pending request #3 (badge 35, partner 1495). It
     was undone within minutes, in one transaction:
     - attestation 384 and assignment 2163 were deleted;
     - the request was set back to pending, with `updated_at = created_at`.

     The shop is in maintenance, so nobody else could have seen it.
     Approval sends nothing.
  7. Test 1094; all 7 module suites pass.
- **Step 2 — the medals reach the product** (accepted and live,
  2026-10-12, twizabadges 1.8.0):
  1. `ts_medals` is set on every presented product, on the product page and
     on cards. It holds the first `MEDAL_MAX` = 2 badges that are all of:
     - institutional;
     - a published claim, so verified and neither withdrawn nor expired;
     - named by an institution in the page's language.

     The order is the catalogue's own (position, then id).
  2. No query of its own. The two columns join the badge query that already
     exists, and a listing page is still primed in ONE query. Test 1095
     counts the queries.
  3. The card's single pill is never one of its medals: the next badge takes
     it.
  4. The product page's full badge list still names them, since that page
     is where the detail is read.
  5. Live, on a hidden TEST product with ONSSA and BIO verified for a moment
     beside a descriptive badge:
     - medals [ONSSA, BIO] in French and [أونسا, عضوي] in Arabic;
     - the pill was « Zerbia » / « زربية معقودة ».

     Product, assignments and attestations were then deleted; 0 left.
- **Step 3 — the medal on the product page's photo** (accepted and live,
  2026-10-12):
  1. One partial, `twizabadges/views/templates/hook/medals.tpl`, for the
     page and, in step 4, the cards. It decides nothing: the list arrives
     already chosen.
  2. The theme appends it to classic's `product_cover_thumbnails` block
     rather than rewriting the cover partial. `section#content` is the
     positioned box, and its top is the photo's top.
  3. **The drawing.** A three-band ribbon (terracotta–cream–terracotta)
     hangs from the top edge, then a gold disc with the badge's own symbol
     and the institution's short name, in ink at 8:1 or better.
     - Size: 66px disc, and 54px under 576px.
     - Place: the corner OPPOSITE PrestaShop's flags (« Nouveau », « Rupture
       de stock »), so the two never meet. It uses logical properties only,
       so Arabic mirrors it by itself.
     - Motion: a single sway on hover, none under `prefers-reduced-motion`.
  4. **What it says.** The disc is decoration (`aria-hidden`). Each medal
     is focusable and named by its sentence:
     - « Agréé ONSSA — vérifié par TWIZA »;
     - « معتمد من أونسا — تحقّقت منها تويزا ».

     The sentence shows on hover and on focus; a tap focuses it. The group
     is labelled « Certifications vérifiées par TWIZA » / « شهادات تحقّقت
     منها تويزا ».
  5. **Seen** on a hidden TEST product (cover copied from 1244, ONSSA and
     BIO verified for the trial), through PrestaShop's preview link, in FR
     and AR at 1440 and 390px:
     - both medals inside the photo, mirrored in Arabic;
     - the sentence on screen when focused;
     - axe-core: no violation;
     - a product without medals prints no markup (1244, FR and AR).

     Product, badges and attestations were deleted after: 0 left. Test
     1096; all 7 module suites pass.
- **Step 4 — the medal on the cards** (accepted and live, 2026-10-12):
  1. The same partial at `size='card'`, printed in `tw-product-card.tpl`
     right after the heart. It is the ONE card template on the site: every
     listing, search, homepage row and module slider goes through
     `miniatures/product.tpl` to it, and test 1097 counts a single
     `data-wish=` across the theme and every module. So no surface is
     missed.
  2. **Placement.** The top corner opposite the heart (the heart sits
     inline-end, the medals inline-start).
  3. **Size and name.** The disc is 46px, and 42px under 576px. It carries
     the institution's name alone; the symbol stays on the product page,
     where there is room for it. A name breaks only at a space, so
     « ONSSA » is never « ONS / SA ».
  4. **The sentence** hangs from the GROUP's start, not from its own medal.
     Under 576px it is at most 132px wide, so it stays inside the narrowest
     card measured (152px, a 360px screen with two columns). The card's
     media clips anything wider.
  5. A page-wide `{counter}` keeps tooltip ids unique, since a product may
     appear in two rows of one page.
  6. **How it was seen without publishing anything.** A card only lists an
     ACTIVE product, and activating a TEST product with a verified ONSSA
     claim would have published a false certification on a public shop.
     Instead:
     - the partial was rendered on the server from the hidden TEST
       product's real medals;
     - its output was inserted, in the browser only, right after the heart
       of the first four Marketplace cards.

     Measured in FR and AR at 1200, 768, 390 and 360px:
     - every disc is inside its photo;
     - no overlap with the heart (11px of clearance at 360px with two
       medals);
     - every name is on one line;
     - the focused sentence is inside the card;
     - axe-core: no violation.
  7. The live home page, Marketplace and search still render their cards
     (11 / 48 / 48) with no medal, since no real product carries a verified
     institutional badge. The TEST product was deleted after: 0 left.
     Test 1097; all 7 module suites pass.
- **Step 5 — the review** (accepted and done, 2026-10-12). ADR-339 is
  complete.
  1. **Edge cases on the real product page.** A hidden TEST product was
     read through PrestaShop's preview link, so the whole path ran
     (presenter, then `actionPresentProduct`, then the theme). It carried
     ONSSA, BIO and a temporary institutional badge `TEST-INST`, all
     verified. In FR and AR:
     - three verified institutional badges → two medals; the third stays in
       the page's badge list without one;
     - ONSSA's verification withdrawn → that medal and its pill are gone;
     - BIO's certificate expired yesterday → gone;
     - TEST-INST switched off → no medal at all.

     The sentence under each medal followed every time. The product, the
     temporary badge, assignments and attestations were deleted: 0 left.
  2. **Speed.** The badges of 48 products are still ONE query (15 ms).
     Choosing the medals and the card's pill adds 0.035 ms per page. The
     stylesheet gained 6.3 KB, about 2 KB compressed. The Marketplace
     answers in about 0.57 s (FR and AR, six requests each).
  3. **Accessibility.** axe-core found no violation on the product page
     (step 3) or the cards (step 4), in FR and AR, at every width measured.
  4. **The guide.** `modules/twizabadges/docs/guide-medals-ar.md` is a
     short Arabic guide for whoever verifies badges. Test 1098 holds its
     numbers to the code (two medals, 24 characters, 30 days).

     It checks against the code that an end date is stored at 23:59:59: a
     medal stays through its end day and goes the next.
  5. **Still true.** No product carries a verified ONSSA or BIO badge, so
     the shop shows no medal until one is verified. Nothing went to
     twiza.ma.

- **Preview copies, 2026-10-12 → 2026-10-14.**
  - **Created:** the owner asked for examples (« احتاج أمثلة لمنتجات لها شارة
    مؤسساتية ») and chose « for preview only ».
    `../twiza-tools/demo-medals.php up` made five HIDDEN copies of real
    products, #2227–2231, reference `DEMO-MD-<source>`. They carried ONSSA
    and/or BIO, verified with the evidence « EXEMPLE — démonstration … aucun
    certificat », and were seen through PrestaShop's preview link only.
    None was ever active: activating one would have published a false
    certification.
  - **Deleted:** on 2026-10-14 (owner: « احذف النسخ التجريبية »),
    `demo-medals.php down` deleted the five products, their assignments and
    their attestations.
  - **Checked after:** 0 left; the five source products intact; no order
    involved.
  - **Again:** no product carries ONSSA or BIO.

### ADR-340 — The header, the categories menu and the filters as on Etsy, in approved steps

Owner, 2026-10-13: a French brief, « Refonte UX du Header + Filtres de la
page Marketplace Twiza (référence : Etsy) ». It covers:
- a two-row header;
- a categories menu (a push drawer on phones, a mega-menu on desktop);
- a toolbar with quick chips;
- a « Tous les filtres » drawer with pending changes and a live count.

It is Etsy's pattern, kept in TWIZA's identity. A Step 0 audit came first.
Already there from ADR-336 were the drawer, the chips, the sort and the
search suggestions, but that drawer applies each filter on click.

**Owner decisions (2026-10-13):**
1. **Filters with no data, or against the model, are replaced by real
   ones.**
   - Personnalisable: 0 products.
   - Meilleures notes: no reviews, stars hidden.
   - Livraison gratuite: every carrier is free, so it is said as text.
   - Coopérative, Top artisan, Ville d'expédition: the maker is never shown
     and the allocator decides who supplies.
2. **The Super Tags row** moves inside the categories menu, and the main
   menu takes row 2.
3. **The categories menu** shows the 12 trades and their sub-categories
   only.
4. **The new header** goes on every page.

**Steps:**
1. the header;
2. the categories menu;
3. the toolbar and chips;
4. the filters drawer;
5. the review.

- **Step 1 — the header** (accepted and live, 2026-10-13):
  1. `_partials/header.tpl`:
     - **row 1:** logo; « ☰ Catégories » (a link to the Marketplace until
       step 2); the search pill; « Se connecter » (« Mon compte » once
       logged in); « Vendre sur Twiza » → /devenir-partenaire; a round
       button to the other language; favourites; cart;
     - **row 2:** ps_mainmenu, every item kept, centred, 14px, underlined
       on hover.
  2. **Under 1 024px:** logo + icons, then the burger beside a full-width
     search. The burger opens the main menu as before, now with « Vendre
     sur Twiza » and the language at its foot. The Super Tags row stays
     under the header until step 2.
  3. **The search pill:** 48px, a 2px #222 border, a 40px round accent
     button, a « × » shown only while the box holds text. The suggestions
     are unchanged. The 2026-10-12 « open search » button and its row are
     removed with their code.
  4. **One CSS block, « THE HEADER AS ON ETSY »,** replaces the old header
     rules (the cart's rules kept).
     - Tokens: `--tw-x-text` #222, `--tw-x-pill` #F1F1F1 / `-hover`
       #E5E5E5, `--tw-x-border` #E1E1E1, `--tw-x-r` 24px.
     - `--tw-header-h` = row 1 + row 2: 72 + 44 on desktop, 56 + 58 below
       1 024px.
     - Hovers are a light grey ground, not the soft orange.
     - Logical properties only.
  5. **Measured** in FR and AR at 375, 768, 1024 and 1440px, on the home
     page, the Marketplace and a product page:
     - no horizontal scroll;
     - no two header parts overlapping;
     - the content starting exactly under the header (body offset + the
       1px border);
     - axe-core: no violation.

     The phone menu opens with its five items, locks the page and closes;
     the « × » empties the box and keeps the focus. Landing-page products
     keep hiding the header, as designed.
  6. At exactly 1 024px the search pill is 229px wide in FR (305px in AR),
     because row 1 carries every action there. It grows with the window.
- **Step 2 — the categories menu** (accepted and live, 2026-10-13):
  1. **The tree** comes from `twizacontent` 1.6.0, `TwizaCatMenu`, as
     `twiza_catmenu`.
     - It holds the active children of the Marketplace root, in the back
       office's order, and two levels below them.
     - « Nos univers » and the « Familles commerciales » are kept out by two
       new id-map keys, `univers_cat` / `families_cat`, shown in the « Pages
       & catégories » tab. No id is written in code.
     - One query (33 ms), cached in `var/cache/<env>/twizacontent/`. Four
       category hooks empty the cache (add, update, delete,
       `actionCategoryUpdate` for a move); a day is the safety net.
     - Measured: 12 trades, 28 sub-categories, no third level in today's
       data. The third level is built and tested by hand only.
  2. **The tags.** `twizasupertags` 1.6.0 counts, in one query, which
     header tags each top category's products carry (`st_menu_tags`). It is
     kept ten minutes.
     - Only 3 of the 11 header tags reach a trade (Art du Textile, Art de la
       Terre, Art du Métal, Artisanat & Objets).
     - So all eleven are also the featured first entry, « Sélections » /
       « مختارات ». The type's own name, « Type A », is a placeholder and
       could not be a title.
     - The row under the header is gone, and the header is two rows again.
  3. **The menu** is `_partials/tw-categories.tpl`, ONE markup, opened by
     `custom.4.js` ▸ `catMenu` (which replaces `mobileMenu`):
     - **from 1 024px:** a panel under row 1. The trades are in a 300px
       column; the one under the pointer or the focus shows its
       sub-categories in columns beside it, « Voir tout » first, then its
       tags. ↑/↓/Home/End move through the trades, → (← in Arabic) or Tab
       enters the panel. It closes on Escape and on a click outside;
     - **below 1 024px:** a 320px drawer from the start side (the right in
       Arabic) over a 40% scrim, under a logo + « × » head. « Parcourir les
       catégories » pushes each level in, and « ‹ » slides it back, the
       focus following. The main menu's links are copied to its foot (a
       second ps_mainmenu would repeat its ids), with « Vendre sur Twiza »
       and the language. The page behind is locked;
     - **both:** role="dialog" + aria-modal, a focus trap, the focus back on
       the opener; no motion under `prefers-reduced-motion`.
  4. **Measured** in FR and AR at 1440 and 375px:
     - every open, hover, key, back, Escape and outside-click path behaves;
     - no horizontal scroll;
     - axe-core: no violation, on desktop and on the phone.

     Two tests (twizatags, twizasupertags) followed the bar from its row
     into the menu; all 7 module suites pass.
- **Step 3 — the bar above the products** (accepted and live, 2026-10-13):
  1. `products-top.tpl` shows the category's name, then ONE row:
     - « ⚙ Tous les filtres », a #F1F1F1 pill with the number of active
       filters;
     - the quick chips;
     - « N créations » with an « i » whose tooltip says delivery is free
       across Morocco, cash on delivery (the owner's decision: a fact, not
       a filter);
     - « Trier par : Le plus pertinent ▾ » as words.

     Below 768px the count and the sort take a second line.
  2. **The chips are real filters, applied at once** (`custom.4.js` ▸
     `quickChips`).
     - **Which ones:** under 200 DH (592 of 906 on the Marketplace);
       « En promotion » when the module's extras facet has a discounted
       product (3 today); then the listing's own facet values (Type,
       Matière, Technique, Style, Origine…). For these, two per facet, at
       least 3 products each, the most held first, 10 at most.
     - **Active filters:** every one comes first, as a dark chip with « × »
       that takes it off.
     - **How:** they are built from #search_filters, the only place the
       facets exist on the page. Each sends the value's own address through
       ps_facetedsearch's `updateFacets`, so the ajax, the URL and the
       history are the module's.
     - **The row** scrolls sideways, with a mask fade and arrows at the end
       that hides more (mirrored in Arabic).
     - The private-use glyph of the checkbox icon (U+E5CA) is stripped from
       the labels.
  3. **Removed or not drawn:**
     - the 2026-10-12 chips that opened the drawer at a facet, with their
       code (`chips()`, `openFacet`);
     - the « active filters » row above the grid, which said the same thing
       twice;
     - the old bar's CSS in three places.
     - Without the script, the button and the empty row are not drawn.
  4. **The sort** uses the spec's words, « Le plus pertinent », « Prix
     croissant / décroissant », « Plus récents ». « Meilleures ventes » is
     kept because it rests on real sales; « Meilleures notes » does not
     exist (no reviews).
  5. **Measured** in FR and AR at 1440, 768 and 375px:
     - apply « Traditionnel » → 217 creations, URL `?q=Style-Traditionnel`,
       badge 1;
     - « × » → 906, URL clean;
     - « Moins de 200 DH » → 592, every price shown ≤ 200;
     - no horizontal scroll; axe-core: no violation.

     The search page, which has no facets, keeps the count and the sort
     without a button or chips. Three twizatags assertions follow the new
     words; all 7 module suites pass.
- **Step 4 — « Tous les filtres »** (accepted and live, 2026-10-13):
  1. **The dialog.** #left-column, which ps_facetedsearch fills and swaps
     by id, is still the container. Moving the facets elsewhere would fight
     the module. It is a role="dialog" + aria-modal:
     - 480px from the start side (the right in Arabic), the whole width
       under 640px, 250ms ease-out;
     - a 40% scrim, the page locked;
     - the « × » is white on the scrim beside the drawer from 640px, and in
       the head below;
     - head: « Filtres » (24px) + « Réinitialiser » (a grey pill); foot: a
       black pill, « Afficher les résultats (N créations) » / « عرض النتائج
       (N) », number-neutral in Arabic;
     - Escape, a focus trap, and the focus back on the opener.
  2. **Every section open:** the 2026-10-02 accordion is gone. Long lists
     show six values and « Voir plus », remembered across swaps; the find
     box stays. The module's « extras » facet reads « Options », since
     « Sélections » is the categories menu's entry now.
  3. **« Catégories » is a tree of links:** « Toutes les catégories » (the
     Marketplace), the way up, this category in bold, its children.
     - It is read from a JSON island `#tw-catnav` that products-top.tpl
       prints from `$breadcrumb` and `$subcategories`, with the root's
       address and a `root` flag. The breadcrumb skips the Marketplace
       level, so the address and flag are needed.
     - The module's category checkboxes and a shelf's sibling block
       (ADR-326) are not drawn beside it in the drawer.
     - **Behaviour change:** on a collection, its shelves are now opened as
       pages rather than ticked as filters, as the brief asks.
  4. **The price:** « En dirhams, livraison gratuite » (delivery is free, so
     « hors livraison » would say nothing), a two-handle slider (two range
     inputs over one painted track), min and max boxes prefixed DH,
     « Appliquer ». The jQuery UI slider and the 2026-10-12 ranges are gone.
  5. **A change is pending.**
     - A ticked value, a link, a price, or « Réinitialiser » makes the
       drawer fetch that state the way the module's own ajax does (the
       address + `from-xhr`).
     - It swaps in the facets it answers, so the next choice composes with
       this one, and counts it. Dragging the slider waits 300ms.
     - Capture-phase listeners keep the module's own change and link
       handlers from ever seeing a change made in the drawer.
     - Only « Afficher les résultats » applies it, through `updateFacets`,
       so the grid, the URL and the history are the module's, and the chips
       follow. Closing otherwise puts the facets back as they were.
  6. **Removed:** `filterDrawer` (2026-10-12), `facetAccordion` and
     `facetLogic`, with their CSS (the « FILTERS AS ON ETSY » and « FILTERS'
     LOGIC » blocks).
  7. **Measured** on Terroir in FR and AR at 1440 and 375px:
     - Couscous pending → 38, + Dattes → 44, the grid still at 216;
     - Escape → nothing ticked, grid 216, focus on « Tous les filtres »;
     - Couscous applied → `?q=Type-Couscous`, grid 38, chip « Couscous »;
     - 50–150 DH → 3 pending, then `…/Prix-Dh-50-80` (the maximum caps at
       the highest price), grid 3;
     - « Réinitialiser » → 216 pending, applied → clean URL.

     Each checkbox is level with its label (measured to the pixel), the
     phone has the drawer full width with « × » in its head, and axe-core
     finds no violation. Ten twizatags assertions now describe this drawer;
     all 7 module suites pass.
- **Step 5 — the review** (accepted and done, 2026-10-13). ADR-340 is
  complete.
  1. **Sweep:** home, Marketplace, a category, a product and search; 375,
     768, 1024 and 1440px; FR and AR (40 combinations). Each time:
     horizontal scroll, header parts overlapping, page errors, and axe-core
     on #tw-header, #js-product-list-top and #left-column.
     - 39 were clean.
     - The French product page at 768px scrolled sideways by 9px. The
       blockwishlist heart in the quantity / « Ajouter au panier » row did
       not wrap in a 322px column; the row wraps now.
  2. **Keyboard only:** « Catégories » is the 2nd Tab stop. Enter → the
     first entry, ↓↓, Tab into the panel, Escape → back on the button. Then
     « Tous les filtres », Enter, Space on a value (pending count), Escape
     (grid untouched, focus back).
     - The drawer's trap leaked once in 60 Tabs: after the white « × », the
       last element of <body>, the browser handed the focus to the page.
       The drawer now moves every Tab itself.
     - Result: 0 escapes in 160 Tab/Shift+Tab, desktop and phone, FR and
       AR. All 28 stops are reachable, « × », « Réinitialiser » and the
       done button included.
     - The categories menu: 0 escapes in 110, in all four combinations.
  3. **Weight and speed:**
     - twiza.4.css 102.9 → 104.8 KB gzip (+2.0);
     - custom.4.js 16.9 → 20.4 KB gzip (+3.4);
     - server side, the tree costs 0.06 ms and the tags 0.43 ms per page
       (cached).
     - Medians during the review: Marketplace ≈ 0.75 s, category ≈ 0.57 s,
       product ≈ 0.33 s. They track the shared host's load (load average
       ≈ 10 at the time; the product page rose in the same proportion), not
       this work.
  4. **The brief's final recap** (files, manual test list, limits) is
     `modules/twizasolidarity/docs/RECAP-ADR-340.md`. All 7 module suites
     pass. Nothing went to twiza.ma.
- **Owner decision, 2026-10-13:** « أبقِ الرفوف روابط كما هي ». A
  collection's shelves (ADR-326) stay LINKS in the filters drawer's
  « Catégories » tree, opening each shelf as a page. They are not to be
  brought back as boxes ticked inside the collection. ADR-326's ShelfMap and
  its « Catégories » facet are unchanged on the server; only the drawer
  draws the tree instead of the boxes.
- **Owner decision, 2026-10-13:** « سمِّ نوع الوسوم «مختارات» ». The Super
  Tags type `type_1` (placed in the header, the Marketplace and the chips),
  which was named « Type A » / « النوع أ », is now named « مختارات » (AR),
  « Sélections » (FR) and « Selections » (EN, inactive). The rename went
  through `SuperTagRepository::saveType()`: the code, the active state and
  the three placements are unchanged, as read back after the write. The
  name now matches the categories menu's « Sélections » entry. The menu's
  tag cache was emptied.
- **Owner decision, 2026-10-13 — the filters are PART OF THE PAGE:**
  « tous les filtres يجب ان يظهر جزء من الصفحة و ليس بوب آب ». The owner's
  answers: a column beside the products; a choice applies at once; on a
  phone, a panel that opens inside the page. This replaces step 4's window.
  1. **From 1 024px:** #left-column is a 300px sticky column beside the
     grid. The row is a flex row and follows the page's direction, so the
     column is on the left in French and the right in Arabic.
     « Masquer les filtres » / « Tous les filtres » hides and shows it,
     aria-expanded follows, and the choice is remembered in this browser
     (localStorage, try/catch).
  2. **Below 1 024px:** the script moves the same node under the bar above
     the products. There it opens as a bordered panel that pushes the
     products down and stays open while filtering. It scrolls into view
     below the fixed header (scroll-margin-top).
  3. **A choice applies at once,** through ps_facetedsearch's own
     handlers.
     - Gone: the pending fetch, the snapshot, the capture-phase
       interception, the scrim, the white « × », the focus trap and
       « Afficher les résultats ».
     - Kept: the head (« Filtres », « Réinitialiser » shown only when
       something is on), « Catégories » as a tree of links, every section
       open, « Voir plus », the find box, and the two-handle price. The
       price is sent when a handle is let go, or with « Appliquer » /
       Enter.
     - The column is a labelled region, not a dialog.
  4. **Measured** in FR and AR at 1440, 1024, 768 and 375px:
     - the column at 300px beside a 1 013px grid at 1440 (627px at 1024);
     - a value applies at once (216 → 38 / 6), the URL follows, the column
       stays;
     - hidden → the grid widens to 1 313px, still hidden after a reload,
       shown again;
     - on the phone, the panel opens 18px under the bar, its title below
       the header;
     - no horizontal scroll; axe-core: no violation.

     Five twizatags assertions now describe this; all 7 module suites pass.
- **Owner, 2026-10-13 — hidden until asked, as on Etsy's search page.**
  The owner said « أريد أن تكون الفلاتر غير ظاهرة إلى أن تضغط "Tous les
  filtres" », then « كما هو الحل في موقع Etsy في صفحة البحث ». Etsy's
  search page was checked on 2026-10-13 (screenshot of
  /search?q=moroccan rug): « Show filters » leads a full-width bar of chips
  and sort above the grid, and the filters are hidden until it is pressed.
  1. **Every page load starts with the filters hidden,** at every width.
     The 2026-10-13 « remember the choice » (localStorage) is gone. Open,
     the column stays open while filtering (the module's updates keep the
     state).
  2. **The column now lives in #products, just after the bar,** at every
     width. The bar keeps its whole width when the filters open.
     - From 1 024px, #products becomes a grid: the bar on row 1, the
       column (300px, sticky) on rows 3–4 beside #js-product-list. The rows
       are named outright, because auto-placement put the grid under a tall
       column.
     - Below 1 024px it is a panel above the grid.
     - One class, `body.tw-filters-open`, for both.
  3. **No flash:** the head's inline script marks `<html class="tw-js">`,
     and twiza.4.css hides the column until custom.4.js is ready. Checked
     with the script blocked: the column is not drawn.
  4. **Measured** in FR and AR at 1440, 1024, 768 and 375px:
     - closed: no column, the grid as wide as the bar (1 313px at 1440);
     - open: the bar unchanged, the column 35px under it beside a 981px
       grid (595px at 1024, on the right in Arabic), or above the grid on
       a phone;
     - a value applies at once (216 → 38 / 6), and the column stays open;
     - no horizontal scroll; axe-core: no violation; all 7 module suites
       pass.
- **Owner, 2026-10-13 — the filters on the search results page too**
  (« يجب أن يظهر الفلتر في صفحة نتائج البحث أيضا »). Done in four approved
  steps.
  1. **A filter set for the search page.** ps_facetedsearch 4.0.0 filters a
     search (« experimental ») only when a set is attached to its `search`
     controller (layered_category, id_category 0); none was.
     - `../twiza-tools/search-facets.php up` copies the Marketplace's set
       (Type, Style, Matière, Technique, Origine, Catégorie, Options,
       Prix); `down` removes it, and the search is the core's again.
     - **Relevance would have been lost:** the module finds the same
       matches but sorts them by catalogue position, so « Le plus
       pertinent » meant nothing. The owner chose to fix it.
     - **twizatags 1.5.0.** Its collection search (ADR-328 §6), which
       already wrapped the core search:
       - now wraps ps_facetedsearch's provider when the search page has a
         set;
       - puts the matches back in the order PrestaShop's own search ranks
         them when the sort is « position »;
       - hands on the facets.
     - **Hook order:** twizatags answers `productSearchProvider` first
       (position 1), because the first provider returned is the one used.
     - **Measured on 9 words** in FR and AR, for every sort and page, with
       the collection chips: the same counts and the same order as before.
     - **Five products that never were in the module's price index**
       (1248, 1250, 1256, 1257, 1260) were indexed with
       `indexProductPrices`. Every price sort and price filter had been
       dropping them, on the category pages too.
  2. **The search page takes the left-column layout**
     (`theme.yml` and `config/themes/twiza/shop1.json`). The filters
     behave as on a category: hidden until « Tous les filtres », then
     opening under the bar.
     - **Theme markup:** PrestaShop draws filters with the provider's own
       templates only when the provider is a `FacetsRendererInterface`;
       otherwise it draws classic's markup.
       `FacetedCollectionSearchProvider` therefore hands the drawing to
       ps_facetedsearch, and so to the theme's facets.tpl.
     - **Catégorie is a ticked filter here, not a tree of links:** a
       search has no category to branch from.
     - **No empty region:** the « Catégories » region is hidden where there
       is no tree (axe: aria-prohibited-attr).
  3. **Review.** 22 searches (misspellings, Arabic forms, nothing found,
     empty) gave the same results with the filters on and off. Chips, page
     2 and a filter chosen from page 2 work. Two faults were found that
     category pages had too, and both are fixed in custom.4.js:
     - **« Précédent » after a filter** changed the address but not the
       products. Classic reloads a history entry's `current_url`, and the
       first entry had no state; it now gets one.
     - **The keyboard focus fell to the page** when the module redrew the
       filters. It now returns to the same value, found by its section and
       its words, since the ids are drawn at random.
  4. **Checks:** FR and AR at 1440, 1024, 768 and 375px, with no
     horizontal scroll, no JS error and no axe violation. The search page
     responds in 0.47–0.78 s (about +0.1 s to count the filters). All 7
     module suites pass (twizatags 350).

### ADR-341 — A row of collections under the header, chosen in the back office, as on Etsy (2026-10-14)

**The request.** The owner asked on 2026-10-14 for « عدد من الأوسمة الرئيسية
تظهر ما بين قسم الهيرو و الهيدر (كما يوجد في Etsy)، تحديد الأوسمة التي تظهر
انطلاقا من الإدارة ». The work was done in four steps, each approved.

**The owner's answers.**
- **Source:** the twizatags collections. twizatags is the module that is
  switched on; twizasupertags is off (active 0, no shop row). When and by
  whom it was switched off is not recorded, and it was left as it is.
- **Look:** text links, as Etsy's row under its header.
- **Pages:** the Marketplace, the search results and the category pages.
- **Cards:** asked for later, then withdrawn by the owner the same day
  (« أكمل كما هو الحال في Etsy و تجاهل طلب البطاقات »). Etsy's live home
  page, checked that day, shows text links under its header and keeps photo
  cards for further down.

1. **Choosing (twizatags 1.6.0).**
   - **The screen:** a « Bande sous l'en-tête » / « الشريط تحت الرأس » panel
     in the main tags screen. Each collection has a box and a « Position »
     number.
   - **`Domain\TopRow`** keeps the collections that are ticked and known,
     each once, in the order typed; a ticked collection with no number comes
     after the numbered ones. At most 12.
   - **Storage:** `Infrastructure\TopRowRepository` keeps the choice in one
     setting, `TS_TOP_ROW` (JSON ids), apart from `ts_tag_placement`, so the
     doors placed on pages are not touched.
   - **What a visitor sees:** only collections that are switched on and hold
     a visible product.
   - **Rules:** nothing chosen means no row. Saving needs the edit right.
     FR and AR.
   - **The rank column says « Position » / « الترتيب », never « Order »,**
     under the owner's word rule of 2026-10-02 (a rank is not a customer
     order); the twizasolidarity suite caught the first wording.
2. **The row.**
   - **Data:** `assignTopRow()`, run from displayHeader, assigns
     `$ts_top_row` on the `category` and `search` controllers only. The
     collection being read, or the one whose shelf is being read, is
     current.
   - **Markup:** `_partials/tw-toprow.tpl` sits after `</header>`, in the
     page's flow, so it scrolls away and the fixed header keeps its height
     everywhere. It is a `<nav>` named « Collections » / « المجموعات », with
     `aria-current` on the current collection.
   - **Look (CSS « THE ROW UNDER THE HEADER »):**
     - a light band (#FAF9F6), so it is not read as the main menu, which
       is also centred text, just above;
     - 14px links, 44px targets, `justify-content:safe center`;
     - the gap above the content becomes 12px, the row taking the space
       that stood there.
3. **Review.**
   - **Initial choice:** the owner named no collections, so the seven
     holding the most products were set, largest first: Mode & Accessoires,
     Beauté & Soin, Produits du terroir, Cadeaux & Coffrets, Maison &
     Décoration, Tapis & Textile, Art de la table. The owner can change it
     on the screen.
   - **Widths:** the row fits on one line from 1 280px (and at 1 024px in
     Arabic); narrower, it scrolls sideways.
   - **Edge fade:** `custom.4.js ▸ topRowFade` fades the side that has more,
     as on Etsy. It works in RTL, where `scrollLeft` runs negative.
   - **Checks:**
     - the keyboard reaches the row just after the header, with a visible
       outline, and Enter opens the collection, which is then current;
     - axe-core finds no violation and there is no JS error, in FR and AR at
       1 440, 1 280, 1 024, 768 and 375px;
     - the row costs 1.8 ms on the server.
4. **This record**, a recap (`RECAP-ADR-341.md`), and an Arabic guide to the
   panel (`modules/twizatags/docs/guide-top-row-ar.md`).

**Not done.**
- **Nothing was copied to twiza.ma.**
- **No collection images:** none of the collections has an image in
  Catalogue ▸ Catégories.
- **Owner, 2026-10-14 — « أبقِ وحدة Super Tags معطّلة ».** twizasupertags
  stays switched off. Its data (5 tags, 2 types, category assignments) is
  kept, and the theme reads it only through `|default:`, so nothing breaks
  without it. The main tags in use are twizatags' collections.
- **Owner, 2026-10-14 — the row's links as small cards, as on Etsy.**
  - **Hover:** a pale orange ground (`--orange-soft`).
  - **Pressed, and on the collection being read:** a 2px orange frame
    (`--accent-deep`), radius 10px, with the bold weight kept on the current
    one.
  - **Nothing moves:** the frame's room is kept transparent.
  - **Focus:** a mouse click shows the frame only; an older rule had drawn
    an outline on every focus. The keyboard keeps its 2px ring.
  - **Size:** links are 40px tall in a 53px row.
  - **Checks:** FR and AR at 1 440 and 375px, axe-core with no violation.

### ADR-342 — The Univers back-office screen made clearer and easier (2026-10-14)

**The request.** The owner asked on 2026-10-14 to review the Univers screen
in the back office and make it clearer and easier (« قم بمراجعة واجهة
Univers في الباك أفيس لتحسينها و جعلها اكثر وضوح و سهولة »). It was done in
four steps, each approved.

**Changes to the screen only.** No table, no handler and no storefront page
changed.
- Every action posts the same field names as before.
- Saving was tried from both buttons with nothing changed: the univers'
  row was byte-identical after.

**Two false alarms.** The first screenshots seemed to show two defects;
both came from the server's fonts, not from the site.
- Headless Chromium on this server lacks monospace and Arabic fonts, so it
  drew empty boxes for `<code>` and for Arabic text.
- It also dropped French accents.
- The page's own text (`innerText`) was correct each time.

1. **The list.**
   - **Publication first:** whether the pages are published is said first,
     as a banner with its button (« Publier les pages »). It used to be a
     panel in the middle.
   - **One status in words:** « En ligne » appears only when visitors can
     open the page. With the pages unpublished, a complete univers is « Prêt
     — pages non publiées », info tone, never green: `_health.tpl` reads
     `$ts_pages_public`, now assigned for every view. Its page says the same.
   - **Columns:** Univers (name, tagline) · Où · Ce qu'il accueille ·
     Produits en vente · État · Actions.
     - « Ce qu'il accueille » gives names (`admitsLabels()`): « Type :
       Zerbia », « Art du Métal, Matière : Cuivre ».
     - « Maroc » takes in « Tout le catalogue ».
     - Gone from the list: the technical code, the position number and the
       second « Actif » column. Switching on and off stays in Actions.
   - **Aperçu:** « Voir » becomes « Aperçu » while the pages are
     unpublished.
2. **One univers, in five numbered sections**, with a navigation that stays
   at the top:
   - **The sections:** ① Présentation ② Où ③ Ce qu'il accueille (categories
     and product types in one panel) ④ Produits ⑤ Avancé.
   - **How each saves:**
     - every section says it in one line (« enregistré dès que vous
       l'ajoutez »);
     - the button says « Enregistrer la présentation » (« Créer l'univers »
       when adding).
   - **The search-engine fields** fold away; they open by themselves when
     filled.
   - **Code, position and « Actif»** moved to « Avancé ». They still post
     with the presentation form through the HTML `form="ts-uv-page"`
     attribute, so there is one save and one unchanged handler. At creation
     they stay at the top, because the code and « Actif » are needed then.
3. **The rule and its updates, in plain words.**
   - « Règle d'appartenance » and « Passages » become « Mise à jour
     automatique des produits » and « Dernières mises à jour ». Each update
     says who started it (the automatic update, a technical script, or
     someone from a univers page), and what it added and took out.
   - **Undo:** « Annuler cette mise à jour » asks first, with its numbers.
     The sentence travels in a `data-ask` attribute read by
     `window.confirm`, not in a script. It was tried and refused: nothing
     was posted.
   - **A univers' page** says its products as a sum: « La règle trouve X
     produit(s) ; Y ajouté(s) à la main. Au total, Z … dont W en vente ».
     The old wording put « La règle trouve 0 » above a list of 12.
4. **Review.**
   - **Arabic:** seen through a temporary SuperAdmin whose language is
     Arabic, deleted after (0 left).
     - Every word of the interface is Arabic; the Latin words left are
       place and product names, which are data. The page is RTL.
     - One word, « الفئات », for a category.
     - The house rule « the number never before the noun it counts » (a
       twizasolidarity test) caught « كل %min% دقيقة », which became
       « المدة بالدقائق: %min% ».
   - **axe-core:** no violation on the list or a univers' page, in FR and
     AR, with a focused button too.
     - To get there, PrestaShop's own turquoise (2.3:1), greys (2.4–3.9:1)
       and focused-button grey were darkened inside `.ts-uv` only.
     - Labels were tied to their fields, and the place, category, type and
       photo fields were given names.
   - **Keyboard:** the navigation shows its focus. Enter jumps to the
     section, which sits below the sticky navigation (`scroll-margin-top`).
   - **Tests:** 1110–1112 in twizauniverse (904 assertions); all 7 module
     suites pass.

**Not done.**
- **Not exercised in the browser:** the actions that add or remove a place,
  a category or a product. Each triggers the automatic update at once, and
  this shop's membership should not move for a check. Their field names are
  held by test 1111.
- **Noticed in the data, not changed:** the rule finds 0 products in « Tapis
  de Boujaad » (2 by hand) and « Cuivre de Fès » (12 by hand). Every product
  in those univers was put in by hand.
- **Nothing went to twiza.ma.**

### ADR-318 addendum — « Ajouter une spécialité » lists the trades only (2026-10-15)

The owner asked: « أصلح قائمة إضافة تخصّص في ملف الشريك ».

**The defect.** `SpecialityRepository::selectable()` listed every active
leaf category in the whole tree, 84 entries. That mixed four kinds of
category:
- the trades' sub-categories;
- the commercial families' collections (« Hicham Test », « TWIZA
  Design », « TWIZA Gift »…);
- their shelves, which repeat the trades' names (« Cheveux » twice,
  « Huiles » twice…);
- the univers (« Nos Univers › Tapis d'Azilal »).

The partner guide's inventory found it on 2026-10-15.

**The change.**
- **The list:** the active leaves under the shop root's active children
  (the 12 trades of ADR-334), grouped by trade and in the trades' order.
  A trade with no sub-category is its own entry, named once.
- **The two branches left out:** `TS_TAG_ROOT_CATEGORY` (202) and
  `TS_UNIVERSE_ROOT_CATEGORY` (194), read from their settings, with no id
  in the code.
- **Result:** 32 entries in 12 groups, the same in French and Arabic. The
  suggestions « Suggérées d'après vos produits », which use the same list,
  dropped from 8 to 3 for DEMO-C01.

**Data.** No held speciality and no declaration was on a category that
left the list (1 held, 4 declarations, all under trades). Even so,
`SpecialityRules::refuse()` now lets a partner give back a HELD
speciality whose category has left the list; adding still requires a
listed category. Test 1074.

### ADR-343 — The fair allocator becomes its own module, twizaallocation (2026-10-19)

**The request.** The owner asked what could still be separated from
twizasolidarity. A coupling measure named the allocator first: 22 files in
`Allocation`/`Assignment`, 18 dependencies out and 4 in. The owner answered:
« نعم، ابدأ بخطة فصل الموزّع العادل ». The work ran in five steps, each
approved before it began. The record of each step, with its measurements,
is in `docs/ALLOCATOR-SEPARATION-INVENTORY.md`.

**What left.** 64 files:
- the observation;
- the frozen SOLIDARITY_V1 policy;
- the simulation laboratory;
- the shadow runner;
- the operational allocator and its rollout control;
- eight repositories;
- six CLI scripts.

It also took four tables (`ts_allocation_opportunity`, `_candidate`,
`_shadow` and `_decision`), five `TS_ALLOCATION_*` settings, the
observation panel and 77 test topics.

**What stayed in the core.**
- **`Assignment`**, the supply responses. The partner space and the order
  page use it.
- **`ts_batch_allocation` and `ts_fulfillment_allocation`**: stock tables
  despite their names.
- **`ts_order_outcome_decision`**, which belongs to after-sale.
- **The allocator never appears in the partner space**, so it needed no
  section hook.

**Decisions.**
1. **Two ports, and no answer is never « nobody ».**
   - **`actionTwizaAllocationInputs`**: the allocator asks the core. Its
     interface is the allocator's, and the core answers with
     `CoreAllocationInputs`. It covers the offers (demo partners excluded),
     the stock, the badge gate and preference, a partner's geography and
     seller facts, the active assignment, the one automatic write, the
     stock lock, the units owed, the fixtures and existence.
   - **`actionTwizaAllocationEvidence`**: the core asks the allocator. Its
     interface is the core's, `Twiza\Solidarity\Extension\AllocationEvidence`.
     It answers with the candidacies and observed regions for the seller
     facts, the candidate count, and the allocator's integrity checks by
     group.
   - **With nobody answering:**
     - the observer records nothing (`allocation_inputs_unanswered`);
     - the materialiser and the operational allocator refuse;
     - the seller facts read as before the log existed;
     - the allocator's checks are not listed.
   - Each query moved unchanged. Equivalence was measured in two
     processes, old code against new: the seller facts of 206 partners and
     the 858 diagnostics checks came out identical.
2. **A declared dependency, on pure rules only.**
   - twizaallocation depends on twizasolidarity and twizauniverse, and
     loads their autoloaders.
   - From the core it uses value types and pure rules only:
     `OfferSupplyEligibility`, the status lists, the fact catalogue,
     `FulfilmentExecutionMode`, `OrderStateOutcomeMap`, the logger and the
     source index.
   - Every table and every service is asked through the port.
   - Test 1113 holds both directions, and a mutation in each direction
     fails it.
3. **The hook order is a decision, not an accident.** The observer
   measures sellable stock. twizasolidarity then confirms the reservation
   on the same `actionValidateOrder` and writes stock movements. So
   twizaallocation sits before it: `orderHooks()`, position 4 against 5.
4. **Same tables, same rows, same settings.**
   - `CREATE TABLE IF NOT EXISTS` adopted the existing tables.
   - A setting is written only where none is set, and its default is
     closed.
   - The core's schema lists name the tables as twizaallocation's, as for
     the geography and the keywords.
   - An uninstall drops nothing.
5. **The source checks still read the allocator.** By default,
   `ModuleSourceIndex` walks both trees at the same relative paths. Every
   assignment, simulation, decision and observation guard written against
   the allocator's code still reads it. This is an audit, never a runtime
   dependency.
6. **Its own screen and its own suite.**
   - **The screen:** « Répartiteur équitable » / « الموزّع العادل », under
     the TWIZA settings, with the observation panel moved unchanged and
     its FR and AR units. Access rights are those of the TWIZA screen.
   - **The suite:** 77 topics moved with their numbers, plus 1114.
     twizasolidarity keeps the topics on how it uses the allocator. The
     total is 28 049, as before the split.
   - **The live harnesses** and the eight allocator design documents moved
     with it.

**Versions.**
- twizasolidarity 1.77.0 added the ports.
- twizasolidarity 1.78.0 installs twizaallocation 1.0.0 and leaves
  `actionOrderStatusPostUpdate` and `actionTwizaAllocationEvidence`.

**Verified on twiza.pro.** At every step, the following were identical to
the step-1 baseline:
- the four tables (rows and `CHECKSUM`);
- the five settings;
- `allocation-simulation`, `solidarity-v1-simulation --suite`,
  `shadow-v1 --all-observed` and `allocation-health`.

The fresh-install simulator found no error and no difference. An uninstall
and a reinstall gave back the same state.

**A trap.** A CLI that calls `Module::install()` without booting `AppKernel`
stops in silence halfway: the module row is written, with no hooks and no
tab. The real paths (`cli/upgrade.php`, the back office) boot it. The state
was restored within minutes.

**Not done.**
- **The live harnesses `tests/harness/e4-*` and `e5-suite.php` were not
  run.** They write fixture orders and open the operational gate while they
  run, so the owner decides.
- **The operational allocator stays OFF.** Observation stays `observe`.
- **Nothing went to twiza.ma.**

### ADR-343 addendum — the criteria shown, never set (2026-10-19)

**The request.** The owner asked how to set the allocation criteria. The
answer was that they are not settings: they are the frozen SOLIDARITY_V1
policy. The owner then asked for a back-office screen that shows the
criteria and their state (« أريد شاشة في الإدارة تعرض المعايير وحالتها »).
It was done in three approved steps.

**Decisions.**
1. **Shown, never set.** The section on « Répartiteur équitable » has no
   form, no button, no field and no link (test 1116). Changing a criterion
   stays what it was:
   - a new policy version, with a new identity;
   - simulated, then compared in the shadow, then decided by the owner.

   A screen that could flip a criterion would let the basis of fairness
   change with one click. The approved-identity gate exists to refuse
   exactly that.
2. **Read, never written down.** `PolicyDescription` describes the very
   `SolidarityV1Policy` the operational allocator constructs. It reads:
   - its parameters and identity, against `APPROVED_POLICY_IDENTITY`;
   - the refused features, from `FeatureAdmissibility::refusedCodes()`;
   - the five settings, normalised as the allocator normalises them;
   - the opportunity counts, from `OperationalHealthRepository`.

   Test 1115 holds this:
   - a moved parameter changes the description;
   - a parameter the policy declares or reads but the description does
     not describe fails the suite (proved by mutation).
3. **The shadow flag is reserved, and the screen says so.**
   `TS_ALLOCATION_SHADOW_POLICIES` is read by no code. P17-E3 added no
   hook, so the shadow never runs on its own whatever its value. The screen
   shows the raw value and says « never automatic ». Test 1115 fails the
   day something starts reading the flag, so the sentence cannot go stale.
4. **Where it makes a difference.** The section counts the observed
   opportunities on twiza.pro on 2026-10-19: 42 in all, 11 with no eligible
   partner, 23 with one and 8 with several. The criteria only change the
   outcome in the last case.

**Accessibility.** axe-core found no violation on the whole screen, in
French and in Arabic. To get there:
- PrestaShop's help text (2.99:1) and badges (2.16:1) were darkened on this
  screen only, by `views/css/admin.css` scoped to `.ts-alloc`, which test
  1116 holds;
- the sub-headings are `h2`.

**Translations.** 72 new units in French and in Arabic; 94 in all.
PrestaShop's cached fr-FR and ar-SA catalogues were cleared so the new
units show.

**Not changed.** No criterion, no parameter and no setting. The
operational allocator stays OFF. **Nothing went to twiza.ma.**

### ADR-344 — Allocation policies are composed in the back office, with SOLIDARITY_V1 as the default (2026-10-19)

**The request.** The owner, 2026-10-19:

> « نريد سياسة توزيع متغيرة حسب ما نراه مناسب… ينبغي أن يكون للإدارة القدرة على صياغة صيغة جديدة كل مرة تتناسب ورؤية Twiza… بأقصى حد من المرونة، فدور تويزا هو خلق سياسة توزيع في كل مرة تتناسب مع أحوال ومتغيرات عدة قد تكون غائبة عن النظام نفسه ».

An equal split is not the only fair split. A default fair formula stays, and
TWIZA composes new ones as it sees fit.

**What it reverses.** Two earlier owner decisions:
- **The single frozen policy** (P17-E1…E5, the approved-identity gate),
  which becomes a set of policies with versions;
- **E-B, lexicographic and never weighted,** which becomes « rank steps
  and/or weighted or formula steps ».

SOLIDARITY_V1 itself is unchanged and stays lexicographic. The guard
`allocation_weights_introduced` now exempts `Domain/Policy/Builder/` only.

**The owner's answers** (2026-10-19, asked in Arabic):
1. **The seven performance criteria P17-E0 refused** (acceptance rate,
   execution reliability, dispatch speed, delivery speed, seller fault rate,
   realised turnover, customer satisfaction) are **allowed, with a visible
   warning** wherever a policy uses one.
2. **Activating a policy is the owner's alone.** Any authorised employee may
   draft and test.
3. **Several policies by scope:** a default one, plus policies for a
   category, a product or a period (a campaign), with an explicit priority.

**What stays.** Flexibility is in what a policy says, not in how it comes to
apply:
- **Tested first:** every policy is tried against the observed
  opportunities and the scenarios before it applies.
- **Immutable once published:** a change is a new version, whose identity is
  the sha256 of its canonical definition. Every decision carries that
  identity.
- **Logged:** every activation is an append-only row, and can be rolled back.
- **Eligibility first:** every policy begins with eligibility, so an
  inactive offer, an unverified partner or a missing required badge is never
  chosen (`eligibility_must_come_first`). This is a proposal put to the
  owner with step 1, not one of the owner's answers.
- **Missing values:** a criterion that cannot be measured for a partner
  counts as neutral by default. Each policy may choose `exclude` or `last`
  instead.
- **The operational allocator stays OFF** until the owner opens it.

**Step 1 (twizaallocation 1.1.0).**
- **Eight tables:**
  - `ts_allocation_policy` and `_lang`;
  - `ts_allocation_policy_version` (a draft may change, a published version
    never does);
  - `ts_allocation_policy_scope`;
  - `ts_allocation_policy_activation` (append-only);
  - `ts_allocation_factor`, `_lang` and `_value`: TWIZA's own factors, what
    the system cannot know.
- **Quotas have no table.** They are part of a definition, so they are
  versioned with it.
- **The definition** (`PolicyDefinition`, schema 1) is an ordered list of
  steps, each one of `filter`, `collapse`, `rank`, `score` (weights or a
  formula) or `tie_break`. It rests on the criteria of `CriterionCatalogue`:
  - the built-in criteria;
  - the seven performance criteria, flagged;
  - `factor:<code>`.
- **SOLIDARITY_V1 as version 1.** `V1Definition` translates it from its own
  parameters. It is seeded as version 1 of the default policy, published,
  active and scoped to everything, with `legacy_identity` = the approved
  identity of the frozen policy.
- **No behaviour change:** the operational allocator does not read these
  tables yet. It keeps the frozen V1 and its gate until step 6.
- **Test:** 1117.

**Steps to come**, each approved before it runs:
2. the engine and a safe formula language, with V1 parity proved through it;
3. TWIZA's factors and quotas;
4. the policy editor, FR and AR;
5. simulation and comparison in the back office;
6. publishing, owner-only activation and rollback;
7. tests, documentation and the Arabic guide.

#### ADR-344, step 2 — the engine and the formula language (2026-10-20)

**The owner approved the two proposals of step 1** with « نعم، ابدأ بالخطوة 2 »:
- every policy begins with eligibility;
- an unknown value counts as neutral by default.

**The engine.** `PolicyEngine` runs any definition. It is pure: no database,
no clock, no randomness.
- **V1's criteria:** cold start, fairness and its badge band, locality, lead
  time, capacity margin, least recently allocated and the stable hash are
  SOLIDARITY_V1's stages, reproduced line for line. `SolidarityV1Policy` is
  not touched, and its identity is still the approved one.
- **Beyond V1:** TWIZA factors (`factor:<code>`), quotas (target shares) and
  the badge preference as a criterion. A performance criterion with no
  measurement decides nothing.
- **Steps:**
  - a `filter` step that would leave nobody is recorded and leaves the field
    unchanged: an order is never left without a supplier because a condition
    matched no one;
  - a `score` step adds weights, optionally normalised per pool, or evaluates
    a formula.
- **Unknown values:**
  - **neutral:** in a rank, an unknown is kept beside the best, as V1's
    locality does; in a score, it takes the median of the known values;
  - **exclude:** the step drops it, unless nobody has a value;
  - **last:** it is kept only if nobody has a value.
- **Determinism:** a policy that leaves partners level is settled by a stable
  hash salted with its identity, so every policy decides deterministically.
- **Adapter:** `DefinedPolicy` gives a definition the shape `SimulationRun`
  and `ShadowRunner` take, so a draft is simulated and shadowed exactly where
  V1 is.

**The formula language** (`Formula`). It parses into a tree and evaluates the
tree, and nothing else. The grammar has:
- numbers;
- criterion names, with `factor_x` for `factor:x`;
- `+ − × ÷ ^` and brackets;
- `min`, `max`, `abs`, `sqrt`, `log` and `if`.

It is never passed to `eval` or a callable. A division by zero or a log of a
negative is unknown, never a number. A broken formula is refused when the
policy is written.

**Parity, proved.**
- **Scenarios:** 25 scenarios × 15 parameter variants × 2 fairness windows,
  that is 51 870 decisions. Every round gave the same winner and the same
  reasons as V1, with 0 differences.
- **The check catches a fault:** one changed comparison in the engine gave
  349 differences.
- **The 42 observed opportunities on twiza.pro,** read only: the same
  outcome, selection, competition, reasons, explanation and snapshot
  fingerprint, 30 of them with a selection, 0 differences.
- **What differs by design:** only the policy identity each result is
  stamped with, which is the definition's sha256.
- **Test 1118** keeps 5 variants of the scenario parity in the suite.

**Not changed.** The operational allocator still runs the frozen V1 and
stays OFF. No table, setting or row changed.

#### ADR-344, step 3 — TWIZA's factors, and quotas (2026-10-20, twizaallocation 1.2.0)

**The screen.** « Facteurs de répartition » / « عوامل التوزيع », beside
« Répartiteur équitable », with the rights of the TWIZA screen.
- **The list:** the factors, each with its name, its name in a policy
  (`factor:<code>`), its type, its default, how many partners hold a value,
  and its state.
- **A factor:**
  - its names and meaning in each language;
  - its code and type, which never change after creation, because a
    published policy names a factor by its code;
  - its optional bounds and default;
  - whether policies may read it;
  - a value for each of the 196 non-demo partners, from the partner core
    through the new port method `AllocationInputs::partners()`, with a
    filter to find one;
  - the latest changes.
- **The types:** a number, with optional bounds, or yes/no. A partner without
  a value takes the default. With no default, it has no value, and the
  policy's rule for unknown values applies.

**Every value change is logged.** `ts_allocation_factor_value_log` is
append-only and never rewritten. It records who changed which partner's
value, from what, to what, and when. A batch with one refused value saves
nothing, and the refusal names the partner. Every write is POST,
permission-checked, logged in PrestaShop's log and answered by a redirect.
The controller holds no SQL.

**Policies read factors** through `FactorRepository::context()`, which builds
a `PolicyContext`. Only active factors are read, and a partner without a
value takes the default.

**Quotas stay in the definition** and are versioned with it. A quota step's
`targets` map a partner to a share between 0 and 1, and the shares add up to
at most 100% (`PolicyDefinition::quotaErrors()`). They are set in the policy
editor (step 4).

**Checks.**
- **On twiza.pro:** the upgrade ran through `bin/console`, adding the two
  bounds columns and the log table. The fresh-install simulator found 13
  tables, 0 errors and 0 differences.
- **The three views:** they were rendered in FR and AR. axe-core found 0
  violations, after PrestaShop's turquoise (2.33:1) and grey (3.86:1) were
  darkened on these screens only.
- **The write path:** it was exercised by real POSTs inside a rolled-back
  transaction:
  - a bad code is refused;
  - a duplicate code is refused;
  - a value outside yes/no saves nothing;
  - accepted values are stored and logged;
  - a GET is refused;
  - the rollback left 0 rows.
- **Tests:** 1119. Test 1005 now places the demo filter precisely: once in
  the candidate read, once in the partner list.

**Not changed.** No factor exists yet, since TWIZA names its own. The
allocator still runs the frozen V1 and stays OFF.

**For the owner.** A factor value used by an ACTIVE policy changes what it
decides without a new activation. It is logged, but it is not reviewed.
Whether changing such a value should also be the owner's alone is an open
question, put to the owner with this step.

#### ADR-344, step 4 — the policy editor (2026-10-20, twizaallocation 1.3.0)

**The screen.** « Politiques de répartition / سياسات التوزيع » sits beside
« Répartiteur équitable » and « Facteurs de répartition », with the same
rights. It lists the policies. A new policy starts from the starter policy
(eligibility, one partner counts once, fairness, then the two tie breaks) or
from a copy of any published version. A policy's page shows its names, its
versions, the active version step by step, where it applies, and its draft.

**The draft editor.** Each step is a row: a kind, a criterion, and only the
fields that criterion uses. These fields are a threshold, a fairness formula
and badge band, bounds, quota targets, or a score written as weights or as a
formula. Buttons add, remove and move a step. The JSON is editable too, for
what the form cannot say. The draft's faults are shown in words, step by
step. A performance criterion is not hidden: it shows the owner's warning
(step 1 decision). `PolicyForm` turns rows into a definition and back. It is
pure, and what it produces is still checked by `PolicyDefinition::errors()`.
SOLIDARITY_V1 through the form and back keeps its identity.

**Only a draft is written.** `PolicyEditRepository` puts `status = 'draft'` in
the WHERE of every UPDATE and DELETE on a version. A published version
cannot be changed even if a caller aims at it, and a real POST at v1 proved
it. There is one draft per policy at a time. A scope is written only while
the policy is not the default and has no active version. Once a policy
applies to orders, where it applies is the owner's (step 6). Nothing here
publishes or activates.

**Two firewalls kept as they are.**
- `allocation_refused_feature_consumed` reads module code for the seven
  performance codes. Their names therefore live in a template
  (`_performance_name.tpl`), shared with the criteria screen, and not in PHP.
- `proposal_module_writes_catalogue` saw `new Product(`. A product scope is
  now checked with `Product::existsInDatabase()`.

**Checks.**
- **The five views:** list, add, the default policy, its draft and a trial
  policy, rendered in FR and AR. axe-core found 0 violations once links inside
  a line of text were underlined.
- **The write path:** 18 real POSTs inside a rolled-back transaction:
  - bad and duplicate codes are refused;
  - create from V1 keeps the definition;
  - form saves, add, move and remove work;
  - bad JSON is refused;
  - a scope with a period is added, and a backwards period is refused;
  - the default policy's scope is refused;
  - a second draft is refused;
  - `updateDraft` and `deleteDraft` aimed at the published v1 leave it intact;
  - a GET is refused;
  - after the rollback the DB is as before.
- **Tests:** 1120. All 8 suites pass. The fresh-install simulator found
  0 differences, and the 858 diagnostics are unchanged.

**Not changed.** The allocator still runs the frozen V1 and stays OFF.

**Still open for the owner.** Whether a factor value used by an active
policy is the owner's alone (step 3).

#### ADR-344, step 5 — trying a policy before it applies (2026-10-20)

**What the owner sees.** A policy's page has a new section, « L'essayer sur
les demandes observées / تجربتها على الطلبات المرصودة ». It tries the draft,
or any published version, on the demands TWIZA has observed, beside the
policy in force. The policy in force is this policy's active version, or the
default policy's when this one is not active. The section shows:
- **the counts:** demands tried; with no partner, one partner or several;
  same partner chosen, a different partner chosen;
- **who would receive what:** for each partner, how often it could supply,
  and what each policy gives it;
- **the demands where they differ:** the first 50, each with its product and
  both choices.

A faulty version is refused, and its faults are named. A policy with a scope
is tried only on the demands its scope covers. A policy without one is tried
everywhere, and the screen says so.

**Why not the simulator.** `Simulation\` is the laboratory. `SimulationGuard`
refuses to run it outside the command line, and production code may not name
it (ADR-278). That wall is kept as it is. `PolicyReplay` lives on the
production side. It uses exactly the allocator's own path:
`CandidateMaterialiser`, then `ProductionSnapshotAdapter`, then `choose()`.
What it shows is what the allocator would do, not what a model of it would
do. The 25 synthetic scenarios stay in the laboratory, from the command line.

**"Today".** The candidates are built from today's catalogue, stock and
history: the same demands, arriving now. The screen says so. On twiza.pro
this gives 12 demands with no partner, 26 with one and 4 with several, where
the observation recorded 11, 23 and 8 when the demands arrived.

**Read only.** Nothing is written, logged or sent. Trying is a plain read,
with no submit and no redirect. It is bounded to the 500 most recent demands.
A checksum of all 158 `ts_` tables before and after a replay was identical.

**`ScopeMatch`.** It is pure. It answers whether a scope covers a demand: all
orders, a category or a product, a period closed at both ends, and an
inactive or unknown scope covers nothing. The gate in step 6 will use the
same answer, so the replay and the gate cannot disagree about what a scope
means.

**Checks.**
- **On twiza.pro:** V1 beside itself gives 0 differences on 42 demands. A
  fixed-draw policy gives 3 differences, all on product #1253, where two
  partners could supply.
- **The four new views:** rendered in FR and AR. axe-core found 0 violations
  across all 18 views.
- **Tests:** 1121, with four mutations each caught. All 8 suites pass. The
  simulator found 0 differences, and the 858 diagnostics are unchanged.

**Also fixed.** The performance warning had fallen back to the bare code
(`3cd8178c`).

**Not changed.** The allocator still runs the frozen V1 and stays OFF.

#### ADR-344, step 6 — the owner publishes, activates and rolls back; the allocator runs what is in force (2026-10-20, twizaallocation 1.4.0)

**Who the owner is.** The owner answered: every account with the SuperAdmin
role. `OwnerRule` therefore holds an active employee whose profile is
PrestaShop's administrator profile. Who holds that role is decided where
PrestaShop decides it, in « Employés », not by a list of names kept here.
Today that is 4 active accounts. Every owner's act is refused to anyone
else, and the refusal is logged at severity 2.

**The owner's acts** (`PolicyLifecycleRepository`):
- **Publish:** only a valid draft can be published, with `status = 'draft'`
  in the UPDATE's own WHERE. Its identity is fixed at that moment, and its
  definition is stored in canonical form. A draft identical to a published
  version is refused.
- **Activate:** only a published version of the same policy, with a reason,
  and still matching its identity, can be activated. Closing the open row
  and opening the new one happen in one transaction, which joins the
  caller's transaction when there is one (`@@in_transaction`). A policy
  therefore never has two versions in force.
- **Roll back:** this is activating an earlier version. The history keeps
  both acts, with who and why, and the screen shows them.
- **Take out of force:** any policy but the default. The default always
  keeps a version in force.
- **An active policy's scope:** an owner may change it. The default policy's
  scope never changes.
- **Factors:** a factor that a policy in force reads (its values, default and
  bounds) can be changed by an owner only. This closes the question left
  open in step 3, by the owner's answer of 2026-10-20.

**What applies to a demand** (`PolicyResolver`). It is pure, and it goes
through the same `ScopeMatch` as the replay:
1. a covering scope of a non-default policy in force, by priority, then the
   latest activation, then the lowest policy id;
2. otherwise the default policy's version in force;
3. otherwise nothing, and the allocator refuses.

**The allocator** (`ActivePolicySource`). With no policy handed in, the
operational allocator runs the version in force for each demand, held to its
identity as the frozen policy always was:
- A version that carries the legacy identity (SOLIDARITY_V1) still runs as
  the frozen `SolidarityV1Policy`, not through the engine. It is held to
  `solidarity-v1-offline-1/1743361d8a95`, and only while its stored
  definition is still V1's.
- Every other version runs through the engine (`FactorAwarePolicy`, reading
  the factors of exactly the demand's candidates). It is held to the
  identity fixed when it was published.
- A definition that no longer matches its identity is refused, never
  repaired.

A policy handed in (the tests) still runs alone against the frozen identity.

**Checks.**
- **Dry runs:** with V1 in force, 42 dry runs of the operational allocator
  gave 0 differences from the frozen V1, with the same `policy_id`, and wrote
  nothing (checksums of all `ts_` tables).
- **Inside a rolled-back transaction:**
  - a policy scoped to product #1253 ran for that product only, under its
    own identity;
  - a tampered definition was refused with `POLICY_IDENTITY_DRIFTED`;
  - with nothing in force, the refusal was `NO_POLICY_IN_FORCE`.
- **15 real POSTs:** owner and not owner, through publish, activate, reason,
  already active, an active policy's scope, an identical draft, taking out
  of force, the default, another policy's version, and a GET.
- **The factor lock:** a factor read by a policy in force is refused to a
  non-owner and accepted for an owner.
- **axe-core:** 0 violations on the 22 views.
- **Tests:** 1122, with five mutations each caught; 1120 restated. All 8
  suites pass. The simulator found 0 differences, and the 858 diagnostics
  are unchanged.

**Not changed.** The operational gate stays OFF. SOLIDARITY_V1 is still the
default policy's version in force. Nothing was published or activated on
twiza.pro. The harnesses `e4-*` and `e5-suite.php` were not run.

#### ADR-344, step 7 — documentation and the last check (2026-10-20). ADR-344 COMPLETE

**One screen fix found while documenting.** Since step 6 the criteria screen
was still presenting SOLIDARITY_V1 as what decides everything. It now says
so in two cases:
- when other policies are in force for part of the orders, naming them;
- when the default policy no longer runs V1.

It names « Politiques de répartition » in words: the criteria section holds
no control, not even a link (test 1116). A first version did carry a link,
and it was committed with that test failing (`f538b7ec`). It was corrected
in `7c3dba48`, and every later commit runs only once the suite has passed.

**Documents.**
- `twizaallocation/docs/guide-allocation-ar.md` now covers the three screens,
  in the words they show:
  - factors: creating one, its values, the log, and the owner's lock;
  - policies: versions, the five kinds of step, criteria, quotas, the
    unknown value, the formula with an example, trying, scope and priority,
    and the owner's acts;
  - what a silently changed version does;
  - new questions and technical notes.
- `twizasolidarity/docs/RECAP-ADR-344.md`: the request, the owner's six
  answers, the seven steps with their commits, how it is used, what was
  checked, the files, and what remains the owner's.

**State of twiza.pro, checked:**
- 1 policy, 1 version, 1 activation, 1 scope;
- 0 factors and 0 decisions;
- operational OFF;
- all 8 suites pass (twizaallocation 5 219);
- axe-core found 0 violations on the criteria screen's three cases.

**What remains the owner's:**
- opening the operational allocator;
- composing, publishing and activating a first policy other than V1;
- the e4/e5 harnesses.
