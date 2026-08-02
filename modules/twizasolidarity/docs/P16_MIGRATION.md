# P16 — schema 15 → 16

Module version `1.5.0` → `1.6.0`. Schema `15` → `16`.
Migration file: `upgrade/upgrade-1.6.0.php`.

## What it does

1. Creates one empty table: `ts_stock_publication_recovery`.
2. Adds five columns to `ts_stock_publication`, **only when absent**:
   `claimed_at`, `claim_token`, `recovery_count`, `last_recovered_at`,
   `recovered_by_employee`.
3. Re-asserts the three hooks accepted in P8.5.
4. Seeds `TS_PUBLICATION_CLAIM_GRACE_SECONDS` at `300`, only when absent.
5. Records the schema version **last**.

## What it does not do

- **It recovers nothing.** P16 lets an operator finish a publication that
  stopped; this migration does not finish one. A recovery writes customer-facing
  quantities, and nothing that writes those may happen while nobody is looking —
  the same rule that stopped 1.5.0 switching a shop into advisory mode.
- **It does not touch `stock_available`.**
- **It does not change the coexistence mode.**
- **It back-fills nothing.** A publication written before P16 has no
  `claimed_at`, and it never will — inventing one would put a value in the
  record that nobody observed. The policy reads a missing claim time as "old
  enough to take over", which is the right answer to a migration rather than a
  reason to refuse recovery forever.
- **It drops, truncates and deletes nothing**, and modifies no existing column.

## The columns are nullable on purpose

`claimed_at`, `claim_token`, `last_recovered_at` and `recovered_by_employee` are
`NULL` by default; `recovery_count` defaults to `0`. Making any of them `NOT
NULL` would have required a back-fill, and there is no honest value to back-fill
with.

## Fresh install and upgrade agree

The five columns are in `sql/install.sql` as well as in the migration, so a shop
installed today and a shop upgraded from 1.5.0 end with the same table. Test 556
asserts each of them appears in the fresh-install DDL.

## Idempotency, proven

`ps_module.version` was rewound to `1.5.0` and `cli/upgrade.php` run again:

```
lifecycle          : ran 1.6.0, success=true
reconciliation     : already_coherent
schema history rows   before=16 after=16     <- no duplicate row
publication columns   before=33 after=33     <- no duplicate column
stock_available md5   identical
```

The column step is guarded by `SHOW COLUMNS ... LIKE` and skips what is already
there, so re-running adds nothing and fails on nothing.

## Rollback

Only tables this migration CREATED are dropped on rollback; a table found
already present is adopted and never dropped. The added columns are not removed
on rollback — dropping a column drops the data in it, and an upgrade that
destroys data because a later step failed is worse than one that leaves five
unused nullable columns behind.

## Uninstall

`ts_stock_publication_recovery` is in `SchemaInstaller::BUSINESS_TABLES` and is
therefore **retained**. It records that a stranded customer-facing quantity was
put right, and by whom.
