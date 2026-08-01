# P5.75 — Module Version State Reconciliation

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

---

## 1. The finding

The P5.5 report noted, as an aside, that `PREFIX_module`.`version` read `0.4.0`
while the module declared `0.6.0`. That aside is this phase.

State as found:

| Where | Value | Correct? |
| --- | --- | --- |
| `TwizaSolidarity::MODULE_VERSION` (code) | `0.6.0` | — the reference |
| `$this->version` (module instance) | `0.6.0` | ✅ |
| `TS_MODULE_VERSION` (configuration) | `0.6.0` | ✅ **not stale** |
| `TS_SCHEMA_VERSION` (configuration) | `5` | ✅ |
| `ts_schema_version` latest row | schema `5`, module `0.6.0` | ✅ |
| `PREFIX_module`.`version` | **`0.4.0`** | ❌ the only wrong value |

The brief asked that `TS_MODULE_VERSION` be inspected rather than assumed
stale. It was inspected: it reads `0.6.0` and always did. Exactly one value was
wrong.

## 2. Root cause, demonstrated

### 2.1 How P1–P5 upgrades were invoked

Two different harnesses were used, and that is the whole story.

**P2 → P3 (0.3.0 → 0.4.0)** used a harness that drove PrestaShop's own
machinery:

```php
$module->installed        = true;
$module->database_version = (string) $row['version'];
Module::initUpgradeModule($module);
$module->runUpgradeModule();
Module::upgradeModuleVersion($name, $module->version);
```

**P4 (0.5.0) and P5 (0.6.0)** used a harness that called the upgrade function
directly:

```php
$module = Module::getInstanceByName('twizasolidarity');
require_once $root.'/modules/twizasolidarity/upgrade/upgrade-0.6.0.php';
$ok = upgrade_module_0_6_0($module);
```

### 2.2 Which lifecycle method was used

P4 and P5 used **none**. `upgrade_module_0_6_0()` is the payload PrestaShop
would have called; calling it directly skips everything around it.

### 2.3 Why the schema version advanced

Because the upgrade functions advance it themselves. Each one ends with:

```php
$versions->record($targetSchema, $moduleVersion, '…');
\Configuration::updateValue('TS_SCHEMA_VERSION', $targetSchema);
\Configuration::updateValue('TS_MODULE_VERSION', $moduleVersion);
```

That is the module's own bookkeeping, and it ran correctly. Hence a truthful
schema history and a correct `TS_MODULE_VERSION`.

### 2.4 Why `PREFIX_module`.`version` stayed at `0.4.0`

Because nothing writes it except `Module::upgradeModuleVersion()`
(`classes/module/Module.php:642`), which is a plain `UPDATE` on the module
table. It is reached from exactly two places:

- `Module::runUpgradeModule()` — after a successful upgrade;
- `Module::loadUpgradeVersionList()` — when the pending list comes out empty;

plus once more, unconditionally, in `ModuleManager::upgradeMigration()`. The P4
and P5 harnesses called none of them, so the row kept the last value that had
gone through the full lifecycle — `0.4.0`, written during P3.

### 2.5 Was `TS_MODULE_VERSION` also stale?

**No.** It is written by the upgrade function itself, which did run. This is
worth stating because the obvious assumption — "the CLI harness skipped the
bookkeeping" — is wrong. The harness skipped *PrestaShop's* bookkeeping only.

### 2.6 Did the Module Manager present an Upgrade action?

**Yes.** `Module::needUpgrade()` compares the declared version with
`database_version`, which is the module row:

```php
if (Tools::version_compare($module->version, $module->database_version, '>')) {
    return $module->loadUpgradeVersionList($module->name, $module->version, $old_version);
}
```

`0.6.0 > 0.4.0`, so the list was loaded and an upgrade was offered.

### 2.7 Which scripts it would have attempted

`loadUpgradeVersionList()` selects a file when its version is `<=` the declared
version **and** `>` the registered one:

```
upgrade-0.5.0.php   0.5.0 <= 0.6.0 and 0.5.0 > 0.4.0   → selected
upgrade-0.6.0.php   0.6.0 <= 0.6.0 and 0.6.0 > 0.4.0   → selected
upgrade-0.3.0.php   0.3.0 > 0.4.0 is false             → not selected
upgrade-0.4.0.php   0.4.0 > 0.4.0 is false             → not selected
```

Confirmed empirically: `pendingUpgrades()` returned exactly `0.5.0, 0.6.0`.

### 2.8 Are those scripts safely idempotent?

**Yes, and it was proven rather than assumed** — all four were re-run against
the schema they had already been applied to, in a process of their own, before
anything was changed:

```
upgrade_module_0_3_0()  returns true   no error
upgrade_module_0_4_0()  returns true   no error
upgrade_module_0_5_0()  returns true   no error
upgrade_module_0_6_0()  returns true   no error

no table created or dropped          18 -> 18
no row added to any owned table      []
no duplicate tab                     6 -> 6      same ids (adopted, not recreated)
no duplicate configuration key       4 -> 4      values identical
no duplicate seeded region           12 -> 12
no duplicate schema-history row      5 -> 5      byte-identical
ps_module.version untouched          0.4.0 -> 0.4.0
business data untouched
```

The guards that make this true: every statement in `install.sql` is
`CREATE TABLE IF NOT EXISTS` (19/19); `SchemaInstaller` adopts a table that
already exists instead of recreating it; `TabInstaller` re-points an existing
tab by class name rather than inserting another; `RegionSeeder` skips a region
whose code exists; `ConfigurationInstaller` preserves existing values; and
`SchemaVersionRepository::record()` returns early on `hasVersion()` *and* uses
`INSERT IGNORE`, so a duplicate history row is impossible even though
`upgrade-0.3.0.php` and `upgrade-0.4.0.php` call it without their own guard.

### 2.9 What if the administrator had run the Module Manager upgrade first?

It would have worked, and the state would have been correct afterwards —
PrestaShop would have re-run two idempotent upgrades and then written `0.6.0`
to the row. The risk was not corruption; it was the alternative outcome. In
`runUpgradeModule()`:

```php
} else {
    $upgrade['version_fail'] = $file_detail['version'];
    $this->disable();      // ← a failed upgrade disables the module
    break;
}
```

Had either script failed on the already-applied schema, a live store would have
been left with a **silently disabled** module. That is precisely why the
idempotency proof above was run first, in a separate process, before anything
was invoked for real.

### 2.10 Chosen corrective path

**Strategy A — complete the supported lifecycle.** Preferred by the brief, and
authorised by §2.8. See [P5_75_UPGRADE_LIFECYCLE.md](P5_75_UPGRADE_LIFECYCLE.md).

## 3. What was applied

`php modules/twizasolidarity/cli/upgrade.php`, twice:

```
run 1   declared 0.6.0 (schema 5) · registered 0.4.0
        pending upgrades : 0.5.0, 0.6.0
        lifecycle        : ran 0.5.0, 0.6.0, success=true
        reconciliation   : already_coherent
        → module.version=0.6.0  TS_MODULE_VERSION=0.6.0  TS_SCHEMA_VERSION=5  registry=5

run 2   pending upgrades : none
        lifecycle        : nothing pending
        reconciliation   : already_coherent
```

`already_coherent` on the first run is the point: the **lifecycle** did the
whole job, and the explicit reconciler found nothing left to fix. It acted as a
gate, not as the actor.

## 4. Metadata changed

| Value | Before | After | Written by |
| --- | --- | --- | --- |
| `PREFIX_module`.`version` | `0.4.0` | `0.6.0` | `Module::upgradeModuleVersion()` |
| `TS_MODULE_VERSION` | `0.6.0` | `0.6.0` | unchanged |
| `TS_SCHEMA_VERSION` | `5` | `5` | unchanged |
| `ts_schema_version` | 5 rows | **5 rows, byte-identical** | not written |

No schema-history row was added, removed or rewritten. History records what
happened; the versions it names are the versions that were current when each
migration ran, and `0.4.0` appearing against schema 3 is correct and stays.

## 5. Preconditions proved before any write

`ModuleVersionReconciler::verify()` refuses unless all of the following hold,
and every one was checked against the live database:

- all **18** owned tables exist;
- the schema registry reads exactly `5`;
- exactly one history row per expected version `1..5` — no duplicate, no gap,
  nothing above what the code knows;
- every table each recorded version introduced is present, so no recorded
  migration is half applied;
- the P4 and P5 tables carry their required columns;
- `ts_cooperative_product_offer.code`, `ts_stock_batch.code` and
  `ts_stock_movement.idempotency_key` each carry a **UNIQUE** index — without
  the last one, P5's "a retry cannot post twice" is not a real guarantee and
  endorsing `0.6.0` would be endorsing a false claim;
- the module row exists, is ours, holds a valid version string, and is not
  *ahead* of the code.

The gate proved itself during development: it refused on a first run because a
required column name was wrong in the expectation list, rather than writing
anyway.

## 6. Related

- [P5_75_UPGRADE_LIFECYCLE.md](P5_75_UPGRADE_LIFECYCLE.md) — how to upgrade this module from now on
- [P1_MODULE_LIFECYCLE.md](P1_MODULE_LIFECYCLE.md) — install, upgrade, uninstall
- [INSTALLATION.md](INSTALLATION.md) — the CLI bootstrap constraints
- [DIAGNOSTICS.md](DIAGNOSTICS.md) — the ten version checks
- ADR-068, ADR-069, ADR-070, ADR-071 in [DECISIONS.md](DECISIONS.md)
