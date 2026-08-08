# SSP-1 — Verification

Module `twizasolidarity` 1.7.0 · schema 17 · 2026-08-08

---

## 1. Static suite

**9 813 assertions · 0 failures** (9 237 before SSP-1, **+576**).
593 topics; SSP-1 added **15** (579–593).

| Topic | Guards |
| --- | --- |
| 579 | two roles, narrower default, no speculative role, owner-only set matches SSP-0 |
| 580 | every resource classified; an unclassified one fails closed |
| 581 | the context is immutable — private constructor, final class, no mutator, no personal data |
| 582 | all seven resolution outcomes, each branch on its own |
| 583 | **A → B and B → A refused**, forged ids, role narrowing |
| 584 | an *owner* cannot write the ledger, catalogue or publication |
| 585 | the context service reads the session, never the request; `resolve()` takes no arguments |
| 586 | no SSP file calls an unscoped reader, names a ledger table, or writes raw SQL |
| 587 | the audit is append-only; the only delete is fixture-gated |
| 588 | no membership without an employee; nothing inferred |
| 589 | schema 17 declared, additive, no credential, no `id_shop` |
| 590 | **no front controller, no front template, same three hooks** |
| 591–593 | the three defects found live (below) |

**Existing tests were not weakened.** Six phase-closure topics asserted
`!file_exists(upgrade-1.7.0.php)` as a proxy for "this phase shipped no schema
change". The proxy broke the moment a *later* workstream legitimately created
1.7.0, so it was replaced by `upgrade_1_7_0_belongs_to_ssp1()`, which keeps the
guarantee and keeps holding at every future version. Topics 566, 571 and 575
likewise moved from pinning the live version to asserting the schema registry
directly — a stronger statement, not a weaker one. Everything else that changed
is the arithmetic every schema bump moves: 1.6.0 → 1.7.0, 16 → 17, 11 tabs → 12,
56 tables → 58, 55 business tables → 57.

---

## 2. Live cross-tenant isolation

Two cooperatives, two customers, plus a third authenticated customer with no
mapping — all `TEST-` fixtures, created and removed inside the run.

**50 checks · 50 passed · 0 failed · zero residue.**

| Group | Result |
| --- | --- |
| employee required | a grant with employee `0` refused; nothing written |
| grant | both created; duplicate refused; grant to a non-existent customer refused |
| resolution | A→A, B→B, unmapped→`no_membership`, anonymous→`anonymous`, roles distinct |
| **isolation** | **A→B and B→A refused for offer, cooperative and proposal, both directions, reason `foreign_tenant`**; neither can write the other's offer |
| forged ids | `$_GET`/`$_POST`/`$_REQUEST` `id_ts_cooperative` does not move A's context; owner ids `B`, `0`, `-1`, `999999999` all refused |
| repository | `membersOfCooperative` returns only its own; scope `0` returns nothing |
| revocation | A stops resolving immediately with reason `membership_revoked`; the row survives; restore works |
| **ambiguity** | a second membership makes A resolve to **nothing**, reason `ambiguous_membership`, no cooperative chosen; the diagnostic reports exactly one affected customer |
| cooperative state | a live membership to a **suspended** cooperative does not resolve |
| audit | events recorded, all belonging to A; **refusals recorded (4)**; employee named; no update method exists |
| business data | ledger untouched, `stock_available` byte-identical, no order appeared |

---

## 3. Mutation evidence — 11 of 11 caught

Each defect reintroduced alone; the suite must fail; the file restored and its
md5 verified.

| # | Mutation | Caught |
| --- | --- | --- |
| 1 | authorization ignores the tenant | ✅ |
| 2 | the context service trusts a request-supplied customer | ✅ |
| 3 | resolution ignores the revoked flag | ✅ *(see below)* |
| 4 | resolution picks the first of several memberships | ✅ |
| 5 | the ledger becomes writable from SSP | ✅ |
| 6 | the repository filters revoked rows in SQL again | ✅ |
| 7 | `update()` stops writing NULL | ✅ |
| 8 | the audit becomes optional again | ✅ |
| 9 | the audit repository grows an update method | ✅ |
| 10 | a membership can be granted with no employee | ✅ |
| 11 | an unclassified resource becomes cooperative-owned | ✅ |

**Mutation 3 survived the first attempt.** Removing the `active` guard changed
nothing, because every revoked fixture set *both* `active = 0` and `revoked_at`,
so the second guard still caught it. A row carrying only one of the two was
never tested. Topic 582 now checks the two halves separately, and the mutant
dies.

That is what mutation testing is for: the topic looked complete and was not.

---

## 4. Three defects found by running it, not by reading it

**(a) The "revoked" reason was unreachable.** The repository filtered
`active = 1 AND revoked_at IS NULL` in SQL, so a revoked row never reached
`MembershipResolution`, which therefore always answered `no_membership`. A user
deliberately cut off and a user who was never a member produced the same message
— the one distinction a support call turns on. Fixed by letting the domain do
the filtering it was already written to do. Topic 591.

**(b) A restored membership never resolved again.** `Db::update()` defaults
`$null_values` to false, so `revoked_at => null` was stored as
`0000-00-00 00:00:00` and `IS NULL` never matched. The grant reported success
and the user stayed locked out. Reproduced against the live database before the
fix. Topic 592, and `access_revocation_state_inconsistent` reports the shape.

**(c) By default, nothing was audited.** The audit service defaulted to `null`
with a branch that skipped the write. Surfaced by the live run reporting
*"refusals were recorded as well as grants (0)"*. Topic 593.

**A fourth, in the harness rather than the module:** the verification script hit
ADR-118 — `getValue()` appends `LIMIT 1`, so a query already ending in `LIMIT 1`
produced SQL 1064 and a silent fatal inside PrestaShop's output buffer. The
module's own SSP-1 code carries **zero** `getValue()` calls containing `LIMIT`.
The trap is still live; it is now eight phases old.

---

## 5. Diagnostics

**610 checks · 3 problems** (602 before; **+8** SSP-1 checks).

The three are the same three known pilot warnings — `offer_product_without_reference`,
`offer_product_tax_quality_warning`, `coexistence_oversell_risk_rows` — all
`warning`, all pre-dating this phase. **Zero new problems.**

The eight added: `access_customer_missing`, `access_cooperative_missing`,
`access_invalid_role`, `access_customer_multiple_active_memberships`,
`access_active_membership_ineligible_cooperative`,
`access_revocation_state_inconsistent`, `access_grant_without_employee`,
`access_audit_unknown_action`.

---

## 6. Back office

All **twelve** tabs constructed and rendered in-process with an authenticated
employee context, paced at ≥1.5 s to stay under the host rate limiter that
manufactured false 500s during ADMIN-BO-STABILITY-1.

Twelve OK, zero unresolved Smarty markers. `AdminTsCooperativeUsers` renders its
empty state in 1 433 bytes — which is the correct state, because no membership
exists.

---

## 7. Fingerprints — before and after the whole phase

| | before | after |
| --- | --- | --- |
| `stock_available` | 77 rows / 19 581 units · `0eaff13afb0fa43db786ebfc5a7b76d6` | **identical** |
| product 1253 | 66 | 66 |
| ledger movements | 1 (+3 units) | 1 (+3 units) |
| cooperative 303 / offer 289 / batch 677 | approved / approved / open | unchanged |
| publication | `reverted` | unchanged |
| orders · customers · employees · products | 596 · 1072 · 23 · 69 | unchanged |
| coexistence mode | `observe` | `observe` |
| `ts_*` tables | 56 | **58** |
| memberships · audit events | — | **0 · 0** |

No SSP user was created. No customer, employee, product, order or stock row was
modified. `_PS_MODE_DEV_` stayed `false` throughout.
