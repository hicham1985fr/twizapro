# P17-E1 — Solidarity V1: offline fairness simulation

**Status.** Simulation complete. Nothing is activated. The results surface
trade-offs the owner must settle before shadow V1.

**Everything below is SYNTHETIC** except §1 and §12. Production carries one
cooperative, one offer and zero assignments, so there is no observed
allocation behaviour to measure. These worlds make the rule's behaviour
visible; none stands in for evidence about anybody real.

---

## 1. What production could contribute

| | |
|---|---|
| Cooperatives / offers | 1 / 1 |
| **Order-line assignments** | **0** |
| Allocation opportunities / candidates | 5 / 0 |
| Fulfilments / settlements / shadow rows | 0 / 0 / 0 |
| Customer locality resolved (city/province/region) | 4 / 4 / 4 of 5 |
| **Cooperative locality resolved** | **region 1, province 0, city 0** |

No observed opportunity has ever had a candidate. The five recorded demands
are for products 1242, 1255, 1258, 1267 and 2137 while the single offer covers
1253, so nothing can be learned from natural traffic.

**One measured constraint carries into the design:** the seller side resolves
REGION ONLY. The `same_city` and `same_province` rungs are exercisable in
simulation and unreachable in production until cooperative profiles carry
them.

---

## 2. Owner decisions inherited from P17-E0

| | Decision | How it is implemented |
|---|---|---|
| E-A | Allocation-count deficit, exposure-normalised | Stage 2, `EXPECTED_SHORTFALL` |
| E-B | Lexicographic, never a weighted sum | Six stages, no coefficient anywhere |
| E-C | Cold start requires real exposure | Stage 1, threshold on eligible opportunities |
| E-D | Unknown geography abstains | `LocalityLadder::narrow()` keeps every abstainer |
| E-E | Least-recently-allocated, then stable hash | Stage 5, in that order |
| E-F | Settled turnover registered but unused | Absent from the policy; a diagnostic proves it |
| E-G | No new evidence paths in this phase | None built |

---

## 3. The stages

```
0  HARD ELIGIBILITY     sellable quantity covers the line — unknown fails CLOSED
-  DUPLICATE COLLAPSE   one cooperative is one fairness identity
1  COLD START           zero allocations AND exposure ≥ threshold
2  FAIRNESS DEFICIT     expected shortfall, exposure-normalised
3  LOCALITY             city > province > region > known-different; unknown abstains
4  SECONDARY SERVICE    declared lead time, capacity band — both OFF by default
5  TIE BREAK            least recently allocated, then stable hash
```

A stage that separates nobody emits no reason (§19). Stage 4 is off, so it
never appears in a trace.

**Hard eligibility fails closed on an unknown quantity.** Everywhere else an
abstention passes harmlessly; here it cannot, because the customer is the one
who finds out.

---

## 4. The deficit formula (§5)

| Formula | A: 1/2 | B: 5/100 | Prefers |
|---|---|---|---|
| `raw_count` | −1 | −5 | **A** |
| `assignment_rate` | −0.50 | −0.05 | **B** |
| `share_gap` | −0.147 | +0.147 | **B** |
| `expected_shortfall` | −0.882 | +0.882 | **B** |

Raw count would keep feeding a cooperative that already wins half of
everything it is considered for.

**Recommended: `expected_shortfall`** — stated in assignments owed, never
divides by zero, and gives a no-exposure cooperative exactly zero.

**Its measured limit, documented not hidden:** at bootstrap the pool rate is 0
and every deficit is 0, including for a cooperative eligible fifty times and
chosen none. That is why cold start is a separate stage. `share_gap` does
separate those two at bootstrap — returned as owner decision **E3**.

In the running scenarios the three exposure-aware formulas were behaviourally
identical; only raw-versus-normalised changed anything (S19: raw gini 0.20 /
starvation 4, normalised gini 0.40 / starvation 7).

---

## 5. Baselines (§12) — the honest verdict

**S21 — 10 identical sellers, 100 opportunities**

| Policy | Gini | Longest starvation | Repeat rate | Never allocated |
|---|---|---|---|---|
| **V1** | 0 | 9 | 0 | 0 |
| B1 first candidate | 0.900 | 100 | 1.000 | 9 |
| B2 deterministic random | 0.156 | 46 | 0.081 | 0 |
| B3 round robin | 0 | 9 | 0 | 0 |
| B4 lowest count | 0 | 9 | 0 | 0 |
| B5 locality first | 0.140 | 44 | 0.121 | 0 |
| B6 normalised deficit | 0 | 9 | 0 | 0 |

**On a uniform world V1 is metric-for-metric identical to round robin.** It
demonstrates no benefit there, and that is reported rather than dressed up.
Confirmed at scale on S23 (12 sellers, 1 000 opportunities): V1 = B3 = B4 = B6
at gini 0.0027.

V1 is dramatically better than B1 everywhere — and B1 is what happens when
nobody chooses a policy, so "whatever the query returned first" is the real
alternative, not round robin.

**Where V1 differs from round robin** is where cooperatives differ in history
or exposure: S19, S24, S25, S14, S5. In each of those V1 tracks B6 exactly,
which locates the value precisely: it is in the exposure-normalised deficit,
not in the cold-start tier or the locality stage.

**Two warnings about the metrics, both measured (§13).**

1. **Raw Gini penalises exposure-normalised fairness.** In S25 a niche
   cooperative eligible for a quarter of demand receives proportionally fewer
   allocations; V1 scores gini 0.30 against round robin's 0.25 and is the
   *more* correct of the two under E-A.
2. **Lower Gini can mean ignoring an existing injustice.** In S5 a cooperative
   passed over 40 times wins all ten rounds under V1 (gini 0.50) while round
   robin splits evenly (gini 0) by pretending the history never happened.

---

## 6. Cold-start threshold (§6)

Swept at 1, 2, 3, 5 and 10 across S3, S4 and S5. **No threshold changed any
outcome.**

The reason is structural: Stage 1 only separates when *some but not all*
candidates qualify, and in every tested world the fairness stage independently
prefers the same cooperative. Given exposure-normalised fairness, the
cold-start tier is currently **redundant**.

It is kept because E-C asked for it and because it is the only stage that can
express cold start during the bootstrap window where `expected_shortfall`
returns zero for everyone. **Recommended threshold for shadow V1: 1** — the
lowest value that still enforces E-C's distinction, since 0 would admit a
cooperative with no exposure and anything higher was measurably inert.

---

## 7. Stage ordering (§7) — the central trade-off

| Scenario | Ordering | Gini | Longest starvation | Same-city rate |
|---|---|---|---|---|
| S7 local-established vs remote-cold | **fairness-first** | 0.250 | 7 | 0.25 |
| S7 | locality-first | 0.500 | 12 | **1.00** |
| S8 local-cold vs remote-established | **fairness-first** | 0.250 | 7 | 0.75 |
| S8 | locality-first | 0.500 | 12 | **1.00** |
| S10 same-city vs same-region | **fairness-first** | 0 | 1 | 0.50 |
| S10 | locality-first | 0.500 | 10 | **1.00** |
| S21 uniform | either | 0 | 9 | 1.00 |

**Locality-first buys up to +75 points of same-city selection and doubles
inequality**, starving the non-local cooperative for the whole run. Where
everyone is equally local it changes nothing.

A second cost is measured in §10: locality-first also makes withholding your
address decisively profitable.

**Under fairness-first the locality stage rarely fires at all** — after round
one the fairness deficit almost always separates the field before Stage 3 is
reached. Locality is effectively a tie-breaker, not a preference.

---

## 8. Declared lead time (§8)

Off by default. A declaration is a promise, not a measurement, and P17-E0
refused every measured speed fact for want of an evidence path.

With the stage ON, a cooperative declaring 0 days against an honest 7 gained
**nothing** over 20 rounds (10/10): the fairness stage runs first and
alternates regardless. A missing declaration abstains and is never read as
slow — S13 confirms the undeclared cooperative is neither eliminated nor
penalised.

**Recommendation: leave it informational in shadow V1.** It is unverifiable,
gameable in principle, and demonstrably inert in practice, so switching it on
would add an attack surface for no measured benefit.

---

## 9. Sellable capacity (§9)

Hard where eligibility requires it: S11 shows a cooperative with 1 unit never
wins a 5-unit line under any policy, and no fairness claim rescues it.

Beyond eligibility the margin is **banded, not linear** — "covers it once",
"twice over", "more than twice" — so the largest warehouse cannot win every
remaining tie. With the stage ON, a seller holding 1 000 units against one
holding 3 gained nothing (10/10).

**Recommendation: leave capacity margin off.** No service rationale has been
measured, and a linear reward would be concentration wearing a quality label.

---

## 10. Anti-gaming (§26)

| Probe | Result | Verdict |
|---|---|---|
| G1 three duplicate offers vs one | 10 / 10 | **no gain** — collapsed before comparison |
| G2 fresh account, zero exposure | 10 / 10 | **no gain** — E-C blocks the boost |
| G3 lead time 0 declared, stage ON | 10 / 10 | no gain |
| G4 same, stage OFF (default) | 10 / 10 | no gain |
| G5/G6 withheld geography, two sellers | 10 / 10 | invisible at this size |
| **G8 withheld geography, three sellers, fairness-first** | LOCAL 7 · **WITHHOLDS 7** · HONEST-REMOTE 6 | **weak gain (~+17%)** |
| **G9 same three, locality-first** | LOCAL 10 · **WITHHOLDS 10** · HONEST-REMOTE 0 | **decisive gain** |
| G7 stock 1 000× vs 3, capacity ON | 10 / 10 | no gain |

**The one real vulnerability is withholding geography**, and it is the direct
price of owner decision E-D's protection. It is small under the approved
ordering and total under locality-first. No mitigation is proposed here (§26
says not to over-engineer); the honest options for a later phase are to
require a declared region at onboarding, or to rank abstainers between
same-region and known-different — which would breach E-D as written.

---

## 11. Stability (§15)

Asserted for S2, S17, S20 and S21:

- a second run produces **byte-identical** decisions;
- reversing the candidate rows leaves every per-seller metric unchanged;
- the tie-break is order-independent by construction and does not reduce to
  lowest id (50 opportunities produce more than one winner);
- an extra ineligible candidate cannot win (S11);
- the policy **never mutates its input** — ten decisions later the candidates
  are byte-identical, and history advances by producing a new candidate.

---

## 12. Performance (§27)

| Candidates | Per decision |
|---|---|
| 1 | 0.003 ms |
| 10 | 0.008 ms |
| 100 | 0.117 ms |
| 1 000 | 4.976 ms |

Quadratic in the fairness stage, because each candidate's deficit is computed
against the whole pool. Acceptable at realistic sizes and left unoptimised on
purpose: §27 requires that optimisation not change semantics, and hoisting the
pool totals is a change worth making deliberately rather than in passing.

**Fact-loading query count: zero, because no fact loader exists.** P17-E1 is
offline by construction and §22 keeps loading separate from policy. When a
loader is built it must satisfy: one query per opportunity for the candidate
set, one for the cooperative-level counters, and **never one query per
candidate per feature**.

---

## 13. Explainability (§19)

Every decision emits only the reasons that actually decided it:

```
round 1  OPP-1  -> B  ELIGIBLE · FAIRNESS_DEFICIT_HIGHER
```

Stage 4 is off, so `LEAD_TIME_LOWER` and `CAPACITY_MARGIN` never appear. A
stage that separates nobody records `separated: false` in the trace and
contributes no reason — an abstaining feature never invents a contribution.

---

## 14. Diagnostics, tests, mutations

**Ten diagnostics**, source-shaped, wired into the suite (808 checks,
0 errors): request path reaches the policy · policy writes to the database ·
policy touches stock or assignments · policy reads a refused feature · a
deciding class coerces a missing value · the tie-break consults clock or
random · the tie-break is positional · the policy version is missing · offers
are not collapsed · a check is omitted from `runAll()`.

They inspect the laboratory and never enter it — see ADR-274 for why the first
draft was wrong.

**Fifteen tests**, 21 006 assertions total, 0 failures.

**Seventeen mutations, all caught.** Three survived the first pass and each
was a genuine hole: promoting locality above fairness (nothing asserted the
approved ordering), deleting the least-recently-allocated stage (fairness
usually decides first, so no test watched that stage work), and replacing the
CLI guard with `return true` (the suite runs in the CLI, where the honest
answer is also true — that one is proven source-shaped, and the test says so).

---

## 15. Recommended shadow V1 specification

```
policy            solidarity-v1-offline-1
deficit_formula   expected_shortfall
cold_start_threshold        1
locality_before_fairness    false      (fairness first, as approved)
use_lead_time               false
use_capacity_margin         false
tie break         least recently allocated -> sha256(version|opportunity|cooperative)
```

Not activated. `TS_ALLOCATION_SHADOW_POLICIES` remains 0.

---

## 16. Owner decisions returned (§32)

- **E1 — fairness-first vs locality-first.** Recommend **keeping
  fairness-first**. Locality-first buys up to +75 points of same-city
  selection, doubles inequality, starves the non-local cooperative for entire
  runs, and makes withholding geography decisively profitable. Quantified in
  §7 and §10.
- **E2 — cold-start exposure threshold.** Recommend **1**. Every value from 1
  to 10 was measurably inert; 1 is the lowest that still enforces E-C.
- **E3 — deficit formula.** Recommend **`expected_shortfall`**, with one open
  question: it cannot separate no-exposure from passed-over during the
  bootstrap window, where `share_gap` can. Choose whether bootstrap behaviour
  should come from the formula or from the cold-start tier.
- **E4 — declared lead time.** Recommend **no**. Unverifiable and measurably
  inert.
- **E5 — capacity margin beyond eligibility.** Recommend **no**. No measured
  service rationale.
- **E6 — tie-break.** Confirmed as specified; order-independent, not
  seniority, reproducible.
- **E7 — fairness window, lifetime vs rolling.** Recommend **lifetime**,
  measured in §17. A rolling window does not soften the mechanism, it disables
  it: every window tested erased an inherited imbalance completely.
- **E8 — controlled stochasticity.** Not evaluated. B2 shows deterministic
  pseudo-random alone is worse than V1 on every fairness metric, but a small
  stochastic component *inside* V1 was not tested.

**Additional finding for the owner:** on a uniform marketplace V1 is
indistinguishable from round robin. Its value appears only once cooperatives
differ in exposure or history — which is an argument for shipping it, since
that difference is what the marketplace will look like once it has more than
one cooperative, but it is also an honest statement that round robin would do
today's job.

---

## 17. Fairness window: lifetime vs rolling (E7)

The counters the policy reads are rebuilt from the last N rounds; under a
window the seeded history a cooperative arrives with falls outside it, which
is exactly what a window is for.

| Scenario | Window | Gini | Longest starvation | Split |
|---|---|---|---|---|
| S5 passed-over 0/40 vs winner 20/40 | **lifetime** | 0.500 | 10 | 10 / 0 |
| S5 | 100 · 50 · 20 · 10 | 0 | 1 | **5 / 5** |
| S19 A 1/2 vs B 5/100 | **lifetime** | 0.400 | 7 | 1 / 9 |
| S19 | any window | 0 | 1 | **5 / 5** |
| S3 cold vs established | **lifetime** | 0.300 | 6 | 8 / 2 |
| S3 | any window | 0 | 1 | **5 / 5** |
| S23 no inherited imbalance | lifetime · 100 · 50 · 20 | 0.0027 | 11 | even |
| S23 | 10 | 0.0125 | **33** | uneven |

**A rolling window does not soften the fairness mechanism — it switches it
off.** In all three seeded worlds every window from 10 to 100 produced an
identical 5/5 split, meaning the forty occasions on which a cooperative was
eligible and passed over stopped counting.

The usual argument for a window is that a seller should not be punished
forever for a distant past. That argument does not apply here, because the
"punishment" is receiving fewer NEW allocations while somebody else catches
up — which is the mechanism itself, not a penalty attached to it.

And nothing is bought in exchange. Where no imbalance was inherited, any
window of 20 or more is indistinguishable from lifetime, and a window of 10 is
measurably worse: three times the starvation run and five times the Gini,
because a short window is too noisy to see the pattern it is meant to correct.

**Recommendation: lifetime counters for shadow V1.**
