# P17-D8 — Cooperative inventory visibility & replenishment demand foundation

**Status:** complete · **Schema:** 31 (unchanged) · **Module:** 1.21.0 (unchanged)
**No schema, no migration, no persistent write**

---

## 1. The finding that shaped the phase

The brief asked for a replenishment-demand foundation. **It already exists**,
built in P11:

| Table | What it holds |
|---|---|
| `ts_replenishment_policy` | per (product, attribute, sales point): reorder point, target level, min/max order quantity, review period |
| `ts_replenishment_need` | a calculated demand with a full snapshot of its inputs (sellable, reserved, free-to-reserve, expected inbound, stale inbound, projected supply), a `suggested_quantity`, and a resolution |
| `ts_replenishment_request` | per sales point, `requested_by_employee`, **UNIQUE `operation_key`**, approval and cancellation |
| `ts_replenishment_request_item` | product, requested and approved quantity, `id_ts_replenishment_need` |
| `ts_replenishment_shipment_link` | request item ↔ shipment item — **many-to-many already** |

So §17's grain is already (product, attribute, sales point) and **not**
cooperative. §19's quantity is already either policy-derived or
employee-entered. §20's state machine, §27's idempotency and §22's one-demand-
many-shipments are all already there.

**Nothing was built.** §5 said not to create a second one, and there was
nothing to create.

### 1.1 What P11 already does that this phase must not touch

`OfferSelectionPolicy::rank()` exists and orders candidate **offers** by lead
time — a deterministic total ordering with a primary-key tie-break so the
explanation is stable, not a score. `ReplenishmentOfferSelectionService` calls
it, and `AdminTsReplenishmentController` calls that.

It is driven **only by a human in the Back Office**. No hook, no cron, no
automatic path. Per §25 this phase documents compatibility and **connects
nothing**.

## 2. What was actually missing

No way for a cooperative to see what TWIZA holds for it, and no way for a
sales-point operator to see what is in their building.

### 2.1 `CooperativeInventoryRepository` — derived, never stored

Physical quantity is `SUM(quantity_delta)` over the append-only ledger, grouped
up the chain P17-D5 pinned:

```
batch (provenance)  →  movement (quantity, location)  →  storage location  →  sales point
```

**The cooperative is part of the key.** Two cooperatives supplying the same
product hold two separate quantities, because provenance is on the batch.
Grouping by product alone would merge them and show each the other's goods.

**No clamp.** `GREATEST(0, …)` would turn a ledger integrity problem into a
tidy zero on the one screen somebody might have noticed it on.

**Unknown stays unknown.** A batch whose provenance snapshot no longer resolves
reads `provenance_known: false` and a null code — never reassigned to whoever
owns the offer today (§32).

### 2.2 In-transit is a different question with a different source

Read from the **shipment documents**, not the ledger, because goods nobody has
counted have no movement row. Only statuses that still owe goods count — a
COMPLETED, CANCELLED or ARCHIVED shipment owes nothing, and counting it would
leave phantom units in transit forever.

**The two totals are never added.** A single "total" column would be the most
requested feature on this page and the most misleading: it would let a
cooperative believe TWIZA can sell units nobody has opened a box to confirm.

### 2.3 The sales-point view authorizes, never accepts

Reuses P17-D6. A caller names a point; `SalesPointAccessService` decides. An
unauthorized point returns a **refusal with a reason**, never an empty list —
"you may not look here" and "there is nothing here" must not render the same to
somebody standing in a warehouse.

An operator sees provenance, product, location and quantity. **No purchase
price, no offer terms, no supply mode** — moving a box is no reason to learn
what TWIZA pays for it.

## 3. Stockout is a fact and decides nothing

`isOutOfStock()` answers about a measured quantity. `null` is **not** out of
stock — it is unmeasured. And that fact goes nowhere: `suggestsQuantity()`,
`selectsSupplier()` and `createsDemand()` all return **false**.

## 4. Verification

| | |
|---|---|
| Unit suite | **17 119 assertions, 0 failures** (+128) |
| Live verification | **32 assertions**, view totals cross-checked against an independently computed `SUM(quantity_delta)`, zero residue |
| Diagnostics | **6 new**; whole suite **791 checks, 0 errors** |
| Mutations | **10 run, 7 caught, 3 unreachable by data** |
| Fingerprints | nothing changed anywhere |
| Performance | see §6 |

### 4.1 The diagnostic that took three drafts

`inventory_transit_counted_as_physical` failed twice before it worked, and both
failures are worth recording:

- **Draft 1** used `.*?` with `/s` and ran past the end of `inTransitByPoint()`
  into `physicalAtPoint()`, which reads the ledger legitimately — the check
  reported its own subject as a defect on its first run.
- **Draft 2** used `[^;]*?`, which stops at the **first semicolon** — the guard
  clause, several lines before the SQL. That version could never fire again: a
  diagnostic reporting perfect health because it cannot see.
- **Draft 3** extracts the method body, then searches inside it. Proven by
  feeding `methodBody()` a synthetic transit query that reads the ledger (the
  check fired) and then the real one (it stayed silent).

The same defect appeared in two tests and was fixed the same way — and then a
third time in the transit-merge assertion, where `[^,]*` stopped at the comma
**inside** `self::sum($physical, 'physical_quantity')`. Three attempts, each
failing because the pattern read less than it appeared to.

### 4.2 The three mutations reported rather than killed

All **unreachable by data**, not untested intent:

| | Mutation | Why it cannot be distinguished |
|---|---|---|
| M3 | transit query loses its tenant scope | zero shipments exist |
| M4* | transit added to physical | transit is 0, so `physical + 0 == physical` |
| M6* | negative balance clamped | no negative balance exists |

\* M4 and M6 **are** caught by the unit suite's source assertions; they survive
only the live suite, where production data cannot tell the mutants apart.

## 5. Live verification and smoke status

The live verifier is **read-only by construction** — every object under test is
a read model with no success path that writes. Unlike P17-D7.1 it is therefore
safe as a mutation target: a mutation can make it answer wrong, never make it
write. The residue assertion proves that on every run.

- **Cooperative authenticated smoke: DEFERRED.** No session forged.
- **Sales-point authenticated smoke: DEFERRED.** No employee holds a sales-point
  authorization yet (`ts_sales_point_user` is empty by design — P17-D6
  backfilled none), so there is nobody who could pass the check.

## 6. Performance

Measured below.

## 7. Owner decisions returned, not answered

| | Question |
|---|---|
| **R1** | Who may create replenishment demand? *(P11 accepts an employee; no policy says which.)* |
| **R2** | Is requested quantity manual or policy-derived? *(P11 supports both.)* |
| **R3** | May multiple cooperatives answer one demand? |
| **R4** | Who chooses the supplying cooperative? *(P11 can order offers; nothing says who decides.)* |
| **R5** | May one demand be satisfied by multiple shipments? *(The link table allows it.)* |
| **R6** | When is a demand satisfied — on dispatch, or on receipt? |
| **R7** | Should a stockout auto-create demand? **Not implemented.** |
| **R8** | Should online demand participate? |
| **R9** | Are per-point minimum thresholds needed? *(`ts_replenishment_policy` holds them; none exist.)* |
| **R10** | May a cooperative dispatch proactively, without demand? *(P17-D7.1 allows it.)* |
| **R11** | May an operator declare a dispatch, or only an owner? *(Owner-only today.)* |

## 8. Related

- [P17D7_COOPERATIVE_DISPATCH.md](P17D7_COOPERATIVE_DISPATCH.md) · [P17D71_COOPERATIVE_DISPATCH_PORTAL.md](P17D71_COOPERATIVE_DISPATCH_PORTAL.md)
- [P17D6_SALES_POINT_AUTHORIZATION.md](P17D6_SALES_POINT_AUTHORIZATION.md)
- [P17D5_INVENTORY_GOVERNANCE.md](P17D5_INVENTORY_GOVERNANCE.md) — provenance, location, one quantity

---

## Appendix — P17-D8.2 operational activation (2026-08-21)

Two governed grants were made through the canonical services, to retire the
smoke tests deferred since P17-D7.1.

### Grants

| | |
|---|---|
| **Capability** | `ts_stock_shipment:create` → cooperative **303 (PILOT-001)**, via `CapabilityAdministrationService::set()`, override row #15, `granted_by_employee` 1, reason recorded, audited |
| **Sales point** | employee **#1 (Hicham Hamami, SuperAdmin)** → point **272 (PILOT-SP-001)**, via `SalesPointAuthorizationRepository::grant()`, row #42 |

Both verified isolated: another cooperative resolves `create = false`; another
employee (#3) is refused the point and refused `receive_complete`; a posted
point id still yields `refused_no_point`.

The SuperAdmin grant is the flow P17-D6 explicitly anticipated when it chose
option B — a SuperAdmin does **not** bypass authorization and may grant
themselves a point. **Employee #15 (`Logistique/magasinier`) is the operationally
natural long-term holder** and is left for the owner to add.

### The blocker this activation exposed

**Cooperative 303's only member is an OPERATOR**, not an owner —
`ts_cooperative_user` #12, customer 140, role `operator`.

Owner decision K (kept per §4) gives `create` to owners only. So after the
capability grant:

```
mayDeclare(operator) = false      the role matrix refuses
mayDeclare(owner)    = true       but no owner member exists
```

**No member of the pilot cooperative can declare a dispatch today.** That is the
conservative policy working exactly as written, not a defect — and it is the
single thing standing between here and a real dispatch smoke.

### What the activation proved live

- Sales-point inventory for an authorized employee: **3 units, matching
  `SUM(quantity_delta)` for point 272 exactly**, provenance `PILOT-001`, zero
  unknown provenance.
- An unrelated employee is refused with `refused_not_authorized`, an unknown
  point with `refused_no_point`.
- Cooperative inventory: physical 3 / in transit 0 / sellable 3 / reserved 0.
  **The reservation subtraction was NOT exercised** — production holds zero
  holding reservations, so eligible-physical and sellable are legitimately equal.

### A verifier wrote to production, and its own guard removed it

Running `d71verify` after the capability grant made `declare()` succeed and it
created shipment #55. The self-cleaning guard added in P17-D7.1 detected the
leak, removed the row and failed loudly — exactly what it was written for.
Shipments are back to **0**; movements and batches untouched at the pilot 1:1.

The verifier has since been realigned: it no longer invokes the success path at
all, and asserts the refusal that still exists — the role matrix.

### Audit delta (append-only, retained)

`capability.granted`, plus `stock_shipment.refused` / `stock_shipment.declared`
rows from verifier runs. Legitimate governed evidence; not test residue.
