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

---

## Session — 2026-07-31 — P0.5 Baseline Safety and Integration Closure

Trigger: review verdict `P0 PARTIALLY ACCEPTED — SAFETY AND INTEGRATION CLOSURE REQUIRED BEFORE P1`.
Mode: safety infrastructure + documentation only. **P1 not started. Module still not installed.**

### 1. Baseline re-verified (P0.5.1)

| Check | Result |
| --- | --- |
| Store path | `/home/u811419378/domains/twiza.pro/public_html` ✅ |
| PrestaShop / PHP / MariaDB | 8.2.0 / 8.1.34 / 11.8.8 ✅ unchanged |
| Table prefix | `qb0j_` ✅ |
| orders / customers / products / stock_available | 595 / 1071 / 69 / 77 — **identical to P0** ✅ |
| cart / order_detail | 666 / 594 (recorded for the first time) |
| `twizasolidarity` installed? | No — 0 rows in `qb0j_module` ✅ |
| `ts_*` tables | 0 ✅ |
| `TS_*` configuration | 0 ✅ |
| `AdminTs*` tabs | 0 ✅ |
| `P0_LOCK` | `true` at `twizasolidarity.php:36` ✅ |
| Store front | HTTP 200 in 0.52 s ✅ |
| Files changed since P0 outside the module | **none** ✅ |

No unexplained drift. Proceeded.

### 2. Filesystem baseline (P0.5.2)

- Surveyed 5.2 GB / 37 267 files before designing `.gitignore`.
- Designed `.gitignore` in 8 categories; **displayed and checked before `git add`**.
- Pre-add checks — all passed: `parameters.php`, `parameters.yml`, `settings.inc.php`,
  `passwords.txt`, `import/cin.csv`, `img/`, `shots/`, `upload/`, `node_modules/`,
  `modules/*/uploads/`, `var/cache`, `*.zip`, `.claude/` all confirmed ignored;
  `modules/twizasolidarity/**` confirmed tracked.
- Content secret scan over the staged set: 3 hits, **all verified as false positives** —
  a PrestaShop DKIM UI help string, translation files quoting it, and a code snippet referencing
  array *keys* (`$p["database_password"]`). `parameters.yml.dist` holds `~` (null placeholder).
- Largest staged file: 2.6 MB. **No file above 5 MB was committed.**
- `git init` → one commit on `master`.

**Decisions embedded in `.gitignore`, with reasons:**

| Path | Decision | Reason |
| --- | --- | --- |
| `vendor/` (168 MB) | **tracked** | The store root has `composer.lock` but **no `composer.json`**, so `composer install` cannot regenerate it. It is not reproducible |
| `node_modules/` | ignored | `package.json` exists (playwright only) — reproducible |
| `img/` (1.2 GB) | ignored | Business media; `img/tmp/` alone is 916 MB of regenerated thumbnails |
| `modules/*/uploads/` (~170 MB) | ignored | Business media (`landingpagecod` 121 MB, `ps_productlanding` 30 MB, `twizacontent` 19 MB) |
| `import/`, `*.csv` | ignored | ⚠️ Contains `cin.csv` / `cinCraft.csv` — **Moroccan national ID numbers**. Personal data must never enter version control |
| `shots/` (285 MB) | ignored | Generated screenshots, development artefacts |

### 3. Database rollback readiness (P0.5.3)

- Tooling confirmed: `mysqldump`, `mariadb-dump` (11.8.8), `mysql`, `gzip`, `git 2.47.3`.
- Database sized **before** dumping: 103.9 MB, 372 tables, 0 views, 0 routines, 0 triggers.
- Disk: **7.2 TB available** — size was never a constraint.
- Backup directory created **outside the web root**: `/home/u811419378/twiza-backups/` (mode 0700).
- Dump taken with `--single-transaction` (consistent, **non-locking** — zero impact on the live
  store), plus `--quick --routines --triggers --events --hex-blob --default-character-set=utf8mb4`.
- **Credentials never appeared in argv, in shell history, or in any output**: they are written to a
  temporary 0600 defaults-file which is `shred`-ed afterwards.
- Verified: `gzip -t` OK · trailer `-- Dump completed on 2026-07-31 15:59:05` present ·
  372 `CREATE TABLE` (matches `information_schema`) · 311 `INSERT INTO` · schema **and** data
  confirmed for `orders`, `customer`, `product`, `stock_available`, `cooperative`,
  `qo_notifications`.
- **The dump was NOT restored anywhere.** Restore procedure documented only.
- `backup-db.sh` installed (mode 0700) with 14-generation retention, then **executed once as a live
  test** — produced a second verified dump, and left **no credential file behind**.
- `parameters.php` and `settings.inc.php` copied to the private backup directory at 0600, since git
  deliberately does not track them.
- Hostinger-side backups: **could not be verified from the shell.** The only artefact on disk is
  `~/backup-mysql-cpanel_..._2024-12-16_...` — from **December 2024**, for a **different database**
  (`mystatio`). It is **not** a usable rollback point. Recorded as an action for the store owner.

### 4. Documents created and updated

Created: `ROLLBACK_PLAN.md`, `EXISTING_SYSTEM_RISKS.md`.
Updated: `DECISIONS.md`, `INTEGRATION_QUICK_ORDER.md`, `ROADMAP.md`, `WORK_LOG.md`.

- **`DECISIONS.md`** — added a status index; accepted ADR-001/002/004/008/010/017; **rewrote 005,
  011, 012, 017**; added **ADR-018** (ASM stays disabled), **ADR-019** (no core edits, no
  overrides), **ADR-020** (`StockBatch` freezes acquisition cost), **ADR-021** (three-level
  uninstall policy). 21 records total.
- **`INTEGRATION_QUICK_ORDER.md`** — added *Reservation Boundary and Failure Matrix* (13 cases,
  each with detectable state, authoritative record, recovery action, manual-intervention flag,
  idempotency key and audit evidence), plus the six proofs P8 must produce before P9 starts, plus a
  correction banner on §4.
- **`ROADMAP.md`** — replaced the P1 acceptance criteria with the ten corrected ones; narrowed P1
  scope to infrastructure only; rewrote the cross-cutting gate table with closure status.

### 5. Verification commands executed

| # | Command | Result |
| --- | --- | --- |
| 1 | `git check-ignore` on 4 secret paths | all IGNORED ✅ |
| 2 | `git check-ignore` on 9 media/PII/dump paths | all IGNORED ✅ |
| 3 | `git check-ignore` on 3 `twizasolidarity` paths | all tracked ✅ |
| 4 | `grep` secret patterns across the staged set | 3 hits, all verified false positives ✅ |
| 5 | `git commit` | `820ba63` on `master`, 25 825 files, `.git` = 253 MB |
| 6 | `git ls-files --error-unmatch` on 4 secret paths | all "not tracked" ✅ |
| 7 | `git remote -v` | empty — **nothing was pushed anywhere** ✅ |
| 8 | `mariadb-dump` + `gzip -t` + trailer check | OK ✅ |
| 9 | `backup-db.sh` live run | OK, second dump produced, no credential leftovers ✅ |
| 10 | `php -l` across the module | clean ✅ |
| 11 | `composer validate` | valid ✅ |
| 12 | `curl` front office | HTTP 200 ✅ |
| 13 | Database counters re-read after all work | unchanged ✅ |

All database access remained **read-only** apart from the dump, which only reads.
No `INSERT`, `UPDATE`, `DELETE`, `DROP`, `TRUNCATE` or `ALTER` was executed at any point.

### 6. Issues and ambiguities encountered

| # | Issue | Severity | Handling |
| --- | --- | --- | --- |
| 17 | **`modules/orderdeliverydocs/` contains its own `.git`** — recorded as a gitlink, so its contents are **not** in the baseline | Important | Left untouched (removing it would modify an existing module). Documented as R-05 with an interim `tar` control |
| 18 | `import/` holds CSVs with **CIN (national ID) numbers** | Important | Excluded from git via two rules. Flagged — these files sit in a web-served directory and warrant a separate access review |
| 19 | **No root `composer.json`**, only `composer.lock` | Important | `vendor/` is therefore not reproducible and is tracked. Restoring a root `composer.json` is recommended |
| 20 | Hostinger backup status unverifiable from the shell | Important | Documented; owner action required. Until confirmed, the P0.5 dump is the **only** verified rollback point |
| 21 | `img/` + module uploads (~1.4 GB) are in neither git nor the dump | Important | Documented as a gap with a `tar` command; gated at P16. No current phase writes there |
| 22 | The P0 roadmap demanded a byte-identical database after uninstall | Important | **Contradicted principle 19.** Withdrawn and replaced by ADR-021 + the ten new P1 criteria |
| 23 | The P0 ADR-012 claimed the commit step "cannot fail for stock reasons" | Important | Over-claim removed. The transaction boundary is now stated as permanent and unavoidable, with a 13-case failure matrix |
| 24 | `python3` is not available on this host | Trivial | Used PHP for text processing instead |

### 7. Explicitly NOT done in P0.5

- Module **not** installed; `P0_LOCK` still `true`; no `qb0j_module` row.
- **No table created, altered, dropped or truncated.** No `ts_*` table exists.
- No hook registered, no admin tab added, no configuration key written.
- **`quickorder` not modified** — not one byte.
- No PrestaShop core file modified. No override added, removed or edited.
- **No module disabled, enabled, uninstalled or modified** — including `deleteorders`,
  `purgeorders`, `cooperativemaker` and `ets_marketplace`.
- **No tax changed. No product changed. No mass update of any kind.**
- No orphan `qb0j_ets_mp_*` table dropped or exported.
- The database dump was **not restored** into this or any other database.
- **Nothing pushed to any git remote** — no remote is configured.
- No cron created, no service restarted, no cache cleared.

---

## Session — 2026-07-31 — P1 Safe Module Lifecycle and Technical Infrastructure

Trigger: `P0.5 ACCEPTED — P1 AUTHORIZED.`
Mode: implementation + controlled lifecycle verification on the development store.
**P2 not started. No business entity created.**

### 1. Preflight (all confirmed, no drift)

| Check | Result |
| --- | --- |
| Store path | `/home/u811419378/domains/twiza.pro/public_html` ✅ |
| PrestaShop / PHP / MariaDB | 8.2.0 / 8.1.34 / 11.8.8, prefix `qb0j_` ✅ |
| Git branch / HEAD | `master` / `48ba345d` — **matches the expected HEAD** ✅ |
| Working tree | Only `M modules/orderdeliverydocs` — the known pre-existing gitlink (R-05), not new drift ✅ |
| `P0_LOCK` | `true` at `twizasolidarity.php:36` ✅ |
| Module installed | No — 0 rows ✅ |
| `ts_*` tables / `TS_*` config / `AdminTs*` tabs | 0 / 0 / 0 ✅ |
| Counters | orders 595 · customers 1071 · products 69 · stock_available 77 rows / **19 582 units** ✅ |
| HTTP | front 200 · back office 200 ✅ |
| `quickorder` unchanged | Files dated 2026-05-05 / 2026-06-04; `git diff` against baseline `820ba63e` empty ✅ |
| `.gitignore` | Secrets, PII and `*.sql.gz` still excluded ✅ |

### 2. Mandatory fresh backup

| Property | Value |
| --- | --- |
| Path | `/home/u811419378/twiza-backups/twiza-db-20260731-161720.sql.gz` |
| Size | **6 254 092 bytes** (6.0 MB gzip) |
| Location | Outside `public_html` ✅ |
| Permissions | `0600` (`-rw-------`) ✅ |
| `gzip -t` | PASS ✅ |
| Trailer | `-- Dump completed on 2026-07-31 16:17:22` ✅ |
| `CREATE TABLE` count | 372 ✅ |
| Tracked by git | **No** ✅ |
| Credentials printed | **No** — read into a temporary 0600 defaults-file, shredded afterwards ✅ |

### 3. What was implemented

Module **0.1.0-p0 → 0.2.0**, schema version **1**, `P0_LOCK` removed.

- `config/autoload.php` — PSR-4 for `Twiza\Solidarity\`, composer autoloader if present.
- `src/Infrastructure/Installation/` — `Installer`, `SchemaInstaller`, `TabInstaller`,
  `ConfigurationInstaller`, `InstallJournal`, `UninstallPolicy`.
- `src/Infrastructure/Persistence/SchemaVersionRepository` — append-only registry (ADR-022).
- `src/Infrastructure/PrestaShop/Logger` — thin `PrestaShopLogger` wrapper with redaction.
- `src/Service/DiagnosticsService` — read-only health report.
- `controllers/admin/AdminTwizaSolidarityController` + `views/templates/admin/health.tpl` + CSS.
- `sql/install.sql` — one technical table, `PREFIX_`/`ENGINE_TYPE` placeholders.
- FR + AR XLIFF catalogues, 76 units each, domain `Modules.Twizasolidarity.Admin`.
- `tests/` — dependency-free runner, 13 tests / **131 assertions**.

`src/Domain/` and `src/Application/` were **deliberately not created** — P1 has no domain entity and
no use case, and P1.2 forbids empty layers built for appearance.

### 4. Controlled lifecycle verification

Six snapshots captured. Full matrix in `P1_MODULE_LIFECYCLE.md` §7.

Install → disable → enable → standard uninstall → reinstall, all successful. Store counters
**identical at every snapshot**. Schema fingerprints of `orders`, `order_detail`, `customer`,
`product`, `stock_available`, `qo_notifications`, `cooperative` **identical across all six phases**.
Total table count 372 → 373 and never further.

### 5. Two defects found by the live run, both fixed

| # | Defect | Fix |
| --- | --- | --- |
| 25 | **Orphan module row when `parent::install()` throws.** PrestaShop writes the module row, then calls `enable()` → `loadBuiltInTranslations()` → needs the Symfony container. When it threw, the row survived and every later install was refused with "already installed" | `install()` now catches `Throwable` from `parent::install()` and removes the partial row (commit `9485cc33`) |
| 26 | **`ModuleCore::trans()` is protected.** The admin controller called `$module->trans(...)` from controller scope — this would have fataled on the first render of the health page | Added public `TwizaSolidarity::t()`; the controller routes through it (commit `9485cc33`) |

Neither was visible to static tests. This is exactly what P1.13 exists to catch.

### 6. Two test failures that were genuine signal

The first suite run had 2 failures out of 125 assertions:

- `Logger.php` hard-coded `qb0j_log` **in a docblock** → fixed the comment to `<prefix>log`. A real,
  if minor, defect.
- `UninstallPolicy.php` "contained" `TRUNCATE` and `DROP TABLE` — in **policy prose**, not code. Here
  the *test* was wrong, so it was sharpened: it now strips comments via `token_get_all()` before
  scanning, and additionally asserts that `UninstallPolicy` performs **no database access at all**
  (`Db::`, `->execute(`, `->query(`, `Configuration::deleteByName`, `pSQL(`). That is a stronger
  guarantee than the original check.

Final: **131 assertions, 131 passed, 0 failed.**

### 7. Verification commands executed

| # | Command | Result |
| --- | --- | --- |
| 1 | `php -l` across all module PHP files | clean ✅ |
| 2 | `composer validate --no-check-publish --no-check-lock` | `./composer.json is valid` ✅ |
| 3 | `php tests/run-tests.php` | 13 tests, **131/131** assertions ✅ |
| 4 | Live install / disable / enable / uninstall / reinstall | all succeeded ✅ |
| 5 | Six state snapshots + schema fingerprints | no store drift ✅ |
| 6 | Health-page data through `DiagnosticsService` | all rows correct ✅ |
| 7 | Credential-leak scan of the diagnostics output | `_DB_PASSWD_`, `_DB_USER_`, `_COOKIE_KEY_` absent ✅ |
| 8 | Smarty render of `health.tpl` | 10 720 bytes, 9 panels, POST form, no unresolved tags, no credential ✅ |
| 9 | FR/AR resolution through PrestaShop's real translator | `fr` → "Version du module", `ar` → "إصدار الموديل" ✅ |
| 10 | `curl` front office / back office | 200 / 200 ✅ |
| 11 | `git status` | changes confined to `modules/twizasolidarity/` ✅ |

### 8. Issues and ambiguities

| # | Issue | Severity | Handling |
| --- | --- | --- | --- |
| 27 | `Module::install()` requires a booted Symfony kernel; a bare `config.inc.php` CLI bootstrap fails with `Kernel Container is not available` | Important | A PrestaShop constraint, not a module defect. The harness now boots `AppKernel` and assigns the **global** `$kernel`, which `SymfonyContainer::getInstance()` reads. Documented in `INSTALLATION.md` §5 |
| 28 | `var/cache/prod` was cleared once during diagnosis of the stale-module-cache symptom | Minor | Documented as safe in `ROLLBACK_PLAN.md` §1.6. Front office returned 200 in 1.56 s after rebuild. No data affected |
| 29 | No PHPUnit on the host and no isolated test database | Important | Dependency-free runner over pure PHP structure + policy; anything needing a live PrestaShop is covered by the P1.13 lifecycle run |

### 9. Explicitly NOT done in P1

- **No business entity**: no cooperative, geography, sales point, storage location, offer, purchase
  price, batch, movement, reservation, inventory sync, quality inspection, availability, cart
  context, allocation, fulfilment, replenishment, settlement, badge or kiosk.
- **Zero hooks registered** (ADR-023). No order, cart, product, stock, customer or front-office hook.
- **No customer-facing output.** No front controller, no front template.
- **No scheduled job, no API, no web service.**
- **`quickorder` not modified** — not one byte.
- **PrestaShop core not modified.** No override added, removed or edited.
- **No other module modified**; none disabled, enabled or uninstalled.
- **No tax, product, order or customer data changed.** No mass update.
- **No destructive purge implemented or executed.**
- **Nothing pushed to any git remote** — no remote is configured.

---

## Session — 2026-07-31 — P2 Cooperatives and Geographic Reference Data

Trigger: `P1` accepted, P2 authorised. Mode: implementation + controlled migration verification.
**P3 not started. No sales point, storage location, offer, price or stock created.**

### 1. Preflight (all confirmed)

| Check | Result |
| --- | --- |
| Path / PS / PHP / MariaDB / prefix | as baselined ✅ |
| Branch / HEAD | `master` / **`e3480f72`** — matches expected ✅ |
| Working tree | only `M modules/orderdeliverydocs` (known gitlink, R-05) ✅ |
| Module | installed, enabled, **0.2.0**, schema **1** ✅ |
| P1 tests | 131/131 ✅ |
| HTTP | front 200 · admin 200 ✅ |
| Counters | orders 595 · customers 1071 · products 69 · stock 77 rows / 19 582 units ✅ |
| `quickorder` / core / theme / overrides | `git diff` against `820ba63e` empty for all ✅ |

**Fresh backup:** `/home/u811419378/twiza-backups/twiza-db-20260731-164906.sql.gz` — **6 251 933
bytes**, outside `public_html`, `0600`, `gzip -t` PASS, trailer `-- Dump completed on 2026-07-31
16:49:08`, not tracked by git, no credential printed.

### 2. What was implemented

Module **0.2.0 → 0.3.0**, schema **1 → 2**.

- **8 business tables**: `ts_geo_region`, `ts_geo_province`, `ts_geo_city`, `ts_cooperative`,
  each with a `_lang` table. No foreign keys, no cascades.
- **Domain layer**: `AreaType`, `GeographyValidator`, `CooperativeStatus`, `VerificationStatus`,
  `ExternalLink`, `CooperativeValidator` — pure PHP, no I/O, fully testable without a database.
- **Persistence**: `GeographyRepository`, `CooperativeRepository`, `IntegrityRepository`.
- **Installation**: `RegionSeeder` (12 regions), extended `SchemaInstaller` and `TabInstaller`.
- **Migration**: `upgrade/upgrade-0.3.0.php`.
- **Back office**: `AdminTsGeography`, `AdminTsCooperatives` + two templates.
- **Diagnostics**: 12 read-only integrity checks on the health page.
- **Translations**: FR and AR extended to **255 units each**.
- **Tests**: 13 → **24 tests**, 131 → **364 assertions**.

`src/Application/` deliberately **not created** — P2's use cases are thin, and P2.7 forbids empty
layers built for appearance.

### 3. Controlled migration verification

Five snapshots. Full matrix in `P2_MIGRATION.md` §5.

Upgrade → re-run (idempotency) → CRUD → standard uninstall → reinstall. All succeeded.

- **Uninstall retained everything**: 9 tables, 12 regions, 36 translations, 1 province, 1 city,
  1 cooperative, 2 schema-history rows, `TS_SCHEMA_VERSION`. Removed: 3 tabs, 2 config keys.
- **Reinstall duplicated nothing**: still 12 regions (not 24), 2 history rows (not 3), 3 tabs.
- **Store counters identical at all five snapshots.** Total tables 373 → 381 (+8), never further.
- **Schema fingerprints identical in all five phases** for `orders`, `order_detail`, `customer`,
  `product`, `stock_available`, `qo_notifications` **and the three legacy `cooperative*` tables**.

CRUD verification: province and city created; a city whose province sat in another region was
correctly refused; cooperative created with no validation errors; **activation refused while
`draft`**; allowed after `approved`; deactivated; archived (record retained, `active = 0`); no
`delete()` method exists on either repository.

Integrity report: **0 problems across all 12 checks.**

### 4. Verification records left on the store — documented, not hidden

| Record | Identifier | State |
| --- | --- | --- |
| Province | `TEST-KHEMISSET` | **disabled** |
| City | `TEST-TIFLET` | **disabled** |
| Cooperative | `TEST-COOP-01` | **archived**, inactive |

They are retained rather than deleted because deleting them would require exactly the destructive
path this design refuses to build (ADR-026, ADR-027). All three are inert. Recorded in
`P2_MIGRATION.md` §9.

### 5. Legacy review (read-only, no import)

Surveyed all 9 `cooperativemaker` records. Findings: **9 of 9 Arabic names are byte-identical to the
French** (titles were never translated, though descriptions were); **8 of 9 names carry whitespace
damage**; casing is inconsistent; **no duplicates**; all 9 share `id_territoire = 11`, which is a
**CMS page id, not a geographic entity**; no legal name, ICE, phone, email or address exists in the
source at all.

Conclusion recorded in `P2_LEGACY_COOPERATIVE_REVIEW.md`: only the French name, the descriptions and
a *probable* region (`MA-04`) can be carried across with any confidence. **No link was created** —
that is the human review task the P2 gate asks for.

### 6. Issues encountered

| # | Issue | Severity | Handling |
| --- | --- | --- | --- |
| 30 | `Module::initUpgradeModule()` returned false despite a clear version gap: it gates on `$module->installed` and `$module->database_version`, which the Back Office populates when building the module list and a bare CLI bootstrap leaves null | Important | Same class of CLI-harness gap as P1's kernel issue. The harness now sets both from the module table before delegating to PrestaShop's own machinery. Documented in `P2_MIGRATION.md` §7. **Not a module defect** |
| 31 | The CRUD harness could not resolve module classes | Minor | The module's PSR-4 autoloader registers only when the module class loads; the harness now instantiates the module first |
| 32 | Test 22 initially failed: `CREATE TABLE` counted 10, not 9 | Minor | **Real flaw in my test.** The SQL file header describes the `IF NOT EXISTS` rule in prose. Fixed by stripping SQL block comments before counting |
| 33 | Test 22 initially failed on `array_keys(TABLES_BY_SCHEMA_VERSION)` returning ints | Minor | **Wrong assumption in my test.** PHP normalises numeric-string array keys to integers. Corrected, and an extra assertion now proves a string lookup still resolves |
| 34 | The AR translation catalogue silently gained 0 units on the first generation run while FR gained 179 | Minor | Detected by a parity check, not assumed. Regenerated from an explicit map; both catalogues now hold 255 units with 0 empty targets and 254 Arabic-script targets |

### 7. Explicitly NOT done in P2

- **No sales point, storage location, warehouse, offer, purchase price, ownership mode, stock,
  batch, movement, reservation, inventory sync, quality inspection, availability, cart context,
  allocation, fulfilment, replenishment, settlement, badge or kiosk.**
- **Zero hooks registered** — unchanged from P1.
- **No customer-facing output.** No front controller, no front template.
- **No import from `cooperativemaker`**, no automatic link, and no modification or deletion of any
  legacy row. Their schema fingerprints were identical before and after.
- **No foreign key** to any legacy table.
- **No hard delete** implemented for any entity.
- **`quickorder` not modified** — not one byte.
- **PrestaShop core, theme, other modules and overrides unchanged.**
- **No destructive purge** implemented or executed.
- **Nothing pushed to any git remote.**

---

## Session — 2026-07-31 — P2.5 Cooperative Baseline and Test-Data Closure

Trigger: `P2 PARTIALLY ACCEPTED — TECHNICAL IMPLEMENTATION ACCEPTED, BASELINE CLOSURE REQUIRED`.
**P3 not started. No P3 entity created.**

### 1. Preflight — all confirmed, no drift

Path, branch and **HEAD `dbae9573`** as expected · working tree carried only the known
`M modules/orderdeliverydocs` gitlink · module **0.3.0**, schema **2**, installed and enabled ·
P2 suite **364/364** · front 200, admin 200 · counters 595/1071/69/77 (19 582 units) · 12 regions,
0 duplicate codes, 36 translations · the three verification records in their documented states ·
legacy 9/27/12 with `MAX(date_upd)` unchanged · `quickorder`, core, theme, overrides and
`cooperativemaker` all showing an empty diff against baseline `820ba63e`.

**Backup:** `/home/u811419378/twiza-backups/twiza-db-20260731-173504.sql.gz` — 6 254 133 bytes,
outside `public_html`, `0600`, `gzip -t` PASS, trailer `-- Dump completed on 2026-07-31 17:35:06`,
381 tables, not tracked by git.

### 2. What was built

- **Guarded deletion** (ADR-030) — `DeletionOutcome` with four outcomes;
  `deleteRegion/deleteProvince/deleteCity`; usage re-checked inside the transaction under
  `SELECT … FOR UPDATE`; translations and row deleted together; ownership whitelist; seeded regions
  protected before *and* inside the transaction. Controller requires POST + delete permission +
  explicit confirmation.
- **`FixtureCleaner`** (ADR-032) — CLI-only, `TEST-` marker only, exact code, archived + inactive +
  unlinked + zero usage. Plus `bin/cleanup-fixtures.php` with `--list` and `--dry-run`.
- **Six new integrity checks** — 12 → **18**, still `SELECT`-only.
- **Manual-link readiness** — `idByExternalLink()` names the clashing record;
  `resolveExternalLink()` returns five live states; the form states the link is informational and
  **not synchronised**.
- **ADR-030, ADR-031 (no-FK strategy), ADR-032.**
- **Legacy decision matrix** — all nine records.

### 3. Cleanup performed — audit trail

| # | Action | Path | Outcome |
| --- | --- | --- | --- |
| 0 | `--cooperative=COOP-ALQODS` (guard demo) | FixtureCleaner | **FAILED** — not a fixture code |
| 1 | `TEST-COOP-01` | FixtureCleaner (CLI) | **DELETED** — id 1 + 2 translations |
| 2 | `TEST-TIFLET` (city, now unused) | guarded delete | **DELETED** |
| 3 | `TEST-KHEMISSET` (province, now unused) | guarded delete | **DELETED** |

Order mattered — the cooperative referenced the city, which referenced the province. **No ad-hoc SQL
at any point.**

Guarded-delete behaviour demonstrated live: unused city **DELETED** · unused province **DELETED** ·
repeat **NOT_FOUND** · used province **BLOCKED_IN_USE** `{"cooperatives":1,"cities":1}` · used city
**BLOCKED_IN_USE** `{"cooperatives":1}` · seeded `MA-04` and `MA-01` **PROTECTED_SEED** · used region
with an empty seed list still **BLOCKED_IN_USE** · orphan translations **0**.

### 4. Resulting baseline

`TEST-*` 0/0/0 · regions **12** · region translations **36** · provinces/cities/cooperatives 0/0/0 ·
orphan translations **0** · duplicate region codes 0 · **18 checks, 0 problems** · store counters
unchanged · legacy 9/27/12 with `MAX(date_upd)` still `2026-07-13 19:36:06` · TWIZA→legacy links **0**.

### 5. Issues encountered

| # | Issue | Severity | Handling |
| --- | --- | --- | --- |
| 38 | **`FOR UPDATE` silently broken** — PrestaShop appends `LIMIT 1` to `getValue()`/`getRow()`, a syntax error after `FOR UPDATE`. Every guarded delete failed with MariaDB 1064 | **Important** | Real defect, found only by running it. The locking read now uses `executeS()`, which appends nothing. `quickorder` carries a comment about the same trap |
| 39 | An error message read like SQL — `'Refused to delete from an unmanaged table.'` tripped the destructive-SQL scanner | Minor | Reworded. A scanner that cannot tell prose from a statement will eventually be silenced, so the ambiguity was removed rather than the check weakened |
| 40 | Test 28 flagged `CASCADE` in two files — both in **comments** explaining that no cascade exists | Minor | **My test was crude.** It now strips comments before scanning, like the other source scanners |
| 41 | Test 34 counted document strings and got 10 where it expected 9 — the summary tables reuse the same column headings | Minor | **My test was crude.** It now parses each `### ID n` section and checks that block, which is a stronger assertion anyway |
| 42 | Test 27 broke when I reworded the error message it was matching | Minor | The assertion now checks the ownership-whitelist **logic**, so rephrasing a message cannot silently disable the guard |
| 43 | A first verification run left `TEST-DISPOSABLE-*` behind when the deletes failed, so re-creating them collided with the unique code index | Minor | The harness now adopts existing disposable rows instead of recreating them; both were removed by the guarded path in the same run |

### 6. Explicitly NOT done in P2.5

- **No P3 entity** — no sales point, storage location, offer, price, stock, batch, movement,
  reservation, fulfilment, settlement, badge or kiosk. Still 9 owned tables, 8 business tables,
  schema **2**.
- **No hook.** Still zero.
- **No front-office output.**
- **No schema change to add foreign keys** (ADR-031 §7).
- **No general hard delete for cooperatives** — archive-only stands.
- **No import, and no external link created** — not one `external_source` was populated.
- **No modification of `quickorder`, core, the theme, `cooperativemaker`, `orderdeliverydocs`, or
  any existing override.**
- **No standard uninstall** — lifecycle behaviour did not change, so there was nothing to re-verify.
- **Nothing pushed to any remote.**

---

# P3 — Sales Points and Storage Locations

**Date.** 2026-07-31 · **Module** 0.3.0 → **0.4.0** · **Schema** 2 → **3**
**Branch.** `master`, starting from `42afd033`. **Nothing pushed to any remote.**

## 1. Preflight

Baseline verified against the brief before any change: HEAD `42afd033`, module
0.3.0, schema 2, 37 tests / 539 assertions, 12 regions, 0 provinces, 0 cities, 0
cooperatives, 0 `TEST-*` records, 0 hooks. The only working-tree entry was the
known, authorised `modules/orderdeliverydocs` — not touched at any point.

No drift. A fresh database backup was taken and verified via
`/home/u811419378/twiza-backups/backup-db.sh` before the first modification.

## 2. What was built

| Layer | Added |
| --- | --- |
| Domain | `PointType`, `Capabilities`, `SalesPointStatus`, `LocationType`, `OpeningHours`, `SalesPointValidator` |
| Application | `DefaultFulfilmentService` — the layer's first inhabitant, and it earned its place |
| Persistence | `SalesPointRepository`, `SalesPointIntegrityRepository` |
| Back Office | `AdminTsSalesPointsController`, `salespoints.tpl` |
| Migration | `upgrade/upgrade-0.4.0.php`, five tables in `sql/install.sql` |
| Maintenance | `FixtureCleaner::removeSalesPointFixture()`, `--sales-point` / `--location` |

Seven ADRs, 033 to 039. Five new documents. 117 FR and 117 AR translation units.

## 3. The decisions that shaped it

**Capabilities, not type.** The obvious model — a type that implies what a point
may do — breaks on the first hybrid case, and special cases on a type column are
how a schema rots. The type is now descriptive and six explicit booleans decide.
A test asserts nothing outside `PointType` branches on the type, so the
separation cannot erode quietly.

**No quantity in a storage location.** One column would have been trivially
useful to P4 and immediately wrong: no product, no unit, no movement history.
It is refused at the schema, in the validator's forbidden-field list, and in a
test.

**No delete for a sales point.** Not merely no button — `SalesPointRepository`
exposes no delete method at all. From P5 a deleted point orphans orders.

**The default fulfilment point is a configuration key.** An `is_default` column
can be true on two rows; a key cannot. Uniqueness became structural rather than
an invariant somebody has to maintain.

## 4. Live verification

Every rule was exercised against the production database using `TEST-` fixtures,
then the fixtures were removed:

- migration 2 → 3 applied; **a second run was a no-op**
- `MAIN` created exactly once; not resurrected on re-save
- close-before-open, and a closed day carrying times, both refused
- duplicate location code refused
- default fulfilment refused while draft/inactive, accepted once active and
  fulfil-capable, and it blocked the status change afterwards
- capability dependencies enforced in both directions
- region deletion blocked by `{"sales_points":1}`
- fixture cleanup blocked while active, blocked while locations existed, then
  succeeded in dependency order

**Store data untouched by the module.** Customers 1071, products 69, legacy
`cooperative` 9 / `cooperative_lang` 27 / `cooperative_product` 12 — with MD5
schema fingerprints identical before and after for every store table.

**Three counters moved, and it was a customer, not us.** Order **#900** was
placed through `quickorder` at 22:57 while P3 was in progress: orders 595 → 596,
`qo_notifications` 540 → 541, `stock_available` 19,582 → 19,581 units. That is a
sale on a live shop, and it is worth recording explicitly — a phase report that
claimed "all counters unchanged" would have been either wrong or the product of
not looking. Nothing in P3 writes to `orders`, `stock_available` or
`qo_notifications`, and a test asserts no module file contains a write against
any of them.

Final baseline: 0 `TEST-*` records, 12 regions, 0 orphan translations, 37 checks
/ 0 problems, default fulfilment cleared.

## 5. Defects found and fixed

| # | What | Severity | Resolution |
| --- | --- | --- | --- |
| 44 | The P3 strings resolved to English in both locales — the FR/AR catalogues had never received them | Moderate | 117 units added per locale (372 each, no empty target). Found by a render check that printed the resolved string, not by assuming the file was complete |
| 45 | Even after the catalogues were correct, the strings still resolved to English | Moderate | Symfony caches compiled catalogues in `var/cache/prod/translations` and does **not** re-check resource freshness in prod. Cleared the six regenerable catalogue files; they rebuilt on the next request. Front and admin both returned 200 afterwards |
| 46 | Test 48 asserted a capability rule that was never actually broken | Minor | **My test was wrong.** `$a + $b` keeps the left operand's key, so withdrawing `can_store_stock` never withdrew it. `array_merge()` |
| 47 | Tests 50, 51, 56, 58, 59, 60, 67 asserted against method names, parameter names, index names and error strings that differ from the implementation | Minor | **My tests were wrong, seven times.** Each now asserts against the real structure — for example the `MAIN` gate lives in `save()`, its only caller, not inside `ensureMainLocation()` |
| 48 | Test 63 asserted `controllers/front` does not exist; it does, holding P1's `index.php` guard | Minor | **My test was wrong.** It now asserts the directory holds nothing but that guard — which is the actual guarantee |

## 6. Seven P1/P2 tests were rescoped, deliberately

Tests 3, 6, 7, 10, 20, 22 and 36 pinned the pre-P3 baseline: two versions, the
tab and configuration inventories, the owned-table counts, the schema-version
map. They were correct when written and P3 legitimately moved what they measure.

Each was updated to the new baseline with its **intent unchanged**. Test 36 is
the one worth naming: it read *"P2.5 introduced no P3 entity"*. Since P3 has now
landed, it now guards the **P3/P4** boundary instead — the same job, one phase
further on. Test 22's table count is now derived from the schema registry rather
than hard-coded, so the next migration will not need to touch it.

Final: **71 tests / 899 assertions, all passing.**

## 7. Explicitly NOT done in P3

- **No P4 entity** — no stock, quantity, batch, movement, reservation, offer,
  fulfilment, settlement, badge or kiosk table. 14 owned tables, 13 business
  tables, schema **3**.
- **No relation to a product or a cooperative** — neither P3 table carries
  `id_product` or `id_ts_cooperative`, and the validator rejects both as posted
  keys.
- **No hook.** Still zero.
- **No front-office output.** No front controller, no front template.
- **No foreign key and no cascade** — ADR-031 stands.
- **No P3 fixture left behind.**
- **No modification of `quickorder`, core, the theme, `cooperativemaker`,
  `orderdeliverydocs`, or any existing override.**
- **Nothing pushed to any remote.**

---

# P3.5 — Sales Point Architecture Conformance Closure

**Date.** 2026-07-31 · **Module** 0.4.0 (unchanged) · **Schema** 3 (unchanged)
**Branch.** `master`, from `2e68a843`. **Nothing pushed to any remote.**

## 1. Preflight

All fourteen required checks passed: HEAD `2e68a843`, module 0.4.0 / schema 3,
installed and enabled, 71 tests / 899 assertions, FO and BO both HTTP 200, 0
sales points, 0 storage locations, 0 `TEST-` fixtures, 0 hooks, working tree
clean except the authorised `modules/orderdeliverydocs`. A fresh backup was taken
and verified (`twiza-db-20260731-222813.sql.gz`, gzip OK, 386 tables).

Counters were read from the actual post-order baseline, not reset to P2 values:
orders **596**, `qo_notifications` **541**, `stock_available` 77 rows / **19,581**
units, customers 1071, products 69 — the state left by real order #900.

## 2. The finding

The review asked whether four concerns each had one authoritative representation.
`SHOW CREATE TABLE` answered all four:

- `ts_sales_point` — 25 columns, **no** `is_default_fulfilment`, no
  `is_default_fulfillment`, no equivalent boolean;
- `ts_storage_location` — 8 columns, **no** `is_sellable`;
- `ts_sales_point_hours` — 7 columns, relational, **no JSON or TEXT column**;
- `TS_DEFAULT_SALES_POINT_ID` present in configuration, empty, nullable.

**The schema was already right.** The contradiction was in `DOMAIN_MODEL.md`,
which still listed the rejected P0 design under **Key fields** and
**Invariants**. In P3 I had added a corrective note *above* that text instead of
rewriting it — which is precisely the "ambiguous caveat" this phase forbids, and
it is what the reviewer read. The sketch has now been replaced by the built
schema, with the rejected design kept as a short labelled history note.

## 3. No corrective migration

P3.5.2 lays out a migration path *if the column exists*: 0.4.1 / schema 4, an ADR
for the destructive exception, a verified backup, proof nothing depends on the
column. **The column does not exist**, so none of it applies. Creating a schema 4
that drops nothing would be a migration to run, verify and carry forever in
exchange for zero change. The module stays 0.4.0 / schema 3.

What replaces it is enforcement, in two layers that fail differently: tests
assert the absences against `install.sql`; four new diagnostics assert them
against `SHOW COLUMNS` on the live database. A test cannot see a column somebody
adds by hand after deployment. The diagnostic can.

## 4. Two real code drifts

| # | What | Why it mattered | Fix |
| --- | --- | --- | --- |
| 49 | The BO computed a derived view variable named `is_sellable` | Nothing persisted it, but the name is indistinguishable from a column and would be the first thing a future reader tried to add to the schema | Renamed `sellable_by_type`; `sellable_eligible_now` added alongside it, backed by the new `SellableEligibility` domain class |
| 50 | `PointType::suggestedCapabilities()` was documented as pre-filling the create form — **nothing in production called it**, only a test did | Documentation described behaviour that did not exist. Worse, dead code shaped exactly like "type grants capabilities" is what someone eventually wires into the save path | Wired as an explicit client-side preset button, create form only. The save path still reads only submitted checkboxes; test 81 asserts it never consults the presets |
| 51 | 24 Back Office strings had no FR/AR translation unit — a gap I left in P3 | Both locales fell back to English on the sales points screen | All 26 added (24 pre-existing + 2 new); catalogues now 402 units each, 0 empty targets |

## 5. Test-boundary audit — one guarantee had been weakened

Reconstructed the seven P3-rescoped tests from `git show 42afd033:…`. Six moved a
*measurement* without weakening a *guarantee*. One did not:

**Test 20** had asserted `no "ts_sales_point" table is owned in P2`. P3 removed
that clause, correctly — the table now exists — but nothing then asserted *when*
it became legitimate. **Test 36** lost the same boundary when it was retitled
from the P2.5/P3 guard to the P3/P4 guard.

Restored by new tests 86 and 87, which pin the schema-1 and schema-2 slices and
assert every table belongs to exactly one schema version. Stated that way, the
boundary survives the phase that creates the table — where "X does not exist
yet" expires and gets deleted, "X belongs to schema 3" does not.

Test 22's hard-coded `assertSame(9, $creates)` now derives its expectation from
the schema map, so the next migration cannot make it pass by editing a literal.

## 6. Defects in my own new tests

| # | What | Resolution |
| --- | --- | --- |
| 52 | Tests 74 and 77 flagged `SalesPointIntegrityRepository.php` for *naming* the forbidden columns | **My test was crude.** That file's job is to hunt for those names. Exempted — but only after adding an assertion that pins every mention to inside the detector method, so the exemption cannot hide a real use |
| 53 | Test 80 flagged `SalesPointValidator` and `salespoints.tpl` for "branching on point_type" — those are `isValid()` and the `<select>` marking its current option | **My test was crude**, and would have forbidden two uses the brief explicitly allows. Replaced with a scan for a type-conditional whose body *assigns a capability*, plus a positive assertion that validation and filtering are still present — so it cannot pass by nothing reading the type at all |
| 54 | Test 96 flagged `DECISIONS.md` and the as-built audit for quoting the rejected designs | **My test was crude.** A document must be able to write down what was rejected. Now scans per line with a rejection-marker exemption, over a two-line window because prose wraps |

## 7. Explicitly NOT done in P3.5

- **No corrective migration**, because there was nothing to correct in the schema.
- **No schema version 4.** Still 3.
- **No module version bump.** Still 0.4.0.
- **No P4 entity**, no hook, no front-office output.
- **No `point_type`/capability mismatch diagnostic** — deliberately. A "shop"
  that cannot sell in store is unusual, not broken, and flagging it would
  reintroduce the coupling ADR-034 removed.
- **No modification of `quickorder`, core, the theme, `cooperativemaker`,
  `orderdeliverydocs`, or any existing override.**
- **Nothing pushed to any remote.**

---

# P4 — Cooperative Product Offers

**Date.** 2026-07-31 · **Module** 0.4.0 → **0.5.0** · **Schema** 3 → **4**
**Branch.** `master`, from `1b4bb798`. **Nothing pushed to any remote.**

## 1. Preflight

All fifteen checks passed: HEAD `1b4bb798`, module 0.4.0 / schema 3, installed
and enabled, 96 tests / 1370 assertions, FO and BO 200, 12 regions, 0 provinces,
0 cities, 0 TWIZA cooperatives, 0 sales points, 0 storage locations, 0 `TEST-`
fixtures, 0 hooks, tree clean except the authorised `orderdeliverydocs`.

Post-order baseline recorded as the real baseline: orders **596**, customers
1071, products 69, `stock_available` 77 rows / **19,581** units,
`qo_notifications` **541**, legacy cooperative 9/27/12. Order **#900** present.

Backup `twiza-db-20260731-225706.sql.gz`: `0600`, outside `public_html`,
`gzip -t` OK, 386 tables, `-- Dump completed on 2026-07-31 22:57:08`, untracked.

## 2. What was built

Two tables. `CooperativeProductOffer` with the acquisition price, order limits,
preparation window, capacity, supply mode, status and eligibility; and
`ts_offer_price_history`, append-only.

Domain: `SupplyMode`, `OfferStatus`, `OfferEligibility`, `CapacityPeriod`,
`OfferValidator`. Application: `CooperativeStateCascade`. Infrastructure:
`OfferRepository`, `OfferIntegrityRepository`, and `ProductCatalogue` — the
module's only, strictly read-only, window onto the PrestaShop catalogue.

Eleven ADRs (041–051), six new documents, 132 FR/AR translation units per
locale, 24 diagnostics, 27 tests.

## 3. Decisions worth restating

**An offer, not a seller-owned product.** The catalogue is central; a name
containing "Product" invites a later phase to give it a price, then stock, then
a page. The name is a design constraint (ADR-042).

**No foreign key to the catalogue.** `ON DELETE RESTRICT` would let TWIZA veto a
merchant deleting a product; `CASCADE` would destroy offers and, from P5, the
settlement history hanging off them. A deleted product now leaves a **reportable,
un-activatable** offer instead (ADR-041).

**0, not NULL, for a product-level offer.** MariaDB treats NULLs as distinct
inside a UNIQUE index, so NULL would have permitted unlimited duplicate general
offers for the same cooperative and product — the exact duplicate the index was
meant to prevent (ADR-043).

**Capacity is not stock, and the preparation window is not a delivery promise.**
Both are the kind of field that quietly becomes something else two phases later,
so both are documented as what they are not, and tested for it (ADR-047, ADR-048).

**The cascade deactivates rather than blocks.** An operator who discovers a
problem must be able to suspend a cooperative *now*, not after clearing forty
offers by hand — and blocking would leave the dangerous state in place for as
long as the clean-up took.

## 4. Defects found and fixed

| # | What | Severity | Resolution |
| --- | --- | --- | --- |
| 55 | `ModuleCore::$_errors` is **protected** in PS8, so the `$module->_errors[] = …` idiom used by every migration since P1 is a **fatal Error** from an `upgrade_module_*()` function | **Moderate** | Only fires on a failure path — where the fatal would replace the error it was reporting. Added the public `TwizaSolidarity::addUpgradeError()` and converted all three migrations (22 call sites). A test now asserts no upgrade file touches `$_errors`. Found because the verification harness hit it first |
| 56 | The opening price-history row stored `0.000000` instead of NULL | **Moderate** | PrestaShop's `Db::insert()` writes `''` for a PHP null unless `$null_values = true`, and a DECIMAL column reads `''` back as 0. The "opening price" semantics were silently lost. The same flag also fixes `maximum_quantity` and the capacity columns, where a null became `0` and would have read as "maximum below minimum". **Found by live verification, not by reading the code** |
| 57 | `SchemaInstaller::OWNED_TABLES` did not list the two new tables | Minor | Caught by the test suite. Uninstall consults this list to know what it must never touch, so the omission would have made both P4 tables invisible to the retention policy |
| 58 | A stray backslash in a `GROUP_CONCAT` made the combination query invalid SQL | Minor | Caught by running it against live data rather than trusting `php -l` |

## 5. Defects in my own tests

| # | What | Resolution |
| --- | --- | --- |
| 59 | Test 118 flagged `ProductCatalogue` for containing "TRUNCATE" | **My test was crude.** The class reports whether results were `truncated`, and "truncated" contains "truncate". Now matches the SQL statement forms |
| 60 | Test 122 flagged `CooperativeRepository` for reading the legacy table | **My test was crude.** The P2 external-link resolver reads it deliberately, read-only. The check now forbids *writes* and import routines, which is the actual rule |
| 61 | Test 28 flagged `CooperativeStateCascade.php` for containing "CASCADE" | **My test was crude** — and backwards: that class exists precisely to avoid a database cascade. It now matches `ON DELETE/UPDATE CASCADE` and `FOREIGN KEY`, plus a positive assertion that the service exists |
| 62 | Tests 19 and 28 read `install.sql` without stripping comments, so my new prose "carries NO database foreign key" read as a foreign key | **My tests were crude.** Both now strip SQL comments, as the other scanners already did |

## 6. Six earlier tests rescoped

Tests 3, 6, 10, 22, 36, 39, 71 and 90 pinned the pre-P4 baseline. Each was moved
to the new measurement with its guarantee intact, per the discipline set in
`P3_5_TEST_BOUNDARY_AUDIT.md`. Tests 36 and 90 now guard the **P4/P5** boundary,
and test 39 derives its table count from the schema registry rather than a
literal — so the next migration cannot make it pass by editing a number.

Final: **123 tests / 1761 assertions, all passing.**

## 7. Live verification

A fixture cooperative (`TEST-COOP-P4`, approved + verified + active) and two
fixture offers exercised: validation, opening price history with a NULL
`old_price`, a price change appending exactly one row, a no-change save
appending none, a combination offer on product #1235, duplicate rejection in
both the validator and the repository under lock, four kinds of invalid
combination, five activation blockers, the cascade deactivating an active offer,
and the usage guard returning `BLOCKED_IN_USE` with `{"offers":2}`.

Fixtures were then removed in dependency order — price history with its offer,
then offers, then the cooperative. Diagnostics: **65 checks, 0 flagged**.

**No product was modified.** Counters after: orders 596, customers 1071,
products 69, `stock_available` 77 / 19,581, `qo_notifications` 541, legacy
9/27/12 — identical to the preflight baseline.

## 8. Explicitly NOT done in P4

- **No stock, batch, movement, reservation, inventory or transfer** — 16 owned
  tables, 15 business tables, schema **4**.
- **No sales point or storage location relationship** on an offer.
- **No availability aggregation, allocation, fulfilment, replenishment,
  settlement or commission.**
- **No customer-facing seller selection, storefront, product-page output or
  quick-order integration.**
- **No hook.** Still zero. The `displayAdminProductsExtra` collision risk noted
  in the roadmap was avoided rather than mitigated — offers have their own tab.
- **No automatic import from `cooperativemaker`** and **no automatic creation of
  TWIZA cooperatives.**
- **No modification of any real product** — price, stock, tax, reference and
  visibility all untouched.
- **No modification of `quickorder`, core, the theme, `cooperativemaker`,
  `orderdeliverydocs`, or any existing override.**
- **Nothing pushed to any remote.**

---

# P4.5 — Offer Administration and Migration Safety Closure

**Date.** 2026-07-31 · **Module** 0.5.0 (unchanged) · **Schema** 4 (unchanged)
**Branch.** `master`, from `341e9101`. **Nothing pushed to any remote.**

## 1. Preflight

All fifteen checks passed. HEAD `341e9101`, module 0.5.0 / schema 4, installed
and enabled, 123 tests / 1761 assertions, FO and BO 200, 69 products, 0 offers,
0 price-history rows, 0 cooperatives, 0 fixtures, 0 hooks, tree clean except the
authorised `orderdeliverydocs`. Counters as stated: orders 596, customers 1071,
`stock_available` 77 / 19,581, `qo_notifications` 541.

Backup `twiza-db-20260731-233801.sql.gz`: `0600`, outside `public_html`,
`gzip -t` OK, 388 tables, `-- Dump completed on 2026-07-31 23:38:03`.

**Preflight 11 reproduced the defect before anything was changed:**

```
listProducts(): returned=50 total=69 truncated=true
UNREACHABLE from the form: 19 products
ids: 1139, 1168, 1170, 1172, 1174, 1176, 1185, 1188, 1194, 1195,
     1202, 1209, 1217, 1218, 1220, 1224, 1226, 1232, 1234
```

**Preflight 12** confirmed `searchProducts()` existed and **nothing called it** —
the form used `listProducts()` only.

**Preflight 13** confirmed no external access to `$_errors` remains: every
occurrence is `$this->_errors` inside the module class, which is legitimate.

## 2. What this phase actually was

Not a feature request. The P4 report listed the searchable selector under
"Risks and limitations", and that framing was wrong: a form that cannot express
"this cooperative supplies *that* product" for 27% of the catalogue is
incomplete, not merely limited. ADR-052 records the rule that follows — a bound
which excludes data is a defect.

The second issue has the same shape. `$module->_errors[]` fatals from an upgrade
function because the property is protected, and it fatals **only on the failure
path** — so the error that would have explained a failed migration was replaced
by a crash. P4 fixed the idiom; P4.5 had to prove the fix actually holds under
failure, which is a different claim.

## 3. Delivered

| Closure | How |
| --- | --- |
| Every product selectable | paginated search on id, name, reference, EAN, UPC; an exact numeric id bypasses the minimum length, which is what makes coverage complete |
| Secured lookup | three `ajaxProcess*` actions on the Back Office controller — authenticated employee and admin token enforced by the dispatcher, `viewAccess()` re-checked, 403 otherwise, **no front controller** |
| Combination lookup | scoped by construction to the requested product, revalidated at the endpoint and again by the validator on save |
| Migration failure paths | controlled failure driven through all three migrations |
| Null persistence | full audit of every nullable column and its write path |
| Price-history immutability | evidence, plus an explicit statement of what it does not cover |

## 4. Findings

**The selector search was never wired.** Fixed, and the fix goes further than
reconnecting it: the query now escapes LIKE wildcards (`%` alone would otherwise
have matched the whole catalogue), declares `ESCAPE '!'`, and orders by
`active DESC, name ASC, id_product ASC`. The trailing primary key is not
decoration — without a unique tiebreaker two products sharing a name swap
between pages, and the same row is returned twice or skipped.

**Duplicate operator messages.** The failure harness showed each migration
collecting the same sentence twice: a failing step reports its errors, then the
rollback it triggers reports the installer's errors again. `addUpgradeError()`
now deduplicates, so an operator reads one problem rather than wondering
whether two things broke.

**The nullable audit found no remaining defect** — every write path that can
carry a NULL already passes `$null_values = true`. That is a real result rather
than a vacuous one, because the coercion was reproduced empirically first:

```
row 1 (no flag): opens_at='00:00:00'  note=''    maxq='0'
row 2 (flag)   : opens_at=NULL        note=NULL  maxq=NULL
```

A closed day would have persisted as opening at midnight. The audit also
records the writes that *correctly* omit the flag — status-only updates, and
tables with no nullable column — so a future reader does not "fix" them.

## 5. Defects in my own work, again

| # | What | Resolution |
| --- | --- | --- |
| 63 | The controlled-failure harness read `$module->_errors` | It cannot: the property is protected. That is exactly the bug under test, and my harness hit it first — which is how the P4 defect was originally found too |
| 64 | `{l s='…'|@json_encode}` is invalid Smarty | Translated strings are now assigned before the script block and JSON-encoded from variables |
| 65 | The selector diagnostic used `method_exists()` on the admin controller | PrestaShop only autoloads an admin controller when it dispatches to one, so it reported three actions missing on every other page — including the health page itself. It now reads the controller source from disk |
| 66 | Two verification harnesses passed `LIMIT 1` to `getValue()` | PrestaShop appends its own, producing `LIMIT 1 LIMIT 1`. Third time this trap has been hit in this project; it is now in the null-persistence audit as a standing note |
| 67 | Test 126 asserted `ESCAPE '!'` literally | The PHP source escapes the quotes, so the literal never matched. Fixed with a pattern rather than by weakening the assertion |
| 68 | Test 133 carried dead scaffolding — two loops that `unset()` their own variables | Removed. It was left over from an approach I abandoned mid-write and asserted nothing |

## 6. Verification

Twelve P4.5.7 cases, all passing. **19/19** previously unreachable products now
found by search; **69/69** resolve through `describeProduct()`; pagination
collected 18 rows, 18 unique, **0 duplicates**; `%%`, `%a`, `__`, `a%` each
matched 0 rows rather than the whole catalogue; a foreign combination submitted
directly to the validator was refused.

Migration failure paths: all three returned `false`, none fatalled, each
collected one message, **0 tables dropped**, **0 rows changed**.

**No product was modified.** An MD5 fingerprint over every product's
`date_upd`, `active` and `price` was identical before and after.

Fixtures removed; diagnostics **68 checks, 0 flagged**.

## 7. Stated limitation

Price history is append-only **through the application**, and tamper-evident
through diagnostics. It is **not** database-level immutability: the module's
database user holds `UPDATE` and `DELETE` on its own tables, so direct SQL can
still alter a row. Making that impossible would need a separate database user, a
trigger, or per-row hash chaining — none of which is implemented, and saying so
plainly is better than implying a guarantee the code does not make.

## 8. Explicitly NOT done in P4.5

- **No schema change and no migration** — still 0.5.0 / schema 4. No persistence
  defect required one.
- **No stock entity**, no hook, no front-office output, no public API.
- **No product modified** — active state, price, stock, tax group, reference,
  images and combinations all untouched.
- **No modification of `quickorder`, core, the theme, `cooperativemaker`,
  `orderdeliverydocs`, or any existing override.**
- **Nothing pushed to any remote.**

---

# P5 — Stock Batches and the Append-Only Stock Ledger

**Date.** 2026-08-01 · **Module** 0.5.0 → **0.6.0** · **Schema** 4 → **5**
**Branch.** `master`, from `0812198e`. **Nothing pushed to any remote.**

## 1. Preflight

All fifteen checks passed. HEAD `0812198e`, module 0.5.0 / schema 4, installed
and enabled, 138 tests / 1915 assertions, FO/BO 200, 12 regions, 0 cooperatives,
0 sales points, 0 locations, 0 offers, no stock tables, 0 fixtures, 0 hooks.
All 69 products still discoverable through the P4.5 selector (69/69 by search,
69/69 by `describeProduct()`).

Counters: orders 596, customers 1071, products 69, `stock_available` 77 /
19,581, `qo_notifications` 541, legacy cooperatives 9.

Backup `twiza-db-20260801-000739.sql.gz`: `0600`, outside `public_html`,
`gzip -t` OK, 388 tables, valid trailer, untracked.

## 2. The mandatory rollback gate — and what it caught

The gate required proving the created/adopted contract **by execution**, in
isolation, without using the store database as disposable. I built
`tests/InMemoryDb.php`: a `Db` subclass that understands `SHOW TABLES LIKE`,
`CREATE TABLE` and `DROP TABLE` and touches no database at all.

**It found a real defect on the first run.**

`SchemaInstaller::install()` journalled created tables only *after every
statement had succeeded*. A statement failing half way through returned `false`
**before** recording anything as created. `rollbackFailedInstall()` drops
precisely what the journal reports — so it would have dropped **nothing**,
leaving the tables that attempt had already created stranded in the database.

The `"only"` half of the P1 promise held. The `"rolls back"` half did not, and
had not since P1.

Fixed by journalling on every exit path. Re-proven: 13 tables journalled as
created and removed, the adopted table and the registry surviving, one message
collected, no fatal. This is exactly why the gate demanded execution rather
than a reading of the code.

## 3. What was built

Two tables. `StockBatch` with six frozen snapshots and **no quantity column**;
`StockMovement`, append-only, carrying a signed delta and a UNIQUE idempotency
key.

Domain: `BatchStatus`, `MovementType`, `ActorType`, `ReferenceType`,
`IdempotencyKey`, `StockValidator`. Application: `StockLedgerService`.
Infrastructure: `StockRepository`, `StockIntegrityRepository`. Back Office:
`AdminTsStockLedger`.

Eleven ADRs (053–063), nine documents, 147 FR/AR units per locale, 37
diagnostics, 23 tests.

## 4. The decisions that shaped it

**No "set the quantity" operation.** The obvious model is a `quantity` column
that goes up and down; it is also the model that cannot answer "how did we get
here?" and where a lost UPDATE silently destroys stock.

**Idempotency in the schema, not in PHP.** A PHP check can be overtaken by a
concurrent request; two inserts cannot both win a UNIQUE index. This directly
addresses P0's risk R2 — `quickorder` has no idempotency guard, and once stock
hangs off that path a double submit would consume stock twice.

**The balance is recomputed after the lock.** `SELECT SUM(...)` → compare →
`INSERT` is wrong under concurrency: both requests read a sufficient balance and
both write, and nothing errors.

**Transfers stay within one sales point.** A transfer records an outflow and an
inflow at the same instant. Between two locations of one depot that is accurate;
between Casablanca and Agadir it is a lie, and P7's availability would sell
stock that is on a lorry.

**Nothing is written to `stock_available`.** The ledger records *physical*
quantity. What may be *sold* excludes quarantine, damage, returns and
non-sellable locations — and deciding that needs P6 and P7. Mirroring now would
publish quarantined stock as buyable, and the failure would be invisible until
a customer bought it.

## 5. Defects found and fixed

| # | What | Severity | Resolution |
| --- | --- | --- | --- |
| 69 | `SchemaInstaller::install()` journalled created tables only on success, so a mid-file failure left them stranded | **Moderate** | Journal on every exit path. Found by the mandatory isolated proof, not by reading the code — and latent since P1 |
| 70 | `SchemaInstaller::OWNED_TABLES` / `BUSINESS_TABLES` needed the two new tables, or uninstall would not have known to retain them | Minor | Added; caught by the suite |

## 6. Defects in my own tests and harnesses

| # | What | Resolution |
| --- | --- | --- |
| 71 | Test 143 counted `SUM(\`quantity_delta\`)` and missed the aliased `SUM(m.\`quantity_delta\`)` | **My test was crude.** Now matches both forms |
| 72 | Test 157 flagged `MovementType.php` for a "reserve" routine — it was `reserved()`, the list of types held back for later phases | **My test was crude**, and backwards. Now uses a word boundary |
| 73 | Tests 9 and 159 flagged `StockIntegrityRepository` for containing INSERT/DELETE — it *searches* the module source for writes to `stock_available`, so its own regex contains those words | **My tests were crude**, the fourth time this class of false positive has appeared. Test 159 now asserts the class calls no write method at all, and pins that INSERT appears exactly once |
| 74 | The verification script was run twice and the second pass posted a −8 adjustment that the first had refused | **Not a code defect** — the balance was 10 rather than 7 by then, so it was correctly allowed. But it made the output misleading, so I cleaned the fixtures and re-ran once for an authoritative record |

## 7. Eleven earlier tests rescoped

Tests 3, 6, 9, 10, 22, 36, 63, 71, 90, 98, 99, 114, 121, 123 and 138 pinned the
pre-P5 baseline. Each moved to the new measurement with its guarantee intact.
Tests 36, 90, 121 and 138 now guard the **P5/P6** boundary. Test 114 previously
asserted no stock tables exist; it now asserts what actually stays true — the
**offer** carries no quantity, and its supply mode remains a label.

Final: **161 tests / 2331 assertions, all passing.**

## 8. Live verification

Fixture cooperative → offer → sales point → two locations → batch, then:
opening 10 (balance 10, draft→open); same key same payload (`already_applied`,
still one movement); same key different payload (`idempotency_conflict`);
adjust −3 (7); attempt −8 (**refused**, still 7); transfer 2 (MAIN 5, second 2,
total 7, **pair sum 0**); a transfer to a non-existent destination (**no partial
write**); correct the −3 (back to 10); correct it again (`already_reversed`);
original movement unchanged.

Editing the offer to `99.990000` purchased left the batch reading `8.400000`
consignment.

Guards: `offerUsage` `{"stock_batches":1}`, `cooperativeUsage`
`{"offers":1,"stock_batches":1}`, `locationUsage` `{"stock_movements":4}`, and
deleting a location with history returned `BLOCKED_IN_USE`.

Fixtures removed in dependency order. Diagnostics: **105 checks, 0 flagged**.

**`stock_available` and every product fingerprint identical before and after.**

## 9. Explicitly NOT done in P5

- **No receiving, shipment, replenishment, quality inspection or advanced
  quarantine workflow.**
- **No reservation, allocation, fulfilment, sales-point routing or customer
  availability.**
- **No `stock_available` synchronisation**, no stock/product/order hook, no
  cron, no front-office output.
- **No FEFO/FIFO, no fair-allocation scoring, no automatic stock import**, and
  no automatic creation of offers or cooperatives.
- **No settlements or commissions.**
- **No mutable balance table**, and no projection.
- **No modification of `quickorder`, core, the theme, `cooperativemaker`,
  `orderdeliverydocs`, products or `stock_available`.**
- **Nothing pushed to any remote.**

---

## Session — 2026-08-01 — P5.5 Ledger Correction and Opening-Balance Closure

Operator: Claude (Claude Code) · Mode: implementation on a live production store
Governance: `P5 PARTIALLY ACCEPTED — TRANSFER-CORRECTION AND OPENING-IN CLOSURE REQUIRED. P6 BLOCKED.`

---

### 1. Preflight

HEAD `df86144c` on `master`, module 0.6.0, schema 5, installed and enabled;
161 tests / 2331 assertions; 0 batches, 0 movements, 0 offers, 0 fixtures, 0
hooks; FO and BO HTTP 200; orders 596, customers 1071, products 69,
`stock_available` 77 rows / 19 581 units, `qo_notifications` 541. The only
working-tree change was the known `M modules/orderdeliverydocs`. No drift.

Backup taken and verified before any modification:
`twiza-db-20260801-004834.sql.gz` (6 253 860 bytes, `gzip -t` OK).

### 2. The defects, reproduced before any code

```
PROBE A — a SECOND opening with a different key
    first opening  : ok balance=10
    second opening : ok balance=15   *** ACCEPTED — DEFECT
    opening_in movements now: 2 (must be 1)

PROBE B — opening_in posted directly through post()
    post(opening_in): ok              *** ACCEPTED — DEFECT

PROBE C — correcting a transfer from each side, with different operation keys
    correct via OUT : ok id=17
    correct via IN  : already_reversed id=0   (refused, not idempotent)
```

Probe fixtures were removed before implementation began.

### 3. What changed

`StockLedgerService` — `post()` refuses `opening_in`;
`openBatchWithOpeningBalance()` gained the one-opening rule, provenance
validation and an explicit eligibility check; `correct()` refuses a transfer
side; new `correctTransfer()`, `compensationPair()`, `existingCompensation()`,
`validateTransferPair()`, `validateOpeningProvenance()`,
`transferCorrectionKey()`. The now-unused `siblingsOfCorrelation()` was removed.

`IdempotencyKey` — `TRANSFER_CORRECTION_PREFIX` and `transferCorrection()`,
shared with the integrity SQL. `MovementType` — `isOpening()`,
`isTransferSide()`. `ReferenceType` — `MIGRATION`, `openingReferences()`,
`openingActorFor()`. `StockRepository` — `openingCount()`,
`movementsByCorrelation()`, `compensationsForCorrelation()` (SELECTs).
`StockIntegrityRepository` — `transferChecks()` and `openingChecks()`, 15 new
checks; `stock_transfer_incomplete_pair` narrowed to exactly one side.

Back Office — a separate *Administrative opening balance* section with a
server-checked confirmation, hidden once the batch has its opening; a distinct
*Correct transfer* action whose confirmation names both sides, the quantity,
source, destination and the original correlation; a refusal of the manual
`draft → open` status change on a batch with no opening.

### 4. Evidence

- **Tests:** 180 tests / 2534 assertions / 0 failures (was 161 / 2331).
- **Diagnostics:** 52 stock checks; each of the 15 new ones proven quiet →
  firing on injected data → quiet again after removal (15/15).
- **Live verification:** 18 steps on TEST- fixtures, **64 ok, 0 failed**,
  including a forced failure between the two compensation sides using a `Db`
  subclass that fails the second `INSERT` — neither side persisted, and the
  retry then succeeded.
- **Translations:** +30 units per locale (711 each), both catalogues valid XML.

Fixtures removed in dependency order; 0 batches, 0 movements, 0 fixtures;
diagnostics clean; `stock_available`, product, order, customer and
`qo_notifications` fingerprints identical before and after.

### 5. Explicitly NOT done in P5.5

- **No P6.** No receiving, no shipment, no quality inspection, no `receipt_in`.
- **No schema change** — schema stays at 5, no table and no column added.
- **No `stock_available` write**, no hook, no cron, no front-office output.
- **No automatic repair** of malformed transfers, in the Back Office or
  anywhere else.
- **No modification of** core, the theme, `quickorder`, `cooperativemaker`,
  `orderdeliverydocs`, products or `stock_available`.
- **Nothing pushed to any remote.**

---

## Session — 2026-08-01 — P5.75 Module Version and Upgrade-State Reconciliation

Operator: Claude (Claude Code) · Mode: implementation on a live production store
Governance: `P5.5 FUNCTIONALLY ACCEPTED — MODULE VERSION STATE RECONCILIATION REQUIRED. P6 BLOCKED.`

---

### 1. Preflight

HEAD `7c660d59` on `master`, only the known `M modules/orderdeliverydocs` in the
working tree. Module installed and enabled; 180 tests / 2534 assertions; FO and
BO HTTP 200; 0 batches, 0 movements, 0 offers, 0 fixtures, 0 hooks; orders 596,
customers 1071, products 69, `stock_available` 77 / 19 581, `qo_notifications`
541. No drift.

Version state recorded rather than assumed:

```
$this->version                 0.6.0
MODULE_VERSION / SCHEMA_VERSION 0.6.0 / 5
PREFIX_module.version          0.4.0     ← the only wrong value
TS_MODULE_VERSION              0.6.0     ← inspected, NOT stale
TS_SCHEMA_VERSION              5
ts_schema_version              5 rows, one per version, module 0.2.0 → 0.6.0
upgrade files                  0.3.0, 0.4.0, 0.5.0, 0.6.0
```

Backup taken and verified before any modification:
`twiza-db-20260801-103921.sql.gz` (6 258 254 bytes, `gzip -t` OK, 390 tables,
complete dump terminator).

### 2. Root cause

Read from `classes/module/Module.php` and `src/Core/Module/ModuleManager.php`:
`PREFIX_module`.`version` is written **only** by
`Module::upgradeModuleVersion()`, reachable from `runUpgradeModule()`,
`loadUpgradeVersionList()` (when the pending list is empty) and
`ModuleManager::upgradeMigration()`.

The P2→P3 harness called `initUpgradeModule()` + `runUpgradeModule()` +
`upgradeModuleVersion()` — hence the row reached `0.4.0`. The P4 and P5
harnesses called `upgrade_module_0_5_0($module)` and
`upgrade_module_0_6_0($module)` directly. Those functions write the schema
history, `TS_SCHEMA_VERSION` and `TS_MODULE_VERSION` themselves, which is why
all three were correct, and never touch the module row.

With the row at `0.4.0`, `Module::needUpgrade()` returned true and
`loadUpgradeVersionList()` selected `0.5.0` and `0.6.0` — an upgrade that had
already happened.

### 3. Idempotency proof, before anything was changed

All four upgrade functions re-run in their own process against the schema they
had already been applied to: every one returned `true` with no error, and
nothing was duplicated — tables 18→18, tab rows 6→6 with identical ids,
`TS_*` configuration keys 4→4 with identical values, regions 12→12, schema
history 5→5 byte-identical, `ps_module.version` untouched, business data
untouched. 20/20.

This mattered: `runUpgradeModule()` calls `$this->disable()` on a script that
returns `false`, so an unproven run could have left a live store with a silently
disabled module.

### 4. What changed

- `src/Infrastructure/Installation/ModuleVersionReconciler.php` — proves the
  schema the declared version implies is fully applied (18 tables, one history
  row per version with no duplicate or gap, every table each recorded version
  introduced, required columns, UNIQUE indexes on `code` and
  `idempotency_key`), then writes `PREFIX_module`.`version` and
  `TS_MODULE_VERSION` and nothing else. Never writes schema history.
- `cli/upgrade.php` (+ `cli/index.php`) — the supported CLI upgrade path:
  boots the kernel, registers the autoloader, populates `installed` and
  `database_version`, delegates to PrestaShop's own three calls, re-enables a
  module a failed upgrade disabled, and reconciles metadata only behind the
  proof. `--dry-run` writes nothing.
- `src/Infrastructure/Persistence/VersionIntegrityRepository.php` — ten
  SELECT-only checks, wired into `DiagnosticsService` with labels.
- `tests/VersionStateDb.php` — a scriptable `Db` describing states the live
  database must never be put into.

### 5. Applied

`php modules/twizasolidarity/cli/upgrade.php`, twice:

```
run 1  registered 0.4.0 · pending 0.5.0, 0.6.0
       lifecycle      : ran 0.5.0, 0.6.0, success=true
       reconciliation : already_coherent
       → module.version 0.4.0 -> 0.6.0
run 2  pending none · lifecycle nothing pending · reconciliation already_coherent
```

`already_coherent` on run 1 is the finding: PrestaShop's lifecycle did the whole
job and the reconciler found nothing left to do. It gated; it did not act.

### 6. Evidence

- **Live verification:** 7/7 (phase A, the mismatch) + 48/48 (phase B) — end
  state, no-op replay, Module Manager decision, disable/enable, diagnostics,
  fixtures, business counters.
- **Schema history unchanged**, byte-identical, 5 rows. No row invented.
- **Diagnostics:** 130 checks, 0 flagged.
- **Tests:** 191 tests / 2686 assertions / 0 failures (was 180 / 2534).
- `Module::needUpgrade()` returns null; no upgrade file is selected.
- Business counters and `stock_available` / product fingerprints identical
  before and after.

One check initially reported the module as disabled after a disable/enable in
the same process — `Module::isEnabled()` answers from a per-request static
cache. The database row, the `module_shop` row and a fresh process all said
enabled; the check was corrected to read the truth rather than the cache.

### 7. Explicitly NOT done in P5.75

- **No P6.** No receiving, no quality inspection, no new business table or
  workflow.
- **No schema change** — schema stays 5, no migration run for its own sake.
- **No fabricated schema-history row**, and no rewrite of an existing one.
- **No new business configuration key.**
- **No uninstall/reinstall** — it was neither necessary nor justified.
- **No modification of** core, the theme, `quickorder`, `cooperativemaker`,
  `orderdeliverydocs`, products or `stock_available`.
- **Nothing pushed to any remote.**

---

## Session — 2026-08-01 — P6 Receiving, Quality Inspection and Receipt Posting

Operator: Claude (Claude Code) · Mode: implementation on a live production store

---

### 1. Preflight

HEAD `104f0aa4` on `master`, only the known `M modules/orderdeliverydocs`.
PrestaShop 8.2.0 · PHP 8.1.34 · MariaDB 11.8.8. Code 0.6.0, `ps_module.version`
0.6.0, `TS_MODULE_VERSION` 0.6.0, schema 5; `cli/upgrade.php --dry-run` reported
no pending upgrade and all preconditions passing. 191 tests / 2686 assertions.
0 cooperatives, sales points, locations, offers, batches, movements, fixtures,
hooks. FO and BO HTTP 200. orders 596, customers 1071, products 69,
`stock_available` 77 / 19 581 (`628dec40…`), products `8dfea863…`,
`qo_notifications` 541. All 69 products discoverable by id through
`ProductCatalogue`. Core, theme, `quickorder` and `cooperativemaker` unchanged.

Backup: `twiza-db-20260801-110237.sql.gz` — `0600`, outside `public_html`,
`gzip -t` OK, `-- Dump completed on 2026-08-01 11:02:38`, 390 tables, untracked.

### 2. Migration

Schema 5 → 6, module 0.6.0 → 0.7.0, through `cli/upgrade.php`. The upgrade
function was never invoked directly — P6 is the first phase to use the tool
P5.75 built, and it reported `lifecycle: ran 0.7.0, success=true` followed by
`reconciliation: already_coherent`.

The created/adopted rollback contract was proven first, in isolation, against
the in-memory `Db`: a failure on the fourth of the six tables dropped exactly
the three it had created and left all eighteen pre-existing ones alone. 44/44.

### 3. What was built

Nine domain value classes and a validator (`src/Domain/Receiving/`), two
repositories, two application services, one controller and template, and 49
read-only checks. `receipt_in` promoted from reserved to usable;
`ReferenceType::RECEIVING` added.

The one unusual seam: `StockLedgerService::postReceiptWithinTransaction()`
writes inside a transaction the caller already holds, because MySQL has no
nested transactions and a commit spans several movements. It opens nothing,
locks nothing and never rolls back; `post()` refuses `receipt_in` so nothing
else can reach it.

### 4. Live verification

Two runs on TEST- fixtures, **60/60** and **40/40**:

```
shipment + item, expected 10        0 movements — a shipment is not stock
session started                     re-send idempotent · second session refused
counted 10 as 7 / 2 / 1             0 movements — a count is not stock
  accepted into quarantine          refused
  quarantined into sellable         refused
  8 + 2 + 1 for a received 10       refused
findings + partial_accept           accept against 7/2/1 refused, naming all four
commit                              2 batches, 2 receipt_in
  accepted  open     balance 7      quarantine  blocked  balance 2
  rejected  no batch, no movement   ledger +9, not +10
replay                              already_committed, same ids, actor untouched
receipt through post()              refused
offer → 99.990000 / purchased       batch still 7.500000 / consignment
second insert forced to fail        0 movements, 0 batches, session uncommitted
                                    retry then succeeded
partial: 5 then 7 of 12             partially_received → completed, third refused
excess without a reason             refused; with a reason, excess derived 2
usage guards                        4/4 count their P6 dependencies
diagnostics with fixtures present   no integrity error
```

Sixteen receiving checks were driven against injected defects: quiet, firing,
quiet again once undone.

### 5. One cross-phase defect found

`stock_batch_open_without_opening`, added in P5.5, assumed an administrative
opening was the only way a batch could hold stock. Every received batch tripped
it. Found by running the diagnostics **with fixtures present**, not by reading
the code. The check now accepts either origin.

Two harness mistakes of my own, both fixed and neither a product defect: the
fixture cleanup did not remove a sales point's `MAIN` location (not `TEST-`
prefixed) so the guard correctly refused to delete the point; and a cooperative
must be archived before the cleaner will remove it.

### 6. Evidence

- **Tests:** 208 tests / 3195 assertions / 0 failures (was 191 / 2686).
- **Diagnostics:** 179 checks, 0 flagged.
- **Translations:** +162 units per locale (873 each), both catalogues valid XML.
- Fixtures removed in dependency order; 0 shipments, sessions, lines,
  inspections, findings, batches, movements, cooperatives, points, offers.
- Business counters and `stock_available` / product fingerprints identical
  before and after.

### 7. Explicitly NOT done in P6

- **No P7.** No availability service, no `StockAvailable` synchronisation, no
  reservations, allocation or fulfilment.
- **No replenishment**, automatic reorder or customer-backed replenishment.
- **No returns, transfers in transit, carriers, shipping labels, supplier
  portal, kiosk, settlements or supplier payments.**
- **No file uploads, photos, OCR, image recognition or certification
  validation.** Evidence lives in `notes_internal`; attachments need a safe
  upload subsystem, and reusing an insecure path from another module would be
  worse than having none.
- **No hook, no cron, no front-office output, no quick-order integration.**
- **No modification of** core, the theme, `quickorder`, `cooperativemaker`,
  `orderdeliverydocs`, products or `stock_available`.
- **Nothing pushed to any remote.**

---

## Session — 2026-08-01 — P7A Explainable Availability Service

Operator: Claude (Claude Code) · Mode: implementation on a live production store

---

### 1. Preflight

HEAD `c0ac253e` on `master`, only the known `M modules/orderdeliverydocs`.
PrestaShop 8.2.0 · PHP 8.1.34 · MariaDB 11.8.8. Code 0.7.0, module row 0.7.0,
`TS_MODULE_VERSION` 0.7.0, schema 6; Module Manager showed no pending upgrade.
208 tests / 3195 assertions. Every P2–P6 entity at zero. FO and BO HTTP 200.
orders 596, customers 1071, products 69, `stock_available` 77 / 19 581
(`628dec40…`), products (`8dfea863…`), `qo_notifications` 541. 69/69 products
discoverable. Core, theme, `quickorder` and `cooperativemaker` unchanged.

Backup: `twiza-db-20260801-120724.sql.gz` — `0600`, outside `public_html`,
`gzip -t` OK, `-- Dump completed on 2026-08-01 12:07:26`, 396 tables.

### 2. Versioning

No new table was needed, so none was created and no empty upgrade script was
written. Module 0.7.0 → **0.7.1**, schema unchanged at **6**, applied through
`cli/upgrade.php`:

```
pending upgrades : none      lifecycle : nothing pending
reconciliation   : reconciled
    qb0j_module.version 0.7.0 -> 0.7.1
    TS_MODULE_VERSION   0.7.0 -> 0.7.1
```

Exactly the path P5.75 built for a version bump with no migration: the
lifecycle found nothing to run, and the reconciler wrote the metadata after
proving the schema complete. History stayed at 6 rows; tables stayed at 24.

### 3. What was built

Nine domain value classes and a policy (`src/Domain/Availability/`), one query
service, one repository of grouped reads, 28 read-only checks, and a preview
panel on the existing ledger tab — no new tab.

The design decision underneath all of it: **there is no availability table.**
Availability is derived from `SUM(quantity_delta)` on every call. A stored copy
would eventually disagree with the ledger, which is the same refusal the module
has made about a mutable balance since P5.

### 4. Live verification

**60/60**, building the brief's exact example:

```
sellable 7 · quarantine 2 · display 3 · damaged 1 · general 4
  physical 17, sellable candidate 7, breakdown reconciles
  each excluded unit under its own reason
requested 5 → sellable_now      requested 10 → partially_sellable
block the sellable batch        → physically_present_not_sellable, still reconciles
clock at 2026-07-01             → batch sellable
clock at 2026-08-01             → excluded as expired; batch status unchanged,
                                  no movement posted
made-to-order offer, no stock   → made_to_order, future_supply false,
                                  5–8 calendar days, delivery not included,
                                  capacity 200/month counted as 0
combination question            → sees no product-level stock
sales point filter              → 17 here, 0 elsewhere, other points separate
origin region                   → 17 for the right region, 0 for another
query budget                    → 3 queries for 5 batches; 1 for a 2-product summary
stock_available / products      → byte-identical throughout
```

A fixture note worth recording: the first attempt tried to place stock directly
into quarantine, display and damaged locations with an **opening**, and P5.5
correctly refused — an opening may only land somewhere sellable or general. The
fixtures now do it the way reality does: open somewhere legitimate, then
transfer. The refusal was the product working, not a defect.

### 5. Evidence

- **Tests:** 218 tests / 3776 assertions / 0 failures (was 208 / 3195).
- **Diagnostics:** 207 checks, 0 flagged.
- Fixtures removed in dependency order; every P2–P6 entity back to zero.
- Two older assertions were corrected rather than merely updated: they asserted
  that a migration file must exist for the declared module version, which is
  false by design here — 0.7.1 changed no schema, and an empty upgrade script
  would have been worse than none.

### 6. Explicitly NOT done in P7A

- **No `stock_available` write**, no `StockAvailable::setQuantity`, no product
  or combination quantity change.
- **No stock hook, no synchronisation cron.**
- **No reservation, no allocation, no `sale_out`**, no cart or order
  interception.
- **No front-office output**, no `quickorder` change, and nothing in PrestaShop
  consults these numbers.
- **No availability table, projection or cache.**
- **No P7B and no P8.**

---

## P7A.5 — Canonical availability policy and summary parity (2026-08-01)

Module `0.7.1` · schema `6` · no schema change · commits `95261c7a`, `98ed4239`,
`3a438ddc`, `a8d10450`, and this one.

### 1. What was wrong

P7A produced a correct availability service and **three copies of its rules**:
an ordered `if` chain in the detailed service, a reduced six-condition boolean
in the multi-product summary, and a SQL `CASE WHEN` in the per-sales-point
summary. Nobody set out to write three; each was reasonable on the day it was
written.

Before changing a line, the disagreement was reproduced on the live ledger with
`TEST-` fixtures:

| probe | detailed | summary | verdict |
|---|---|---|---|
| product snapshot no longer resolves | 0 sellable | **7 sellable** | defect |
| clock frozen at 2026-07-01, expiry 2026-07-15 | 13 sellable | **0 sellable** | defect |
| explainability | reasons, buckets, version | `physical`, `sellable` only | defect |
| totals today | 45 / 7 | 45 / 7 | **agree — and that is not parity** |

The fourth row is the one worth keeping. On the day of the audit the two paths
agreed on the headline numbers, and any reasonable spot-check would have
passed. Parity is a claim about every input; three implementations cannot make
it.

The cause of the first defect is the instructive one. Nobody removed a rule
from the summary — its query selected fewer columns (`product_found`,
`combination_found`, `point_active` were absent), and **a rule cannot be
applied to a column that was never fetched**. The rules did not rot; the data
narrowed and the rules went quiet. That is why the fix is a shared row shape
and not merely a shared function.

### 2. What was built

- `AvailabilityEligibilityPolicy` — the only decider. No query, no state, no
  mutation, no clock; the evaluation date is passed in.
- `AvailabilityClassification` — the verdict on one row, so no caller
  reinterprets the raw row afterwards.
- `AvailabilityBreakdown::absorb()` — one aggregation step, shared by all paths.
- `AvailabilityRepository::factualColumns()` / `factualJoins()` — one row shape,
  three callers. `salesPointSummary()` became `salesPointRows()` and returns
  facts.
- `AvailabilityParityProbe` — admin-only self-check reporting both paths'
  totals and their differences by axis.
- `AvailabilityParityRepository` — 17 read-only checks.
- `Clock::now()` — the one instant a request is evaluated at.
- `SupplyOption::isProductLevelFallback()` / `isGuaranteedForCombination()`.

`judge()`, `judgeSummaryRow()` and the SQL `CASE WHEN` are gone.

### 3. What the checks found on their first run

Three of the seventeen fired.

Two were the checks being too blunt. A repository that *selects*
`can_store_stock` is doing its job, so the vocabulary list was narrowed to
verbs and constants; and `AvailabilityIntegrityRepository` names the same
vocabulary to hunt anomalies without ever computing a total, so it is exempt
from check 1 and says why in the code.

**The third was real.** That same file was still calling `CURDATE()` — one
function call away from the bug this phase exists to close. It now takes the
same clock the service answers with, and is not exempt from check 3.

### 4. Verification

Sixteen controlled steps against the live store, `TEST-` fixtures only:

- detailed 45 physical / 7 sellable, breakdown reconciles;
- product summary and per-point summary agree on physical, sellable, excluded
  and every reason;
- broken snapshot: both paths sell none, and the summary says why;
- clock at 2026-07-01: detail 13, points 13, summary 13; at 2026-08-01: 0, 0, 0
  — the clock moves all three together;
- 3 queries per answer against a budget of 6;
- 17 parity checks zero; 224 diagnostics zero; every stocked product in parity;
- fixtures removed, and orders 596 / customers 1071 / products 69 /
  `stock_available` 77 rows / 19 581 units (md5 `628dec40e47a9d0e4229cf3fa32ee90c`)
  identical before and after.

254 tests / 4374 assertions, all passing. Two mutation tests confirmed the new
coverage bites rather than merely running: deleting the product-snapshot rule
failed topics 228 and 237; replacing the passed-in date with `date('Y-m-d')`
failed 226 and 238. Both mutations were restored.

### 5. Explicitly NOT done in P7A.5

- **No `stock_available` write**, no `StockAvailable::setQuantity`, no product
  or combination quantity change. A test fails if any write path appears.
- **No stock hook, no synchronisation cron.**
- **No reservation, no allocation, no `sale_out`**, no cart or order
  interception.
- **No front-office output**, no `quickorder` change, and nothing in PrestaShop
  consults these numbers.
- **No schema change** — no table, no column, no migration, and no manufactured
  version bump.
- **No P7B and no P8.**

---

## P8 — Cart context and quick-order integration contract (2026-08-01)

Module `0.7.1 → 0.8.0` · schema `6 → 7` · commits `7d2d185a`, `b8d6efba`,
`19d38524`, `4fb33a97`, `8a3f2fd6`, `42b13496`, `00caf2a6`, and this one.

### 1. The finding that shaped the phase

The brief's default integration was for TWIZA to inject a hidden
`ts_plan_token` field into the quick-order form through the product-page hook.

**It cannot work against quickorder 1.4.1, and it fails silently.**

Its form has no `<form>` element. The submit handler builds a `FormData` field
by field with explicit `append()` calls — `id_product`, `id_product_attribute`,
`token`, `ajax`, `submitQuickOrder`, `full_name`, `phone`, `address`, `city`,
`quantity`, then the `group[]` values — and posts that. It never serialises the
surrounding DOM.

An injected hidden input would render perfectly and never be transmitted. Every
order would arrive with no token while the page looked correct.

So the token travels in the PrestaShop cookie instead, read inside
`actionValidateOrder`. Verified in the source rather than assumed: `submit.php`
never touches the cookie, and `parent::init()` loads it before `validateOrder()`
runs. **quickorder was not modified at all** — under P8.9 a minimal patch is
authorised only when no existing hook safely exposes the point, and one does.

### 2. What was built

Four tables; a vocabulary of channels, modes, policies, statuses and twenty
failure codes; an immutable hashed plan payload; a 256-bit token stored only as
a hash; `CartPlanService`, `OrderAttachmentService`,
`OrderContextReconciliationService`; two repositories; a transport; 45
diagnostics; and a read-only Back Office panel on the existing ledger screen.

### 3. Two production gaps found while rebasing the tests

- `ModuleVersionReconciler::EXPECTED_SCHEMA_VERSIONS` did not know about schema
  7 — which is why the upgrade printed *"schema version 7 is recorded but
  unknown to this code"*. Left stale, it would have quietly disabled the
  missing-migration check for every future phase.
- The first upgrade run reported `success=false` while every effect had applied.
  The log said why: the migration registered `actionValidateOrder` before
  `hookActionValidateOrder` existed. **Register a hook in the same change that
  implements it**, or the module spends a window advertising a listener it does
  not have.

### 4. A harness mistake worth recording

The first verification run was piped through `head -80`. When `head` closed the
pipe, PHP died — *after* creating nine test orders and *before* its cleanup ran.
The store sat at 605 orders until the next run surfaced it.

Never pipe a script with side effects through `head`. The nine were removed by a
narrowly-scoped delete matching both the `TEST-P8` payment marker and the
`TESTP8V%` reference, and the counters returned exactly to 596 / 667 / 595.

### 5. Verification

Twenty-three cases against an isolated order harness — the brief's preferred
option, so no live checkout, no real customer, no payment and no email:

quote created and not reserved; plaintext stored nowhere; attachment; idempotent
replay leaving one binding; token reuse refused as `duplicate_order_unattached`
with the second order intact; product, combination and quantity mismatches
refused; expiry refused; an edited plan refused on its hash; a double submission
consuming the context exactly once with both orders surviving; reconciliation
reporting eight equally-good candidates and **refusing to choose**; a deliberate
mutation proving the vocabulary checks can fire.

304 tests / 5237 assertions, all passing. Three mutation tests confirmed the new
coverage bites: a quote calling itself a delivery promise, a field dropped from
the canonical payload, and `PlanToken::hash()` returning the plaintext — each
failed exactly the tests written for it, and each was restored.

Store identical before and after: orders 596, customers 1071, products 69, carts
667, order_detail 595, `stock_available` 77 rows / 19 581 units
(md5 `628dec40e47a9d0e4229cf3fa32ee90c`), `qo_notifications` 541.

### 6. Explicitly NOT done in P8

- **No reservation, no allocation, no batch selection.**
- **No `stock_available` write**, no stock movement, no stock hook, no
  `sale_out`, no fulfilment, no replenishment, no shipment from a customer
  order.
- **No customer-facing availability** and no front-office output of any kind.
- **No quickorder modification**, no override, no payment or carrier change, no
  customer or address redesign, no order-status workflow change, no kiosk UI.
- **No customer personal data** in any TWIZA table.
- **No P9.**

---

## P8.5 — Explicit quick-order submission contract (2026-08-01)

Module `0.8.0 → 0.8.1` · schema `7 → 8` · `quickorder` `1.4.1 → 1.4.2` ·
commits `cad3ccc4`, `40ec2462`, `e3529e61`, `4cf06707`, `22b7667e`, `4239c546`,
`918b4672`, and this one.

### 1. The defect, reproduced first

```
tab A quotes qty 2   → cookie holds A
tab B quotes qty 5   → cookie holds B; A's token is GONE
tab A submits qty 2  → the cookie hands over B's token → REFUSED
```

An honest order rejected because a second tab spoke over the first. Measured
against the live database before a line was changed.

The first claim — that a hidden input is never transmitted — needed a second
pass. My initial detector reported a "generic DOM serialisation" that turned
out to be `new FormData()` with **no argument** and a `querySelectorAll` used
for variant syncing. Both were false positives, and a finding that cries wolf
is worth nothing. The detector was narrowed to ask the precise question: does
anything construct a `FormData` *from a DOM node*? Nothing does.

### 2. quickorder, twice, generically

`quickorder:beforeSubmit` for extra POST fields; `actionQuickOrderBeforeValidateOrder`
for a veto before the order exists. Neither names TWIZA. Four rules on the
field extension — reserved names refused, scalars only, first writer wins, a
throwing listener caught — each closing a way for one module to hijack an order
belonging to another.

Verified by **executing** the shipped block in Node against a `FormData`
stand-in, not by reading it. With no listener the field list is byte-identical.

### 3. What P8.5 buys

- Each tab submits its own token; the cookie's contents are irrelevant.
- Every attachment records `post` or `legacy_cookie`, so the fallback's
  retirement is a number that can be watched to zero.
- A spent token is refused **before** `validateOrder()` on a contract entry
  point — the double-submission gap P8 could only document.
- Both contract switches default off: the live storefront is unchanged.

### 4. Two gaps found on the way

- **The installer had no hook step at all.** P8 registered `actionValidateOrder`
  only in its migration, so a fresh install registered nothing while an upgraded
  shop worked. Both environments now get all three hooks, registered in the same
  change that implements their handlers.
- **`EXPECTED_SCHEMA_VERSIONS` needed 8**, as it needed 7 last phase. It is what
  makes a missing migration detectable, so leaving it stale disables that check
  for every future phase.

### 5. Mistakes worth recording

**My own comment broke the file it was in.** The Smarty/JS comment stripper's
docblock contained a literal comment terminator, which closed the block early.
A fitting way to learn the lesson the function exists for.

**Six of my new tests were wrong first time** and were fixed rather than
weakened. The instructive one: `contract.tpl` documents in a comment that it
never touches `localStorage` and publishes no stock figure — so a scan of the
raw file found exactly the words it promises not to emit.

**The test bootstrap had no `Tools` class.** `class_exists('\Tools')` was false,
`readPosted()` always returned null, and the entire POST transport was silently
untestable — passing for the wrong reason, which is worse than failing.

### 6. Verification

Twenty-three cases against the run-scoped harness. Legacy traffic unaffected;
POST attaches; cookie attaches only when nothing is posted; POST wins a
disagreement and records it; two tabs attach independently in either order;
replay, expiry, tampering and mismatch all refused; a contract page with no
token refused before any order; notifications untouched; no reservation,
allocation or movement.

320 tests / 5481 assertions, all passing. Two mutations confirmed the coverage
bites: making the cookie win failed five assertions including "TAB A GETS TAB
A'S TOKEN"; letting the pre-validator consume a context failed the read-only
check written for it.

Store identical before and after: orders 596, carts 667, order_detail 595,
customers 1071, products 69, `qo_notifications` 541, `stock_available` md5
`628dec40e47a9d0e4229cf3fa32ee90c`.

### 7. Explicitly NOT done in P8.5

- **No reservation, no allocation, no batch selection, no stock movement**, no
  `stock_available` write, no `sale_out`.
- **No general order idempotency in quickorder.** Two deliberate submissions
  with two valid plans are still two legitimate orders.
- **No customer personal data**, no override, no core or theme change.
- **No P9.**

---

## P9 — Stock reservations and deterministic batch allocation (2026-08-01)

Module `0.8.1 → 0.9.0` · schema `8 → 9` · `quickorder` unchanged at `1.4.2` ·
commits `a67c5337`, `5eb77097`, `a5ae9ac3`, `acb1bd17`, `83014e21`, and this one.

### 1. A defect found in preflight

The brief's baseline said quickorder 1.4.2. The **code** said 1.4.2; the
`ps_module.version` row said **1.4.1**.

That was a gap in my own P8.5 delivery, not environment drift: bumping
`$this->version` does not write that row — only `Module::upgradeModuleVersion()`
does, and quickorder has no upgrade script. Module Manager would have offered a
phantom upgrade.

Worse, my P8.5 diagnostic read the FILE, so it never caught it. Reconciled
through the supported API with no code change.

### 2. The principle

A reservation reduces what anybody ELSE may reserve, and reduces nothing else.
No movement, no ledger change, no `stock_available` write, and no
`quantity_delta` column that could quietly become a second ledger.

`ReservationStatus::holding()` — `['active', 'confirmed']` — is the most
consequential list in the phase. Anything on it stops another customer buying
those units; anything missing frees stock somebody is counting on. `pending` is
deliberately absent.

### 3. Two things that took care to get right

**Expiry in the query, not in a cron.** A row saying `active` that lapsed an
hour ago holds nothing. Evaluating that only in a scheduled job would let an
abandoned basket sterilise the last jar until the job happened to run.

**The read that decides is the read that locks.** Candidates are read once
unlocked — purely to learn what to lock — then batches and locations are locked
ascending, then every reservation already holding them, and only then is the
decision made. Computing a free quantity and inserting against it is a race.

### 4. Mistakes worth recording

**Three fixture errors, each a guard working correctly.** An opening posted as
`system` was refused because P5.5 requires an employee. A sales point built with
invented capability names could not store stock, because `can_sell` is not
`can_sell_in_store`. And my cleanup deleted storage locations without their
translations, leaving nine orphan rows that `sales_point_orphan_translations`
correctly reported — a bug in my harness, found by a diagnostic written three
phases ago.

**Two historical tests were scoped wrongly and P9 exposed it.** P8's
context-schema scan read to end-of-file, so it saw P9's tables and complained
that "the context schema" had a batch id. And a P5 fixture pinned a module row
to `0.9.0` to represent a version *ahead* of the code — which this phase quietly
caught up with. Both were fixed at the root rather than papered over.

### 5. Verification

Core: 10 units, reserve 6 → 4 free; replay returns the same reservation; a
second context asking 5 refused, asking 4 granted, a further 1 refused; release
returns free to 4 and KEEPS the allocations; releasing again reports
`already_released` without rewriting the first reason; a frozen 2027 clock makes
it hold nothing; multi-batch takes the earlier-expiring batch first.

Lifecycle: legacy traffic reserves nothing; a contract submission reserves
before any order exists; the order attaches and confirms while still holding;
replay is idempotent; a different order context is a conflict; releasing a
confirmed reservation is blocked; a known failure releases at once; a
submission for 9 when 4 are free is refused **before** the order.

**Zero stock movements throughout.** Orders 596, carts 667, order_detail 595,
`stock_available` md5 `628dec40e47a9d0e4229cf3fa32ee90c` — unchanged.

340 tests / 5877 assertions. Two mutations confirmed the coverage bites: adding
`released` to the holding list failed topic 322; making the allocation
comparator non-total failed 325.

### 6. Explicitly NOT done in P9

- **No `sale_out`, no fulfilment, no shipment, no returns.**
- **No `stock_available` synchronisation** — reservation was the condition
  ADR-097 named, and the answer is still no, for a different reason (ADR-126).
- **No reallocation after confirmation.** A blocked batch is reported as a
  warning and a person decides (ADR-125).
- **No fairness scoring**, no transfers, no kiosk UI, no quickorder change.
- **No P10.**

### Closed after the first P9 submission

Two items were reported as **not delivered** when P9 was first submitted, and
are now built:

- **Usage guards (P9.20)** — `batchUsage()`, `locationUsage()` and the new
  `cartContextUsage()` count allocations and reservations, including
  historical ones, so nothing a reservation ever pointed at can be hard-deleted
  out from under it. See P9_RESERVATIONS §9.
- **Back Office panel (P9.18)** — Stock ledger → *Reservations and
  allocations*, read-only, no write control of any kind. See P9_RESERVATIONS §10.

342 topics / 5904 assertions. Diagnostics 337/0. Store identical.

## P10 — Order fulfillment and allocated stock consumption (2026-08-01)

Module `0.9.0 → 1.0.0`, schema `9 → 10`, through `cli/upgrade.php` only.
1.0.0 is a technical version marking one complete order-to-ledger cycle; it is
not a platform release.

**Built.** Three tables; six domain vocabularies; four application services
(planning, consumption, lifecycle, reconciliation); `FulfillmentRepository`;
`postSaleWithinTransaction()` on the ledger; the `AdminTsFulfillments` screen;
50 diagnostics; five usage guards; 20 test topics.

**The rules that shaped it.** Planning moves nothing and chooses nothing.
Ready is not consumed. Consumption is all-or-nothing. The reservation
transitions in the same transaction as the last movement. No reallocation. No
silent partial. `completed` is terminal. Cancelling does not release the
reservation, and the screen says so.

**Found while building.**

- The P9 fixture cleanup was silently incomplete once P10 landed: a confirmed
  reservation now causes the hook to plan a fulfillment, and `p9_clean()`
  deleted the reservation underneath it. Caught by the final state check —
  1 orphan fulfillment and 6 diagnostic problems — and fixed by cleaning the
  P10 tables first.
- The `hookActionValidateOrder` test scanned a fixed 2600-character window,
  which stopped covering the end of the hook the moment P10 added planning to
  it. Bounded by the next method instead.
- The hook-count assertion was scanning `twizasolidarity.php`, where no hook
  has been registered since P8.5 moved the list into the Installer — so it was
  passing against an empty match.
- The P3.5 point-type guard used an unscoped `*type*mismatch` pattern and
  caught `fulfillment_mode_type_mismatch`, which is a different claim about
  different columns.
- A literal `DELETE FROM` in the fulfillment repository was caught by the
  destructive-statement scan, exactly as intended.

**Verified live.** Four verification runs pass (P10 core, P10 modes, P9 core,
P9 lifecycle). Store restored exactly: orders 596, carts 667, order_detail 595,
customers 1071, products 69, `qo_notifications` 541, `stock_available` 77 rows /
19 581 units md5 `628dec40e47a9d0e4229cf3fa32ee90c`, 0 movements, 0
fulfillments. Diagnostics 387 / 0. FO and BO both 200.

**Not built.** `stock_available` synchronisation (deferred again, ADR-140),
carrier shipment, returns, refunds, settlements, replenishment, reallocation,
fairness scoring, kiosk UI, cross-point shipment, order-status mapping.

## P11 — Replenishment requests and stock supply planning (2026-08-01)

Module `1.0.0 → 1.1.0`, schema `10 → 11`, through `cli/upgrade.php` only.

**Built.** Six tables; four domain vocabularies; five application services
(need, offer selection, request/approval, conversion/closure, reconciliation);
`ReplenishmentRepository`; the `AdminTsReplenishment` screen; 50 diagnostics;
four usage guards (two of them new); 18 test topics.

**The rules that shaped it.** A need names no cooperative. The need service
asks the phases that own the numbers and re-implements none of them. Stale
inbound is reported and not counted. Approval is human and recomputes rather
than trusting. Terms are frozen at approval and are not an amount owed.
Capacity warns and never reserves. Conversion creates a shipment, never stock.
Receiving stays the only route to `receipt_in`.

**Found while building.**

- **The P10 translations never landed.** The i18n script used a six-space
  `</body>` anchor against a four-space file: `str_replace` matched nothing,
  `file_put_contents` rewrote the file unchanged, and the script printed
  "+30 units" anyway. The P10 report's "30 FR and 30 AR strings" was wrong.
  Both phases' strings are now in — 894 → 954 → 1004 — and the script fails
  loudly if the anchor stops matching.
- **`salesPointUsage` had `fulfillments` commented out.** A gap P10 left: its
  guards covered batches, locations, contexts, reservations and order lines,
  but not the point a fulfillment is served from.
- **Two "later phases remain unbuilt" guards were passing vacuously.** They
  listed `ts_reservation` and `ts_fulfillment`, which never matched anything —
  the real tables are `ts_stock_reservation` and `ts_order_fulfillment`.
- **The boundary scan fired on its own docblock**, because every P11 file
  explains in prose that it never posts a receipt. It now strips comments with
  the tokeniser — and the docblock explaining *that* contained a literal
  close-comment marker and terminated itself early.
- **A mutation survived.** Removing the maximum-preparation criterion from the
  offer ranking changed no test result, because the test case differed in both
  minimum and maximum. Added a case where only the maximum differs.
- **The `getValue` + explicit `LIMIT 1` trap**, again, in a verification
  fixture.

**Verified live.** Two verification runs pass. The brief's worked example holds
exactly: free 4 → suggest 11; expected inbound 3 → projected 7 → need 0; stale
→ need returns at 11. A frozen price survives the offer price changing. Two
cooperatives become two shipments atomically. A conversion that cannot complete
leaves no orphan shipment. Store restored exactly.

**Not built.** Supplier payment, settlement, commission, invoice, bank details,
automatic ordering, capacity reservation, manufacturing, carrier integration,
labels, `stock_available` synchronisation, customer backorders or notification,
fairness scoring, demand or seasonal forecasting, cross-point transfer,
returns, order cancellation, kiosk UI. No hook, no front-office output.

## P11.5 — Expected inbound age and replenishment-state closure (2026-08-01)

No schema change, no version bump. The four operational dates already existed
on `ts_stock_shipment`, so an empty migration would have been noise.

**The defect.** P11 measured staleness by `updated_at`. I named the risk in the
P11 report and shipped it anyway; governance sent it back, correctly.

Reproduced before writing any code: a shipment expected 40 days ago, 7 units
outstanding, correctly stale. Change **only** `notes_internal` — 7 stale units
became supply again, while `expected_at` never moved.

**Built.** `ExpectedInboundAgePolicy` (pure: no database, no clock of its own,
injected evaluation date); the repository refactored to return facts and
delegate classification; the need service to aggregate rather than decide; an
expected-inbound Back Office panel showing the reasoning; 20 diagnostics; 12
test topics.

**Found while fixing.**

- **`stock_available_written_by_twiza` had read wrong since P5.** It matched
  `UPDATE` inside the word `updated_at` — no word boundary, no comment
  stripping — and fired on this phase's own detector. The same gap was in the
  P2 legacy-cooperative scan and in fifteen scans across the test suite. All
  anchored; both production scans now strip comments first.
- **Two constants held one threshold.** `ReplenishmentPolicy` now delegates.
- **One of my own new tests had the same `UPDATE`-inside-`updated_at` bug** in
  its "no SQL at all" assertion.
- **A blanket replacement hit the wrong test.** Updating the diagnostics count
  from 50 to 70 also changed the *fulfillment* count, which correctly stays at
  50. Caught by the suite and reverted.

**Verified live.** Fourteen sections pass, covering every scenario the brief
lists including the exact 30-day boundary on both sides and P6/P11 outstanding
parity. The need snapshot is byte-identical across a notes edit and changes
correctly when `expected_at` moves. Store restored exactly.

**Seven mutations, all caught**, including the threshold turning exclusive and
the policy reading its own clock.

## P12.5 — Settlement operational and assurance closure (2026-08-02)

Governance: `P12 PARTIALLY ACCEPTED — ADMINISTRATION, RECONCILIATION, TESTS,
DOCUMENTATION AND I18N REQUIRED. P13 BLOCKED.`

**Preflight.** HEAD `ba8514d3`, no drift, 1.2.0 everywhere, schema 12,
392 topics / 7058 assertions / 0 failures, 507 checks / 0 problems, all
transactional tables empty, FO/BO 200, backup
`twiza-db-20260801-223639.sql.gz` verified (gzip OK, 417 tables, dump marker
present).

**Schema parity.** Fresh-install SQL replayed into throwaway `zz_parity_*`
tables and diffed against live: **0 differences** across all five settlement
tables — names, types, null rules, defaults, collations, indexes, unique keys,
engine, charset. `payload_hash` is `char(64) NULL DEFAULT NULL`. All seven
money columns `DECIMAL(20,6)`. **No schema version manufactured.**

**Commit 1 — reconciliation.** 22 findings with expected and actual side by
side; 3 safe actions, each recomputing a derived value; everything else refused
as `action_not_safe`.

**Commit 2 — Back Office and translations.** Tenth tab. Ten states render
clean, plus French and Arabic. Nine forbidden control names asserted ABSENT in
every state. 108 new strings, 1017 → 1125 units in both catalogues, anchor
guarded so a non-matching append aborts rather than rewriting the file
unchanged. Three lifecycle steps added that P12 left unbuilt: draft a period,
open a draft, approve and lock a period.

**Commit 3 — tests and mutations.** 392 → 460 topics, 7075 → 7683 assertions.
The mutation harness reported 12/12 caught on its first run while the suite was
already red for an unrelated reason — twelve vacuous passes looked exactly like
twelve real ones. It now refuses to run unless the baseline is green and
requires the specific topic that should have noticed to be among the failures.
Four of the twelve then turned out to be uncovered and were closed.

Two real defects fell out of writing the tests: `normalise()` did not
canonicalise, so one payment spelled two ways produced two payment rows and one
statement spelled two ways produced two hashes; and `draftPeriod()` wrote NULL
into the `NOT NULL` `opened_at`. Neither had ever run in production.

**Commit 4 — documentation.** 12 new documents, 15 updated, ADR-155 … ADR-171.

**Controlled verification.** 29 steps live. Consignment sale of 3 at 10 →
statement 30 → debit 2, credit 3 → net 31 → approved with a 64-character hash →
20 recorded (partial) → 11 recorded (paid) → overpayment refused → late
movement not appended and reported as late. Purchased excluded by name,
made-to-order included, two cooperatives separated, a mid-flight failure rolled
back with nothing left behind.

An interrupted earlier run had abandoned two TEST orders and an open harness
run; the diagnostics caught both, and `P85Harness::cleanupRun()` removed them.

**Final state.** 460 topics / 7683 assertions / 0 failures. 507 checks / 0
problems. All settlement and transactional tables empty. orders 596, carts 667,
order_detail 595, customers 1071, products 69, qo_notifications 541,
stock_available 77 rows / 19 581 units, md5
`628dec40e47a9d0e4229cf3fa32ee90c`, product md5
`6ed844e290016bcf79bcd03f011e51ad`. FO/BO 200. Module installed and enabled.

**P13 not started.** No Returns, no Order Cancellation, no Financial Reversal.

## P13 — Order cancellation, customer returns and financial reversal (2026-08-02)

**Preflight.** HEAD `4596ea21`, no drift, 1.2.0 everywhere, schema 12,
460 topics / 7683 assertions / 0 failures, 507 checks / 0 problems, exactly the
three accepted hooks, no Return or Cancellation entity, all transactional tables
empty, FO/BO 200. The four required re-runs passed: P10 atomic `sale_out`, P12
statement approval, P12 payment immutability, P12.5 reconciliation. Backup
`twiza-db-20260802-000511.sql.gz` verified (gzip OK, 417 tables, dump marker).

**Nine commits.** Migration and cancellation domain; authorization and
inspection; return commit and ledger; financial reversal and cancellation
execution; usage guards; Back Office and translations; diagnostics and
reconciliation; tests; documentation.

**Schema 12 → 13**, version **1.2.0 → 1.3.0**. Seven tables, no INSERT, no
ALTER, no DROP, version recorded last. Idempotency proven by rewinding
`ps_module.version` and re-running `cli/upgrade.php`.

**Three ledger movement types promoted** from reserved names shipped in P5, all
positive, all refused by the generic posting path.

**One state-machine edge opened.** `confirmed → released` was absent through
P9–P12 with a note saying that releasing a confirmed reservation is a workflow
rather than a status change. P13 is that workflow, so the edge exists — with
`ReservationLifecycleService::release()` still refusing it outright, and exactly
one caller taking it, asserted by a test. Found by the controlled verification
failing with `reservation_not_releasable`, not by reading.

**One diagnostic rewritten before it was worth having.** The refund scan matched
the word "refund" and fired on the policy text that says TWIZA executes none.

**Two test-import collisions.** `InspectionDecision` already means a RECEIVING
decision in the suite, so the P13 one is aliased rather than shadowing it;
`ReferenceType` was already imported.

**Final state.** 510 topics / 8490 assertions / 0 failures. 567 checks / 0
problems. All P13 and transactional tables empty. orders 596, carts 667,
order_detail 595, customers 1071, products 69, qo_notifications 541,
stock_available 77 rows / 19 581 units, md5
`628dec40e47a9d0e4229cf3fa32ee90c`, product md5
`6ed844e290016bcf79bcd03f011e51ad`. FO/BO 200. Module installed and enabled at
1.3.0 / schema 13. quickorder still 1.4.2.

**P14 not started.**

## P14 — Stock coexistence and divergence measurement (2026-08-02)

**Preflight.** HEAD `5f48726e`, no drift, 1.3.0 everywhere, schema 13,
510 topics / 8490 assertions / 0 failures, 567 checks / 0 problems, exactly the
three accepted hooks, all transactional tables empty, FO/BO 200. Backup
`twiza-db-20260802-141954.sql.gz` verified (gzip OK, 424 tables, 52 `ts_`
tables, dump marker present).

**Scope decision, stated before any code.** ADR-097 deferred `StockAvailable`
synchronisation and said closing the gap would be "a phase of its own with its
own contract". P14 wrote that contract and the measurement. It did NOT write
`stock_available` — doing so would break a rule frozen since P5 and enforced by
source scans, dozens of tests and every controlled verification since. Two of
ADR-097's three reasons are now answered by later phases; the third is a
governance question about ownership, and governance is where P14 left it.

**Schema 13 → 14**, version **1.3.0 → 1.4.0**. One table, one guarded CREATE,
no INSERT, no ALTER, no DROP, version recorded last, mode seeded at `observe`
only when absent. Idempotency proven by rewinding `ps_module.version` and
re-running `cli/upgrade.php`.

**Two commits so far**: the contract and the measurement; the panel, tests and
translations.

**One defect found during verification.** The first run of the controlled
verification left 77 snapshot rows behind. The cleanup path was instrumented
and shown to delete all three of its runs correctly, and the run has been clean
on every execution since; the leftover could not be reproduced. Two changes
were made anyway: `deleteRunForFixture` was rewritten plainly — the original put
a cast and a ternary on one line, which worked but made "did it delete?" and
"how many?" the same expression — and the verification now sweeps for STRAY
runs it does not remember creating, because a fixture that only cleans what it
remembers leaves anything it forgot.

**One test fixed rather than the code.** It looked for the phrase "FOR
FIXTURES" in a copy of the file it had already stripped comments from.

**Final state.** 530 topics / 8656 assertions / 0 failures. 587 checks / 0
problems. `stock_available` fingerprint `628dec40e47a9d0e4229cf3fa32ee90c`
unchanged, including every column and not only `quantity`.

**P15 not started.**

---

## P15 — Governed publication of the sellable figure (2026-08-02)

**Rule 5 first, and it found a real defect.** The brief required eliminating any
remaining duplicated sellability decision before writing any publication logic.
P14's `StockParityRepository::ledgerBalances()` decided sellability itself, in a
SQL `CASE` over four columns; the authoritative policy decides it from thirteen.

Reproduced before anything was touched, three ways, on a fixture of ten units:
with the sales point deactivated, with its storage capability revoked, and with
it suspended, the coexistence figure said 10 sellable and the authority said 0
in every case. Ten unsellable units, one operator click from being offered to
customers. `ledgerBalances()` is deleted; a comment stands where it was.

This is ADR-098 for the third time — a second SELECT list is a second, shorter
set of rules. The test that counts the readers now asserts the invariant rather
than a magic number.

**The governance decision.** ADR-061, ADR-097 and ADR-186 each said TWIZA writes
nothing to `stock_available` and each said the write was a governance decision
deferred to governance. Rule 6 of this brief IS that decision, so ADR-190
records the supersession explicitly rather than editing the old ADRs. The
permission is narrow: `advisory` only, approved plans only, PrestaShop's own API
only, restorable always.

**The boundary got sharper, not looser.** The scans that said "nobody calls the
StockAvailable API" now say "exactly one file does, and it is the writer" — a
claim the old one never had to make. There is still no SQL write against
`stock_available` anywhere in the module.

**A scanner found the file that documents the boundary and called it a breach.**
`StockPublicationPolicy::describe()` tells an operator, in words, that the write
goes through `StockAvailable::setQuantity()`. Third occurrence of this shape
(settlement, P14 refunds, now this), so the fix was a `token_get_all()` string
stripper shared by the suite and the diagnostics — the class, not the instance.

**A diagnostic was written and then removed.** "This shop is in advisory mode"
seemed worth surfacing, but `integrityProblemCount()` counts warnings, so it
left the health screen permanently unclean for a supported configuration. A
screen that is never clean is a screen nobody reads (ADR-195).

**The P14 verification script left the live store in advisory mode.** It sets
advisory to prove it is refused; once advisory was implemented that step
succeeded, and the script never restored what it changed. Nothing was published
and `stock_available` never moved, but it is recorded because it is exactly the
class of defect this phase is about. The script now proves advisory can be
chosen AND puts the mode back.

**Live evidence.** A real catalogue product was published to and restored: nine
sections covering all eight required guarantees, ending with
`STOCK_AVAILABLE IS EXACTLY WHAT IT WAS`.

**Final state.** 548 topics / 8883 assertions / 0 failures. 593 checks / 0
problems, in observe AND in advisory. `stock_available` fingerprint
`628dec40e47a9d0e4229cf3fa32ee90c` unchanged. Mode left on `observe`.

**P16 not started.**

---

## P16 — Recovery of an interrupted publication (2026-08-02)

**The phase started by checking whether its own premise was true.** P15's risk
section said a publication left `applying` "needs a person" and was
"revertible". Before writing recovery, that was reproduced.

Half of it was wrong, and the wrong half was the dangerous half. `apply()` runs
in one transaction, so an ordinary crash strands nothing — MySQL rolls the
claim, the lines and the quantities back together and the publication is
`approved` again. That is why P16 is small. But in the ADR-194 case, where a
third-party listener commits our transaction and the process then dies, a line
the crashed run wrote and never marked is invisible to `revert()` — which only
restores lines marked applied. `apply()` refuses it too. The shop was left at 10
instead of 199 and the module had no way to correct it; the verification script
had to force the quantity back itself.

**A second defect, found on the way, and fixed first.**
`StockAvailableWriter::currentQuantity()` read through `new StockAvailable($id)`,
which goes through PrestaShop's `EntityMapper` entity cache — a static PHP array
that a ROLLBACK does not evict and `Cache::flush()` does not touch. Raw SQL said
99; the writer said 106. Narrow in production, because each admin POST is one
action in one request. Fixed anyway and first, because recovery decides whether
a crashed run already wrote a row by asking that exact question.

**The rule that makes recovery work.** `stillApplicable()` asks "has the shop
moved since the plan", and for a stranded line the answer is yes — because this
publication moved it. Answering "leave it alone" is what stranded it. So
recovery ADOPTS a row already holding the target: marks it applied without
writing it again, which both records the write and makes it revertible. The
honest limit is written down: if a third party had set exactly our target, we
adopt their value, and that is accepted knowingly against the alternative of a
quantity nobody can fix.

**One write loop, not two.** Recovery needed the same per-line work as apply,
and the easy thing would have been a second copy. That is exactly what P15
opened by deleting `ledgerBalances()`. `writeLines()` is defined once, called
twice, and differs by one judgement that is named for what it is.

**A claim now carries a time.** Until P16 it said only THAT a run had started.
Recovery takes claims over, and taking one from a run that is merely slow puts
two processes on the same rows.

**A test that had been green for a whole phase while describing two thirds of
its file.** `ParityIntegrityRepository::keys()` pinned `count === 20`; P15 had
added six checks to `runAll()` and none to `keys()`. The count is now checked
against the source in both directions — and the first version of that check knew
about only one of the two emitters and reported nine correctly-declared keys as
undeclared, which is the same class of defect it was looking for.

**Final state.** 560 topics / 9078 assertions / 0 failures. 597 checks / 0
problems, in observe AND in advisory. `stock_available` fingerprint
`628dec40e47a9d0e4229cf3fa32ee90c` unchanged. Mode left on `observe`.

**P17 not started.**

---

## P17 — The module reads its own source once (2026-08-02)

**The brief named no scope, and the roadmap's next phase was blocked.** The
declared P17 was `authoritative_twiza` — publishing with no person deciding —
which ADR-190 reserves for a governance decision the brief did not contain.
Reported as a conflict rather than granted; it remains unbuilt.

**What was done instead was measured first.** The health screen took 875.6 ms
and 86% of it was diagnostics. Fourteen run on every load; eight walked the
module tree and re-tokenised the same 2 483 KB separately.

**The worst was quadratic and it was mine.** `rawSource($basename)`, added in
P15 to fix a scanner reading its own documentation as a breach, walked the whole
tree to find one file by name — once per file, inside a loop over every file.
About 44 500 directory visits per page load. One repository: 494 ms for thirty
checks, while repositories running fifty database checks cost forty.

**One class reads the source now.** 875.6 → 308.4 ms for the screen, 1 037.6 →
351.6 ms for the checks, 494 → 52 ms for the worst repository. The index reports
212 files read, 3 directory walks, 0 read more than once.

**An optimisation that changes an answer is a defect**, so the answers were
hashed. All 597 checks identical before and after, byte for byte. And two
deliberate breaches — a raw SQL write and an API call — were written into the
live tree to prove both boundary scans still catch them.

**The new guard reported itself on its first run**, having found
`RecursiveDirectoryIterator` in its own string literal two lines below. Fourth
time that shape has appeared in this codebase, and the same answer each time.

**Three dead strippers and a redundant guard were removed** rather than left
behind — the strippers moved into the index and nothing referenced them.

**Operator visibility was proposed and declined.** The timing line was not
added; the two checks appear on the existing integrity table instead.

**Six diagnostics still tokenise directly and were left alone.** They read named
files, not the tree, and measure at 9–30 ms. Converting them would be
refactoring without a measured justification.

**Final state.** 566 topics / 9130 assertions / 0 failures. 599 checks / 0
problems. No schema change, no version change, no migration, no write.
`stock_available` fingerprint `628dec40e47a9d0e4229cf3fa32ee90c` unchanged.

**P18 not started.**

---

## P18 — On more than one shop, TWIZA publishes nothing (2026-08-02)

**The brief named no scope again**, and the roadmap's next phase was still
`authoritative_twiza`, still blocked by ADR-190. So the phase went looking for
evidence instead of picking a feature.

**It found one, in the newest and most dangerous subsystem.**
`stock_available` is keyed by shop; TWIZA's ledger is not — `AvailabilityService`
and `AvailabilityRepository` do not contain the string `id_shop` at all. The
comparison joins a shop-less number to a shop-keyed table.

Reproduced against the real repository with an injected connection, before
anything was written: shop 1 holding 199 and shop 2 holding 7 for the same
product produced ONE map entry — quantity 7 — and shop 1 became invisible. The
per-line operation key is derived from `id_shop`, so a plan could only ever
address the survivor. A product with no row fell back to `id_shop => 1`,
hard-coded.

**It refuses rather than fixes.** Giving the ledger a shop dimension is a
modelling decision about what a sales point IS, not a safety patch. Inventing
one here would be exactly the speculative architecture the brief forbids. So the
three writing acts refuse, measuring survives and is marked untrustworthy, and
the decision is written down for whoever takes the modelling question on.

**A defect was introduced and caught by the live run.** The first gate asked
`$this->repository->shopCount()`, and that is the PUBLICATION repository — no
such method, a fatal on every plan, apply and recover. The static suite could
not see it; the first live call did. It asks the parity service now.

**Mutation-verified.** Removing the apply() gate: 3 failures. Declaring two
shops supported: 3. Letting the policy touch the database: 2. Clean restore.

**Final state.** 571 topics / 9184 assertions / 0 failures. 601 checks / 0
problems. No schema change, no version change, no migration, no new write path,
and the ledger still has no shop dimension — P18 added none.
`stock_available` fingerprint `628dec40e47a9d0e4229cf3fa32ee90c` unchanged.

**P19 not started.**

---

## P19 — `authoritative_twiza` is refused, on evidence (2026-08-02)

**This phase was asked to decide, not to build**, and the brief said plainly
that refusing was a permitted outcome. It refused.

**There is nothing to be authoritative about.** Every ledger table is empty — 0
cooperatives, 0 sales points, 0 batches, 0 movements, 0 tracked products — while
PrestaShop publishes 77 rows and 19 581 units. "Authoritative" means this
system's number is the truth. There is no number.

**The attended path has never run once.** 0 publications, 0 lines, 0 recoveries,
0 parity snapshots, 0 parity runs, mode still `observe`. P15 built the write,
P16 made it recoverable, P17 made the screen usable, P18 bounded it — and none
of it has executed in production. Removing the human from a path that has never
run with the human is not a graduation.

**It would write nothing today.** All 77 rows are `not_tracked_by_twiza`, so the
policy refuses every one. Zero value, minus the safeguard.

**And it cannot be triggered without undoing a prior refusal.** No listener on
`actionUpdateQuantity`, no scheduler, no cron. The two candidates are the hook
whose third-party listeners cause the failure P16 recovers from — refused in
writing by `upgrade-1.6.0.php` — and writing customer-facing quantities while
nobody is looking, which every migration since 1.5.0 was written to prevent.

**The refusal is enforced, not merely stated.** The mode is a Configuration
value, so the transition is one `updateValue` away with no schema gate.
`coexistence_unattended_mode_implemented` counts modes that are built AND would
write with nobody deciding; advisory is excluded because it writes only what an
operator approved, and a check that fired on the supported configuration is how
a health screen stops being read.

**Mutation-verified.** Implementing authoritative_twiza: 10 failures. Hiding
that it would write: 3. Adding the refused hook listener: 9. Clean restore.

**Six preconditions** are written down for whoever reconsiders — a list of what
would make the question answerable, not a promise of a different answer.

**Final state.** 575 topics / 9214 assertions / 0 failures. 602 checks / 0
problems. No schema change, no version change, no migration, no new write path,
no new hook. `stock_available` fingerprint `628dec40e47a9d0e4229cf3fa32ee90c`
unchanged.

**P20 not started.**

---

## EXEC-P19.5 — Product model, roadmap normalization, pilot readiness (2026-08-02)

**No code.** Documentation and governance only.

**The product model is now named.** TWIZA V1 is a centrally managed
marketplace; cooperatives are business entities operated by TWIZA employees
(ADR-202). This changed nothing — it named what P2 settled implicitly and every
phase since depended on: `ActorType` admits no cooperative, 24 of 56 owned
tables attribute every act to an employee, the settlement statement has no
counterparty acceptance column, and zero queries scope by cooperative.

Naming it matters because an unnamed model can be extended in a direction it
cannot support. Self-service is deferred, not refused, and the cost of
revisiting it is written down rather than left to be rediscovered.

**Two numbering schemes, both kept.** `PRODUCT-Px` and `EXEC-Px`, with a
canonical mapping. Nothing renumbered, no commit or report renamed, no ADR
reference rewritten. `PRODUCT-P13` … `PRODUCT-P18` are confirmed unbuilt.

**`PRODUCT-P7B` keeps its status, with the reasoning recorded.** Its capability
was delivered in EXEC-P15 under a stricter contract, but marking it "done" would
record that TWIZA synchronises — which ADR-190 and ADR-201 refuse — and marking
it "superseded" would close a question ADR-201 left open with six preconditions.

**A drift that turned out not to be drift.** Preflight found customers at 1072
against an expected 1071. Customer 1075 registered at 23:02 tonight on a live
production store; the module contains no code that can create or write a
customer, logged nothing today, and its business tables are still empty.
Organic store activity — recorded, because `customers` is not a stable
fingerprint on a live shop and should not be treated as one again.

**Pilot readiness: READY, conditionally.** Sixteen steps, each with its tab,
action, permission, prerequisites, expected records, verification, rollback and
forbidden operations. Ten blockers classified — every one blocks something
outside the pilot's scope.

**One risk is specific and real:** between apply and revert a real quantity is
customer-visible, and a sale in that window makes the revert refuse that line —
correctly. Mitigations are procedural, and "stop and report" is the instruction.

**All 16 active products sit on the US demo tax group.** Acceptable only because
this pilot computes no money. If the scope ever grows to include settlement it
becomes a hard blocker.

**No pilot data was created.**

---

## SSP-0 — Cooperative self-service: governance and domain decisions (2026-08-08)

**No code.** Documentation and governance only.

**The audit came first, and it changed the plan.** The requested business model
turned out to be largely built already. The order-eligibility predicate the
brief described in prose exists as six conjunct SQL conditions in
`AvailabilityRepository::supplyOffers()`. `SupplyMode::MADE_TO_ORDER` and
`SupplyOptionType` already separate "producible" from "in stock", and ADR-091
already forbids projecting capacity into a quantity. The purchase-price
settlement basis is exactly ADR-020 and ADR-155, with several cooperatives at
different prices supported natively through batch snapshots. **What was missing
was the surface, not the model** — no `id_customer` in any of the 56 tables, no
front controller, and no row-level scoping anywhere.

**ADR-202 is extended, not superseded.** It deferred self-service explicitly
rather than forbidding it, and said doing it would need its own governance
phase. This was that phase. Seven ADRs appended, 203 through 209, none of them
modifying a historical decision — 214 lines added, zero removed, and the first
275 001 bytes of `DECISIONS.md` hash identically to the version at HEAD.

**A cost estimate corrected.** ADR-202 priced cooperative identity at
"`ActorType` widened across 24 tables". Measured: `ActorType` is used in
**three** tables, all ledger, all of which must keep their actor semantics. The
other 29 human-identity columns record who approved, which stays an employee.
Under ADR-204 the self-service context writes none of them, so the migration is
not required. ADR-202's conclusion was right and its estimate was high — worth
recording, because a cost nobody rechecks becomes a reason nobody revisits.

**Eight product-owner decisions recorded.** Manual catalogue materialization
(D1); `Customer` + relation as cooperative identity (D2); proposal data seeding
a *draft* offer that still faces independent review (D3); TWIZA-only retail
price (D4); one offer per cooperative × product × combination (D5); derived
rather than mutated ineligibility for inactive products (D6); business-entity
data as a class distinct from buyer privacy (D7); and a tax-quality gate in
front of any financial visibility (D8).

**One defect found and deliberately not fixed.** The availability read never
checks `product.active`, so a product TWIZA has deactivated still yields supply
options and still counts its stock as eligible, with no diagnostic reporting it.
Fixing it inside a governance phase would have been a silent change to accepted
P4 semantics. It is recorded as ADR-208 and gates SSP-3.

**SSP-1 is frozen and not started:** identity, tenant authorization and audit
foundation, shipping **together**. Splitting them would produce a release with
cooperative identity and no scoping — on a system that has zero row-level
scoping today, that is the most dangerous intermediate state available.

**Nothing was executed.** No schema change, no migration, no version bump, no
controller, no template, no hook, no configuration change, no database write.
Pilot 1's records and `stock_available` are untouched.

---

## SSP-1 — Cooperative identity, tenant authorization and audit foundation (2026-08-08)

Module 1.6.0 → 1.7.0, schema 16 → 17. Two tables, one tab, no front controller,
no new hook, no business row written.

**The three parts shipped together on purpose.** The measurement that decided it:
the module had **zero** queries scoping by a cooperative derived from a session.
The single cooperative filter that existed was an optional report filter chosen
by an employee. Adding identity without scoping would have been the most
dangerous intermediate state available, so identity, authorization and audit are
one release.

**ADR-202's migration was not needed, as SSP-0 predicted.** `ActorType` is
untouched. The cooperative-facing world reads and requests; it writes nothing in
a ledger, receiving, reservation, fulfilment, settlement, return or publication
table, and `mayWrite()` refuses an *owner* on its *own* rows every one of them.

**The cardinality question is refused rather than answered** (ADR-210). A
customer with two active memberships resolves to nothing, and the diagnostic
reports it as an error because those people are locked out, not merely
inconsistent. The unique index that would settle the question — on `id_customer`
alone — is the one deliberately not written.

**Three defects, all found by running it, none by reading it.**

The repository filtered `active = 1 AND revoked_at IS NULL` in SQL, so a revoked
row never reached the resolver and the reason `membership_revoked` was
unreachable — a user deliberately cut off and one who was never a member got the
same message. `Db::update()` defaults `$null_values` to false, so restoring a
membership wrote `0000-00-00 00:00:00` into `revoked_at` and the restored user
stayed locked out while the grant reported success; the same class P4.5 recorded
for `production_capacity_quantity`, paid for a second time. And the audit service
defaulted to null with a branch that skipped the write, so the ordinary
construction audited nothing at all — surfaced by the live run reporting
"refusals recorded (0)".

**A fourth, in the harness rather than the module.** The verification script hit
ADR-118: `getValue()` appends `LIMIT 1`, so a query already ending in `LIMIT 1`
produced SQL 1064 and a silent fatal inside PrestaShop's output buffer. The
module's own SSP-1 code has zero such calls. The trap is eight phases old and
still live.

**Mutation 3 survived the first pass.** Removing the `active` guard from
resolution changed nothing, because every revoked fixture set both `active = 0`
and `revoked_at`. A row carrying only one was never tested. Topic 582 now checks
the halves separately and the mutant dies. Eleven of eleven now caught.

**Six existing topics were restated, not weakened.** They asserted
`!file_exists(upgrade-1.7.0.php)` as a proxy for "this phase shipped no schema
change" — true while 1.6.0 was newest, false the moment a later workstream
legitimately created 1.7.0. The proxy became a helper that proves 1.7.0 belongs
to SSP-1, which keeps holding at every future version instead of moving the trap
one phase along.

9 813 assertions / 0 failures. 610 diagnostics / 3 known warnings, no new one.
50 live isolation checks, zero residue. Pilot 1, `stock_available`, orders,
customers, employees and products all identical.

---

## SSP-2 — Authenticated cooperative read-only area (2026-08-08)

Module 1.7.0 → 1.8.0, schema 17 → 18. One front controller, one template, one
stylesheet, one hook, one generated column, one unique index.

**The cardinality question is answered.** SSP-0 fixed the shape of cooperative
identity and not its cardinality; ADR-210 refused to guess and named the two
ways it could be settled. The product owner chose the first: one live membership
per customer. ADR-211 records it, and the database enforces it — a generated
column holding the customer id while the row is live and NULL once it is not,
with a UNIQUE index over it, because MySQL has no partial unique index. Proven
on MariaDB 11.8 before the column was written, and again in the live run where
a direct INSERT bypassing the service was refused with 1062.

ADR-210 is not rewritten. Its refusal stays in the resolver, as the answer to a
state the database now prevents but a restored dump could still produce.

**The migration enforces rather than repairs.** A shop that already has a
customer with two live memberships gets a refusal naming them. Choosing which of
somebody's two accesses to withdraw is an operator's decision with a person on
the other end of it.

**Five of eleven mutations survived the first pass**, and every one of them
exposed real slack rather than a missing test. Topic 597 asserted "at least
selects − 1 queries are scoped", which let a tenant predicate be dropped twice.
Topic 594 looked for a column name anywhere in the section, so renaming the
declaration left the name behind in the index that referenced it. The migration
check asserted its conflict query existed, not that the branch acted on it. And
the readiness check asserted an identifier appeared, not that the expression
used it. All four are now matched on the thing that matters.

**A diagnostic reported itself, again.** The write-action check scanned the
cooperative template for `<form>` and found the sentence "there is no `<form>`"
in the template's own header. Smarty comments are stripped now. Fifth
occurrence of that class in this module; the fix is always the same and it is
always found by running the check rather than reading it.

**Several historical topics asserted the absence of a front-office surface** as
a proxy for "this phase added none". SSP-2 legitimately adds one, so the proxies
became `front_office_surface_is_ssp2_only()` and `accepted_module_hooks()` — a
second controller, an unexpected template or a fifth hook still fails.

**What is not done.** No real membership exists, so nobody has yet logged in and
seen their own cooperative. That needs an operator-authorised
Customer↔Cooperative pair and this phase was given none. Everything that does
not depend on it is verified: 34 live isolation checks on TEST fixtures with
real prices and real stock, HTTP redirect to PrestaShop's own login in both
languages, and zero residue.

10 046 assertions / 0 failures. 613 diagnostics / 3 known warnings, no new one.
Pilot 1, `stock_available`, orders, customers, employees and products identical.

---

## SSP-2 closure — authenticated live acceptance (2026-08-10)

Verification and documentation only. One production fix, made during diagnosis
and committed separately as `69c19dbc`.

**The owner opened the page, and that is the only reason the defect was found.**
Signed in, both languages returned PrestaShop's 404 — through the friendly URL
and through `index.php?fc=module` alike. Anonymous returned a clean 302 to the
login page, which is what every automated probe in this suite had been
measuring.

The cause, traced rather than guessed: `FrontController::init()` ends with
`canonicalRedirection()`, which compares the request against
`getPageLink($this->php_self)`. For a module controller that resolves to
`index.php?controller=cooperativespace`, a page with **zero rows in ps_meta**.
The browser was redirected to something that does not exist. The `$auth` guard
fires earlier in `init()`, so an anonymous visitor never reaches the canonical
step — which is exactly why every check passed and a person had to sign in.

The treatment was already in this installation:
`cooperativemaker/controllers/front/detail.php` overrides
`canonicalRedirection()` for the same reason. Topic 605 pins it and generalises
it: any SSP front controller that sets `php_self` must override it.

**The FR/AR name difference was investigated before closing, not after.** Offer
289 names product 1253; `product_lang` holds three rows for it, all shop 1, and
FR genuinely stores a long marketing name while AR stores the short Latin one.
The repository returns the row for the language asked for, never NULL, and the
read model passes it through unchanged. No fallback, no wrong product, no shop
ambiguity, tenant PILOT-001 throughout. Catalogue data, not an SSP defect — and
deliberately left alone, because SSP-2 may not touch product translations. Worth
recording anyway: the Arabic catalogue row is not actually in Arabic.

**Two claimed visual issues, both checked rather than accepted.** The template
appeared to contain a submit control — it was the word "submitting" in the
sentence *"Editing your offers and submitting them for review — not available
yet"*. The heading appeared to sit under the sticky header — `ssp.css` defines
no sticky, fixed, z-index or top offset at all, and the store's only sticky rule
belongs to a different page. Neither was a defect and no CSS was changed.

**What the closure itself wrote.** Eleven audit rows and nothing else: one
`membership.granted`, ten `context.resolved` from the owner's page loads and
from the read-only traces, because SSP-1 records every resolution by design. No
business row was created, modified or deleted; `stock_available`, the ledger,
the publication and Pilot 1 are identical.

10 050 assertions / 0. 255 module files lint-clean. 613 diagnostics / 3 known
warnings. Isolation re-run 34/34 with zero residue.

## SSP-3A — canonical supply eligibility (2026-08-11)

**The gap was reproduced before a line was written, and reproduced without
touching the catalogue.** Catalogue product **#1137 was already inactive**, so
the defect could be measured against a real withdrawn product rather than one
this phase switched off. Product #1253 — Pilot 1's product — was never
deactivated to demonstrate a rule, and is still active and still 66.

**ADR-208 said one consumer. There were five.** Availability did not join
`ps_product` at all; replenishment selection did not either; **replenishment
approval** did not either; the back office joined it for display only; and
SSP-2's read model had the right answer in a private expression it shared with
nobody. `validateSelection()` is the one the governance review nearly missed —
it re-checks at approval time, so a request could have been approved against an
offer selection had already begun refusing. ADR-208 was **not rewritten**;
ADR-212 records what closing it actually required.

**Two PHP comments were nearly shipped to MySQL.** The first draft of the
`OfferRepository` and `CooperativeSpaceRepository` migrations put explanatory
comments *inside* the SQL string literal, where they would have travelled to the
database on every query. Moved outside the string.

**The verification harness had to be corrected twice before it was evidence.**
`AvailabilityService::describe()` does not exist — the method is `answer()`, and
it returns an object, not an array. And a heredoc inside a single-quoted `php -r`
string is a parse error, so the diagnostic method was written to a file and
inserted by script instead.

**The new diagnostic violated ADR-199 and the suite caught it.**
`eligibilityRuleDuplicatedOutsidePolicy()` walked the tree with
`RecursiveDirectoryIterator` directly. Topic 561 exists precisely to stop a
second tree-walker appearing, and it failed on code written in the same session
that reaffirmed the rule. Rewritten onto `ModuleSourceIndex`.

**Five of eleven mutations survived the first pass, and that was the useful
result.** Topic 607 asked whether the string `OfferSupplyEligibility` appeared
anywhere in the file — so deleting the call and leaving the `use` statement
passed, four times over. Topic 608 asked whether a `LEFT JOIN product` appeared
anywhere in the file — and `AvailabilityRepository` has a second query that also
joins the catalogue, which vouched for `supplyOffers()` after its join turned
`INNER`. Whole-file assertions about a method are not assertions about that
method. Both were strengthened onto a shared `php_method_body()` helper; topic
597 was refactored onto it too, so one slicing rule exists rather than two. No
mutation was dropped and no production code was weakened.

**Three existing topics were restated, none weakened.** 561 caught a real
ADR-199 violation and the *code* was fixed. 597 sliced methods with a fixed
1600-character window that SSP-3A's wider `offers()` outgrew — a fixed window is
a guess about how long a method is allowed to be. 599 pinned the literal private
expression SSP-3A deleted on purpose, and now pins the invariant that replaced
it.

**The live state check writes nothing, and does not trust this session's
memory.** The "before" side of every comparison is the pre-SSP-3A dump taken
before the first write. It deliberately builds its `CooperativeContext` from the
verified membership row rather than calling `resolveForCustomer()`, because that
method records an audit event and this script issues zero writes. 41/41.

Its first run reported two failures and both were defects in the *check*: the
batch table has no quantity column — on-hand is the sum of the ledger, which is
the point of ADR-073 — and the dump parser collapsed a bare `NULL` and a quoted
`''` to the same value, then reported offer #289's three NULL columns as drift.

10 228 assertions / 0. 256 module files lint-clean. 615 diagnostics / 3 known
warnings — the same three as before SSP-3A. Live verification 38/38, residue
none. Pilot 1, all 77 `stock_available` rows, the ledger and the publication
byte-identical to the pre-phase dump. No schema, no version, no migration.

## SSP-3B — governance review (2026-08-11)

Review only. No schema, no migration, no version change, no code. The evidence
below came from reading the repository and querying production read-only; not
one business row was written, and no fixture was created.

**The owner's preferred model turned out to be the only one the state machine
allows, for a reason the brief did not name.** `OfferStatus::transitions()` has
no `approved → pending_review`. Adding it is not a small edit: leaving
`approved` makes `canBeActive()` false, `active` must go to 0, and
`OfferSupplyEligibility` then returns `offer_inactive` — so all five SSP-3A
consumers would drop the offer the instant a cooperative proposed a new price.
Model A does not merely risk the owner's invariant; it inverts it.

**The historical-safety question was answered by reading the whitelist.**
`StockRepository::updateBatch()` writes lot reference, production date, expiry
date, block reason, notes and `updated_at` — and no `*_snapshot` column. The
snapshot is written once, at `createBatch()`, from the offer's price at that
moment. Settlement then prices from `b.purchase_price_snapshot`, and
`settlement_line_price_not_batch_snapshot` is an ERROR-level check that it did.
Reservations and fulfilment carry no price column at all. Approving a revision
cannot reach money, and this needed no new architecture to be true.

**ADR-147 had already solved the same problem one level down.**
`quoted_purchase_price` freezes an offer's price onto a replenishment item, and
`snapshot_without_explanation` reports drift as information rather than as an
error, because "a price can legitimately change after approval, and the frozen
snapshot is the point". SSP-3B is that shape again, and the recommendation
follows it rather than inventing a parallel mechanism.

**The price-history gate dissolved rather than needing a schema.** The table has
one actor column, `changed_by_employee`, and `save()` writes `max(0, $employeeId)`
— so an SSP call would record 0, meaning "unknown". But under a revision model a
cooperative never writes a price; it writes a revision. The history row is
written when the price becomes operational, and that only happens because an
employee approved it. Nothing false gets recorded, `ActorType` is not widened,
and ADR-204 holds. The only open question is provenance linkage, which is one
nullable column and the owner's call.

**Three gaps found in the write surface, none of them a defect today.**
`OwnedResource` has no revision type — it fails closed, which is correct, but
means the type must be added deliberately. `OfferRepository::save()` writes the
whole row including `status`, `eligibility_status` and `active`, so SSP must
never reach it. And the largest one: `CooperativeRole::mayReach()` answers
*role × resource* and has no action dimension, so the operator/owner split on
submission — which the brief proposes — is not expressible in the current
policy at all. That is returned as an owner decision about policy, not a
mechanism chosen here.

**A roadmap collision, surfaced rather than resolved.** The accepted roadmap
puts TWIZA offer review in SSP-4; SSP-3B as briefed contains it. Shipping only
the cooperative side would leave revisions nobody can approve. No phase was
renamed.

Thirteen owner decisions returned. **No ADR written** — this project does not
write one for a question the owner has not answered. Latest remains 212.

Baseline confirmed unchanged throughout: 1.8.0 · schema 18 · mode `observe` ·
`_PS_MODE_DEV_` false · 10 228 assertions / 0 · 615 diagnostics / 3 known
warnings · offer #289 approved/eligible/active at 60 MAD · batch #677 snapshot
60 MAD, ledger +3 · publication `reverted` · product #1253 active, 66 ·
membership #140 ↔ #303 `operator` · 12 audit events.

## SSP-3B — cooperative offer revisions (2026-08-12)

**The owner's preferred model was the only one the machine allows, and the
reason was worth finding.** `OfferStatus::transitions()` has no
`approved → pending_review`. Adding it clears `active`, and
`OfferSupplyEligibility` then refuses the offer as `offer_inactive` — so all
five SSP-3A consumers would drop it the instant a cooperative asked for a
different price. Mutate-and-re-review does not merely risk the invariant it was
meant to protect; it inverts it.

**Five of eighteen mutations survived the first pass, and every one of them was
invisible to a source scan.** Deleting the ownership re-check, scoping on a
request value, writing a column outside the whitelist, collapsing an empty
capacity to zero, and letting the controller decide the role all leave the code
*looking* right. Topic 620 was written in response: it drives the repository and
the service against an in-memory double and measures the SQL that is issued and
the row that would reach MySQL. On the second pass all eighteen were caught.

**A mutation run was interrupted and left three files mutated in the working
tree** — the CSRF check replaced by `if (false)`, the fingerprint's NULL guard
likewise, and `revision_status` added to the repository's column whitelist. All
three were found by comparing the tree against a per-file baseline taken before
the run, restored, and the baseline re-verified: 269 files byte-identical. The
lesson is the baseline, not the mutations — a harness that reports
`restored=yes` per file cannot notice a file it never got to.

**Thirty topics asserted `'1.8.0'` and `58` as literals.** Every schema phase
failed all thirty against correct code, and the repair was to retype thirty
numbers — which proves only that somebody retyped them. Replaced with helpers
that read a different authority from the one under assertion: the version
constant against the newest migration on disk, the schema constant against what
that migration records, the table counts against each other and against
install.sql. A bump with no migration and a migration with no bump both fail
now; the literals never caught either.

**Two topics scanned for the word `REPLACE` in a file whose own header says "No
INSERT, UPDATE, DELETE, ALTER, DROP, TRUNCATE or REPLACE".** Comments are
stripped now — strings are not, because a real destructive statement lives in
one — and the keywords are matched as SQL shapes, since bare `REPLACE` also
matches `str_replace()`. ADR-165, for the sixth time.

**Topics 596, 598 and 610 were restated, not weakened.** 598 asserted the page
had no form, no input and no `postProcess()`; SSP-3B ships all three on an owner
decision. What made that topic worth having was never the absence of markup but
that the controller could not write, and that is asserted unchanged — plus the
door's exact width: four actions, CSRF-checked, no tenant from the request, no
role compared in the controller.

**The live harness proposed a capacity period with no quantity and was
correctly refused.** The rule was right and the fixture was wrong. Its first run
also took the "before" snapshot before sweeping an aborted run's residue, which
made a cleanup look like drift. Both fixed; the second run is 69/69 with zero
residue.

**The `1146` that looked like a passing test.** The raw-insert probe was meant
to prove MariaDB refuses a second pending revision without the service; it was
calling `Db::insert()` with the wrong signature and getting "table does not
exist", which satisfied `=== false` for entirely the wrong reason. Rewritten as
a hand-written statement against the real table: **1062**, the duplicate key,
which is the answer the check was asking for.

10 774 assertions / 0. 263 module files lint-clean. Migration run three times,
zero drift after the first. 18 mutations, 18 caught, tree byte-identical
afterwards. Live 69/69, residue none, all 14 business counters returned, Pilot 1
and `stock_available` byte-identical.

## SSP-3B — cooperative offer revisions, as built (2026-08-12 → 13)

**The owner's preferred model was the only one the state machine allows**, and
the governance review had already proved why: `approved → pending_review` does
not exist, and adding it would clear `active` and make
`OfferSupplyEligibility` refuse the offer as `offer_inactive` the instant a
cooperative asked for a different price. Implementation changed nothing about
that conclusion; it just made the revision table real.

**Thirty topics asserted the version as a literal, and every schema phase broke
all thirty.** `'1.8.0'` and `58` appeared in thirty places, and repairing them
meant retyping thirty numbers — which proves only that somebody retyped them.
They now read a *different* authority from the one under assertion: the version
constant against the newest migration on disk, the schema constant against what
that migration records, the table counts against each other and against
install.sql. A bump with no migration and a migration with no bump both fail
now; the literals never caught either.

**Four accepted assertions had to be restated, not weakened.** Topic 598 said
the cooperative page had no form, no input, no button and no `postProcess()` —
this phase ships all four, on an explicit owner decision. What made that topic
worth having was never the absent markup; it was that the controller could not
write, and that is asserted unchanged. The door itself is now pinned instead:
four actions exactly, CSRF-checked, no tenant read from the request, and the
broad offer writer unreachable. `access_space_write_action_present` got the same
treatment — it counts *ungoverned* forms now, meaning no CSRF token or a field
outside the eight terms, and both failure modes were proved to fire.

**Five of eighteen mutations survived the first run**, and every one exposed a
test that read shape instead of behaviour: deleting the ownership re-check,
scoping on `$_POST`, writing a column outside the whitelist, collapsing an empty
capacity to zero, and pointing the migration's index check at a different index.
The double could not tell "the tenant predicate refused this" from "this double
returns nothing to anybody", so it gained seeded reads and recorded writes.
Topic 620 now measures the statement that reaches SQL and the row that would
reach MySQL. All eighteen die.

**The mutation harness itself was the defect once.** It restored each file from
a copy read just before mutating, reported `restored=yes` for every one, and
still left three mutations in the working tree — the suite was green, then it
was not, and `CooperativeAction.php` was carrying `self::WITHDRAW` while the
harness insisted otherwise. It snapshots all 280 source files now and verifies
the tree afterwards. That is how the leftovers were found and named.

**A repaired mutation is not the same as a repaired snapshot.** The hardened
harness took its snapshot while one file was already mutated, "restored" the
mutation, and reported success. Caught by running the suite, not by trusting the
harness.

**The test double's `insert()` default was `Db::INSERT`**, a constant the test
bootstrap's `Db` stub does not define. It threw at call time, the repository's
catch swallowed it, and a successful insert looked like a refusal.

**One diagnostic of my own was too broad.** `revision_write_path_reaches_offer_writer`
scanned `src/Application/Offer` wholesale and reported `CooperativeStateCascade`
— an employee-triggered class that names `OfferRepository::TABLE` and no
customer can reach. The fix was not an exemption by name, which is how a scanner
goes blunt one file at a time; it was to ask the question the check is really
asking, so it now walks the reachability closure from the front controller
through this module's own `use` statements.

**ADR-213 claimed a raw INSERT is refused with 1062, and that had not been
proven when it was written.** It has now: bypassing every service, a second
pending revision is refused with `Duplicate entry for key
'uq_ts_offer_revision_pending'`, four terminal revisions coexist beside a
pending one, withdrawing frees the slot immediately, and another offer is
unaffected.

**The module row needed reconciling.** Running the migration function directly
leaves `ps_module.version` behind, which the P5.75 checks reported as
`module_version_row_mismatch` — correctly. Repaired through
`ModuleVersionReconciler::reconcile()`, the supported path, which reported
`already_coherent` on a second run.

Schema 18 → 19, module 1.8.0 → 1.9.0, one additive table, no backfill, migration
run twice with zero drift. 10 774 assertions / 0. 263 files lint-clean. 627
diagnostics / 3 known warnings — the same three as before the phase. Live
verification 103/103 with zero residue. Pilot 1, `stock_available`, the ledger,
the publication and membership #140 byte-identical.

## SSP-4 — TWIZA reviews, decides and promotes (2026-08-13)

**The transaction is the phase.** Everything else is arrangement around one
requirement: it must be impossible to hold a revision marked `approved` whose
terms never reached the offer, or an offer carrying promoted terms whose
revision is still `submitted`. Lock the revision, lock the offer, recompute the
fingerprint **from the locked row**, compare, promote, journal, close — guarded
by the status the lock was taken on — commit or roll back the lot.

**No new tab.** The brief asked whether the existing Cooperative offers tab was
the right home before creating one, and it is: a proposal is a thing that
happens to an offer, and the tab already carries employee authentication, the
admin token, `tabAccess['edit']` and a POST requirement for every write. The
two review actions joined that guarded list and inherited all four. A new tab
would have re-declared each of them, which is four more places to get wrong.

**A diagnostic I wrote reported correct code as broken, and it was right to
fail.** `revision_promotion_skips_fingerprint` compared the file positions of
`lockOffer(` and `matches(`; the lock lives in `loadUnderLock()` at the bottom
of the class and the comparison in `approve()` near the top, so text position
said "compared before locked" while execution order said the opposite. Each
claim is now made against the method that has to satisfy it. Position is not
order, and a check that confuses them reports the innocent.

**One mutation survived the first pass**: removing both review actions from the
guarded write list. Topic 626 was finding the action names in the dispatch block
below the list — present while the guard was gone. It now asserts membership of
the `$writeActions` array specifically. Nineteen of twenty were caught first
time; twenty of twenty on the second.

**Topic 619 failed against my own version bump, one phase after I cured thirty
topics of exactly that.** It asserted `'19'` and `'1.9.0'` as literals. The
invariant is the agreement between the constants and the newest migration on
disk, not the numbers; it now reads that.

**The live harness asked the schema for something the schema correctly
refused.** Four TEST offers on one cooperative and one product violate
`uq_ts_offer_coop_product_attr` — one offer per (cooperative, product,
combination). 1062. Four cooperatives, one offer each; the rule was right and
the fixture was wrong.

**The `ps_module` row lagged the code, and the reconciler said so.** Invoking
the migration directly updates `ts_schema_version` and the configuration keys
but not `ps_module.version`, which the Back Office normally writes.
`module_version_row_mismatch` and `module_version_stale_schema_current` both
fired — P5.75 built them for precisely this state — and `reconcile()` verified
the schema was genuinely complete before correcting the row. A repair that
checks first.

**D10 is resolved, one phase after it was deferred.** SSP-3B declined the
price-history provenance column because nothing there wrote a price; SSP-4 is
that writer, so the column is now justified rather than speculative. Nullable,
never backfilled, and the actor is unchanged: a cooperative proposes a number
and the price becomes operational because a named employee approved it.

11 013 assertions / 0. 267 module files lint-clean. 636 diagnostics / 3 known
warnings — the same three as before. Migration run three times, zero drift after
the first, no price-history row read or moved. 20 mutations, 20 caught, 288
files byte-identical afterwards. Live 70/70, residue none, all 12 business
counters returned, Pilot 1 and `stock_available` byte-identical, and no revision
was ever created for offer #289.

## SSP-5 — cooperative product proposals (2026-08-13)

**The phase with the motive to write the catalogue, and it did not.** D1 and
ADR-207 settled that in SSP-0 with three measured reasons, and the third is
still the one that matters: every active product sits on a US-DC 6% tax rules
group a code-created product would silently inherit and then settle wrongly
from. Materialisation is linking an id an employee typed after creating the
product in PrestaShop's own screens, where the tax field is visible. What is new
is that the absence is now checked — a source diagnostic and a test each walk
the module for a catalogue write.

**The catalogue-write scanner reported itself on its first run.** Two offenders,
both its own search needles. Seventh time this module has hit ADR-165; the file
that must name the constructs is exempted, exactly as the eligibility scanner
already was.

**And then the test suite caught the same thing one level up.** Topics 9, 117
and 137 scan `OfferIntegrityRepository` for destructive SQL, and my new check's
needles are strings that survive comment-stripping — correctly, because a real
statement lives in a string too. Topic 9 already had the answer: a
`$detectorOnly` exemption for `StockIntegrityRepository`, which searches for
writes and performs none, with its inertness pinned separately. It is
`$detectorFiles` now and holds two.

**Two production checks were measuring method names, not database access.**
`access_space_write_action_present` and topic 598 both matched `->update(`,
which now also matches `$service->update(...)` — a domain command that reaches
SQL only through a repository that narrows it. Both restated to assert what
actually matters: the controller holds no Db handle and issues no statement.

**Four of twenty mutations survived the first pass**, and every one was
invisible to a source scan: dropping the tenant predicate from the SQL while
leaving the guard clause, editing a submitted proposal, ignoring the
existing-offer conflict, and accepting a blank rejection reason. Topic 636 was
written in response — the same answer SSP-3B's topic 620 gave to the same
question. Twenty of twenty on the second pass.

**The in-memory double answered the wrong query.** Seeding `` `id_product` = 1253 ``
for the product-existence check also matched the existing-offer lookup, so every
clean materialisation looked like a conflict. The needle is now one only the
existence check carries. A double that matches by substring will eventually
answer a query you did not mean.

**Topic 627 failed against this phase's version bump**, one phase after topic
619 did the same and was cured. Both now assert the agreement between the
constants and the newest migration on disk rather than a typed number.

**Two questions went back to the owner rather than being decided quietly:**
whether an approved proposal may link to an offer that already exists — the
refusal is the fail-closed half and can be relaxed without rework — and whether
proposal review needs media, which is an upload subsystem's worth of governance
and not a field.

11 858 assertions / 0. 273 files lint-clean. 646 diagnostics / 3 known warnings,
the same three as at preflight. Migration run three times, zero drift after the
first. 20 mutations, 20 caught, 294 files byte-identical. Live 50/50, residue
none, all 13 counters returned, **the catalogue never grew**, and product #1253,
Pilot 1 and `stock_available` are byte-identical.

---

## TAX-GOV-1 — the audit that reversed its own premise *(2026-08-13)*

Every phase since P0 has carried the sentence *"all 16 active products sit on a
US-DC 6% tax group"*, and every phase drew the same conclusion from it. The
claim is **true**. The conclusion was **wrong**.

`US-DC Rate (6%)` has exactly one rule: **country 21, state 56**. Morocco is
**151**. Run through PrestaShop's own `TaxRulesTaxManager` — not reasoned about,
run — a Moroccan address resolves to **no matching rule**, and no matching rule
means **no tax**, not a default rate. Five contexts were measured and the
history agrees with all of them: **598 orders, Σ tax `0.000000`, one distinct
`tax_rate` (`0.000`), `order_detail_tax` and `order_invoice_tax` both empty.**

Nobody was ever overcharged. Nine months of documentation implied otherwise
because it read a group **name** and stopped there — which is precisely what the
module's own diagnostic does, and §17 of the audit says so about it.

**The root cause took one configuration key: `PS_LOCALE_COUNTRY = 'us'`.** The
shop was installed as a US shop. The 52 US groups are install fixtures, ids
contiguous, 52 of 52 named `US-`. Morocco's pack arrived later at ids 53–56 and
the locale key was never changed. No module writes `id_tax_rules_group`; no
owned module contains the literal 52; PrestaShop stores no default group. Why
each individual product points at it is **not recorded anywhere**, and rather
than construct a story from `date_add` ordering — which does not support one,
since the very first product created already carries 52 — it is classified
**unknown** and left there.

**Two findings nobody was looking for.** Morocco's **7 % tax has no rules
group**: `localization/ma.xml` declares *"MA Reduced Rate (10%)"* twice, and the
second block — carrying `id_tax="4"`, the 7 % tax — was collapsed by the
importer. It is a **core file** and was left exactly as found. And the store is
**split on HT/TTC**: three native groups display tax-excluded, `ClientQO`'s
**519 customers** display tax-included. At 0 % the two are the same number. That
is the whole reason it has never been noticed, and the reason it becomes a
customer-visible price change the day anything is corrected.

**ADR-209 was checked against the code it gates.** Its evidence says any HT/TTC
margin computed today is arithmetically wrong. Settlement is
`bcmul(quantity, purchase_price_snapshot)` — one line, no tax term — and **no
TWIZA class reads `ps_product.price` at all**. There is no margin to be wrong.
The gate stands anyway, for a reason worth stating plainly: a cooperative cannot
be shown what its goods sold for while that number means one thing to 519
customers and another to 590, at a rate nobody chose. The correction is recorded
as evidence in the audit; **no accepted ADR was edited, and no new one was
created — this phase surfaced a business decision, not an architectural one.**

**ADR-118 caught me again**, in my own harness: `getRow()` with an explicit
`LIMIT 1` in the SQL, PrestaShop appends a second one, **1064**. Ninth time this
pattern has been paid for. It cost one re-run.

Nothing was written. Ten fingerprints taken and re-verified: products, product
shops, `tax`, `tax_rule`, `tax_rules_group`, `stock_available`, offers,
movements, batches, specific prices — **all identical**. 11 858 assertions / 0.
**646 diagnostics / 3 known warnings**, the same three as at preflight, one of
which is the tax warning still correctly firing on Pilot 1.

The store took a real order during the audit — 597 → 598. It is written down
because §14's rollback design assumes exactly that: **a full dump restore would
destroy it**, so the rollback restores rows by id and never sweeps by value.

---

## TAX-FIX-1 Gate A — the decision that turned a price question into arithmetic *(2026-08-13)*

TAX-GOV-1 ended with six questions. The owner answered the one that mattered:
**the catalogue price is the final price the customer pays.** That single
sentence removes all the discretion from the correction. `TARGET_FINAL_TTC` stops
being a negotiation and becomes a measurement — `Product::getPriceStatic()`, run
today — and the new base price stops being a judgement and becomes
`TaxCalculator::removeTaxes(TARGET)`. Sixteen products × four Moroccan rates,
sixty-four round-trips, **every one returning the target exactly at two decimals.**

**The discounts were the part I expected to lose, and did not.** All three active
specific prices are `reduction_tax = 1`, and `classes/Product.php:3969-3978`
leaves such a reduction alone when the tax-included price is being computed —
neither the `removeTaxes` nor the `addTaxes` branch fires. So 159.00, 169.00 and
169.00 hold at 20 %, 14 %, 10 % and 0 %, and **no `specific_price` row needs to be
touched.** That was read out of PrestaShop's source rather than assumed from the
column name, which is the difference between this phase and the sentence
TAX-GOV-1 had to correct.

**Two things turned up that nobody asked for.** `ps_product.price` says 199.00
for product #1240 and `ps_product_shop.price` says **189.00** — and the front
office reads `product_shop`. TAX-GOV-1's inventory read `ps_product` and was
therefore wrong on that one row; the active catalogue total is **24 869.00**, not
24 879.00. It gets its own wave and its own owner question, because a bulk write
would silently pick a winner in a disagreement nobody has adjudicated. And the
catalogue is plainly **two businesses** — 16 active Moroccan crafts, 53 inactive
imported gadgets — which is D2 showing up in the data rather than as a principle.

**The group question answered itself once the buyers were counted.** ClientQO
displays tax-included and carries **491 of 495 buyers and 599 of 605 order rows**.
The three tax-excluded groups have **four buyers between them, ever**. So D1 is
already the lived behaviour of the shop, and switching the other groups is a
shop-wide change kept deliberately outside every wave rather than folded in
because it looked tidy.

**Exempt versus zero-rated is representable, and I nearly modelled it wrong.**
The obvious mapping for exempt is `id_tax_rules_group = 0` — and this database
already has **four products sitting there by accident**, with 224 order lines. A
deliberate exemption would have been indistinguishable from a product nobody ever
configured. `TaxCalculator::getTaxesName()` shows the honest discriminator:
`"TVA MA 0%"` against `""`. So exempt needs its own named group, as a Wave 0
prerequisite, not a reuse of the accident.

Nothing was written. Eleven fingerprints identical, 11 858 assertions / 0,
646 diagnostics / 3 known warnings, 273 files lint-clean. The shop took **three
real orders** during the phase and product #1253 was **renamed by the owner
mid-phase** — both recorded, because Wave 6 depends on that row and it must be
re-confirmed at execution rather than trusted from this document.

Every one of the sixteen rows still reads `OWNER/ACCOUNTANT CLASSIFICATION
REQUIRED`. That is the deliverable, not a shortfall.

---

## TAX / PRICING boundary closed — the phase that ended by not building anything *(2026-08-13)*

TAX-FIX-1 Gate A produced a 64-cell table proving a target TTC survives any of
four Moroccan rates, and the honest reading of that table is not "now build the
engine". It is **the engine already exists and it is PrestaShop's**.
`TaxCalculator::removeTaxes()` gave the base price; `addTaxes()` gave it back,
exact at two decimals, sixteen products by four rates. `Product.php:3969-3978`
kept every discounted price without touching a `specific_price` row. There was
nothing left for a module to compute, and a second implementation of a price is
just a second answer waiting to disagree with the first.

So this phase closed the scope instead of continuing it. **One ADR, one test
topic, no production code changed, no business data written.**

**The boundary was already true — that was worth measuring rather than assuming.**
The module contains no `getPriceStatic`, no `TaxCalculator`, no
`TaxManagerFactory`, no `addTaxes`/`removeTaxes`, no `price_display_method`, and
it **never selects a catalogue price column at all** — `ProductCatalogue` reads
identity, `active` and the tax *group*, precisely so it can warn about it. Money
arithmetic lives in two files, both supply-domain. `seedDraftOffer` writes no
catalogue field. The batch snapshot is copied from the offer at
`ReceivingCommitService:489`, so a later catalogue price or tax change cannot
reach a historical cooperative payment. **Nothing contradicted the architecture,
which is the answer the STOP condition was there to catch.**

**Topic 637 pins it, and it took four attempts to make it honest.** Two of my
first mutations survived because I planted them in comments — which
`strip_php_comments()` correctly removes, so those were bad mutations, not a weak
test. A third survived for a real reason: my needle was `` `product_shop` `` with
both backticks, and a table name in this codebase reads
`_DB_PREFIX_ . 'product_shop`, so the opening backtick never adjoins it and the
check matched nothing. And the first run failed on the two **validators**, which
name `wholesale_price` in order to **forbid** it — ADR-165's self-matching
scanner, for the eighth time, the guard reported as the breach. Final score:
**six mutations, six caught, 268 files byte-identical.**

**ADR-224 supersedes a direction, not a decision.** ADR-017, ADR-050, ADR-127,
ADR-204, ADR-207, ADR-209 and ADR-221 all stand unedited, and both tax documents
stay in full. Nothing was deleted; the product matrix is still there for the day
an accountant fills in the one column it is waiting on.

**The roadmap reassessment turned up something the phase numbering had hidden.**
SSP-6 and SSP-7 are both blocked, both on business decisions rather than
engineering. But SSP-2's recorded scope was "authenticated read-only area **and
onboarding**", and only the first half ever shipped:
`OwnedResource::COOPERATIVE` sits in **neither** `writableResources()` nor
`neverWritableResources()`, which is exactly the shape of something nobody
decided. A cooperative still cannot edit its own profile. That is a non-financial
workflow, ADR-209 explicitly exempts it from the tax gate, and it is the smallest
coherent thing left to do.

11 869 assertions / 0. 646 diagnostics / 3 known warnings. 273 files lint-clean.
Eleven fingerprints identical. `_PS_MODE_DEV_` false. Nothing started.

## Vendor + Solidarity governance review — the engine has nothing to attach to *(2026-08-13)*

The brief asked what architecture a solidarity allocation engine needs. The
answer the repository gave first was blunter: **there is no decision point to put
it in.**

TWIZA's chain runs `cooperative ships → batch (with a cooperative snapshot) →
customer orders → reservation → batch allocation → fulfilment → settlement priced
from the snapshot`. The vendor who gets paid is decided **retrospectively, by
which physical batch was consumed**. I checked all 60 owned tables for one that
carries both an order and a cooperative: exactly one does, `ts_settlement_line`,
and it inherits the cooperative from the batch. The engine the owner describes
picks a vendor *before* any stock exists — the `made_to_order` path — and that
path has no fulfilment mechanism whatsoever. Reservations, fulfilments,
settlements, returns and shipments: **0 rows each**.

**Then the order funnel changed the timing question.** 602 orders, 2 549 state
transitions, and a state machine full of *Appel 1 NA*, *A rappeler*, *Annulée –
Pas de réponse*. **246 reach confirmation, 144 reach delivery, 238 are cancelled**,
median 110.5 hours. This is a call-centre COD operation, and allocating at order
placement would hand ~59 % of "opportunities" to orders that never happen. If
fairness counted allocations rather than realised work, a cooperative could be
"given" a hundred orders and earn nothing from any of them.

**Three of the owner's five factors are not computable from facts.** Geography is
the worst: `ts_geo_province` and `ts_geo_city` are **empty tables**, the pilot
cooperative has a region and nothing below it, latitude and longitude are NULL —
and on the customer side **580 of 788 addresses have `city = "-"`**, 58 are empty
and 33 say "City". There is no path from a PrestaShop address to a TWIZA region at
all. Rating is simpler: **every review table on the installation has zero rows**,
and product reviews would not be vendor reviews anyway. Reliability is the subtle
one — 110.5 hours of median delivery is mostly carrier time across Ozon Express
and FORCELOG, and the largest cancellation buckets are *Pas de réponse*,
*Doublon* and *Numéro non valide*, none of which a cooperative caused.

**The capability model turned out to already exist, twice.** Once as the thing to
copy — `CooperativeAction::matrix()` is keyed by `(resource, action)`, which is
precisely what a capability is, so the taxonomy is *derived* rather than invented
and there is no second vocabulary to drift. Once as the thing not to copy —
`ts_sales_point` carries six `can_*` boolean columns, which is exactly the bag of
booleans the brief warned against, and it works there only because there is one
sales point.

**On the algorithm I did not pick by name.** A static weighted score has the
feedback loop built in; proportional fairness is the right destination but needs
pools that need history that does not exist; machine learning has nothing to learn
from. Lexicographic tiers with a fairness deficit first is the one where every
step is a sentence you can say to a cooperative that did not get the order — and
explainability is not a nice-to-have when the product's whole claim is equity.

**PRODUCT-P17 stays blocked, and the reason moved.** Its political gate —
"fairness criteria agreed" — is now partially cleared, because the owner supplied
the intent. Its other gate, "deliberately comes last, after real sales data
exists", is not cleared and is not close: one cooperative, one offer, zero
allocations. A simulator comparing four policies would return the same vendor four
times. Naming five factors is not freezing a policy, and I listed the nine
decisions that still need it.

The pivot in the proposed sequence is phase 4: an **opportunity record in observe
mode**, recording what would have been chosen and controlling nothing. It is the
smallest thing that converts fairness from an argument into a measurement, and it
can run for months while cooperatives are recruited.

Nothing was implemented. Eleven fingerprints identical, 11 869 assertions / 0,
646 diagnostics / 3 known warnings, `_PS_MODE_DEV_` false, schema 21 untouched.

## Seller model & allocation architecture review — the bridge was already there *(2026-08-13)*

I told the owner last time that the allocation engine "has no order-chain to
attach to". That was too strong, and this pass found out why by reading
`quickorder` instead of reasoning about it.

`modules/quickorder/controllers/front/submit.php:782` **fires**
`actionQuickOrderBeforeValidateOrder`, wrapped in a try/catch that turns a
listener error into a controlled refusal and treats a non-empty return as a veto.
`twizasolidarity.php:422` **implements** it — resolve the plan token,
pre-validate the plan, **create the reservation before the order exists**, veto if
the stock has gone. The module is registered on it, and on `actionValidateOrder`
for the binding. The whole contract is built, on both sides, with the failure
semantics already thought through.

And it has never run once. `ts_cart_context` 0, `ts_order_context` 0,
`ts_stock_reservation` 0, `ts_order_fulfillment` 0. The gate is not a missing
mechanism; it is a **request field** — `contractRequired()` reads
`ts_contract_required` from the submission, which TWIZA injects only on a page
where it rendered a quote, so an ordinary product page never enters the path.

That reframes the whole roadmap. Proving the downstream chain is a *verification*
phase, not a construction phase — and **eight subsystems** are in the same state:
built, tested, zero production rows. That, not the fairness algorithm, is the
programme's real risk.

**Two more things I had under-stated.** `ts_order_fulfillment` already models a
fulfilment **group** — its own sales point, delivery mode, status and failure
code, many per order — so allocating per line and grouping by seller invents
nothing; P10 modelled it years of phases ago. And the entire TEST-dataset
contract the brief asked me to design **already exists**: `FixtureCleaner` with a
`TEST-` prefix, CLI-only execution, refusal to delete anything still referenced,
`--dry-run`, and **ten residue diagnostics** watching for leftovers. The right
answer to "design a fixture strategy" was to go and find the one that was already
proven.

**On metrics I changed my mind against my own previous note.** I had reached for
the Gini coefficient. It is undefined with one seller and unstable below about
five, which is exactly the range TWIZA will actually operate in for a long time.
Jain's fairness index is bounded and stable at small n. The honest headline pair
is *percentage of sellers with zero opportunity* — which is unambiguous — and
Jain's, with Gini kept for later when there are enough sellers for it to mean
anything.

**And I declined to generalise the seller.** The product language says "seller";
the schema says cooperative in 60 tables and 11 869 assertions. But
`OwnedResource::ownerColumn()` and `CooperativeAccessPolicy::scopeValue()`
already key the authorization core on a tenant id rather than on the word, so the
seam is where it needs to be. Renaming everything for a second seller type that
does not exist is a large refactor with no user.

Nothing implemented. Eleven fingerprints identical, 11 869 assertions / 0, 646
diagnostics / 3 known warnings, `_PS_MODE_DEV_` false, schema 21 untouched.

## P17-C — the laboratory, and what it refused to flatter *(2026-08-13)*

The point of a simulator is to be able to be wrong in public. This one was,
three times, and each time the fixture was the liar rather than the code.

**Mutation testing found three invariants nobody had actually tested.** Merging
made-to-order capacity with physical stock — the ADR-091 wall — changed no
outcome, because every made-to-order offer in every fixture had zero stock, so
the sum was the same number. Deleting the newcomer tier changed no outcome,
because the newcomer also happened to hold the largest deficit, so the tier below
reached the same seller. And the tie-break test used a policy that has no
`usort`. Topic 646 exists for exactly those three, each isolated so that only the
invariant under test can produce the answer: an offer with **500 units of stock
and a capacity of 2** that must refuse a demand for 3, a newcomer and a veteran
with **identical value received**, and a three-way tie fed in two different
insertion orders.

**One mutation survives, and it should.** Neutralising the lexicographic
tie-break changes nothing — because `SimulationState::offersForProduct()` already
orders candidates by seller id and PHP 8's sort is stable. Removing the candidate
ordering alone also changes nothing, for the mirror reason. Removing **both** is
caught. That is defence in depth behaving correctly, and a single-mutation
methodology cannot catch a redundantly guaranteed invariant by construction. The
honest move was to write the double mutation as the evidence, not to delete one
of the two guarantees so the other became "testable".

**The results did not flatter the design I had sketched.** The lexicographic
policy — the one the architecture review leaned toward — was the *worst* of the
four fairness policies at 25 sellers: Jain 0.4947 on opportunity and 0.3044 on
value, against 0.9871 / 1.0000 for a plain value-deficit. The cause is its own
locality tier, sitting above the deficit tier: with four regions it partitions
the marketplace into four small marketplaces and solidarity stops operating
across the country. Turning locality off gives 0.9996 on value and drops the
local ratio from 99.4 % to 23.9 %. Neither is right; the owner has to choose,
and now the choice has a number instead of an intuition.

**Two negatives worth as much as the positives.** The deficit-round-robin quantum
does nothing here — identical Jain and identical max-run at 10, 100, 1 000 and
5 000 — because every eligible seller appears every round and the credit cancels.
And shorter fairness windows were *less* fair, not more: lifetime 0.9930, 90 days
0.9599, 30 days 0.9188. Forgetting re-advantages whoever was ahead. I had assumed
the opposite about both.

**The control did what it was built to do.** Performance-only allocation left
**84 %** of eligible sellers with nothing at 25 sellers, and produced a run of
**816 consecutive** allocations to one of them. That is not a subtle long-horizon
effect and it did not need a big simulation to appear.

**And the eligibility boundary held without being restated once.**
`OfferSupplyEligibility::decide()` turned out to be a pure function over eight
facts, so the simulator builds the row and the production class judges it. No SQL
was copied, no conjunction re-implemented; making the adapter stop delegating
fails 31 assertions. Eligibility violations and capacity violations were zero in
every run of every policy.

Nothing was written. 12 001 assertions / 0. 292 files lint-clean. 647
diagnostics / the same 3 known warnings. 287 files byte-identical after
mutations. Eleven production fingerprints unchanged, `_PS_MODE_DEV_` false,
schema 21.

## P17-B — the record that had to refuse to know things *(2026-08-13)*

Most of this phase was spent deciding what **not** to write down.

The customer's region is the clearest case. Every fairness policy P17-C compared
wants it, and the shop has a `city` field sitting right there — 580 of 788
saying `-`, 33 saying `City`, 20 saying `À définir`. Inferring a region from
that would have produced a column full of confident nonsense that no later
analysis could distinguish from truth. So `customer_region_resolved` is NULL, it
is expected to stay NULL, and a mutation that fabricates region 6 fails the
suite. The same for rating, capacity nobody declared, and category
specialisation that does not exist as a relation: `fact_unavailable` is a value,
and it is evidence about the system rather than about the seller.

**Six mutations survived the first pass**, and the sharpest one taught me
something I had got wrong. I had checked that no PII column exists on the
opportunity table and that no candidate field is customer-shaped — and then a
mutation added `firstname`, `lastname` and `phone` to the *geography SELECT*,
stored none of them, and passed everything. Not storing a name is not the same as
not asking for one: by the time you have selected it, it is in memory, in the
slow-query log, and one careless column away from the table. The assertion that
catches it now exists because the mutation embarrassed the assertions that did
not.

**PrestaShop cost an hour, and the cause is worth writing down.**
`Db::insert()` with `$null_values = true` turns an **empty string into SQL
NULL** — `classes/db/Db.php:460`, `$null_values && ($value['value'] === '' || null === $value['value'])`.
This project already had the mirror of that lesson recorded, that `false` there
turns NULL into `''`. So an eligible candidate, whose exclusion reason is
legitimately empty, was silently rejected by a `NOT NULL` column while the
*ineligible* candidate inserted fine — one row of two, no exception, because
`addCandidate` catches. The honest fix was not a sentinel string: "no exclusion
reason" genuinely is the absence of one, so four columns became nullable.

**Two contract mismatches came from picking up an interrupted pass.** I found a
`OpportunityObserver` I had started and an `AllocationOpportunityObserver` that
was more complete and used the ledger correctly — so I deleted mine rather than
keep two answers to the same question, which is the failure mode this programme
guards against everywhere else. Then the surviving observer called
`repository->record()` and `priorFor()` against a repository that offered
`open()` + `addCandidate()` and `priorCounts()`, and declared `observeLine(): array`
while returning the repository's `int`. Both were found by running the thing
rather than by reading it.

**One mutation survives and should.** Removing the duplicate guard from
`record()` changes nothing, because `open()` checks again and a UNIQUE index
checks after that. Removing **both** is caught. Same shape as P17-C's
determinism finding: a single-mutation methodology cannot catch a redundantly
guaranteed invariant, and the answer is the double mutation as evidence, not
deleting a guard so the other becomes testable.

**And the observation point was an argument with the existing code.**
`hookActionValidateOrder` returns early for any order without a plan token —
which is all 602 of them. An observer placed anywhere after that would have seen
nothing, forever, and reported healthily. It goes first, in its own `try`, and a
test asserts the ordering rather than trusting it.

Nothing production moved. Eleven fingerprints identical, Pilot 1 intact, zero
rows in all three new tables, observation OFF, `_PS_MODE_DEV_` false. 12 604
assertions / 0. 653 diagnostics / the same 3 known warnings. 296 files
byte-identical after mutations. Live 33/33 with no residue.

## SSP-2B — the layer that had to refuse to grant *(2026-08-14)*

The owner asked for two things that pull against each other: TWIZA must be able
to **extend** one cooperative's permissions, and a cooperative must **never** be
able to reach TWIZA's own authority. Most of this phase is the seam between
them.

The answer is that some authority is **non-delegable**, and the guard is
duplicated on purpose — the writer refuses to create the row and the reader
refuses to honour one that exists anyway. I only found out how load-bearing the
duplication was when mutation testing removed each half separately and **both
survived**: the other guard was still standing. Removing the writer's guard
alone left a system that stored a bad row and correctly ignored it. That is
defence in depth working, and it needed a behavioural test on each side rather
than one test on the pair.

**The layer is a conjunction, and that is the whole design.** It would have been
easy to make the capability the answer — resolve it, return it, done. Instead it
runs *before* `CooperativeAccessPolicy::mayPerform()` and cannot skip it, so
membership, governance status, role, action and row ownership all still decide.
The mutation that replaces the policy call with `allowed => true` fails six
assertions, which is the number I wanted to see.

**Defaults in code, deviations in the table.** The alternative — a row per
capability per cooperative — would have put twenty rows of no information into
the table on day one and made "what does an ordinary cooperative get?" a
question you need a database to answer. So default is the *absence* of a row, a
reset is a `DELETE`, and the migration seeds nothing. All three tables closed the
phase at zero rows, which is the correct initial state and says exactly what it
looks like.

**Two of my own tests were wrong in ways only mutation could show.** One
asserted that a reset's `DELETE` "names the capability" by looking for the word
— and the table is called `ts_cooperative_capability`, so the assertion passed
even with the predicate deleted, which is a reset that wipes every override a
cooperative has. The other was a scripted database routing
`ts_cooperative_capability` into the `ts_cooperative_product_offer` branch,
because one string is a prefix of the other; the effect was that a non-delegable
refusal arrived for the *default* reason, and the test that claimed to exercise
the guard never reached it.

**Two accepted invariants had to be restated rather than loosened.** Topic 9
forbids `DELETE FROM` outside the installer; a capability reset and a dropped
specialisation are both deletes. They are **current-state declarations**, not
evidence — the history lives in the audit trail, which nothing deletes — so the
exemption is narrow and carries a new assertion that each file may delete from
its own declaration table and nothing else. And topic 122's needle for "nothing
creates a cooperative" matched `insert(self::TABLE_CATEGORY, ['id_ts_cooperative' => …])`
— a foreign **key column**, not the table. It now resolves the constant.

**Geography went to the reviewed side, and I changed my mind doing it.** A
telephone number is a fact the cooperative knows best; a region is a lever on
future allocation fairness. Self-serving it would have handed vendors a quiet
hand on the scale before the scale exists.

Nothing production moved. Eight fingerprints identical, cooperative #303 and
membership #140 untouched, three new tables empty, observation still `observe`,
`_PS_MODE_DEV_` false. 12 993 assertions / 0. 660 diagnostics / the same 3 known
warnings. 16 mutations, 16 caught, 305 files byte-identical. Live 55/55, zero
residue.

---

### 2026-08-14 — P17-B.2, and the measurement that mattered more than the code

I expected this phase to be blocked on the dataset. It is — §33 applies, and the
importer and template are what P17-B.2 delivers instead of a national list I
would have had to invent. But the dataset is the second problem.

**The first is that this shop does not ask its customers where they live.**
`quickorder` writes `postcode = '00000'` literally, and `-` for a missing city.
706 of 853 Moroccan addresses carry the first, 643 carry the second. Of the 602
delivery addresses attached to real orders, **three** have an informative
postcode and **two** have a usable city name. So the ceiling on any resolver,
with a perfect national dataset behind it, is **0.7% of orders**.

That number decided the shape of the coverage report. Reporting a single
percentage would have blamed the resolver for a form field that does not exist,
so the report separates what the address *carries* from what the resolver *did*
with it. The first is a fact about checkout and cannot be improved by any amount
of reference data.

**`00000` is the trap this phase exists to avoid.** It is five digits, all
numeric, and passes every test you would write for a Moroccan postcode. One
mapping row for it would resolve four fifths of the shop to a single region at
`exact_postcode` confidence, and the resulting statistics would look like
excellent coverage. It is refused in three independent places, and I gave the
diagnostic the loudest comment in the file.

**I did not let the resolver guess once.** `Rbat` is one edit from `Rabat`; it
resolves to nothing, and the suggestion lives in a method `resolve()` never
calls, so there is no branch in which it could become authoritative. A city name
appearing in two regions returns `ambiguous` with **no region at all** — not the
first row, not the lowest id. A fabricated locality is indistinguishable from a
real one forever afterwards, and every fairness measurement taken later would
inherit it silently.

**Two of my predecessors' assertions were wrong, and mutation is not what found
them — the new table was.** `ts_geo_postcode` declares a column called
`postcode`, and two PII checks that had been reading from their own table to the
end of `install.sql` lit up. Bounding them revealed the second defect: the cart
context has never had an `id_order` column, and the assertion claiming it did had
been matching a table three thousand lines below since P8. Both restated to what
they meant, both re-mutated to prove they still bite.

**The header column was carrying the wrong kind of value.** P17-B's
`locality_resolution` held a `LocalityFact` and wrote `same_region` whenever a
region resolved — claiming a comparison no seller had taken part in. It never
fired, because the region was hard-coded NULL. It now carries the confidence
class, which is what its name always said, and the customer/seller comparison
stays where the two sides actually meet: the candidate row.

Nothing production moved. Cooperative #303, the twelve regions, every address,
`stock_available`, the ledger — all byte-identical. Both new tables empty,
observation still `observe`, `_PS_MODE_DEV_` false. 13 333 assertions / 0. 671
diagnostics / the same 3 known warnings. Live 58/58, zero residue.

## 2026-08-14 — P17-B.2, and the answer was in `quickorder` all along

I built the resolver the brief asked for and then measured what it could
possibly resolve. **Four addresses out of 602.**

`quickorder/controllers/front/submit.php:487` reads
`$addr->postcode = '00000'`, and line 449 defaults the city to `'-'`. That is
99.5% of the delivery addresses on this shop. No province list, however
authoritative, changes that number — which is why the coverage report separates
"what the address carries" from "what the resolver resolved". Reporting only the
product of the two would have blamed the resolver for a missing form field.

`00000` is the trap I spent longest guarding. It is five digits; every
structural test passes it. One mapping row would have resolved 82.8% of Moroccan
addresses to a single region at the highest confidence the resolver has, and the
statistics would have looked excellent. It is refused three times now.

**I did not write a province list.** It would have taken twenty minutes and been
indistinguishable from an accepted one six months later. The search is recorded:
`RegionSeeder` has the 12 accepted regions, `landingpagecod` has a sentence
naming cities inside a language-model prompt, PrestaShop has zero Moroccan
states. None of that is a dataset.

**Two accepted invariants were restated, and both had been passing for the wrong
reason.** Topics 281 and 339 read `substr($sql, $start)` — from their table to
the end of `install.sql`. `ts_geo_postcode` was simply the first later table to
declare a word one of the lists forbade. Bounding them revealed that
**`ts_cart_context` has no `id_order` column**: "and so is the order" had been
matching a table three thousand lines away for eighteen schema versions.

**Five mutations survived the first pass.** Three were real gaps — the
repository's alias-collision guard was shadowed by the importer's, the city
duplicate-code check was never tested because I had only written the province
case, and nothing asserted that the seller region cannot come from `$_GET`. The
other two are one invariant guarded twice: the resolver catches its own failure
and the observer catches it again, so neither mutation alone can be seen. The
honest answer was the double mutation, not deleting a guard to make the other
testable.

Nothing production moved. Thirteen fingerprints identical, cooperative #303 and
the 858 addresses untouched, both new tables empty, observation still `observe`,
`_PS_MODE_DEV_` false. 13 347 assertions / 0. 671 diagnostics / the same 3 known
warnings. Live 67/67, zero residue.

## 2026-08-14 — QO-GEO-1, and the second defect I was not looking for

The brief was three lines of `quickorder`: a form with no city field, a
controller that turned the resulting blank into `-`, and an address created with
`postcode = '00000'`. Those three lines are the entire reason P17-B.2's resolver
had a 0.7% ceiling.

Tracing the flow to write them up, I found something worse. `createAddress()`
reused the customer's existing Quick Order address and called `update()` on it.
`Address::update()` mutates in place, and orders reference addresses by id — so
a returning customer typing a new address rewrote the recorded delivery address
of every order they had ever placed. **57 addresses back more than one order,
covering 156 of 602. One backs 35.** Collecting better data would have made it
worse, so it was fixed in the same phase: a used address is retired and
replaced, exactly as PrestaShop's own `delete()` does.

**`00000` is the thing I spent longest getting right.** It is five digits. Every
structural check passes it. The temptation is to treat "malformed" and
"fabricated" as one question, and the whole value of `PostcodeFormat` and
`QuickOrderAddressInput` is that they are two.

**I removed the redundant `pSQL()` from the city and left it everywhere else.**
`ObjectModel::formatValue()` escapes again, so `M'Diq` — a real Moroccan town —
was being stored with a literal backslash. That is squarely this phase's
business for the city and squarely not for `firstname`. Reported, not fixed.

**Three mutations survived the first pass, and two were my own fault.** The
city-default mutation added unreachable code rather than a defect. The
resolver-call mutation was caught — it made the suite die — and my harness read
"no RESULT: FAILED" as a pass, which is the wrong success criterion for a
process that can fatal. The third was real: deleting `validateProduct()` entirely
satisfied every ordering assertion, because `strpos()` returns `false` and
`false < 5` is true in PHP. Existence is now asserted before order.

Nothing production moved. Thirteen fingerprints identical, 858 addresses
unchanged, 602 orders unchanged, observation still `observe`, no schema change
in either module. 145 → 185 quickorder assertions / 0. 13 354 twizasolidarity
assertions / 0. 671 diagnostics / the same 3 known warnings. 16 mutations, 16
caught, 364 files byte-identical. Zero TEST residue.

## 2026-08-14 — GEO-DATA-1: the dataset is real, and it resolves nothing

I found the authoritative source quickly — Poste Maroc publishes locality
postcodes on data.gov.ma under ODbL, which is about as good as provenance gets.
It maps onto the twelve governed regions with 14 labels and no leftovers, and
produces exactly 75 provinces, which is Morocco's official 13 prefectures plus
62 provinces. That number arriving by itself was the moment I believed the
mapping.

Then I measured what it would buy, and the answer is **0% of order addresses**.
The file has no `10000` and no `20000`; its prefixes skip the `10` and `20`
series entirely. It is a rural register, and this shop sells to cities. The two
real order addresses on the whole shop carry `10000 / Rabat`, and `10000` is in
neither BAM register — the agency file lists `10002`, `10003`, `10004`, because
BAM registers agencies and localities, not the round code customers type.

So the honest recommendation is not "import it". It is "import it for what it is
worth — provinces and rural coverage — and find a second source for urban
postcodes", and that is the owner's call to make.

**Three defects, all mine, all caught by things built earlier.**

The importer's §6 name-collision gate refused my file because I hashed raw
source strings: `"TAOURIRT "` and `TAOURIRT` became two provinces. Then, fixing
that, I folded the input but not the lookup table — `identity("L'ORIENTAL")` is
`L ORIENTAL`, the table was still keyed with the apostrophe, and 142 rows
vanished into "unmapped" while the transform cheerfully reported success with
**eleven** regions. Then the new test caught that `sha1()` is lower-case hex
while `GeographyValidator::CODE_PATTERN` is upper-case only: the import worked,
but solely because MySQL's collation is case-insensitive. That last one would
have survived every functional test and died on a collation change years later.

The `ERRACHIDIA` contradiction — 45 rows saying one region, 1 saying another —
is the case I am most confident about. Errachidia is obviously in
Drâa-Tafilalet. The transformer still refuses all 46 rows, because a 45-to-1
majority is a vote, not a fact, and a tool that outvotes its source once will do
it again where I am not watching.

Nothing production moved. Thirteen fingerprints identical, the twelve regions
untouched, all four geography tables still empty, 858 addresses and 602 orders
unchanged, observation still `observe`, no schema and no version change in
either module.

## 2026-08-14 — GEO-DATA-1B: ten thousand rows that resolve nothing

I found the urban dataset on the first search — *Codes postaux des quartiers*,
same publisher, same portal, same licence, and it contains `10000` and `20000`.
For about ten minutes it looked like the phase was over.

Then I looked at its columns: `VILLE`, `QUARTIER`, `NOUVEAU CODE POSTAL`. **No
region. No province.** And the ten cities it covers that matter most — Rabat,
Casablanca, Tanger, Agadir, Oujda — have no parent in Source A either, because
prefecture seats have no rural localities to appear in a rural register.

So Source B alone resolves **0.0% of every population**, and A+B moves the
compliant population from 22.5% to 23.6%. Ten thousand rows, one percentage
point.

The thing that actually matters turned out to be **eleven rows**: a city→province
crosswalk for those prefecture seats takes the compliant population to **80.9%**.
The most valuable missing piece is by far the smallest, and it is the one I was
not sent to look for.

**The round codes are official, and I am glad I checked.** The brief was right
to be suspicious — "do not accept them because customers commonly type them" —
but the evidence went the other way: `10000` appears in Barid Al-Maghrib's own
quartiers register against five Rabat quartiers. It is canonical. Had I assumed
either way without looking I would have got the governance decision wrong.

**Errachidia is now settled, and still refused.** HCP and the 2015 decree both
say Drâa-Tafilalet; the 2011 edition and the agency register both show the
disputed row under the pre-2015 postal region `MEKNES`. It is relabelling
residue. The evidence is as good as it gets — and
`settleProvinceContradiction()` still returns nothing for a 45-to-1 split,
because the vote was never the reason and a tool that outranks its source once
will do it again where I am not watching.

**One mutation survived, and it was the one that mattered.** The refusal
decision lived in the CLI where no test could reach it, so a mutation resolving
Errachidia to the majority passed the entire suite. Moving the decision into
`CompositeSourcePolicy` made it visible; three separate mutations now die on it.

I also emptied the transformer file with a bad shell restore mid-phase and
recovered it from the commit — an argument for committing the working pieces
before starting the mutation round, which I had done.

Nothing production moved. All four geography tables still empty, thirteen
fingerprints identical, observation still `observe`, no schema and no version
change, and no ODbL data committed anywhere.

## 2026-08-14 — GEO-DATA-1B.1: ten rows, two authorities, and a wrong decree number

The crosswalk went from "an analytical device I invented to measure a gap" to
"ten rows each carrying two independent citations" in one afternoon, and the
part I did not expect was how much corroboration was already sitting in a file
I had excluded.

The **BAM agency register** was rejected in GEO-DATA-1B on semantics — its
postcodes are office codes, not places. But it carries a **province column**,
and that column independently places every one of the ten cities under exactly
the parent HCP names. Excluded as a postcode source, decisive as corroborating
evidence for a different fact. Worth remembering: a source can be wrong for one
purpose and authoritative for another.

**Tiflet** was the one I could not get from HCP's regional pages, because it is
not a prefecture seat — it is a municipality inside Khémisset. The agency
register settled it: three Tiflet agencies, all under province `KHEMISSET`, and
HCP puts Khémisset in Rabat-Salé-Kénitra.

**I had the decree number wrong.** GEO-DATA-1B cited "n°2.15.10"; it is **n°
2-15-40** (BO n° 6340, 5 March 2015). It came in from a search snippet and I
repeated it into four files, including a provenance record. A wrong citation in
a provenance record is precisely the failure this whole programme exists to
prevent, and it survived a full phase. Corrected everywhere.

**Four mutations survived the first pass, all the same shape.** Every gate in
the crosswalk loader — unknown status, conflict row, ungoverned region,
laundered provenance — was unreachable, because the committed file is clean and
the tests only asserted that the DATA is good. Driving the loader with
deliberately bad files killed three. The fourth, the provenance exclusion list,
turned out to be redundant against `Wikipedia` and `manually mapped` — the
acceptance whitelist already refuses anything naming no authority. It earns its
place only against *laundering*: "HCP figures via Wikipedia". That is now the
test.

Nothing production moved. All four geography tables still empty, thirteen
fingerprints identical, observation still `observe`, no schema and no version
change, and still no ODbL register data committed — only ten factual rows with
their citations.

## 2026-08-14 — GEO-DATA-1C: the geography is live, and verification earned its keep twice

Five phases of governance, and the import itself took one transaction. What was
worth the wait is that every number matched: 8.9%, 0.5%, 0.8% and **80.9%**,
exactly as GEO-DATA-1B.1 projected from in-memory maps. When a projection and a
production measurement agree to one decimal place across four populations, the
chain that produced them is probably sound.

**Verification caught two real defects, both after I had already committed the
import.**

The first was mine from ten minutes earlier: ten postcodes where Source A and
Source B name *different regions*. I kept A's region and dropped only the city,
reasoning that A outranks B. That is precedence misapplied — precedence decides
who wins a fact one source can see, it does not make a contested region
unambiguous. §11 says resolve only to a level that is *actually* unambiguous,
and for those ten no level is. They are removed.

The second was subtler and I would not have found it without the check. Source A
does not distinguish province from prefecture — a limitation documented back in
GEO-DATA-1 — so it types everything `province`. Because A is processed first,
five genuine prefectures were stored as provinces: Agadir Ida-Outanane,
Oujda-Angad, Skhirate-Témara, Mohammedia, Inezgane-Aït Melloul. Source C says
`prefecture` and outranks A on hierarchy. Silence from A is not a claim that
they are provinces; it is A having nothing to say. I reset this phase's own
import and redid it — legitimate because the tables were provably empty at
preflight, so nothing historical was touched.

**The D4 correction is applied and is still not a majority rule.**
`settleProvinceContradiction()` returns nothing for a 45-to-1 split today just
as it did yesterday. What changed is that a person weighed HCP, décret n° 2-15-40
and two older editions carrying the disputed row under the pre-2015 label
`MEKNES`, and decided. Three mutations prove the correction cannot leak to
another source or another province.

**A resolution I want on the record**: `Rabat` + `12020` resolves to *Témara*.
The customer typed Rabat; the postcode is Témara's. Postcode outranks city, both
are MA-04, and the resolver says `exact_postcode` with its reason attached. That
is the design working, not a bug — and it is the kind of thing that would look
like one in six months without this note.

Nothing else moved. Thirteen fingerprints identical, 858 addresses untouched
with their 643 hyphens and 706 zeroes intact as historical truth, cooperative
#303 unchanged, observation still `observe`, no schema and no version change.

## 2026-08-14 — GEO-DATA-1C: the import went in, and my mutation harness had been lying

The import itself was the easy part: transform, dry run, one transaction, nine
in-transaction invariants, commit. 79 provinces, 1803 cities, 2025 postcodes,
and every coverage projection from GEO-DATA-1B.1 reproduced to the decimal —
8.9%, 0.5%, 0.8%, **80.9%**. That agreement between a projection built from
in-memory maps and a measurement taken through the real resolver against the
real database is the strongest signal this chain has produced.

**Two defects, both caught by verification rather than by review.**

The first: where Source A and Source B disagree about a postcode's *region*, I
kept A's region and dropped only the city, reasoning that A outranks B. That
confuses precedence with certainty. Precedence decides who wins a fact A can
see; it does not make a contested region unambiguous. Ten codes now resolve
through nothing, which is the truth.

The second: the live harness told me 5 prefectures were stored as provinces.
Source A types everything `province` because it cannot tell the two apart, and
it is processed first, so it silently overwrote what HCP actually says. Silence
from a source is not a claim. The fix cost a full delete-and-reimport of this
phase's own rows — legitimate, because the tables were provably empty at
preflight and nothing historical was touched.

**And then the thing that actually worries me.** A stray system reminder showed
`if (false)` sitting in production code — a mutation from an earlier harness
that had never been restored. Checking properly turned up a second one, a
flipped return in `CompositeSourcePolicy`. My harnesses restored from their own
`.bak` files and *reported* success without verifying it.

The import had already run by then. So I restored everything from git, re-ran
the transform from clean code, and compared: **byte-identical to what had been
imported**. The data is sound. But it was sound by luck of timing, not by
construction.

Every mutation from here restores through git and the runner aborts if the tree
is not clean afterwards. Two mutations I had recorded as CAUGHT turned out to
have been caught for the wrong reason — nothing in the suite read the composite
transformer at all — and both are now genuinely covered.

Nothing else moved: addresses and orders byte-identical, seller geography
untouched, observation still `observe`, schema 24, quickorder 1.5.0, zero TEST
residue.

---

## P17-B.1 — order outcome mapping and attribution (2026-08-14)

I fixed the harness before I wrote a line of the phase, because the previous
phase's failure was mine and the brief was explicit that it must not recur. Six
defects, not one. The one that mattered: `git diff --quiet -- FILE` is **silent
for an untracked file**, so a mutation on a new file would pass the pre-check,
fail to restore, and pass the post-check too. The old harness would have lied
about exactly the files this phase was about to create. It also had no `trap`,
so a killed test run left production mutated — which is probably how the
GEO-DATA-1C pair actually happened.

Then I tested the harness against its own failure modes rather than asserting
it was fixed. Nine cases, including sending it SIGTERM mid-run and checking the
file came back. Two of my first attempts failed and **the harness was right
both times** — `const` → `konst` is a parse error, not a caught mutation, and
it correctly said so.

**What the store turned out to be.** I expected a handful of statuses. There
are 31, and they encode a Moroccan call-centre workflow with stage prefixes.
The useful discovery was the opposite of what I went looking for: state 2
"1 Confirmée" is flagged `paid = 1` on a shop that is 99.5% cash-on-delivery
and where only 248 of 602 orders hold money, and state 30 "Payée" is flagged
`paid = 0`. If I had used the flags as evidence — the obvious thing to do — the
mapping would have called a telephone confirmation a payment.

**The number I did not expect.** 90.1% of history events map to a settled
meaning, which reads like a finished job. But 41.2% of *orders* touch at least
one unsettled state, because a single ambiguous event contaminates the whole
order. The per-event figure is the flattering one and the per-order figure is
the true one, and this is the same lesson GEO-DATA-1B taught about national
totals hiding urban failure.

**On seller attribution.** I nearly asserted that no order has a seller, then
checked, and my first check was wrong — I grepped for `id_sales_point` when the
column is `id_ts_sales_point`, and reported zero linking tables when there are
two. Checking properly gave a better answer than the one I almost shipped:
`ts_settlement_line` points at `ts_cooperative_snapshot`, **a table that does
not exist in this database**, and the only sales point in production is a
platform warehouse with no owner column. So the honest statement is not "no
seller data yet" but "there is currently no traversable path from an order to a
cooperative at all".

**The tests told me something I did not want to hear.** The suite failed after
my controller landed, and one failure was not a stale count: the module forbids
SQL in controllers, and mine queried `order_state_lang` directly. I moved it to
the repository. The other four were genuine count changes and I restated them
with the reason, including keeping test 530's original claim intact — P15 still
adds no tab; the thirteenth is mine.

**Two mutations survived, and both were my fault, not the suite's.**
`isSettled()` had no caller and no test — dead code with a documented rationale,
which is the most convincing kind. I deleted it rather than propping it up with
a test. And my fingerprint collision assertion used the pair (12, 3) against
(1, 223), which cannot collide either way; the pair I meant was (1, 23). The
test had been passing while testing nothing.

Nothing else moved: orders, order history and order states byte-identical,
geography untouched, observation still `observe`, `_PS_MODE_DEV_` false, zero
fixture residue. The log ships **empty** — backfilling 602 orders under a
mapping version that eight pending decisions are about to change would have
manufactured exactly the confident history this phase exists to avoid.

---

## P17-B.1A — activating the approved outcome mapping (2026-08-15)

I could not activate the mapping without first changing an architecture, and I
nearly missed why. The owner's decisions read as a simple table edit: move seven
states to settled, leave one alone. But the field I would have edited was doing
two jobs. `MappingConfidence` said how settled the outcome was AND decided
whether the entry could name a party, and those had agreed until now purely
because every settled outcome had also had a known party.

Promoting six states whose party the owner explicitly refused would therefore
have granted them permission to name one — on 24 of 31 states, silently, as a
side effect of recording a certainty. The brief anticipated this almost exactly
("do NOT fake a single HIGH confidence for the whole record"), which is the
second time a governance brief has caught a design flaw before I did.

**What the tests told me I had got wrong.** Two of my own new assertions were
false. I wrote "no activated cancellation can ever be attributed to a seller"
and the suite disagreed about state 7: a **refund happens after delivery**, so a
genuinely involved seller could answer for one. The blanket claim was tidier and
untrue, and the test now says the real thing and checks the actual guards. I
also forbade the outcome layer from containing `order_state` or `PS_OS_`, which
the map's own evidence prose names deliberately — prose is data, not behaviour.

**Two mutations survived, and they were different kinds of survivor.** The
repository trusting caller-supplied evidence survived because every other layer
was covered and the *last* one was not — a real gap, now closed with a test. The
observer deciding state 30 for itself survived for a different reason: the unit
suite runs against `test_` stubs and cannot drive an observer that needs real
order history. The guarantee was held; nothing DB-free could reach the code
holding it. I wrote a small live suite that asks production directly rather than
recording a false catch or a fake test double.

**Diagnostics that were wrong.** My first `outcome_mapping_logic_duplicated`
flagged three files for switching on a `$status` — batch status, availability
type, stock status. None was an order state. A diagnostic that reports the
innocent teaches operators to ignore it, so it now requires the file to mention
order states at all. The translation-conflict check had the same problem in
reverse: my first version flagged 10 states including three that agree perfectly
well, so it now looks in one direction only — Arabic claiming a payment where
French does not, which is the actual defect in this store.

**What I did not do.** No backfill. Sweeping 602 orders through a brand-new
mapping version would have manufactured the confident history this whole line of
work exists to avoid, and the log still holds zero rows. No schema bump: 25
already describes the log truthfully and an empty migration would invent a
version to describe a change that lives entirely in code.

Orders touching an unsettled state: 248 → 58, all of them state 30. Fingerprints
identical across seventeen tables. Zero residue.
