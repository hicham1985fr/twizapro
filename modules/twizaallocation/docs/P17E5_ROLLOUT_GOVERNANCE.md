# P17-E5 — Rollout governance, monitoring, and module engineering closure

**Status: COMPLETE.** This is the final planned engineering phase of
`twizasolidarity`.

The allocator built in P17-E4 can make a Solidarity V1 decision authoritative.
This phase answers the other question: **where is it allowed to act, how do we
watch it, and how do we stop it safely?**

Environment: **DEVELOPMENT — owner confirmed.** ENV-1 remains waived.

---

## 1. What E5 deliberately did not do

It did not redesign allocation. The policy identity is unchanged and every
frozen owner decision is intact. It did not enable anything: at close the
allocator is **off**, with an empty scope. It did not add percentage
bucketing, dashboards, or a rollout state machine — explicit scope was
sufficient, and §11 asked for simplicity over completeness.

## 2. Three locks, not one

E4 shipped two. E5 adds the third and stops.

| Lock | Key | Default | What it decides |
|---|---|---|---|
| Master switch | `TS_ALLOCATION_OPERATIONAL_ENABLED` | `0` | **whether** |
| Rollout scope | `TS_ALLOCATION_OPERATIONAL_PILOT` | `''` | **where** |
| Execution modes | `TS_ALLOCATION_OPERATIONAL_MODES` | `twiza_stock` | **which kind** |

All three are **absent-safe**: a fresh install declares none of them, and the
gate still reads off, empty, and `twiza_stock`-only. That is why they are not
in the configuration inventory, which tests 7 and 94 hold to six keys.

**The third lock exists because P17-E4 proved exactly one execution mode.**
`twiza_stock` has governed sellable, scarcity against committed assignments, a
`FOR UPDATE` row lock, and an oversell race that stopped double-allocating
once that lock was there. `direct_cooperative` has none of it — its governing
constraint is declared capacity over a period, and no ledger counts
outstanding assignments against that window (ADR-281). Allocating it is not
*wrong*; it is *ungoverned*, which is a worse thing to discover afterwards.

Malformed configuration narrows; it never widens. `null`, `''`, `'garbage'`,
`'ALL'` and `'*'` all resolve to `twiza_stock` alone. A typo must not be able
to grant authority.

## 3. Rollout state is derived, never stored

`DISABLED` / `PILOT` / `GENERAL` are computed from the switches on every read.
A persisted state would be a second source of truth that could disagree with
what it claims to describe — and the disagreement would surface at the worst
possible moment. There is no `CFG_STATE`, and a test asserts there never will
be.

## 4. Changing rollout is a governance event

`RolloutControlService` requires an **identified, active employee** for every
mutating call. The shop has 22 deactivated accounts and one active one, so
"the account exists" is not the same question as "the person still works
here" — asserted behaviourally against a real inactive row.

Values are canonicalised on write and malformed input is **refused rather than
stored**. Both refusing and narrowing fail closed; the difference is that a
refusal tells somebody. Widening to `direct_cooperative` succeeds but returns
a warning naming ADR-281.

Every change is written to PrestaShop's own employee log at **warning** level
with the old value beside the new one — not info, because info is where
entries go to be scrolled past. It is not written to the SSP audit trail: that
record is scoped to a cooperative and a customer, and a module-wide switch has
neither.

Tab-level permission stays PrestaShop's to enforce at the controller, which is
where every other administrative surface in this module leaves it.

## 5. The kill switch preserves what it did not cause

Turning the switch off stops **future** automatic allocation and nothing else.
It does not delete an assignment, release a reservation, reverse fulfilled
work or touch a historical decision.

Proven: an assignment committed while ON survives the switch going OFF, keeps
its cooperative and keeps its decision row, while a *new* opportunity is
refused. A mutation that made the kill switch null every `active_line_key` was
caught.

## 6. Monitoring reads, and that is an invariant

`OperationalHealthRepository` contains no `INSERT`, `UPDATE`, `DELETE`,
`REPLACE` or `TRUNCATE`, and no `sort`, `score`, `weight` or `rank`. A
monitoring query that created an exposure row would change the facts the next
allocation is judged against — **looking at the system must not be an event in
it.** The suite snapshots seven tables' row counts before and after generating
the full report and asserts they are identical.

It reads the authoritative tables rather than keeping its own. There is no
second analytics truth to drift out of step with the first.

It reports:

- opportunities in three buckets — 0 candidates, 1 candidate, 2+ candidates;
- decisions by outcome, with **committed** separated from **refused**;
- committed decisions split into competitive and non-competitive;
- assignments split into automatic and manual;
- per-cooperative eligible exposure, allocation, expected share, expected
  shortfall, passed-over count and cold-start participation;
- shadow versus operational, where both records exist.

## 7. The number that lied

The calibration check first reported **SUFFICIENT** — because a test had just
run and left two synthetic cooperatives behind. Nothing in the shop had
changed.

The first version counted every opportunity with two or more eligible
candidates. Development fixtures produce exactly that. So the module was, for
a few minutes, reporting that natural fairness calibration had been achieved
on the strength of its own test data.

Natural calibration now **excludes fixture cooperatives** by the established
`TEST-` prefix, and reports natural and synthetic counts separately so the
difference is visible rather than inferred. A mutation that stopped excluding
fixtures is caught, as is one that hard-codes `SUFFICIENT`.

Where the evidence is missing entirely — no candidate table — it reports
**none** rather than risk reporting a fixture as natural. Under-claiming is
recoverable; over-claiming is not.

## 8. A shadow difference is reported, never corrected

Shadow answers *what would the policy choose*. The allocator answers *what
could still be committed*. A revalidation that refused a stale winner is the
machinery working.

So the comparison classifies `MATCH` / `DIFFER` / `NOT_COMPARABLE` and each
difference carries a stated legitimate reason. It changes no configuration and
never re-runs the policy to second-guess a recorded decision. If disagreeing
with shadow could change an allocation, shadow would have become authority by
the back door.

## 9. Operator runbook

### Emergency disable

No code deployment is required.

```bash
php cli/allocation-health.php --disable --employee=<id>
php cli/allocation-health.php                      # confirm: switch OFF
```

1. Turn the master switch off.
2. Verify no new automatic assignments occur — the health report's
   `automatic` count stops rising.
3. **Existing assignments are preserved.** They continue through their
   governed lifecycle.
4. Inspect what happened: `php cli/allocation-health.php --json`, and
   `ts_allocation_decision` for the per-attempt record including refusals.
5. To undo a specific assignment, use the existing governed recovery —
   `markSuperseded` / `markCancelled` through the P17-D0 back-office surface.
   Both release `active_line_key`, freeing the line while keeping the row.
6. **Do not delete history.** The ledger is append-only by design.
7. Do not adjust the stock ledger by hand unless the relevant stock workflow
   requires it. Allocation creates no stock movement.

### Normal rollout controls

```bash
php cli/allocation-health.php                          # the report
php cli/allocation-health.php --json                   # machine-readable
php cli/allocation-health.php --compare                # shadow vs operational
php cli/allocation-health.php --scope=12,13 --employee=<id>
php cli/allocation-health.php --scope=clear --employee=<id>
php cli/allocation-health.php --enable  --employee=<id>
php cli/allocation-health.php --reset   --employee=<id>   # back to safe defaults
```

### Recommended first activation sequence

This is **guidance, not a schedule**. There is no "run it for 30 days" rule;
evidence decides timing.

0. Operational OFF. *(where the module is now)*
1. **ONBOARD-1** — a second genuine cooperative with eligible offers for
   products that actually generate opportunities.
2. Observe shadow on natural opportunities. Wait for genuine 2+ candidate
   opportunities to appear.
3. First operational pilot: `twiza_stock` only, one or two named
   opportunities.
4. Observe: candidate distribution, assignment success, refusals,
   revalidation failures, concurrency conflicts, fairness exposure.
5. Expand scope only when the evidence supports it.

## 10. Natural validation checklist — before broad real rollout

Not an engineering blocker. What to look at once natural data exists:

- genuine 2+ candidate opportunities occurring at all;
- cold-start behaviour: does a newly-exposed cooperative actually get picked;
- expected_shortfall behaviour over time;
- fairness acting before locality on real geography;
- starvation — any cooperative eligible often and allocated never;
- concentration — one cooperative taking a disproportionate share;
- passed-over exposure distribution;
- operational refusals and revalidation failures as a proportion of attempts;
- locality tier distribution;
- seller-attributable performance evidence, as and when it exists.

## 11. `direct_cooperative` — the standing limitation

Excluded from rollout by default. Before broad operational rollout of that
mode, a governed capacity-commitment mechanism must exist: outstanding active
assignments per cooperative per capacity period, compared against
`production_capacity_quantity` / `production_capacity_period`.

**This is a rollout limitation, not a defect, and not another engineering
phase.** `twiza_stock` is unaffected.

## 12. Performance

E5 adds nothing to the authoritative transaction. The rollout gate is three
configuration reads and an `in_array`; the execution-mode check is one row
read that happens inside a query the allocator was already making.

Allocation, unchanged from E4: **13.4 ms** at 1 candidate, **48.1 ms** at 10,
**382 ms** at 100 — 82% of it E2 fact loading.

Reporting happens entirely outside the commit path, from persisted decision
evidence. No Gini, no global fairness sweep, nothing broad is computed inside
a transaction.

## 13. Mutation results

Fifteen E5 mutations. Fourteen caught, one survivor.

| Mutation | Result |
|---|---|
| operational OFF treated as ON | caught |
| kill switch permanently on | caught |
| scope bypassed | caught |
| malformed mode config becomes ALL | caught |
| unparseable mode list becomes ALL | caught |
| execution-mode rollout guard ignored | caught |
| authorization bypassed | caught |
| inactive employees may change rollout | caught |
| **kill switch releases existing assignments** | caught |
| synthetic fixtures counted as natural calibration | caught |
| calibration always reports sufficient | caught |
| competitive/non-competitive conflated | caught *(on the third attempt)* |
| monitoring issues a write statement | caught |
| a pilot reports itself as general rollout | caught |
| a shadow difference loses its explanatory text | **survives** |

**Meaningful authority, scope or kill-switch survivors: 0.** The one survivor
is display-only text, which §53 explicitly excludes.

The competitive-split mutation is worth recording because it survived twice.
The second set of assertions — the parts sum to the total, a two-candidate
commit is competitive, the other bucket is the remainder — were all *self-
consistent with the mutation they were written to catch*. What was missing was
a case where the two buckets must differ: a sole-candidate commit. That is now
in the suite.

## 14. Tooling durability

Load-bearing harnesses moved from `../twiza-tools/` into
`tests/harness/` — inside the repository, because a future developer must be
able to reproduce the concurrency, oversell, rollback and kill-switch proofs
without an undocumented script in somebody's home directory.

They sit under `tests/` rather than `cli/` because they delete business rows
to clean up, and `tests/` is excluded from every structural guard's scan **by
architecture, not by exemption**.

| Classification | Tools |
|---|---|
| **A — load-bearing** | `e4-fixtures`, `e4-suite`, `e5-suite`, `e4-race`, `e4-oversell`, `e4-scarcity-suite`, `e4-stale`, `e4-rollback`, `e4-scenarios` — all now in `tests/harness/` |
| **B — convenience** | `e4-perf` — measurement, not a regression guard; stays external, recorded in `tests/harness/README.md` |
| **C — obsolete** | none |

No credentials, dumps, generated output or fixture data were committed.
