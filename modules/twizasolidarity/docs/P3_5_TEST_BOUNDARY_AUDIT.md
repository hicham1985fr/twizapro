# P3.5 — Historical Test-Boundary Audit

Module `twizasolidarity` · audited 2026-07-31 · baseline `42afd033` (pre-P3) vs `2e68a843` (post-P3)

P3 changed seven tests that had pinned the pre-P3 baseline. Changing a test to
match new behaviour is how a suite quietly stops guarding anything, so each
change is reconstructed below from `git show 42afd033:…/run-tests.php` and
examined for what it stopped proving.

**Finding: one guarantee was genuinely weakened.** It has been restored by new
phase-specific tests (86, 87) rather than by reverting the current-schema tests,
as P3.5.7 requires. The other six changes moved a *measurement* without
weakening a *guarantee*.

---

## 1. The seven tests

### Test 3 — module and schema versions are explicit and distinct

| | |
| --- | --- |
| **Original purpose** | The module version and the schema version are separate concepts and must never be conflated. |
| **Old assertion** | `assertSame('0.3.0', MODULE_VERSION)`, `assertSame('2', SCHEMA_VERSION)` |
| **New assertion** | `assertSame('0.4.0', MODULE_VERSION)`, `assertSame('3', SCHEMA_VERSION)` |
| **Weakened?** | **No.** The guarantee is the *distinctness*, asserted unchanged by `MODULE_VERSION !== SCHEMA_VERSION` and by `$module->version` mirroring `MODULE_VERSION`. The literals are a current-state measurement that must move each release. |
| **Historical boundary now protected by** | Test 88, which asserts each migration still targets its own schema version — `upgrade-0.3.0.php` still contains `'2'`, `upgrade-0.4.0.php` still contains `'3'`. A later phase cannot retarget an applied migration. |

### Test 6 — tab definition is deterministic

| | |
| --- | --- |
| **Original purpose** | The tab set is fixed, ordered parent-first, and fully labelled in fr/ar/en. |
| **Old assertion** | `assertSame(3, count(tabs()))`; `assertSame(['AdminTwizaSolidarity','AdminTsCooperatives','AdminTsGeography'], tabClasses())` |
| **New assertion** | `assertSame(4, …)`; the same list plus `AdminTsSalesPoints` |
| **Weakened?** | **No.** Determinism, parent-first ordering and the per-tab fr/ar/en label loop are unchanged and still cover every tab — including the new one, which is why test 70 could assert its Arabic label. |
| **Historical boundary now protected by** | Test 6 itself: the exact ordered list is still pinned, so a tab cannot be silently added or reordered. |

### Test 7 — configuration inventory is deterministic and well-formed

| | |
| --- | --- |
| **Original purpose** | Configuration keys are declared, prefixed, documented, secret-free, and contain no premature business settings. |
| **Old assertion** | `assertSame(3, count($keys), 'exactly three technical keys in P1')` |
| **New assertion** | `assertSame(4, …, 'three technical from P1, plus the P3 default fulfilment pointer')` |
| **Weakened?** | **No.** The count is pinned exactly, so a fourth key had to be justified. Every other assertion — `TS_` prefix, declared owner, declared default, declared uninstall rule, `holds_secret === false`, and the forbidden-substring scan — still runs over all four keys. |
| **Historical boundary now protected by** | Test 94, added in P3.5: it asserts the fourth key is exactly `TS_DEFAULT_SALES_POINT_ID`, that it is nullable, and that it is **not** retained on uninstall — so the count can only grow through a named, examined key. |

### Test 10 — uninstall policy retains business data by design

| | |
| --- | --- |
| **Original purpose** | Standard uninstall removes technical registrations only; business data and the schema registry survive; destructive purge is not implemented. |
| **Old assertion** | `assertSame(8, count(BUSINESS_TABLES))`, `assertSame(9, count(OWNED_TABLES))` |
| **New assertion** | `assertSame(13, …)`, `assertSame(14, …)` |
| **Weakened?** | **No.** The policy assertions are untouched: `PURGE_IMPLEMENTED === false`, purge unavailable, retained items mention business data and the schema registry, the remove list contains no `drop`, and the registry is not classified as business data. Only the inventory size moved, and it is still pinned exactly. |
| **Historical boundary now protected by** | Test 89, added in P3.5: `OWNED_TABLES` must equal the union of the schema map, and `BUSINESS_TABLES` must be that union minus the registry. The counts can no longer drift apart from the schema. |

### Test 20 — Cooperative has no ownership mode, price or product relation

| | |
| --- | --- |
| **Original purpose** | ADR-029: the cooperative record carries no ownership model, no price, no product relation and no sensitive field. |
| **Old assertion** | A forbidden-column scan of `ts_cooperative`, a forbidden-payload-key check, **and** a list of tables that must not be owned — including `ts_sales_point` and `ts_storage`. |
| **New assertion** | Same scans; `ts_sales_point` and `ts_storage` removed from the not-owned list; a new assertion that `ts_sales_point` carries no `id_ts_cooperative`. |
| **Weakened?** | **Partly — and this was the real one.** The clause "no `ts_sales_point` table is owned in P2" was a genuine P2/P3 boundary guarantee, and P3 removed it because P3 legitimately created that table. Nothing then asserted *when* the table became legitimate. |
| **Restored by** | **Test 87** (new): `ts_sales_point`, `ts_sales_point_lang`, `ts_sales_point_hours`, `ts_storage_location` and `ts_storage_location_lang` are asserted **absent from schema 2** and **present in schema 3**, and every table is asserted to belong to exactly one schema version. The boundary is now stated as *which migration introduces it*, which is stronger than *it does not exist yet* — the latter expires; the former does not. |

### Test 22 — the 0.3.0 migration is additive and idempotent

| | |
| --- | --- |
| **Original purpose** | The 0.3.0 migration performs no destructive operation, journals adopted tables, records its version last, and leaves the schema idempotent. |
| **Old assertion** | `assertSame(9, $creates, 'schema 2 defines exactly 9 tables')`; `assertSame([1, 2], array_keys(TABLES_BY_SCHEMA_VERSION))` |
| **New assertion** | The `CREATE TABLE` count is compared against the sum of the schema map rather than a literal; `assertSame([1, 2, 3], …)` |
| **Weakened?** | **No, and slightly strengthened.** The destructive-string scan, the `recordAdopted` / `dropCreatedTable` checks, the step-ordering assertions and `assertSame(8, count(TABLES_BY_SCHEMA_VERSION['2']))` are all unchanged — the schema-2 slice is still pinned at 8. Deriving the total from the map means the next migration cannot make this test pass by editing a literal. |
| **Historical boundary now protected by** | Test 88, which now runs the destructive-string scan over **both** migrations independently, and asserts neither was retargeted. |

### Test 36 — "P2.5 introduced no P3 entity, hook or front-office output"

| | |
| --- | --- |
| **Original purpose** | A phase-boundary guard: P2.5 must not have leaked P3 work. |
| **Old assertion** | `ts_sales_point`, `ts_storage_location` et al. not owned; `assertSame(9, count(OWNED_TABLES))`; `assertSame([1,2], array_keys(…))`; no hook; no front-office output. |
| **New assertion** | Retitled *"No P4 entity, hook or front-office output has appeared"*; the P3 tables removed from the forbidden list; counts updated to 14/13; the P4 vocabulary (`ts_stock`, `ts_reservation`, `ts_offer`, …) kept and extended. |
| **Weakened?** | **The P2.5/P3 half was retired; the hook and front-office halves were not.** Retitling was honest — the test now guards the P3/P4 boundary — but it left the earlier boundary unguarded, which is the same gap as test 20. |
| **Restored by** | **Tests 86 and 87** (new), which pin the schema-1 and schema-2 slices explicitly, and **test 90**, which re-asserts the P3/P4 boundary independently of test 36 so the two do not decay together. |

---

## 2. The five guarantees P3.5.7 requires

| Guarantee | Held by | Status |
| --- | --- | --- |
| P1 infrastructure contains no business entity | **Test 86** — schema 1 is exactly `['ts_schema_version']`, the registry is not business data, and no P2/P3 table appears in the schema-1 slice | **restored** (was implicit) |
| P2 schema contains no SalesPoint table before the P3 migration | **Test 87** — the five P3 tables are absent from schema 2 and present in schema 3; every table belongs to exactly one version | **restored** (was lost with test 20) |
| P3 contains no P4 entity | **Tests 36 and 90** — two independent assertions over the P4 vocabulary, owned-table count and schema-version list | **held** |
| P1/P2 migrations remain independently idempotent | **Test 88** — both migrations scanned separately for six destructive constructs, both asserted to journal adopted tables, both asserted still to target their own schema version | **strengthened** |
| Fresh install gives the current schema without erasing historical migration tests | **Test 89** — `install.sql` creates exactly the union of the schema map; `OWNED_TABLES` equals that union; `BUSINESS_TABLES` equals it minus the registry. Tests 22 and 88 still assert each migration's own slice | **held** |

---

## 3. What changed in the audit method

Test 22 previously asserted `assertSame(9, $creates)` — a literal that had to be
edited at every migration. It now derives the expected count from
`TABLES_BY_SCHEMA_VERSION`. A test whose expected value is maintained by hand is
a test that will eventually be updated without being read; deriving it means the
next phase can only make it pass by registering its tables properly.

The same reasoning produced tests 86 and 87: a boundary stated as *"X does not
exist yet"* is true until it isn't and then gets deleted. Stated as *"X belongs
to schema 3"*, it survives the phase that creates X and keeps guarding the
phases that follow.

---

## 4. Related

- [P3_5_AS_BUILT_AUDIT.md](P3_5_AS_BUILT_AUDIT.md)
- [DECISIONS.md](DECISIONS.md) — ADR-040
- [WORK_LOG.md](WORK_LOG.md) — P3 §6, which recorded the seven changes as they were made
