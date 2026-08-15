# P17-D2 — Assignment-time snapshot capture

**Status:** accepted
**Contract version:** `p17d2-assignment-terms-snapshot-1.0.0`
**Schema:** 27 → **28** · **Module:** 1.17.0 → **1.18.0**

---

## 1. What this phase produces

Evidence, not a decision engine. Four immutable columns recording what a
cooperative's offer declared **at the instant an order line was assigned to
it**, so that a later question about capacity or lead time can be answered
truthfully rather than from the offer as it stands today.

No scoring, no ranking, no recommendation, no automatic selection, no change to
candidate ordering, and no use of a snapshot to influence an assignment.

---

## 2. The assignment write path, as measured

```
POST  →  AdminTsOrderOutcomesController::processAssignment()
      →  AssignmentWriteRequest::handle()        POST-only, permission, session employee
      →  OrderLineAssignmentService::assign()
           ├─ line()    reads order_detail
           ├─ offer()   ← THE ONE OFFER READ
           ├─ AssignmentPolicy::mayAssign($offer, …)
           │     └─ OfferSupplyEligibility::isEligible($offer)   ← canonical authority
           └─ write($line, $offer, …)
                └─ OrderLineAssignmentRepository::create()  ← INSERT
```

| Question | Answer |
|---|---|
| Where is the offer loaded? | `OrderLineAssignmentService::offer()`, once per decision |
| When is eligibility confirmed? | Inside `mayAssign()`, on that same array |
| When is the assignment inserted? | `create()`, from that same array |
| Which offer fields already existed? | `purchase_price`, `currency_iso`, `default_supply_mode` |
| Which are added here? | capacity quantity + period, preparation days min + max |
| Can the offer change later? | **Yes** — freely, through the offer admin screen |
| Can the offer disappear? | **Yes** — it can be deactivated or deleted |
| Is supersession destructive? | **No** — it touches status, active key and audit columns only |

---

## 3. Capacity semantics

| | |
|---|---|
| **SOURCE** | `ts_cooperative_product_offer.production_capacity_quantity` + `production_capacity_period` |
| **SEMANTICS** | A declared production rate: *quantity per period*. Both halves or nothing. |
| **UNIT** | Units per `day` / `week` / `month` (`CapacityPeriod`) |
| **NULL** | Quantity is **nullable** — and is NULL on this store's only production offer, which nonetheless declares a period of `month` |
| **ZERO** | A real declaration. The column is nullable, so 0 was chosen rather than left blank |
| **ELIGIBILITY USE** | **NONE.** `OfferSupplyEligibility::requiredFields()` names eight fields and capacity is not among them |
| **MUTABILITY** | Freely editable after assignment |
| **AT ASSIGNMENT** | Available — added to the single offer read |

**Capacity does not constrain an assignment.** It is a declared term shown to
the operator in the candidate list. The snapshot therefore preserves *what the
cooperative had claimed and what the operator was shown*, not a limit that was
enforced. Saying otherwise would overstate the evidence.

---

## 4. Lead-time semantics

| | |
|---|---|
| **SOURCE** | `preparation_days_min` and `preparation_days_max` |
| **SEMANTICS** | A declared preparation **range** — the model has no scalar |
| **UNIT** | Days, kept as days; nothing is converted |
| **NULL** | **Not possible at source**: both are `NOT NULL DEFAULT 0` |
| **ZERO** | **Ambiguous.** 0 is the column default, so an unfilled form is indistinguishable from a genuine same-day promise |
| **ELIGIBILITY USE** | **NONE** |
| **MUTABILITY** | Freely editable after assignment |
| **AT ASSIGNMENT** | Available |

The snapshot records 0 faithfully, because 0 is what the source said.
`isTrustworthyLeadTime()` refuses to read **0–0** as a measured same-day
capability — recorded, but never published as a capability.

---

## 5. The snapshot contract

Four columns, and no more. Each answers a question that becomes unanswerable
without it:

| Column | Without it |
|---|---|
| `capacity_quantity_snapshot` | "How much had they claimed they could make?" — unanswerable |
| `capacity_period_snapshot` | The quantity has no unit; 50/day and 50/month collapse |
| `preparation_days_min_snapshot` | The range has no floor |
| `preparation_days_max_snapshot` | The range has no ceiling; a range becomes a promise |

**Not added:** `minimum_quantity` / `maximum_quantity`. Neither participates in
eligibility or in `mayAssign()`, and no fact needs them. **Not duplicated:**
price, currency and supply mode, which P17-D0 already snapshots correctly.

---

## 6. Storage: columns, not a table (ADR-252)

An assignment row already **is** one decision — append-only, superseded rather
than edited, and already carrying three snapshot columns of exactly this kind.

A separate table would have added an orphan class, a second write to keep
atomic, and a join to every read, to store facts belonging to precisely one row
that can never outlive it. Columns also give **true atomicity for free**: the
assignment and its evidence are one INSERT, so no partial state can exist.

---

## 7. Atomicity

The property is **structural**, not transactional, and it was almost already
there: `assign()` reads the offer **once**, and that same PHP array is what
`mayAssign()` judges and what `create()` writes from. There is no second query
between the decision and the record, so the persisted values cannot differ from
the values the assignment was made under — the time-of-check/time-of-use gap
has nowhere to open.

Proven by test 747 (`assign()` contains exactly one `$this->offer(` call and
passes that row to `write()`) and by the live verifier.

---

## 8. Immutability

No `UPDATE` anywhere touches a snapshot column — asserted by test 746 and by
the `assignment_snapshot_rewritten` diagnostic. Supersession sets status,
`active_line_key`, `superseded_at` and `superseded_by_actor_id`, and nothing
else.

**Proven live:** an assignment captured 10/week and 3–5 days; the offer was then
changed to 4/day and 7–9 days; the original still reads 10/week and 3–5, a new
assignment reads 4/day and 7–9, and after supersession each keeps its own.

---

## 9. Historical assignments

`ts_order_line_assignment` held **0 rows** at the start of this phase and holds
0 now. There is no historical population to backfill and none was invented.

Any assignment predating schema 28 would read NULL forever. Current offer values
are not historical evidence.

---

## 10. Zero vs unknown

- Absent, empty or negative → **NULL** (not observed).
- A declared 0 capacity → **0** (a real declaration).
- A 0–0 lead time → stored as 0–0, **not published** as a capability.
- No `?? 0` and no `COALESCE(…, 0)` on any snapshot path.
- The migration **verifies after running** that all four columns are nullable
  with no default, and fails loudly otherwise.

---

## 11. P17-D1 integration

`capacity_at_assignment` and `lead_time_at_assignment` move from **refused** to
**implemented** — at **assignment grain**, served by
`SellerFactService::assignmentFacts()`.

`factsForCooperative()` now **excludes assignment-grain facts entirely**: an
average of declared capacities is a number nobody ever declared. That is the
P17-D1 grain rule finally applied to itself. The catalogue is 38 facts, now 27
implemented and 11 refused.

The reader takes both facts from the assignment row and **never joins the
offer**, enforced by `assignment_snapshot_reads_current_offer`.

---

## 12. Diagnostics added (6)

`assignment_snapshot_rewritten` · `assignment_snapshot_from_request` ·
`assignment_snapshot_reads_current_offer` · `assignment_capacity_recomputed` ·
`assignment_snapshot_missing_after_activation` ·
`assignment_snapshot_lead_time_incoherent`

The activation check requires **only lead time**, and only for assignments
recorded since schema 28's `applied_at`. Capacity is not required: its source
column is nullable and this store's only offer leaves it empty, so demanding it
would be a warning that can never reach zero.

Three of these first reported innocent files and were narrowed rather than left
to cry wolf — the offer admin screen, the `id_ts_cooperative_product_offer`
column whose name contains the offer table's, and the P17-C simulation domain.

---

## 13. Limitations

1. **Capacity and lead time are declarations, not enforced limits.** Neither
   participates in eligibility. The snapshot proves what was claimed and shown,
   not what was verified.
2. **A source lead time of 0–0 is ambiguous** and always will be, until the
   offer schema can distinguish "unset" from "same day".
3. **Two mutations survive** — see the closure report; one is redundant, one is
   genuinely uncovered.
4. **No authenticated BO smoke test**: no natural order line has an eligible
   production offer.

---

## 14. Related

- [P17D0_SELLER_ASSIGNMENT_FOUNDATION.md](P17D0_SELLER_ASSIGNMENT_FOUNDATION.md)
- [P17D1_SELLER_PERFORMANCE_FACTS.md](P17D1_SELLER_PERFORMANCE_FACTS.md)
