# P15 — schema 14 → 15

Module version `1.4.0` → `1.5.0`. Schema `14` → `15`.
Migration file: `upgrade/upgrade-1.5.0.php`.

## What it does

1. Creates two empty tables: `ts_stock_publication`, `ts_stock_publication_line`.
2. Re-asserts the three hooks accepted in P8.5, so a shop that lost one is
   repaired and a fresh install matches an upgraded one.
3. Seeds `TS_STOCK_COEXISTENCE_MODE` at `observe` **only when the key is
   absent**.
4. Seeds `TS_PUBLICATION_MAX_LINE_DELTA` at `500`, likewise only when absent.
5. Records the schema version **last**.

## What it does not do

- **It does not turn the write on.** P15 makes writing possible under
  `advisory`; this migration leaves every shop exactly where it was. A shop that
  upgrades overnight must not wake up publishing quantities nobody approved.
  Advisory is chosen by an operator, on the screen, deliberately (ADR-190).
- **It does not touch `stock_available`.** Not one row, not one column.
- **It creates no plan.** The two tables are empty. A publication proposes
  something; a migration running while nobody is looking proposes nothing.
- **It drops, truncates and deletes nothing.**
- **It touches no P1–P14 table or row.**
- **It registers no hook on `actionUpdateQuantity`.**

## Order, and why

The version is recorded **after** the tables exist, not before. A migration that
failed halfway and was remembered as having succeeded is the dangerous case: the
next upgrade would skip it, and the missing table would surface as a fatal error
at the moment somebody first used the feature.

## Rollback

The migration tracks which tables it CREATED as opposed to ADOPTED (found
already present). Only created tables are dropped on rollback. An upgrade that
deletes a table it did not make is worse than an upgrade that fails.

## Idempotency, proven

`ps_module.version` was rewound to `1.4.0` with
`Module::upgradeModuleVersion()` and `cli/upgrade.php` was run again:

```
lifecycle          : ran 1.5.0, success=true
reconciliation     : already_coherent
schema_version history rows before=15 after=15     ← no duplicate row
stock_available md5 before = 0eaff13afb0fa43db786ebfc5a7b76d6
stock_available md5 after  = 0eaff13afb0fa43db786ebfc5a7b76d6
```

Re-running created no duplicate history row and moved no quantity.

## Uninstall

Both tables are in `SchemaInstaller::BUSINESS_TABLES` and are therefore
**retained** by an uninstall. A publication records that a customer-facing
quantity was changed and by whom; deleting it would remove the evidence of the
change while the change itself remained.
