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
