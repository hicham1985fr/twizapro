# P17-D2 — Assignment-time snapshot capture

**Status:** accepted
**Snapshot contract:** `p17d2-assignment-terms-snapshot-1.0.0`
**Schema:** 27 → **28** · **Module:** 1.17.0 → **1.18.0**

---

## 1. What this phase closes

P17-D1 refused two facts:

- `capacity_at_assignment`
- `lead_time_at_assignment`

because the only values available were the offer's terms **today**, and applying
those to past work is rewriting history rather than measuring it. This phase
captures those terms at the instant the decision is made, so both facts become
measurable without inventing a past.

**It is not an allocator phase.** No score, no rank, no recommendation, no
automatic selection. The snapshot is evidence.

---

## 2. The assignment write path, as measured

```
POST (admin)
 └─ AdminTsOrderOutcomesController::processAssignment()
     └─ AssignmentWriteRequest::handle()      POST-only · permission · employee
        │                                     cooperative DERIVED from the offer
        └─ OrderLineAssignmentService::assign()
            ├─ line()    → order_detail
            ├─ offer()   → ts_cooperative_product_offer ⋈ ts_cooperative ⋈ product
            │             ◄── THE ONE OFFER READ
            ├─ AssignmentPolicy::mayAssign($offer, …)
            │   └─ OfferSupplyEligibility::isEligible($offer)   ← canonical
            └─ write($line, $offer, …)
                └─ OrderLineAssignmentRepository::create()
                    └─ AssignmentTermsSnapshot::observe($offer)
```

| Question | Answer |
|---|---|
| Where is the offer loaded? | `OrderLineAssignmentService::offer()`, **once per decision** |
| When is eligibility confirmed? | `AssignmentPolicy::mayAssign()`, on that same array |
| When is the assignment inserted? | `create()`, from that same array |
| Which offer fields were already copied? | `purchase_price`, `currency_iso`, `default_supply_mode` |
| Which are added here? | capacity quantity + period, preparation days min + max |
| Can the offer change afterwards? | **Yes** — freely, including becoming inactive or being deleted |
| Can an assignment be released/superseded? | Yes; the row is kept and only `assignment_status`, `active_line_key` and audit columns change |

---

## 3. Capacity semantics

```
SOURCE:                    ts_cooperative_product_offer.production_capacity_quantity
                           ts_cooperative_product_offer.production_capacity_period
SEMANTICS:                 a declared production rate — quantity PER period
UNIT:                      units per day | week | month (CapacityPeriod)
NULL semantics:            not declared. Never "none"
ZERO semantics:            a declared zero. The column is nullable, so 0 was CHOSEN
eligibility use:           NONE — see below
mutability:                fully mutable at any time by BO edit or vendor revision
assignment-time available: yes, in the one offer read
```

**Capacity does not participate in eligibility.**
`OfferSupplyEligibility::requiredFields()` names eight fields — offer active /
status / eligibility status, cooperative active / status / verification status,
product found / active — and capacity is not among them. `AssignmentPolicy`
constrains on **line quantity**, never on offer capacity.

So the snapshot is not "the value the rule used". It is **the value the
cooperative had declared, and that the operator was shown, at the moment of
choosing** — which is exactly what makes a later "what did they say they could
do?" answerable.

The period travels with the quantity because *50* is not a capacity. This
store's one production offer carries `period = month` against `quantity = NULL`,
so the two genuinely vary apart.

---

## 4. Lead-time semantics

```
SOURCE:                    preparation_days_min / preparation_days_max
SEMANTICS:                 a declared preparation RANGE, in days
UNIT:                      days (kept as days — no conversion)
NULL semantics:            impossible at source: both are NOT NULL
ZERO semantics:            AMBIGUOUS — see below
eligibility use:           NONE. Informational, shown in the candidate list
mutability:                fully mutable
assignment-time available: yes, in the one offer read
```

**The zero that cannot be trusted.** Both columns are `NOT NULL DEFAULT 0`, so a
cooperative that never filled the form in is **indistinguishable** from one that
genuinely prepares same-day.

The snapshot records 0 faithfully — it is what the source said and what the
operator saw. `AssignmentTermsSnapshot::isTrustworthyLeadTime()` refuses to read
`0–0` as a measured same-day capability, so the fact layer reports it as
unmeasured. Recorded, not believed.

---

## 5. The snapshot contract

Four columns, and no more. Each answers a question that becomes impossible
without it:

| Column | Without it |
|---|---|
| `capacity_quantity_snapshot` | "how much had they said they could make?" — unanswerable |
| `capacity_period_snapshot` | the quantity has no unit and means nothing |
| `preparation_days_min_snapshot` | the range has no floor |
| `preparation_days_max_snapshot` | the range has no ceiling |

**Deliberately NOT added:** `minimum_quantity` / `maximum_quantity`. Neither
participates in eligibility or in `mayAssign()`, and no fact needs them. §7 says
if there is no good answer, do not add it.

**Not duplicated:** `purchase_price`, `currency_iso`, `default_supply_mode` are
already captured immutably by P17-D0 and are reused as they are.

---

## 6. Storage decision — columns, not a table (ADR-252)

An assignment row **already is one decision**: append-only, superseded rather
than edited, and already carrying three snapshot columns of exactly this kind.
The terms belong to that decision and can never outlive it.

A separate table would have added an orphan class to manage, a second write to
keep atomic, and a join to every read — for nothing.

Columns also give **true atomicity for free**: the insert is a single statement,
so a partial assignment-without-snapshot cannot exist.

---

## 7. Atomicity — structural, not transactional

`assign()` reads the offer **exactly once**. That array is what
`AssignmentPolicy::mayAssign()` judges, and it is the same array handed to
`write()` and observed by `AssignmentTermsSnapshot`.

There is **no second offer query** between the decision and the record, so the
values persisted cannot differ from the values the assignment was made under.
The time-of-check/time-of-use gap has nowhere to open.

Asserted behaviourally (test 747) and mutation-tested (mutation 1).

---

## 8. Immutability

No `UPDATE` anywhere touches a snapshot column. Supersession
(`markSuperseded`) and release (`markCancelled`) touch only
`assignment_status`, `active_line_key`, `superseded_at`,
`superseded_by_actor_id` and `updated_at`.

Proven live: assignment A captured 10/week and 3–5 days; the offer was then
changed to 4/day and 7–9 days; A still reads 10/week and 3–5, and a new
assignment B from the same offer reads 4/day and 7–9. After supersession, A
**keeps its own evidence** and B carries newly observed evidence.

The snapshots are also **not part of the fingerprint**: two assignments of the
same line to the same cooperative at the same quantity are the same decision
whether or not the cooperative edited its capacity in between. Including them
would let a catalogue edit manufacture a duplicate (mutation 21).

---

## 9. Historical assignments

**Measured, not assumed: `ts_order_line_assignment` held 0 rows before this
phase and holds 0 now.** There is no historical population, so nothing was
backfilled and no backfill code exists.

An assignment with no snapshot reads **unknown**, permanently. The offer's terms
today are not evidence of what a past assignment was made under, and the BO
panel says so rather than showing them.

---

## 10. Zero versus unknown

| Situation | Stored | Reported |
|---|---|---|
| capacity declared as 12/week | `12`, `week` | measured |
| capacity declared as 0/week | `0`, `week` | measured — a declared zero |
| capacity not declared | `NULL`, period kept | **unmeasured** |
| quantity declared, period absent | `12`, `NULL` | **unmeasured** — no unit |
| lead time 3–5 | `3`, `5` | measured |
| lead time 0–0 | `0`, `0` | **unmeasured** — the column defaults to 0 |
| assignment predates schema 28 | all `NULL` | **unmeasured** |

Every column is `NULL DEFAULT NULL`, and the migration **verifies** that after
running. A default of 0 would have turned every unobserved assignment into a
measured capacity of none.

---

## 11. P17-D1 integration

Both facts moved from **refused** to **implemented** — catalogue now 27
implemented / 11 refused.

Both stay at **ASSIGNMENT grain** and are served by
`SellerFactService::assignmentFacts()`. `factsForCooperative()` now excludes
assignment-grain facts entirely, because rolling one up would mean averaging it,
and *an average of declared capacities is a number nobody ever declared*.

The reader takes them **from the assignment row and never joins the offer** —
guarded by `assignment_snapshot_reads_current_offer`.

---

## 12. Diagnostics

Six new checks (743 total, 0 errors):

`assignment_snapshot_rewritten` · `assignment_snapshot_from_request` ·
`assignment_snapshot_reads_current_offer` · `assignment_capacity_recomputed` ·
`assignment_snapshot_missing_after_activation` ·
`assignment_snapshot_lead_time_incoherent`

**The activation check requires only lead time, and only since schema 28.**
Capacity is not required: its source column is nullable and this store's only
offer leaves it empty, so demanding it would be a warning that can never reach
zero — which is how a diagnostics screen teaches operators to ignore it. The
boundary is the recorded `applied_at` of schema 28, which is reproducible.

All three new source scans first reported innocent files and were narrowed to
what they actually guard (see ADR-253).

---

## 13. Limitations

1. **A source lead time of `0–0` is unusable.** The columns are `NOT NULL
   DEFAULT 0`, so blank and same-day are indistinguishable at source. Fixing it
   means making the offer columns nullable — an offer-model change this phase
   did not take.
2. **Capacity is declared, never verified.** It is what the cooperative said,
   not what it can do. Nothing here measures actual throughput.
3. **Capacity plays no part in eligibility**, so the snapshot is not evidence of
   a constraint that was applied — only of a term that was displayed.
4. **The authenticated BO smoke test is deferred** — see the closure report.
5. **The two actor guards are redundant.** The boundary and the service each
   refuse an unauthenticated actor, so mutating either alone survives; the rule
   holds and is proven behaviourally, but neither guard is independently
   observable. A simultaneous two-file mutation was deliberately not
   hand-rolled.

---

## 14. Implications for future seller reliability

- **Declared capability is now historical fact.** A later phase can ask "did
  this cooperative accept work beyond what it had declared?" truthfully.
- **It is still not performance.** Declared capacity and actual fulfilment are
  different things, and the fulfilment side remains unevidenced: no fulfilment
  row names a cooperative (P17-D1 §5).
- **The pattern generalises.** Any offer term that matters historically can now
  follow the same route: observed in the one decision read, stored nullable
  beside the decision, read only from there.

---

## 15. Related

- [P17D1_SELLER_PERFORMANCE_FACTS.md](P17D1_SELLER_PERFORMANCE_FACTS.md)
- [P17D0_SELLER_ASSIGNMENT_FOUNDATION.md](P17D0_SELLER_ASSIGNMENT_FOUNDATION.md)
- [P4_COOPERATIVE_PRODUCT_OFFERS.md](P4_COOPERATIVE_PRODUCT_OFFERS.md)
- [P4_CAPACITY_AND_PREPARATION.md](P4_CAPACITY_AND_PREPARATION.md)
