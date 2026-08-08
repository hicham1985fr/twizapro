# Architecture Baseline — as observed 2026-07-31

All facts below were read from the live installation. Nothing was modified.

---

## 1. Platform

| Item | Value |
| --- | --- |
| Store root | `/home/u811419378/domains/twiza.pro/public_html` |
| PrestaShop | **8.2.0** (`src/Core/Version.php:35`) |
| PHP (CLI) | **8.1.34** |
| Database | **MariaDB 11.8.8**, InnoDB |
| Table prefix | `qb0j_` |
| Admin directory | `adminstationa/` |
| Debug / dev mode | `_PS_MODE_DEV_ = false` (production mode) |
| Composer | 2.9.8 available on PATH |
| Version control | **None** — the store root is *not* a git repository |
| Multistore | **Off** — a single shop (`id_shop = 1`, "My shop") |
| Active theme | `twiza` (child of `classic`, author Ali Bouhtak, compat from 8.1.0) |
| Languages | `fr` (id 2) and `ar` (id 3) active; `en` (id 1) inactive. Default lang = **3 (ar)** |
| Currencies | `MAD` (id 2) active — default; `USD` (id 1) inactive |
| Country default | 151 (Morocco) |
| Catalogue size | 69 products, 6 combinations, 15 categories, 41 carriers |
| Orders / customers | 595 orders, 1071 customers — **live production data** |

### Existing overrides

| File | Owner | Status |
| --- | --- | --- |
| `override/classes/PaymentModule.php` | `ets_marketplace` v3.8.6 | Active on disk; adds only `public $errors = []`. The module itself is **installed but inactive** — this is a stale override |
| `override/classes/display.php` | unknown | Not a PS class name → inert |
| `override/classes/Cart(1).php` | unknown backup | Filename does not match a class → **not loaded** by the override autoloader |
| `override/classes/pdf/PDF.php`, `pdf/PDFGenerator.php` | PDF customisation | Active |

`twizasolidarity` adds **no** override.

## 2. Modules that matter

| Module | Version | Active | Relevance |
| --- | --- | --- | --- |
| **`quickorder`** | 1.4.1 | ✅ | **The single custom order-creation path.** `QUICKORDER_REPLACE_CART = 1`, so the native Add-to-Cart is hidden and quick order is the primary buying flow |
| **`cooperativemaker`** | 1.0.1 (code says 1.0.2) | ✅ | **Owns `qb0j_cooperative`, `_lang`, `_product`.** Editorial only: name, description, link_rewrite, `id_territoire` (a CMS page id), product↔coop assignment for badges. 9 cooperatives, 12 product links |
| `landingpagecod` | 1.3.0 | ✅ | COD landing pages + quantity packs. `quickorder` reads its pack config to apply a cart rule |
| `orderworkflowphases` | 2.0.0 | ✅ | Order phase engine; hooks `actionOrderStatusUpdate` / `actionOrderStatusPostUpdate`, has `src/EventSubscriber/` + `config/services.yml` |
| `whatsappnotifier` | 3.0.0 | ✅ | Notifications on `actionOrderStatusPostUpdate` |
| `whatsappalarm` | 1.0.0 | ✅ | Hooks **`actionValidateOrder`** — proof this hook fires on the quick-order path |
| `orderdeliverydocs` | 1.0.0 | ✅ | Delivery documents in BO order page |
| `twizacontent` | 1.0.0 | ✅ | Section-based page builder (`twiza_page`, `twiza_section`) — 0 rows |
| `ets_marketplace` | 3.8.6 | ❌ | A full classic multi-vendor marketplace, **installed but disabled**, with ~40 `qb0j_ets_mp_*` tables still present and a live override on disk |
| `thecheckout`, `mdpartners`, `mycards`, `stfeature` | — | ❌ | Inactive |
| `deleteorders`, `purgeorders` | 1.0.0 | ✅ | **Destructive tooling present in production.** Never invoke |

### Native inventory state

- `PS_ADVANCED_STOCK_MANAGEMENT = 0` — ASM **off**.
- `PS_STOCK_MANAGEMENT = 1` — simple stock management **on**.
- `PS_ORDER_OUT_OF_STOCK = 0` — out-of-stock ordering **denied** by default.
- `qb0j_warehouse` = 0 rows, `qb0j_stock` = 0 rows, `qb0j_warehouse_product_location` unused.
- `qb0j_stock_available` = 77 rows — the only live stock source.
- `qb0j_store` (native PrestaShop "physical stores") = **0 rows** — unused, and therefore
  available, but it carries no stock semantics at all.
- No stock-related cron, no ERP or carrier integration found.

## 3. Codebase conventions (house style)

Observed in `cooperativemaker`, `twizacontent`, `orderworkflowphases`:

- **Legacy `ObjectModel`** classes under `classes/`, with `public static $definition`.
- **Legacy `ModuleAdminController`** under `controllers/admin/`, rendered with `HelperList` /
  `HelperForm`. No module uses `FrameworkBundleAdminController` except two PrestaShop-official
  modules (`blockwishlist`, `ps_linklist`).
- `sql/install.sql` + `sql/uninstall.sql` with `PREFIX_` and `ENGINE_TYPE` placeholders.
- `upgrade/upgrade-X.Y.Z.php` for migrations.
- Assets via `registerStylesheet()` / `registerJavascript()` on `displayHeader`.
- Translations as legacy `translations/{fr,ar}.php` files.
- `config/services.yml` used once (`orderworkflowphases`) with `autowire: false` — Symfony DI is
  possible but not the norm here.
- **No test suite exists anywhere** — no `tests/`, no PHPUnit config, no CI.

## 4. Expected integration contract (summary)

Detailed in `INTEGRATION_QUICK_ORDER.md`. In short:

```
Front (product page / kiosk)
    │  twizasolidarity annotates availability + fulfilment plan
    ▼
POST index.php?fc=module&module=quickorder&controller=submit
    │  + ts_plan_token  (opaque, server-issued, references a reserved plan)
    ▼
quickorder: validateInput → customer → address → cart → validateOrder()
    │
    ├─ hook actionValidateOrder(cart, order, customer, orderStatus)
    │      ▲ twizasolidarity consumes the reservation, writes OrderFulfillment
    │        + FulfillmentItem + StockMovement, links plan → id_order
    ▼
PrestaShop Order (single)
```

Two integration points are needed that do **not** exist today:

1. A way to carry the plan token from the form to the submit controller — currently `quickorder`
   reads a fixed whitelist of POST fields and would discard an unknown one.
2. A pre-commit hook so TWIZA can veto an order *before* `validateOrder()` runs.

Point 1 requires a **~5-line change** in `quickorder`. Point 2 can be avoided entirely by
reserving stock *before* the POST (see ADR-012).

## 5. Technical constraints

- **PrestaShop 8.2 only.** No PS9 compatibility work in V1.
- **No core edits, no overrides.** Given a stale `PaymentModule` override already exists from
  another module, adding a second one risks a class-redefinition conflict.
- **Production data is live.** 595 orders, 1071 customers. No staging copy was found.
- **No git.** There is no rollback mechanism for file changes. This is the single largest
  operational risk of the whole project.
- Default language is Arabic (RTL) — every BO and kiosk screen must be RTL-correct.
- Shared hosting: `quickorder` explicitly works around SMTP timeouts; long-running jobs and
  heavy cron are unsafe assumptions.
- `MyISAM` is not in use — InnoDB everywhere, so **transactions and row locks are available**.

## 6. Risks

### Critical

| # | Risk | Note |
| --- | --- | --- |
| R1 | **No version control at store root** | Any file mistake is unrecoverable. Must be fixed before P1 writes real code |
| R2 | **`quickorder` has no idempotency guard** | A double-submitted form creates two orders today. Adding stock reservation on top multiplies the damage (double stock consumption) |
| R3 | **No rollback in `quickorder`** | If `validateOrder()` throws, the customer, address, cart and cart-rule created moments earlier are left orphaned. Stock reservation must therefore be *reversible independently* |
| R4 | **`Configuration::updateValue('PS_MAIL_METHOD', 3)` during order creation** | `quickorder/controllers/front/submit.php:762` flips a **global** setting for the duration of `validateOrder()`. Concurrent orders/emails from any other flow silently lose their mail during that window |

### Important

| # | Risk | Note |
| --- | --- | --- |
| R5 | `qb0j_cooperative` is owned by `cooperativemaker`, whose `uninstall.sql` **drops all three tables** | If TWIZA stores commercial data there, uninstalling the editorial module destroys supply and settlement history |
| R6 | Stale `ets_marketplace` override + ~40 orphan tables | A dormant classic-marketplace stack conflicts conceptually with the TWIZA model and technically with `PaymentModule` |
| R7 | 31 order states, several duplicated (three identical "Quick Order – Pending Confirmation", two "Términée") | Fulfilment state mapping will be ambiguous |
| R8 | `deleteorders` / `purgeorders` active in production | Accidental invocation is catastrophic |
| R9 | No test suite, no staging | Every verification is manual |
| R10 | Kiosk auth is a single shared static token in `Configuration` | Acceptable for a display wall, insufficient for an ordering kiosk |

### Deferred

| # | Risk |
| --- | --- |
| R11 | `StockAvailable` divergence between the TWIZA ledger and the native aggregate under concurrency |
| R12 | Fairness algorithm has no real data to be calibrated against yet |
| R13 | Arabic RTL rendering of new BO grids |

## 7. Decisions requiring approval

See `DECISIONS.md` — ADR-001 … ADR-016, all currently **proposed**.

---

## 8. TWIZA Solidarity module — as built in P1 (2026-07-31)

> Superseded by section 9 below. Kept for the P1 audit trail.

| Item | Value |
| --- | --- |
| Module version | **0.2.0** (`TwizaSolidarity::MODULE_VERSION`) |
| Schema version | **1** (`TwizaSolidarity::SCHEMA_VERSION`) — tracked separately, see ADR-022 |
| Installed / enabled | Yes / Yes |
| Namespace | `Twiza\\Solidarity\\` -> `src/`, PSR-4 via `config/autoload.php` |
| Owned tables | **1** — `<prefix>ts_schema_version` (technical registry, no business data) |
| Configuration keys | **3** — `TS_MODULE_VERSION`, `TS_SCHEMA_VERSION`, `TS_LOG_LEVEL` |
| Admin tabs | **1** — `AdminTwizaSolidarity`, top-level (`id_parent = 0`) |
| Registered hooks | **0** — deliberate, see ADR-023 |
| Overrides added | **0** |
| Front-office output | **None** |
| Controller style | Legacy `ModuleAdminController` (ADR-001), consistent with every other custom module here |
| Translations | FR + AR XLIFF, domain `Modules.Twizasolidarity.Admin`, 76 units each |
| Tests | 13 tests / 131 assertions, dependency-free runner, no database access |

### Layers actually built

`src/Infrastructure/Installation/` (Installer, SchemaInstaller, TabInstaller,
ConfigurationInstaller, InstallJournal, UninstallPolicy) · `src/Infrastructure/Persistence/`
(SchemaVersionRepository) · `src/Infrastructure/PrestaShop/` (Logger) · `src/Service/`
(DiagnosticsService).

`src/Domain/` and `src/Application/` were **deliberately not created**: P1 has no domain entity
and no application use case, and P1.2 forbids empty architectural layers created for appearance.
They arrive with the first business entity in P2.

### Confirmed unchanged by P1

PrestaShop core, `quickorder` (v1.4.1, files last modified 2026-05-05 / 2026-06-04), the `twiza`
theme, every other module, all five pre-existing overrides, and every pre-existing table —
schema fingerprints of `orders`, `order_detail`, `customer`, `product`, `stock_available`,
`qo_notifications` and `cooperative` were identical before and after the full lifecycle test.

---

## 9. TWIZA Solidarity module — as built in P5 (2026-08-01)

| Item | Value |
| --- | --- |
| Module version | **0.6.0** |
| Schema version | **5** |
| Installed / enabled | Yes / Yes |
| Owned tables | **18** — 1 technical (`ts_schema_version`) + 17 business |
| Business tables | `ts_geo_region(_lang)`, `ts_geo_province(_lang)`, `ts_geo_city(_lang)`, `ts_cooperative(_lang)`, `ts_sales_point(_lang)`, `ts_sales_point_hours`, `ts_storage_location(_lang)` |
| Foreign keys / cascades | **none** — application-enforced, diagnostics-verified (ADR-025, ADR-026, ADR-031) |
| Seeded reference data | the **12** Moroccan regions, ISO 3166-2:MA codes, FR/AR/EN names |
| Configuration keys | **4** — 3 technical from P1 + `TS_DEFAULT_SALES_POINT_ID` (ADR-039) |
| Admin tabs | **6** — `AdminTwizaSolidarity` (parent) → `AdminTsCooperatives`, `AdminTsGeography`, `AdminTsSalesPoints`, `AdminTsCooperativeOffers`, `AdminTsStockLedger` |
| Registered hooks | **0** — unchanged (ADR-023) |
| Front-office output | **None** |
| Overrides added | **0** |
| Translations | FR + AR XLIFF, **681 units each**, no empty target |
| Tests | **161 tests / 2331 assertions**, no database access |
| Integrity checks | **105**, strictly read-only — 37 P2/P3 business, 4 schema conformance, 24 offers, 3 administration conformance, 37 stock ledger |

### P5 additions

`StockBatch` freezes the offer's economics at creation and stores **no
quantity**; `StockMovement` is an **append-only ledger** of signed deltas, and
every balance is a `SUM` computed on demand ([ADR-053](DECISIONS.md),
[ADR-054](DECISIONS.md)). Negative stock is prevented inside the transaction,
under `SELECT … FOR UPDATE`, with locks taken in ascending id order
([ADR-058](DECISIONS.md), [ADR-059](DECISIONS.md)). `idempotency_key` is UNIQUE
in the schema, so a retried request cannot post twice
([ADR-057](DECISIONS.md)). **Nothing is written to `stock_available`**, and
nothing will be until quality acceptance and sellability exist
([ADR-061](DECISIONS.md)).

### P4 additions

`CooperativeProductOffer` records that an approved cooperative can supply a
catalogue product on stated terms. It is **not** a seller-owned product
([ADR-042](DECISIONS.md)), holds **no quantity** at all, and references
`product`/`product_attribute` with **no foreign key** ([ADR-041](DECISIONS.md)) —
so a deleted product leaves a reportable offer rather than a cascade through
TWIZA data. Acquisition prices are `DECIMAL(20,6)` in MAD and every change is
journalled append-only ([ADR-046](DECISIONS.md), [ADR-051](DECISIONS.md)).
Production capacity is planning information, never stock
([ADR-047](DECISIONS.md)); the preparation window is not a delivery promise
([ADR-048](DECISIONS.md)).

### P3 additions

`SalesPoint` and `StorageLocation` are independent module entities: no `id_shop`,
no `id_store`, no link to PrestaShop's Multistore or store locator
([ADR-033](DECISIONS.md)). A point's type is descriptive; six explicit
capabilities decide what it may do ([ADR-034](DECISIONS.md)). Storage locations
hold no quantity ([ADR-035](DECISIONS.md)). A sales point is archived, never
deleted ([ADR-036](DECISIONS.md)).

### Layers now built

`src/Domain/Geography/` (AreaType, GeographyValidator, DeletionOutcome) ·
`src/Domain/Cooperative/` (CooperativeStatus, VerificationStatus, ExternalLink,
CooperativeValidator) · `src/Domain/SalesPoint/` (PointType, Capabilities,
SalesPointStatus, LocationType, OpeningHours, SalesPointValidator) ·
`src/Domain/Offer/` (SupplyMode, OfferStatus, OfferEligibility, CapacityPeriod,
OfferValidator) · `src/Application/SalesPoint/` (DefaultFulfilmentService) ·
`src/Application/Offer/` (CooperativeStateCascade) ·
`src/Domain/Stock/` (BatchStatus, MovementType, ActorType, ReferenceType,
IdempotencyKey, StockValidator) · `src/Application/Stock/`
(StockLedgerService) ·
`src/Infrastructure/Catalogue/` (ProductCatalogue — read-only, searchable, paginated) ·
`src/Infrastructure/Persistence/` (SchemaVersionRepository, GeographyRepository,
CooperativeRepository, SalesPointRepository, IntegrityRepository,
SalesPointIntegrityRepository, OfferRepository, OfferIntegrityRepository,\nStockRepository, StockIntegrityRepository) ·
`src/Infrastructure/Installation/` (Installer,
SchemaInstaller, TabInstaller, ConfigurationInstaller, InstallJournal, UninstallPolicy,
RegionSeeder) · `src/Infrastructure/Maintenance/` (FixtureCleaner) ·
`src/Infrastructure/PrestaShop/` (Logger) · `src/Service/` (DiagnosticsService).

`src/Application/` **now exists**, with exactly one service. P3 is the point at
which a use case genuinely stopped fitting in a repository:
`DefaultFulfilmentService` spans the sales point table, `Configuration`, and the
status rules, and re-checks eligibility under a row lock. P1.2/P2.7 forbid empty
layers built for appearance — this one has a reason.

### Confirmed unchanged by P2

PrestaShop core, `quickorder`, the `twiza` theme, every other module, all five pre-existing
overrides, and every pre-existing table. Schema fingerprints of `orders`, `order_detail`,
`customer`, `product`, `stock_available`, `qo_notifications` **and the legacy `cooperative`,
`cooperative_lang`, `cooperative_product`** were identical across all five migration phases.

---

## P5.5 — ledger correction and opening-balance closure

No new layer, no new table, no new column. P5.5 changed where two rules live.

| Rule | Now enforced in |
| --- | --- |
| a transfer side is not correctable alone | `StockLedgerService::correct()` — refuses with `transfer_pair_required` |
| a transfer is corrected as an atomic pair | `StockLedgerService::correctTransfer()` |
| what a sound transfer pair looks like | `StockLedgerService::validateTransferPair()` — pure, static, directly tested |
| who may declare an opening | `StockLedgerService::validateOpeningProvenance()` + `ReferenceType::openingActorFor()` |
| one opening per batch | `StockLedgerService::openBatchWithOpeningBalance()`, under the batch lock |
| an opening is not an ordinary movement | `StockLedgerService::post()` — refuses `opening_in` |
| a draft is not opened by a status change | `AdminTsStockLedgerController::processBatchStatus()` |
| the correction key prefix | `IdempotencyKey::TRANSFER_CORRECTION_PREFIX`, shared with the integrity SQL |

The two new repository reads — `StockRepository::openingCount()` and
`movementsByCorrelation()` — are SELECTs. The ledger repository still exposes no
`updateMovement()` and no `deleteMovement()`, and never will.

Layering is unchanged: the controller holds no SQL, the domain holds no
database, the integrity repository is SELECT-only, and nothing outside
`StockRepository` writes to the module's stock tables.

---

## P5.75 — module version and upgrade state

No business code changed. P5.75 added the pieces that keep the module's own
version bookkeeping honest.

| Concern | Lives in |
| --- | --- |
| the supported upgrade path | `cli/upgrade.php` — drives `initUpgradeModule()` → `runUpgradeModule()` → `upgradeModuleVersion()` |
| proving the schema is complete before trusting a version | `ModuleVersionReconciler::verify()` |
| writing the two metadata values, and only those | `ModuleVersionReconciler::reconcile()` |
| simulating PrestaShop's upgrade decision without side effects | `ModuleVersionReconciler::pendingUpgrades()` |
| watching for disagreement | `VersionIntegrityRepository` — ten SELECT-only checks |

Three layering rules hold as before: the reconciler touches only the module row
and two configuration keys — never a business table, never the schema history;
the integrity repository is SELECT-only; and the CLI tool contains no migration
logic of its own, delegating entirely to PrestaShop's machinery.

`cli/` is a new directory, carrying the same `index.php` guard as every other.
It is the first CLI entry point the module ships; the fixture cleaner and the
migration harnesses before it lived outside the module, which is part of how
the upgrade lifecycle came to be performed incompletely (ADR-070).

---

## P6 — receiving, quality inspection and receipt posting

Six tables, one namespace pair, one controller, one new movement type.

| Concern | Lives in |
| --- | --- |
| the vocabulary of a shipment, session, disposition, decision, finding | `src/Domain/Receiving/` — nine value classes |
| the quantity equations, location rules and inspection agreement | `Domain/Receiving/ReceivingValidator.php`, `InspectionDecision.php` |
| derived batch codes and movement keys | `Domain/Receiving/ReceiptIdentity.php` |
| counting and inspecting — never the ledger | `Application/Receiving/ReceivingSessionService.php` |
| the one place receiving creates stock | `Application/Receiving/ReceivingCommitService.php` |
| shipments and their items | `Infrastructure/Persistence/ShipmentRepository.php` |
| sessions, lines, inspections, findings | `Infrastructure/Persistence/ReceivingRepository.php` |
| 49 read-only checks | `Infrastructure/Persistence/ReceivingIntegrityRepository.php` |
| the Back Office | `controllers/admin/AdminTsReceivingController.php` + `views/templates/admin/receiving.tpl` |

The layering rules hold unchanged: the controller holds no SQL, the domain
holds no database, the integrity repository is SELECT-only, and nothing outside
a repository writes to a module table.

One new seam, and it is deliberate. `StockLedgerService::postReceiptWithinTransaction()`
writes a movement **inside a transaction the caller already holds**, because
MySQL has no nested transactions and a receipt commit must be atomic across
several movements. It takes no lock and never rolls back; the commit service
owns both. `post()` refuses `receipt_in` so nothing else can reach that path
(ADR-077).

`ts_receiving_line` is the only P6 table with derived stored columns —
`shortage_quantity` and `excess_quantity` — and they are recomputed on every
write from the expected and received quantities, never accepted from a caller.

---

## P7A — the explainable availability service

No table, no migration, no schema change: module 0.7.1 ships with schema still
at 6. Availability is a **read model** computed from the ledger on every call
(ADR-086).

| Concern | Lives in |
| --- | --- |
| what "sellable" means, and its version | `Domain/Availability/AvailabilityPolicy.php` |
| the eighteen exclusion reasons | `Domain/Availability/AvailabilityReason.php` |
| the seven statuses, decided by one pure function | `Domain/Availability/AvailabilityStatus.php` |
| the question, with two separate geographies | `Domain/Availability/AvailabilityQuery.php` |
| the answer, and whether it reconciles | `Domain/Availability/AvailabilityResult.php`, `AvailabilityBreakdown.php` |
| future supply, and what it is not | `Domain/Availability/SupplyOption*.php`, `PreparationEstimate.php` |
| today, injectable | `Domain/Availability/Clock.php` |
| answering the question | `Application/Availability/AvailabilityService.php` |
| two grouped queries | `Infrastructure/Persistence/AvailabilityRepository.php` |
| 28 read-only checks, including four boundary scans | `Infrastructure/Persistence/AvailabilityIntegrityRepository.php` |
| the preview | a panel on `AdminTsStockLedger` — no new tab |

Layering is unchanged, with one property worth stating: **nothing in this
namespace writes**. Not a movement, not a batch, not a cache, not
`stock_available`. A test scans every file the phase owns for `INSERT`,
`UPDATE`, `DELETE`, `insert()`, `update()` and `delete()`, and the diagnostics
repeat the scan at runtime.

The service takes its `Clock` and its repository by constructor injection,
which is what lets a test assert about the rules rather than about today's date
(ADR-092).

### Availability, amended by P7A.5

| what | where |
|---|---|
| the one decider | `Domain/Availability/AvailabilityEligibilityPolicy.php` |
| the verdict on one row | `Domain/Availability/AvailabilityClassification.php` |
| the one aggregation step | `AvailabilityBreakdown::absorb()` |
| the self-check | `Application/Availability/AvailabilityParityProbe.php` |
| 17 read-only parity checks | `Infrastructure/Persistence/AvailabilityParityRepository.php` |

Three read paths — the detailed answer, the multi-product summary and the
per-sales-point summary — fetch **one shared factual row shape**, classify it
with **one policy**, at **one instant**, and aggregate it through one
`absorb()`. P7A had three implementations of the rules and two were proven to
disagree on the live ledger. The shared row shape matters as much as the shared
function: the summary's shorter `SELECT` list is what silently disabled its
snapshot rules, because a rule cannot be applied to a column nobody fetched
(ADR-098).

SQL returns facts. PHP decides. No availability query calls `CURDATE()`,
`NOW()` or their relatives, and a diagnostic scans the string literals of every
file in the namespace to keep it that way (ADR-100).

Still nothing in this namespace writes.

### Cart and order context, added by P8

| what | where |
|---|---|
| the vocabulary | `Domain/Cart/{SalesChannel,FulfillmentMode,FulfillmentPolicy}.php` |
| the lifecycle | `Domain/Cart/CartContextStatus.php` |
| the immutable plan | `Domain/Cart/{PlanPayload,PlanToken}.php` |
| the failure vocabulary | `Domain/Cart/{AttachmentFailure,AttachmentStatus}.php` |
| quoting | `Application/Cart/CartPlanService.php` |
| binding an order | `Application/Cart/OrderAttachmentService.php` |
| finding what broke | `Application/Cart/OrderContextReconciliationService.php` |
| persistence | `Infrastructure/Persistence/{CartContext,OrderContext}Repository.php` |
| 45 read-only checks | `Infrastructure/Persistence/CartContextIntegrityRepository.php` |
| how a token travels | `Infrastructure/PrestaShop/PlanTokenChannel.php` |
| the panel | a section on `AdminTsStockLedger` — no new tab |

**One hook, and it is a core one.** `actionValidateOrder`, fired by
`PaymentModule::validateOrder()`. It changes nothing about how orders are
created; it asks to be told when one is. Its entire body is wrapped, because an
exception there would tear through order creation for an order the customer has
already placed (ADR-106).

**Nothing in this namespace mutates stock.** No movement, no batch, no
`stock_available` row, no reservation, no allocation, no `sale_out`. Five
runtime diagnostics and a test suite scan the directories to keep it that way.

**Nothing here stores personal data.** Only `id_cart` and `id_order` as
references (ADR-109).

The layering is unchanged. Domain classes decide and hold no state; the
application services orchestrate and own the clock; infrastructure talks to
PrestaShop and to the database, and nothing else does.

### Submission binding, added by P8.5

| what | where |
|---|---|
| the transport vocabulary | `Domain/Cart/TokenTransport.php` |
| resolution and precedence | `Infrastructure/PrestaShop/PlanTokenChannel::resolve()` |
| refusing before an order exists | `Application/Cart/CartPlanPreValidator.php` |
| the storefront contract block | `views/templates/hook/contract.tpl` |
| the safe harness | `cli/verification-harness.php` |

**Three hooks, all core PrestaShop ones**, none of which changes how an order is
created: `actionValidateOrder` (records the binding),
`displayProductAdditionalInfo` (renders the contract block, off by default), and
`actionQuickOrderBeforeValidateOrder` (refuses before an order exists, on
contract entry points only).

**One storefront template**, and it publishes no availability figure — a test
asserts both the count and the absence.

`quickorder` 1.4.2 provides two **generic** extension points and contains no
reference to TWIZA. The dependency runs one way only: TWIZA listens, quickorder
does not know it exists.

Still no reservation, no allocation, no stock movement, no `stock_available`
write, and no customer personal data.

### Reservations and allocation, added by P9

| what | where |
|---|---|
| the lifecycle | `Domain/Reservation/ReservationStatus.php` |
| why stock came back | `Domain/Reservation/ReleaseReason.php` |
| why a request was refused | `Domain/Reservation/ReservationOutcome.php` |
| which units, and why those | `Domain/Reservation/AllocationPolicy.php` |
| how long a claim lives | `Domain/Reservation/ReservationTtlPolicy.php` |
| holding stock under lock | `Application/Reservation/ReservationService.php` |
| confirm, release, expire | `Application/Reservation/ReservationLifecycleService.php` |
| availability minus reservations | `Application/Reservation/ReservationAwareAvailabilityService.php` |
| free-to-reserve and the locks | `Infrastructure/Persistence/ReservationRepository.php` |
| 50 read-only checks | `Infrastructure/Persistence/ReservationIntegrityRepository.php` |
| expiry housekeeping | `cli/reservations-expire.php` |

**Still three hooks.** P9 adds none: the two extension points accepted in P8.5
are all it needs, and `quickorder` is unchanged at 1.4.2.

**Still nothing writes a movement.** A reservation reduces what anybody else
may reserve and reduces nothing else — the ledger, the physical count and
`stock_available` are untouched (ADR-118).

The availability wrapper adds arithmetic, not policy: eligibility remains the
one canonical `AVAILABILITY_POLICY_V1`, and P7A's service still answers the
pure physical and sellable question on its own.

## P10 — Fulfillment and stock consumption (schema 10, module 1.0.0)

```
Domain/Fulfillment/     FulfillmentType, FulfillmentStatus, FulfillmentItemStatus,
                        ConsumptionTransition, FulfillmentFailure, SaleOutPolicy
Application/Fulfillment/ Planning, Consumption, Lifecycle, Reconciliation
Infrastructure/         FulfillmentRepository, FulfillmentIntegrityRepository
controllers/admin/      AdminTsFulfillmentsController
```

The layering rule is unchanged and now carries an eighth admin tab. The only
new write path into the ledger is
`StockLedgerService::postSaleWithinTransaction()`, which opens no transaction
and takes no lock — the consumption service owns both, exactly as the
receiving commit does for `receipt_in`.

`sale_out` is the first OUTBOUND movement type with an operation behind it,
and the only one a customer causes.

## P11 — Replenishment and supply planning (schema 11, module 1.1.0)

```
Domain/Replenishment/      ReplenishmentPolicy, RequestStatus, RequestSource,
                           OfferSelectionPolicy
Application/Replenishment/ Need, OfferSelection, Request, Conversion, Reconciliation
Infrastructure/            ReplenishmentRepository, ReplenishmentIntegrityRepository
controllers/admin/         AdminTsReplenishmentController
```

The layering rule is unchanged and now carries a ninth admin tab.

P11 is the first phase that **writes to another phase's table**:
`ReplenishmentConversionService` creates a `ts_stock_shipment` through P6's own
`ShipmentRepository`. That is deliberate and bounded — an expected shipment is
P6's entity, created in P6's status, and P6 owns everything that happens to it
afterwards. P11 never touches a receiving session, a batch or a movement.

## P11.5 — the canonical age policy

```
Domain/Replenishment/ExpectedInboundAgePolicy   pure; no DB, no clock, no mutation
```

The layering rule gains a shape worth naming: a **pure classifier** between
the repository and the service. The repository returns facts, the policy
decides what they mean, and everything downstream — service, screen,
diagnostics — reads the same decision rather than recomputing it (ADR-153).

No schema change, no version bump: the four operational dates already existed
on `ts_stock_shipment`.

## P12.5 — settlement administration and assurance

`AdminTsSettlements` is the tenth Back Office tab. It contains no SQL: reads go
through `SettlementRepository`, writes through the four settlement services,
which own the locks and the transactions.

`SettlementReconciliationService` sits beside the calculation and the
diagnostics rather than inside either. The diagnostics answer "is anything
wrong across the whole shop"; reconciliation answers "what exactly is wrong
with THIS, what did I expect, what did I find, and can it be fixed safely".
Its `analyse()` is read-only in every branch; its three repairs each recompute
a derived value from rows that already exist (ADR-165).

Domain statuses stay English and are translated at the controller, not in the
template — a status is a domain fact, not a piece of copy (ADR-168).

Schema is still **12**. The parity audit found zero differences between fresh
install and live, so no version was manufactured.
See [P12_5_SCHEMA_PARITY_AUDIT.md](P12_5_SCHEMA_PARITY_AUDIT.md) and
[P12_5_OPERATIONAL_CLOSURE.md](P12_5_OPERATIONAL_CLOSURE.md).

## P13 — the reverse path

`AdminTsReturns` is the eleventh Back Office tab, and the reverse path is seven
tables of its own: cancellation cases, return authorizations, customer returns
and their lines, inspections and findings, and settlement reversals.

Nothing in it writes to an original event. The domain layer
(`src/Domain/Reversal/`) holds the eight cancellation categories, four status
machines, the inspection decisions and finding codes, and `ReversalPolicy` —
the quantity arithmetic and the rule that a credit follows a physical event.
The application layer holds six services; the commit is the only one that
touches the ledger, through `postReturnWithinTransaction`, which the generic
posting path refuses (ADR-176).

Schema is **13**. Version **1.3.0**.

See [P13_CANCELLATION_CASES.md](P13_CANCELLATION_CASES.md) and
[P13_FINANCIAL_REVERSALS.md](P13_FINANCIAL_REVERSALS.md).

## P14 — stock coexistence

`src/Domain/Coexistence/` holds the contract: four modes, eight divergence
classifications, and `StockAvailableCoexistencePolicy`, whose `permitWrite()`
returns false in every mode. `StockParityService` compares the two systems and
records what they said; `StockParityRepository` holds the module's ONLY read of
`stock_available` and no write of it anywhere.

No new tab. The panel lives on the existing health screen, because coexistence
is a health question, and P14 registers no hook — a hook on a stock update is
how a coexistence phase becomes a synchronisation phase by accident.

Schema is **14**. Version **1.4.0**.
See [P14_STOCK_COEXISTENCE.md](P14_STOCK_COEXISTENCE.md).

---

## Actor model — frozen by ADR-202 (P19.5)

The system has exactly one class of human actor: a **PrestaShop employee**.

```
ActorType : employee | system | migration | fixture
```

There is no `cooperative` actor, and adding one is not a local change:
**24 of 56 owned tables** carry an actor identity, and every human column is
`*_by_employee`.

Consequences that are load-bearing elsewhere:

- **No tenant scoping exists.** No query filters by the user's cooperative.
- **Settlement approval is unilateral.** `ts_settlement_statement` carries
  `reviewed_by_employee` and `approved_by_employee` and no counterparty
  acceptance column.
- **Every safety guarantee in EXEC-P15 … EXEC-P19 is phrased as "a named
  employee".** Under self-service that phrase would still parse but would no
  longer mean the same thing — the approver would become an interested party.

The ledger's accounting invariants are **independent of who acts**, and are
therefore portable if the actor model is ever widened.

---

## Actor model — extended by ADR-204 (SSP-0)

The paragraph above stays true: every safety guarantee in EXEC-P15 … EXEC-P19 is
phrased as "a named employee", and under self-service that phrase would stop
meaning the same thing if a cooperative could perform those acts.

**ADR-204 keeps it meaning the same thing** by making the cooperative-facing
world a bounded context that **reads and requests, and never writes** a ledger,
receiving, reservation, fulfilment, settlement, return or publication row.

The measurement that makes this cheap:

| | Measured in SSP-0 |
| --- | --- |
| Tables using `ActorType` | **3** — `ts_stock_movement`, `ts_stock_reservation`, `ts_order_fulfillment` |
| `*_by_employee` approval columns | **29** across **20** tables |
| Rows a self-service path may write in either group | **0** |

So `ActorType` is **not widened**, in SSP-1 or any phase after it. The approver
is still an employee, and every sentence proved about the publication path
remains literally true rather than true-looking.

**The new boundary, stated as a testable invariant:** no SQL written for the
self-service surface may `INSERT`, `UPDATE` or `DELETE` in a ledger or
accounting table.

**One defect recorded, not fixed.** `AvailabilityRepository::supplyOffers()`
does not join `ps_product`, and `AvailabilityEligibilityPolicy` requires
`product_found` but never `product.active` — so a deactivated product still
yields supply options and still classifies its stock as eligible. ADR-208 makes
this a **derived** ineligibility rather than a state mutation, and gates it in
front of SSP-3.
