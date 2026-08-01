# P5.75 — Upgrade Lifecycle

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

---

## 1. How to upgrade this module

```bash
php modules/twizasolidarity/cli/upgrade.php --dry-run
```

```bash
php modules/twizasolidarity/cli/upgrade.php
```

Or, equivalently, open **Back Office → Modules → Module Manager** and use the
Upgrade action. Both paths run the same PrestaShop code.

**Do not call `upgrade_module_*()` directly.** That is what left the module row
two versions behind for two phases (ADR-070).

## 2. What PrestaShop actually does

`ModuleManager::upgradeMigration()` (`src/Core/Module/ModuleManager.php:366`):

```php
if (LegacyModule::initUpgradeModule($module)) {
    $legacy_instance = LegacyModule::getInstanceByName($name);
    $legacy_instance->runUpgradeModule();
    LegacyModule::upgradeModuleVersion($name, $module->version);
    return !count($legacy_instance->getErrors());
}
```

Three things matter in that sequence:

1. **`initUpgradeModule()`** gates on `$module->installed` and
   `$module->database_version`. The Back Office fills those in when it builds
   the module list; a bare CLI bootstrap leaves them **null**, so a script must
   set them from the module table first. This is a PrestaShop constraint, not a
   module defect.

2. **`runUpgradeModule()`** includes each selected file, calls its
   `upgrade_module_x_y_z()` function, and — on success — writes the module row
   itself. On **failure it disables the module** and stops.

3. **`upgradeModuleVersion()`** is then called again, unconditionally, with the
   disk version. So even a partially failed upgrade ends with the row bumped;
   the errors, not the row, are the signal.

### Which files are selected

`Module::loadUpgradeVersionList()` picks a file when

```
file_version <= declared_version   AND   file_version > registered_version
```

so the registered version — the module row — decides everything. A stale row
makes PrestaShop re-offer upgrades that have already happened; a row equal to
the declared version makes it offer nothing.

One quirk worth knowing: when the selected list is **empty**,
`loadUpgradeVersionList()` writes the module version itself. So merely asking
"does this need an upgrade?" can have a side effect. `pendingUpgrades()` exists
to answer that question without one.

## 3. What `cli/upgrade.php` does

1. boots PrestaShop **and** the Symfony kernel into the global `$kernel`, which
   the module's services need;
2. registers the module's PSR-4 autoloader directly — the module registers it
   when instantiated, which is too late for the classes this script needs first;
3. populates `installed` and `database_version` from the module table;
4. delegates to `Module::initUpgradeModule()`, `runUpgradeModule()` and
   `Module::upgradeModuleVersion()` — PrestaShop's code, in PrestaShop's order;
5. **re-enables the module** if the upgrade disabled it, because on a live store
   a silently disabled module is worse than a loud error;
6. runs `ModuleVersionReconciler` last, which writes metadata only if the
   lifecycle left it stale **and** the schema proof passes.

`--dry-run` reports the declared and registered versions, the pending upgrades,
the precondition result and whether the state is coherent, and writes nothing.

It refuses to run over HTTP.

## 4. Writing the next upgrade file

`upgrade/upgrade-<version>.php`, defining `upgrade_module_<version with
underscores>($module): bool`. The shape every existing one follows, and the
next one should:

- **adopt, do not recreate.** Check `tableExists()` first and
  `$journal->recordAdopted()` what is already there, so a re-run is a no-op and
  a rollback drops only what this attempt created.
- **verify the end state**, not the statements. Assert each expected table
  exists after creation rather than trusting that the SQL succeeded.
- **record the schema version last**, after everything else has worked.
  `SchemaVersionRepository::record()` refuses a version it already holds, so a
  re-run cannot duplicate the row.
- **collect errors, never fatal.** Use `$module->addUpgradeError()`.
  `ModuleCore::$_errors` is **protected**: `$module->_errors[] = …` from an
  upgrade function is a fatal `Error`, not an error message.
- **roll back what this attempt created** on any failure, and return `false`.
  Returning `false` disables the module, which is PrestaShop's decision, not
  ours — so failure paths must be tested before a live run.
- **be additive.** No `DROP`, no `TRUNCATE`, no `ALTER` that loses data, no
  `DELETE`. Every `CREATE TABLE` is `IF NOT EXISTS`.

Then run `cli/upgrade.php --dry-run`, read it, and run it for real.

## 4b. First use: P6

P6 is the first migration to run through this path, and it worked as designed:

```
declared version   : 0.7.0   (schema 6)
registered version : 0.6.0
pending upgrades   : 0.7.0
lifecycle          : ran 0.7.0, success=true
reconciliation     : already_coherent
→ module.version=0.7.0  TS_MODULE_VERSION=0.7.0  TS_SCHEMA_VERSION=6  registry=6
```

`already_coherent` on the first run is the evidence that the fix holds:
PrestaShop's own lifecycle updated the module row, and the explicit reconciler
found nothing left to do. The mismatch P5.75 spent a phase closing did not
recur.

## 5. What must stay true afterwards

```
declared module version = PREFIX_module.version = TS_MODULE_VERSION
schema registry         = TS_SCHEMA_VERSION
latest history row      names the module version that was current when it ran
```

Ten read-only checks on the health page watch exactly this and were silent
about it before P5.75, which is how the mismatch survived two phases. They
report; they never repair (ADR-072).

## 6. Related

- [P5_75_MODULE_VERSION_RECONCILIATION.md](P5_75_MODULE_VERSION_RECONCILIATION.md) — the root-cause audit
- [P1_MODULE_LIFECYCLE.md](P1_MODULE_LIFECYCLE.md) — install and uninstall
- [INSTALLATION.md](INSTALLATION.md) — CLI bootstrap requirements
- [ROLLBACK_PLAN.md](ROLLBACK_PLAN.md) — what to do when an upgrade fails
- ADR-068 … ADR-071 in [DECISIONS.md](DECISIONS.md)
