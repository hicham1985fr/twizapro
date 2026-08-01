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

## 4b. P5.5 checks

Fifteen further read-only checks, each proven to fire on the shape it claims to
detect and to go quiet once that shape is removed.

Transfers and corrections:

| Key | Detects |
| --- | --- |
| `stock_transfer_incomplete_pair` | a correlation with exactly one side (narrowed in P5.5) |
| `stock_transfer_too_many_sides` | a correlation with more than two sides |
| `stock_transfer_pair_cross_batch` | one transfer spanning two batches |
| `stock_transfer_side_corrected_alone` | a compensation against a transfer side outside a proper transfer correction |
| `stock_transfer_partial_reversal` | a sound pair where only one side carries a reversal |
| `stock_transfer_corrected_twice` | more than two compensations under one correction key |
| `stock_correction_pair_incomplete` | a compensation pair with one half written |
| `stock_correction_pair_not_balanced` | a compensation pair that does not sum to zero |

Openings:

| Key | Detects |
| --- | --- |
| `stock_batch_multiple_openings` | more than one opening on a batch |
| `stock_batch_open_without_opening` | a non-draft batch in use with no opening |
| `stock_batch_draft_with_balance` | a draft that already holds stock |
| `stock_opening_on_ineligible_batch` | an opening onto a blocked, closed or archived batch |
| `stock_opening_missing_reason` | an opening with no reason at all |
| `stock_opening_employee_without_actor` | an employee opening naming no employee |
| `stock_opening_reference_actor_mismatch` | reference and actor disagree, including a `system` opening |
| `stock_opening_conflicting_payload` | two openings on one batch that disagree about what they declare |

`stock_transfer_pair_not_balanced` and `stock_transfer_same_location` already
existed and cover the remaining two P5.5 shapes.

The SQL reads the correction prefix from
`IdempotencyKey::TRANSFER_CORRECTION_PREFIX`, the same constant the service
writes, so the checks cannot drift away from what they audit.

## 4c. What P6 changed here

One check needed teaching. `stock_batch_open_without_opening` was written when
an administrative opening was the **only** way a batch could hold stock. P6
gives it a second legitimate origin, so left alone it would have flagged every
received batch forever.

It now accepts either origin:

```sql
AND NOT EXISTS (… mv.`movement_type` IN ('opening_in', 'receipt_in'))
```

Found by running the diagnostics with P6 fixtures in place, not by reading the
code — which is the argument for running them with fixtures present rather than
only on a clean database.

The receiving checks themselves live in
[P6_INTEGRITY_RULES.md](P6_INTEGRITY_RULES.md).

## 5. Related

- [P5_STOCK_LEDGER.md](P5_STOCK_LEDGER.md)
- [P4_INTEGRITY_RULES.md](P4_INTEGRITY_RULES.md)
- [DIAGNOSTICS.md](DIAGNOSTICS.md)
