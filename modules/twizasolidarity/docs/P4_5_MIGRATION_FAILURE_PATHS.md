# P4.5 — Migration Failure Paths

Module `twizasolidarity` 0.5.0 · schema 4 · verified 2026-07-31

---

## 1. The defect this closes

`ModuleCore::$_errors` is declared **`protected`** in PrestaShop 8. An upgrade
script runs as a free function — `upgrade_module_0_5_0($module)` — so it is
*outside* the class, and the widespread idiom

```php
$module->_errors[] = 'something went wrong';
```

is a **fatal `Error`**, not a warning.

It only fires on a **failure path**. So the sequence was: a migration fails →
tries to report why → dies with "Cannot access protected property" → and the
operator sees the fatal instead of the message that would have explained it.

Found in P4 when the verification harness hit it. Fixed by adding one public
collector and converting all three migrations (22 call sites).

---

## 2. The required design

| Rule | How |
|---|---|
| One public, intentional collector | `TwizaSolidarity::addUpgradeError(string): void` |
| No external access to `_errors` | test 131 scans every file except the module class |
| No reflection workaround | the same test forbids `ReflectionProperty` and `setAccessible` |
| Nothing swallowed silently | every migration `catch (\Throwable $e)` reports before returning false |
| Meaningful operator-facing messages | each names the step and the structure involved |
| No credentials in messages | test 132 asserts `_DB_PASSWD_`, `_DB_USER_`, `_COOKIE_KEY_` appear nowhere |

The collector also **deduplicates**. A failing step reports its errors, then
triggers a rollback that reports the installer's errors again — so without
deduplication the operator read the same sentence twice and reasonably wondered
whether two things had gone wrong.

---

## 3. The controlled failure

Induced by temporarily moving `sql/install.sql` aside, so `SchemaInstaller`
cannot read its statements. **No `DROP`, `DELETE` or `ALTER` is issued against
the live database at any point** — the failure is a missing file, not a broken
table.

A test double stands in for the module. It exposes exactly what an upgrade
script is allowed to touch — `name` and `addUpgradeError()` — and deliberately
**does not expose `_errors`**, so a migration that reverted to the old idiom
would fail loudly here rather than pass quietly.

### Results

```
tables before : 16
tables after  : 16

upgrade 0.3.0   fatal: none   returned: false   messages: 1
  · Schema file is missing: install.sql
upgrade 0.4.0   fatal: none   returned: false   messages: 1
  · Schema file is missing: install.sql
upgrade 0.5.0   fatal: none   returned: false   messages: 1
  · Schema file is missing: install.sql

tables dropped by the failed attempts : 0 (adopted structures preserved)
tables added   by the failed attempts : 0
row counts changed                    : 0
install.sql restored                  : yes
schema version still                  : 4
```

Each of the four required proofs:

1. **Non-fatal** — no `Throwable` escaped any of the three.
2. **Returns failure** — all three returned `false`.
3. **Message collected** — one operator-facing message each.
4. **Rollback respects created vs adopted** — every schema table already
   existed, so all were journalled as **adopted**; the failed attempts dropped
   **zero** tables and changed **zero** rows.

---

## 4. What this proves, and what it does not

The live run proves the **adopted** branch: a failed attempt does not drop a
structure it merely found. That is the branch that matters on a production
store, and it is the one that would destroy data if it were wrong.

The **created** branch — a failure after this run genuinely created a table
should drop that table and only that table — is proven **statically** rather
than live, because inducing it would mean creating and dropping a table on a
production database. Test 132 asserts the mechanism directly:

```php
if (!isset($preExisting[$table]) && $schemaInstaller->tableExists($table)) {
    $createdTables[] = $table;
}
```

`$createdTables` can only ever contain tables absent before the attempt, and
`dropCreatedTable()` additionally refuses any name outside
`SchemaInstaller::OWNED_TABLES` and any name failing `/^[a-z0-9_]+$/`.

This split is deliberate and stated rather than glossed: one branch is verified
by execution, the other by construction.

---

## 5. Related

- [P4_MIGRATION.md](P4_MIGRATION.md)
- [INSTALLATION.md](INSTALLATION.md)
- [DECISIONS.md](DECISIONS.md) — ADR-052
