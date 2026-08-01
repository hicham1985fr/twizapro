# P6 — Migration: schema 5 → 6

Module `twizasolidarity` 0.6.0 → 0.7.0 · schema 5 → 6 · 2026-08-01

---

## 1. What changed

| | Before | After |
| --- | --- | --- |
| Module version | `0.6.0` | **`0.7.0`** |
| Schema version | `5` | **`6`** |
| Owned tables | 18 | **24** |
| Business tables | 17 | **23** |
| Back Office tabs | 6 | **7** |
| Schema-history rows | 5 | **6** |

Six additive tables: `ts_stock_shipment`, `ts_stock_shipment_item`,
`ts_receiving_session`, `ts_receiving_line`, `ts_quality_inspection`,
`ts_quality_inspection_finding`.

No existing table was altered, dropped or emptied. `upgrade-0.7.0.php` contains
no `ALTER`, no `DROP`, no `TRUNCATE` and no `DELETE`, and a test asserts it.

## 2. Run through the supported path

```bash
bash /home/u811419378/twiza-backups/backup-db.sh
php modules/twizasolidarity/cli/upgrade.php --dry-run
php modules/twizasolidarity/cli/upgrade.php
```

The upgrade function was **not** invoked directly. That is what left the module
row two versions behind for two phases in P5.75 (ADR-070), and P6 is the first
migration to use the tool that closed it.

What it reported:

```
declared version   : 0.7.0   (schema 6)
registered version : 0.6.0
pending upgrades   : 0.7.0
lifecycle          : ran 0.7.0, success=true
reconciliation     : already_coherent

declared=0.7.0  module.version=0.7.0  TS_MODULE_VERSION=0.7.0
TS_SCHEMA_VERSION=6  registry=6   coherent: yes
```

`already_coherent` is the point: PrestaShop's own lifecycle did the whole job,
including the module row, and the explicit reconciler found nothing left to fix.

## 3. Order inside the migration

1. snapshot which schema-6 tables already exist, and journal them as **adopted**;
2. create the six (every statement `CREATE TABLE IF NOT EXISTS`);
3. verify the end state — assert each table exists rather than trusting the SQL;
4. install the `AdminTsReceiving` tab;
5. **record schema 6 last**, guarded by `hasVersion()`;
6. update `TS_SCHEMA_VERSION` and `TS_MODULE_VERSION`.

Any failure drops exactly what this attempt created and leaves adopted tables
alone.

## 4. Rollback proof

Proven by **execution** against an in-memory `Db`, before anything touched the
live database — no CREATE or DROP cycle on a production server:

```
1. clean upgrade from schema 5
     six created, eighteen adopted, all pre-existing tables survive
2. failure on the FOURTH of the six (ts_receiving_line)
     install() returns false and says why
     three created before the failure are journalled
     no pre-existing table leaked into the created list
     rollback drops exactly those three
     all eighteen adopted tables untouched → back to exactly schema 5
3. re-run against a complete schema 6
     nothing created, all 24 adopted, a rollback would drop nothing

44 ok, 0 failed
```

## 5. Fresh-install parity

Every schema-6 table is created by `sql/install.sql`, listed in
`SchemaInstaller::OWNED_TABLES`, mapped under
`TABLES_BY_SCHEMA_VERSION['6']`, and included in `BUSINESS_TABLES` so it is
retained on uninstall. A fresh install and an upgraded one therefore land in the
same place — asserted by test 193.

## 6. Business data

Untouched, before and after:

```
orders 596 · customers 1071 · products 69
stock_available 77 rows / 19 581 units · md5 628dec40e47a9d0e4229cf3fa32ee90c
products md5 8dfea8635c1303fd6d99f9551df88399 · qo_notifications 541
```

## 7. Related

- [P5_75_UPGRADE_LIFECYCLE.md](P5_75_UPGRADE_LIFECYCLE.md) — how to upgrade this module
- [INSTALLATION.md](INSTALLATION.md) — the CLI bootstrap
- [ROLLBACK_PLAN.md](ROLLBACK_PLAN.md) — what to do when an upgrade fails
