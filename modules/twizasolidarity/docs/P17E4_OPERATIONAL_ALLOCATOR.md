# P17-E4 — The governed operational allocator

**Status: COMPLETE.** The phase that turns *"Solidarity V1 recommends
Cooperative X"* into *"Cooperative X is the authoritative supplier for this
order line"* — once, transactionally, against still-valid facts.

Environment: **DEVELOPMENT — owner confirmed**. ENV-1 waived as a separate
phase by the owner. Everything below was run against that environment, and
the fixtures it used are synthetic and removable.

---

## 1. The two questions

P17-E3 answered *what would the policy choose?* and wrote it to a shadow
ledger that obliged nobody.

P17-E4 answers a different question: **can that choice still be safely
committed now?** A winner chosen from a snapshot is a proposal. Between the
snapshot and the commit the offer can be withdrawn, the cooperative
suspended, the line cancelled, the stock spoken for, or another process can
take the line. Everything in this phase exists because those two questions
are not the same.

## 2. What had to move before anything could be built

`SolidarityV1Policy` lived in `src/Simulation/V1/`, and two things made it
unusable operationally:

- `choose()` called `SimulationGuard::assertAllowed()`, which refuses outside
  the CLI.
- The P17-C firewall forbids anything under `src/` or `controllers/` from
  naming `Simulation\`, with no allowlist, by design.

The wrong fix is a hole in the firewall at exactly the point it matters most.
The right one is that V1 **stops being laboratory code**. It was always the
approved policy; it lived in the laboratory because that is where it was
written.

Eight pure classes — policy, candidate, opportunity, deficit formula, locality
ladder, stable tie-break, feature value, production adapter — moved to
`Domain\Policy\V1`. All eight had zero database access, zero Context and zero
randomness; they were already domain-shaped. The split is **acyclic**: the
laboratory now depends on the domain, never the reverse.

The guard inside `choose()` went, because every caller that drives the policy
offline — `ShadowRunner`, `SimulationRun`, `BaselinePolicy` and both CLIs —
asserts it at its own entry. What was lost is redundancy, not coverage.

**The identity is namespace-independent** — `VERSION` plus a hash of the
parameters — so the frozen fingerprint survived the move byte for byte:

```
solidarity-v1-offline-1/1743361d8a95   (before and after)
```

`SimulationPolicyIntegrityRepository` now polices both directories. Those
checks — the policy writes nothing, reserves nothing, assigns nothing — matter
*more* in `Domain` than they did in `Simulation`, because the classes are now
reachable from a request path.

## 3. Architecture

```
opportunity id
   │
   ├─ gate: kill switch + pilot scope          ← both must be open
   ├─ policy identity == approved fingerprint  ← or nothing is written
   ├─ opportunity row → order + order detail
   ├─ P17-B outcome map: is the order still allocatable?
   ├─ active assignment already? (courtesy check)
   │
   └─ for attempt 1..3:
        ├─ E2 CandidateMaterialiser → governed snapshot   (fresh each attempt)
        ├─ ProductionSnapshotAdapter → V1 candidates
        ├─ SolidarityV1Policy::choose()  → PROPOSED winner
        │
        └─ BEGIN
             ├─ active assignment? (again — this one is part of the decision)
             ├─ scarcity: sellable − already committed ≥ quantity   [FOR UPDATE]
             ├─ assignAsSystem() → re-read line + offer, AssignmentPolicy::mayAssign()
             ├─ create assignment            (unique active_line_key)
             ├─ record decision              (provenance)
             └─ COMMIT      … or ROLLBACK, and record the refusal outside it
```

**The allocator ranks nothing.** The frozen policy ranks, exactly as it does
for shadow. A test asserts the allocator contains no `sort`, `score`, `weight`
or `rank`.

## 4. Reused, not rebuilt

| Need | What already existed |
|---|---|
| Eligibility revalidation | `AssignmentPolicy::mayAssign()` — the same rule a human's assignment goes through |
| Writing the assignment | `OrderLineAssignmentService`, extended with `assignAsSystem()` |
| One active assignment per line | `uq_ts_assignment_active_line` — already in the schema |
| Idempotency | `uq_ts_assignment_fingerprint` — already in the schema |
| Order still valid | `OrderStateOutcomeMap` + `OutcomeFact::isTerminal()` |
| Governed sellable | `CooperativeInventoryRepository::sellableByPoint()` |
| Snapshot | E2 `CandidateMaterialiser` |
| Ranking | E1/E3 `SolidarityV1Policy`, unchanged |

The only new schema is one table (§8). The only new service is the
orchestrator.

## 5. The transaction boundary

The assignment and its provenance commit **together or not at all**. A
decision row naming an assignment that was rolled away would record something
that never happened.

A **refusal** is recorded deliberately *outside* the transaction. A
revalidation that stopped a stale winner, and a race that was lost, are the
evidence that the safety machinery ran; rolling that away with the attempt it
describes would hide the behaviour most worth auditing.

## 6. Concurrency, and where the decision actually happens

Under REPEATABLE READ both processes can pass the `SELECT` that asks whether
the line is held. **The pre-check is a courtesy; the unique index is the
decision.** Two application-level checks exist (before the loop and inside the
transaction) and both are redundant above the index — which is the point.

Measured, two real OS processes released at the same instant:

```
worker A: already_assigned  (assignment 0)
worker B: selected          (assignment 1412)

ACTIVE ASSIGNMENTS = 1     decisions = 2 (1 committed + 1 refusal)
committed decisions (fairness history) = 1
```

And with **every application check bypassed**, inserting a second active row
straight at the table:

```
SQLSTATE[23000] Duplicate entry '6795' for key 'uq_ts_assignment_active_line'
active rows for line 6795: 1
```

## 7. The last unit — a real defect, found by measuring

Two order lines released together against a cooperative holding one unit:
**both committed.** Stock stayed at 1 and no movement was created, so nothing
was physically oversold — but two orders were promised to a seller who can
serve one.

The active-line index cannot help: different lines, so both commits are legal
as far as assignment uniqueness goes.

The cause is that **sellable is not the same as uncommitted**. Allocation
creates no stock movement — fulfilment does — so a cooperative still reads as
holding one unit after it has been assigned a line.

Availability at commit time is now `sellable − active assignments already
promised`, with the cooperative's batch rows locked `FOR UPDATE` first.
Without the lock both transactions read "one free" before either commits and
the subtraction changes nothing. This is not a second reservation system: it
reads the assignment ledger and the governed sellable figure E2 already uses.

Only `twiza_stock` is counted. A `direct_cooperative` line is governed by
capacity, which this phase does not model — see §12.

After the fix: **one committed allocation against one unit.** And with two
cooperatives holding one unit each, both lines commit — to *different*
cooperatives, because the bounded retry rebuilt the snapshot and the policy
found the one that could still serve.

## 8. Provenance — `ts_allocation_decision` (schema 32)

Four allocation tables already existed and none could answer *"which approved
policy made this authoritative, on what evidence, and was anybody passed
over?"*. The assignment row carries no fairness fields by design — it is the
same row whether an employee chose by hand or the allocator did.

Append-only, and it records refusals as well as commits.
`id_ts_order_line_assignment` is UNIQUE and NULL for every non-committed
attempt, so one assignment can never acquire two provenance rows while any
number of failed attempts sit beside it.

A live committed row:

```json
{"outcome":"selected","competitive":1,"coop":978,
 "policy_id":"solidarity-v1-offline-1/1743361d8a95",
 "snapshot_fingerprint":"9ba040bec8958ff4","candidate_count":2,
 "eligible_count":2,"attempt":1,"actor":"system","assignment":1411}
```

Nothing was backfilled. The existing assignments were made by hand, and
writing decision rows for them would claim the policy chose those
cooperatives when it had never run.

## 9. Fairness history cannot be inflated

`OperationalOutcome::isCommitted()` is true for exactly two of fourteen
outcomes. A retry, a failed revalidation, a lost race and a dry run
contribute to nobody's count — proven live: three rolled-back attempts left
three refusal rows and zero committed.

`isCompetitive()` is narrower still. `SINGLE_ELIGIBLE` committed, but nobody
was passed over, so it is not evidence about fairness — the same distinction
the E3 shadow reporter makes.

Automatic assignments carry `created_by_actor_type = 'system'`; manual ones
keep `'employee'`. The allocator never overwrites an active manual
assignment.

## 10. The two locks (§36, §38)

`TS_ALLOCATION_OPERATIONAL_ENABLED` defaults `'0'`, and only an actual `1`
opens it — `'true'`, `'yes'` and `'on'` fail closed, because that is how a
typo turns a switch on.

`TS_ALLOCATION_OPERATIONAL_PILOT` defaults empty, and **an empty scope admits
nobody**. Enabling allocation without naming a scope still allocates nothing.
The first operational activation is therefore never ALL ORDERS.

It is deliberately **not** `ObservationMode`. `operationalModes()` there is
still empty and a test still holds it empty; there is no path that promotes
an observing or shadowing module to an allocating one.

## 11. Bounded retry, and why not candidate #2

When revalidation refuses the winner, the runner-up from the stale ordering
is **not** promoted. The whole snapshot is rebuilt and the same policy runs
again on fresh facts. Taking candidate #2 from a list already proved out of
date would be a second, undeclared policy.

Three attempts, then it stops. Each attempt costs a full fact reload, and a
line that loses three races is contended enough that a human should look at
it rather than a loop grinding against it.

The stale-winner proof is unambiguous. A snapshot was taken while A and B
were eligible, A was withdrawn, and the stale snapshot was handed back:

```
outcome    : single_eligible      ← not "selected"
reasons    : RESULT.NON_COMPETITIVE | STAGE.SOLE_CANDIDATE
attempts   : 2
line held by: 985
```

`SOLE_CANDIDATE` is the tell: the fresh snapshot genuinely re-decided. Had
candidate #2 been promoted from the stale list, the outcome would have
reported a competitive selection.

## 12. Execution modes

`twiza_stock` uses the governed sellable/reservation architecture, with the
scarcity check of §7.

`direct_cooperative` is **not blocked**, but it is not judged against TWIZA
stock either — TWIZA holds none for it. Its governing constraint is declared
capacity over a period, and turning that into an operational "can this
cooperative take one more line this month" requires a commitment ledger that
does not exist yet. **That is the exact missing prerequisite**, and it is
recorded rather than guessed at. `twiza_stock` allocation is not blocked by
its absence.

`NULL` means undeclared and is never inferred. An offer that has not declared
how it would be fulfilled returns `INVALID_EXECUTION_MODE` and assigns
nobody — proven live.

## 13. What this phase does NOT do

- No stock movement. Allocation is not fulfilment (§56). Measured: **0**
  movements created by allocation.
- No settlement. No tax. `ADR-275` stands untouched — the allocator contains
  no tax logic and no allocation decision depends on tax configuration.
- No checkout integration. The seam exists (`hookActionValidateOrder` →
  `AllocationOpportunityObserver`) and is deliberately not wired. E5 owns
  rollout.
- No reservation is created by assignment. Reservations in this architecture
  are cart-scoped and pre-order; the assignment grain is the order line. So
  §31's atomicity requirement is satisfied vacuously on the reservation side
  and substantively by the scarcity check.

## 14. Performance (§66)

| Candidates | E2 snapshot + facts | Adapter | V1 policy | Commit | Total |
|---|---|---|---|---|---|
| 1 | 6.87 ms | 1.49 ms | 0.02 ms | 1.17 ms | **13.40 ms** |
| 10 | 35.03 ms | 3.62 ms | 1.11 ms | 8.91 ms | **48.13 ms** |
| 100 | 313.29 ms | 19.45 ms | 3.45 ms | 70.36 ms | **382.04 ms** |

Cost is dominated by E2 fact loading — 82% at 100 candidates — while the
policy itself is 3.45 ms there. **Enriching the policy is nearly free; adding
facts is not.** This is the same shape E3 measured, and it is the number E5
should care about if allocation ever moves onto a synchronous path.

## 15. Mutation results (§65)

Twenty-five mutations. Twenty-three caught, two survivors, neither meaningful.

| Mutation | Result |
|---|---|
| kill switch always open · gate stops checking it | caught |
| pilot scope admits everybody · pilot gate bypassed | caught |
| every outcome counts as fairness history | caught |
| non-competitive counted as competition | caught |
| everything becomes retryable | caught |
| transaction never opened · commit never issued | caught *(live suite)* |
| rollback suppressed on a throw | caught |
| oversell check removed · stock sufficiency never refuses | caught |
| **batch row lock removed** | caught — **4 of 6 races double-allocated** |
| policy fingerprint check removed · approved fingerprint altered | caught |
| retry bound removed (3 → 5000) | caught |
| share_gap becomes the operational formula | caught |
| locality reordered before fairness | caught |
| cold-start threshold changed · lead time re-enters | caught |
| tie-break nondeterministic · tie-break becomes input order | caught |
| allocator reads the shadow ledger | caught |
| pre-flight active check skipped | **survives** |
| in-transaction active check skipped | **survives** |

**The two survivors are redundant layers, not gaps.** Each is caught by the
other, and both sit above the unique index, which §6 proves sufficient on its
own with every application check bypassed. Removing either causes no double
assignment, no oversell, no loss of atomicity, no loss of authority and no
policy reordering — the five categories §65 names as blocking. They are
recorded here rather than hidden.

Six mutations initially survived because the unit suite runs against stubs
with **no database** and therefore cannot see a transaction at all. That is
what mutation testing is for. `twiza-tools/e4-suite.php` now runs the
transaction path against the real database (25 checks), and
`e4-scarcity-suite.php` runs the scarcity race repeatedly — one race can
serialise by luck, and a single sample cannot answer a question about
interleavings.

## 16. Where the harnesses live

Outside the module, in `../twiza-tools/`:

| Tool | What it proves |
|---|---|
| `e4-fixtures.php` | synthetic cooperatives, offers, stock, orders, opportunities |
| `e4-suite.php` | 25 live checks over the whole transaction path |
| `e4-race.php` | two OS processes, one line |
| `e4-oversell.php` | two lines, one unit |
| `e4-scarcity-suite.php` | that race, repeated |
| `e4-stale.php` | the withdrawn winner |
| `e4-rollback.php` | failure injection after the assignment insert |
| `e4-perf.php` | the §66 breakdown |

They live there because they delete business rows, and four structural guards
correctly objected when the fixture builder sat inside the module. Rather
than widen any of them, the tool moved: **a tool that deletes business rows
is a harness, not module code.**

## 17. Guard changes, and the one exemption

Three guards fired on this work. Two were satisfied without weakening
anything:

- `allocate()` means *stock* allocation in this module, held by a structural
  test for the reservation namespace. The method is now
  `allocateOrderLine()`, which is also simply more accurate — it touches no
  batch.
- The fixture builder moved out of the module, as above.

One narrowing was genuine. Test 701 forbade allocation code from reading the
outcome map, but §33 requires refusing to allocate a cancelled order. The
invariant was never "unreadable" — it was that **an outcome must not become
an input to ranking**, because the day a cancelled order lowers a
cooperative's score, the module is punishing sellers for customers changing
their minds. That is still forbidden everywhere, and the allocator is now
additionally asserted to sort, score and weight nothing.

**Exactly one exemption exists**: `OperationalAllocationService.php` may
reach the assignment layer from inside the allocation namespaces. It is named
by exact filename so a second file cannot acquire it by resemblance, and test
727 asserts that file is the only one that reaches it — adding another means
deleting an assertion that says why it should not.

## 18. Natural calibration

Unchanged and still **INSUFFICIENT**. Everything competitive in this document
is synthetic. Two synthetic cooperatives prove the *engineering* — that the
bridge carries a contested decision correctly — and prove nothing at all
about whether the fairness policy behaves well on real Moroccan demand.

`NATURAL_VALIDATION_PENDING_ONBOARD_1` stands. The E3 mutation survivor
(competitive/non-competitive call-site inversion) also stands, for the same
reason: with one natural cooperative, no natural shadow row has ever selected
anybody, so both counts are 0 whichever way the branch runs.
