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
