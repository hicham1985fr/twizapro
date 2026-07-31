# Work Log

## Session — 2026-07-31 — P0 Discovery & Baseline

Operator: Claude (Claude Code) · Mode: read-only audit + non-executable skeleton
Store: `/home/u811419378/domains/twiza.pro/public_html`

---

### 1. What was inspected

#### Platform
| Checked | How | Result |
| --- | --- | --- |
| PrestaShop version | `grep "const VERSION" src/Core/Version.php` | 8.2.0 |
| PHP version | `php -v` | 8.1.34 (CLI), NTS |
| Database | `mysqli->server_info` | MariaDB 11.8.8-log, InnoDB |
| Table prefix | read from `app/config/parameters.php` | `qb0j_` (**not assumed** — read from config) |
| Dev mode | `grep _PS_MODE_DEV_ config/defines.inc.php` | `false` (production) |
| Git | `git status` at store root | **fatal: not a git repository** |
| Composer | `composer --version` | 2.9.8 available |
| Store root layout | `ls -la` | admin dir = `adminstationa/`, 129 module directories |
| Theme | `qb0j_shop.theme_name` + `themes/twiza/config/theme.yml` | `twiza`, child of `classic` |
| Overrides | `find override -name "*.php"` | 5 files — see `ARCHITECTURE_BASELINE.md` §1 |
| Multistore | `qb0j_shop` + `PS_MULTISHOP_*` config | Off; single shop id 1 |
| Languages | `qb0j_lang` | fr(2), ar(3) active; en(1) inactive; **default = ar** |
| Currencies | `qb0j_currency` | MAD(2) active; USD(1) inactive |
| Symfony usage | grep for `FrameworkBundleAdminController`, `config/services.yml` | Only 2 official modules use Symfony controllers; `orderworkflowphases` has a `services.yml` + `src/EventSubscriber/` |
| Admin controller style | read `cooperativemaker`, `twizacontent`, `orderworkflowphases` | Legacy `ModuleAdminController` throughout |
| Front controller style | read `quickorder/controllers/front/*` | Legacy `ModuleFrontController` |
| Test infrastructure | `ls tests/`, search for phpunit config | **None anywhere** |
| Cache clearing | `ls bin/`, `var/cache/` | `bin/console` present; `var/cache/{dev,prod}`. **Not executed** |

#### `quickorder` (P0.2)
Fully read: `quickorder.php` (577 lines), `controllers/front/submit.php` (862 lines),
`kiosk/index.php`, `kiosk/poll.php`, `kiosk/.htaccess`. Directory tree enumerated.
Hook registrations read from `qb0j_hook_module`. Findings in `INTEGRATION_QUICK_ORDER.md`.

Confirmed by DB: version 1.4.1, active, `QUICKORDER_REPLACE_CART = 1`,
`QUICKORDER_DEFAULT_OS = 13`, `qb0j_qo_notifications` = 540 rows.

#### Inventory (P0.3)
| Checked | Result |
| --- | --- |
| `PS_ADVANCED_STOCK_MANAGEMENT` | `0` — ASM off |
| `PS_STOCK_MANAGEMENT` | `1` |
| `PS_ORDER_OUT_OF_STOCK` | `0` |
| `qb0j_warehouse` / `qb0j_stock` | 0 rows / 0 rows |
| `qb0j_stock_available` | 77 rows; **all** `depends_on_stock = 0` → directly writable |
| `qb0j_store` (native physical stores) | 0 rows — unused |
| Custom stock module | None found |
| Stock-related cron | None found |
| ERP / carrier integration | None found |
| Hooks reacting to stock | None among the custom modules |

Conclusion recorded in ADR-005: `StockAvailable` can remain the aggregate mirror while the TWIZA
batch ledger becomes the detailed source of truth.

#### Catalogue (P0.4)
| Checked | Result |
| --- | --- |
| Products | 69 total, **only 16 active** |
| Product types | 53 standard, 3 combinations, 2 pack, 1 virtual, 10 empty `product_type` |
| Combinations | 6 rows, on 2 products only (#1186, #1235 — 3 each) |
| `reference` / `ean13` / `upc` | **0 products have any of them** |
| Manufacturers | 2 — one is literally *"Coopérative Al Qods"* |
| Suppliers | 2, both demo data, **0 products linked** |
| Features | 3 defined (`مكونات`, `Property`, `Matière`), used on **0 products** |
| Categories | 15 |
| Customisable products | 0 |
| `out_of_stock` flag | All 69 = `2` (use store default) |
| Images | All 69 products have images |
| `product_lang` | Complete for all 3 languages |
| Taxes | **65 products on "US-DC Rate (6%)"** (demo leftover); 4 on group 0; Morocco groups (20/14/10/0%) exist but are **unused** |

Recorded as ADR-017 — a business precondition, not auto-corrected.

#### Existing cooperative modelling
`cooperativemaker` v1.0.1 (active) owns `qb0j_cooperative` (9 rows), `_lang`, `_product`
(12 links). Read `sql/install.sql`, `sql/uninstall.sql`, `classes/Cooperative.php`, hook list.
**Its `uninstall.sql` executes `DROP TABLE` on all three tables** — decisive input to ADR-004.

#### Other relevant modules
`ets_marketplace` v3.8.6 **installed but inactive**, with ~40 `qb0j_ets_mp_*` tables and a live
`override/classes/PaymentModule.php` on disk. `orderworkflowphases` v2.0.0 active (31 order states,
several duplicated). `whatsappalarm` hooks `actionValidateOrder` — live proof that hook fires on
the quick-order path. `deleteorders` and `purgeorders` active in production (destructive tooling —
never invoked).

---

### 2. Files created

All under `modules/twizasolidarity/` — **nothing outside this directory was created or modified.**

```
modules/twizasolidarity/
├── twizasolidarity.php          # skeleton; install() locked by const P0_LOCK = true
├── composer.json                # PSR-4 Twiza\Solidarity\ → src/ ; validated
├── index.php                    # + one in every subdirectory (15 total, PS convention)
├── config/          (empty)
├── src/             (empty)
├── controllers/admin/, controllers/front/  (empty)
├── views/templates/, views/css/, views/js/ (empty)
├── translations/    (empty)
├── upgrade/         (empty)
├── sql/             (empty)
├── tests/           (empty)
└── docs/
    ├── PROJECT_CONTEXT.md
    ├── ARCHITECTURE_BASELINE.md
    ├── DOMAIN_MODEL.md
    ├── INTEGRATION_QUICK_ORDER.md
    ├── DECISIONS.md             # ADR-001 … ADR-017, all "proposed"
    ├── ROADMAP.md               # P0 … P18 + cross-cutting gates
    └── WORK_LOG.md              # this file
```

### 3. Files modified

**None.** No existing file was edited, moved, renamed or deleted.

---

### 4. Verification commands executed

| # | Command | Result |
| --- | --- | --- |
| 1 | `php -l` on every new `.php` file (16 files) | No syntax errors |
| 2 | `composer validate --no-check-publish --no-check-lock` | `./composer.json is valid` |
| 3 | Standalone class load with a stubbed `Module` base class | `TwizaSolidarity v0.1.0-p0` instantiates |
| 4 | `install()` invoked on the stub | Returns `false`, sets the P0-lock error. **No DB access attempted** |
| 5 | `find . -newermt '2 hours ago'` excluding the new module | Empty — nothing else touched |
| 6 | `SELECT COUNT(*) FROM qb0j_module WHERE name='twizasolidarity'` | `0` — module not registered |
| 7 | `SHOW TABLES LIKE 'qb0j_ts_%'` | `0` tables |
| 8 | `SELECT COUNT(*) FROM qb0j_tab WHERE class_name LIKE 'AdminTs%'` | `0` tabs |
| 9 | `SELECT COUNT(*) FROM qb0j_configuration WHERE name LIKE 'TS_%'` | `0` keys |
| 10 | Row counts: orders / customers / products / stock_available | 595 / 1071 / 69 / 77 — **identical to the values read at the start** |
| 11 | `curl -L https://twiza.pro/` | HTTP **200** in 1.88 s |
| 12 | `tail error_log` | Newest entry dated 24-Jun-2026 — **no new errors** |

Git diff: **not applicable** — the store root is not a git repository (see Issue #1).

All database access during this session was **read-only** (`SELECT`, `SHOW`, `DESCRIBE`).
No `INSERT`, `UPDATE`, `DELETE`, `DROP`, `TRUNCATE` or `ALTER` was executed. Cache was not cleared;
no configuration key was changed.

---

### 5. Issues and ambiguities encountered

| # | Issue | Severity | Handling |
| --- | --- | --- | --- |
| 1 | **The store root is not a git repository.** No branch, no HEAD, no working tree, no diff, no rollback for file changes | **Critical** | Reported. Made a hard gate on P1 in `ROADMAP.md` |
| 2 | `quickorder` has no idempotency guard — two rapid POSTs create two orders | **Critical** | Documented; ADR-016 defines TWIZA-side defence without modifying `quickorder` |
| 3 | `quickorder` has no rollback if `validateOrder()` throws — customer/address/cart/cart-rule are orphaned | **Critical** | Drove ADR-012 (reserve-before, never veto) |
| 4 | `submit.php:761-778` flips the **global** `PS_MAIL_METHOD` to 3 during order creation | **Critical** | Reported as risk R4. Not fixed — modifying `quickorder` is forbidden in P0 |
| 5 | `cooperativemaker` already owns a `Cooperative` entity, and its uninstall **drops the tables** | Important | Drove ADR-004 (independent entity + nullable FK) |
| 6 | 65 of 69 products sit on a **US demo tax group**; Morocco's groups exist but are unused | Important | ADR-017; made a gate on P12. **Not auto-corrected** (mass update on production is forbidden) |
| 7 | **Zero** products carry `reference`, `ean13` or `upc` | Important | Batch identification will use TWIZA's own `batch_ref`; barcode scanning gated |
| 8 | `quickorder` supports **one product line per order only** | Important | Blocks the kiosk multi-line cart. Made an explicit gate on P14 |
| 9 | `ets_marketplace` is inactive yet its `PaymentModule` override is live on disk, plus ~40 orphan tables | Important | Reported. A second `PaymentModule` override would conflict — reinforces the no-override rule |
| 10 | 31 order states with visible duplicates (3× "Quick Order – Pending Confirmation", 2× "Términée") | Important | Fulfilment-state mapping must be explicit in P10/P15 |
| 11 | `quickorder`'s "kiosk" is a **display wall**, not an ordering terminal — same word, different security profile | Important | ADR-013 introduces an explicit `role` field |
| 12 | No test suite, no staging environment, no isolated database | Important | Made a gate on P5 (the ledger phase) |
| 13 | `deleteorders` / `purgeorders` active in production | Important | Noted; never invoked |
| 14 | The `getOrCreateCustomer` phone→email identity means two customers sharing a phone are merged | Deferred | Not a blocker for V1; noted for later |
| 15 | Only 16 of 69 products are active — the working catalogue is small | Deferred | Affects test coverage realism, not architecture |
| 16 | Documentation language: written in **English** for technical precision, while the store and team work in Arabic/French | — | Flagged for the review; translation to FR/AR available on request |

---

### 6. Explicitly NOT done (per the P0 brief)

- Module **not** installed; no `qb0j_module` row.
- No table created, altered or dropped.
- No hook registered.
- No admin tab added.
- No configuration key written.
- No front-office behaviour added.
- No other module modified — in particular **`quickorder` was not touched**.
- No PrestaShop core file modified.
- No override added.
- No cache cleared, no service restarted.
- No test suite run against the production database.
