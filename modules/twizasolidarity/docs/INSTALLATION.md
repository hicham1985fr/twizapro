# Installation

> Module `twizasolidarity` **0.6.0**, schema version **5**, PrestaShop 8.2.0 / PHP 8.1 / MariaDB.

---

## 1. Before installing

**Take a verified database backup.** Non-negotiable — the store holds live orders and customers.

```bash
bash /home/u811419378/twiza-backups/backup-db.sh
```

The script prints `OK <path> (<size>)` and fails loudly if the dump is truncated. Verify the trailer
if you want a second opinion:

```bash
zcat $(ls -1t /home/u811419378/twiza-backups/twiza-db-*.sql.gz | head -1) | tail -1
```

A trustworthy dump ends with `-- Dump completed on <timestamp>`.

## 2. Requirements

| Requirement | Value |
| --- | --- |
| PrestaShop | 8.0.0 – 8.99.99 (`ps_versions_compliancy`) |
| PHP | ≥ 8.1 |
| Database engine | InnoDB (`_MYSQL_ENGINE_`) |
| Composer | **Not required.** The module has no third-party dependencies |
| Writable | `var/cache`, `var/logs` (PrestaShop's own requirements) |

## 3. Installing from the Back Office — the normal path

1. Back Office → **Modules** → **Module Manager**.
2. Find *TWIZA Solidarity*, click **Install**.
3. A new top-level menu entry **TWIZA Solidarité / تويزا للتضامن** appears.
4. Open it to reach the health page and confirm every check.

## 4. What installation creates

Exactly this, and nothing else:

| Kind | Identifier | Note |
| --- | --- | --- |
| Table | `<prefix>ts_schema_version` | Technical registry. **No business data** |
| Tables | `ts_geo_region`, `ts_geo_province`, `ts_geo_city`, `ts_cooperative` + a `_lang` table each | Business data (schema 2) |
| Tables | `ts_sales_point` (+ `_lang`), `ts_sales_point_hours`, `ts_storage_location` (+ `_lang`) | Business data (schema 3) |
| Tables | `ts_cooperative_product_offer`, `ts_offer_price_history` | Business data (schema 4) |
| Tables | `ts_stock_batch`, `ts_stock_movement` | Business data (schema 5) |
| Reference data | the **12** Moroccan regions, with FR/AR/EN names | Seeded once; existing codes are skipped |
| Configuration | `TS_MODULE_VERSION` | Mirror of the installed module version |
| Configuration | `TS_SCHEMA_VERSION` | Fallback mirror of the schema version |
| Configuration | `TS_LOG_LEVEL` | Minimum log severity; default `2` (warning) |
| Configuration | `TS_DEFAULT_SALES_POINT_ID` | Default fulfilment point; empty by default (ADR-039) |
| Tabs | `AdminTwizaSolidarity` (parent) → `AdminTsCooperatives`, `AdminTsGeography`, `AdminTsSalesPoints`, `AdminTsCooperativeOffers`, `AdminTsStockLedger` | Six tabs; children carry their own employee permissions |
| Hooks | *(none)* | Still zero hooks by design (ADR-023) |

No PrestaShop core file, no other module, no theme and no existing table is touched.

## 5. Installing from the command line

⚠️ **`Module::install()` requires the Symfony container.** A bare `config.inc.php` bootstrap has no
kernel, and installation will fail with `Kernel Container is not available`. The kernel must be
booted **and assigned to the global `$kernel`**, because `SymfonyContainer::getInstance()` reads
that global:

```php
require_once $root . '/config/config.inc.php';
require_once $root . '/app/AppKernel.php';
global $kernel;
$kernel = new AppKernel('prod', false);
$kernel->boot();

$module = Module::getInstanceByName('twizasolidarity');
$module->install();
```

This is a constraint of PrestaShop, not of this module. The Back Office always has a container.

## 6. Verifying an installation

Open the health page, or query directly (read-only):

```sql
SELECT name, active, version FROM <prefix>module WHERE name = 'twizasolidarity';
SHOW TABLES LIKE '<prefix>ts\_%';
SELECT name, value FROM <prefix>configuration WHERE name LIKE 'TS\_%';
SELECT id_tab, class_name, active FROM <prefix>tab WHERE class_name = 'AdminTwizaSolidarity';
SELECT * FROM <prefix>ts_schema_version ORDER BY id_ts_schema_version;
```

Expected after a healthy install: **1** module row (active), **9** `ts_*` tables, **3** configuration
rows, **3** tab rows, **1–2** schema-history rows, **12** regions, **0** hook registrations.

A reinstall onto retained schema keeps the existing history rows rather than adding one — see
`P2_MIGRATION.md` §5.

## 7. If installation fails

The installer rolls back **only what that attempt created** and reports a specific error in the
Back Office. Structures retained from an earlier installation are never removed.

Check for leftovers (read-only):

```sql
SHOW TABLES LIKE '<prefix>ts\_%';
SELECT name FROM <prefix>configuration WHERE name LIKE 'TS\_%';
SELECT id_tab, class_name FROM <prefix>tab WHERE class_name LIKE 'AdminTwiza%';
```

A retained `ts_schema_version` table is **normal and expected** after a previous install — do not
delete it. Reinstalling adopts it.

Errors are also written to Back Office → Advanced Parameters → **Logs**, under the
`TwizaSolidarity` object type.

To roll back the files themselves, see `ROLLBACK_PLAN.md` §1.

## 8. Upgrading

PrestaShop runs `upgrade/upgrade-X.Y.Z.php` automatically when it detects a version bump. Rules
enforced by this project (ADR-021):

- migrations are **additive only** — no `DROP COLUMN`, no `DROP TABLE`, no destructive `UPDATE`;
- migrations are **idempotent** — re-running is a verified no-op;
- migrations **report failure without fatalling** — every error goes through
  the public `TwizaSolidarity::addUpgradeError()`, never the protected
  `$_errors` property, which is a fatal Error from an upgrade function
  (`P4_5_MIGRATION_FAILURE_PATHS.md`);
- **take a backup before deploying any code containing a new migration.**

Because migrations are additive, rolling back a migration means rolling back the *code*, not the
schema. A leftover unused column is harmless; a dropped one is not.

## 8b. Upgrading (P5.75)

```bash
bash /home/u811419378/twiza-backups/backup-db.sh
php modules/twizasolidarity/cli/upgrade.php --dry-run
php modules/twizasolidarity/cli/upgrade.php
```

The dry run reports the declared version, the registered version, which upgrade
files PrestaShop would select, whether the schema preconditions pass, and
whether the state is coherent. It writes nothing.

The real run drives PrestaShop's own upgrade machinery. It needs the same CLI
bootstrap as everything else here — `config.inc.php`, plus the Symfony kernel
booted into the global `$kernel` — and additionally populates `installed` and
`database_version` on the module instance, which the Back Office fills in when
it builds the module list and a bare CLI bootstrap leaves null.

Afterwards these must all agree:

```
declared module version = PREFIX_module.version = TS_MODULE_VERSION
schema registry         = TS_SCHEMA_VERSION
```

The health page checks exactly that, ten ways. Do not call
`upgrade_module_*()` directly — see ADR-070 for what that costs.

### Upgrading to 0.7.0 (schema 6)

```bash
bash /home/u811419378/twiza-backups/backup-db.sh
php modules/twizasolidarity/cli/upgrade.php --dry-run
php modules/twizasolidarity/cli/upgrade.php
```

Adds six receiving tables and the `AdminTsReceiving` tab. Additive only: no
`ALTER`, no `DROP`, no `TRUNCATE`, no `DELETE`. Afterwards the declared version,
`PREFIX_module.version` and `TS_MODULE_VERSION` all read `0.7.0`, and the schema
registry reads `6`.

## 9. Uninstalling

See `UNINSTALL_POLICY.md`. In short: a standard uninstall removes technical registrations only and
**retains business data and the schema registry**. Destructive purge is not implemented.

---

## Schema 7 (P8)

Four additional tables, created by `upgrade-0.8.0.php` on an existing install
and by `sql/install.sql` on a fresh one:

```
ts_cart_context            one shopping intention, its channel and its expiry
ts_cart_item_plan          what was quoted, frozen at one instant
ts_order_context           the binding between an order and its quote
ts_order_context_failure   attachment attempts that did not produce a binding
```

Upgrade with the supported path, never by calling the upgrade function directly:

```bash
php modules/twizasolidarity/cli/upgrade.php
```

The migration also registers **one** hook, `actionValidateOrder` — a core
PrestaShop hook fired from inside `validateOrder()`. It changes nothing about
how orders are created.

**Uninstall.** All four are in `BUSINESS_TABLES`, so the uninstall policy
protects them exactly as it protects the ledger: a context records what a
customer was quoted and which order it became, and an uninstall must not
silently destroy it (ADR-021).

After the upgrade, every metadata field reads `0.8.0` and the schema registry
reads `7`. See [P8_MIGRATION.md](P8_MIGRATION.md).

---

## Schema 9 (P9)

Three additional tables:

```
ts_stock_reservation         one temporary claim, for one cart context
ts_stock_reservation_item    what was asked for and what was held
ts_batch_allocation          which units, from which batch and location
```

```bash
php modules/twizasolidarity/cli/upgrade.php
```

P9 adds **no hook** — the three accepted in P8.5 are all it needs — and
`quickorder` stays at 1.4.2.

Optional housekeeping, for reporting only:

```bash
php modules/twizasolidarity/cli/reservations-expire.php
```

Correctness does not depend on it: every query already treats a past-due
reservation as holding nothing (ADR-123).

**Uninstall.** All three are in `BUSINESS_TABLES`. A reservation records a
claim a customer was given and the units it was met from, and an uninstall must
not silently destroy that (ADR-021).

## Schema 10 (module 1.0.0)

Adds `ts_order_fulfillment`, `ts_fulfillment_item`, `ts_fulfillment_allocation`
and the `AdminTsFulfillments` tab. Additive and idempotent; run through
`cli/upgrade.php` only.

```bash
php modules/twizasolidarity/cli/upgrade.php --dry-run
php modules/twizasolidarity/cli/upgrade.php
```

Owned tables: **34** (1 technical + 33 business). All three new tables are
business data — an uninstall must never drop them, because a fulfillment is
the record of which units served a real customer.

## Schema 11 (module 1.1.0)

Adds the six replenishment tables and the `AdminTsReplenishment` tab. Additive
and idempotent; run through `cli/upgrade.php` only.

```bash
php modules/twizasolidarity/cli/upgrade.php --dry-run
php modules/twizasolidarity/cli/upgrade.php
```

Owned tables: **40** (1 technical + 39 business). All six new tables are
business data — a supply conversation is a record of what a cooperative was
asked for, and an uninstall must not destroy it.

The migration creates no policy and infers no threshold (ADR-141).

## P12.5 — the settlements tab

The tenth tab, `AdminTsSettlements`, is installed by the 1.2.0 migration
(idempotently) and labelled in French, Arabic and English:

| Language | Label |
|---|---|
| en | Cooperative settlements |
| fr | Règlements coopératives |
| ar | تسويات التعاونيات |

A shop already on 1.2.0 that predates P12.5 picks the tab up by re-running
`php modules/twizasolidarity/cli/upgrade.php` after the module version has been
rewound — the tab installer is idempotent and creates nothing twice.

No schema change accompanies P12.5. The schema is still 12.

## P13 — the returns tab

The eleventh tab, `AdminTsReturns`, is installed by the 1.3.0 migration
(idempotently) and labelled in French, Arabic and English:

| Language | Label |
|---|---|
| en | Cancellations and returns |
| fr | Annulations et retours |
| ar | الإلغاءات والمرتجعات |

Upgrade with `php modules/twizasolidarity/cli/upgrade.php`. It creates seven
empty tables, installs the tabs, re-asserts the three accepted hooks and records
schema 13 last. Running it twice changes nothing the second time.

## P14 — the coexistence mode

The 1.4.0 migration creates one table and seeds `TS_STOCK_COEXISTENCE_MODE` at
`observe`, and only when the key is absent — a shop that has already chosen
must not be overwritten by an upgrade.

Upgrade with `php modules/twizasolidarity/cli/upgrade.php`. Running it twice
changes nothing the second time, and it touches no stock figure on either side.

No new tab: the coexistence panel is on the existing TWIZA Solidarity health
screen.

---

## POS-CASH and POS-TERMINAL — the counter, the till and the terminal (modules 1.25.0 → 1.31.0)

**This file's per-version history stops at 1.4.2 / P14.** Everything between
that and 1.25.0 is in `ROADMAP.md`; what follows is the part that adds tabs
and tables, because that is what an upgrade has to survive.

| Module | Schema | What it adds |
|---|---|---|
| 1.25.0 | — | `AdminTsPos` — the counter. A tab, and no table. |
| 1.26.0 | 34 → 35 | `ts_kiosk_device` — which machines exist. |
| 1.27.0 | 35 → 36 | `ts_till_session`, `ts_till_movement` — the drawer. |
| 1.28.0 | — | `AdminTsTill` — the Z report gets its own door. |
| 1.29.0 | 36 → 37 | `ts_till_movement_tender` — a sale paid two ways. |
| 1.30.0 | 37 → 38 | `ts_pos_discount` — a discount is a decision somebody took. |
| 1.31.0 | — | `AdminTsTerminal` — the terminal gets its own door. |

**Sixteen tabs after this**, not six — and see the regrouping below, which
turns them into three doors. The three added here carry their own
employee permissions like every other child tab, and **only profile 1 holds
them at install**: a real cashier profile needs the grant, and
`SalesPointAuthorization` needs it per building as well (a permission on the
tab is not a permission to sell at a given showroom).

### One configuration key, off by default

`TS_POS_PRINT_AGENT` — when set, the terminal loads `views/js/print-agent.js`
and a local print agent claims the print port. **Leave it off unless a shop
has an agent installed**: it is the only file in the module that makes a
request from the browser, and with nothing listening every receipt waits for
a refused connection before falling back. See `POS_PRINT_AGENT.md`.

### Upgrading notes

All seven migrations are additive and idempotent, and the tab ones write no
schema version — a screen needs no table, and bumping the version for one
would make the registry claim a migration that never touched the database.

`AdminTsTerminal` renders with **no back-office chrome**. If it comes up
unstyled after an upgrade, the cause is almost certainly the one recorded in
`POS_TERMINAL_STUDY.md`: `css_files` reach Smarty in `initFooter()` only, and
a screen that turns the footer off must assign them itself. Test 932 states
that rule over every controller.

---

## The menu regrouping (modules 1.32.0 → 1.34.0)

| Module | What it does |
|---|---|
| 1.32.0 | Adds three group tabs and moves all fifteen screens under them |
| 1.33.0 | `AdminTsOrderOutcomes` → المعرض |
| 1.34.0 | `AdminTsReceiving` → الإعداد |

**No schema change in any of the three.** Each moves `id_parent` on rows that
already exist; 1.32.0 also adds three rows that hold no data.

The groups — `AdminTsParentShowroom`, `AdminTsParentPartners`,
`AdminTsParentSetup` — have **no controller file**, exactly as the core's own
`AdminParentOrders` and `AdminParentCustomer` have none. Do not create one:
it would be a screen nobody asked for, standing between a person and the one
they wanted.

### What an upgrade must survive

**Permissions are untouched.** A tab is still the unit, each child keeps its
own `authorization_role` rows, and a profile granted the terminal still has
exactly the terminal. Measured after 1.32.0: 76 roles across 19 tab rows, all
granted.

**Bookmarks keep working.** A tab's URL is its controller name and its token;
neither is touched by a reparenting.

**Each migration verifies its own work** rather than trusting the installer's
return value. A child left pointing at the old parent produces a menu that
looks unchanged, which is the failure that would go unnoticed longest.

### One thing that will surprise you

`TabInstaller::tabs()` governs **creation** order — a parent must exist before
a child names it — and **not display** order. PrestaShop assigns `position` by
arrival, so a tab moved into a group renders at the END of it however the
table reads. The table is kept in the order the menu actually shows so that
reading it is not misleading, but it is a mirror and not a cause.
