# SSP-1 — Migration to schema 17

Module `twizasolidarity` 1.6.0 → **1.7.0** · schema 16 → **17** · 2026-08-08

---

## 1. What it does, and what it refuses to do

Creates **two empty tables**, registers **one back-office tab**, records schema
version 17 last. Nothing is dropped, nothing is back-filled, no P1–P19 or SSP-0
row is touched.

**It creates no membership.** Both tables arrive empty and stay that way. A
migration that linked a customer to a cooperative — by matching an email, a
name, a phone number, or an order that once touched that cooperative's stock —
would be granting access with nobody's signature on it. Topic 588 asserts the
file contains no `INSERT INTO`.

**It writes no business data of any kind** and leaves the coexistence mode
exactly where it finds it, as 1.5.0 and 1.6.0 did (ADR-190). Topic 589 asserts
it never names `stock_available` and never touches `CONFIG_MODE`.

**It seeds no configuration key.** SSP-1 has nothing to configure: the role
vocabulary is a domain constant, the access policy takes no thresholds, and the
audit has no retention setting. A key that exists only to look thorough is a key
somebody will eventually change.

---

## 2. The two tables

### `ts_cooperative_user`

| Column | Note |
| --- | --- |
| `id_customer`, `id_ts_cooperative` | the relation. **No foreign key to `ps_customer`** — the module holds cross-boundary ids as snapshots everywhere else, and a real FK would make a GDPR erasure in PrestaShop fail rather than cascade, which is the opposite of what ADR-109 wants. `access_customer_missing` reports a dangling id instead. |
| `role` | `owner` or `operator`, validated in the domain, stored as text so a later role needs no migration to be readable |
| `active`, `revoked_at`, `revoked_by_employee`, `revoke_reason` | two fields for the state because they answer different questions (see `SSP1_IDENTITY.md` §5) |
| `granted_by_employee` **NOT NULL**, `granted_at`, `note` | who let them in |

**`UNIQUE (id_customer, id_ts_cooperative)`** — one row per pair. Deliberately
**not** unique on `id_customer` alone: that would decide the cardinality question
in DDL, and reversing a DDL decision costs a migration (ADR-210).

### `ts_ssp_audit_event`

`UNIQUE (operation_key)` for idempotency; indexes on actor, cooperative, resource
and time. No personal data. See `SSP1_AUDIT.md`.

Neither table carries `id_shop` (ADR-200). Neither stores a credential — topic
589 asserts the section contains no `passwd`, `password`, `hash`, `salt` or
`secret`.

---

## 3. Registries updated

| Registry | Change |
| --- | --- |
| `SchemaInstaller::TABLES_BY_SCHEMA_VERSION` | `'17' => [ts_cooperative_user, ts_ssp_audit_event]` |
| `SchemaInstaller::OWNED_TABLES` | 56 → **58** |
| `SchemaInstaller::BUSINESS_TABLES` | 55 → **57** — an uninstall must not destroy either |
| `ModuleVersionReconciler::EXPECTED_SCHEMA_VERSIONS` | … `'16'`, **`'17'`** |
| `TabInstaller` | 11 tabs → **12** |

The registry omission was caught by the suite, not by review: topics 89 and 99
assert `OWNED_TABLES` matches the schema map, and they failed until both tables
were declared.

---

## 4. Idempotency — proven, not asserted

The migration was run **twice in a row** against the live database.

| | after run 1 | after run 2 |
| --- | --- | --- |
| `ps_module.version` | 1.7.0 | 1.7.0 |
| `TS_SCHEMA_VERSION` | 17 | 17 |
| `ts_schema_version` rows | 17 (max 17) | 17 (max 17) |
| tab id | 354 | 354 |
| `ts_cooperative_user` | 0 rows | 0 rows |
| `ts_ssp_audit_event` | 0 rows | 0 rows |

**Drift after the second run: none.**

A table already present is *adopted* and journalled, never dropped by the
rollback — an upgrade that deletes something it did not make is worse than one
that fails.

---

## 5. Rollback

Both tables are new and empty on a first upgrade, so dropping them loses nothing.
The rollback drops only tables **this run created**. No column was added to an
existing table, no row was modified, so there is no data migration to reverse.

---

## 6. Pilot 1 compatibility

Verified before and after:

```
cooperative 303  approved      sales point 272   locations 896 / 897
offer 289        approved      batch 677         open
movement +3      (1 row)       publication       reverted
stock_available  77 rows / 19 581 units · md5 0eaff13afb0fa43db786ebfc5a7b76d6
product 1253     66 units
orders 596 · customers 1072 · employees 23 · products 69 · mode observe
```

**Every one identical after the migration.** The only counter that moved is the
number of `ts_*` tables: 56 → 58.

---

## 7. A defect this migration is a reminder of

`Db::update()` defaults `$null_values` to **false**, which turns a `null` into
`''`, and `''` in a `DATETIME` column into `0000-00-00 00:00:00` — which is not
NULL.

Reproduced live during SSP-1:

```
after restore (null_values = false):  revoked_at = "0000-00-00 00:00:00"   IS NULL matches: 0
after restore (null_values = true):   revoked_at = null                    IS NULL matches: 1
```

A restored membership therefore never resolved again while the grant reported
success. `CooperativeUserRepository::update()` now passes `true`, topic 592 pins
it, and `access_revocation_state_inconsistent` reports the shape if it returns.

Same class as P4.5's `offer_intended_null_stored_as_zero`. It is the second time
this trap has been paid for.
