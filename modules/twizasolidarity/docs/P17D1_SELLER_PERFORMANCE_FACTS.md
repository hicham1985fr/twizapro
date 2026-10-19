# P17-D1 — Seller performance FACTS

**Status:** accepted
**Catalogue version:** `p17d1-seller-facts-1.0.0`
**Schema:** 27 (unchanged) · **Module:** 1.17.0 (unchanged)

---

## 1. What this layer is, and what it is not

```
FACTS  ≠  SCORE  ≠  POLICY  ≠  ALLOCATION
```

This phase answers *how many*, *how much* and *when*. It does not answer
*which cooperative is better* or *who should receive the next order*.

There is no weighting, no ranking, no recommendation, no composite score and
no automatic seller selection anywhere in the fact layer. Whether any of these
numbers should ever influence solidarity allocation is a **policy** decision
belonging to a later governed phase.

---

## 2. The evidence graph, as measured

Reconstructed empirically on 2026-08-15, not assumed from architecture.

| Edge | Table(s) | Rows | Status |
|---|---|---|---|
| order → order_detail | `order_detail` | 603 | **live** |
| order_detail → assignment | `ts_order_line_assignment` | 0 | declared, never traversed |
| assignment → offer → cooperative | `ts_cooperative_product_offer` | 1 | **live** (1 offer, 1 cooperative) |
| assignment → reservation | `ts_stock_reservation` | 0 | declared, never traversed |
| assignment → fulfilment | `ts_order_fulfillment` / `ts_fulfillment_item` | 0 | **edge does not exist** — see §5 |
| fulfilment → shipment | `ts_stock_shipment` | 0 | declared, never traversed |
| fulfilment → settlement | `ts_settlement_line` | 0 | declared, never traversed |
| order → return | `ts_customer_return`, `order_return` | 0 / 0 | declared, never traversed |
| order_history → outcome | `ts_order_outcome` | 0 | declared, never traversed |
| outcome → decision → party | `ts_order_outcome_decision` | 0 | declared, never traversed |
| demand → opportunity → candidate | `ts_allocation_opportunity` / `_candidate` | 0 / 0 | declared, never traversed |

**Every downstream evidence table is empty.** The fact layer therefore
currently measures a population of zero. That is not a defect of this phase —
it is the condition that makes the zero-versus-unknown distinction the whole
substance of the work.

### The one edge that genuinely does not exist

`ts_order_fulfillment` names an **order**, a **reservation** and a **sales
point**. It never names a cooperative. A fulfilment on an assigned line proves
the line was fulfilled; it does not prove *this cooperative* fulfilled it,
because the stock may have come from anywhere. See §5.

---

## 3. The fact grain

| Grain | Meaning | Divisible between cooperatives? |
|---|---|---|
| `assignment` | one `ts_order_line_assignment` row | **yes** |
| `order_line` | one `order_detail` row | **yes** |
| `order` | one PrestaShop order | **no** |
| `cooperative` | one cooperative, summed over a window | n/a |

**The order grain is the constraint that shapes everything downstream.** The
outcome log is written at `OutcomeIdentity::SCOPE_ORDER`; the line scope is
declared and has never been produced. So an order served by two cooperatives
yields the *same* outcome row to both, and nothing in the evidence says which
cooperative the outcome belonged to.

This is not double counting — it is the honest shape of the evidence. It is
made countable by `multi_cooperative_orders`, so a reader can always see how
much of an order-grain fact is shared.

---

## 4. Zero is not unknown

Three different absences, kept apart by `MeasurementState`:

| State | Meaning | Resolves on its own? |
|---|---|---|
| `measured` | a real observation produced this number | — |
| `no_observations` | the path works; nothing has travelled it yet | **yes**, as the store is used |
| `no_evidence_path` | nothing in this system could ever produce it | **no**, ever |
| `not_applicable` | the question does not arise for this subject | no |

`MeasuredValue::value()` returns **null** when nothing was measured. There is
no `valueOrZero()`, no default argument and no numeric cast. A caller that
forgets to ask `isMeasured()` gets null, which fails loudly in arithmetic
rather than quietly reading as a flattering zero.

### Where the decision is actually taken

`SellerFactService::resolve()` is the only place in the module that turns a
missing row into an answer, and it takes three different decisions from the
same absence:

```
source has no producer          →  NO_EVIDENCE_PATH
source empty store-wide         →  NO_OBSERVATIONS
source has rows, this one none  →  MEASURED 0   ← the only honest zero
```

and the third only where the catalogue says an absence honestly means zero. A
missing **first assignment date** is not the first of January 1970.

A count out of a zero denominator is likewise **not** a zero count: a
cooperative with no outcomes has not been measured, and a cooperative whose
outcomes all say *undetermined* has not been measured for responsibility.

---

## 5. Involvement is not responsibility

An assignment proves the cooperative was **involved**. It proves nothing about
fault.

`SellerResponsibilityPolicy::mayCountAgainstSeller()` requires three
independently necessary conditions:

1. the assignment status proves involvement;
2. the governed attribution **explicitly names SELLER** — not *undetermined*,
   not *nobody*, not *unrecorded*;
3. the evidence behind that attribution is strong enough to name a party.

### What this installation can actually attribute — measured, not assumed

`sellerResponsibilityIsProducible()` **asks the two governed sources** rather
than carrying a constant, so a later phase adding evidence flips the answer
automatically.

| Party | Order-state map | Reason whitelist | Producible |
|---|---|---|---|
| customer | state 21 | 2 reason/evidence pairs | **yes** |
| platform | state 15 | — | **yes** |
| seller | — | — | **NO** |
| carrier | — | — | **NO** |

Only **48 of 2 549** history events (1.88 %) could ever carry a named party.

**`seller_attributable_failures` is therefore not measurable — which is not the
same as zero.** Reporting 0 would read as a clean record earned, rather than a
question never asked.

---

## 6. Money semantics

Three different quantities, three different names. They are never added and
never called "turnover".

| Fact | Quantity | Source |
|---|---|---|
| `assigned_gmv_ttc` | **customer-facing, tax included** | `order_detail.total_price_tax_incl`, as PrestaShop stored it at the time of sale |
| `settled_supply_amount` | **cooperative supply amount** | `ts_settlement_line.line_amount` |
| `fulfilled_gmv_ttc` | what was actually delivered | **refused** — no fulfilment row names a cooperative |

- Prorated by `assigned_quantity ÷ product_quantity` where a line is only
  partly assigned; `NULLIF(product_quantity, 0)` prevents division by zero.
- **No second tax engine.** Nothing multiplies by a rate anywhere.
- Historical TTC is **never** recomputed from today's catalogue price — that
  would silently restate every past figure the next time anybody edits a price.
- Every one of this store's **603 order lines is currently tax-exempt**
  (`tax_rate` 0.000, TTC = HT = 143 888.00 MAD). Tax-exempt lines need no
  special case: they flow through the same native stored values.

---

## 7. Time windows

`lifetime`, `last_7_days`, `last_30_days`, `last_90_days`.

These are **filters, not weights**. There is no decay function, no half-life,
no recency score. 30 days is not better than 90 days; they are two different
questions and both answers are facts.

- **Time basis:** `ts_order_line_assignment.created_at` — when the cooperative
  *received* the work, not when the order was placed, paid or delivered.
- **The lower bound is inclusive.** An assignment recorded exactly 30 days ago
  is inside the 30-day window. Stated explicitly because the two readings
  differ by one row and nobody would notice which was meant.

---

## 8. What is refused, and why

13 of the 38 catalogue entries produce no number. They are **listed rather
than omitted**, because a name that is absent gets re-invented.

| Fact | Why refused |
|---|---|
| `accepted_assignments`, `declined_assignments` | `AssignmentStatus` declares these states and **nothing in the module ever writes them** — the cooperative portal does not expose the act. Inferring acceptance from fulfilment would invent an equivalence governance has not defined. |
| `fulfilled_assignments`, `unfulfilled_assignments` | Two gaps: the `fulfilled` state has no writer, **and** no fulfilment row names a cooperative. The neutral count is published instead as `fulfilments_observed_on_assigned_lines`. |
| `fulfilment_lead_time`, `dispatch_delay`, `delivery_delay` | The assignment log records when work *arrived* and nothing else. No dispatch, hand-over or delivery timestamp anywhere names a cooperative. |
| `seller_attributable_failures`, `carrier_attributable_failures` | No governed evidence can name either party. See §5. |
| `fulfilled_gmv_ttc` | Rests on `fulfilled_assignments`. |
| `capacity_at_assignment`, `lead_time_at_assignment` | See §9. |
| `customer_rating` | **RATING FACT UNAVAILABLE — NO GOVERNED EVIDENCE.** See §10. |

---

## 9. Capacity and lead time

The offer carries `production_capacity_quantity` and
`preparation_days_min`/`max` — but those are the values **today**.

`ts_order_line_assignment` takes **no capacity or lead-time snapshot**. A
historical performance fact could therefore only be built by applying the
current offer to past work, which is rewriting history rather than measuring
it. Both facts are refused.

**The missing link is assignment-time capture, not the concept.** The
observation candidate log already carries `snapshot_declared_capacity`,
`snapshot_preparation_days_min`/`max`, `snapshot_sellable_stock` and
`snapshot_seller_region`. A later phase that snapshots the same values onto
the assignment would make both facts measurable without inventing anything.

---

## 10. Customer ratings

**RATING FACT UNAVAILABLE — NO GOVERNED EVIDENCE.**

No seller or cooperative rating system exists. The store carries two review
systems (`product_comment*`, `stfeature_product_review*`) and **both are
empty**; both rate **products**, not sellers.

A product rating is not a seller rating: the same product may be supplied by
several cooperatives, and no review row carries one. Substituting product
ratings would attribute a customer's opinion of an item to whoever happened to
be assigned it.

---

## 11. Fairness / opportunity facts

The four distinctions a future solidarity algorithm needs:

| | Question | Supported? |
|---|---|---|
| A | seller never had an opportunity | **yes** — `allocation_opportunities_seen` |
| B | seller was eligible but not selected | **yes** — `eligible_opportunities_not_assigned` |
| C | seller was selected | **yes** — `assignments_recorded` |
| D | seller was selected repeatedly | **yes** — under a time window |

**The linkage exists structurally; the observations do not.**
`ts_allocation_candidate` carries `id_ts_cooperative`, `is_eligible` and
observation-time snapshots — but holds **0 rows**, because no order has been
placed since P17-B observation was activated.

Eligibility is read from the **observation-time snapshot**, never recomputed
from today's catalogue: eligibility today is not proof of eligibility when an
old order occurred.

---

## 12. Geography

Factual dimensions only. **`same_region` is a count, never a bonus.** There is
no proximity score, no distance and no locality preference of any kind.

- `seller_region_known` — cooperative #303 has region 6; province and city are
  **NULL**.
- `assignments_with_known_customer_region` — the denominator for any locality
  reading. An unresolved address is **unknown**, never "elsewhere".
- `same_region_assignments` — requires **both** regions resolved, and compares
  the two observation-time snapshots rather than today's cooperative record.

---

## 13. Persistence — there is none

**A read model. No fact table, no snapshot, no cache.**

Every number is derived from canonical evidence at the moment it is asked for,
so it cannot drift from the evidence, cannot be stale, and cannot be edited
into something the evidence does not say.

That is affordable because the evidence is small (603 order lines, 2 549
history events, every aggregate indexed). Persistence would buy nothing and
would introduce the one failure this layer must not have: a stored number
nobody can reproduce.

`fact_snapshot_catalogue_version_missing` exists anyway, reading zero, so that
the moment a snapshot *is* introduced it must carry its catalogue version.

---

## 14. Performance

| Cooperatives asked about | Queries | Wall clock |
|---|---|---|
| 1 | **26** | 9.2 ms |
| 5 | **26** | 10.3 ms |
| 25 | **26** | 37.3 ms |
| 100 | **26** | 140.1 ms |

**The query count is constant.** Each fact family issues one grouped query for
the whole list, so the cost is the number of families, never the number of
cooperatives. No N+1.

Repeated single-cooperative reads: **3.07 ms each**.

`EXPLAIN` on the two aggregates that will grow:
`ts_order_line_assignment` → `ref` on `idx_ts_assignment_cooperative`;
`order_detail` → `eq_ref` on `PRIMARY`.

**Nothing is on the checkout path.** The module entry point holds zero
references to the fact layer.

---

## 15. The allocation firewall

| Guard | Result |
|---|---|
| `chooseSeller` / `selectSeller` / `autoAssign` anywhere | 0 |
| `fact_layer_reachable_from_allocation` | 0 |
| `fact_scoring_concept_present` | 0 |
| `TS_ALLOCATION_OBSERVATION_MODE` | `observe` |
| `TS_ALLOCATION_SHADOW_POLICIES` | `0` (off) |
| module entry point → fact layer | 0 references |

---

## 16. Diagnostics

12 checks, all `error` severity, registered in `DiagnosticsService`:

`fact_catalogue_incomplete` · `fact_scoring_concept_present` ·
`fact_layer_reachable_from_allocation` · `fact_unknown_coerced_to_zero` ·
`fact_negative_seller_without_evidence` ·
`fact_involvement_treated_as_responsibility` ·
`fact_historical_ttc_from_current_price` · `fact_layer_writes_evidence` ·
`fact_snapshot_catalogue_version_missing` · `fact_impossible_denominator` ·
`fact_assignment_reference_broken` · `fact_assignment_seller_mismatch`

Nine are structural and answer with zero rows. The fact layer measures a
population that does not exist yet, so the failures it must not have are
failures of **meaning** — a score appearing, an unknown becoming a zero, blame
derived from involvement, or an allocator learning to read any of it.

---

## 17. BO surface

A read-only panel on the **existing** `AdminTsCooperatives` tab — no new tab,
no migration, no core change.

Neutral language only. No score, no rank, no percentage of quality, **no
traffic-light colours**: a coloured badge beside a cooperative is a verdict
whatever the caption underneath it says.

Unmeasured facts render as a **sentence**, never as a blank — an empty cell in
a column of numbers is read as zero by everybody who scans it.

---

## 18. Limitations

1. **Outcome facts are order-grain and cannot be split** between two
   cooperatives serving the same order. Measured by `multi_cooperative_orders`.
2. **Seller and carrier responsibility are unmeasurable.** Only the customer
   and the platform can be named, on 1.88 % of history events.
3. **No fulfilment row names a cooperative**, so execution facts are refused.
4. **No acceptance workflow exists**, so acceptance is unmeasurable.
5. **No assignment-time capacity or lead-time snapshot**, so those are refused.
6. **No seller rating evidence of any kind.**
7. **Every evidence table downstream of assignment is empty**, so the entire
   catalogue currently reports `no_observations` or `no_evidence_path`.
8. **The catalogue, not the data, decides what may be reported.** A row naming
   an unproducible party is still reported as `no_evidence_path` — deliberate,
   and self-healing: if a later phase makes the party producible, the fact
   becomes implemented automatically.

---

## 19. Implications for the future solidarity allocator

- **Fairness facts are the ready ones.** A/B/C/D are all structurally
  supported and will fill in as orders arrive under observation.
- **Reliability facts are not.** Seller responsibility cannot be evidenced at
  all. Any allocator weighting "reliability" today would be weighting silence.
- **Exposure facts are ready and defensible** — customer TTC from the stored
  order line, active assignments only.
- **The two cheapest unlocks**, in order: (1) snapshot capacity and lead time
  onto the assignment; (2) give the reason taxonomy a governed path that can
  name SELLER on evidence strong enough to name a party.
- The allocator must consume `MeasuredValue`, not raw numbers, or it will
  reintroduce the zero-versus-unknown collapse at the policy layer.

---

## 20. Related

- [P17D0_SELLER_ASSIGNMENT_FOUNDATION.md](P17D0_SELLER_ASSIGNMENT_FOUNDATION.md)
- [P17B1_ORDER_OUTCOMES.md](P17B1_ORDER_OUTCOMES.md)
- [P17B1A_OUTCOME_MAPPING_ACTIVATION.md](P17B1A_OUTCOME_MAPPING_ACTIVATION.md)
- [P17B1R_CANCELLATION_REASON_CAPTURE.md](P17B1R_CANCELLATION_REASON_CAPTURE.md)
- [P17B_REAL_OPPORTUNITY_OBSERVATION.md](../../twizaallocation/docs/P17B_REAL_OPPORTUNITY_OBSERVATION.md)
