# P17-E0 — Solidarity Allocation Policy V1: feature governance and shadow design

**Status.** Governance complete. Nothing is switched on. Owner decisions are
required before a V1 policy can be built.

---

## 1. What was measured first

The phase began by asking what this installation can actually know about a
cooperative. The answer decided everything that follows.

| Population | Count |
|---|---|
| Cooperatives | 1 |
| Cooperative product offers | 1 |
| **Order-line assignments** | **0** |
| Allocation opportunities observed | 5 |
| Allocation candidates recorded | 0 |
| Fulfilments / fulfilment items | 0 / 0 |
| Settlement statements / lines / payments | 0 / 0 / 0 |
| Seller or cooperative reviews | 0 (and no table names a seller) |
| PrestaShop orders / order lines | 1 634 / 1 949 |

The five observed opportunities carry `candidate_count = 0`, and the reason is
not a defect: they are for products 1242, 1255, 1258, 1267 and 2137, while the
single cooperative offer covers product 1253. No ordered line has ever had a
cooperative able to serve it.

Resolving the governed seller facts for the one cooperative gives the number
that governs this phase:

| Measurement state | Facts |
|---|---|
| `measured` | **1** — `seller_region_known` (= region 6) |
| `no_observations` | 24 |
| `no_evidence_path` | 8 |

**Exactly one fact in the system carries a number today, and it is a geographic
identifier.** All eight facts with no evidence path are performance or
reputation facts.

---

## 2. The finding

A V1 policy cannot rank on execution performance, acceptance, dispatch speed,
delivery speed, seller fault or customer rating. Not because the work is
unfinished, but because no evidence path exists and none can be improvised:

- the `accepted` / `declined` / `fulfilled` assignment states have **no writer**
  anywhere in the module;
- a fulfilment row names an order, a reservation and a sales point — **never a
  cooperative**;
- the assignment log records when work ARRIVED and nothing else, so no duration
  can be measured between two clocks that both exist;
- the activated order-state map never attributes a failure to `seller` or
  `carrier`, and the operator reason whitelist cannot propose either;
- the store's two review systems rate **products**, and a product rating is not
  a seller rating.

The brief anticipated this and accepted it: *"If trustworthy seller-execution
performance is still unavailable: REFUSE this feature in V1. This is
acceptable."* It is refused.

**Refusing performance does not leave V1 with nothing.** Five fairness signals
are measurable today, because each counts what the PLATFORM did rather than
what a cooperative achieved — and a cooperative can neither game nor be blamed
for those.

---

## 3. The registry

Seventeen features, four hard and thirteen soft.

### Hard — eligibility, structural, already enforced

| Feature | Rests on |
|---|---|
| `cooperative_active` | `ts_cooperative.active` |
| `offer_publishable` | `AvailabilityEligibilityPolicy` (P9) |
| `sellable_quantity_covers_demand` | `sellableByPoint()` (P17-D8.1) |
| `destination_country_supported` | `LocalityFact` (P17-B) |

None rests on a seller fact. A hard constraint reading a behavioural fact would
refuse every cooperative on its first day for having no record — the cold-start
trap in its most damaging form, because it looks like a working rule.

### Soft — admissible

| Feature | Fact | Absence means |
|---|---|---|
| `never_allocated` | `assignments_recorded` | zero |
| `allocation_count_deficit` | `assignments_recorded` | zero |
| `allocated_value_deficit` | `assigned_gmv_ttc` | zero |
| `passed_over_exposure` | `eligible_opportunities_not_assigned` | zero |
| `settled_turnover` | `settled_supply_amount` | zero |
| `same_region_as_customer` | `seller_region_known` | **unknown → abstains** |

`settled_turnover` is admissible and currently **uninformative**: the evidence
path is real and the settlement tables hold zero rows, so it reads zero for
everyone and separates nobody. Admissibility is structural; informativeness is
empirical. They are different questions with different lifetimes, and the gate
deliberately does not conflate them — a gate whose verdict depends on this
morning's orders is not a governance rule.

### Soft — refused for V1

| Feature | Refusing fact |
|---|---|
| `acceptance_rate` | `accepted_assignments` |
| `execution_reliability` | `fulfilled_assignments` |
| `dispatch_speed` | `dispatch_delay` |
| `delivery_speed` | `delivery_delay` |
| `seller_fault_rate` | `seller_attributable_failures` |
| `realised_turnover` | `fulfilled_gmv_ttc` |
| `customer_satisfaction` | `customer_rating` |

They are **registered, not omitted**. A refused feature that is written down
cannot be re-proposed as a fresh idea a month later, and the entry carries the
reason so the next reader inherits the finding rather than the conclusion.

---

## 4. The missing-data policy

Three verdicts, because two force a bad choice on every unmeasured value.

- **absence is a governed ZERO** → read it directly. A cooperative with no
  allocations has zero allocations; the number is small, not missing.
- **absence is UNKNOWN** → the feature **abstains** for that cooperative. It is
  left out of that one comparison, never scored, and — critically —
  **never dropped from the allocation**.
- **no evidence path** → the feature is refused.

Two prohibitions make abstention real rather than a label:
`mayDefaultAMissingValue()` is false with no override anywhere, and
`abstentionExcludesFromCandidacy()` is false, so a missing profile field can
never become a silent commercial exclusion.

See ADR-269 and ADR-270.

---

## 5. The invariants

Twelve, returned as data so a verifier covers a new one the moment it is added.

1. V1 is not operational · 2. never on a request path · 3. never assigns a
seller · 4. has no weights · 5. soft never overrides hard · 6. no unregistered
feature may be read · 7. no measurement is ever defaulted · 8. nobody is
penalised for evidence TWIZA never built a way to collect · 9. tie-breaks are
deterministic · 10. decisions name the features that produced them ·
11. simulation output is never evidence about a real cooperative ·
12. abstention keeps candidacy.

Two deserve their reason spelled out.

**Ties are the normal state, not an edge case.** Every cooperative has an
identical empty record, so the tie-break IS the allocation. A random draw would
make that decision unauditable and unreproducible at exactly the moment it
matters most.

**Simulation is not evidence.** `Simulation\` compares architectures over
synthetic sellers, one of which has a field called `$syntheticRating`. Those
runs answer *what would this architecture do*, never *what does this cooperative
do*, and quoting a simulated metric about a named cooperative would launder an
invented number into the record.

---

## 6. Why there are no weights

There is no `choose()`, no coefficient and no score in this phase, and that is
the deliverable rather than an unfinished state.

A weighted score is the easiest thing here to write and the hardest to withdraw.
Coefficients written as an illustration are quoted back as the design a week
later, and afterwards nobody can tell which numbers were measured and which were
typed to make an example run. `hasWeights()` returns false so that a reader
knows they are absent by decision rather than by oversight, and a diagnostic
fires if any appear in `Domain/Policy` before the owner decision that sets them.

---

## 7. What guards it

Seven checks, wired into the diagnostics suite (798 checks, 0 errors).

| Check | Catches |
|---|---|
| `allocation_policy_invariant_violated` | any declared invariant ceasing to hold |
| `allocation_feature_dangling_source` | a feature naming a fact or source that does not exist |
| `allocation_hard_feature_rests_on_measurement` | eligibility reading behaviour |
| `allocation_hard_feature_could_abstain` | eligibility decided by an unknown |
| `allocation_refused_feature_consumed` | module code reading a feature with no evidence path |
| `allocation_weights_introduced` | coefficients appearing before the owner decision |
| `allocation_policy_became_operational` | V1 quietly switching itself on |

Sources are read with comments stripped, so the paragraph explaining why a
feature is refused is not counted as a use of it (ADR-165). The registry, the
gate, the specification and the scanner itself are exempt by filename, and the
`Simulation\` namespace is exempt because a synthetic seller is entitled to a
synthetic rating.

Twelve mutations were run through the hardened harness. All twelve behaved as
required and the tree was byte-identical afterwards.

---

## 8. A defect found and fixed on the way

`decision_reason_implies_party` reported the new registry as mapping a
cancellation reason onto a responsible party. It was not. The reason code
`other` lives inside the word **an-other**, and the file described stock
"reserved for another customer".

The needle is now word-anchored, proven both ways: restoring the English phrase
now SURVIVES, and a genuine `'other' => 'customer'` mapping is still CAUGHT.
Only the pair proves anything — the first alone is equally consistent with a
check that can no longer fire at all. See ADR-271, which also records the
related case-sensitivity limitation that was deliberately left alone.

---

## 9. What is NOT in this phase

No seller was selected. No order was routed. No assignment was made. No score
was computed. No shadow policy was activated. No schema was added and no
database row was written — verified by before/after fingerprints at closure.

`TS_ALLOCATION_OBSERVATION_MODE` remains `observe`,
`TS_ALLOCATION_SHADOW_POLICIES` remains `0`, and `operationalModes()` remains
empty.
