# Seller model and solidarity allocation — architecture review

**Phase.** Governance + architecture review. **Date.** 2026-08-13.
**Status.** **Review only. Nothing implemented.**
**Module version.** 1.11.0 · **schema** 21 — **neither bumped.** No table, no
migration, no code, no business-data write.

Second and deeper pass over
[VENDOR_SOLIDARITY_GOVERNANCE_REVIEW.md](VENDOR_SOLIDARITY_GOVERNANCE_REVIEW.md).
That document's findings stand except where **§0 corrects one**.

---

## 0. Correction to the previous review

The previous review said the allocation engine "has no order-chain to attach
to". **That was too strong, and the evidence now says something more useful.**

**The `quickorder` → cart-context → reservation bridge is implemented on both
sides and wired.**

- `modules/quickorder/controllers/front/submit.php:782` **fires**
  `actionQuickOrderBeforeValidateOrder`, inside a `try/catch` that turns a
  listener error into a controlled refusal, and treats a non-empty string return
  as a **veto**.
- `twizasolidarity.php:422` **implements** it: resolve the plan token →
  `CartPlanPreValidator::check()` → **create a reservation before the order
  exists** (ADR-121) → veto if stock is gone.
- `twizasolidarity.php:509` implements `actionValidateOrder`, which binds the
  order to its TWIZA context.
- Registered hooks, live: `actionValidateOrder`,
  `actionQuickOrderBeforeValidateOrder`, `displayProductAdditionalInfo`,
  `displayCustomerAccount`.

**It is opt-in per submission, not per configuration.**
`PlanTokenChannel::contractRequired()` reads a **request field**
(`ts_contract_required === '1'`), which the module injects only on a page where
it rendered a quote. An ordinary product page is untouched — that is the branch
`hookActionQuickOrderBeforeValidateOrder` returns from first.

**And it has never run.** `ts_cart_context` **0 rows**, `ts_order_context`
**0**, `ts_stock_reservation` **0**, `ts_order_fulfillment` **0**.

**The correct statement is: the downstream chain is BUILT, WIRED and NEVER
EXERCISED — not missing.** That changes the roadmap materially, because
proving it is a *verification* task, not a *construction* task.

---

## 1. Current verified baseline

Classified by evidence, not by whether a class or ADR mentions the thing.

### 1.1 Implemented and proven in production

| Capability | Evidence |
|---|---|
| Module lifecycle, schema framework, upgrades | 21 schema versions, migration idempotent across 3 runs |
| Stock ledger, batches, movements | 1 movement, 1 batch, parity snapshot — Pilot 1 |
| Availability service + explainability | `P7A_EXPLAINABILITY.md`; every excluded unit carries a reason |
| Stock publication, attended | 1 publication, 77 lines, ended `reverted` |
| Cooperative identity, membership, audit | 1 cooperative, 1 membership, **141 audit events, 55 recorded refusals** |
| Cooperative read-only space (SSP-2) | live front controller |
| Canonical supply eligibility (SSP-3A) | `OfferSupplyEligibility`, 5 call sites |
| Offer revisions + TWIZA promotion (SSP-3B/4) | 0 revisions live; 16 `offer_revision.*` audit events |
| Product proposals + materialisation (SSP-5) | 0 proposals live; 17 `product_proposal.*` audit events |
| **Fixture infrastructure** | `FixtureCleaner`, `TEST-` prefix, CLI command, **10 residue diagnostics** |
| Diagnostics | **646 checks** |
| Tests | **11 869 assertions / 0** |

### 1.2 Implemented, wired, never exercised

| Capability | Evidence |
|---|---|
| **`quickorder` bridge** | both sides implemented (§0); **0 cart contexts** |
| **Reservations + batch allocation (P9)** | `AllocationPolicy` with a **total** comparator; **0 reservations, 0 allocations** |
| **Fulfilment (P10)** | `ts_order_fulfillment` + `ts_fulfillment_item` + `ts_fulfillment_allocation`; **0 rows** |
| **Receiving (P6)** | `ReceivingCommitService` writes the batch snapshot; **0 sessions** |
| **Settlement (P12)** | `bcmul(qty, snapshot)`; **0 statements** |
| **Returns / cancellations (P13)** | **0 rows** |
| **Replenishment (P11)** | **0 rows** |
| **Quality inspection** | **0 rows** |

**Eight subsystems are built and have zero production experience.** That is the
single most important fact about this codebase's risk profile.

### 1.3 Documented but not implemented

Cooperative self-service profile · seller capability grants · category/craft
specialisation · assigned-order visibility (SSP-6) · financial visibility
(SSP-7) · fair allocation (P17) · document upload (ADR-223, deferred
deliberately).

### 1.4 Deferred / blocked / superseded

| Item | State |
|---|---|
| ADR-223 media upload | **deferred** by decision |
| ADR-201 authoritative publication | **refused**, standing |
| ADR-200 multi-shop | **refused**, standing |
| SSP-7 financial visibility | **blocked** — ADR-209 |
| PRODUCT-P17 | **blocked** — §15 |
| Broad TAX-FIX subsystem | **superseded** by ADR-224 |
| P4 catalogue tax quality | **owner/accountant decision**, evidence complete |

### 1.5 Unproven with real downstream data

**Everything in §1.2.** No real order has ever passed through a TWIZA cart
context, reservation, fulfilment or settlement.

---

## 2. Product-vision alignment

| Vision statement | Repository position | Verdict |
|---|---|---|
| TWIZA is a multi-seller marketplace | `ts_cooperative` is a vendor record with identity, geography, governance | **agrees** |
| Seller receives capabilities; TWIZA retains authority | `CooperativeAccessPolicy`, 3 writable / 14 never-writable, fail-closed | **agrees** |
| Capabilities grantable per seller | **no mechanism exists** | **gap, not conflict** |
| TWIZA owns the catalogue and the customer price | ADR-207, ADR-221, **ADR-224** | **agrees, recently reinforced** |
| Customer price is TTC; some products exempt | ADR-224; exempt ≠ unconfigured proved representable | **agrees** |
| Three independent approvals | **ADR-205**, enforced and mutation-tested | **agrees — already frozen** |
| Seller selects a catalogue product and submits terms | SSP-3B offer + revision | **implemented** |
| Seller proposes a new product; TWIZA materialises manually | SSP-5, ADR-207/221 | **implemented** |
| Allocation decides which seller fulfils demand | **no such decision point exists** | **the real gap** |

**No conflict with any accepted ADR was found.** The vision is an *extension*,
and every boundary it needs is already stated.

### 2.1 Seller abstraction — answering §2 directly

**Recommendation: keep `Cooperative` as the first concrete seller and do NOT
generalise now.**

Evidence: `OwnedResource` already has a **classification layer**
(`isCooperativeOwned()`, `ownerColumn()`, `requiresJoin()`), so the authorization
core is keyed on *"the owner column of this resource"* rather than on the word
cooperative. `CooperativeAccessPolicy::scopeValue()` returns an integer tenant
id. **The abstraction seam already exists where it matters.**

Renaming 60 tables, 25 resource types, two XLIFF catalogues and 11 869
assertions to introduce a second seller type that does not exist would be a
large, risky, zero-user refactor. The correct trigger is **the day a second
seller type is actually approved**, and the correct preparation is to keep new
code phrased as *tenant* / *owner* rather than *cooperative* where it is free to
do so.

---

## 3. Seller domain gap analysis

| Need | Present | Missing |
|---|---|---|
| Legal identity | `code`, `legal_name`, `registration_number`, `tax_identifier`, **`ice`** | **`ice` is nullable and not unique** |
| Contact | phone, email, website | — |
| Geography | `id_ts_geo_region` NOT NULL; province, city, **lat/long columns** | province/city **tables empty**; lat/long NULL |
| Operational locations | `ts_sales_point` + `ts_storage_location`, with six `can_*` flags | no seller-facing management |
| Specialisation | — | **no cooperative↔category relation anywhere** |
| Product supply rights | `ts_cooperative_product_offer`, canonical | — |
| Supply terms | 8 revisable terms | — |
| Users and roles | `ts_cooperative_user`, owner/operator, grant/revoke audited | — |
| **Capabilities** | — | **entire layer** |
| **Assigned work** | — | **no order↔seller link** |
| **Performance** | — | **nothing, anywhere** |

---

## 4. Seller capability model

Unchanged from the previous review and restated because §14 asks directly:

```
LEVEL 1  marketplace default    CooperativeAction::matrix()     code, versioned
LEVEL 2  per-seller override    sparse table                    only where it DIFFERS
LEVEL 3  user role              CooperativeRole                 unchanged
                                        ↓
    effective = mayPerform(...) ∧ ¬overridden_off ∧ (default ∨ overridden_on)
```

**A capability is `(OwnedResource, CooperativeAction)`** — the key the matrix
already uses. No second vocabulary.

**Are owner/operator sufficient long term? No** — and the brief's own example
proves it: *"seller D temporarily loses a capability without losing its
account"* is not expressible by a role, because roles describe **who inside the
seller**, not **what the seller may do**. Capability-based authorization is the
safer evolution, layered **on** the role model rather than replacing it.

**Fail-closed tenant isolation is preserved by construction**: the capability
layer is a further conjunction, so it can only ever refuse more.

`ts_sales_point`'s six `can_*` booleans are the precedent **not** to copy — it
works only because there is one sales point.

---

## 5. Solidarity allocation domain model

```
                        order line (customer demand)
                                   │
  A. ELIGIBILITY   ── OfferSupplyEligibility (ADR-212, CANONICAL, reused)
                      + allocation-only constraints (§5.1)
                                   │  ineligible → excluded WITH A REASON
                                   ▼
  B. SOLIDARITY    ── fairness deficit within a comparable pool
                                   │
  C. RELIABILITY   ── gate, then bounded modifier — never a multiplier
                                   │
  D. CAPACITY      ── declared capacity − open allocations; lead-time feasibility
                                   │
  E. SELECTION     ── deterministic, total tie-break; decision RECORDED
```

**An ineligible seller can never win.** A is a filter, not a term.

### 5.1 Allocation-only constraints, after SSP-3A

Quantity within `minimum_quantity`/`maximum_quantity` · remaining capacity in
period · lead-time feasibility · current workload · allocation participation
enabled (capability) · not suspended by an employee · supply mode compatible
with the demand.

**`OfferSupplyEligibility` is called, never restated.**

---

## 6. Required data inventory

| Criterion | Data needed | Exists? | Source of truth | Missing instrumentation |
|---|---|---|---|---|
| Seller approved/verified/active | 3 columns | **yes** | `ts_cooperative` | — |
| Offer approved/eligible/active | 3 columns | **yes** | offer | — |
| Product active | `ps_product.active` | **yes** | PrestaShop | — |
| Seller authorised for product | offer row | **yes** | offer | — |
| Physical stock | ledger + availability | **yes** | `AvailabilityService` | — |
| Made-to-order capability | `SupplyMode` | **yes** | offer | **no fulfilment path for it** |
| Production capacity declared | 2 columns | **yes** | offer (seller-declared) | — |
| **Capacity consumed** | — | **no** | would be the allocation record | **entire mechanism** |
| Lead time | 2 columns | **yes** | offer (seller-declared) | — |
| Seller geography | region **yes**; province/city/coords **no** | **partial** | `ts_cooperative` | province/city tables **empty** |
| **Customer geography** | address | **UNRELIABLE** | `ps_address` | **580/788 city = `-`**; no address→region path |
| Category specialisation | — | **no** | would be a new relation | **entire relation** |
| **Order → seller** | — | **no** | would be the allocation record | **the central gap** |
| **Eligible-opportunity count** | — | **no** | would be the allocation record | **the central gap** |
| Allocated / completed orders | — | **no** | allocation record + order state | — |
| Allocated / completed GMV | `ps_order_detail` | **partial** | PrestaShop | needs the seller link |
| Seller purchase value | batch snapshot | **yes** | `ts_stock_batch` | needs the seller link per order |
| Cancellations | `ps_order_history`, **2 549 rows, 23 states** | **yes** | PrestaShop | **attribution missing** |
| Returns | `ts_customer_return` | **built, 0 rows** | TWIZA | — |
| Failed fulfilments | `ts_order_fulfillment.failure_code` | **built, 0 rows** | TWIZA | — |
| Current workload | — | **no** | allocation record | — |
| New-seller status | `created_at` + allocation history | **partial** | — | needs durable identity |
| Time since last allocation | — | **no** | allocation record | — |
| **Ratings / SLA** | — | **NO ROWS ANYWHERE** | — | **everything** |

**The allocation record is the single missing artefact that unblocks eleven
rows of this table.**

---

## 7. Geography model review

Unchanged and re-verified: `ts_geo_region` **12 rows**, `ts_geo_province`
**0**, `ts_geo_city` **0**. Pilot cooperative: region 6, province NULL, city
NULL, lat NULL, long NULL. Customer side: **580 of 788 addresses have
`city = "-"`**, 58 empty, 33 `"City"`, 20 `"À définir"`; **3** addresses have a
state, all US demo rows; **679** have a postcode.

**There is no path from a PrestaShop address to a TWIZA region.**

**Four concepts, deliberately separated:**

| Concept | Nature | Data needed | Available |
|---|---|---|---|
| **A. Local-solidarity preference** | a **fairness** objective | seller region + customer region | **neither resolvable today** |
| **B. Logistics feasibility** | an **operations** constraint | carrier coverage | carriers exist (Ozon Express 376, FORCELOG 210); coverage not modelled |
| **C. Shipping cost** | an **economics** input | carrier zones/ranges | **native PrestaShop** |
| **D. Actual distance** | a **metric** | coordinates | columns exist, all NULL |

**No geocoding API, no Google Maps, no coordinates are proposed.** The columns
exist; whether to populate them is a later question, and a tiered
region→province→city preference is very likely sufficient for A.

**Prerequisite, stated not fabricated:** populate `ts_geo_province` and
`ts_geo_city`, and build an address→region resolver — most plausibly from the
postcode, which 679 addresses have and which Morocco allocates geographically.

---

## 8. Fairness model options

| | Fairness | Explainability | Cold start | Category-safe | Gaming | Complexity | Data |
|---|---|---|---|---|---|---|---|
| Lexicographic / tiers | good | **excellent** | good | via pool | moderate | low | tiers |
| Weighted score | poor | poor | bad | poor | **high** | lowest | all factors |
| **Deficit / fair-share** | **strong** | good | **excellent** | **good** | **low** | moderate | **opportunity record** |
| Weighted round robin | moderate | good | good | poor | moderate | low | counts |
| Least-served | moderate | excellent | excellent | poor | moderate | lowest | counts |
| Proportional fairness | **strongest** | moderate | good | **excellent** | low | high | pools + history |
| Hybrid constraint + ranking | — | — | — | — | — | — | *this is the frame, not a rival* |
| Exploration / newcomer boost | — | — | **solves it** | — | **high without durable identity** | low | identity |
| Time-window fairness | — | — | — | — | — | low | timestamps |

**Direction to investigate later (not selected, no weights): a hybrid —
lexicographic tiers whose primary fairness tier is a deficit, with proportional
fairness as the refinement once pools have history.**

**No weights, thresholds, window lengths or boost sizes are proposed.** Those
are §17 decisions requiring evidence that does not exist.

---

## 9. Allocation unit review

The brief asks about four units. **The repository already models three of
them**, which the previous review under-stated:

| Unit | Existing model | Assessment |
|---|---|---|
| **Whole order** | `ps_orders`, `ts_order_context` | forces one seller to be eligible for **every** line; at this catalogue size, often **no candidate at all** |
| **Order line** | `ps_order_detail`, `ts_stock_reservation_item`, `ts_settlement_line` | **the grain the whole downstream chain already uses** |
| **Fulfilment group** | **`ts_order_fulfillment`** — has `id_ts_sales_point`, `fulfillment_type`, `delivery_mode`, its own status and failure code; `ts_fulfillment_item` beneath it | **already exists as a first-class concept** — one order can already have several |
| **Seller shipment** | `ts_stock_shipment` is **inbound** (seller → TWIZA); there is **no outbound seller shipment** | **would be new** |

**Recommendation: decide per ORDER LINE; group into fulfilments by seller.**

The line is where eligibility, reservation and settlement already live. The
fulfilment is where sales point, delivery mode and failure already live. Nothing
new is required to express "two lines, two sellers, two fulfilments" — **P10
already models it.**

**Consequences, analysed:**

| Concern | Effect |
|---|---|
| Shipping | multiple fulfilments may mean multiple deliveries; PrestaShop bills one carrier per order — **a real cost question, and a governance decision** |
| Fulfilment | **no change** — P10 already supports many per order |
| Settlement | **no change** — `ts_settlement_line` is already per line per cooperative |
| Returns | `ts_customer_return_item` is per item; a return must resolve to the fulfilling seller — **needs the allocation link** |
| Customer experience | split deliveries need explaining at checkout |
| `quickorder` | it submits **one product** per order today (603 detail rows / 602 orders) — so **split orders are hypothetical on the current channel** |
| Reservations | already per item |
| Stock | unchanged; batch allocation stays P9's |
| Made-to-order | the case with **no** mechanism at all |

> **GOVERNANCE DECISION REQUIRED (Q3):** may a single customer order be split
> across sellers, accepting multiple shipments and their cost?

---

## 10. Explainability and audit model

**The pattern exists three times already and must be reused, not invented:**

1. `P7A_EXPLAINABILITY.md` — *"every unit the service looks at leaves with a
   reason"*, plus `excluded_by_reason`, `policy_version`, and a `reconciles`
   arithmetic self-check.
2. `ts_batch_allocation` — `allocation_rank`, `allocation_reason`,
   `allocation_policy_version`.
3. `ts_ssp_audit_event` — `policy_version`, `outcome`, `reason`, 141 rows
   including **55 refusals**.

**A future allocation-decision record must be immutable and append-only**, for
the ledger's reason: fairness recomputed from mutable current rows would change
retroactively whenever an offer, price or capacity changed.

It must store the **candidate set including every exclusion with its reason**,
the facts **as they stood at decision time** (not foreign keys to moving
values), the policy version and parameters, the tie-break that settled it, and
the subsequent outcome with attribution.

**The first production allocator should be deterministic and auditable.** No
opaque score, and if a model is ever introduced its output is one more recorded
component, never a replacement for the evidence. **Not implemented here.**

---

## 11. Test dataset design

**Do not invent this — it exists.** `FixtureCleaner`
(`src/Infrastructure/Maintenance/FixtureCleaner.php`) already provides:

- `FIXTURE_PREFIX = 'TEST-'` and `isFixtureCode()`;
- `isAllowedContext()` — **CLI only**, refuses any other SAPI;
- removal for cooperative, sales point, offer and batch fixtures, each refusing
  a record that is not archived, inactive, unlinked and unreferenced;
- `cooperativeUsage()` to prove a fixture is unreferenced before deletion;
- `listXFixtures()` for every type;
- a CLI command with `--dry-run`;
- **ten fixture-residue diagnostics** across the integrity repositories —
  cooperative, sales point, revision, offer, stock batch, ledger movement,
  availability, inbound shipment, receiving shipment and session.

**What must be extended, not built:** fixtures for **product proposals**,
**reservations/fulfilments**, and eventually **allocation records**; and
`FixtureCleaner` coverage for each.

### 11.1 Scenario families required

Every one of these is expressible with `TEST-` fixtures and **no real catalogue
or Pilot 1 record**:

| # | Family | Fixture shape |
|---|---|---|
| 1 | Several sellers eligible for one product | N TEST cooperatives, N TEST offers on **one** TEST product |
| 2 | Same-region vs different-region | vary `id_ts_geo_region` (12 real regions exist) |
| 3 | Zero-order seller | a TEST cooperative with no allocation history |
| 4 | High- / low-turnover | seeded allocation history at different volumes |
| 5 | New entrant | recent `created_at`, no history |
| 6 | High / low reliability | seeded outcome history with attribution |
| 7 | Different ratings | **cannot be built — no rating model exists** |
| 8 | Different lead times | `preparation_days_min/max` |
| 9 | Different capacities | `production_capacity_quantity` / `_period` |
| 10 | Physical stock vs made-to-order | `SupplyMode` + TEST batches |
| 11 | Temporarily overloaded | open allocations ≥ capacity |
| 12 | Becoming ineligible mid-run | flip `active` or offer status |
| 13 | Exact ties | identical fixtures differing only by id |

**Family 7 is not constructible today** and is therefore evidence that rating
cannot be a V1 factor.

### 11.2 Non-negotiables, already enforced by the existing tooling

`TEST-` prefix · CLI-only removal · deterministic ids where possible · complete
removal · **zero residue, checked by ten diagnostics** · **no Pilot 1 record
touched** · **no real catalogue product modified to manufacture a scenario**.

---

## 12. Simulation strategy

**The harness pattern also already exists.** `tests/run-tests.php` contains
`P7A5ScriptedDb` and `P8ScriptedDb` — `Db` subclasses that answer scripted
queries so a service can be driven without touching MySQL. A simulator is the
same idea at scale.

**Design (not built):** an in-memory generator produces synthetic opportunities
(product, quantity, customer region, timestamp); the eligibility filter and the
candidate policy run against fixture sellers; **no PrestaShop cart, order or
reservation is created**. Thousands of allocations become a distribution, not a
database.

**Metrics to investigate** — none adopted as *the* definition of fairness:

| Metric | Reveals | Misleads when |
|---|---|---|
| Allocation share per seller | concentration | pools differ |
| GMV share | economic impact | ticket sizes differ by category |
| **% sellers with zero opportunity** | **starvation, unambiguously** | — |
| Gini coefficient | inequality, one number | **undefined with 1 seller**; unstable below ~5 |
| **Jain's fairness index** | bounded 1/n…1, stable at small n | insensitive to *who* is starved |
| Max/min opportunity gap | the extreme case | ignores the middle |
| Time to first allocation (new seller) | cold-start health | survivorship |
| Local allocation ratio | the local-impact objective | **not computable today** |
| Service-constraint violations | whether fairness broke service | needs SLA data |
| Fairness over time | convergence vs oscillation | window-dependent |
| Stability when a seller drops out | robustness | — |

**Recommended headline pair: % sellers with zero opportunity, and Jain's index**
— Jain's is defined and stable at the small n TWIZA will actually have, where
Gini is not. **Neither becomes the business definition of fairness without
governance approval.**

**The simulator is blocked on nothing.** It needs no real order, no reservation
and no live seller — which is precisely why it is the right first engineering
step.

---

## 13. PrestaShop native capability review

**Reuse, do not rebuild** — the tax phase demonstrated the cost.

| Concern | Native | Verdict |
|---|---|---|
| Catalogue, products, combinations | `ps_product`, `ps_product_shop`, `ps_product_attribute` | **native, authoritative** (ADR-207/221/224) |
| **Categories** | `ps_category` (15), `ps_category_product` (96) | **native** — product↔category is solved; only **seller↔category** is missing |
| Customer addresses | `ps_address` | **native** — but unusable for geography (§7); TWIZA needs a **resolver**, not a second address model |
| Orders and lines | `ps_orders`, `ps_order_detail`, `ps_order_history` (**2 549 rows, 23 states**) | **native and rich** — the state machine already encodes the COD funnel |
| Prices and taxes | `TaxCalculator`, `Product::getPriceStatic()` | **native, authoritative** (ADR-224) |
| Stock | `stock_available` + TWIZA ledger | **deliberately dual** (P14 parity, ADR-155) |
| **Carriers / shipping** | `ps_carrier` (Ozon Express 376, FORCELOG 210), zones, ranges | **native** — shipping cost and coverage must **not** be modelled in TWIZA |
| Customers, groups | `ps_customer`, `ps_group` | **native** |
| Employees, permissions | `ps_employee`, tab access | **native** — SSP-4 already inherits it |

**What TWIZA genuinely owns and cannot delegate:** the seller as an economic
actor, supply terms, the purchase-price → snapshot → settlement chain, the
stock ledger, and **the allocation decision** — which has no native equivalent
because PrestaShop has no concept of choosing among suppliers.

---

## 14. Dependency and gate map

```
  quickorder contract PROOF  ─────┐        (built & wired; never exercised)
  real downstream order chain ────┤
                                  ▼
      order↔seller assignment (P17 foundations)
                                  │
                 ┌────────────────┴────────────────┐
                 ▼                                 ▼
        SSP-6 assigned orders             fairness measurement
                 │                                 │
                 ▼                                 ▼
        seller fulfilment actions          P17 allocation policy
                 │
                 ▼
        SSP-7 financial visibility ◄── ADR-209: tax classification
                                        + settlement governance
```

| Gate | Blocks | State |
|---|---|---|
| `quickorder` contract **proof** | live allocation | **wiring done; 0 contexts** — needs a controlled proof, not construction |
| Real downstream order chain | live allocation, SSP-6 | **8 subsystems built, 0 rows** |
| Seller assignment exists | SSP-6 | **missing** |
| Tax classification | SSP-7 | owner/accountant, evidence complete |
| Settlement governance | SSP-7 | owner, untouched |
| Geography data | local-solidarity factor | **provinces/cities empty; no address→region path** |
| Durable seller identity (`ice` unique) | newcomer fairness | **nullable, not unique** |
| Rating model | any rating factor | **does not exist** |
| ≥5 sellers with overlapping offers | meaningful simulation | **1 seller** |

**Critically: simulation architecture is blocked by NONE of these.**

---

## 15. PRODUCT-P17 reassessment

**Recommendation: SPLIT it, and keep the engine deferred.**

P17's recorded scope was *"distribute sales fairly across cooperatives holding
equivalent stock"* — **stock-backed rotation**, a pluggable replacement for P9's
batch rule. The owner's intent is **demand routing to producers**, which is a
new decision point rather than a policy swap. Its two gates:

| P17 gate | State |
|---|---|
| *"Fairness criteria agreed with cooperative representatives"* | **partially cleared** — the owner supplied intent and six principles; **no mathematical policy approved** |
| *"Deliberately comes last, after real sales data exists"* | **NOT cleared** — 1 seller, 0 allocations, 0 reservations |

**Recommended split:**

- **P17-A — governance** *(this document and the previous one)*
- **P17-B — data instrumentation:** the allocation-decision record, in observe
  mode
- **P17-C — simulation:** fixtures + harness + metrics
- **P17-D — engine:** the policy, shadow → recommend → assisted → automatic

**Do not rename P17** — the roadmap namespace convention (`P19_5_ROADMAP_NAMESPACE.md`)
keeps historical numbering stable. **Historical ADRs are not rewritten.** A new
ADR should record the split and the eligibility/fairness separation **once the
owner approves the direction**, not before.

---

## 16. Roadmap recommendation

| # | Phase | Objective | Why | Depends on | Schema? | Business data? | Owner decisions? | Acceptance | Scope |
|---|---|---|---|---|---|---|---|---|---|
| **1** | **P17-C — allocation simulation harness** | Fixture families + in-memory simulator + fairness metrics, controlling nothing | The only step blocked by nothing; turns fairness from argument to measurement | none | **no** | **no** (TEST fixtures only, existing cleaner) | **no** — policies are compared, none chosen | 13 scenario families run; ≥4 policies compared; metrics reported; **zero residue** across 10 diagnostics; suite green | **M** |
| 2 | SSP-2B — seller profile | Province, city, description, craft specialisation, seller-edited, TWIZA-verified | Fills the profile gap and collects allocation-relevant data | geo tables populated | **yes** (specialisation relation) | yes (profile writes) | Q4, Q5 | operator/owner split enforced; audit rows; tenant isolation mutation-tested | **M** |
| 3 | Geography resolution | Populate provinces/cities; address→region resolver; `ice` uniqueness | Without it the local-solidarity factor is fiction | — | **yes** (index) | yes (reference data) | Q4 | ≥90 % of new orders resolve to a region; `ice` unique | **M** |
| 4 | `quickorder` contract proof | Exercise the built bridge end-to-end under control | 8 subsystems have zero production experience | controlled window | **no** | **yes — creates real orders** | **yes** | six proofs in `INTEGRATION_QUICK_ORDER.md` demonstrated; reservations released; zero ledger drift | **M** |
| 5 | P17-B — allocation record, observe | Record candidates, exclusions and what *would* have been chosen | Makes fairness measurable on real demand without controlling it | 4 | **yes** | **no** (records only) | Q1, Q2, Q3 | every opportunity yields a complete decision record; no order affected | **M** |
| 6 | Seller capability layer | Defaults + sparse overrides + audit | Needed before sellers get operational powers | 2 | **yes** | yes (overrides) | Q6 | effective-capability explainable; strictly narrowing; mutation-tested | **M** |
| 7 | P17-D — policy, shadow | Recommend a seller to an employee | First real decision, still attended | 5, simulation reviewed | **no** | **no** | policy frozen | recommendation shown; override recorded | **M** |
| 8 | SSP-6 — assigned orders | Seller sees its assigned work | Needs assignment to exist | 7 | **yes** | yes | — | tenant isolation; audit | **M** |
| 9 | SSP-7 — financial visibility | Earnings and statements | Last | ADR-209 | **yes** | yes | tax + settlement governance | ADR-209 gate cleared | **L** |

---

## 17. Owner decisions required

| Q | Question | Options | Consequences | Recommended default | Blocks next phase? |
|---|---|---|---|---|---|
| **Q1** | Demand-routing to producers, or stock-backed rotation? | (a) routing; (b) rotation; (c) both | (a) needs a made-to-order fulfilment path that does not exist; (b) is a P9 policy swap | **(c): rotation first, routing as the destination** | **No** — simulation compares both |
| **Q2** | Allocate at order placement or at call-centre confirmation? | placement / confirmation / payment | At placement, **~59 %** of allocations go to orders that never confirm (246 of 602) | **confirmation**; record placement as a pending opportunity | No |
| **Q3** | **May one order be split across sellers?** | never / freely / with rules | Split ⇒ multiple shipments and cost; no-split ⇒ often **no eligible candidate** | **allow per line, group into fulfilments**; single-seller preferred when possible | No |
| **Q4** | How local is "local"? | region / province / city / distance | Not computable at **any** level today | **region**, after the resolver exists | **Yes for phase 3** |
| **Q5** | Newcomer guarantee size and identity key | first-N / N-days / quota; keyed to `ice`, registration or row | Keyed to the row, a poor seller resets by re-registering | **bounded first-N keyed to unique `ice`** | No |
| **Q6** | Who may grant seller capabilities? | specific BO permission / any employee with tab access | Determines whether Level 2 needs its own permission | **a specific permission** | Yes for phase 6 |
| **Q7** | Which outcomes count against a seller? | all cancellations / vendor-attributable only | *Pas de réponse* 43, *Doublon* 28, *Numéro non valide* 11, *Blacklist* 5 are **not** seller failures | **vendor-attributable only** | No |
| **Q8** | Do employee overrides count toward fairness accounting? | always / never / per-override flag | Both defaults defensible and opposite | **per-override flag, default "counts"** | No |

**No weights, thresholds or window lengths are proposed** — §6 of the brief
forbids it and the evidence does not support it.

---

## 18. Recommended immediate next phase

> ### P17-C — Allocation simulation harness
>
> **Objective.** Build the TEST-fixture families and an offline simulator that
> can run thousands of synthetic allocations through candidate policies, and
> report distribution outcomes — allocation share, GMV share, **zero-opportunity
> percentage**, Jain's index, starvation, time-to-first-allocation and stability
> when a seller drops out.
>
> **Why this one.** It is the **only** phase blocked by nothing: no owner
> decision, no schema, no business data, no real order, no geography, no rating,
> no `quickorder` proof. It reuses infrastructure that already exists —
> `FixtureCleaner`, the `TEST-` contract, ten residue diagnostics, and the
> `ScriptedDb` harness pattern. And it directly attacks the largest risk in the
> programme: **eight subsystems with zero production experience, and a fairness
> policy nobody can yet evaluate.**
>
> It also produces the evidence Q1, Q2 and Q3 need, so it makes the remaining
> owner decisions cheaper rather than waiting on them.
>
> **Scope: Medium. Schema: none. Business data: none.**
> **Acceptance:** 13 scenario families constructible; ≥4 policy families
> compared; metrics reported per policy; **zero residue** across all ten fixture
> diagnostics; Pilot 1 fingerprints unchanged; suite green.
>
> **Not started.**
