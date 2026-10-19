# P17-C — Allocation simulation harness

**Phase.** P17-C. **Date.** 2026-08-13. **Status.** done.
**Module version.** 1.11.0 · **schema** 21 — **neither bumped. No migration.**
**Business data written: none.** No order, no reservation, no fixture row, no
catalogue change, no Pilot 1 change.

**This phase built a laboratory, not an allocator.** Nothing here can choose a
cooperative for a real customer, and a diagnostic and a test each prove it.

---

## 1. What was built

| File | Role |
|---|---|
| `src/Simulation/SimulationGuard.php` | CLI-only guard + the banner every report carries |
| `src/Simulation/Domain/SimulationClock.php` | deterministic time; never the wall clock |
| `src/Simulation/Domain/SimSeller.php` | synthetic seller, history, reliability, **synthetic rating (nullable)** |
| `src/Simulation/Domain/SimOffer.php` | **capacity and stock in two fields that are never summed** |
| `src/Simulation/Domain/SimDemand.php` | one order LINE of synthetic demand |
| `src/Simulation/Domain/SimEligibility.php` | **adapter to the production rule — contains no eligibility logic** |
| `src/Simulation/Domain/AllocationDecision.php` | the explainability record |
| `src/Simulation/Domain/SimulationState.php` | the world, with an exact `copy()` |
| `src/Simulation/Policy/*.php` | the interface + **five experimental policies** |
| `src/Simulation/SimulationEngine.php` | eligibility → serveability → policy → commit |
| `src/Simulation/SimulationMetrics.php` | Jain, Gini, starvation, concentration, locality |
| `src/Simulation/PolicyComparison.php` | the counterfactual: one clone per policy |
| `src/Simulation/ScenarioCatalogue.php` | fixtures + a seeded, reproducible demand generator |
| `cli/allocation-simulation.php` | CLI runner |

**No schema. No version bump. No production hook. No allocation table.**

---

## 2. Architecture

```
                     synthetic demand (one order LINE)
                                  │
   ELIGIBILITY   ── SimEligibility → OfferSupplyEligibility::decide()   ← PRODUCTION RULE
                                  │        excluded candidates keep their reason
   SERVEABILITY  ── SimOffer::canServe()   quantity · capacity XOR stock
                                  │
   POLICY        ── sees survivors ONLY; cannot admit anyone; mutates nothing
                                  │
   COMMIT        ── the ENGINE writes history, once
```

**Eligibility is a filter, not a term.** A policy is never shown an ineligible
seller, so "fairness let an ineligible seller win" is structurally impossible
rather than merely tested for. The engine additionally re-checks the chosen
offer after the policy answers, and counts any discrepancy — which is what makes
*capacity violations = 0* a measurement rather than a hope.

**The eligibility rule is the production one.** `OfferSupplyEligibility::decide()`
is a pure function over eight facts, so the adapter builds the row and the real
class judges it. A test holds the adapter's field list against
`requiredFields()`, so a ninth production fact breaks the simulation instead of
being silently ignored by it. **Mutating the adapter to stop delegating fails 31
assertions.**

---

## 3. Synthetic data

Every entity is unmistakably synthetic: seller ids are `SIM-SELLER-nn`, products
`SIM-PRODUCT-n`, regions `REGION-A…D`. **No integer id is ever reused from a real
table, so a simulated seller cannot be joined to a real cooperative even by
accident.**

**Everything is in memory.** No `Db`, no `_DB_PREFIX_`, no fixture row — so
`FixtureCleaner` was never needed and residue is not merely cleaned but
impossible. A test asserts the simulation names no database construct at all.

**Regions are abstract**, because the architecture review proved real geography
cannot support locality allocation: `ts_geo_province` and `ts_geo_city` are
empty and 580 of 788 customer addresses have `city = "-"`. The simulation
answers *"what happens if locality is preferred"*, never *"who is really
nearest"*. No coordinates, no geocoding, no kilometres.

**Randomness is a seeded LCG** (`1664525, 1013904223, 2^32`), not `mt_rand()`,
which is not guaranteed reproducible across PHP builds. A test asserts no
simulation file names `rand`, `shuffle`, `time` or `date`.

---

## 4. Scenario families — all seventeen

| | Family | Where exercised |
|---|---|---|
| A | single eligible seller | topic 640 (degenerate candidate set) |
| B | **ineligible high-score seller never wins** | **topic 640, all five policies, 40 demands each** |
| C | same-region vs different-region | topic 643 locality on/off |
| D | zero-order seller | topic 643 first-decision assertion |
| E | low vs high historical turnover | topic 644, large runs |
| F | **allocation COUNT ≠ turnover** | topic 644 (count policy vs value policy) |
| G | synthetic rating | `SimSeller::$syntheticRating` **nullable**; every policy runs with it absent |
| H | objective reliability, separate from rating | four distinct ratios; policy D uses completion only |
| I | different lead times | CLI world varies `leadTimeDaysMin/Max` |
| J | different capacities / workload | CLI world; topic 642 |
| K | **physical stock vs made-to-order** | **topic 646, isolated** |
| L | seller becomes ineligible | topic 640 (unverified), 645 (inactive) |
| M | exact tie | topics 643, 646 |
| N | starvation | topic 643 + `starvation` metric |
| O | new entrant after history | CLI newcomer joins ⅓ of the way in |
| P | dominant incumbent | CLI seller 01 opens with 40 allocations |
| Q | capacity saturation | topic 642 + `--scarce` runs |

---

## 5. Policies compared — all EXPERIMENTAL

| Id | Family | Experimental parameters |
|---|---|---|
| **A** `least_served` | fewest allocations in window | `window_days` |
| **B** `value_deficit` | furthest below its share of the pool's value | `window_days`, `use_value` |
| **C** `deficit_round_robin` | credit accrues per appearance, winner pays | `quantum` |
| **D** `lexicographic` | gate → newcomer → locality → deficit → reliability band → workload → tie-break | `reliability_floor`, `reliability_band`, `deficit_bucket`, `window_days`, `locality_enabled` |
| **E** `naive_best_performance` | **CONTROL** — performance only | none |

**No parameter here is owner-approved.** Every report prints them beside the
result, and §8 varies them.

**Policy E is a control, not a candidate.** It exists to make the feedback loop
measurable rather than asserted.

---

## 6. Results — 10 sellers / 500 demands / 3 regions / seed 20260813

| Policy | elig! | cap! | zero% | **Jain opp** | **Jain value** | largest% | local% | maxRun |
|---|---|---|---|---|---|---|---|---|
| A least served | 0 | 0 | 0.0 | **1.0000** | 0.9311 | 10.0 | 38.2 | **1** |
| B value deficit | 0 | 0 | 0.0 | 0.9612 | **0.9998** | 15.9 | 32.8 | 2 |
| C deficit RR | 0 | 0 | 0.0 | 0.9449 | 0.9991 | 17.0 | 36.4 | 2 |
| D lexicographic | 0 | 0 | 0.0 | 0.9792 | 0.9935 | 14.1 | **99.8** | 4 |
| **E control** | 0 | 0 | **70.0** | **0.1794** | 0.1584 | **71.1** | 35.4 | **384** |

## 7. Results — 25 sellers / 2 000 demands / 4 regions

| Policy | elig! | cap! | zero% | Jain opp | Jain value | largest% | local% | maxRun |
|---|---|---|---|---|---|---|---|---|
| A least served | 0 | 0 | 0.0 | **1.0000** | 0.8274 | **4.0** | 25.6 | 1 |
| B value deficit | 0 | 0 | 0.0 | 0.9871 | **1.0000** | 5.6 | 25.4 | 2 |
| C deficit RR | 0 | 0 | 0.0 | 0.9871 | 0.9999 | 5.6 | 25.4 | 2 |
| **D lexicographic** | 0 | 0 | 0.0 | **0.4947** | **0.3044** | 10.9 | **99.4** | 1 |
| **E control** | 0 | 0 | **84.0** | **0.1144** | 0.1106 | 40.0 | 20.0 | **816** |

Scarce supply (scenario Q at scale): every policy converges to Jain opp
**0.8757** with **226 unservable** — supply, not policy, becomes the binding
constraint, and value fairness still separates them (D worst at 0.5229).

**Runtime: 0.29 s for 500 demands × 5 policies; 1.06 s for 2 000 × 5.** No
sampling was needed.

---

## 8. What the results actually show

**1. The feedback loop is real and large.** The performance-only control leaves
**70 % of eligible sellers with nothing** at 10 sellers and **84 %** at 25, with
a single seller taking 40–71 % and a run of **816 consecutive** allocations. It
is not a subtle effect and it does not need a long horizon to appear.

**2. Opportunity fairness and value fairness are different objectives, and
policies trade between them.** Least-served reaches **perfect** opportunity
fairness (1.0000) and the *worst* value fairness of the four (0.8274 at scale).
Value-deficit inverts it (0.9871 / **1.0000**). Neither is "better" — they
answer different questions, and §17 of the brief was right to insist they be
reported separately.

**3. Locality above fairness fragments the pool — measured, not predicted.**
Policy D at 4 regions achieves a **99.4 %** local ratio and its Jain collapses to
**0.4947 / 0.3044**. Sensitivity isolates the cause:

| Lexicographic variant | Jain opp | Jain value | local% | largest% |
|---|---|---|---|---|
| **locality ON** (tier above deficit) | 0.4942 | **0.3044** | **99.4** | 11.1 |
| **locality OFF** (deficit promoted) | 0.4231 | **0.9996** | 23.9 | 26.4 |

With four regions and twenty-five sellers, a locality tier placed *above* the
deficit tier partitions the marketplace into four small marketplaces. Solidarity
then operates **within** a region, not across the country. **That is a
governance choice, not a bug** — and it is exactly the choice Q4 asks the owner
to make, now with a number attached.

**4. The DRR quantum is inert in this regime.** Jain 0.9930 / 1.0000 and maxRun
2 at quanta of 10, 100, 1 000 and 5 000. Because every eligible seller appears in
every round, credit accrues uniformly and the quantum cancels. **Reported as a
negative result**: the parameter would only matter where candidate sets differ
per demand.

**5. Shorter fairness windows were *less* fair here, not more.**

| Window | Jain opp | Jain value |
|---|---|---|
| lifetime | **0.9930** | **1.0000** |
| 90 days | 0.9599 | 0.9990 |
| 30 days | 0.9188 | 0.9725 |

A short window forgets, and forgetting re-advantages whoever was ahead.

**6. At scale, a count-deficit achieved both fairnesses** (1.0000 / 1.0000)
where a value-deficit achieved 0.9930 / 1.0000. **This is a scale artefact and
must not be generalised**: with 2 000 demands over 25 sellers, value averages out
across a rotation. It would not hold where a seller's eligible pool is
systematically higher- or lower-value than its neighbours' — which is precisely
the rug-versus-bracelet case the architecture review raised and which this
fixture does not yet model.

---

## 9. Determinism

Same dataset, same policies, same seed → the **whole decision sequence** is
identical, not merely the totals (topic 641). Policy-local memory is reset per
run, so reusing a policy object changes nothing.

**Determinism is guaranteed redundantly**, and mutation proved it:

| Mutation | Result |
|---|---|
| Remove the policy's final `strcmp` tie-break | **survives** |
| Remove `SimulationState::offersForProduct()`'s candidate ordering | **survives** |
| **Remove both** | **caught (3 failures)** |

PHP 8's sort is stable, so either mechanism alone suffices. **This is defence in
depth working, not a test gap** — a single-mutation methodology cannot catch a
redundantly guaranteed invariant, and the honest response is the double mutation
above rather than deleting one guarantee so the other becomes "testable".

---

## 10. Explainability

Every decision carries run id, demand id, policy id, **policy version**,
parameters, **simulation** timestamp, the eligibility policy version, the full
candidate set, **every exclusion with its own reason**, the selection reason and
the tie-break. A decision with no winner explains that too.

```
SIM-DEMAND-000003 → SIM-SELLER-04, by D_lexicographic@SIM_LEXICOGRAPHIC_SOLIDARITY_V1:
  tiers(newcomer=0, locality=1, deficit_bucket=-9, reliability_band=-8, workload=0)
```

```
SIM-DEMAND-000001 → SIM-SELLER-01, by D_lexicographic@SIM_LEXICOGRAPHIC_SOLIDARITY_V1: tiers(...)
  — excluded: SIM-SELLER-02=cooperative_not_verified, SIM-SELLER-03=offer_not_approved
```

The exclusion reasons are the **production** vocabulary, because the production
rule produced them. No score is stored without the facts behind it.

---

## 11. Evidence

**Tests — 12 001 assertions / 0**, up 132. Nine new topics' worth of behaviour
across 638–646: isolation from production, eligibility delegation, ineligible
never wins, determinism, policy isolation, capacity and the ADR-091 wall, cold
start, starvation, locality, ties, opportunity-vs-value fairness, explainability,
and the three invariants mutation proved uncovered.

**Lint — 292 module PHP files clean.**

**Diagnostics — 647 checks / 3 problems**, the same three warnings as preflight.
One added: `simulation_reachable_from_production` (**ERROR**, returns 0).

**Mutations — 15 injected, 13 caught, 287 files byte-identical.**

| # | Mutation | Result |
|---|---|---|
| M1 | ineligible seller allowed to win | caught (18) |
| M2 | capacity/stock check removed | caught (3) |
| M3 | made-to-order capacity merged with stock | **survived first pass** → caught (3) |
| M4 | locality fact silently removed | caught (2) |
| M5 | newcomer tier removed | **survived first pass** → caught (2) |
| M6 | fairness history not updated | caught (7) |
| M7 | policies share one state | caught (11) |
| M8 | tie-break neutralised | **survives — redundantly guaranteed, §9** |
| M9 | exclusions dropped from the record | caught (11) |
| M10 | policy version missing | caught (3) |
| M11 | simulation uses the wall clock | caught (3) |
| M12 | metrics miscount zero-opportunity sellers | caught (2) |
| M13 | adapter stops delegating to the canonical rule | caught (**31**) |
| M14 | candidate ordering made arbitrary | survives alone |
| M15 | **both determinism guarantees removed** | **caught (3)** |

**Three mutations survived the first pass**, and each exposed a fixture that
could not tell two branches apart: every made-to-order offer had zero stock, so
merging the two fields changed nothing; the newcomer also held the largest
deficit, so deleting the newcomer tier changed no outcome; and the tie test used
a policy without a `usort`. **Topic 646 was written for exactly those three**,
isolating each so that only the invariant under test can produce the answer.

---

## 12. Limitations — stated, not buried

1. **One product, one category.** Cross-category fairness — the rug-versus-
   bracelet case — is *modelled in the domain* but not yet exercised by a
   fixture. Finding 6 above is a scale artefact until it is.
2. **Rating is synthetic and nullable**, because no rating data exists anywhere
   on the installation. It is labelled *SYNTHETIC FUTURE FACTOR — NOT CURRENTLY
   MEASURABLE* and every policy runs with it absent.
3. **Reliability is synthetic.** Real reliability needs the order↔seller link,
   which does not exist.
4. **Regions are abstract.** Real geography cannot support this tier yet.
5. **Outcomes are not modelled.** A demand allocated is a demand served; there
   is no acceptance, rejection, cancellation or return, so `completedCount` is
   never advanced by the engine. The **~59 % of real orders that never confirm**
   are not represented, and no policy is yet penalised for allocating to a seller
   that would have failed.
6. **No capacity replenishment over time.** Capacity is a single pool per run,
   not a per-period budget.
7. **Demand is uncorrelated with seller** — no product specialisation, so every
   seller is eligible for everything. Real pools will be narrower and less fair
   by construction.
8. **No lead-time consequence.** Lead time is carried and varied, but nothing
   scores it, because ADR-092b says it is not a delivery promise and nobody has
   said what it *is* for allocation.

---

## 13. Owner decisions, now with evidence

| Q | Question | Evidence from this phase | Recommended default **for the next experiment** |
|---|---|---|---|
| **Q3** | Fairness unit — opportunity or economic value? | They diverge: A reaches 1.0000 opportunity / 0.8274 value; B reaches 0.9871 / 1.0000. **No policy maximised both** except by a scale artefact | Measure and report **both**; do not collapse them into one score |
| **Q4** | How local is "local"? | Locality above deficit gives **99.4 %** local and Jain value **0.3044**; below it gives 23.9 % and **0.9996** | Treat locality as a **tier below the deficit**, or as a tie-break, and re-measure |
| **Q5** | Newcomer guarantee | All three fairness policies gave the newcomer the **first** opportunity; the control gave it **none in 30** | Keep an explicit newcomer tier; size it once real pools exist |
| **Q7** | Which outcomes count against a seller? | Not yet answerable — outcomes are not modelled (limitation 5) | Model acceptance and failure **before** any reliability weighting is chosen |
| — | Should performance drive allocation? | The control starves **70–84 %** of eligible sellers | Reliability as **gate + bounded band only** — never a multiplier |

**No policy is recommended for production.** The owner has approved no
trade-off, and §19 of the brief forbids naming a winner without one.

---

## 14. Safety

| Invariant | State |
|---|---|
| Production business data | **unchanged** — eleven fingerprints identical |
| Orders / reservations / fulfilments | **none created** — still 0 rows |
| Pilot 1 | offer #289, batch #677, ledger +3, membership — **unchanged** |
| `stock_available` | **unchanged** |
| Catalogue, tax, `quickorder` | **untouched** |
| Fixture residue | **none possible** — nothing is written |
| Schema / version | **21 / 1.11.0**, not bumped |
| `_PS_MODE_DEV_` | **false** throughout |
| Simulation reachable from production | **0**, by test **and** diagnostic |

---

## 15. Recommended next phase

**P17-B — the allocation opportunity record, in `observe` mode.**

This phase can compare policies on synthetic demand. It cannot say what any of
them would have done on **real** demand, because nothing records which sellers
were eligible for a real order. Limitations 1, 5 and 7 all reduce to the same
missing artefact, and it is the same one the architecture review identified.

P17-B writes an append-only record of candidates, exclusions and the
*would-have-been* choice, controlling nothing — and it turns every limitation
above into a measurement. **Not started.**
