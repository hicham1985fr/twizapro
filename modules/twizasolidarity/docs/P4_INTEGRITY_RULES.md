# P4 — Integrity Rules

Module `twizasolidarity` 0.5.0 · schema 4 · 2026-07-31

P4 adds **24 read-only checks**, taking the health page from 41 to **65**.
P4.5 adds 3, and P5 adds 37 — the page now runs **105**. See
[P5_INTEGRITY_RULES.md](P5_INTEGRITY_RULES.md).
P4.5 adds **3 administration-conformance checks**, taking it to **68**.

---

## 1. Why offers need more checks than anything so far

An offer points at two things this module does not own — a PrestaShop product
and a combination — with **no foreign key** to keep them honest
([ADR-041](DECISIONS.md)). A product deleted in the catalogue leaves a
structurally broken offer, and nothing in PrestaShop will ever tell us.

These checks are how we find out. **Everything reports; nothing repairs.**

---

## 2. The 24 checks

### Structural references

| Key | Severity | Reports |
|---|---|---|
| `offer_without_cooperative` | error | the cooperative row is gone |
| `offer_missing_product` | error | the product no longer exists in the catalogue |
| `offer_invalid_combination` | error | the combination no longer exists |
| `offer_combination_foreign_product` | error | the combination belongs to a different product |
| `offer_duplicate_triple` | error | two offers share (cooperative, product, combination) |

The last should be impossible — a UNIQUE index forbids it. It is checked anyway,
because the index is the guarantee and this is how we learn if it was ever
dropped by hand.

### Cooperative eligibility

| Key | Severity | Reports |
|---|---|---|
| `offer_active_cooperative_inactive` | error | an active offer under an inactive cooperative |
| `offer_active_cooperative_unapproved` | error | …under a cooperative that is not approved |
| `offer_active_cooperative_unverified` | error | …under a cooperative that is not verified |

Three separate checks rather than one, because the three causes need three
different corrections.

### Offer data

| Key | Severity | Reports |
|---|---|---|
| `offer_active_invalid_price` | error | active with a price ≤ 0, or a currency other than MAD |
| `offer_active_invalid_quantities` | error | active with `min < 1` or `max < min` |
| `offer_invalid_preparation_range` | error | `preparation_days_max < preparation_days_min` |
| `offer_made_to_order_without_delay` | error | made-to-order with no preparation window |
| `offer_invalid_vocabulary` | error | an unknown supply mode or capacity period |

### Status invariants

| Key | Severity | Reports |
|---|---|---|
| `offer_archived_still_active` | error | archived and still live |
| `offer_active_not_approved` | error | active without approval |
| `offer_active_not_eligible` | error | active without eligibility |

### Price history

| Key | Severity | Reports |
|---|---|---|
| `offer_missing_initial_price_history` | error | an offer with no opening price row |
| `offer_price_history_out_of_sync` | error | the newest journal entry disagrees with the current price |
| `offer_orphan_price_history` | error | history rows whose offer is gone |

`offer_price_history_out_of_sync` is the one that catches a price changed by
something other than `save()` — the failure the journal exists to expose.

### Housekeeping and the guard itself

| Key | Severity | Reports |
|---|---|---|
| `offer_test_fixture_records` | warning | a `TEST-` offer left in production |
| `offer_usage_guard_not_registered` | error | **`cooperativeUsage()` has stopped counting offers** |

The last checks the *guard*, not the data. If the registration entry were ever
removed, the fixture cleaner would happily delete a cooperative that still
supplies things — and nothing would fail until something was destroyed. A broken
guard is silent by nature, so it is checked directly.

### Catalogue data quality (warnings only)

| Key | Severity | Reports |
|---|---|---|
| `offer_product_without_default_name` | warning | the product has no name in the default language |
| `offer_product_without_reference` | warning | the product has no reference |
| `offer_product_tax_quality_warning` | warning | the product uses a flagged tax rules group |

These describe the **catalogue**, not the offer, and P4 repairs none of them.
See [P4_CATALOGUE_DATA_QUALITY.md](P4_CATALOGUE_DATA_QUALITY.md).

---

## 3. Guarantees

**Read-only.** `OfferIntegrityRepository` contains no `INSERT`, `UPDATE`,
`DELETE`, `ALTER`, `DROP`, `TRUNCATE` or `REPLACE`, and never calls `execute()`.
Asserted by a test with comments stripped.

**No automatic repair.** No `repair()`, `fix()`, `autoFix()` or `heal()`.

**Survives an older schema.** Every check returns an empty set when
`ts_cooperative_product_offer` is absent, so the health page still renders on an
installation that has not reached schema 4.

**No SQL in the controller.** The offers controller contains no `SELECT`, no
`_DB_PREFIX_` and no `Db::getInstance()`.

---

## 4. Verified

With P4 fixtures present, the page correctly reported the fixture offers and the
two catalogue warnings. After fixture cleanup: **65 checks, 0 flagged.**

---

## 5. Related

- [P3_INTEGRITY_RULES.md](P3_INTEGRITY_RULES.md) — the 41 checks P4 builds on
- [DIAGNOSTICS.md](DIAGNOSTICS.md)
- [DECISIONS.md](DECISIONS.md) — ADR-041, ADR-046, ADR-050
