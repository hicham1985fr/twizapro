# P1 — Module Lifecycle

> Implemented and verified on 2026-07-31 against the development store.
> Module version **0.2.0**, schema version **1**.

---

## 1. Two versions, deliberately separate

| Constant | Value | Meaning |
| --- | --- | --- |
| `TwizaSolidarity::MODULE_VERSION` | `0.2.0` | The shipped code revision. Also assigned to `$this->version`, which PrestaShop reads |
| `TwizaSolidarity::SCHEMA_VERSION` | `1` | The database structure revision. Incremented **only** when a migration changes the schema |

Code can change without the database changing, and a schema can outlive many code releases.
Collapsing the two into one number would force a pointless migration on every code release, and
would make "which structures exist?" unanswerable after an uninstall.

**Where schema truth lives**, in resolution order:

1. **`<prefix>ts_schema_version`** — the authoritative registry. Append-only: every applied version
   adds one row, so ordering and history are preserved.
2. **`TS_SCHEMA_VERSION` configuration** — a fallback mirror, used only if the table is missing but
   configuration survived.
3. **Neither present** → the installation is treated as **fresh**. This case is explicit, not
   accidental: `SchemaVersionRepository::currentVersion()` returns `null` and the installer proceeds
   as a first install. See ADR-022.

## 2. Lifecycle operations

### Install

```
TwizaSolidarity::install()
  ├─ parent::install()                    wrapped in try/catch — see §5
  └─ Installer::install(MODULE_VERSION, SCHEMA_VERSION)
       1. inspect retained schema          → journal: adopted
       2. SchemaInstaller::install()       → sql/install.sql, CREATE TABLE IF NOT EXISTS
       3. ConfigurationInstaller::install() → 3 keys; existing values preserved
       4. TabInstaller::install()          → 1 tab; adopted if already present
       5. SchemaVersionRepository::record() → idempotent by version
```

Every step reports into an `InstallJournal` that distinguishes **created** from **adopted**. Only
created things are ever rolled back.

### Disable — level 1

Removes nothing. Hooks stop firing; configuration, schema and data stay. The tab is **not** deleted:
PrestaShop hides a disabled module's tab itself, and deleting it would drop employee permission rows
that a later re-enable cannot restore.

### Standard uninstall — level 2

| Removed | Retained |
| --- | --- |
| Hook registrations owned by this module (P1 has none) | Every business table and row (P1 has none; P2+ will) |
| Tab `AdminTwizaSolidarity` | `ts_schema_version` table **and its full history** |
| `TS_MODULE_VERSION`, `TS_LOG_LEVEL` | `TS_SCHEMA_VERSION` |
| The module row (handled by PrestaShop core) | Employee permissions PrestaShop keeps |

### Destructive purge — level 3

**Not implemented.** `UninstallPolicy::PURGE_IMPLEMENTED === false`, and
`isAvailable(LEVEL_DESTRUCTIVE_PURGE)` always returns false. There is no button, no URL parameter,
no hidden configuration flag, and no `DROP TABLE` against a business table anywhere in the module.

The one `DROP TABLE` that exists (`SchemaInstaller::dropCreatedTable()`) is **not** a purge: it is
whitelisted to `OWNED_TABLES`, shape-validated against `/^[a-z0-9_]+$/`, and reachable only from the
failed-install rollback path within a single install attempt.

## 3. Reinstall onto retained schema

Verified live (§7, steps 10–12). On reinstall:

- `SchemaInstaller` finds `ts_schema_version` already present and journals it as **adopted** — it is
  not recreated and never dropped;
- `CREATE TABLE IF NOT EXISTS` makes the SQL a no-op;
- `SchemaVersionRepository::record()` is idempotent by version, so the history stays at one row
  rather than growing on every reinstall;
- `TabInstaller` finds no tab (uninstall removed it) and creates exactly one;
- `ConfigurationInstaller` finds `TS_SCHEMA_VERSION` retained and adopts it, recreating only the two
  removed keys.

Result: **1 table, 1 history row, 1 tab, 3 config keys, 0 hooks** — identical to a first install,
with no duplication.

## 4. Idempotency guarantees

| Element | Mechanism |
| --- | --- |
| Tables | `CREATE TABLE IF NOT EXISTS`; existence re-verified after execution rather than trusted |
| Schema history | `record()` returns early when the version is already present; `INSERT IGNORE` as a second guard |
| Tab | Adopted by `class_name` when found; `countTabRows()` asserts 0 or 1 |
| Configuration | Existing values are never overwritten — version mirrors are refreshed, behavioural settings are not |
| Hooks | None registered, so nothing can be duplicated |

## 5. Failed-install rollback

`InstallJournal` records `created` versus `adopted`. On failure the installer walks the journal
**backwards** and undoes only `created` entries.

> **A structure that existed before the attempt is never removed.** It is retained schema from an
> earlier installation, and destroying it would be the worst possible failure mode.

`parent::install()` is wrapped in `try/catch` because PrestaShop writes the module row *before*
calling `enable()`. If `enable()` throws, the row would otherwise survive and poison every later
install with "already installed". This was not theoretical — it happened during verification (§8)
and the fix is commit `9485cc33`.

## 6. Registered hooks: **zero**

P1 registers no hook, and this is a deliberate result rather than an oversight.

| Candidate | Why it is not needed |
| --- | --- |
| `actionAdminControllerSetMedia` | The controller's own `setMedia()` loads its CSS |
| `displayBackOfficeHeader` | Same |
| Any order / cart / product / stock / customer hook | Explicitly outside P1 scope |
| Any front-office display hook | P1 produces no customer-facing output |

A module with no behaviour to attach to the store has nothing to hook into. Test 13 enforces this:
no source file may call `registerHook()`, and the module class may not define a `hookXxx()` method.

## 7. Controlled lifecycle verification — evidence

Executed against the live development store. Store state was captured before and after every
operation.

| # | Step | Result | module | active | ts tables | schema rows | tabs | config | hooks | HTTP |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 0 | Baseline | — | 0 | — | 0 | 0 | 0 | 0 | 0 | 200 |
| 1 | **Install** | ✅ | 1 | 1 | 1 | 1 | 1 | 3 | 0 | 200 |
| 3 | Health page data | ✅ | 1 | 1 | 1 | 1 | 1 | 3 | 0 | 200 |
| 4 | **Disable** | ✅ | 1 | **0** | 1 | 1 | 1 | 3 | 0 | 200 |
| 6 | **Re-enable** | ✅ | 1 | 1 | 1 | 1 | 1 | 3 | 0 | 200 |
| 8 | **Standard uninstall** | ✅ | **0** | — | **1** | **1** | 0 | **1** | 0 | 200 |
| 10 | **Reinstall** | ✅ | 1 | 1 | 1 | **1** | 1 | 3 | 0 | 200 |

Store counters were **identical at all six snapshots**: orders 595 · customers 1071 · products 69 ·
stock_available 77 rows / 19 582 units · qo_notifications 540 · cooperative 9. Total table count
moved 372 → 373 (the schema registry) and never further.

Schema fingerprints (column names + types, MD5) of `orders`, `order_detail`, `customer`, `product`,
`stock_available`, `qo_notifications` and `cooperative` were **identical across all six phases** —
no pre-existing table was altered.

## 8. Two defects found by this verification

Both were invisible to static tests. This is precisely why the live sequence exists.

1. **Orphan module row when `parent::install()` throws.** PrestaShop writes the module row, then
   calls `enable()` → `loadBuiltInTranslations()` → requires the Symfony container. When it threw,
   the row survived and every later install was refused. Fixed by catching `Throwable` and removing
   the partial row, restoring the failed-install rollback guarantee.

2. **`ModuleCore::trans()` is protected.** The admin controller called `$module->trans(...)` from
   controller scope, which would have fataled on the first render of the health page. Fixed by
   adding a public `TwizaSolidarity::t()` helper that fixes the translation domain in one place.

## 9. Manual verification procedure

To repeat the lifecycle check on any environment:

1. Take a fresh verified backup: `bash /home/u811419378/twiza-backups/backup-db.sh`
2. Record the baseline: module row, `ts_*` tables, `TS_*` configuration, `AdminTs*` tabs, and the
   orders / customers / products / stock counters.
3. Install from Back Office → Modules, then re-record. Expect +1 table, +1 tab, +3 configuration
   keys, 0 hooks, and unchanged store counters.
4. Open the tab. The health page must render with no PHP notice.
5. Disable, re-record: only `active` changes.
6. Re-enable, re-record: nothing duplicated.
7. Uninstall, re-record: the table and `TS_SCHEMA_VERSION` survive; the tab and the other two keys
   are gone.
8. Reinstall, re-record: everything returns, and the schema history is still **one** row.

If any step deviates, stop and follow `ROLLBACK_PLAN.md` rather than continuing.

## 9b. Upgrade (P5.75)

Install and uninstall are described above. **Upgrade** is the third lifecycle
operation, and the one that was being performed incompletely until P5.75.

PrestaShop decides everything from `PREFIX_module`.`version` — the *registered*
version. `Module::needUpgrade()` compares it with the declared version;
`loadUpgradeVersionList()` selects the files between the two;
`runUpgradeModule()` runs them and, on success, writes the row.

Calling an `upgrade_module_*()` function directly runs the migration and the
module's own bookkeeping, but **never that last write** — which is how the row
sat at `0.4.0` while the code was at `0.6.0` for two phases (ADR-070).

Use:

```bash
php modules/twizasolidarity/cli/upgrade.php --dry-run
php modules/twizasolidarity/cli/upgrade.php
```

or the Module Manager. Both run the same PrestaShop code. Full detail in
[P5_75_UPGRADE_LIFECYCLE.md](P5_75_UPGRADE_LIFECYCLE.md).

One consequence worth knowing before running any upgrade: **a failed upgrade
disables the module.** `runUpgradeModule()` calls `$this->disable()` on the
first script that returns `false`. The CLI tool re-enables a module that was
enabled before, but the real protection is proving the scripts are idempotent
against the current schema *first*.

## 10. Known limitations

- **Scripted installs need a booted kernel.** `Module::install()` requires the Symfony container.
  A bare `config.inc.php` bootstrap is not enough — the kernel must be booted and assigned to the
  global `$kernel`. The Back Office always has one, so this affects only CLI installs. Documented in
  `INSTALLATION.md` §5.
- **`getContent()` redirects** to the health page instead of rendering a second configuration
  screen. Intentional: one screen, one source of truth.
- **No PHPUnit.** The host has no PHPUnit and the store has no isolated test database, so the suite
  is a dependency-free runner covering pure PHP structure and policy. Anything requiring a live
  PrestaShop is covered by §7.
- **The tab is top-level** (`id_parent = 0`) with no children. It gains children from P2.
