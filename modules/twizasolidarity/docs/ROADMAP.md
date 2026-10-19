# Roadmap

Each phase is a **stop gate**: work does not continue past it without explicit approval.
Phases are sized to be reviewable in one sitting and reversible on their own.

Legend for "Files/layers": paths are relative to `modules/twizasolidarity/`.

---

## P0 — Discovery and baseline ✅ *done*

- **Goal.** Understand the store, `quickorder` and the inventory model; fix vocabulary; produce
  documentation P1+ can be built from mechanically.
- **Scope.** Read-only audit; docs; non-executable module skeleton.
- **Not in scope.** Any table, hook, tab, install, or front-office behaviour.
- **Files.** `twizasolidarity.php` (install-locked), `composer.json`, `docs/*`, empty directories.
- **Acceptance.** PHP syntax clean; store loads unchanged; no store data modified; no existing
  module modified.
- **Risks.** None (read-only).
- **Gate.** Review of this document set and of `DECISIONS.md`.

---

## P1 — Module skeleton and installation ✅ *done — 2026-07-31*

> **Revised in P0.5.** The former criterion *"install → uninstall → reinstall leaves the database
> identical"* is **withdrawn**: it contradicts principle 19 and ADR-021, because making it true
> would require deleting business data on uninstall. Replaced by the ten criteria below.

- **Goal.** A module that installs, disables, re-enables and uninstalls safely, creating **nothing
  but its own technical infrastructure**.
- **Scope — infrastructure only.**
  - module lifecycle (`install` / `uninstall` / `enable` / `disable` / `reset`);
  - PSR-4 autoloading;
  - the **schema & version framework**: an explicit `ts_schema_version` record plus an idempotent
    migration runner;
  - one parent Admin Tab;
  - a configuration / health page;
  - permissions (profile access for the new tab);
  - FR + AR translations;
  - **installation diagnostics** — a self-check page reporting PHP version, PrestaShop version,
    detected retained schema, applied migrations, hook registration status, and whether any
    unexpected `ts_*` object exists.
- **Not in scope.** ⚠️ **No business entity tables.** No cooperative, no sales point, no batch, no
  ledger. No front-office output. No hook that changes behaviour. No change to `quickorder`
  (ADR-011). The **only** table P1 may create is a minimal technical migration registry
  (`ts_schema_version`) — and only if its necessity is justified and approved at the gate.
- **Files.** `twizasolidarity.php`, `config/autoload.php`, `src/Install/Installer.php`,
  `src/Install/SchemaVersion.php`, `src/Install/MigrationRunner.php`, `sql/install.sql`,
  `sql/uninstall.sql`, `controllers/admin/AdminTwizaSolidarityController.php`,
  `views/templates/admin/health.tpl`, `translations/{fr,ar}.php`, `upgrade/`.

### P1 acceptance criteria

| # | Criterion |
| --- | --- |
| 1 | The module installs **without modifying PrestaShop core or any other module**. Verified by `git status` showing changes confined to `modules/twizasolidarity/` |
| 2 | **Disable and re-enable are safe** — no data touched, no duplicate registration, store healthy throughout |
| 3 | **Standard uninstall does not delete business data.** Technical registrations (hooks, tabs, `TS_*` config) are removed; any business table and every row is retained (ADR-021 level 2) |
| 4 | **Reinstall recognises retained schema** — detects existing tables and `ts_schema_version`, adopts them, and creates nothing that already exists |
| 5 | **Hooks, tabs and configuration are never duplicated** — registration is idempotent across repeated install/uninstall cycles |
| 6 | **A failed install rolls back only what that install attempt created.** A pre-existing table from an earlier install is never dropped (see `ROLLBACK_PLAN.md` §4) |
| 7 | **Schema version is explicit** and readable from the health page |
| 8 | **Migrations are idempotent** — re-running any migration is a verified no-op; migrations are additive only (no `DROP`, no destructive `UPDATE`) |
| 9 | **The module remains locked until P1 implementation is explicitly authorised.** `P0_LOCK` is lifted only as the first act of an approved P1, never in advance |
| 10 | **The store remains healthy through the entire test cycle** — front office HTTP 200, back office reachable, data counters unchanged (orders 595 · customers 1071 · products 69 · stock_available 77), no new entries in the error log |

- **Risks.** A bad `install()` on a production store. Mitigations now in place: verified database
  backup (`ROLLBACK_PLAN.md` §2), git baseline `820ba63` for file rollback, and the journal-based
  partial-rollback design in `ROLLBACK_PLAN.md` §4. Take a fresh `backup-db.sh` dump immediately
  before the first real install.
- **Gate.** All ten criteria demonstrated, plus explicit approval of whether `ts_schema_version` is
  created in P1 or deferred to P2.

### P1 outcome

Delivered at module version **0.2.0**, schema version **1**. All ten criteria met and evidenced in
`P1_MODULE_LIFECYCLE.md` §7. `ts_schema_version` **was** created — justified in ADR-022 as the only
approach giving reliable migration ordering and retained-schema detection.

Built: lifecycle, PSR-4 autoload, schema/version framework, one top-level tab, a read-only health
page, FR/AR translations, installation diagnostics, a logger, and 13 tests / 131 assertions.
Registered **zero** hooks (ADR-023). Created **zero** business tables.

The live lifecycle test (install → disable → enable → uninstall → reinstall) left orders 595,
customers 1071, products 69 and stock_available 77 rows / 19 582 units **unchanged at every
snapshot**, and altered no pre-existing table.

Two defects were found by the live run and fixed (commit `9485cc33`): an orphan module row when
`parent::install()` throws, and a protected `ModuleCore::trans()` that would have fataled the health
page. Neither was visible to static tests.

---

## P2 — Cooperatives and geography ✅ *done — 2026-07-31*

- **Goal.** Manage cooperatives as commercial counterparties, with region/province/city.
- **Scope.** `TsCooperative` + geography reference tables (seeded with Morocco's 12 regions and
  their provinces); BO CRUD; optional link to the editorial `cooperativemaker` record; a
  consistency report listing unlinked records on both sides.
- **Not in scope.** Products, stock, settlements. No change to `cooperativemaker`.
- **Files.** `src/Entity/TsCooperative.php`, `src/Entity/TsGeoRegion|Province|City.php`,
  `controllers/admin/AdminTsCooperativesController.php`, `sql/`, `upgrade/upgrade-0.2.0.php`.
- **Acceptance.** Create/edit/archive a cooperative; geography is mandatory; a cooperative linked
  to an editorial record survives an (unrelated) `cooperativemaker` reinstall; archiving is blocked
  when stock exists (trivially true here, re-tested in P5).
- **Risks.** Duplicating the editorial cooperative confuses operators. Mitigation: the BO list shows
  the link status explicitly.
- **Gate.** The 9 existing editorial cooperatives are reviewed and either linked or deliberately
  left unlinked.

### P2 outcome

Delivered at module **0.3.0**, schema **2**. Eight business tables (region / province / city /
cooperative, each with a `_lang` table), the 12 Moroccan regions seeded with FR/AR/EN names, two
child admin tabs, full cooperative CRUD, geography administration and twelve read-only integrity
checks. Still **zero hooks** and **zero front-office output**.

The upgrade 0.2.0 → 0.3.0 ran on the live store, was proven idempotent by a second run, and survived
a standard uninstall → reinstall with **every business row retained and nothing duplicated**. Store
counters were unchanged at all five snapshots, and no pre-existing table was altered — including
`cooperativemaker`s.

Six ADRs recorded: geographic hierarchy with an optional province (024), no FK to the legacy module
(025), geography disabled never deleted (026), cooperatives archived never deleted (027), seed only
the 12 regions (028), and **no ownership mode on Cooperative** (029, which supersedes a field the
P0 domain model had sketched).

**Gate still open:** the 9 legacy cooperatives are surveyed in `P2_LEGACY_COOPERATIVE_REVIEW.md`
but **none has been linked** — that is a human review task, deliberately not automated.

---

## P2.5 — Baseline and test-data closure ✅ *done — 2026-07-31*

- **Trigger.** `P2 PARTIALLY ACCEPTED — TECHNICAL IMPLEMENTATION ACCEPTED, BASELINE CLOSURE REQUIRED`.
- **Goal.** A production baseline with no test artefacts, a complete human-review matrix, and the
  integrity strategy stated rather than assumed.
- **Delivered.** Guarded deletion for unused geography with seeded-region protection and a
  transactional usage re-check (ADR-030) · a CLI-only fixture cleaner that cannot touch a real
  cooperative (ADR-032) · six more read-only integrity checks (12 → 18) · external-link readiness on
  the cooperative form · the full nine-record decision matrix · the no-FK integrity ADR (031).
- **Result.** 0 `TEST-*` records · 12 seeded regions · 0 orphan translations · 0 integrity problems ·
  37 tests / 539 assertions · store counters and legacy tables unchanged.
- **Still open.** Repair tooling does not exist and is required before any bulk import (ADR-031 §7).
  The nine legacy decisions remain `pending`.

---

## P3 — Sales points and storage locations ✅ *done — 2026-07-31*

- **Goal.** Model the physical network.
- **Delivered.** Module 0.4.0, schema 3. Five new tables. `SalesPoint` with a
  descriptive type and **six explicit capabilities**; `StorageLocation` with seven
  types and **no quantity**; weekly opening hours, one interval per weekday; a
  five-valued status with the *only `active` may be active* invariant;
  archive-first lifecycle with **no delete path for a sales point**; the `MAIN`
  location created once per storage-capable point; the default fulfilment point
  in configuration. Back Office CRUD at `AdminTsSalesPoints`, FR/AR/EN labels,
  372 translation units per locale, **19 new read-only integrity checks (37
  total)**, and the CLI fixture cleaner extended to sales points and locations.
- **Not in scope, and absent.** Stock, quantity, products, cooperatives, kiosk,
  front-office output, hooks.
- **Files.** `src/Domain/SalesPoint/` (PointType, Capabilities, SalesPointStatus,
  LocationType, OpeningHours, SalesPointValidator) ·
  `src/Application/SalesPoint/DefaultFulfilmentService.php` ·
  `src/Infrastructure/Persistence/SalesPointRepository.php`,
  `SalesPointIntegrityRepository.php` ·
  `controllers/admin/AdminTsSalesPointsController.php` ·
  `views/templates/admin/salespoints.tpl` · `upgrade/upgrade-0.4.0.php`.
- **Decisions.** ADR-033 … ADR-039.
- **Verified.** Migration 2 → 3 applied and re-ran as a no-op; **71 tests / 899
  assertions**; 37 checks / 0 problems; every store counter unchanged.
- **Deviations from the P0 sketch.** `is_default_fulfilment` became a
  configuration key (ADR-039); `opening_hours` JSON became a validated table
  (ADR-037); `is_sellable` became a seven-value type (ADR-035); the type stopped
  granting permissions (ADR-034). Each is recorded in `DOMAIN_MODEL.md` §3–§4.
- **Gate.** The real sales points are entered and validated by operations.

---

## P3.5 — Sales point architecture conformance closure ✅ *done — 2026-07-31*

- **Trigger.** `P3 PARTIALLY ACCEPTED — ARCHITECTURE CONFORMANCE CLOSURE REQUIRED.`
  The review could not tell, from the documents, whether four operational
  concerns had one authoritative representation or two.
- **Finding.** The **database and the executable code were already correct on all
  four counts.** No contradictory column existed. The ambiguity came from
  `DOMAIN_MODEL.md`, which still listed the rejected P0 design —
  `opening_hours (JSON)`, `is_default_fulfilment (bool)`, `is_sellable (bool)` —
  under **Key fields** and **Invariants**, with corrections bolted on above
  rather than applied to the text.
- **Therefore no corrective migration was created.** The module stays at
  **0.4.0 / schema 3**. Inventing schema 4 to drop a column that does not exist
  would add a migration to be run, verified and carried forever, in exchange for
  nothing.
- **Two real code drifts were fixed.** A derived view variable literally named
  `is_sellable` (renamed `sellable_by_type`, joined by `sellable_eligible_now`);
  and `PointType::suggestedCapabilities()`, documented as pre-filling the create
  form but never called by production code — now genuinely wired as an explicit
  client-side preset the administrator confirms.
- **Delivered.** `SellableEligibility` (derived, never stored); 4 read-only
  schema-conformance diagnostics (**41** checks total); **25 new tests (96 /
  1370 assertions)**; 26 missing FR/AR translation units (**402** each);
  `docs/P3_5_AS_BUILT_AUDIT.md`; `docs/P3_5_TEST_BOUNDARY_AUDIT.md`; ADR-040.
- **Test-boundary audit.** Of the seven tests P3 rescoped, **one guarantee had
  genuinely been weakened** — the P2/P3 boundary, lost when test 20 dropped its
  "no `ts_sales_point` table is owned" clause. Restored by new tests 86 and 87,
  which pin the schema-1 and schema-2 slices, rather than by reverting the
  current-schema test.
- **Decisions.** ADR-040; ADR-034 amended.
- **Gate.** Architecture conformance is now asserted three ways: by the schema,
  by the suite, and by the health page.

---

## P4 — Cooperative product offers ✅ *done — 2026-07-31*

- **Goal.** "Which cooperative can supply which product, at what default acquisition price, under
  which ownership model."
- **Scope.** `TsCooperativeProduct`; BO screen both per-cooperative and per-product (via
  `displayAdminProductsExtra` — already used by `landingpagecod`, so co-existence must be verified);
  ownership model; lead time; product/combination picker.
- **Not in scope.** Stock, price changes to the catalogue. **The selling price is never touched.**
- **Files.** `src/Entity/TsCooperativeProduct.php`,
  `controllers/admin/AdminTsCooperativeProductsController.php`, `views/templates/admin/`.
- **Acceptance.** The same product can be offered by two cooperatives at two different prices; the
  uniqueness constraint holds; no product page or price changes in the front office.
- **Risks.** Hook collision on `displayAdminProductsExtra` with `landingpagecod`. Mitigation:
  verify rendering order on a product that has a landing page.
- **Gate.** A real product offered by two cooperatives is demonstrated.

### P4 outcome

Delivered at module **0.5.0**, schema **4**. Two tables:
`ts_cooperative_product_offer` and the append-only `ts_offer_price_history`.

**Deviations from the sketch above, each recorded as an ADR.** The entity is an
**offer**, not `TsCooperativeProduct` — a name containing "Product" invites a
later phase to give it a price, then a stock level, then a page
(ADR-042). `ownership_model` became `default_supply_mode`, explicitly a default
that P5 copies and freezes onto each batch (ADR-045). `lead_time_days` became a
two-ended preparation window that is **not** a delivery promise (ADR-048).
A product-level offer stores `0`, not NULL, because MariaDB treats NULLs as
distinct inside a UNIQUE index and NULL would have permitted unlimited
duplicates (ADR-043).

**The `displayAdminProductsExtra` hook was not used, and no hook was
registered.** The risk noted above — a collision with `landingpagecod` — was
avoided rather than mitigated: offers are administered from their own tab, so
there is nothing to collide with. The module still registers **zero** hooks and
produces **zero** front-office output.

Also delivered: `ProductCatalogue`, a strictly read-only window onto the
catalogue with a bounded selector (ADR-049); `CooperativeStateCascade`, which
deactivates a cooperative's offers transactionally when it stops being eligible;
the cooperative usage guard extended to count offers; **24 read-only integrity
checks (65 total)**; **123 tests / 1761 assertions**; 132 FR/AR translation
units per locale (534 each).

**Verified live:** migration 3 → 4 applied and re-ran as a no-op; a fixture
cooperative and two offers exercised uniqueness, combination validation, the
activation invariant, the price journal and the cascade; the usage guard
blocked fixture cleanup while offers existed; all fixtures were then removed in
dependency order. **No product was modified.**

**Two defects found and fixed**, both by the live run rather than by reading the
code: `ModuleCore::$_errors` is protected in PS8, so the `$module->_errors[]`
idiom used by every migration since P1 would have **fatalled on its own failure
path**; and PrestaShop's `Db::insert()` writes `''` rather than NULL unless
`$null_values = true`, which silently turned the opening price-history row into
a change "from 0.000000" and would have turned an absent maximum quantity into
`0`.

---

## P4.5 — Offer administration and migration safety closure ✅ *done — 2026-07-31*

- **Trigger.** `P4 PARTIALLY ACCEPTED — PRODUCT SELECTION AND FAILURE-PATH CLOSURE REQUIRED.`
- **The real defect.** P4 shipped an offer form whose product selector returned
  50 of 69 products, leaving **19 unselectable**. P4 called this a known
  limitation; it was a defect — the feature could not express a legitimate
  business fact for 27% of the catalogue. `searchProducts()` already existed
  and **nothing called it**, the same shape of gap as
  `suggestedCapabilities()` in P3.5.
- **Delivered.** A bounded, escaped, deterministically ordered product search on
  three Back Office actions (authenticated employee + admin token +
  `viewAccess()`, no front controller, no public API); a product-scoped
  combination lookup; a keyboard-accessible selector that submits a hidden id
  the server revalidates; a controlled failure harness proving all three
  migrations return `false` without fatalling; a full nullable-persistence
  audit; and price-history immutability evidence with its limitation stated.
- **No schema change.** Still **0.5.0 / schema 4** — P4.5 is a behaviour
  closure, and no persistence defect required one.
- **Verified.** All 69 products reachable (19/19 previously unreachable now
  found); pagination 18 collected / 18 unique / 0 duplicates; wildcards cannot
  widen a search; foreign combinations refused server-side; **no product
  modified** (MD5 fingerprint over `date_upd`, `active`, `price` identical).
- **Tests.** 123 → **138 tests / 1915 assertions**. Diagnostics 65 → **68**.
- **Decision.** ADR-052 — administration completeness is a correctness
  property, and a bound that excludes data is a defect rather than a limitation.
- **Gate.** Every record an administrative screen governs is reachable from it.

---

## P5 — Stock batches and the stock ledger ✅ *done — 2026-08-01*

- **Goal.** The core of the system: batch stock with frozen acquisition price, plus an append-only
  movement ledger.
- **Scope.** `TsStockBatch`, `TsStockMovement`; a `StockLedgerService` that is the **only** writer
  of batch quantities, transactional and lock-safe (ADR-006); BO batch list with filters
  (cooperative, sales point, product, status); manual adjustment with a mandatory reason.
- **Not in scope.** Reservation, availability publishing, `StockAvailable` sync, orders.
- **Files.** `src/Entity/TsStockBatch.php`, `src/Entity/TsStockMovement.php`,
  `src/Service/StockLedgerService.php`, `controllers/admin/AdminTsStockBatchesController.php`.
- **Acceptance.** Every quantity change produces exactly one movement; `SUM(movements)` reconciles
  with batch balances; a concurrency test (two parallel decrements of the last unit) never drives a
  balance negative; acquisition price is immutable after `pending_inspection`.
- **Risks.** ⚠️ **Highest-risk phase.** Ledger bugs are silent and compound. Mitigation: this is the
  first phase that gets automated tests (see P1 gate on tooling); reconciliation report from day one.
- **Gate.** Concurrency and reconciliation evidence reviewed before proceeding.

### P5 outcome

Delivered at module **0.6.0**, schema **5**. `ts_stock_batch` and the
append-only `ts_stock_movement`.

**The constitutional rule holds:** there is no "set the quantity" operation and
no mutable quantity or balance column anywhere. Every balance is a `SUM` over
the ledger (ADR-053).

**Deviations from the sketch above, each recorded as an ADR.** The batch does
**not** carry `qty_received` / `qty_on_hand` / `qty_reserved` / `qty_sold` /
`qty_returned` / `qty_written_off` — every one of those is a query, not a
column. Ownership is a frozen `supply_mode_snapshot` copied from the offer
(ADR-054). Internal transfers are restricted to storage locations of the **same
sales point**, because a ledger entry must not imply instantaneous logistics
between cities (ADR-060).

Also delivered: idempotency enforced by a **UNIQUE index**, so a retried request
cannot post twice (ADR-057); negative-stock prevention inside the transaction
under `SELECT … FOR UPDATE` with deterministic lock ordering (ADR-058,
ADR-059); atomic transfers and compensating corrections (ADR-062); usage guards
extended so an offer with a batch, a cooperative with a batch and a location
with ledger history all become undeletable; **37 read-only checks (105 total)**;
**161 tests / 2331 assertions**; 147 FR/AR translation units per locale (681
each).

**Nothing is written to `stock_available`** (ADR-061) — the ledger records
physical quantity, and what may be *sold* needs quality acceptance (P6) and a
sellability decision (P7).

**Verified live:** opening 10 → adjust −3 → refuse −8 → transfer 2 → correct
the −3 → refuse a second correction, with balances 10 / 7 / 7 / (5+2) / 10 / 10
at each step; the pair summing to zero; a failed transfer leaving no partial
write; and the batch snapshots unchanged after the offer was edited to
`99.990000` purchased. `stock_available` and every product fingerprint were
identical before and after.

**A rollback defect was found before the live run**, by the mandatory isolated
proof: `SchemaInstaller::install()` journalled created tables only on success,
so a mid-file failure would have left them stranded. Fixed and re-proven.

---

## P5.5 — Ledger correction and opening-balance closure ✅ *done — 2026-08-01*

- **Why.** P5 review returned `PARTIALLY ACCEPTED`. Two invariants were claimed
  but not delivered, and both were reproduced before anything was written: a
  transfer could be corrected **one side at a time**, and a batch could be given
  a **second opening balance** (10 → 15) or an `opening_in` posted straight
  through the generic path.
- **Scope.** Exactly four things: atomic correction of internal transfers; an
  explicit lifecycle for opening movements; diagnostics and tests for both; and
  documentation alignment. No schema change — nothing here needed one.
- **Delivered.** `correct()` refuses a transfer side (`transfer_pair_required`);
  `correctTransfer()` resolves the pair from **either** original movement,
  validates it completely, and writes an atomic compensating pair under a
  derived identity `transfer-correction:<original-correlation-key>` with
  `:source` / `:destination` keys — so the operation is idempotent whichever
  side is used. A malformed transfer is refused whole, never half-corrected.
  `post()` refuses `opening_in`; a batch has one opening, enforced under the
  batch lock; only `draft` and `open` may receive one; the opening movement and
  the `draft → open` transition are one transaction; the Back Office labels it
  **Administrative opening balance**, demands an explicit confirmation, and
  offers no second one.
- **Evidence.** 15 new read-only checks (**52** in the stock section), each
  proven to fire on injected data and go quiet again; **180 tests / 2534
  assertions**; 30 new FR/AR translation units per locale (711 each); an 18-step
  live verification on TEST- fixtures, 64/64, with `stock_available`, products,
  orders, customers and `qo_notifications` fingerprint-identical before and
  after.
- **ADRs.** 064 (a transfer is one operation), 065 (its correction is one atomic
  compensating pair), 066 (one opening per batch), 067 (an opening is
  administrative, not receiving).

---

## P5.75 — Module version and upgrade-state reconciliation ✅ *done — 2026-08-01*

- **Why.** The P5.5 report noted in passing that `PREFIX_module`.`version` read
  `0.4.0` while the code declared `0.6.0`. Governance made it a phase of its own
  before P6.
- **Root cause, demonstrated from code and database state.** P2→P3 was applied
  through PrestaShop's own lifecycle, which writes the module row. P4 and P5
  were applied by calling `upgrade_module_0_5_0()` and `upgrade_module_0_6_0()`
  **directly**. Those functions do the module's own bookkeeping — so the schema
  history, `TS_SCHEMA_VERSION` and `TS_MODULE_VERSION` were all correct — but
  `PREFIX_module`.`version` is written only by
  `Module::upgradeModuleVersion()`, inside `Module::runUpgradeModule()`, which
  nothing called. Exactly one value was wrong; `TS_MODULE_VERSION` was never
  stale.
- **What it risked.** PrestaShop offered an upgrade that had already happened.
  Not corruption — the scripts are idempotent — but `runUpgradeModule()`
  **disables the module** on a script that returns `false`, so a live store
  could have been left silently disabled.
- **Corrective path.** Strategy A: complete the supported lifecycle, through a
  CLI entry point the module now ships (`cli/upgrade.php`), gated by a
  reconciler that proves the schema is complete before any metadata is written
  and refuses otherwise.
- **Evidence.** All four upgrade scripts re-run against the schema they had
  already been applied to: `true`, no error, and nothing duplicated — 18 tables,
  6 tabs with identical ids, 4 configuration keys, 12 regions, 5 history rows,
  byte-identical. Then the lifecycle ran for real: the row went `0.4.0` →
  `0.6.0`, the schema history was **not touched**, and the reconciler reported
  `already_coherent` — it gated, it did not act. A second run is a clean no-op.
  Ten new read-only checks (**130** total); **191 tests / 2686 assertions**;
  disable/enable preserves coherence; `Module::needUpgrade()` now returns null.
- **ADRs.** 068 (metadata must match the code), 069 (schema and module versions
  are separate but coherent), 070 (a CLI harness must complete the lifecycle),
  071 (reconciliation requires schema proof and writes no history), 072 (version
  diagnostics report, never repair).

---

## P6 — Receiving, quality inspection and receipt posting ✅ *done — 2026-08-01*

- **Goal.** Turn a physical arrival into inspected, dispositioned stock.
- **Delivered.** Six tables at schema 6 (module 0.7.0), applied through
  `cli/upgrade.php`. A shipment and its expected items; a receiving session with
  one active per shipment and a derived, unique idempotency key; receiving lines
  holding `accepted + quarantined + rejected = received` with shortage and
  excess **derived, never submitted**; one quality inspection per line whose
  decision must describe its quantities; ten closed finding codes and four
  severities; and `ReceivingCommitService`, the only place receiving creates
  stock.
- **The three rules the phase turns on.** A shipment is not stock. A count is
  not stock. Only a committed session posts `receipt_in`, and only for accepted
  and quarantined quantities — a rejected unit creates nothing. Verified live:
  receiving 10 as 7 / 2 / 1 raised the ledger by **9**.
- **Atomicity.** One transaction; session, shipment, items ascending, lines
  ascending; the whole plan validated before the first write. Proven with a `Db`
  that fails the second movement insert: zero movements, zero batches, session
  still `ready_to_commit`, and the retry then succeeded.
- **Batches.** Accepted → `open`; quarantined → `blocked`; never merged, never
  shared. Codes derived from shipment, session, item and disposition, so a
  replayed commit finds its own earlier work.
- **Partial receipts.** 5 then 7 against an expected 12 gave
  `partially_received` then `completed`, separate batches, and a third session
  refused.
- **Evidence.** 49 read-only checks (**179** total), 16 proven to fire on
  injected defects; **208 tests / 3195 assertions**; +162 FR/AR units per locale
  (873 each); an isolated created/adopted rollback proof (44/44); live
  verification 60/60 and 40/40 across two runs; `stock_available`, products,
  orders, customers and `qo_notifications` fingerprint-identical throughout.
- **ADRs.** 073 (a shipment is not stock), 074 (a count is not the ledger),
  075 (separate batches per disposition), 076 (rejected creates no stock),
  077 (the commit is atomic and owns its transaction), 078 (`receipt_in`, never
  `opening_in`), 079 (accepted locations), 080 (decisions must match
  quantities), 081 (critical findings), 082 (derived receipt identity),
  083 (one active session, several committed), 084 (committed records are
  immutable), 085 (no automatic batch merge).
- **Explicitly not built.** Replenishment, availability, `StockAvailable`
  synchronisation, reservations, allocation, fulfilment, kiosk, settlements,
  returns, transfers in transit, carriers, supplier portal, mobile scanning,
  image recognition, certification validation, file uploads, front-office
  output, hooks, quick-order integration.
## P7A — Explainable availability service ✅ *done — 2026-08-01*

- **Goal.** One service that answers "what can be sold, and why not the rest",
  derived from the ledger and explaining itself.
- **Delivered at module 0.7.1, schema unchanged at 6.** No table, no migration,
  no cache — availability is a read model computed on every call (ADR-086). The
  version bump went through `cli/upgrade.php`, which found nothing pending and
  let the reconciler write the metadata after proving the schema complete.
- **Twelve named quantities, and no word called "available".** Physical,
  accepted, quarantined, display, damaged, returns, general, sellable
  candidate, blocked, expired, and two supply flags. Seventeen on hand can be
  seven sellable, and both numbers are always reported (ADR-087).
- **Policy V1 is versioned.** Only a `sellable`, active location at an active
  storage-capable point, holding an `open`, unexpired batch whose product and
  combination still resolve. `general` and `display` are excluded on purpose
  (ADR-088), and changing any rule means minting V2.
- **Every unit leaves with a reason**, from a closed list of eighteen, and the
  breakdown reconciles back to the physical total — the result says whether it
  does (ADR-089).
- **Two geographies, never one field.** Origin is about the cooperative;
  availability is about the storage location (ADR-093).
- **Future supply is not availability.** A made-to-order offer reads as
  `made_to_order`, never as stock, and a production capacity of 200/month is
  never counted as a single unit (ADR-091). A preparation estimate always says
  "delivery time not included" (ADR-092b).
- **Read-only, and held by four independent guards.** The payload says
  `usable_by_checkout: false`; the Back Office preview is labelled *Preview
  only*; test 217 fails on any `stock_available` write, hook, front controller,
  reservation, `sale_out` or cart interception appearing in any P7A file; and
  four runtime diagnostics repeat the scan (ADR-094, ADR-097).
- **Evidence.** 28 read-only checks (**207** total); **218 tests / 3776
  assertions**; a controlled verification of 60/60 building the brief's exact
  example — sellable 7, quarantine 2, display 3, damaged 1, general 4, physical
  17 — with two fixed clocks disagreeing about the same batch; measured cost of
  three queries for five batches, one query for a two-product summary;
  `stock_available` and product fingerprints identical throughout.
- **ADRs.** 086 … 097.
- **Explicitly not built.** `StockAvailable` synchronisation, reservations,
  allocation, fulfilment, `sale_out`, cart or order interception, stock hooks,
  a synchronisation cron, quick-order integration, and any front-office output.

---

## P7A.5 — Canonical availability policy and summary parity ✅ *done — 2026-08-01*

- **Goal.** Exactly one implementation of the availability rules, and a parity
  contract between the detailed answer and the summary that can be checked
  rather than asserted.
- **Why it was needed.** P7A shipped three implementations, and two were proven
  to disagree on the live ledger before a line was changed. The summary counted
  **7 sellable** for a product whose snapshot no longer resolved where the
  detail counted **0**; with the clock frozen at 2026-07-01 the detail counted
  **13** and the SQL summary counted **0**; and the summary returned two bare
  integers with no reasons at all.
- **The interesting cause.** Nobody deleted a rule. The summary's query simply
  selected fewer columns, and a rule cannot be applied to a column that was
  never fetched. The rules did not rot — the data narrowed and the rules went
  quiet. Hence the fix is a shared **row shape**, not merely a shared function.
- **Delivered at module 0.7.1, schema unchanged at 6.** No table, no column, no
  migration. Nothing about the module needs deploying differently, so no
  version was manufactured.
- **One decider.** `AvailabilityEligibilityPolicy::classify()` — no query, no
  state, no mutation, no clock. `judge()` and `judgeSummaryRow()` are gone, and
  the SQL `CASE WHEN` with them (ADR-098).
- **One instant per request**, read once at the top of `answer()` and passed
  down. SQL returns facts; PHP decides (ADR-100).
- **A summary is a compact view, never a second policy.** It may report less; it
  never reports differently. It now carries the excluded total, the reason map,
  the bucket map, the per-combination split and the policy version (ADR-099).
- **A product-level offer is not a guaranteed combination offer.** Present stock
  is always matched on the exact snapshot; a product-level offer answering a
  combination question is marked `product_level_fallback` and reported as not
  guaranteed, with a warning badge in the admin (ADR-101).
- **Evidence.** 17 new read-only checks (**224** total, all zero); **254 tests /
  4374 assertions**, up 520, including the three original defects as regression
  tests 237–239; two mutation tests confirming the coverage bites; a 16-step
  controlled verification with all three paths agreeing at two frozen clocks;
  measured cost still 3 queries against a budget of 6; `stock_available`
  (77 rows / 19 581 units, md5 `628dec40…`), orders 596, customers 1071 and
  products 69 identical before and after.
- **ADRs.** 098 … 101.
- **Explicitly not built.** Reservation, allocation, `sale_out`, cart or order
  interception, stock hooks, a synchronisation cron, `StockAvailable`
  synchronisation, quick-order changes, and any front-office output. P8 not
  started.

---
## P8 — Cart context and quick-order integration contract ✅ *done — 2026-08-01*

- **Goal.** A safe, explicit contract binding product selection → availability
  quote → cart plan → quick-order submission → PrestaShop order → TWIZA order
  context. **It reserves no stock and allocates no batch.**
- **Delivered at module 0.8.0, schema 7.** Four tables, additive and idempotent,
  through `cli/upgrade.php`. No back-fill: every existing order was placed
  before this contract existed.
- **A quote is not a reservation** (ADR-102). No `quantity_reserved` column, no
  batch id, no allocation — and five source-scanning diagnostics keep it that
  way. Two customers may quote the last jar and both quotes are honest.
- **The plan is immutable and hash-verified** (ADR-103). Twenty-two canonical
  fields, fixed order, no floats, NULL distinct from empty string. The server
  rebuilds and verifies; a client hash is never trusted.
- **The token is stored hashed** (ADR-104). 256 bits, plaintext returned once
  and stored nowhere, twelve-character fingerprints where a human must see one.
- **quickorder was not modified.** The brief's hidden-field design cannot work
  against 1.4.1 — its form has no `<form>` element and builds its `FormData`
  field by field, so an injected input would render and never be sent. The
  token travels in the PrestaShop cookie instead, read inside the core
  `actionValidateOrder` hook (ADR-107).
- **A context is consumed at most once**, enforced by two unique keys and a
  `FOR UPDATE` lock, not by a PHP check that could race (ADR-105).
- **The order survives every TWIZA failure** (ADR-106). Twenty named failure
  codes; the hook body is wrapped whole, and even its error logging may fail.
- **The double-submission limitation is documented, not hidden** (ADR-111).
  quickorder can still create two orders; P8 guarantees only that one gets the
  context.
- **Reconciliation reports and refuses to guess** (ADR-110). Read-only,
  `auto_repair_available: false` even when the answer is unambiguous.
- **Evidence.** 45 new read-only checks (**269** total); **304 tests / 5237
  assertions**, up 863; three mutation tests confirming the coverage bites; a
  23-case controlled verification against an isolated order harness — attach,
  idempotent replay, token reuse refused, product/combination/quantity mismatch
  refused, expiry refused, edited payload refused, duplicate submission
  consuming the context exactly once. Orders 596, customers 1071, products 69,
  carts 667 and the `stock_available` fingerprint
  (`628dec40e47a9d0e4229cf3fa32ee90c`) identical before and after.
- **ADRs.** 102 … 111.
- **Explicitly not built.** Reservation, allocation, batch selection,
  `StockAvailable` synchronisation, `sale_out`, fulfilment, replenishment,
  shipment-from-order, customer-facing availability, kiosk UI, front-office
  badge, payment or carrier changes. P9 not started.

---
## P8.5 — Explicit quick-order submission contract ✅ *done — 2026-08-01*

- **Governance.** `P8 PARTIALLY ACCEPTED — PER-SUBMISSION PLAN BINDING REQUIRED.`
- **The defect, reproduced before anything was changed.** Tab A quotes 2, tab B
  quotes 5; the cookie holds one token per browser, so tab A's honest
  submission was handed tab B's token and refused as `quantity_mismatch`.
- **Delivered at module 0.8.1, schema 8**, and `quickorder` 1.4.1 → 1.4.2.
- **Two generic extension points in quickorder**, neither naming TWIZA: a
  `quickorder:beforeSubmit` DOM event for extra POST fields, and
  `actionQuickOrderBeforeValidateOrder` for a veto before the order exists
  (ADR-115). Verified by *executing* the shipped JavaScript in Node.
- **POST is authoritative** (ADR-112). The cookie survives as a counted,
  deprecated fallback (ADR-113), with a typed `token_transport` column so the
  retirement is a query rather than a hope — back-filled to `legacy_cookie`
  rather than letting the default misreport history.
- **Opt-in, in two stages** (ADR-114). One switch renders the contract block,
  a second enforces it; both default off, so the live storefront is unchanged
  until somebody deliberately turns them on. The block publishes no
  availability figure at all.
- **The double-submission gap is partly closed.** A spent token is refused
  before `validateOrder()` on a contract entry point — what P8 could only
  document (ADR-111 → ADR-115).
- **A harness that cannot orphan what it makes** (ADR-116), after P8's
  `head`-pipe SIGPIPE left nine orders behind. Identity written before
  creation, `try/finally`, and a standalone `--cleanup-run` that needs nothing
  from the original process. Proven by interrupting a run on purpose.
- **Evidence.** 18 new checks (**287** total); **320 tests / 5481 assertions**,
  up 244; two mutation tests; a 23-case controlled verification. Orders 596,
  carts 667, order_detail 595, customers 1071, products 69 and the
  `stock_available` fingerprint identical before and after.
- **ADRs.** 112 … 117.
- **Explicitly not built.** Reservation, allocation, stock movement,
  `StockAvailable` synchronisation, `sale_out`, and any general order
  idempotency in quickorder. P9 not started.

---
## P9 — Stock reservations and deterministic batch allocation ✅ *done — 2026-08-01*

- **Goal.** Hold stock temporarily and explainably between quote and order,
  without moving any.
- **Delivered at module 0.9.0, schema 9.** Three tables, additive and
  idempotent, through `cli/upgrade.php`. `quickorder` unchanged at 1.4.2, and
  **no new hook** — the two P8.5 extension points were sufficient.
- **A reservation is not a movement** (ADR-118). The ledger balance, the
  physical count and `stock_available` are all untouched, and there is no
  `quantity_delta` column anywhere. `consumed` is declared and never written:
  it means stock has LEFT the ledger, which is P10.
- **free_to_reserve = ledger − live allocations**, with expiry evaluated in the
  QUERY (ADR-119). A past-due reservation holds nothing whatever its status
  column says, so an abandoned basket cannot sterilise stock until a cron runs.
- **Deterministic allocation** (ADR-122): expiry ascending with no expiry last,
  then batch age, then batch id, then location id — a TOTAL comparator, because
  `usort` is not stable. Expiry-first, deliberately **not** called FEFO, and no
  fairness scoring (that is P17).
- **Over-reservation prevented under lock** (ADR-120): batches then locations
  ascending, plus every reservation already holding them; the read that decides
  happens after the locks.
- **Reservation precedes the order; confirmation follows it** (ADR-121). A
  known failure releases immediately rather than waiting for the TTL. A
  confirmed reservation cannot be casually released (ADR-124).
- **The quote is revalidated, never trusted** (ADR-127), and a shortfall under
  `immediate_only` refuses the whole reservation.
- **Evidence.** 50 new read-only checks (**337** total, zero problems);
  **340 tests / 5877 assertions**, up 396; two mutation tests; core and
  lifecycle verification against the live ledger with **zero movements** and the
  `stock_available` fingerprint unchanged.
- **ADRs.** 118 … 127.
- **Explicitly not built.** `sale_out`, fulfilment, shipment, StockAvailable
  synchronisation, returns, replenishment, settlement, commission, kiosk UI,
  transfers, fairness scoring, and any redesign of quickorder order
  idempotency. P10 not started.

---
## P10 — Order fulfillment and allocated stock consumption ✅ *done — 2026-08-01*

Schema 10, module 1.0.0. Three tables: `ts_order_fulfillment`,
`ts_fulfillment_item`, `ts_fulfillment_allocation`.

A fulfillment explains how an order is served; a `sale_out` movement proves
stock physically left. Planning copies the confirmed reservation's frozen
allocations and moves nothing. Marking an order ready moves nothing. Stock
leaves on handover, pickup or dispatch — a person asserting a physical fact.

Consumption is all-or-nothing across every allocation, in one transaction,
with the reservation transitioning `confirmed → consumed` alongside the last
movement. No reallocation, no silent partial, no `stock_available` write, no
product change, no new hook, legacy orders untouched.

362 topics / 6393 assertions. Diagnostics 387 / 0.

See `P10_FULFILLMENT_MODEL.md` and the nine other P10 documents.

## P11 — Replenishment requests and stock supply planning ✅ *done — 2026-08-01*

Schema 11, module 1.1.0. Six tables: policy, need, request, request item,
shipment link, and an append-only shipment remainder closure.

A policy is a threshold keyed on product + combination + sales point, naming
no cooperative — who supplies it is decided later, by a person. A need asks
P7A, P9 and P6 for their numbers and does arithmetic on them, storing every
input beside the answer. Stale inbound is reported separately and excluded
from supply. Approval is human, recomputes the need, and freezes the
commercial terms. Conversion creates an expected shipment and never stock.

380 topics / 6800 assertions. Diagnostics 437 / 0.

See `P11_REPLENISHMENT_POLICY.md` and the nine other P11 documents.

## P11.5 — Expected inbound age and replenishment-state closure ✅ *done — 2026-08-01*

No schema change; module stays 1.1.0.

P11 measured expected-inbound staleness by `updated_at`, so editing a note
refreshed a stale promise. Reproduced on the live store, then closed with a
canonical `ExpectedInboundAgePolicy` — pure, injected date, one deterministic
result — read by the service, the Back Office and the diagnostics alike.

Age comes from operational dates by a status-dependent precedence. A future
date is fresh and reports days-until-due. The threshold is inclusive. A
closure wins over every date. The `created_at` fallback is labelled.

392 topics / 7051 assertions. Diagnostics 457 / 0.

See `P11_5_EXPECTED_INBOUND_AGE.md` and `P11_5_STALENESS_POLICY.md`.

## P7B — StockAvailable derived synchronisation *(not started)*

> **Cross-reference, added later.** The capability this section describes —
> publishing what P7A computes — was built in the execution phase P15 under a
> stricter contract than P7B imagined: `advisory` mode only, through a plan a
> named employee approved, reversible per line (ADR-190 … ADR-194). The blocker
> named below, reservation and allocation, was cleared by P9.
>
> The status label is left as written. **Formally closing P7B is a roadmap
> decision, not a technical one**, and it is not taken here.

- **Goal.** Publish what P7A computes, once there is something that makes it a
  promise.
- **Blocked on, by design.** Reservation and allocation. Availability without
  reservation is not a promise, and `stock_available` is read as one (ADR-097).
## P8 — Cart context and the quick-order integration contract *(superseded — see the delivered entry above)*

The plan above the fold is what was built. Three things changed on contact with
the code, and they are worth keeping:

- **No front AJAX controller.** The plan proposed `controllers/front/plan.php`.
  P8 ships no front controller at all: quoting is a service, and adding a public
  endpoint would have been front-office surface this phase forbids.
- **No hidden field.** `displayProductAdditionalInfo` cannot deliver one —
  quickorder's form has no `<form>` element and builds its `FormData` field by
  field, so an injected input renders and is never sent. The token travels in
  the PrestaShop cookie instead (ADR-107).
- **No `actionQuickOrderPlaced` proposal was needed.** The core
  `actionValidateOrder` hook was sufficient, so `quickorder` was not modified
  and no new hook was asked of it.

The record-only gate was met: the binding is recorded, and no stock effect of
any kind is written.

---
## P9 — Reservations and order allocation *(superseded — see the delivered entry above)*

- **Goal.** Reserve stock before the order and convert it to an allocation at order time.
- **Scope.** `TsStockReservation`; `ReservationService` (transactional, `FOR UPDATE`, deterministic
  lock order); single-use token consumption by conditional `UPDATE`; expiry GC; a first, simple,
  explicit allocation policy (FEFO within a sales point, then oldest batch) — **not** the fairness
  algorithm; the `committed_unallocated` fallback queue in the BO.
- **Not in scope.** Fair allocation (P17), replenishment (P11), multi-line carts.
- **Files.** `src/Entity/TsStockReservation.php`, `src/Service/ReservationService.php`,
  `src/Service/AllocationService.php`, `src/Cron/ReleaseExpiredReservationsCommand.php`.
- **Acceptance.** Two concurrent last-unit reservations: exactly one succeeds; a duplicate submit
  consumes the token exactly once; an abandoned reservation is released within its TTL; a
  deliberately-thrown error inside the hook leaves the PrestaShop order intact and queued for
  manual allocation.
- **Risks.** ⚠️ The reservation GC failing sterilises stock invisibly. Mitigation: an alert when
  `held` reservations older than 2× TTL exist.
- **Gate.** Fault-injection evidence reviewed. Roll out behind a per-product allowlist first.

---

## P10 — Fulfillment *(superseded — see the delivered entry above)*

- **Goal.** Record and operate what actually gets handed over or shipped.
- **Scope.** `TsOrderFulfillment`, `TsFulfillmentItem`; creation from the allocation at commit; a
  BO panel on the order page (`displayAdminOrderTabContent`) showing the split; handover / ship /
  cancel actions; reaction to cancellation and return through `actionOrderStatusPostUpdate` with
  compensating movements.
- **Not in scope.** Deferred lines needing supply (P11), settlements (P12).
- **Files.** `src/Entity/TsOrderFulfillment.php`, `src/Entity/TsFulfillmentItem.php`,
  `src/Service/FulfillmentService.php`, `views/templates/admin/order_panel.tpl`.
- **Acceptance.** Sum of fulfilment item quantities equals the order detail quantity; cancelling an
  order restores batch quantities exactly once (idempotent under repeated status changes); the BO
  panel renders correctly in Arabic RTL alongside `orderworkflowphases`' own panels.
- **Risks.** Status-hook double-firing causes double restoration. Mitigation: guard on the
  fulfilment item's own state, not on the order status transition.
- **Gate.** A full cancel and a full return demonstrated with a clean ledger.

---

## P11 — Replenishment *(superseded — see the delivered entry above)*

- **Goal.** Turn deferred demand into a supply request.
- **Scope.** `TsReplenishmentRequest`; auto-creation from deferred fulfilment items; manual
  creation; assignment to a cooperative; transfer-type `TsStockShipment` between sales points;
  receiving a replenishment closes the loop back to the waiting fulfilment.
- **Not in scope.** Automatic routing or optimisation, automatic supplier choice.
- **Files.** `src/Entity/TsReplenishmentRequest.php`, `src/Service/ReplenishmentService.php`,
  `controllers/admin/AdminTsReplenishmentController.php`.
- **Acceptance.** A deferred line creates exactly one open request; fulfilling it allocates a batch
  to the waiting fulfilment item and moves it to `ready`; transfers net to zero across movements.
- **Risks.** Requests orphaned when their order is cancelled. Mitigation: cascade on cancellation,
  covered by a test.
- **Gate.** One deferred order carried end-to-end from promise to handover.

---

## P12 — Cooperative settlements

- **Goal.** Compute and issue what TWIZA owes each cooperative.
- **Scope.** `TsCooperativeSettlement`, `TsSettlementItem`; period generation from `delivered`
  consignment fulfilment items; commission; PDF/CSV export; `issued` immutability; negative lines
  for post-settlement returns.
- **Not in scope.** Payment execution, general accounting, `purchased`-model invoicing.
- **Files.** `src/Entity/TsCooperativeSettlement.php`, `src/Entity/TsSettlementItem.php`,
  `src/Service/SettlementService.php`, `controllers/admin/AdminTsSettlementsController.php`.
- **Acceptance.** A fulfilment item appears in at most one settlement (DB-enforced); periods do not
  overlap; an issued settlement cannot be edited; totals reconcile against the ledger.
- **Risks.** ⚠️ **Blocked by ADR-017**: 65 products currently sit on a US demo tax group, so any
  HT/TTC-based margin is wrong today. Mitigation: **taxes must be corrected before this phase is
  accepted.**
- **Gate.** Tax configuration corrected **and** one settlement reconciled by hand against the ledger.

---

## P13 — Kiosk foundation

- **Goal.** Register and authenticate ordering terminals.
- **Scope.** `TsKioskDevice`, `TsKioskSession`; per-device hashed secret; pairing flow from the BO;
  server-side sales-point binding; idle timeout; session reset; `display_wall` vs `order_entry`
  roles (ADR-013).
- **Not in scope.** The kiosk catalogue UI, order creation from the kiosk.
- **Files.** `src/Entity/TsKioskDevice.php`, `src/Entity/TsKioskSession.php`,
  `controllers/front/kiosk.php`, `controllers/admin/AdminTsKiosksController.php`.
- **Acceptance.** A device cannot name its own sales point; a revoked device is refused
  immediately; secrets are never stored or logged in clear; one active session per device.
- **Risks.** An ordering terminal is a privileged endpoint in a public place. Mitigation: role
  separation, optional IP allowlist, short session TTL, rate limiting.
- **Gate.** Security review of the kiosk endpoint before any ordering capability is added.

---

## P14 — Kiosk catalogue and mixed-availability cart

- **Goal.** Let a customer build an order at a kiosk, seeing local availability honestly.
- **Scope.** RTL/Arabic kiosk UI; catalogue filtered and annotated by the device's sales point;
  immediate vs deferred badges per product; multi-line cart; explicit acceptance of the split
  delivery promise; handoff to `quickorder` with the plan token.
- **Not in scope.** Offline mode, payment capture at the kiosk, customer accounts.
- **Files.** `controllers/front/kioskcatalog.php`, `views/templates/front/kiosk/*`,
  `views/js/kiosk.js`, `views/css/kiosk-rtl.css`.
- **Acceptance.** A mixed cart produces **one** PrestaShop order with correct immediate/deferred
  fulfilments; the promise acceptance is persisted (ADR-014); idle timeout clears everything and
  releases reservations; the UI is correct in Arabic RTL on the actual target hardware.
- **Risks.** ⚠️ **`quickorder` accepts only one product line per order.** A multi-line kiosk cart
  therefore cannot be submitted through the current submit controller. This is the phase where a
  real change to `quickorder` becomes unavoidable — it must be **scoped, approved and specified
  separately** before P14 starts.
- **Gate.** ⚠️ Explicit decision on multi-line support in `quickorder`. **P14 cannot start without
  it.**

---

## P15 — In-store workflow

- **Goal.** The clerk's side: pick, hand over, collect.
- **Scope.** A sales-point operations screen: today's handovers, pending pickups, awaiting supply;
  handover confirmation; COD collection marking; a printable handover slip.
- **Not in scope.** A cash register, a till, receipts with fiscal value.
- **Files.** `controllers/admin/AdminTsSalesPointOpsController.php`, `views/templates/admin/ops/*`.
- **Acceptance.** A walk-in purchase produces a real PrestaShop order and an immediate handover;
  the clerk sees only their own sales point; order status transitions respect
  `orderworkflowphases`' rules rather than fighting them.
- **Risks.** Conflict with the existing 31-state order workflow. Mitigation: map TWIZA fulfilment
  states to existing phases explicitly; do not create new order states in V1.
- **Gate.** One full day of shadow operation at one sales point.

---

## P16 — Badges and certification evidence

- **Goal.** Show trustworthy, evidence-backed distinctions.
- **Scope.** `TsBadge`, `TsBadgeEvidence`; document upload; expiry; verification workflow; badge
  display on product and cooperative pages.
- **Not in scope.** Automatic verification against external registries.
- **Files.** `src/Entity/TsBadge.php`, `src/Entity/TsBadgeEvidence.php`,
  `controllers/admin/AdminTsBadgesController.php`.
- **Acceptance.** A badge with expired evidence stops displaying without any cron run; documents
  are not publicly reachable by URL guessing.
- **Risks.** Displaying an unsubstantiated certification claim is a legal and reputational risk.
  Mitigation: `requires_evidence` enforced at read time.
- **Gate.** Legal review of the claims being displayed.

---

## P17 — Fair allocation

- **Goal.** Distribute sales fairly across cooperatives holding equivalent stock.
- **Scope.** A pluggable allocation policy replacing P9's simple rule; candidate criteria — rotation,
  stock age (FEFO), sales balance over the period, cooperative capacity, distance to the customer;
  a simulation mode that scores policies against **real historical data**; BO configuration.
- **Not in scope.** A final, permanent algorithm. **The policy stays configurable.**
- **Files.** `src/Allocation/AllocationPolicyInterface.php`,
  `src/Allocation/{Fefo,RoundRobin,BalancedShare}Policy.php`, `src/Service/AllocationSimulator.php`.
- **Acceptance.** Policies are swappable without touching the ledger; the simulator reproduces past
  allocations; fairness is measured against a metric agreed **with the cooperatives**, not invented.
- **Risks.** ⚠️ Defining "fair" prematurely, against no data, embeds a wrong incentive that is hard
  to undo politically. Mitigation: this phase deliberately comes last, after real sales data exists.
- **Gate.** Fairness criteria agreed with cooperative representatives before implementation.

---

## P18 — Reporting, hardening and release preparation

- **Goal.** Make it operable and safe to run.
- **Scope.** Reconciliation reports (ledger vs `StockAvailable`, ledger vs settlements); the
  duplicate-order suspects list; unallocated-order queue; performance indexes and query review;
  a security pass on all endpoints; FR/AR translation completeness; an operations runbook;
  an upgrade and rollback procedure.
- **Not in scope.** New features.
- **Files.** `controllers/admin/AdminTsReportsController.php`, `docs/RUNBOOK.md`,
  `docs/UPGRADE.md`, `tests/`.
- **Acceptance.** All reconciliation reports are empty on production data; no endpoint is reachable
  without authorisation; both languages are complete; a documented rollback is rehearsed.
- **Risks.** Skipping this phase under delivery pressure — the most common failure mode.
- **Gate.** Go/no-go for the V1 release.

---

## Cross-cutting gates

| Gate | Blocks | Status | Why |
| --- | --- | --- | --- |
| Version control at the store root | P1 | ✅ **closed in P0.5** — branch `master`, baseline `820ba63`, 25 825 files | Was risk R1: no rollback for file changes |
| Verified database backup + documented restore | P1 | ✅ **closed in P0.5** — `ROLLBACK_PLAN.md` §2, dump verified, `backup-db.sh` installed | Git is not a database rollback mechanism |
| Archive `modules/orderdeliverydocs/` separately | P1 | ⚠️ **open** — embedded git repo, contents not in the baseline | Rollback blind spot (`EXISTING_SYSTEM_RISKS.md` R-05) |
| Media archive procedure for `img/` and `modules/*/uploads/` | P16 | ⚠️ open — command documented, not scheduled | 1.4 GB of business media is in neither git nor the dump |
| Isolated test environment, or an agreed dump/restore drill | P5 | ⚠️ open | The ledger cannot be validated safely against production alone |
| Prove the quick-order contract in record-only mode | **P9** | ⚠️ open | ADR-011/ADR-012: binding ≠ reserving; six proofs listed in `INTEGRATION_QUICK_ORDER.md` |
| Correct the tax configuration (65 products on a US demo group) | **P12 acceptance + pilot release** | ⚠️ open — business-owned | Margins and settlements are otherwise arithmetically wrong (ADR-017, R-06) |
| Decide multi-line support in `quickorder` | P14 | ⚠️ open | A kiosk cart with several products cannot be submitted otherwise |
| Populate product references / EAN | in-store scanning (P15 option) | ⚠️ open | Zero products currently carry any barcode |
| Fairness criteria agreed with cooperatives | P17 | ⚠️ open | Political, not technical |

**Note on the P0.5 closures.** The two gates that blocked P1 are now closed. The remaining open
gates block later phases only — none of them blocks P1 infrastructure work.

---

## ⚠️ How to read the phase numbers in this document

> **Resolved in P19.5 — see `P19_5_ROADMAP_NAMESPACE.md` for the canonical
> mapping.** The convention is now `PRODUCT-Px` for the original product
> roadmap and `EXEC-Px` for the executed governance phases. Nothing has been
> renumbered; no commit, report or ADR reference was rewritten. Future
> documents must use the prefix wherever an unprefixed number would be
> ambiguous.
>
> **`PRODUCT-P13` … `PRODUCT-P18` have not been built.**

**This file contains two different numbering schemes, and they collide from P12
onward.** Nothing below has been renumbered — renumbering would rewrite the
record of what was planned and what was delivered. Read it with this in mind:

| Scheme | Where it appears | What P13–P19 mean in it |
| --- | --- | --- |
| **The original product plan**, written in P0 | the numbered `## P…` sections in the body below | P13 kiosk foundation · P14 kiosk catalogue · P15 in-store workflow · P16 badges · P17 fair allocation · P18 reporting and hardening |
| **The governance execution log**, appended as each phase completed | the `— **done**` entries at the end of this file | P13 returns and reversal · P14 divergence measurement · P15 governed publication · P16 recovery · P17 source index · P18 shop scope · P19 the authoritative refusal |

Both are accurate about themselves. Neither is wrong. But **"P17" alone is
ambiguous** — it means *fair allocation* in one and *the source index* in the
other, and the two have nothing to do with each other.

### What this means in practice

- The original product phases **P13 → P18 have not been built.** The phases that
  carried those numbers in execution did entirely different work.
- The original **P12 (cooperative settlements) was delivered**, under P12 and
  P12.5 of the execution numbering.
- **A reader asking "is P16 done?" cannot be answered without asking which P16.**

### This needs a governance decision, and P19.5 did not take it

Choosing which scheme is authoritative determines what the next phase is called
and what "P20" will mean. That is a decision for whoever owns the roadmap, not
for the phase that found the collision. The evidence is recorded here; the
decision is not taken.

**The options, for whoever takes it:**

1. **Keep both, disambiguate by prefix** — e.g. `PRODUCT-P13` and `EXEC-P19`.
   Smallest change; nothing is renumbered; every existing ADR and commit message
   stays literally true.
2. **Retire the original numbering**, converting the unbuilt product phases into
   a named backlog with no numbers. Removes the collision permanently, but the
   P0 planning record loses its shape.
3. **Renumber the execution log.** Rejected here without hesitation: it would
   invalidate 200+ ADR references, every commit message, and every phase report
   already accepted.

---

## P12.5 — Settlement operational and assurance closure — **done** (2026-08-02)

Reconciliation service, Back Office, 68 test topics, 12 mutations, FR/AR
translations, 12 new documents, ADR-155 … ADR-171. No schema change: fresh
install and live were already identical.

**P13 not started.** No Returns, no Order Cancellation, no Financial Reversal.

## P13 — Order cancellation, customer returns and financial reversal — **done** (2026-08-02)

Schema 12 → 13, version 1.2.0 → 1.3.0. Seven tables, six services, sixty
diagnostics, twenty reconciliation findings, `AdminTsReturns`, 110 FR/AR
strings, fifty test topics, ten documents, ADR-172 … ADR-185.

**P14 not started.** Proposed: `StockAvailable synchronization and coexistence
policy`.

## P14 — Stock coexistence and divergence measurement — **done** (2026-08-02)

Schema 13 → 14, version 1.3.0 → 1.4.0. The contract ADR-097 asked for, plus the
measurement. TWIZA still writes nothing to `stock_available`.

One table, two services, twenty diagnostics, a health-screen panel, 49 FR/AR
strings, twenty test topics, five documents, ADR-186 … ADR-188.

**P15 done** — the governance decision arrived and P15 is it.

## P15 — Governed publication of the sellable figure — **done** (2026-08-02)

Schema 14 → 15, version 1.4.0 → 1.5.0. The write ADR-097 deferred, granted
under conditions: `advisory` mode only, a named employee approving a plan they
can read, PrestaShop's own API performing the write, and every line restorable
(ADR-190).

Before any of it, the duplicated sellability decision P14 left behind was
reproduced and eliminated — P14 counted stock at a deactivated sales point as
sellable, and P15 was about to publish that number (ADR-189).

Two tables, one writer, one service, eight diagnostics, a publication panel, 50
FR/AR strings, eighteen test topics, five documents, ADR-189 … ADR-195.

**P16 done** — not that candidate, but the operational gap P15 left behind.

## P16 — Recovery of an interrupted publication — **done** (2026-08-02)

Schema 15 → 16, version 1.5.0 → 1.6.0. P15 said a publication left `applying`
"needs a person" and was "revertible". The first half was true; the second was
wrong in the worst case, and P16 reproduced it before fixing it: a line the
crashed run wrote but never marked could be neither finished nor undone, and the
shop was left holding a quantity the module could not correct (ADR-197).

An ordinary crash strands nothing — P15's single transaction already handled
that, which is why P16 is small. What strands is ADR-194's case, and recovery
ADOPTS what the interrupted run wrote rather than writing it twice.

A second defect was found on the way and fixed first: the quantity read went
through PrestaShop's entity cache and could disagree with the database after a
rollback, and recovery decides what to write from exactly that read (ADR-196).

One table, five columns, one policy, one shared write loop, four diagnostics, a
recovery panel, 20 FR/AR strings, twelve test topics, four documents,
ADR-196 … ADR-198.

## P17 — The module reads its own source once — **done** (2026-08-02)

No schema change, no version change. The health screen cost 875.6 ms and 86% of
it was diagnostics: eight of the fourteen walked the module tree and
re-tokenised the same 2.5 MB separately, one of them quadratically. One class
reads it now — 875.6 → 308.4 ms, with all 597 check results proven identical
byte for byte and both boundary scans proven to still catch a real breach
(ADR-199).

Six test topics, two read-only guards, one document, ADR-199.

## P18 — Shop scope: on more than one shop, TWIZA publishes nothing — **done** (2026-08-02)

No schema change, no version change. `stock_available` is keyed by shop and the
ledger is not, so the comparison collapsed two shops into one — reproduced with
shop 1 holding 199 and shop 2 holding 7 returning a single entry of 7. The three
writing acts refuse on multi-shop; measuring survives and is marked
untrustworthy. It refuses rather than fixes, because giving the ledger a shop
dimension is a modelling decision, not a safety patch (ADR-200).

Five test topics, two read-only checks, one document, ADR-200.

## EXEC-P19.5 — Product model, roadmap normalization, pilot readiness — **done** (2026-08-02)

No code. TWIZA V1 is declared a **centrally managed marketplace**: cooperatives
are business entities operated by authorized TWIZA employees, with no
self-service account and no Back Office access (ADR-202). Self-service is
deferred, not refused, and would need its own governance phase.

The roadmap keeps both numbering schemes and gains the `PRODUCT-Px` /
`EXEC-Px` convention plus a canonical mapping. Nothing was renumbered.
`PRODUCT-P7B` keeps its status, with the evidence for that choice written
down.

A sixteen-step managed pilot runbook, ten blockers classified, and the
decision **READY FOR MANAGED INVENTORY PILOT** — conditional, and creating no
pilot data.

Five documents, ADR-202.

---

## P19 — Governance: `authoritative_twiza` is refused — **done** (2026-08-02)

No code shipped, deliberately. ADR-190 reserved the authoritative modes for a
governance decision; P19 took it and refused on four independent grounds: the
ledger is empty (0 tracked products against 19 581 published units), the
attended path has never run once (0 publications), it would write nothing today
(all 77 rows untracked), and it cannot be triggered without undoing a refusal
taken in three earlier phases (ADR-201).

One read-only guard, four test topics, one assessment document, ADR-201. Six
preconditions recorded for whoever reconsiders.

**P20 not started.** `authoritative_twiza` — publishing without a person
deciding — remains declared, refused and unbuilt. It differs from what P15 built
in exactly one respect, and that respect is a governance decision again, not
more code.

---

# SSP — Cooperative Self-Service (a third namespace)

`SSP-*` runs beside `PRODUCT-*` and `EXEC-*`. **No historical phase is
renumbered and no report is renamed.** Governance: ADR-203 … ADR-209 and
`SSP_BOUNDARIES.md`.

## SSP-0 — Governance and domain decisions — **done** (2026-08-08)

**No code.** Documentation and governance only. No schema change, no version
bump, no controller, no hook, no configuration change, no business-data change.

Eight product-owner decisions recorded (`SSP_PRODUCT_DECISIONS.md`), seven ADRs
appended, four SSP documents written. ADR-202 is **extended, not superseded**:
TWIZA stays the catalogue and governance authority while approved cooperatives
gain a bounded surface for proposing products and managing their own offers.

The audit that preceded it found the requested business model already largely
implemented — the eligibility predicate exists as six conjunct SQL conditions,
`SupplyMode::MADE_TO_ORDER` and `SupplyOptionType` already separate production
from stock, and the purchase-price settlement basis is exactly what ADR-020 and
ADR-155 describe. What is missing is the **surface**, not the model.

It also corrected a cost estimate: ADR-202 priced cooperative identity at
"`ActorType` widened across 24 tables". `ActorType` is used in **three**
tables, all of them ledger tables whose actor semantics must not change — so
under ADR-204 the migration is **not required at all**.

One defect was found and recorded rather than fixed: the availability read never
checks `product.active`, so a deactivated product still yields supply options
(ADR-208, gate on SSP-3).

## SSP-1 — Identity, tenant authorization and audit foundation — **not started**

Frozen scope. The three ship **together**, because the module has zero
row-level tenant scoping today and adding identity without it would expose every
cooperative's commercial terms to every other one. See `SSP_AUTHORIZATION.md`.

## SSP-2 … SSP-7 — **not started**

`SSP-2` authenticated read-only area and onboarding · `SSP-3` Flow A, draft
offers on existing products · `SSP-4` TWIZA offer review · `SSP-5` Flow B,
product proposals and manual materialization · `SSP-6` assigned-order
visibility · `SSP-7` financial visibility.

**Gates:** `product.active` before SSP-3 (ADR-208) · `quickorder` contract proof
and a real downstream order-chain proof before SSP-6 · correct tax configuration
and explicit settlement governance before SSP-7 (ADR-209).

**Unchanged by all of the above:** `PRODUCT-P13` … `PRODUCT-P15` (kiosk),
`PRODUCT-P17` (fair allocation, explicitly out of SSP scope), ADR-200,
ADR-201, the attended publication path, and `quickorder`.

## SSP-1 — Identity, tenant authorization and audit foundation — **done** (2026-08-08)

Module 1.7.0 · schema 17. Two tables, one back-office tab, zero front
controllers, zero hooks added, zero business rows written.

The three capabilities shipped **together**, as SSP-0 required, because the
module had **no row-level tenant scoping at all** and adding identity without it
would have exposed every cooperative's commercial terms to every other one.

`ActorType` was **not** widened — ADR-204 holds, and the SSP context reads and
requests without writing a ledger row. `CooperativeAccessPolicy` refuses an
*owner*, on its *own* rows, every ledger, catalogue and publication write.

**Cardinality is deferred, visibly.** A customer holding two active memberships
resolves to **nothing** rather than to a guess (ADR-210), and a diagnostic
reports every affected customer as an error. Whether one person may act for
several cooperatives remains a product-owner decision.

**Three defects were found by running it against real rows**, none visible by
reading: the "revoked" reason was unreachable because the SQL filtered revoked
rows before the domain saw them; a restored membership was written with the zero
date instead of NULL and never resolved again; and the audit service defaulted
to null, so the ordinary construction audited nothing. All three are fixed and
pinned by topics 591–593.

9 813 assertions / 0 failures · 610 diagnostics / 3 known warnings · 11 of 11
mutations caught · 50 live isolation checks passed with zero residue · Pilot 1
and `stock_available` byte-identical.

**SSP-2 not started.**

## SSP-2 — Authenticated cooperative read-only area — **done, with one gate open** (2026-08-08)

Module 1.8.0 · schema 18. The module's first front-office surface: one front
controller, one template, one stylesheet, one hook.

**A window, not a door.** No form, no input, no button, no `postProcess()`, no
write path. `CooperativeAccessPolicy::mayWrite()` refuses an *owner*, on its
*own* rows, every ledger, catalogue and publication resource.

**Cardinality is decided and enforced by the engine** (ADR-211): one live
membership per customer, any number of customers per cooperative, revoked
history retained. A generated column plus a unique index, because MySQL has no
partial index — verified on MariaDB 11.8 before it was written, and again live
with the service bypassed entirely.

**Authentication is PrestaShop's, untouched.** `$auth = true` sends an anonymous
visitor to the store's own login. No SSP password, token, cookie or session.

10 046 assertions / 0 failures · 613 diagnostics / 3 known warnings · 11 of 11
mutations caught (five survived the first pass and each exposed real slack in a
test) · 34 live isolation checks with zero residue · FR and AR complete ·
Pilot 1 and `stock_available` byte-identical.

**The gate:** no real cooperative membership exists. The authenticated live
login — a real customer opening the page and seeing their own cooperative —
needs an operator-authorised Customer↔Cooperative pair, and this phase was given
none. Everything else is verified.

**SSP-3 not started.**

### SSP-2 — closed (2026-08-10)

No longer partial. The gate was the authenticated live login, and the owner
performed it: **OWNER-PERFORMED AUTHENTICATED BROWSER ACCEPTANCE**, French and
Arabic, with the real customer session. This harness issued no authenticated
HTTP request and forged no session.

Membership **customer #140 ↔ cooperative #303, role `operator`** — granted on
explicit written authorisation, verified, and **left active**.

**Live acceptance found a defect nothing automated could.** Signed in, the page
404'd; anonymous, it redirected cleanly to the login. `FrontController::init()`
ends with `canonicalRedirection()`, which resolved `php_self` to
`index.php?controller=cooperativespace` — a page with zero rows in `ps_meta`.
The `$auth` guard redirects an anonymous visitor earlier, so the anonymous probe
answered 302 and looked healthy. Fixed by overriding `canonicalRedirection()`,
the same treatment `cooperativemaker` already carried; topic 605 pins it and the
rule for every future SSP front controller.

The FR/AR product-name difference was traced end to end and is
**EXPECTED CATALOGUE LOCALISATION DIFFERENCE — NO SSP DEFECT**: both strings are
stored `product_lang` rows of product 1253, no fallback, one shop, one offer.
**NO VERIFIED SSP-2 LAYOUT DEFECT** — `ssp.css` defines no sticky, fixed,
z-index or top offset.

10 050 assertions / 0 · 255 files lint-clean · 613 diagnostics / 3 known
warnings · 34/34 isolation re-run with zero residue · Pilot 1 and
`stock_available` byte-identical.

**SSP-3 not started, and gated: ADR-208's `product.active` gap must be resolved
and the write state-machine scope reviewed first.**

## SSP-3A — Canonical product/offer supply eligibility — **done** (2026-08-11)

**The ADR-208 gate in front of SSP-3 is closed.** See
[SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md) and ADR-212.

ADR-208 described the gap through one consumer. Measurement found **five**
places answering the eligibility question: four ignored `product.active`
outright and the fifth — SSP-2's read model — had the right answer in a private
expression. The fifth consumer,
`ReplenishmentOfferSelectionService::validateSelection()`, re-checks at
**approval** time, so fixing only the listing readers would have left a request
approvable against an offer selection had already begun refusing.

One pure domain policy now, `OfferSupplyEligibility`, called by all five. Eight
required facts, refused rather than defaulted when a reader forgets one; nine
named reasons; nothing stored. Availability and replenishment selection filter;
the back office, the cooperative space and approval **annotate**, because
visibility is not eligibility.

**Behaviour changed on purpose, on explicit product-owner authorisation:** an
inactive catalogue product is no longer an operationally eligible supply source.
Proved against a product that was **already** inactive (#1137) — #1253 was never
deactivated to demonstrate a rule.

Two diagnostics added: `offer_approved_product_inactive` (WARNING) and
`offer_eligibility_rule_duplicated` (ERROR).

No schema change, no version bump, no migration. 10 228 assertions / 0 · 256
files lint-clean · 615 diagnostics / 3 known warnings · live verification 38/38
with zero residue · read-only live state 41/41 with zero writes · eleven
mutations, all caught.

**Five of those mutations survived the first run** and both weak topics were
strengthened rather than the mutations dropped: 607 had accepted a surviving
`use` statement as proof the call still existed, and 608 had let one query's
`LEFT JOIN` vouch for another query's `INNER JOIN` in the same file.

**SSP-3B not started.** SSP-3A opens no write path: no offer transition, no
seller write, no `approved → pending_review`, no product proposal, no inventory
write.

**Gates remaining:** `quickorder` contract proof and a real downstream
order-chain proof before SSP-6 · correct tax configuration and explicit
settlement governance before SSP-7 (ADR-209).

## SSP-3B — Offer revision model — **governance review done, awaiting owner decisions** (2026-08-11)

Review only. Nothing implemented: no schema, no migration, no version change,
no controller, no service, no template, no business-data write. See
[SSP3B_GOVERNANCE_REVIEW.md](SSP3B_GOVERNANCE_REVIEW.md).

**Model A is not expressible in the accepted state machine.** Mutate-and-
re-review needs `approved → pending_review`, which `OfferStatus::transitions()`
does not contain and SSP-0 §2 deliberately excluded. Adding it would leave
`approved`, force `active = 0`, and make `OfferSupplyEligibility` return
`offer_inactive` — so all five SSP-3A consumers would drop the offer the moment
a cooperative proposed a price change. That is the exact outcome the owner's
invariant forbids.

**The historical-safety question is answered, and the answer is that the
architecture already guarantees it.** `purchase_price` freezes into
`purchase_price_snapshot` at receiving commit; `updateBatch()`'s whitelist
excludes every snapshot column; settlement prices from the batch snapshot and an
ERROR-level diagnostic enforces it; reservations and fulfilment carry no price
at all. Approving a revision cannot retroactively change money.

**Model B is recommended** — a pending revision beside an untouched approved
offer — with Model C (immutable versions) documented as the escape hatch if
terms ever need effective dating. Model B needs **zero change to the five
SSP-3A consumers**, because a revision is not an offer.

**The price-history attribution gate is resolved by construction, not by
schema.** A cooperative writes a revision, never a price; `ts_offer_price_history`
records the price becoming operational, which only happens because an employee
approved it. `ActorType` is not widened — ADR-204 holds.

**The largest structural finding:** `CooperativeRole::mayReach()` answers
*role × resource* and has no action dimension, so "operator may edit a draft but
may not submit it" cannot be expressed today.

**Roadmap collision returned to the owner:** the accepted roadmap places TWIZA
offer review in **SSP-4**, and SSP-3B as briefed contains it. No phase renamed
here.

**Thirteen owner decisions are outstanding**, listed in §19 of the review. No
ADR was written — this project does not write one for a question the owner has
not answered. Latest ADR remains **212**; next free is **213**.

## SSP-3B — Cooperative offer revisions — **done** (2026-08-12)

The first cooperative-facing write in SSP. See
[SSP3B_REVISIONS.md](SSP3B_REVISIONS.md) and ADR-213 … ADR-217.

**Model B, and the alternative turned out not to be expressible.**
Mutate-and-re-review needs `approved → pending_review`, which the offer machine
has never contained. Adding it would clear `active` and make
`OfferSupplyEligibility` return `offer_inactive` — so all five SSP-3A consumers
would drop the offer the instant a cooperative asked for a different price. A
revision lives beside the offer instead, and the approved terms keep supplying.

**Schema 19, module 1.9.0**, one additive table, no backfill. Migration run
three times with zero drift after the first.

**Authorization gained an action.** `CooperativeRole::mayReach()` answered
*role × resource* and could not express "an operator may edit a draft but may
not submit it". `CooperativeAction` + `mayPerform()` now answer *role ×
resource × action*, strictly narrower than `mayWrite()` and never wider.

**One pending revision per offer is MariaDB's**, using the ADR-211 generated-
column pattern; a hand-written INSERT bypassing the service is refused with 1062.

**A proposal is never operational.** Offer approved at 60, proposal at 80: every
supply read still sees 60, the batch snapshot is untouched, and no SSP-3A
consumer can see the revision table at all.

10 774 assertions / 0 · 263 files lint-clean · **18 mutations, 18 caught** ·
live verification 69/69 with zero residue · Pilot 1 and `stock_available`
byte-identical.

**Five mutations survived the first pass**, all invisible to source scans. A
behavioural topic was written in response, driving the repository and service
against an in-memory double and measuring the SQL issued and the row that would
reach MySQL.

**SSP-4 not started, and the boundary is deliberate.** Approve, reject,
conflict execution, promotion and the operational price-history transition are
SSP-4's. Submitted revisions waiting for a reviewer who does not exist yet is
the correct resting state for this phase (ADR-217).

**Gates remaining, unchanged:** `quickorder` contract proof and a real
downstream order-chain proof before SSP-6 · correct tax configuration and
explicit settlement governance before SSP-7 (ADR-209) · PRODUCT-P17 fair
allocation, outside SSP · ADR-201 authoritative publication · PRODUCT-P18
release and hardening.

## SSP-4 — TWIZA offer revision review and promotion — **done** (2026-08-13)

The employee side of the workflow SSP-3B deliberately stopped before. See
[SSP4_REVIEW.md](SSP4_REVIEW.md) and ADR-218 … ADR-220.

**No new tab and no new hook.** The review extends the Cooperative offers tab
that has administered offers since P4, inheriting its employee authentication,
admin token, `tabAccess['edit']` check and POST requirement rather than
reinventing any of them.

**Approval is one transaction**: lock the revision, lock the offer, recompute
the fingerprint from the *locked* row, refuse on mismatch, write eight columns,
journal the price only if it moved, close the revision guarded by its expected
status. Rollback or commit, never half.

**A stale proposal conflicts and merges nothing.** Verified live: an offer
TWIZA moved to 65 kept 65 while a proposal of 70 was closed as superseded.

**Schema 20, module 1.10.0** — one nullable `id_ts_offer_revision` on the price
history. Provenance, not identity: the actor is still the employee who approved
it, `ActorType` is unchanged, historical rows keep NULL and nothing is
backfilled. This resolves the D10 deferral SSP-3B recorded in ADR-217.

**Approving terms is not granting eligibility.** The promotion writes eight
commercial columns and never `status`, `eligibility_status` or `active`.
SSP-3A remains canonical and unchanged, and an inactive product still makes an
offer ineligible after an approval.

11 013 assertions / 0 · 267 files lint-clean · 636 diagnostics / 3 known
warnings · **20 mutations, 20 caught** · migration idempotent across three runs
· live verification 70/70 with zero residue · Pilot 1 and `stock_available`
byte-identical, and no revision was ever created for offer #289.

**Next slice not started.** The accepted roadmap's remaining SSP phases are
product proposals and manual materialisation, assigned-order visibility, and
financial visibility. Which of them comes next is a governance question, not a
numbering one — see the reassessment in the closure report.

**Gates remaining, unchanged:** `quickorder` contract proof and a real
downstream order-chain proof before assigned-order visibility · correct tax
configuration and explicit settlement governance before financial visibility
(ADR-209) · PRODUCT-P17 fair allocation, outside SSP · ADR-201 authoritative
publication · PRODUCT-P18 release and hardening.

## SSP-5 — Cooperative product proposals and catalogue materialisation — **done** (2026-08-13)

The Flow B half of SSP-0's model: a cooperative may propose a product TWIZA does
not carry. See [SSP5_PRODUCT_PROPOSALS.md](SSP5_PRODUCT_PROPOSALS.md) and
ADR-221 … ADR-223.

**The module still does not write `ps_product`, and that is now enforced rather
than promised.** Approving a proposal creates nothing; an employee creates or
chooses the canonical product in PrestaShop's own screens — where the tax field
is visible — and links its id. A source diagnostic and a test each walk the
whole module for a catalogue write (D1, ADR-207, ADR-221).

**The state machine is the one SSP-0 accepted**, all eight states, with the two
actor sets partitioning it exactly. `approved` and `materialized` stay separate
because a human act in another system stands between them.

**Schema 21, module 1.11.0** — one additive table, no backfill. One open
proposal per cooperative per name and one proposal per materialised product,
both enforced by MariaDB with the ADR-211 generated-column pattern.

**The seeded offer is a DRAFT** — `unchecked`, `active = 0` — and passes the
ordinary offer review. The three approvals stay independent (ADR-205).

11 858 assertions / 0 · 273 files lint-clean · 646 diagnostics / 3 known
warnings · **20 mutations, 20 caught** · migration idempotent across three runs
· live verification 50/50 with zero residue · the catalogue never grew, and
Pilot 1 and `stock_available` are byte-identical.

**Two questions returned to the owner**, neither blocking: whether an approved
proposal may link to an offer that already exists (ADR-222), and whether
proposal review needs media (ADR-223).

**Next SSP stage not started.** What remains is assigned-order visibility and
financial visibility, both still gated — `quickorder` contract proof and a real
downstream order-chain proof for the first, correct tax configuration and
explicit settlement governance for the second (ADR-209). PRODUCT-P17 fair
allocation stays outside SSP; ADR-201 authoritative publication and PRODUCT-P18
release work are unchanged.

---

## TAX-GOV-1 — Catalogue tax configuration audit *(2026-08-13, governance only)*

**No correction was authorised and none was performed.** No tax, product, price,
order, `stock_available` or ledger row was written; no migration; **version and
schema stay 1.11.0 / 21**. See
[TAX_GOV_1_CATALOGUE_TAX_AUDIT.md](TAX_GOV_1_CATALOGUE_TAX_AUDIT.md).

**The claim held, and the conclusion drawn from it did not.** 16 of 16 active
products are on `US-DC Rate (6%)` — confirmed against current data. But that
group's only rule requires **country 21 / state 56**, and Morocco is **151**.
Resolved through PrestaShop's own `TaxRulesTaxManager`, a Moroccan address gets
**no matching rule and therefore 0 %**. All **598** real orders agree: Σ tax
`0.000000`, every `tax_rate` `0.000`, `order_detail_tax` and `order_invoice_tax`
**empty**. **The store has never overcharged anyone.**

**Root cause is proved: `PS_LOCALE_COUNTRY = 'us'`.** The shop was installed as
a United States shop; PrestaShop seeded the 52 US groups; the Morocco pack came
later at higher ids and the locale key was never updated. **No module writes the
column and no code hard-codes 52.** Why each product points at it is *not*
recorded anywhere, and was not invented.

**The real defect is exposure, not overcharging.** Group #52 carries a live 6 %
rule that a Washington-DC address would trigger. Only US being an inactive
country prevents it.

**Two things the audit found that were not being looked for.** Morocco's **7 %
tax has no rules group** — `localization/ma.xml`, a **core file**, declares
*"MA Reduced Rate (10%)"* twice and the importer collapsed the duplicate. And
the store is **split on HT/TTC**: 590 customers in groups displaying tax-excluded
prices, **519 in ClientQO displaying tax-included**. Identical at 0 %; not
identical after any correction.

**ADR-209's gate stands, its stated evidence does not.** Settlement math is
`quantity × purchase_price_snapshot` in `bcmul`, with **no tax term**, and no
TWIZA class reads `ps_product.price`. No margin is computed, so none is
"arithmetically wrong". The gate survives for a governance reason recorded in
§9.2 of the audit. **No ADR was rewritten and none was created.**

**Blocked on the owner, not on engineering.** Four target options are costed;
choosing among A, B and C needs a legal/accounting premise the repository does
not contain. Six questions are returned. One recommendation needs no premise:
group #52 should not remain, and **Option B (`MA Zero Rate (0%)`) changes not a
single displayed price** while removing the US-DC exposure.

**TAX-FIX-1 is designed, not started** — 13 gates, a per-row rollback that
survives concurrent live selling, and ten before/after fingerprints.

---

## TAX-FIX-1 — Gate A — product tax matrix *(2026-08-13, plan only)*

**No correction was executed.** No product, price, tax group, tax rule, customer
group, specific price, order, `stock_available` or ledger row was written; no
migration; **version and schema stay 1.11.0 / 21**. See
[TAX_FIX_1_GATE_A_PRODUCT_TAX_MATRIX.md](TAX_FIX_1_GATE_A_PRODUCT_TAX_MATRIX.md).

**The owner decided the price is TTC, and that made the correction arithmetic
rather than commercial.** `TARGET_FINAL_TTC` is measured through
`Product::getPriceStatic()`; the new base price is
`TaxCalculator::removeTaxes(TARGET)`. Verified for **all 16 active products at
all four Moroccan rates** — every round-trip returns the target exactly at two
decimals. **No displayed 100 becomes 120.** At 0 % no price changes at all.

**The discounts survive untouched.** All three active specific prices are
`reduction_tax = 1`, and `classes/Product.php:3969-3978` subtracts such a
reduction from the TTC price as-is. 159.00, 169.00 and 169.00 hold at every rate,
so **no `specific_price` row is proposed for modification**.

**The customer group that matters is already right.** ClientQO —
**491 of 495 buyers, 599 of 605 order rows** — displays tax-included, which is D1
expressed in PrestaShop. The three tax-excluded groups have **four buyers between
them, ever**. Switching them is a **shop-wide** decision and is deliberately kept
out of every wave.

**Exempt and zero-rated are distinguishable, and the distinction reaches the
invoice** — `order_detail.tax_name` records `"TVA MA 0%"` for the zero-rate group
and `""` for no group. But mapping exempt onto group 0 is refused: **four
products already sit there by accident**, so a deliberate exemption would become
indistinguishable from a never-configured product. A named group is a Wave 0
prerequisite. **7 % still has no group at all.**

**Two findings Gate A was not looking for.** `ps_product.price` and
`ps_product_shop.price` **disagree on product #1240** — 199.00 against 189.00,
and PrestaShop sells at 189.00, which corrects TAX-GOV-1's figure and moves the
active catalogue total to **24 869.00 MAD**. And the catalogue is two businesses:
16 active Moroccan crafts, 53 inactive imported consumer goods — **D2 in the data,
not in principle**.

**Blocked on the accountant, by design.** All 16 rows read
`OWNER/ACCOUNTANT CLASSIFICATION REQUIRED`; not one carries a guessed group.
**ADR-209 is reassessed, not rewritten:** Gate B would clear its literal wording
and is still **not sufficient** — an accountant-backed classification and separate
settlement governance both remain.

**Seven waves designed, none executed**, #1253 last. **Gate B not entered.**

---

## TAX / PRICING boundary closed — **done** (2026-08-13)

**Scope closure, not a correction.** No product, price, tax group, tax rule,
customer group, specific price, order, `stock_available`, offer, batch, ledger,
publication or membership row was written. No migration; **version and schema
stay 1.11.0 / 21**. One ADR, one test topic, no production code changed.

**The broad TAX-FIX direction is superseded** by [ADR-224](DECISIONS.md), which
records the narrowest rule that does the job:

> Customer-facing catalogue pricing and tax calculation are delegated to native
> PrestaShop pricing APIs and tax-rule mechanisms. TWIZA owns the commercial
> target selling price; `twizasolidarity` does not independently calculate the
> final customer price or VAT.

**Gate A's own evidence is why.** PrestaShop's `TaxCalculator` preserved a target
TTC exactly across 16 active products × 4 Moroccan rates, and
`classes/Product.php:3969-3978` preserved every discounted price with no
`specific_price` row touched. Nothing was missing that a module had to supply, so
building one would only have produced a **second answer**.

**Three prices, never merged** — the cooperative's purchase price (this module),
TWIZA's commercial selling price (the owner, in the Back Office), and the tax
(PrestaShop). No cooperative action reaches the second or the third.

**Verified rather than asserted:** the module contains no `getPriceStatic`, no
`TaxCalculator`, no `TaxManagerFactory`, no `addTaxes`/`removeTaxes`, no
`price_display_method`, and **never selects a catalogue price column**. Money
arithmetic lives in exactly two supply-domain policies. Topic 637 pins all of it;
**six mutations, six caught.**

**Tax classification stays owner/accountant catalogue configuration**, exempt
must be distinguishable from unconfigured where accounting requires it, and the
US-DC evidence and its WARNING are **preserved, not weakened** — reclassified as
a catalogue/accounting issue, which is what they always were.

**TAX-GOV-1 and TAX-FIX-1 Gate A remain as evidence.** Nothing is deleted; the
matrix stays available the day an accountant fills it in.

### SSP roadmap, reassessed from the repository

| Phase | Status |
|---|---|
| SSP-0 … SSP-5 | **done** |
| **SSP-2 onboarding half** | **never delivered** — SSP-2's recorded scope is "authenticated read-only area **and onboarding**"; the read-only area shipped, the cooperative-facing profile write did not. `OwnedResource::COOPERATIVE` is in **neither** `writableResources()` nor `neverWritableResources()` |
| SSP-6 assigned-order visibility | **blocked** — `quickorder` contract proof and a real downstream order chain. Measured: reservations, fulfilments, settlements, returns, shipments **all 0**; `TS_CONTRACT_ENTRY_POINT` **false** |
| SSP-7 financial visibility | **blocked** — 16 of 16 active products still on no Moroccan group, **and** settlement governance is a separate unmet clause (ADR-209) |

**Correction to the SSP-7 row (2026-08-27, ADR-275).** The tax half of that
reason is withdrawn: catalogue tax configuration is merchant-owned PrestaShop
configuration and is not a twizasolidarity blocker. The figure is also stale —
**887 of 910 active products now carry no tax rule group, and 23 use
`US-DC Rate (6%)`**. The row is left as written because it records the
assessment of its day. **The ADR-209 settlement-governance half stands and is
sufficient on its own** to keep SSP-7 blocked, so the conclusion does not
change — only one of its two reasons does.

**Both remaining gates are business decisions, not engineering work**, and
**neither blocks non-financial cooperative workflow** — ADR-209 says so in terms.

**Recommended next stage: SSP-2B — cooperative profile maintenance.** The
cooperative editing its own descriptive profile, with TWIZA re-verifying. It
touches no price, no tax, no order and no settlement; it reuses the
operator/owner action matrix SSP-3B built and the audit trail SSP-1 built; and it
closes scope SSP-2 declared and did not deliver. **Documents stay out** — ADR-223
deferred the upload subsystem, and this stage must not smuggle it in.
**Not started.**

---

## Vendor + Solidarity allocation — **governance review done** (2026-08-13)

**Architecture only. Nothing implemented** — no table, no migration, no code, no
business-data write; **version and schema stay 1.11.0 / 21**. See
[VENDOR_SOLIDARITY_GOVERNANCE_REVIEW.md](VENDOR_SOLIDARITY_GOVERNANCE_REVIEW.md).

**The finding that reorders the roadmap: TWIZA today is a stock-backed
marketplace, not a demand-routing one.** The cooperative that gets paid is
decided retrospectively by **which batch was consumed** — no table links an order
to a supplying cooperative except `ts_settlement_line`, which inherits it from
the batch. The engine the owner describes decides *before* stock exists, which is
the `made_to_order` path, and that path has **no fulfilment mechanism at all**.
Reservations, fulfilments, settlements, returns and shipments hold **0 rows**.

**A TWIZA order is not a sale until a human confirms it by telephone.** Measured
over 602 orders and 2 549 state transitions: **246 confirmed, 144 delivered, 238
cancelled**, median 110.5 h to delivery. Allocating at placement would spend
**~59 %** of opportunities on orders that never happen.

**Three of the five proposed factors are not computable from facts today.**
Geography: `ts_geo_province` and `ts_geo_city` are **empty**, the pilot
cooperative has region only, and **580 of 788 customer addresses have `city =
"-"`**. Rating: **zero rows in every review table on the installation.**
Reliability: 376 orders shipped by one carrier and 210 by another, and the
biggest cancellation reasons are *Pas de réponse*, *Doublon* and *Numéro non
valide* — **customer and data failures, not vendor failures**.

**Capabilities should be derived, not invented.** `CooperativeAction::matrix()`
is already keyed by `(resource, action)`, which is exactly what a capability is.
The recommendation is marketplace defaults in code + a **sparse** per-cooperative
override table + the existing role layer, strictly narrowing, never widening
`writableResources()`. `ts_sales_point`'s six `can_*` booleans are the precedent
**not** to copy.

**Recommended V1 algorithm: lexicographic tiers whose primary tier is a fairness
deficit**, valued in cooperative purchase value within a per-product pool —
explainable, deterministic, cold-start-safe, and it never compares a 4 000 MAD rug
against a 100 MAD bracelet. Proportional fairness is the refinement once history
exists. **No machine learning, and no evidence requiring it.**

**Per order LINE, not per order** — 603 order-detail rows across 602 orders means
carts are effectively single-line, and the reservation and settlement chains are
already per line.

**PRODUCT-P17 remains BLOCKED**, with the political gate **partially cleared**
(the owner supplied the fairness intent) and the data gate **not** cleared —
1 cooperative, 0 allocations, nothing for a simulator to reproduce. **Nine
decisions still need freezing.**

**A dependency the roadmap did not state:** SSP-6 was recorded as blocked only on
the `quickorder` contract; it is **also** blocked on assignment existing at all,
which is P17's territory.

**Next slice unchanged but sharpened: SSP-2B, expanded (option B)** to collect
allocation-relevant profile data — province, city, description and craft
specialisation. Documents stay out (ADR-223). **Not started.**

**Nine-phase sequence proposed**, pivoting on phase 4: an **opportunity record in
`observe` mode** that records what *would* have been chosen and controls nothing —
the smallest thing that turns fairness from an argument into a measurement.

---

## Seller model & solidarity allocation — **architecture review done** (2026-08-13)

**Review only. Nothing implemented** — no table, no migration, no code, no
business-data write; **version and schema stay 1.11.0 / 21**. See
[SELLER_MODEL_ALLOCATION_ARCHITECTURE_REVIEW.md](SELLER_MODEL_ALLOCATION_ARCHITECTURE_REVIEW.md).

**One correction to the previous review, and it changes the roadmap.** The
`quickorder` bridge is **not missing — it is built, wired on both sides, and has
never run.** `quickorder/controllers/front/submit.php:782` fires
`actionQuickOrderBeforeValidateOrder` inside a try/catch that honours a veto;
`twizasolidarity.php:422` implements it, resolves the plan token, pre-validates
the plan and **creates a reservation before the order exists** (ADR-121). It is
opt-in **per submission** via a request field, so ordinary product pages are
untouched. `ts_cart_context`, `ts_order_context`, `ts_stock_reservation` and
`ts_order_fulfillment` all hold **0 rows**. Proving it is a **verification** task,
not a construction one.

**Eight subsystems are built with zero production experience** — the quickorder
bridge, reservations, batch allocation, fulfilment, receiving, settlement,
returns and replenishment. That is the programme's real risk profile.

**Three things the previous pass under-stated.** `ts_order_fulfillment` already
models a **fulfilment group** — sales point, delivery mode, its own status and
failure code, many per order — so "two lines, two sellers, two fulfilments"
needs no new concept. `FixtureCleaner` already provides the entire TEST-dataset
contract: `TEST-` prefix, CLI-only removal, refusal of anything referenced, and
**ten residue diagnostics**. And `P7A_EXPLAINABILITY.md` already established the
decision-record pattern — every excluded unit leaves with a reason, plus
`policy_version` and an arithmetic self-check.

**Seller abstraction: keep `Cooperative` as the first concrete seller.** The seam
already exists — `OwnedResource::ownerColumn()` and `scopeValue()` key the
authorization core on a tenant id, not on the word cooperative. Renaming 60
tables for a second seller type that does not exist would be a large, zero-user
refactor.

**Allocation unit: decide per ORDER LINE, group into fulfilments by seller.**
Both grains already exist downstream. Whether one customer order may be **split**
across sellers is a governance decision (Q3), because it costs multiple
shipments — though on the current channel it is hypothetical: 603 order-detail
rows across 602 orders.

**PRODUCT-P17: split, engine still deferred.** P17-A governance · P17-B
allocation record in observe mode · P17-C simulation · P17-D engine. Not renamed
— the namespace convention keeps historical numbering stable.

**Next phase recommended: P17-C — the allocation simulation harness.** It is the
only phase blocked by nothing: no owner decision, no schema, no business data, no
real order, no geography, no rating, no `quickorder` proof. **Not started.**

---

## P17-C — Allocation simulation harness — **done** (2026-08-13)

**A laboratory, not an allocator.** No schema, no version bump, no migration, no
production hook, no allocation table, no business-data write. **1.11.0 / 21**
unchanged. See [P17C_ALLOCATION_SIMULATION.md](../../twizaallocation/docs/P17C_ALLOCATION_SIMULATION.md).

**Five experimental policies compared on identical clones** of the same baseline
over the same seeded demand stream — least-served, value-deficit, deficit round
robin, lexicographic solidarity, and a performance-only **control**.

**The control starves 70–84 % of eligible sellers.** At 25 sellers and 2 000
demands it leaves Jain at 0.1144, hands 40 % to one seller and produces a run of
**816 consecutive** allocations. The feedback loop the architecture review
predicted is now measured, not asserted.

**Opportunity fairness and value fairness are different objectives.** Least-served
reaches **perfect** opportunity fairness (1.0000) and the worst value fairness
(0.8274); value-deficit inverts it (0.9871 / **1.0000**). Neither dominates, and
the report never collapses them into one score.

**Locality above fairness fragments the marketplace — with a number.** The
lexicographic policy at four regions reaches a **99.4 %** local ratio and its Jain
falls to **0.4947 / 0.3044**; moving locality below the deficit tier gives
**0.9996** value fairness and 23.9 % local. Four regions became four small
marketplaces. That is a governance choice, and Q4 now has evidence attached.

**Two honest negatives.** The DRR quantum is **inert** in this regime (identical
results from 10 to 5 000). And shorter fairness windows were **less** fair, not
more — lifetime 0.9930, 90 days 0.9599, 30 days 0.9188 — because forgetting
re-advantages whoever was ahead.

**Eligibility is the production rule, not a copy.** `SimEligibility` adapts facts
and `OfferSupplyEligibility::decide()` judges them; making the adapter stop
delegating fails **31 assertions**. Ineligible sellers never won, under any
policy, in any run: **eligibility violations 0, capacity violations 0**.

**12 001 assertions / 0** (+132) · **292 files lint-clean** · **647 diagnostics /
3 known warnings**, one added (`simulation_reachable_from_production`, ERROR,
returns 0) · **15 mutations, 13 caught, 287 files byte-identical**.

**Three mutations survived the first pass** and each exposed a fixture blind to
the invariant it was meant to test; topic 646 was written for exactly those.
**One survives by design** — determinism is guaranteed twice over, and removing
**both** guarantees is caught.

**Next: P17-B — the opportunity record in observe mode.** Every limitation of
this phase reduces to the same missing artefact: nothing records which sellers
were eligible for a *real* order. **Not started.**

---

## P17-B — Real allocation opportunity record — **done, observing OFF** (2026-08-13)

**Schema 22 · module 1.12.0 · three append-only tables · observation installed
OFF.** No order routed, no seller chosen, no stock moved, no button that would
change that. See [P17B_REAL_OPPORTUNITY_OBSERVATION.md](../../twizaallocation/docs/P17B_REAL_OPPORTUNITY_OBSERVATION.md).

**The observation point was traced, not invented.** `actionValidateOrder` is the
only place with real volume — and the module's existing handler **returns early**
for any order without a TWIZA plan token, which is all 602 of them. The
observation therefore sits **first, in its own `try`, before that return**, or it
would never see a customer. A second hook, `actionOrderStatusPostUpdate`, records
outcomes and nothing else.

**`demand_seen` and `demand_confirmed` are kept apart**, because 602 orders
produced 246 confirmations and 144 deliveries. Q2 is now a query rather than an
intuition, and P17-B answers it for nobody.

**Observation is not assignment (ADR-226)**, and the code cannot express the
second: the shadow column is `would_select_id_ts_cooperative`, the repository has
no `assign()`/`select()`/`allocate()`/`decide()`, the BO panel has **no action**,
and `operationalModes()` returns an empty array that a test keeps empty.

**Eligibility is SSP-3A's, verbatim** — every excluded candidate is retained with
the production reason, because a record listing only survivors cannot answer *why
not me*. **No backfill** (ADR-227): 602 historical orders cannot say who was
eligible when they were placed, and inventing it would manufacture assignments
nobody made.

**Geography is recorded, never invented.** `customer_region_resolved` is NULL and
stays NULL until a resolver exists; a mutation that fabricates a region is caught.

**12 604 assertions / 0** (+620) · **301 files lint-clean** · **653 diagnostics /
3 known warnings**, six added and all zero · migration idempotent across three
runs with **zero drift** · **16 mutations, 15 caught**, the survivor proved
redundantly guarded · **live 33/33, residue none**, driven read-only against a
real historical order with TEST cooperatives.

**Six mutations survived the first pass** — including one that made the observer
**SELECT** customer names and phones without storing them, which passed every
other assertion in the suite.

**A defect in PrestaShop's own API cost an hour and is worth recording:**
`Db::insert()` with `$null_values = true` converts an **empty string to SQL
NULL** (`classes/db/Db.php:460`) — the mirror of the pitfall this project already
knew. Four `NOT NULL DEFAULT ''` columns were made nullable, because "no
exclusion reason" genuinely is the absence of one.

**Next: turn observation on, and wait.** Then the outcome mapping for this shop's
custom cancellation states, and the postcode→region resolver — both narrower than
the engine and both removing a limitation the record will otherwise keep
reporting. **Not started.**

---

## SSP-2B — Vendor profile, capabilities and allocation-ready data — **done** (2026-08-14)

**Schema 23 · module 1.13.0 · three SPARSE tables · no allocation engine.** No
order assigned, no seller chosen, P17-B still `observe`. See
[DECISIONS.md](DECISIONS.md) ADR-229…233.

**The capability layer is a conjunction, not a substitute.** Marketplace default
→ per-cooperative override → non-delegable guard → **the access policy SSP-1 and
SSP-3B already built**. A granted capability never buys an operator an
owner-only act and never crosses a tenant boundary; replacing the policy call
with `allowed => true` fails six assertions.

**A capability is `(resource, action)`** — no second vocabulary (ADR-229), and a
test walks the action matrix to prove every pair it grants has one.

**Defaults live in code; the table holds only deviations** (ADR-230). Default is
the **absence of a row**, and a reset is a `DELETE` of that one pair. **The
migration seeds nothing**, and the existing cooperative kept every permission
SSP-2/3B/5 gave it — because those are defaults, not rows. All three tables hold
**0 rows** at closure.

**TWIZA can extend a vendor's permissions but not into its own authority**
(ADR-231). Seven capabilities are permanently non-delegable, refused **at write
time and again at read time** — a hand-written `enable` row on `tax:manage` is
still refused when read.

**`writableResources()` is now four**, and the fourth is narrowed twice more:
VIEW/EDIT only, and `ProfileFieldPolicy` keeps governance out of every writer a
cooperative can call, with unclassified columns failing closed (ADR-232).
**Geography is reviewed, not self-service** — a region is a lever on future
allocation fairness, so it is proposed and an employee applies it.

**Craft specialisation is descriptive** (ADR-233): native PrestaShop category
ids, no second taxonomy, creates no offer, and `OfferSupplyEligibility` has never
heard of it. Proven live — declaring a category left the offer table
byte-identical.

**12 993 assertions / 0** (+189) · **310 files lint-clean** · **660 diagnostics
/ 3 known warnings**, seven added and all zero · migration idempotent across
three runs with **zero drift** · **16 mutations, 16 caught**, 305 files
byte-identical · **live 55/55, zero fixture residue**.

**Five mutations survived the first pass**, three of them because a guard is
duplicated read-side and write-side and a single mutation leaves the other
standing. Two test defects found by mutation and fixed: an assertion that looked
for the word `capability` in a `DELETE`, which the **table name** contains; and
a scripted double that routed `ts_cooperative_capability` to the offer branch,
quietly turning a non-delegable refusal into an ordinary default refusal.

**Next: nothing started.** The vendor foundation now exists; what it is *for* —
allocation — remains gated on the data P17-B is collecting.

---

## P17-B.2 — Morocco geography reference and the customer → region resolver (2026-08-14)

**Schema 24 / v1.14.0.** Two reference tables (`ts_geo_alias`, `ts_geo_postcode`),
seven additive nullable locality columns on `ts_allocation_opportunity`, a
deterministic resolver, a validated CLI importer, a read-only coverage report and
eleven diagnostics. **Both new tables are empty and no province, city, postcode or
alias was created.**

**The reference dataset does not exist here, so it was not invented.** The
repository was searched (§5): the twelve P2 regions are authoritative and
untouched; a prompt string in `landingpagecod` naming 20 cities is instruction
text for a language model, not a dataset; PrestaShop holds **0 states** for
Morocco. §33 applies — schema and resolver built, national data not populated,
exact import template shipped in `sql/geography/` (ADR-238).

**The larger blocker is upstream of the dataset, and it is measured.**
`quickorder/controllers/front/submit.php:487` writes `postcode = '00000'` on every
address its one-page checkout creates, and line 276 defaults the city to `-`.

| | all addresses | delivery addresses on orders |
|---|---|---|
| Moroccan | 853 | 602 |
| informative postcode | 37 (4.3%) | 3 (0.5%) |
| usable city name | 95 (11.1%) | 2 (0.3%) |
| **either — the ceiling on any resolver** | **99 (11.6%)** | **4 (0.7%)** |

A complete national dataset would resolve at most **0.7%** of the addresses
attached to orders. **INSUFFICIENT FOR ALLOCATION POLICY**, and the reason is the
address form rather than the reference.

**Fails closed everywhere.** Ambiguity resolves to nothing rather than the first
row (ADR-236); `00000` is refused at import, at the repository and by a diagnostic
(ADR-237); a non-Moroccan address is answered `unsupported_country` before any
lookup runs; no fuzzy match is ever authoritative, and the near-miss suggestion
lives in a method the resolution path does not call (§13). Cross-script
equivalence is an accepted alias — the module transliterates nowhere (ADR-235).

**A region is never stored without its provenance** (ADR-239): confidence class,
source and reason travel with it, and `LocalityResolution` has no constructor
that can produce one without the other. **Nothing is backfilled** (ADR-241).
**Facts only, never a ranking** (ADR-240).

**13 333 assertions / 0** (+340) · **315 files lint-clean** · **671 diagnostics /
the same 3 known warnings**, eleven added and all zero · migration idempotent
across three runs with **zero drift** across 71 facts, **0 rows created** ·
**live 58/58, zero fixture residue** · resolution **0.016 ms warm**, one
reference load per request.

**Two long-standing test defects found and restated.** The PII assertions at
topics 281 and 339 read `substr($sql, $start)` — from their table **to the end of
`install.sql`** — so every later table answered for them; `ts_geo_postcode` was
simply the first to declare a forbidden word. Bounded to their own statement, one
of them then revealed that `ts_cart_context` **has no `id_order` column** and
never did: the assertion "and so is the order" had been passing on a match three
thousand lines away for eighteen schema versions.

**Next: nothing started.** Two owner decisions gate any further geography work —
supply a province/city/postcode dataset, and decide whether the quickorder
address form should collect a locality at all.

## P17-B.2 — Morocco geography reference and the address → region resolver

**Schema 24 · module 1.14.0 · 2026-08-14 · PARTIAL by design.**

The bridge from a PrestaShop delivery address into the TWIZA region model now
exists and is proven. The **data it needs does not**, and P17-B.2 refused to
invent it (§33, ADR-238).

**Built.** `GeoNormaliser` (folds, never transliterates), `PostcodeFormat`
(well-formed ≠ informative), `LocalityConfidence` (eight classes, not a score),
`LocalityResolution` (immutable, reason-carrying), `CustomerLocalityResolver`
(read-only, fails closed), `GeoReferenceRepository`, `GeographyImporter` (§6
quality gates, dry-run by default), two CLI tools and two empty reference
tables. Seven nullable provenance columns on the observation.

**Not built.** No allocation engine, ranking, weight, quota or distance. No
coordinates, no geocoding, no runtime HTTP. No fuzzy authoritative match. No
customer-address write. No backfill. No national reference data.

**13 347 assertions / 0** (+354) · **322 files lint-clean** · **671 diagnostics
/ the same 3 known warnings**, eleven added and all zero · migration idempotent
across **five runs, zero drift** across 71 facts · **live 67/67, zero fixture
residue** · **19 mutations, 17 caught singly**; M16 and M19 survive alone
because the observer fail-safe is guaranteed twice, and the double mutation
removing both is caught. 323 files byte-identical after every run.

**The finding that matters more than the phase.** Measured read-only over real
data: of **602** delivery addresses on orders, **3** carry an informative
postcode and **2** a usable city — a **0.7% ceiling** on any resolver, because
`quickorder` writes `postcode = '00000'` and `city = '-'`. Across all 853
Moroccan addresses the ceiling is **11.6%**. Verdict: **INSUFFICIENT FOR
ALLOCATION POLICY**, and the dataset is the smaller half of the problem.

**Next: nothing started.** Two owner decisions gate progress — supply an
authoritative province/city/postcode dataset, and decide whether the checkout
should collect a postcode at all.

## QO-GEO-1 — reliable delivery geography at checkout

**quickorder 1.4.2 → 1.5.0 · twizasolidarity schema and version unchanged · 2026-08-14.**

P17-B.2 measured a **0.7% ceiling** on what any resolver could resolve and named
the cause: `quickorder` had no city field and no postcode field, and wrote `-`
and `00000` on every address it created. The owner authorised a narrow
correction to that capture path. This is it.

**Fixed.** The form collects a city (required) and a postcode (optional, never
invented). Server-side validation refuses placeholders and `00000` while
preserving the customer's own spelling and script. An empty postcode is stored
as the empty string, which is what PrestaShop itself means by absent.

**Also fixed, found while tracing the flow.** `createAddress()` called
`Address::update()` on an address orders already pointed at — rewriting the
recorded delivery address of every past order by that customer. **57 addresses
back more than one order, covering 156 of 602 orders; one backs 35.** A used
address is now retired and replaced, never edited.

**185 quickorder assertions / 0** (a new suite) · **13 354 twizasolidarity
assertions / 0** · **671 diagnostics / the same 3 known warnings** · **16
mutations, 16 caught**, 364 files byte-identical · zero TEST residue · no schema
change in either module.

**The TWIZA baseline moved deliberately** — two diagnostics fired when the
version changed, which is what they are for — and three test pins were restated
from a bare version literal to the contract properties they were standing in for.

**Result: INPUT QUALITY READY, not GEOGRAPHIC RESOLUTION READY.** 100% of
accepted submissions now carry a usable city and 0% carry a fabricated value.
Historical data is unchanged and is not claimed to improve.

**Next: nothing started.** The national geography dataset remains the open owner
decision from P17-B.2.

## GEO-DATA-1 — authoritative Morocco geography: assessed, not imported

**No schema change · no version change · 2026-08-14 · SOURCE APPROVAL REQUIRED.**

P17-B.2 stopped short of inventing a national dataset. This phase found a real
one, proved it imports cleanly, measured exactly what it would buy — and
stopped at the governance gate, because §7/§35 reserve source approval for the
owner.

**The source.** *Codes postaux des localités*, published by **Poste Maroc /
Barid Al-Maghrib** on **data.gov.ma**, Morocco's official open data portal,
under **ODbL**. Official publisher, official portal, documented licence.

**It maps cleanly.** 14 source labels → **12 of 12 governed regions**, 0
unmapped. **75 provinces** — exactly Morocco's 13 prefectures + 62 provinces.
1723 localities, 1724 postcode mappings, all unambiguous, **0 referential
orphans**, byte-identical across two runs.

**46 rows refused, none guessed.** `ERRACHIDIA` is labelled MA-08 on 45 rows and
MA-03 on one. A 45-to-1 majority is still a guess, so all 46 are refused and the
split is reported for the owner to settle at source.

**And here is the finding that matters.** Projected against real data, with the
resolver's own vocabulary:

| population | total | would resolve |
|---|---|---|
| all Moroccan addresses | 853 | 20 (**2.3%**) |
| **addresses used by orders** | **602** | **0 (0.0%)** |
| historical Quick Order addresses | 708 | 0 (0.0%) |
| QO-GEO-1-compliant addresses | 89 | 20 (**22.5%**) |

**Zero.** The file is a *rural and secondary locality* register: it carries no
`10000`, `20000`, `30000`, `40000`, `80000` or `90000`, and skips the `10` and
`20` prefixes entirely. This shop's orders are urban.

**13 424 twizasolidarity assertions / 0** (+70) · **185 quickorder / 0** ·
**671 diagnostics / the same 3 known warnings** · **live 73/73, zero residue** ·
**45 mutations re-run, 43 caught**, the two by-design survivors unchanged, 366
files byte-identical · **no production geography imported**.

**Next: the owner's decision on the source**, and a second resource for urban
postcodes. Allocation weighting remains unjustifiable on 0% order coverage.

## GEO-DATA-1B — the urban half, and the piece neither dataset has

**No schema change · no version change · no production import · 2026-08-14.**

**Source B found and validated:** *Codes postaux des quartiers*, same publisher
(Poste Maroc), same portal (data.gov.ma), same ODbL. 10 026 rows, 34 cities,
279 postcodes — **including every round urban code**: `10000` Rabat, `20000`
Casablanca, `30000` Fès, `40000` Marrakech, `80000` Agadir, `90000` Tanger.

**The round codes are official.** Each appears in Barid Al-Maghrib's own
register naming exactly one city. Not ecommerce folklore, not aliases —
canonical postal codes for those cities' central quartiers.

**And Source B carries no parent at all.** No region column, no province
column. Ten of its 34 cities — Rabat, Casablanca, Tanger, Agadir, Oujda among
them — have no parent in Source A either, because those prefectures have no
rural localities to appear there.

**Coverage, measured:**

| scenario | orders (602) | QO-GEO-1-compliant (89) |
|---|---|---|
| A only | 0.0% | 22.5% |
| **B only** | 0.0% | **0.0%** |
| A + B | 0.0% | 23.6% |
| **A + B + crosswalk** | 0.5% | **80.9%** |

**Eleven crosswalk rows are worth more than either dataset.** They take the
compliant population from 23.6% to 80.9% — +57 points — and they are the
smallest piece and the only one not yet sourced. Rabat alone is 47 of the
shop's usable city inputs and resolves under no scenario without them.

**Errachidia settled by independent evidence**: HCP and decree n° 2-15-40 place
it in Drâa-Tafilalet, and the 2011 edition plus the agency register both show
the disputed row under the pre-2015 postal region `MEKNES` — relabelling
residue, not a competing classification. All 46 rows stay refused; the
correction is decision D4.

**13 477 assertions / 0** (+107) · **185 quickorder / 0** · **344 files
lint-clean** · **671 diagnostics / the same 3 known warnings** · **12 mutations,
12 caught**, 366 files byte-identical · **no production geography written** —
all four tables still empty · fingerprints identical.

**Next: GEO-DATA-1C**, once the owner has answered seven decisions and an
authoritative city→province crosswalk exists.

## GEO-DATA-1B.1 — the unsourced crosswalk is now sourced

**No schema change · no version change · no production import · 2026-08-14.**

GEO-DATA-1B's ten-row crosswalk was an analytical device worth +57 points and
barred from production because nothing stood behind it. It now has two
independent authorities behind every row.

**Primary: HCP**, through its regional directorates' published composition of
each region, citing **décret n° 2-15-40 du 20 février 2015** (BO n° 6340).
**Corroborating: Barid Al-Maghrib's own agency register**, which carries a
province column. **They agree on all ten. No conflicts.**

Eight prefectures, two provinces — no province invented to hold a city. Two
spelling reconciliations recorded explicitly rather than folded: `MOHAMMADIA`
vs `MOHAMMEDIA`, `ELJADIDA` vs `EL JADIDA`.

**The sourced artefact reproduces the analytical projection exactly**:
QO-GEO-1-compliant coverage 23.6% → **80.9%**, all addresses 2.5% → 8.9%.

**Errachidia**: HCP and the decree confirm Drâa-Tafilalet, and the 2011 edition
plus the agency register both show the disputed row under the pre-2015 postal
region `MEKNES` — relabelling residue. Recorded as a proposal,
`errachidiaCorrectionApplies()` returns false, no transform reads it. It would
recover 46 rows and **+0.0% coverage** — the value is reference completeness.

**A citation correction**: GEO-DATA-1B cited the decree as n°2.15.10. It is
**n° 2-15-40**. Corrected in every file.

**13 618 assertions / 0** (+141) · **185 quickorder / 0** · **345 files
lint-clean** · **671 diagnostics / the same 3 known warnings** · **13 mutations,
13 caught**, 373 files byte-identical · **no production geography written** ·
fingerprints identical · observation `observe`.

**Next: GEO-DATA-1C**, gated only on owner decisions D1–D4 and D8.

## GEO-DATA-1C — the reference geography is live

**Schema 24 unchanged · module 1.14.0 unchanged · production import · 2026-08-14.**

The owner approved D1, D2, D3, D4 and D8. The composite is imported.

**12 regions (untouched) · 79 provinces and prefectures · 1 803 cities ·
2 025 postcode mappings · 0 aliases.** One transaction, validated from inside
it before commit, re-run twice with **zero semantic drift**.

**Coverage, measured rather than projected — and every projection reproduced
exactly:** all Moroccan addresses **8.9%**, order addresses **0.5%**,
historical Quick Order **0.8%**, **QO-GEO-1-compliant 80.9%**.

`Rabat + 10000`, `Casablanca + 20000`, `Salé + 11000`, `Kénitra + 14000`,
`Fès + 30000`, `Marrakech + 40000`, `Meknès + 50000`, `Agadir + 80000`,
`Tanger + 90000` — all `exact_postcode`, all the right region. Arabic still
resolves nothing, because no source supplies Arabic labels and nothing
transliterates.

**Two corrections made during the phase, both caught by verification:**

Ten postcodes where A and B name **different regions** were first kept with
A's region and only the city dropped. Precedence decides who wins a fact one
source can see — it does not make a contested region unambiguous. The mappings
are now removed entirely.

Five real prefectures — Agadir Ida-Outanane, Oujda-Angad, Skhirate-Témara,
Mohammedia, Inezgane-Aït Melloul — were stored as `province`, because Source A
does not distinguish the two and is processed first. Source C outranks A on
hierarchy and prefecture-vs-province is a hierarchy fact, so `area_type` is now
upgraded from C. **This phase's own import was reset and redone** to fix it.

**13 626 assertions / 0** · **185 quickorder / 0** · **347 files lint-clean** ·
**671 diagnostics / the same 3 known warnings** · **65/65 live checks** ·
**resolution 0.02 ms** on 3 919 reference rows · addresses, orders, Pilot 1,
memberships and observation all byte-identical · **observation still `observe`**.

**Next: nothing started.** Locality is now knowable for 80.9% of clean inputs.
Whether it should *matter* to allocation is a separate decision.

## GEO-DATA-1C — the approved composite is live in production

**Schema 24 unchanged · module 1.14.0 unchanged · 2026-08-14.**

The first production geography import. Owner approvals D1–D4 and D8 explicit.

**Imported, in one transaction:** 79 provinces and prefectures, 1803 cities,
2025 postcode mappings. **12 regions unchanged.** 0 refused, 0 orphans, 0
aliases. Re-run four more times: zero semantic drift.

**Errachidia recovered** — D4 applied, 46 rows, MA-08, with HCP and décret
n° 2-15-40 behind it. Still not a majority rule: `appliesTo()` matches source
AND province, so no other contradiction gains anything.

**Two decisions the first draft got wrong**, both found by verification:

- Where A and B disagree about a postcode's **region**, the mapping is now
  removed entirely. Keeping A's region because A outranks B confused precedence
  with certainty. Ten codes dropped and named.
- Where the crosswalk says **prefecture** and Source A said province, the
  crosswalk wins. A cannot tell the two apart and is processed first, so five
  real prefectures were stored as provinces. Silence is not a claim.

**Coverage, actual against live data — every projection reproduced exactly:**

| population | before | after |
|---|---|---|
| all Moroccan addresses (853) | 0.0% | **8.9%** |
| addresses used by orders (602) | 0.0% | **0.5%** |
| historical Quick Order (708) | 0.0% | **0.8%** |
| **QO-GEO-1-compliant (89)** | 0.0% | **80.9%** |

**13 649 assertions / 0** (+31) · **185 quickorder / 0** · **347 files
lint-clean** · **671 diagnostics / the same 3 known warnings** · **live 65/65** ·
mutations: **9 new caught**, plus 17/19 P17-B.2, 16/16 QO-GEO-1, 9/10
GEO-DATA-1B re-run · resolution **0.0005–0.0224 ms**.

**Nothing else moved.** `ps_address` and orders byte-identical, seller
geography untouched, P17-B still `observe` with no backfill, quickorder 1.5.0.

**Next: still not P17-D.** Locality is now knowable for 80.9% of clean inputs
and 0.5% of historical orders. Whether it *should* weigh in allocation is a
separate decision, and the honest input to it is how much clean demand
accumulates from here.

---

## P17-B.1 — order outcome mapping & attribution foundation ✅

**Schema 25 · module 1.15.0 · one table, created empty.**

Raw outcome facts and explicit attribution, kept on **separate axes**: an order
status says what happened and never says who caused it. 31 real order states
governed by id, 2549 history events read.

| Confidence | States | Events | Orders |
|---|---|---|---|
| SAFE | 17 | 2296 (90.1%) | **354 fully settled (58.8%)** |
| REVIEW_REQUIRED | 8 | 253 (9.9%) | **248 touched (41.2%)** |
| UNKNOWN | 6 | 0 | — |

**No order can carry seller attribution**, and that is the correct answer: the
two schema paths from an order to a seller are empty, one of them reaches a
platform warehouse with no owner column, and the other points at a table that
does not exist. Three independent conditions guard it, and the mapping never
proposes `seller` at any confidence.

**14 291 assertions / 0** (+642) · **684 diagnostics / the same 3 known
warnings** · **16/16 applicable mutations caught** (2 first-pass survivors, both
real defects, both fixed) · harness self-test **9/9** including SIGTERM
mid-run · FR + AR both at **1541 units**.

**Nothing else moved.** Orders, order history and order states byte-identical.
Geography untouched. Observation still `observe`. Nothing backfilled.

**Next: still not P17-D.** Eight owner decisions covering 248 orders stand
between this and any reliability figure. Until they are settled the honest
value is `undetermined`, and a score built on it would be a score built on a
guess.

---

## P17-B.1A — approved outcome mapping activation ✅

**Map `p17b1-outcome-map-1.0.0` → `p17b1a-outcome-map-1.1.0`. Schema 25 and
module 1.15.0 unchanged — the governance change is carried by the map version,
which is what every observation persists.**

Seven owner-approved outcomes activated; the eighth **refused** and its
`PAYMENT_COLLECTED` claim withdrawn. Orders touching an unsettled state:
**248 (41.2%) → 58 (9.6%)**, all of them state 30.

Outcome confidence and attribution evidence are now **separate axes** (ADR-245).
Seven outcomes became settled; six of them still name nobody, and the second
field is what keeps those two facts apart. `MappingConfidence::mayNameAParty()`
was removed so the conflation cannot return.

| | states | events | orders |
|---|---|---|---|
| SAFE outcome | 24 | 2491 (97.7%) | **544 settled (90.4%)** |
| REVIEW_REQUIRED | 1 | 58 (2.3%) | **58 (9.6%)** |
| UNKNOWN | 6 | 0 | — |

**14 727 assertions / 0** (+445) · **692 diagnostics / 0 errors** (21 outcome
checks) · **16/16 mutations caught** · live verification with **zero fingerprint
drift** across seventeen tables · FR + AR both at **1553 units**.

**Nothing was backfilled.** The outcome log still holds 0 rows.

**Next: still not P17-D.** 142 orders across states 17 and 22 will keep an
undetermined party for ever, because this store records cancellation reasons
nowhere. The next problem is capturing OUTCOME, REASON, PARTY, EVIDENCE, ACTOR
and TIMESTAMP as six separate facts — and defining the smallest taxonomy that
fits the real workflow, not one proposed in advance.

---

## Reconstructed entries — P17-B.1R … GEO-2C (backfilled 2026-08-27)

**These sixteen phases closed without a roadmap entry.** The index stopped
being a reliable table of contents around 2026-08-14 and was reconstructed by
audit on 2026-08-27.

**Dates below are git-established** — the date each phase document was first
committed — not reconstructed from prose. Where a date could not be
established it says UNKNOWN rather than guessing. The entries are deliberately
compact: each phase's own document is the record, and this index exists to make
them findable.

| Phase | Purpose | Doc first committed | Document |
|---|---|---|---|
| **P17-B.1R** | Cancellation reason capture — six facts kept separate: outcome, reason, party, evidence, actor, timestamp | 2026-08-15 | [P17B1R](P17B1R_CANCELLATION_REASON_CAPTURE.md) |
| **P17-B.1RU** | Operator capture surface for those reasons | 2026-08-15 | [P17B1RU](P17B1RU_OPERATOR_CAPTURE.md) |
| **P17-D0** | Seller assignment foundation — `ts_order_line_assignment`, the record of who was chosen | 2026-08-15 | [P17D0](P17D0_SELLER_ASSIGNMENT_FOUNDATION.md) |
| **P17-D1** | Seller performance facts — 38 governed facts, 11 refused for want of an evidence path | 2026-08-15 | [P17D1](P17D1_SELLER_PERFORMANCE_FACTS.md) |
| **P17-D2** | Assignment snapshot — what the offer said when the assignment was accepted | 2026-08-15 | [P17D2](P17D2_ASSIGNMENT_SNAPSHOT.md) |
| **P17-D2.1** | Lead-time semantics — a declared promise is not a measured duration | 2026-08-15 | [P17D21](P17D21_LEAD_TIME_SEMANTICS.md) |
| **P17-D3** | Fulfilment attribution — a fulfilment row names an order, a reservation and a sales point, never a cooperative | 2026-08-16 | [P17D3](P17D3_FULFILMENT_ATTRIBUTION.md) |
| **P17-D4** | Fulfilment execution — proved no cooperative-facing fulfilment action exists | 2026-08-16 | [P17D4](P17D4_FULFILMENT_EXECUTION.md) |
| **P17-D5** | Inventory ownership, location, channel and fulfilment-mode governance; 5 facts, 6 integrity checks | 2026-08-16 | [P17D5](P17D5_INVENTORY_GOVERNANCE.md) |
| **P17-D5.0** | Module-shop enablement recovery — `active=1` with zero `module_shop` rows | 2026-08-17 | [P17D50](P17D50_MODULE_SHOP_ENABLEMENT.md) |
| **P17-D6** | Sales-point authorization — the operator is an **employee** (answers D-A) | 2026-08-17 | [P17D6](P17D6_SALES_POINT_AUTHORIZATION.md) |
| **P17-D6.1** | Fulfilment execution mode declared on the offer, snapshotted on the assignment (answers D-B, D-C) | 2026-08-17 | [P17D61](P17D61_FULFILMENT_EXECUTION_MODE.md) |
| **P17-D7** | Cooperative dispatch, TWIZA reception and stock-transfer governance (answers D-F) | 2026-08-20 | [P17D7](P17D7_COOPERATIVE_DISPATCH.md) |
| **P17-D7.1** | Dispatch portal activation — and the CSRF token that had never been assigned, leaving every SSP write form inert since it shipped | 2026-08-20 | [P17D71](P17D71_COOPERATIVE_DISPATCH_PORTAL.md) |
| **P17-D8** | Cooperative inventory visibility and replenishment-demand foundation | 2026-08-21 | [P17D8](P17D8_COOPERATIVE_INVENTORY_AND_REPLENISHMENT_DEMAND.md) |
| **P17-D8.1** | Online sellable quantity **derived**, never stored (answers D-H) | 2026-08-21 | [P17D81](P17D81_ONLINE_SELLABLE_QUANTITY.md) |

**P17-D8.2** (controlled operational activation) and **P17-D8.3** (dispatch role
governance, ADR-267/268) closed as appendices inside the P17-D8 document rather
than as separate files, and both remain **BLOCKED_OPERATION**: the code is
complete and the outstanding evidence is a genuine dispatch and a genuine
reception. Neither needs another development phase.

**GEO-2C** had no entry either; one is added with the GEO-2 phases below.

**Why these were not written earlier, and why they are written now.** A prior
audit recorded the gap and declined to fill it, on the grounds that summarising
a summary would date it wrongly. The 2026-08-27 audit removed that objection by
establishing every date from git rather than from prose. The judgement was
right and the constraint is now satisfied.

---
## P17-E0 — Solidarity allocation policy V1: feature governance ✅ (2026-08-21)

**The vocabulary a V1 allocation policy may read, and the gate that decides —
`AllocationFeature`, `FeatureAdmissibility`, `SolidarityAllocationPolicyV1`.**

The measurement that governed the phase: of **33 published seller facts for the
only cooperative, exactly ONE carries a value** — `seller_region_known` — and it
is a geographic identifier. 24 have an evidence path and no observations; **8
have no path at all, and every one of those eight is a performance or reputation
fact.**

So V1 **cannot rank on execution, acceptance, dispatch speed, delivery speed,
seller fault or rating**. That is the finding, not a gap: the `accepted` /
`declined` / `fulfilled` assignment states have no writer anywhere, a fulfilment
row names an order, a reservation and a sales point but **never a cooperative**,
and the store's review systems rate PRODUCTS.

17 features registered — **10 usable, 7 refused**. A registry entry names its
governed fact and carries **no verdict of its own**; a test asserts the ABSENCE
of `admissible`, `verdict` and `refused` keys, because the moment one can be set
by hand the gate is decorative. Three verdicts, not two: the middle one —
absence that means UNKNOWN — **abstains** rather than being scored zero, and
abstention never removes a cooperative from candidacy.

No weights. `hasWeights()` returns false so a reader knows they are absent by
decision rather than oversight.

**17 226 → 17 371 assertions / 0** · **798 diagnostics / 0 errors** · **12
mutations, 12 as required** · zero residue. ADR-269, ADR-270, ADR-271.

## P17-E1 — Solidarity V1 offline fairness simulation ✅ (2026-08-21)

**Six lexicographic stages, 25 deterministic scenarios, 6 baselines — and the
measurements that do not flatter the design.**

`expected_shortfall` recommended for the fairness deficit: stated in assignments
owed, never divides by zero, and gives a no-exposure cooperative exactly zero.
Its measured limit is documented rather than patched — at bootstrap the pool
rate is 0 and every deficit is 0, which is why cold start is a separate stage.

**The findings that matter, including the awkward ones:**

- **On a uniform world V1 is metric-for-metric identical to round robin**
  (gini 0, starvation 9, repeat 0), and identical to the plain
  normalised-deficit baseline in *every* scenario tested. Its value lives
  entirely in the exposure-normalised deficit.
- **The cold-start threshold was inert at every value swept** (1, 2, 3, 5, 10).
- **Raw Gini penalises exposure-normalised fairness**, and a lower Gini can
  simply mean an existing injustice was ignored.
- **Locality-first** buys up to +75 points of same-city selection, doubles
  inequality, and makes **withholding your address decisively profitable**
  (10 / 10 / 0 against an honest remote seller).
- **A rolling fairness window does not soften the rule, it switches it off** —
  every window from 10 to 100 erased an inherited imbalance completely.

**21 011 assertions / 0** · **808 diagnostics / 0 errors** · **18 mutations, all
caught** (three first-pass survivors, each a real hole) · zero residue.
ADR-272, ADR-273, ADR-274.

Owner decisions E1–E8 returned with quantified recommendations. **Not
activated:** `TS_ALLOCATION_SHADOW_POLICIES` remains 0.

## GEO-2A / 2F — "nearest region" without a single coordinate ✅ (2026-08-23)

**Owner direction: proximity means "same region, or the nearest region".**

Measured first: `ts_geo_region` carries **no coordinates at all**, and **0 of
the 1 803 reference cities** carry any either. A distance model would have had
to begin by inventing twelve numbers.

`RegionAdjacency` needs none. "Do these two regions share a border?" is a
discrete administrative fact somebody can check on a map, and the full ordering
is derived from it by breadth-first search as **borders crossed**. It is also
the better answer: a centroid would rank Dakhla-Oued Ed-Dahab as close to
Souss-Massa because the desert between them is empty.

**The map is NOT sourced.** `isSourced()` returns false, `VERSION` carries
`UNSOURCED`, and a test proves no application or controller code consumes it —
so `LocalityLadder::rank()` returns today exactly what it always returned.

`GEO-2F` graded the ladder. The first implementation had a real collision:
`SAME_REGION` was 1, so one border computed to 0 — already `KNOWN_DIFFERENT` —
and **a neighbouring region came out identical to one nobody could measure**,
precisely the distinction the feature exists to draw. Tiers are now spaced by
100 so graded distances occupy 99…88, and a test asserts they can never
coincide again.

**11 mutations, all caught.** ADR pending on sourcing.

## GEO-2B — incomplete geography costs precision, never eligibility ✅ (2026-08-23)

**The brief was "require cooperatives to declare province and city". Measured,
making the columns mandatory is both unnecessary and harmful.**

`CooperativeValidator` **already** enforces the full hierarchy when the fields
are supplied. `LocalityLadder` **already** abstains per level. Nothing is
unguarded and nothing is broken — the values are simply absent. Making them
mandatory would block the next save of every existing cooperative, including
saves with nothing to do with geography.

`SellerLocalityCompleteness` measures and reports instead. Two severities,
because they are two different situations:

| check | severity | why |
|---|---|---|
| `seller_locality_below_region` | **warning** | an unfinished profile — the cooperative has done nothing wrong |
| `seller_locality_hierarchy_gap` | **error** | a city with no province: nobody chose it and nobody can see it |

A city without a province is **not** city precision — the ladder walks
city → province → region, so a hole in the middle means the seller is compared
more finely than its own record supports.

**9 mutations: 7 caught, 2 survived and exposed a test that could not fire** —
it read severity from `runAll()`, which returns empty against the stub database,
so it skipped both keys and asserted nothing. Re-asserted from source; both
re-caught.

**21 258 assertions / 0** · **810 diagnostics / 0 errors / 6 warnings** (the
sixth is `PILOT-001` itself, correctly).

**Both items that were open here have since closed.** The twelve-region
adjacency was confirmed by the owner on 2026-08-23 — `isSourced()` now returns
true, `SOURCE` records who confirmed it and when, and graded proximity is live.
`PILOT-001` received a **declared pilot location** the same day (Casablanca,
province 106, city 2299), recorded as pilot data rather than as a discovered
fact: it is a fixture with no ICE, no registration number and no address.

**No real cooperative has any geography below region.**

## GEO-2C — products from your region, from the address they already gave ✅ (2026-08-23)

**Proximity ORDERS and never filters.** A customer in Dakhla must still be able
to buy from a cooperative in Casablanca; hiding distant products would turn a
merchandising hint into a commercial boundary nobody drew. Verified across seven
address cases — Casablanca, Rabat, Marrakech, Dakhla, a placeholder city, an
unsupported country and no address at all — and **the offer count is identical
in every one**.

The customer's region comes from their **saved delivery address** through the
existing resolver: 1 421 of 1 815 customers have one, and every one of the 1 526
addresses carries a usable city. Best coverage, highest accuracy, no consent
cost, no new technology. Browser geolocation and IP lookup were both measured
and rejected — the prompt is declined by most people and would yield a position
this module cannot compare to anything, and Moroccan IP allocation resolves most
addresses to Casablanca or Rabat regardless of where the person is.

Deliberately **smaller** than `LocalityLadder` rather than similar to it: the
ladder lives in `Simulation\V1`, which the P17-C firewall forbids production
code from naming, and duplicating its logic would guarantee the two drift. This
answers a merchandising question at region level and shares the one thing that
must not diverge — `RegionAdjacency`.

`Domain/Geography/OfferProximity` · `Infrastructure/Persistence/PublishableOfferRepository`
· `Application/Discovery/NearbyOffersView` · tests 856–858 · 9 mutations
(1 survivor fixed).

**Status: PARTIAL — the read model is complete; no storefront surface exists.**
The remaining work is a controller and template, which is an owner decision
about a customer-facing surface, not an engineering gap. With one cooperative
it would display one product.

### GEO-2B follow-up — PILOT-001 given a DECLARED pilot location (2026-08-23)

**These are pilot data, deliberately declared. They are not a discovered fact
about a real cooperative, and nothing should later read them as one.**

`PILOT-001` is a fixture, and the evidence is unambiguous: `legal_name` is
literally *"Coopérative Pilote TWIZA"*, and `ice`, `registration_number`,
`tax_identifier`, `address_line1`, `postal_code`, `phone` and `email` are all
NULL. An **ICE is legally mandatory** for a registered Moroccan cooperative.
Its sales point `PILOT-SP-001` carries no city either, and the shop's own
configuration has no address to derive one from.

So it had no province and no city **because it is not in a place**. Filling
them in from any inference would have been fabrication — which is exactly what
`SellerLocalityCompleteness::mayInferFromAddress()` returns false to prevent,
and why `latitude`/`longitude` are governance-owned.

The owner therefore DECLARED one, so the locality feature could be exercised
end to end before a second cooperative exists:

| | |
|---|---|
| region | 6 — Casablanca-Settat *(unchanged)* |
| province | **106 — Casablanca** |
| city | **2299 — Casablanca** |

Run through `CooperativeValidator` before writing: **zero errors of any kind**,
hierarchy coherent (province 106 → region 6, city 2299 → region 6 and province
106). Backed up first. Two columns on one row; `ice`, `registration_number`,
`tax_identifier`, `address_line1`, `status` and `active` all untouched, and the
`WHERE` clause pinned `id_ts_geo_region = 6` so the region could not move.

**Effect, measured:**

```
precision  region → city          finest  LOCALITY_SAME_CITY
seller_locality_below_region      1 → 0    (810 checks · 0 errors · 5 warnings)
```

| customer | ladder answers |
|---|---|
| in Casablanca | `LOCALITY_SAME_CITY` |
| elsewhere in Casablanca-Settat | `LOCALITY_SAME_REGION` |
| in Marrakech-Safi | `LOCALITY_KNOWN_DIFFERENT` |
| city unknown | `LOCALITY_SAME_REGION` — abstains at city, compares at region |

That last row is owner decision E-D working: an unresolved customer city costs
precision and nothing else.

**What this does NOT mean.** The warning going quiet is not evidence that the
marketplace has usable seller geography — it has one declared fixture. The
first real cooperative supplies its own location, from its own record.

---

## Tax responsibility — closed (2026-08-27, owner decision)

**ADR-275.** Product taxation is governed entirely by native PrestaShop. This
module consumes the financial truth PrestaShop stores; it is not the authority
that creates it.

**Catalogue tax configuration blocks nothing on the allocation roadmap** —
not P17-E2, P17-E3, ENV-1, P17-E4, P17-E5, nor milestones M2, M3 or M4. The
remaining-engineering counts are unchanged at **2 / 4 / 5**, because tax never
appeared in the dependency graph that produced them.

**The 2026-08-13 entry above is left exactly as written.** It recorded a
settlement gate as it was understood that day — *"Blocked by ADR-017: 65
products currently sit on a US demo tax group"* — and this project does not
rewrite history. This paragraph is the correction. Two things changed: the
measurement (the catalogue is now **910 active products, 887 with no tax rule
group, 23 on `US-DC Rate (6%)`**) and, more importantly, the classification.
Whether a merchant's products carry a tax rule group is a PrestaShop catalogue
decision belonging to the merchant and their accountant.

**The module already complied**, which is why this entry ratifies rather than
changes: `TaxCalculator`, `TaxManager` and `getTaxes` appear in zero files;
`Domain/Availability`, `Domain/Policy` and `Simulation/V1` contain zero tax
references; `id_tax_rules_group` sits in `OfferRevisionValidator`'s
forbidden-fields list; and both tax diagnostics are non-blocking warnings.

One distinction is kept: a genuinely invalid financial state on an **actual
order** may still be treated as an operational issue if discovered later. The
**catalogue** question is closed.
## P17-E2 — Candidate materialisation & production fact loading ✅ (2026-08-27)

**The read-only bridge from real marketplace data to the governed Solidarity V1
input. It decides nothing.**

Most of it was reuse: `discoverCandidates()` for offer-grain discovery,
`OfferSupplyEligibility` for the canonical rule, `SellerFactService` for
governed facts, `sellableByPoint()` for stock, `ts_allocation_opportunity` for
identity. **Only the READ half of the observer is called** — writing candidate
rows would inflate the exposure denominator the loader is about to read.

**Two existing guards rejected the first draft, and both were right.** It ran
its own SQL against `ts_order_line_assignment` — nothing under
`Application/Allocation` may name that table, and `SellerFactService` already
published those facts. And it could not use the policy's own input types,
because the P17-C firewall forbids production code from naming the laboratory
(ADR-278).

**One deliberate divergence:** hard eligibility uses `sellableByPoint()`
(P17-D8.1), not the observer's older movement sum, which predates it and does
not subtract held reservations. Best single offer, never the sum across sales
points — summing would silently answer open owner decision D-D.

Fairness identity is the **cooperative**: ten equivalent offers collapse to one
candidate, before any comparison, and a test asserts no policy stage reads the
offer count.

**7 natural opportunities → all ZERO candidates**, correctly, because the
ordered products are not the offered one. The 1-candidate case is exercised
against real production facts. N is synthetic only, labelled as such, until
ONBOARD-1.

An N+1 was measured (4.4 ms/candidate, 4.1 s for a thousand) and batched to
2 386 ms. Still linear at ~2.4 ms/candidate — adequate for an offline pass,
reported rather than optimised further.

**21 518 assertions / 0** · **810 diagnostics / 0 errors** · **10 mutations,
all caught** (one survivor exposed that every test injected stock and none
exercised the production loader) · **zero production writes** · schema, version
and modes unchanged · policy identity `solidarity-v1-offline-1/1743361d8a95`
unchanged.

[P17E2_CANDIDATE_MATERIALISATION.md](../../twizaallocation/docs/P17E2_CANDIDATE_MATERIALISATION.md) ·
ADR-278.

## P17-E3 — Shadow policy runner & natural observation ✅ (2026-09-03)

**"If Solidarity V1 had been allowed to decide this, what would it have done?"
— answered for real opportunities, without changing what happened.**

Almost all persistence already existed: `ts_allocation_shadow`, `addShadow()`,
and a **UNIQUE key on (opportunity, policy_id)** making idempotency the
schema's rather than a read-then-write race. **No migration.**

`TS_ALLOCATION_SHADOW_POLICIES` stays at `0` — it gates AUTOMATIC evaluation
and E3 adds no hook. A replay is a deliberate operator action behind `--write`
on a CLI-only command, rather than a second switch meaning the same thing.

**Natural replay: 7 opportunities → 7 `no_eligible_candidate`, 0 competitive.**
Second run wrote 0. `ts_allocation_shadow` 0 → 7 was the *only* table that
changed.

**Two defects found by running rather than reading.** PHP's `+` array union
keeps the left key, so every winner was being discarded — `NULL` would have
gone into every competitive row. And `cli/allocation-shadow.php` calls
`recordShadow()`, a method that never existed; its write path had never
executed, which is why the table held zero rows.

**21 582 assertions / 0** · **816 diagnostics / 0 errors / 6 warnings** (the
sixth is the latent CLI defect, now caught by a check) · **9 mutations, all
caught** · policy identity unchanged.

**Technically shadow-ready, not yet naturally calibrated** — zero competitive
decisions have ever occurred.

[P17E3_SHADOW_POLICY_RUNNER.md](../../twizaallocation/docs/P17E3_SHADOW_POLICY_RUNNER.md)

## P17-E4 — Governed operational allocator ✅ (2026-09-04)

**The first phase in which a solidarity policy decision becomes authoritative.**
Module 1.21.0 → 1.22.0, schema 31 → 32.

Environment: **DEVELOPMENT — owner confirmed.** ENV-1 waived as a separate
phase by owner declaration, and not reopened.

**What moved before anything could be built.** `SolidarityV1Policy` and seven
pure collaborators were promoted out of `Simulation\V1` into
`Domain\Policy\V1` (ADR-279). The guard inside `choose()` refused to run
outside the CLI, and the P17-C firewall forbids production code from naming
`Simulation\` at all. The approved policy stopped being laboratory code
rather than the firewall gaining a hole at the point it matters most. The
frozen identity survived the move unchanged:
`solidarity-v1-offline-1/1743361d8a95`.

**What was built.** `OperationalAllocationService` orchestrates and ranks
nothing: gate → policy-identity check → opportunity → P17-B outcome gate →
bounded retry over `{fresh E2 snapshot → frozen V1 policy → transaction →
scarcity → revalidation → assignment → provenance → commit}`. Two locks
(`TS_ALLOCATION_OPERATIONAL_ENABLED`, `TS_ALLOCATION_OPERATIONAL_PILOT`),
both installed closed, and an empty scope admits nobody.
`ts_allocation_decision` records what the assignment row deliberately cannot:
which approved policy decided, on what snapshot, and whether anybody was
passed over. It records refusals too.

**The defect found by measuring.** Two order lines released together against
one unit of stock both committed — sellable is not the same as uncommitted,
because allocation creates no stock movement. Fixed by subtracting active
assignments from governed sellable under a `FOR UPDATE` row lock (ADR-280).
Removing that lock was mutated and caught: four of six races double-allocated.

**Proven live:** two OS processes on one line → exactly one assignment; every
application check bypassed → the unique index still refuses; a withdrawn
winner → refused, and the *fresh* snapshot re-decided (`SOLE_CANDIDATE`, not a
promoted runner-up); failure after the insert → assignment rolled away, three
refusals kept, fairness history unchanged; undeclared execution mode →
refused, never assumed; a manual assignment → untouched.

**Mutations:** 25 run, 23 caught. The two survivors are redundant
active-assignment checks sitting above an index proven sufficient on its own.

**Performance:** 13.4 ms at 1 candidate, 48.1 at 10, 382 at 100 — 82% of it
E2 fact loading, 3.45 ms of it the policy.

**Not done, deliberately:** no checkout integration, no stock movement, no
settlement, no tax, no rollout. `direct_cooperative` carries no capacity
guarantee and the missing commitment ledger is recorded (ADR-281) rather than
guessed at.

**Natural calibration remains INSUFFICIENT.** Everything competitive here is
synthetic; it proves the engineering and nothing about real Moroccan demand.

## P17-E5 — Rollout governance & module engineering closure ✅ (2026-09-04)

**The final planned engineering phase.** Module 1.22.0, schema 32 — no schema
change; the one new configuration key is absent-safe by design.

Environment: **DEVELOPMENT — owner confirmed.** ENV-1 remains waived.

**What was added, and nothing more.** A third rollout lock: which fulfilment
execution modes the allocator may commit, defaulting to `twiza_stock` — the
only mode P17-E4 proved end to end (ADR-283). `RolloutControlService`, which
makes every change require an identified active employee, canonicalises
values, refuses malformed input rather than storing it, and logs the old value
beside the new one at warning level. `OperationalHealthRepository`, read-only,
reporting opportunities in three buckets, decisions with committed separated
from refused, competitive separated from non-competitive, per-cooperative
exposure and shortfall, and shadow versus operational (ADR-284). One CLI,
`allocation-health.php`, which reads freely and requires an employee for every
change.

**No percentage bucketing, no rollout state machine, no dashboard.** Explicit
scope was sufficient; rollout state is derived from the switches on every read
so it cannot drift from what it describes.

**The number that lied.** Calibration first reported SUFFICIENT because a test
had left two synthetic cooperatives behind. Development fixtures produce
exactly the shape it was counting. Natural calibration now excludes fixture
cooperatives and reports natural and synthetic separately — a module that
reports fairness achieved on the strength of its own test data is worse than
one that reports nothing.

**Proven live:** switch OFF assigns nobody · ON but out of scope assigns
nobody · ON and in scope commits exactly one · repeating is idempotent · the
kill switch preserves the assignment and its decision row while refusing the
next opportunity · a `twiza_stock` offer is refused when rollout allows only
`direct_cooperative` · reading the full health report changes not one row
across seven tables · a deactivated employee cannot change anything · a
drifted policy cannot allocate · reset restores the installed default.

**Mutations:** 15 run, 14 caught. Meaningful authority/scope/kill-switch
survivors: **0**. The competitive-split mutation survived twice because the
assertions were self-consistent with the error they hunted; a sole-candidate
commit now makes the two buckets differ.

**Tooling:** nine load-bearing harnesses moved into `tests/harness/` (ADR-285)
— in the repository, under a path every structural guard excludes by
architecture rather than exemption.

---

# MODULE ENGINEERING COMPLETE — the PLANNED roadmap

The planned roadmap is finished. There is no P17-E6, no M5 and no hardening
phase.

**Read the section below before quoting this one.** What closed on
2026-09-04 was everything that had been planned. Eleven days later the
owner asked for something that had never been on it, and 42 007 lines
followed. « Engineering complete » is true of the plan and false of the
module.

At close the allocator is **OFF**, rollout is **not globally enabled**, and
natural calibration remains **INSUFFICIENT** — all three expected. The
software can be complete before enough real-world observation exists to
justify switching it on.

Remaining work is operational (register the backup cron, run a first narrow
pilot), business/data maturity (ONBOARD-1 — a second genuine cooperative), or
optional future enhancement (`direct_cooperative` capacity governance, richer
dashboards). **Software blockers: 0.**

---

# POS-CASH and POS-TERMINAL — unplanned, and shipped ✅ (2026-09-11 → 2026-09-20)

**Status: the counter and the terminal are built. T8 waits on hardware.**

Nothing here was on the roadmap. The owner asked for a point of sale a
cashier stands at, and then for it to look like one: a touch screen, product
tiles with photographs, a basket pinned to one side, a thermal printer and a
cash drawer.

Measured against the close of P17-E5: **168 files, +42 007 / −1 423 lines**.
Module **1.31.0**, schema **38**, **16** admin tabs, **23 867** assertions,
**845** integrity checks at **0 errors**.

## What came first: the counter (POS-CASH)

A back-office counter that sells one line to a customer standing there, with
the seven-step sale — order, reserve, attach, bind, plan, hand over, and only
then the drawer. Then the till: sessions, a Z report that will not flatter
itself, mixed tenders, change, a receipt printing the tax rate as it stood on
the day, an authorized discount with no ceiling, and a counter return that
opens a P13 case and moves no money.

Seven owner decisions were taken during it and are recorded in
`POS_CASH_1_STUDY.md` §8.

## Then the terminal, in eight phases

| # | Phase | State |
|---|---|---|
| T1 | The shell: full-screen bare render, RTL layout | **built** |
| T2 | The product grid with images, from this showroom's shelf | **built** |
| T3 | The basket pane, with touch quantity controls | **built** |
| T4 | The tender pad, and a sale completed without a reload | **built** |
| T5 | The isolated print port, and the receipt through it | **built** |
| T6 | The regional and national grids, browse-only | **built** |
| T7 | Pickup orders through `STORE_PICKUP`, placed and collected | **built** |
| T8 | The local agent: ESC/POS printing and the drawer kick | **module half built; hardware untested** |

Three decisions shaped them — build the interface first and buy hardware
later (D-T1), show and sell for collection later (D-T2), a standalone
full-screen page (D-T3) — and two more came out of measuring T7: order only
what physically exists (D-T4), and take the money on collection (D-T5).

Full detail, including what each phase deliberately does not do, is in
`POS_TERMINAL_STUDY.md` §6a–6e.

## Two things the lifecycle had been waiting for

`STORE_PICKUP` and `ConsumptionTransition::PICKUP` had been declared, mapped
and integrity-checked since P10, and **nothing had ever created one**. T7 is
the first caller. The same was true of the fulfilment planner reading the
context's delivery mode: the machinery was right and unused.

## What this work is NOT

**It does not move goods between showrooms.** A pickup order holds stock in
one and the customer collects in another, and ADR-060 refuses to write that
transfer because the goods are on a lorry belonging to neither. The manager's
screen says `SHOWROOM-MRK-01 → SHOWROOM-CAS-01` and moves nothing. A real
inter-showroom transfer needs goods-in-transit, a source column, shipment
items keyed by batch rather than offer, and receiving that MOVES a batch
instead of minting one — a schema and model change, on the shelf with D-3.

**It does not print.** No ESC/POS byte has reached a printer, and the Arabic
shaping is the thing to test before committing to a model: ESC/POS text mode
cannot render it at all, which is why the agent is handed a URL and returns a
raster.

## Still open, and none of it is software

- **D-3** — six operations, one boolean per (employee, point). Separating
  them is a change to the authorization model, and nobody has asked.
- **The VAT rate.** 972 products at 0%, deliberate and temporary. Receipts
  print the rate that applied on the day, so the switch is safe whenever it
  comes.
- **`TillPolicy::sessionIsMandatory()`** — false. It becomes one line and a
  test when the Z report's uncounted list stays empty for a month at one
  showroom.
- **Inter-showroom logistics**, above.
- **A record of customer interest** in what no showroom holds — half of D-T4.

**Software blockers: 0. Hardware blockers: 1 — a printer and a drawer.**

---

# The menu — three doors ✅ (2026-09-24, modules 1.32.0 → 1.34.0)

The owner said the project had begun to feel lost and named the menu among
the reasons. Sixteen tabs listed flat, in the order they happened to be
built — and the list was never the truth: a cashier opens ONE screen, a
showroom manager five, the owner six.

**المعرض** (7) · **التعاونيات** (5) · **الإعداد** (3).

PrestaShop renders three levels natively, so the groups are the menu's own
shape; they carry no controller, as the core's own `AdminParent*` tabs do
not. No schema change, no permission change, no data touched — 76
authorization roles across 19 tab rows after it, all granted.

Two placements were wrong and the owner corrected both, one line and one
migration each: « نتائج الطلبات » is a showroom's day and not its setup,
and « الاستلامات » is an office act and not a counter one.

**And the declaration order turned out to be a mirror, not a cause.**
`tabs()` governs creation — a parent before its children — while
PrestaShop assigns `position` by arrival, so a moved tab renders last
whatever the table says. Position management was deliberately not added.
