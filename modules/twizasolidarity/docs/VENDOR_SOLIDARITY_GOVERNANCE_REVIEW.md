# TWIZA marketplace core — vendor capabilities and solidarity allocation

**Phase.** Vendor + Solidarity governance review. **Date.** 2026-08-13.
**Status.** **Architecture and governance only. Nothing implemented.**
**Module version.** 1.11.0 · **schema** 21 — **neither bumped.** No table, no
migration, no code, no business-data write.

---

## 0. The three findings that shape everything below

**1. TWIZA today is a stock-backed marketplace, not a demand-routing one.**
The cooperative that gets paid is decided *retrospectively*, by **which batch was
consumed**:

```
cooperative ships → receiving → ts_stock_batch (id_ts_cooperative_snapshot)
                              → customer orders → reservation
                              → ts_batch_allocation → fulfilment
                              → settlement line priced from the batch snapshot
```

**No table links an order to a supplying cooperative** — the only one carrying
both is `ts_settlement_line`, and it inherits the cooperative from the batch.
The engine the owner describes decides **before** any stock exists. That is the
`made_to_order` path, and `made_to_order` is **explicitly not stock** (ADR-091)
and has **no fulfilment mechanism at all** today.

**The allocation engine has no order-chain to attach to.** Reservations,
fulfilments, settlements, returns and shipments hold **0 rows**;
`TS_CONTRACT_ENTRY_POINT` is **false**.

**2. A TWIZA "order" is not a sale until a human confirms it by telephone.**
Measured across 602 real orders and 2 549 state transitions:

| Stage | Orders |
|---|---|
| Placed | **602** |
| Reached *Confirmée* | **246** (40.9 %) |
| Reached *Livré* | **144** (23.9 %) |
| Reached *Payée* / *Términée* | 58 / **59** |
| Cancelled at some point | **238** |

Median time from placement to delivery: **110.5 h**; p90 **191.4 h**. The state
machine is a call-centre COD funnel — *Appel 1 NA*, *Appel 2 NA*, *A rappeler*,
*Annulée – Pas de réponse*, *Annulée – Doublon*, *Annulée – Blacklist*.

**Allocating at order placement would allocate ~59 % of opportunities to orders
that never happen.**

**3. The data the proposed factors need does not exist yet.**

| Factor | Data today |
|---|---|
| Geographic proximity | **unusable** — see §9 |
| Zero-order priority | derivable **only after** an order↔cooperative link exists |
| Turnover / opportunity share | **no opportunity record exists** |
| Delivery reliability | carrier-owned; **not attributable** to a cooperative today |
| Rating | **zero rows in every review table on the installation** |

---

## 1. Fresh preflight

| Fact | Measured |
|---|---|
| Branch / HEAD | `master` · `c76fde1b` · **0 remotes** |
| Module / schema | **1.11.0 / 21** |
| `_PS_MODE_DEV_` | **false** |
| Latest ADR | **224** |
| Module drift | none but PrestaShop-generated `config_fr.xml` |
| Owned tables | **60** |
| Live rows | 1 cooperative · 1 membership · 1 offer · 0 revisions · 0 proposals · 1 batch · 1 movement · 1 publication (77 lines) · 1 parity snapshot · 1 sales point · 2 storage locations · **141 audit events** |
| Zero-row tables | reservations, batch allocations, fulfilments, settlements, returns, shipments, receiving, replenishment, quality, cancellation, cart/order context — **all 0** |
| Geography | `ts_geo_region` **12** · `ts_geo_province` **0** · `ts_geo_city` **0** |
| Orders / customers | 602 / 1 075 |

---

## 2. Current vendor architecture

`ts_cooperative` is already a vendor record, and a fuller one than expected:

- **identity** — `code`, `legal_name`, `display_name_fallback`,
  `registration_number`, `tax_identifier`, **`ice`**
- **contact** — `phone`, `email`, `website`
- **geography** — `address_line1/2`, `postal_code`, `id_ts_geo_region`
  (**NOT NULL**), `id_ts_geo_province`, `id_ts_geo_city`, **`latitude`**,
  **`longitude`**
- **governance** — `status`, `verification_status`, `active`
- **provenance** — `external_source`, `external_id`

**Latitude and longitude columns already exist and are `NULL`.** Region is
mandatory and populated (region 6 on the pilot); province, city, lat and long
are **all NULL**.

`ts_cooperative_user` gives per-user membership with `role`, `active`,
`granted_by_employee`, `revoked_by_employee`, `revoke_reason`, and a generated
`active_customer_key` enforcing one active membership per customer.

**What a vendor does not have:** category or craft specialisation, any capability
flag, any performance record, any link to an order.

---

## 3. Existing authorization architecture

Four classes, already three-dimensional:

| Class | Answers |
|---|---|
| `CooperativeRole` | `OWNER` / `OPERATOR`; `mayReach(role, resource)`; `ownerOnlyResources()` |
| `OwnedResource` | 25 resource types in 5 classes (`cooperative_owned`, `twiza_global`, `shared_reference`, `employee_only`, `not_yet_exposed`); `ownerColumn()`, `requiresJoin()` |
| `CooperativeAction` | `VIEW` `CREATE` `EDIT` `SUBMIT` `WITHDRAW`; **`matrix(): resource → role → actions`** |
| `CooperativeAccessPolicy` | `mayRead` / `mayWrite` / `mayCreate` / `mayList` / **`mayPerform`**; `writableResources()` (3); `neverWritableResources()` (14) |

**`CooperativeAction::matrix()` is already a capability matrix.** It is keyed
exactly the way a capability must be keyed — **(resource, action)** — and it
fails closed on an unknown resource, role or action.

**There is a second capability model already in the codebase**, and it is worth
naming because it is the pattern *not* to copy for vendors:
`ts_sales_point` carries `can_sell_in_store`, `can_store_stock`,
`can_fulfill_orders`, `can_receive_stock`, `can_handle_pickup`,
`can_handle_returns` — six boolean columns on the entity. That works for a
handful of sales points. It is the "bag of booleans" §4 of the brief warns
against, and it does not compose with roles.

`ts_ssp_audit_event` already carries `action`, `resource_type`, `resource_id`,
`outcome`, `reason`, **`policy_version`**, `id_customer`, `id_ts_cooperative`,
`role`, `id_employee`, `operation_key` — **141 rows**, including 55 recorded
refusals. Any capability decision can be audited by the framework that exists.

---

## 4. Gap between the vendor capability set and what exists

| Desired vendor capability | Status |
|---|---|
| manage own profile | **missing** — `OwnedResource::COOPERATIVE` is in **neither** `writableResources()` nor `neverWritableResources()` |
| declare geographic location | **partially built** — columns exist, no write surface, province/city tables empty |
| declare craft/category specialisation | **missing entirely** — no cooperative↔category table; the only category reference in 60 tables is `ts_product_proposal.proposed_category_hint`, free text |
| browse TWIZA catalogue | **built** — `ProductCatalogue`, SSP-2 |
| request approval to supply a product | **built** — SSP-3B offer + revision |
| declare purchase price / lead time / capacity | **built** — the eight revisable terms |
| propose a new product | **built** — SSP-5 |
| see approval/rejection state | **built** — SSP-3B/4/5 |
| **see assigned orders** | **missing** — SSP-6, blocked |
| **accept/process assigned work** | **missing** — no order↔cooperative link exists |
| see performance indicators | **missing** — no performance data exists anywhere |
| see permitted financial information | **designed, blocked** — SSP-7, ADR-209 |
| per-cooperative capability grants | **missing** |

---

## 5. Recommended capability model

**Derive the taxonomy; do not invent one.** A capability is exactly what
`CooperativeAction::matrix()` is already keyed by:

```
capability := (OwnedResource, CooperativeAction)
```

`offer.submit` is not a new concept — it is
`(OFFER_REVISION, SUBMIT)`, which the matrix already expresses and which
`mayPerform()` already evaluates. Inventing a parallel string vocabulary would
create a second source of truth for the same question.

**Recommended: option C — marketplace defaults plus a sparse override table**,
layered onto the existing policy rather than beside it.

```
LEVEL 1  marketplace default     CooperativeAction::matrix()      code, versioned
LEVEL 2  cooperative override    ts_cooperative_capability        rows only where it DIFFERS
LEVEL 3  user role               CooperativeRole, membership      unchanged
                                          ↓
         final = mayPerform(...) AND NOT overridden-off AND (default OR overridden-on)
```

**Why sparse override rather than explicit rows per cooperative (option A):**
with 25 resources × 5 actions, option A writes 125 rows per cooperative and
makes "what is the default?" unanswerable from the data. The sparse table stores
only deviations, so an empty table means *everyone is on marketplace default* —
which is both the truth today and the desired steady state.

**Why not option D (extend `CooperativeAccessPolicy` only):** a per-cooperative
grant is **business data with a governance history** — who granted it, when, why,
and until when. That belongs in a table with an audit trail, not in code.

**The narrowing rule must be preserved.** ADR-214 established that `mayPerform()`
is strictly narrower than `mayWrite()`. The capability layer must be **strictly
narrower again**: it may only *refuse* where the matrix already permitted, or
*enable* a capability the matrix marks as available-but-off-by-default. **It may
never widen `writableResources()` or reach `neverWritableResources()`.**

**Capabilities that must never be vendor-controlled**, and this is not a
preference: `allocation.priority`, any capability grant itself, membership
(`COOPERATIVE_USER` is already `neverWritable`), and every resource in
`neverWritableResources()`. **A cooperative granting itself allocation priority
is the single most dangerous capability in this design**, and the model must make
it structurally impossible rather than merely unchecked.

---

## 6. Customer → product → candidate flow

**What the owner describes:**

```
customer → catalogue product → categories/crafts → territories
        → eligible cooperatives → ALLOCATION DECISION → assigned vendor
```

**What exists today:**

```
customer → catalogue product → AvailabilityService → SupplyOption[]
        → reservation → AllocationPolicy (batch/location) → fulfilment
```

The existing `AllocationPolicy` (ADR-122) ranks **batches and storage
locations**, not cooperatives: expiry ascending, no-expiry last, batch age, batch
id, location id — a **total** comparator because `usort` is not stable. Its
reasons are `earliest_expiry`, `no_expiry_last`, `oldest_batch`,
`lowest_batch_id`, `requested_sales_point`.

**The two are not the same decision and must not be merged.** Batch allocation
answers *which physical units leave*. Solidarity allocation answers *which vendor
receives the opportunity*. §17 returns to this.

`AvailabilityService` already produces `SupplyOption`s including
`COOPERATIVE_SUPPLY` and `MADE_TO_ORDER`, so the **candidate-set machinery
partially exists** — it just terminates in a customer-facing availability answer
rather than a routing decision.

---

## 7. Existing hard eligibility — canonical, do not duplicate

`OfferSupplyEligibility` (ADR-212, `OFFER_SUPPLY_ELIGIBILITY_V1`) is one rule
with five call sites and eight required facts:

| Refusal | Meaning |
|---|---|
| `eligibility_row_incomplete` | a fact was missing — fails closed |
| `cooperative_inactive` / `_not_approved` / `_not_verified` | vendor governance |
| `offer_inactive` / `_not_approved` / `_not_eligible` | offer governance |
| `product_missing` / `product_inactive` | catalogue |

It already answers exactly the conjunction §6 of the brief describes, **except**
quantity/capacity feasibility and operational constraints. **It stays canonical.
The allocation engine must call it, never restate it.**

---

## 8. Additional allocation constraints that legitimately sit after SSP-3A

Eligibility answers *may this vendor supply this product at all*. Allocation adds
*can it supply **this** demand, **now***:

| Constraint | Source | Status |
|---|---|---|
| Requested quantity ≥ `minimum_quantity`, ≤ `maximum_quantity` | offer | **built, unused for allocation** |
| Remaining production capacity in the period | `production_capacity_quantity` / `_period` | **built as a declaration; no consumption record** |
| Lead time acceptable for the delivery promise | `preparation_days_min/max` | **built**; ADR-092b says it is **not** a delivery promise |
| Current workload / backlog | — | **missing**; needs the order↔cooperative link |
| Allocation participation enabled | capability layer | **missing** |
| Not suspended from allocation by an employee | override model §19 | **missing** |
| Supply mode compatible with the demand | `SupplyMode` | **built** |

**Capacity is not stock** (ADR-091) and must not become stock by being consumed
as one. It may **constrain** and **score**; it may never be published as
inventory or projected into `stock_available`.

---

## 9. Geographic model — the precision the data can actually support

**Schema.** `ts_geo_region` → `ts_geo_province` → `ts_geo_city`, with
`latitude`/`longitude` on `ts_geo_city`, `ts_cooperative` and `ts_sales_point`.
The hierarchy is well-formed.

**Data.** `ts_geo_region` **12 rows**. `ts_geo_province` **0**. `ts_geo_city`
**0**. The pilot cooperative has region 6, `province NULL`, `city NULL`,
`latitude NULL`, `longitude NULL`. The sales point is identical.

**Customer side is worse.** Measured over 788 live addresses:

| | |
|---|---|
| `city` = `"-"` | **580** |
| `city` empty | 58 |
| `city` = `"City"` | 33 |
| `city` = `"À définir"` | 20 |
| Recognisable Moroccan cities | **~52** (Rabat 46, Marrakech 3, Casablanca 3) |
| `id_state` ≠ 0 | **3** (all US demo rows) |
| Distinct `city` values | 44 |

**PrestaShop addresses have no link to `ts_geo_region` at all.**

**Conclusion: geographic proximity cannot be computed at any precision today —
not city, not province, and not even region**, because there is no path from a
customer address to a TWIZA region.

**Future data requirements, stated rather than fabricated:**

1. populate `ts_geo_province` and `ts_geo_city` for Morocco;
2. a resolver from a PrestaShop address to a TWIZA region — most plausibly via
   postal code (679 of 788 addresses have one) or a city picker at checkout;
3. cooperative province/city as **required** profile fields;
4. latitude/longitude **only if** a tiered locality preference proves
   insufficient — the columns exist, so this is deferrable, not blocked.

**Two different scores, deliberately separated.** *Economic-locality preference*
("this region's customers should stimulate this region's vendors") is a
**solidarity** objective and works at region/province granularity. *Logistics
distance and cost* is an **operations** objective and would need coordinates and
carrier data. They correlate; they are not the same score, and merging them
would let a shipping optimisation quietly overrule a solidarity intent.

---

## 10. Category / specialisation model

**No cooperative↔category relation exists.** Across all 60 owned tables the only
category reference is `ts_product_proposal.proposed_category_hint` — free text, a
*hint* on a proposal, deliberately not a link (SSP-5).

PrestaShop has 15 categories and 96 `category_product` rows, so the
product↔category side exists natively.

**Recommendation: (B) descriptive vendor profile + (C) product-discovery aid +
(E) weak allocation signal. Explicitly NOT (A) hard eligibility.**

**Why not hard eligibility:** ADR-205 established three independent approvals,
and **offer approval is already authoritative for a specific product**. Making
category a second gate would mean a cooperative with an approved offer could
still be refused because a category tag was missing — a contradiction between two
approvals, and exactly the duplicate-eligibility rule §6 of the brief forbids.

**Where it is genuinely useful:** helping a cooperative *find* products worth
requesting (the SSP-2 catalogue browse), and as a **tie-break-level** allocation
signal where two vendors are otherwise equal. Not as a multiplier.

---

## 11. The fairness objective

Recorded as given: **create equitable selling opportunities across eligible
participating cooperatives, while preserving acceptable customer service.**

Explicitly not: maximise the strongest vendor, always-nearest, always-cheapest,
or pure round-robin.

**The measurable form**, and the one the architecture should adopt:

> For each cooperative, compare the opportunities it was **eligible** for against
> the opportunities it **received**. The gap is its claim.

This is the only formulation that survives §8's rug-versus-bracelet objection,
because it never compares vendors who were never competing for the same demand.

**It has a hard prerequisite that does not exist: an eligible-opportunity
record.** Nothing today writes down "these N cooperatives were eligible for this
demand, and this one received it." Without it, "expected share" is not
computable, and no amount of algorithm choice substitutes for it.

---

## 12. Fairness unit — trade-offs, not a decision

| Unit | For | Against |
|---|---|---|
| **Orders** | simple, explainable, gameable-resistant | a 4 000 MAD rug = a 100 MAD bracelet |
| **Order lines** | closer to work done | same value blindness |
| **Quantity** | matches production effort | 1 rug vs 40 bracelets |
| **GMV (customer TTC)** | matches economic impact | penalises low-ticket categories permanently; and the selling price is TWIZA's, not the vendor's |
| **Cooperative purchase value** | **what the vendor actually earns** | still cross-category incomparable |
| **Margin opportunity** | matches TWIZA's economics | not the vendor's objective |
| **Normalised share within a comparable pool** | survives §8 | needs the opportunity record; harder to explain |

**Technical recommendation:** measure the **deficit in normalised opportunity
share within a comparable pool**, and denominate the pool's value in
**cooperative purchase value** — the money the vendor receives, which is this
module's own domain and is already immutable per batch (ADR-020).

Cross-category comparison should be **avoided rather than normalised**: a
cooperative competing only for rugs should be compared only against the vendors
eligible for those rugs. That is a pool-definition decision, and it is **Q3** for
the owner.

---

## 13. Cold start

A newly approved cooperative has no sales, no rating and no history. Scoring it
on those would lock it out permanently.

| Policy | Assessment |
|---|---|
| **Guaranteed initial opportunity** (first N eligible opportunities) | strongest, most explainable, bounded cost |
| **Neutral prior on unknown performance** | necessary regardless; unknown must mean *median*, never *worst* |
| **Temporary exploration boost** | works, but is a multiplier and drifts |
| **Bounded newcomer quota per period** | protects incumbents from a flood of new vendors |
| **Zero-order priority tier** | already implied by a deficit model — a vendor with zero received has maximal deficit |

**Recommended: guaranteed initial opportunity + neutral prior + bounded quota.**

**Identity durability is the load-bearing part.** `ts_cooperative` has `code`,
`registration_number`, `tax_identifier` and **`ice`** — Morocco's company
identifier. **A newcomer boost must key on a durable legal identity, not on the
cooperative row**, or a poor performer re-registers and resets. `ice` is the
natural key and is **currently nullable and unenforced** — a uniqueness
constraint on it is a prerequisite, and does not exist today.

---

## 14. Performance and quality

**The feedback loop the brief describes is real**, and this project has a
particular reason to fear it: with one cooperative today and a handful expected,
a multiplier would concentrate everything on whoever happens to perform first.

| Role for quality | Assessment |
|---|---|
| **A. Minimum service gate** | **recommended** — below a floor, a vendor is not a candidate at all. Binary, explainable, no compounding |
| **B. Bounded modifier** | **recommended, tightly bounded** (e.g. ±1 tier, never a multiplier) |
| **C. Tie breaker** | **recommended** — free, and it never overrides a deficit |
| **D. SLA-failure penalty** | **recommended** — temporary, decaying, and recorded |
| **E. Trust band** | equivalent to A+B expressed as tiers; good for explainability |

**Recommended: gate + bounded modifier + tie-break + decaying penalty. Never a
multiplier.**

**The attribution problem is severe and measurable.** 376 orders shipped via
*Ozon Express* and 210 via *FORCELOG*. The states *Annulée – Pas de réponse*
(43), *Annulée – Doublon* (28), *Annulée – Numéro non valide* (11) and
*Annulée – Blacklist* (5) are **customer or data failures, not vendor
failures**. Median delivery is **110.5 h** with p90 **191.4 h**, most of which is
carrier time.

**A cooperative must be measured only on what it controls** — accepting work,
preparing within its declared lead time, and quality at inspection
(`ts_quality_inspection` exists, 0 rows). Carrier delay and call-centre outcomes
must be attributed elsewhere or excluded.

**There is no rating data at all**: `stfeature_product_review` **0 rows**,
`stfeature_product_review_grade` **0 rows**, `product_comment` **0 rows**. And
product reviews are not vendor reviews. **Rating cannot be a V1 factor.**

---

## 15. Capacity and workload

Available: `production_capacity_quantity` + `production_capacity_period`
(vendor-declared), `preparation_days_min/max` (vendor-declared), ledger-backed
stock, `ts_stock_reservation` (0 rows).

Missing: any record of capacity **consumed**, and any backlog — both require the
order↔cooperative link.

**Design sketch**, not to be built now:

```
available_capacity(coop, product, period)
    = declared_capacity(period)
    − allocated_and_open(coop, period)      ← needs the allocation record
load_factor = allocated_and_open / declared_capacity
```

**`capacity != stock` must survive this.** Capacity may constrain a candidate and
may score it. It may never be published as inventory, written to
`stock_available`, or turned into a reservable quantity (ADR-091, ADR-204).

**And capacity is vendor-declared**, so §20 applies: it may *limit* what a vendor
receives, but must not by itself *raise* priority.

---

## 16. Time window

Lifetime totals let an early advantage persist forever; a short window makes the
engine forget a vendor that has just been heavily served.

| Window | Assessment |
|---|---|
| 7 days | too short — one order dominates at this volume |
| 30 days | plausible operational rhythm |
| Rolling 90 days | plausible; matches the ~110 h fulfilment cycle with margin |
| Season | matches artisanal production, but needs a definition nobody has given |
| **Lifetime with exponential decay** | **recommended** — no cliff, no forgetting, one parameter |

**Recommended: exponentially decayed opportunity history**, half-life an owner
parameter, starting around 60–90 days.

**Oscillation control.** A deficit model naturally alternates, which is the
point. What must be prevented is *thrashing within one order*: the decision is
taken **once**, recorded, and not recomputed — which is also what determinism
(§19) requires. A minimum deficit gap before the leader changes is available as a
damping parameter if observation shows churn.

---

## 17. Order granularity

**Recommended V1: allocate per ORDER LINE.**

| Option | Assessment |
|---|---|
| **A. Whole order** | simplest shipping; but a two-product order forces one vendor to be eligible for both, which at this catalogue size would often mean **no eligible candidate at all** |
| **B. Per order line** | **recommended.** Matches `ts_order_detail`, matches `ts_stock_reservation_item`, matches `ts_settlement_line`, and matches how eligibility is already computed — per product |
| **C. Quantity split within a line** | **defer.** Real for a 40-bracelet order, but it multiplies fulfilment, shipping, returns and settlement complexity, and there is no evidence of such orders — 603 order-detail rows across 602 orders means **carts are essentially single-line today** |

The existing model already reserves and settles **per line**, so per-line
allocation adds no new granularity to the downstream chain. **Option C remains
reachable later** because a per-line decision record can hold a quantity without
schema change if the record is designed with one from the start.

---

## 18. Explainability

**Mandatory, and the codebase already has the pattern twice.**
`ts_batch_allocation` carries `allocation_rank`, `allocation_reason`,
`allocation_policy_version`. `ts_ssp_audit_event` carries `policy_version`,
`outcome`, `reason`. Neither stores an opaque score.

An allocation decision must be able to answer *why cooperative X* from stored
evidence alone:

- opportunity id; order and order-line id; product and combination
- **the full candidate set**, and **every excluded candidate with its reason**
  — reusing `OfferSupplyEligibility`'s reason vocabulary rather than a new one
- policy version and every parameter value that applied
- per candidate: fairness deficit, recent allocation count, comparable value
  received, geographic tier, performance band, capacity headroom
- the deterministic tie-break that settled it
- selected cooperative, decision timestamp, decision actor (engine or employee)
- subsequent acceptance/rejection and final outcome

**If machine learning is ever introduced its output is one more recorded
component, never a replacement for the evidence.** A vendor asking why it did not
receive an order is entitled to an answer that does not require re-running a
model.

---

## 19. Determinism, replay and override

**Determinism.** Same candidate set + same state snapshot + same policy version →
same decision. This is why the decision must be **recorded, not recomputed**:
every input except the policy is mutable.

**Tie-break.** The brief's example ordering is plausible but must not be adopted
unanalysed — it is a **lexicographic** policy, and §20 compares that family on its
merits. Whatever the ordering, the final key must be **total** — the existing
`AllocationPolicy` already learned this (ADR-122: *"a TOTAL comparator, because
`usort` is not stable"*), and `id_ts_cooperative` is the natural terminator.

**Randomness** is acceptable only as an explicit, recorded, seeded mechanism —
e.g. a documented exploration policy with the seed stored on the decision.
Unrecorded randomness destroys replay and is not acceptable.

**Human override.** TWIZA must be able to force an assignment, exclude a
cooperative, suspend allocation eligibility, grant temporary priority and handle
exceptional fulfilment. Every override carries employee, reason, timestamp,
affected opportunity — and, critically, **an explicit flag for whether it counts
toward fairness accounting**.

That flag is the part that is easy to get wrong. A vendor excluded for a
legitimate operational reason should probably **not** accrue deficit for
opportunities it could never have served; a vendor force-assigned as a favour
**should** have it counted. Both behaviours are defensible and they are opposite,
so it is **Q7** for the owner rather than a default.

**No undocumented manual assignment.** The audit framework already refuses
anonymous decisions — SSP-4's review actions require an authenticated employee,
and a diagnostic reports any decision without one.

---

## 20. Algorithm comparison

| | **A. Static weighted score** | **B. Lexicographic / tiered** | **C. Deficit / fair queue** | **D. Proportional fairness** | *(E. Bandit / ML)* |
|---|---|---|---|---|---|
| **Fairness quality** | poor — weights encode a fixed preference, and the strongest vendor wins repeatedly | good if a fairness tier is first | **strong — fairness is the state, not a term** | **strongest — normalised to each vendor's own opportunity set** | unknown without data |
| **Explainability** | poor: "score 0.72 vs 0.68" | **excellent** — a sentence per tier | good — "largest deficit" | moderate — needs the pool explained | **poor** |
| **Cold start** | bad — unknowns score low | good — an explicit newcomer tier | **excellent** — zero received = maximal deficit | good with a neutral prior | bad; needs exploration |
| **Geography** | a weight | **a tier** — natural | a constraint or a pool boundary | a pool boundary | a feature |
| **Quality** | a multiplier — **the feedback loop** | a gate + tier | a gate + bounded modifier | a gate | a feature |
| **Category normalisation** | poor | poor | **good** — pool per product/category | **excellent** | opaque |
| **Gaming risk** | **high** — weights are guessable | moderate | **low** — refusing work does not increase entitlement if opportunities are counted, not sales | low | high |
| **Complexity** | **lowest** | low | moderate | **high** | very high |
| **Data required** | all factors at once | all tiers | **an opportunity record** | opportunity record + pool model | large history |
| **Determinism** | yes | yes | yes, with recorded state | yes | **no** |
| **Auditability** | weak | **strong** | strong | moderate | weak |

**Recommended V1: B + C — a lexicographic policy whose primary tier is a
deficit.**

Tiers ordered by fairness first, service second, with a total tie-break. Each
step is a sentence a cooperative can be told. The deficit supplies the fairness;
the tiers supply the explanation; determinism and auditability come free. **D
remains the target once the opportunity record has enough history to define pools
honestly** — it is a refinement of C, not a competitor.

**E is not recommended for V1 and there is no evidence requiring it.** With one
cooperative and zero allocations, a learning model would have nothing to learn
from and no way to be audited.

---

## 21. Testing the owner's hypothesis (§28 of the brief)

The eight-step hypothesis — hard eligibility → comparable pool → deficit → cold
start → geography → bounded quality → capacity → deterministic tie-break — is
**architecturally sound and matches the recommendation in §20.**

Two corrections from the evidence:

1. **Step 5 (geography) cannot be implemented at any precision today** (§9). The
   engine must be designed so the geographic tier is a **configurable,
   skippable** tier, or the first version will encode a fake locality.
2. **Steps 4 and 6 need identity and attribution guarantees that do not exist** —
   a unique durable vendor identity (§13) and vendor-controllable metrics
   separated from carrier and call-centre outcomes (§14).

And one thing the hypothesis does not say, which the evidence insists on:
**there is nothing to allocate yet.** §0 finding 1.

---

## 22. Required data map

| Factor | Table / field today | Status | Owner | Update event | History needed |
|---|---|---|---|---|---|
| Cooperative identity | `ts_cooperative.code/ice/registration_number` | **exists**, `ice` not unique | TWIZA | onboarding | yes |
| Cooperative region | `ts_cooperative.id_ts_geo_region` NOT NULL | **exists, populated** | TWIZA | profile edit | yes |
| Cooperative province/city | columns exist | **missing data**, tables empty | TWIZA/vendor | profile edit | yes |
| Cooperative coordinates | `latitude`/`longitude` | **missing data** | TWIZA | profile edit | no |
| **Customer geography** | `ps_address.city/postcode` | **UNRELIABLE** — 580/788 city = `-` | customer | checkout | per order |
| Category specialisation | — | **missing entirely** | vendor declares, TWIZA approves | profile edit | yes |
| Approved product supply | `ts_cooperative_product_offer` | **exists, canonical** | TWIZA | offer review | yes |
| Purchase price | `offer.purchase_price` | **exists**, journalled | vendor proposes, TWIZA approves | revision | **immutable** |
| Capacity / lead time | offer terms | **exists**, vendor-declared | vendor | revision | yes |
| **Order → cooperative** | **NONE** (`ts_settlement_line` only, via batch) | **MISSING — the central gap** | engine | allocation | **append-only** |
| **Eligible opportunity** | **NONE** | **MISSING** | engine | allocation | **append-only** |
| Order completion | `ps_order_history` — 2 549 rows, 23 states | **exists, rich** | call centre + carrier | state change | yes |
| Delivery delay | derivable from `order_history` | **exists but not attributable** | **carrier** | state change | yes |
| Cancellation reason | order states 6/8/15/16/17/21/22/23 | **exists, categorised** | call centre | state change | yes |
| Returns | `ts_customer_return` | **built, 0 rows** | TWIZA | inspection | yes |
| Quality | `ts_quality_inspection` | **built, 0 rows** | TWIZA | inspection | yes |
| Rating | every review table | **0 rows everywhere** | customer | — | yes |
| Stock | ledger + `stock_available` | **exists** | TWIZA | movement | yes |
| Last allocation | — | **missing** | engine | allocation | yes |

**Five of the factors the owner named are not computable from facts today.** That
is the honest state, and it determines the sequencing in §31.

---

## 23. Allocation decision history

**Yes — it requires its own append-only record, for the same reason the ledger
does:** fairness measured by recomputing from mutable current rows would change
retroactively every time an offer, a price or a capacity changed.

**Minimum durable evidence** (designed, **not created**):

```
opportunity            id, id_order, id_order_detail, id_product, id_product_attribute,
                       quantity, occurred_at, policy_version, pool_key
candidate  (per row)   id_ts_cooperative, eligible (bool), exclusion_reason,
                       deficit_at_decision, comparable_value_received,
                       recent_allocation_count, geographic_tier,
                       performance_band, capacity_headroom, rank
decision               selected id_ts_cooperative, tie_break_reason,
                       decided_by (engine|employee), id_employee, override_reason,
                       counts_toward_fairness (bool), decided_at
outcome                accepted | rejected | expired | fulfilled | cancelled,
                       outcome_at, attribution (vendor|carrier|customer|twiza)
```

Two properties matter more than the columns: **the excluded candidates are stored
with reasons** (that is what answers "why not me"), and **the numbers are stored
as they were at decision time**, not as foreign keys to values that will move.

**Nothing is created in this phase.**

---

## 24. Metrics

| Metric | Reveals | Where it misleads |
|---|---|---|
| % active cooperatives with ≥1 order in period | participation breadth | one token order counts the same as a livelihood |
| **Gini of allocated share within a pool** | concentration, correctly scoped | meaningless across pools; unstable with few vendors — **with 1 cooperative it is undefined** |
| Order-share distribution | simple, communicable | ignores economic value |
| Economic-value distribution (purchase value) | what vendors actually earn | dominated by high-ticket categories |
| Zero-order cooperative count | the cold-start failure, directly | says nothing about *near*-zero vendors |
| Median time to first order | onboarding health | survivorship — vendors who quit are absent |
| Regional localisation rate | the local-impact objective | **not computable today** (§9) |
| Fulfilment SLA | customer service | contaminated by carrier — 110.5 h median is mostly transit |
| Cancellation rate | reliability | **59 % of cancellations are customer/data, not vendor** |
| Allocation override rate | whether the engine is trusted | a low rate may mean confidence or resignation |

**The honest headline pair:** *zero-order cooperative count* and *Gini within
pool*. The first is unambiguous; the second is the objective, correctly scoped.
Both are **undefined with one cooperative**, which is itself the finding.

---

## 25. Simulation plan

**Required before any policy touches a real order**, and it is cheap because it
is offline.

Replay historical and synthetic opportunities through: current behaviour (batch
consumption), pure round-robin, a static weighted score, and the proposed
policy. Report per policy: who receives each opportunity; distribution by
cooperative, region and economic value; SLA impact; cold-start outcomes for a
synthetic newcomer; and sensitivity to each parameter.

**The blocker is data, not engineering.** There are **1 cooperative, 1 offer, 1
product with an offer, and 0 allocations**. A simulator would compare four
policies that all return the same vendor. It becomes meaningful at roughly
**5–10 cooperatives with overlapping offers on the same products**, and that is a
recruitment milestone, not a development one.

---

## 26. Shadow mode

**Strongly recommended, and the project already has the pattern.**
`TS_STOCK_COEXISTENCE_MODE = observe` is exactly this: the module computes and
records without controlling. The publication path is attended by decision
(ADR-190/192/193), and Pilot 1's publication ended `reverted` — proof the
attended path is exercised, not theoretical.

**Recommended progression:** `observe` (record the decision, change nothing) →
`recommend` (surface it to an employee) → `assisted` (employee confirms, one
click) → `automatic`, per product or per category, behind an allowlist.

Given a live store, 602 real orders, real WhatsApp notifications to customers,
and a settlement chain with **zero rows of production experience**, immediate
automatic allocation would be the first unattended financial decision this system
has ever made. **The governance history of this project argues against it
unambiguously.**

---

## 27. PRODUCT-P17 — status reassessment

**P17 remains BLOCKED**, but the blockers are now different and more precise, and
one has genuinely moved.

P17's recorded scope was *"distribute sales fairly across cooperatives holding
equivalent stock"* — **stock-backed rotation**, a pluggable replacement for P9's
batch rule. **The owner's vision is materially larger**: routing *demand* to
vendors who may not hold stock at all. That is not a policy swap; it is a new
decision point in the order chain.

| P17 gate | Then | Now |
|---|---|---|
| *"Fairness criteria agreed with cooperative representatives"* | blocked | **PARTIALLY CLEARED** — the owner has supplied the fairness **intent** and five factors |
| *"This phase deliberately comes last, after real sales data exists"* | pending | **NOT CLEARED** — 1 cooperative, 0 allocations, 0 reservations |
| Simulation *"reproduces past allocations"* | pending | **NOT CLEARED** — there are none to reproduce |

**Nine decisions still require freezing:** fairness unit and pool definition ·
geography tier definition and its data prerequisite · performance role and
attribution ownership · time window and decay · cold-start guarantee size and its
identity key · order vs line vs quantity granularity · capacity semantics under
allocation · override effect on fairness accounting · economic-value
normalisation.

**Naming five factors is not the same as freezing a policy**, and P17 must not be
marked implementation-ready on that basis.

---

## 28. SSP roadmap reassessment

| Phase | Status |
|---|---|
| SSP-0 … SSP-5 | **done** |
| **SSP-2B** cooperative profile maintenance | **unblocked; recommended next** |
| SSP-6 assigned-order visibility | **blocked** — `quickorder` contract proof and a real order chain; and **nothing assigns an order to a cooperative yet**, so there is nothing to show |
| SSP-7 financial visibility | **blocked** — tax classification **and** settlement governance (ADR-209) |
| **Solidarity allocation** | **not an SSP phase today.** It is P17, and it is upstream of SSP-6: SSP-6 shows a vendor its assigned orders, which presupposes assignment exists |

**A dependency the roadmap did not previously make explicit:**

```
vendor profile + capabilities   (SSP-2B)
        → order↔cooperative assignment   (P17 foundations)
        → assigned-order visibility      (SSP-6)
        → financial visibility           (SSP-7)
```

SSP-6 was recorded as blocked only on the `quickorder` contract. It is **also**
blocked on assignment existing — which is P17's territory, not SSP-6's.

---

## 29. SSP-2B recommendation

**Option B — implement SSP-2B, expanded slightly to collect allocation-relevant
vendor profile data.**

Not A (the fields would have to be revisited immediately), not C (a capability
foundation with only three writable resources and one cooperative is a framework
without a user), not D (it is the only unblocked slice, and postponing it leaves
the roadmap with nothing to do that is not gated on a business decision).

**In scope:** the cooperative editing its own descriptive profile — contact,
address, **province and city**, and a short public description — under the
operator/owner split SSP-3B established, with TWIZA re-verification on change of
anything identity-bearing, on the SSP-1 audit trail. Plus **category/craft
specialisation as a declarative profile field** (§10: descriptive, not
eligibility).

**Explicitly out of scope:** documents and uploads (ADR-223 deferred the upload
subsystem — this must not smuggle it in) · capability overrides · any allocation
field · latitude/longitude · self-granted verification status.

**Two prerequisites it will surface**, both small and both real: `ts_geo_province`
and `ts_geo_city` are **empty** and must be populated for Morocco before a
cooperative can pick a city; and `ice` should become a durable unique identity
(§13) before newcomer fairness depends on it.

---

## 30. Owner decisions required

Only what repository evidence cannot answer. The objective itself is settled and
is not re-asked.

| Q | Question | Options | Consequence | Technical recommendation |
|---|---|---|---|---|
| **Q1** | **Is TWIZA routing demand to producers, or rotating among vendors who already delivered stock?** | (a) demand-routing on `made_to_order`; (b) stock-backed rotation as P17 described; (c) both | **This is the largest question in the document.** (a) needs an order chain that does not exist; (b) is a policy swap in P9 and is much smaller | Confirm **(a)** as the destination, but **deliver (b) first** — it is reachable and it produces the allocation history (a) needs |
| **Q2** | **When is an opportunity allocated** — at order placement, or at call-centre confirmation? | placement / confirmation / payment | At placement, **~59 % of allocations go to orders that never happen** | **Confirmation.** Allocate what is real; record the placement as a pending opportunity |
| **Q3** | **What is the fairness unit and the comparable pool?** | orders · lines · quantity · GMV · **purchase value** · normalised share | Determines whether a rug vendor and a bracelet vendor ever compete | **Normalised deficit within a per-product/per-category pool, valued in cooperative purchase value** (§12) |
| **Q4** | **How local is "local"?** | region · province · city · coordinates | **Not computable today at any level** (§9) | Region first, after a postcode→region resolver exists; province/city as the profile fills in |
| **Q5** | **How large is the newcomer guarantee, and what identity is it keyed to?** | first N opportunities / N days / a quota; keyed to `ice`, `registration_number` or the row | Keyed to the row, a bad vendor resets by re-registering | Bounded first-N, keyed to **`ice` with a uniqueness constraint** |
| **Q6** | **Which outcomes may count against a cooperative?** | all cancellations / vendor-attributable only / a defined subset | 43 *Pas de réponse* + 28 *Doublon* + 11 *Numéro non valide* + 5 *Blacklist* are **not** vendor failures | **Vendor-attributable only**: acceptance, lead-time adherence, quality at inspection |
| **Q7** | **Does an employee override count toward fairness accounting?** | always / never / per-override flag | Both defaults are defensible and opposite | **Per-override flag, defaulting to "counts"**, with the reason recorded |
| **Q8** | **Is a capability override an owner tool or an operations tool?** | TWIZA employees with a specific BO permission / any employee with tab access | Determines whether §5's Level 2 needs its own permission | A specific permission — granting capabilities is governance, not day-to-day admin |

---

## 31. Proposed phased sequence

Each phase is independently useful and none presumes the next.

| # | Phase | Delivers | Gated on |
|---|---|---|---|
| **1** | **SSP-2B — vendor profile** (§29) | province/city/description/specialisation, cooperative-edited, TWIZA-verified | nothing — **start here** |
| **2** | **Geography resolution** | populate `ts_geo_province` / `ts_geo_city`; a postcode→region resolver; `ice` uniqueness | Q4, Q5 |
| **3** | **Capability policy** (§5) | defaults + sparse override + audit; **no new capabilities granted** | Q8 |
| **4** | **Opportunity record, `observe` mode** (§23) | records eligible candidates and what *would* have been chosen, controlling **nothing** | Q1, Q2, Q3 |
| **5** | **Simulator** (§25) | replays 4 policies over recorded opportunities | phase 4 has data; **5–10 cooperatives** |
| **6** | **P17 policy, `recommend` mode** | surfaces a recommendation to an employee | Q3–Q7 frozen; simulation reviewed |
| **7** | **Assisted allocation** | employee confirms; the decision becomes real | phase 6 observed in production |
| **8** | **SSP-6 assigned-order visibility** | the vendor sees its assigned work | assignment exists; `quickorder` contract proof |
| **9** | **SSP-7 financial visibility** | earnings and statements | ADR-209: tax classification + settlement governance |

**Phase 4 is the pivot.** It is the smallest thing that turns fairness from an
argument into a measurement, it writes no business decision, and it can run for
months in `observe` while cooperatives are recruited.

---

## 32. Risks

| # | Risk | Mitigation |
|---|---|---|
| R1 | **The engine is built before there is anything to allocate** — 1 cooperative, 0 reservations, 0 fulfilments | Phase 4 first; simulation gated on 5–10 cooperatives |
| R2 | **Fake geography** — a locality preference computed from `city = "-"` | Q4; geography is a *skippable* tier until phase 2 completes |
| R3 | **Quality becomes a multiplier** and the strongest vendor compounds | gate + bounded modifier + tie-break only (§14) |
| R4 | **Cooperatives punished for carrier and call-centre failures** | Q6; attribution recorded on every outcome |
| R5 | **Identity reset gaming** — a poor vendor re-registers as new | `ice` uniqueness before any newcomer guarantee |
| R6 | **Capacity treated as stock**, contradicting ADR-091 | capacity constrains and scores; never published, never in `stock_available` |
| R7 | **A second authorization framework** beside `CooperativeAccessPolicy` | capabilities are `(resource, action)` pairs from the existing matrix; strictly narrowing |
| R8 | **A cooperative influencing its own allocation priority** | structurally excluded from the capability vocabulary, not merely unchecked |
| R9 | **Fairness recomputed from mutable rows** and changing retroactively | append-only opportunity record with values frozen at decision time |
| R10 | **Unattended allocation on a live COD store** with real customers | `observe` → `recommend` → `assisted` → automatic, per allowlist |
| R11 | **P17 declared ready because five factors were named** | §27: nine decisions still unfrozen |
| R12 | Allocating at placement, wasting ~59 % of opportunities on orders that never confirm | Q2 |

---

## 33. Explicit non-goals

Not in this phase and not in the first implementation slice: any allocation or
capability table · any score · any machine learning · any change to
`OfferSupplyEligibility`, reservations, fulfilment, orders or `quickorder` · any
real allocation · any seller priority · any schema or version bump · any change
to production data.

**Permanently out of scope for the solidarity engine:** rebuilding stock
allocation (P9's batch policy stays, ADR-122) · publishing capacity as inventory
(ADR-091) · letting a cooperative write the catalogue (ADR-207/221/224) ·
letting a cooperative influence the customer price or tax (ADR-224) · a
cooperative granting itself any capability · unattended financial decisions while
ADR-209's gate stands · opaque scores replacing recorded evidence.
