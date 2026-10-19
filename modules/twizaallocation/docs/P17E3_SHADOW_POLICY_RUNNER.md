# P17-E3 — Shadow policy runner & natural observation

**Status: COMPLETE — technically shadow-ready, not yet naturally calibrated.**

Answers one question about real opportunities: *if Solidarity V1 had been
allowed to decide this, what would it have done, and why?* — without changing
what actually happened.

---

## 1. What already existed

Almost all the persistence. **No migration was needed.**

| Need | Existing | Verdict |
|---|---|---|
| shadow storage | `ts_allocation_shadow` | reused |
| idempotency | **UNIQUE `(opportunity, policy_id)`** | reused — the schema's, not a race |
| writer | `AllocationOpportunityRepository::addShadow()` | reused |
| shadow gate | `TS_ALLOCATION_SHADOW_POLICIES` | untouched, still `0` |

`addShadow()` uses `Db::insert()` inside a try/catch, so a duplicate hits the
unique key and returns 0 — a no-op, not an error. Retrying cannot distort the
record.

## 2. Activation model

**`TS_ALLOCATION_SHADOW_POLICIES` gates AUTOMATIC shadow evaluation from the
observation hook. E3 adds no hook, so it stays at `0`** and continues to mean
exactly what it says: nothing evaluates shadow on its own.

A replay is a deliberate operator action, gated by a deliberate operator flag —
`--write` on a CLI-only command. Creating a second configuration switch meaning
the same thing was the alternative, and §5 rules it out.

## 3. Architecture

```
ts_allocation_opportunity
   ↓ CandidateMaterialiser (E2, read-only)
OpportunityInput  ── namespace-neutral, production-safe
   ↓ ProductionSnapshotAdapter  ← lives in the LABORATORY (ADR-278)
AllocationCandidate[] + AllocationOpportunity
   ↓ SolidarityV1Policy (pure — no DB, clock or randomness)
ShadowRunner result
   ↓ cli/shadow-v1.php --write
ts_allocation_shadow
```

The runner **does not persist**. It computes and returns; the CLI decides
whether to record. That is what makes `--dry-run` honest rather than a flag
somebody has to remember to check.

**What absence means is read from `SellerFactCatalogue`**, not listed in the
adapter: `no allocations` is a governed zero, an unrecorded region is not
region zero. A hard-coded list would be a second opinion competing with the
phase that measured it.

## 4. Three outcomes

| Outcome | Meaning |
|---|---|
| `no_eligible_candidate` | nobody could serve it — not an error, not a fabricated seller |
| `single_eligible` | exactly one candidate, recorded **NON-COMPETITIVE** |
| `would_select` | two or more competed and the policy chose |
| `shadow_failed` | classified, isolated, never thrown to the caller |

`single_eligible` is deliberately not reported as a fairness outcome. Claiming
the stages chose when there was nothing to choose between would overstate the
evidence.

## 5. Provenance

Every row carries the **approved fingerprint**
`solidarity-v1-offline-1/1743361d8a95`, the policy version, its parameters, and
a **snapshot fingerprint** — sha256 over the E2 snapshot's canonical array
(candidates sorted by cooperative, offer ids sorted and deduplicated). Same
facts → same fingerprint, whatever order SQL returned them in. Nothing volatile
is included.

The CLI **refuses to run** if the policy identity has drifted: a shadow row is
worthless unless it can later be proved to have come from the approved set.

## 6. Natural replay — the seven opportunities

**7 evaluated · 7 `no_eligible_candidate` · 0 competitive.** Second run wrote
**0** rows.

| | before | after |
|---|---|---|
| `ts_allocation_shadow` | 0 | **7** ← the only authorised change |
| orders · opportunities · candidates | 1635 · 7 · 0 | unchanged |
| assignments · stock · shipments · settlements | 0 · 1 · 0 · 0 | unchanged |

**What this proves:** observation → E2 → policy → persistence works end to end;
no fallback is fabricated; reason traces survive; idempotency holds.

**What it does not prove:** fairness ordering, the locality trade-off,
starvation behaviour or cold-start competition. **Zero competitive decisions
have ever occurred.**

## 7. Two defects found by verification

**PHP's `+` array union keeps the LEFT operand's key.** `$base + ['selected' =>
$winner]` silently discarded every winner, and would have written `NULL` into
every competitive shadow row. Caught by running it, not by reading it.

**`cli/allocation-shadow.php` calls `$repo->recordShadow()` — a method that was
never defined.** Only `addShadow()` exists. Its write path has never executed,
which is also why the table held zero rows. A new diagnostic
(`cli_calls_missing_repository_method`) now catches that class of latent fatal.
The P17-B/C CLI is left as-is: fixing it would make five simulation policies
write shadow rows, and §41 forbids confusing baseline simulation with
production shadow.

## 8. Failure isolation

Every path returns a result; none throws to the caller. The error **class** is
recorded, the **message is not** — a message can carry customer data a shadow
row has no business holding, and a test asserts an injected email does not
reach the trace.

## 9. Limitations

1. **No natural competitive evidence.** One cooperative; every natural
   opportunity yields zero candidates. N is proven synthetically only.
2. **Bounded sequential reads**, inherited from E2 — not a transaction. Adequate
   for shadow; **E4 must revisit before operational allocation.**
3. **No live hook.** Shadow runs only when invoked. Adding one is E4's decision.

## 10. Observation metrics (brief §22)

`ShadowObservationRepository::metrics()` reports over `ts_allocation_shadow`
**without changing policy**: it holds no threshold, no weight and no ordering.
It contains no `INSERT`, `UPDATE`, `DELETE` or `REPLACE` — asserted by test 875.

It sits in `Infrastructure/` rather than `Application/` for a reason that is
enforced, not stylistic: the `shadow_read_as_authority` diagnostic forbids
`src/Application`, `src/Domain` and `controllers/` from naming the shadow
table at all. A metrics reporter placed where an operational service could
reach it would be indistinguishable, to that check, from an operational
service reading shadow to choose a seller.

**The headline is the competitive/non-competitive split.** A single eligible
candidate is not a fairness outcome — nobody was passed over — and counting
it as evidence would inflate the apparent basis for calibration. Reported
separately: `competitive_decisions`, `non_competitive_decisions`,
`no_selection`.

**Per-seller exposure** (`expected_shortfall`, `passed_over`) derives from
observation facts, never from the shadow ledger. Deriving exposure from
shadow would measure E3 looking rather than the shop selling.

**Gini is reported last and named `gini_SECONDARY`.** There is deliberately
no bare `gini` key that could be quoted out of context. P17-E1 measured raw
Gini reporting an *exposure-normalised* policy as **less** equal than a naive
one; it is retained as a cross-check, not a verdict, and ships with
`gini_warning` beside it.

Current live output — `competitive_decisions 0`, therefore
`calibration: INSUFFICIENT — no competitive decision has ever occurred`.
Zero competition reads as insufficient, never as a clean bill of health.

## 11. Performance (brief §27)

Measured on production, `--metrics` probe:

| Stage | 0 candidates (natural) | 1 candidate (real facts) |
|---|---|---|
| Snapshot materialisation | 0.82 ms | 7.63 ms |
| Policy + adapter | 0.04 ms | 0.41 ms |
| **Total** | **0.86 ms** | **8.04 ms** |

Persistence 0.28 ms, an idempotent no-op — the unique key rejects the repeat.
Shadow rows before and after the probe: **7 → 7**.

Cost is dominated by snapshot materialisation, i.e. by E2's fact loading,
not by the policy. This matters for E4: making the policy richer is close to
free; adding facts is not.

## 12. Retention (brief §33)

`ts_allocation_shadow` is **append-only and permanently retained**. No
purge job exists, and none should be added without an ADR.

- Rows are **evidence of what V1 would have decided**, and their value is
  precisely that they were written before the outcome was known. A retention
  window would silently destroy the baseline that any future policy change
  must be compared against.
- Volume does not force the question: one row per opportunity per policy
  version, ~200 bytes. Seven rows exist today. Even at a thousand orders a
  month this is under 2.5 MB a year.
- The standing constraint *"never delete append-only ledger history merely
  because it was generated by a test"* applies to this table. Synthetic rows
  are not written to production at all (§24), so the table holds only
  natural evidence and needs no cleanup on those grounds.
- **If** retention ever becomes necessary, it must be an owner decision
  recorded as an ADR, and must archive rather than delete.

## 13. Who reads the shadow table (brief §46)

Every mention of `ts_allocation_shadow` in the entire codebase, by file:

| File | Layer | Purpose |
|---|---|---|
| `sql/install.sql` | schema | table definition |
| `src/Infrastructure/Installation/SchemaInstaller.php` | schema | creation |
| `upgrade/upgrade-1.12.0.php` | schema | migration |
| `src/Infrastructure/Persistence/ShadowIntegrityRepository.php` | Infrastructure | diagnostics |
| `src/Infrastructure/Persistence/OfferIntegrityRepository.php` | Infrastructure | diagnostics |
| `src/Infrastructure/Persistence/AllocationOpportunityRepository.php` | Infrastructure | `TABLE_SHADOW` constant only |
| `src/Infrastructure/Persistence/ShadowObservationRepository.php` | Infrastructure | read-only metrics |
| `cli/shadow-v1.php` | CLI | the runner itself |
| `tests/run-tests.php` | tests | assertions |

**No operational service reads it to choose a seller.** `controllers/`,
`src/Application/`, `src/Domain/`, hooks and overrides contain **zero**
mentions — verified by grep across the whole tree, and enforced continuously
by the `shadow_read_as_authority` diagnostic rather than by this document.

## 14. Where a live hook would attach, and why it is not attached (brief §17)

The natural observation seam already exists:
`hookActionValidateOrder` (`twizasolidarity.php:511`) →
`AllocationOpportunityObserver::observeOrder()`. That is where an opportunity
is recorded from real traffic, and it is the only place a live shadow
evaluation would belong.

**E3 deliberately does not attach there.** Shadow runs only when invoked from
the CLI. This is the direct implementation of §15 — *running E3 must not
create fairness exposure merely because E3 looked at the opportunity.* A hook
that evaluated on every order would make every observation an event in the
system it is trying to observe. Attaching it is E4's decision, and needs one.

## 15. A coverage gap that ONBOARD-1 closes, recorded rather than papered over

The metrics aggregation loop cannot be reached by the unit suite: it needs a
populated `ts_allocation_shadow`, and the suite runs against stubs with no
database. Mutation testing measured exactly how far the available coverage
reaches.

| Mutation | Result |
|---|---|
| Gini loses its `SECONDARY` rank | caught |
| The warning text stops warning (`SECONDARY…` → `OK…`) | caught *(after strengthening — an existence check had let it through)* |
| Evidence no longer labelled `NATURAL_PRODUCTION` | caught |
| Zero competition reads as a clean bill | caught |
| Per-seller shortfall disappears | caught |
| Predicate ignores the `NON_COMPETITIVE` marker | caught |
| Predicate ignores a null winner | caught |
| Loop stops calling the predicate (`if (true)`) | caught *(by an explicitly weaker call-site guard)* |
| **Loop calls the predicate and inverts it** | **SURVIVES** |
| CLI drift check inverted | caught |
| CLI `--write` no longer gates persistence | caught |

**The surviving mutation is honest, not lazy.** Inverting the call site swaps
`competitive` and `non_competitive`. No test can catch it today and neither
can production: there is exactly one cooperative, so no shadow row has ever
selected anybody, and both counts are 0 either way. A mutation with no
observable effect on any available evidence cannot be detected by any
evidence.

It closes automatically with **ONBOARD-1**. A second cooperative produces
selecting rows, at which point the inversion becomes visible in live output
and a behavioural test becomes writable. This is the same insufficiency the
runner already reports as `calibration: INSUFFICIENT`, seen from the test
side.
