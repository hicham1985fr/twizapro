# P5 — Integrity Rules

Module `twizasolidarity` 0.6.0 · schema 5 · 2026-08-01

P5 adds **37 read-only checks**, taking the health page from 68 to **105**.

---

## 1. Why a ledger needs so many

An append-only ledger cannot be repaired. If a movement is wrong, the only
remedy is another movement — so the checks exist to make wrongness **visible**
rather than fixable. **Everything reports; nothing repairs.**

---

## 2. The checks

### Batch integrity

`stock_batch_without_offer` · `stock_batch_cooperative_mismatch` ·
`stock_batch_product_missing` · `stock_batch_attribute_invalid` ·
`stock_batch_invalid_economics` (price ≤ 0 or currency ≠ MAD) ·
`stock_batch_invalid_vocabulary` · `stock_batch_invalid_dates` ·
`stock_batch_archived_with_balance` · `stock_batch_duplicate_code`

`stock_batch_expired_with_balance` — **warning**. P5 does not act on expiry;
this reports it so a human can.

`stock_batch_duplicate_supplier_lot` — **warning**, scoped to one offer, because
two cooperatives may legitimately share a lot number.

### Movement integrity

`stock_movement_without_batch` · `stock_movement_without_location` ·
`stock_movement_zero_delta` · `stock_movement_sign_mismatch` ·
`stock_movement_duplicate_idempotency` · `stock_movement_invalid_actor` ·
`stock_movement_invalid_reference` · `stock_movement_missing_reason` ·
`stock_movement_into_closed_batch` · `stock_intended_null_as_zero`

`stock_movement_sign_mismatch` builds its SQL **from `MovementType::signs()`**,
so the check and the domain cannot drift apart.

`stock_movement_duplicate_idempotency` should be impossible — the index forbids
it. It is checked anyway, because that is how we learn if the index was ever
dropped by hand.

### Transfers and corrections

`stock_transfer_incomplete_pair` · `stock_transfer_pair_not_balanced` ·
`stock_transfer_same_location` · `stock_movement_reversed_twice` ·
`stock_reversal_sign_invalid`

### Balances

`stock_negative_balance_by_location` · `stock_negative_balance_by_batch`

A negative balance anywhere means a guard was bypassed. These are the checks
that would catch it.

### Location eligibility

`stock_movement_inactive_location` (warning) ·
`stock_movement_non_storage_point` · `stock_opening_invalid_location_type`

### Tamper signals

`stock_movement_predates_batch` — a movement recorded before the batch it
belongs to. The ledger has no `updated_at`, so this is the only signal the row
itself can give.

### The guards themselves

`stock_usage_guard_not_registered` · `stock_append_only_surface_violated` ·
`stock_available_written_by_twiza`

These check the **guards**, not the data. A registration silently removed from
a usage guard breaks nothing until something is destroyed; a mutation method
appearing on the repository breaks nothing until it is called. Both are silent
by nature, so both are asserted directly.

### Housekeeping

`stock_batch_test_fixture` · `stock_movement_test_fixture` — warnings.

---

## 3. Guarantees

**Read-only.** `StockIntegrityRepository` calls no `insert()`, `update()`,
`delete()` or `execute()`. It contains the words `INSERT INTO` and `DELETE FROM`
exactly once, inside the regex that **searches** the module source for writes to
`stock_available` — a test pins that, matching the executable statement forms
rather than the bare words.

**No repair.** No `repair()`, `fix()`, `autoFix()` or `heal()`.

**Survives an older schema.** Returns an empty set before schema 5 exists.

---

## 4. Verified

With fixtures present, the page reported exactly the fixture warnings and the
two known catalogue warnings — no structural errors. After cleanup:
**105 checks, 0 flagged.**

---

## 5. Related

- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [P4_INTEGRITY_RULES.md](P4_INTEGRITY_RULES.md)
- [DIAGNOSTICS.md](DIAGNOSTICS.md)
