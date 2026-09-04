# twizasolidarity — CURRENT STATE

**This file is the canonical answer to "where does the project stand".**
It is current state, not history. ROADMAP.md holds the history; DECISIONS.md
holds the reasoning. Nothing here is duplicated from those files beyond the
minimum needed to be useful on its own.

**Last reconciled:** 2026-09-04 (P17-E5 closure), by audit against git, source, migrations,
tests, diagnostics and live read-only measurement.

---

## Module

| | |
|---|---|
| Version / schema | **1.22.0 / 32** |
| Enabled | yes (1 shop) |
| Platform | PrestaShop 8.2.0 · PHP 8.1.34 · MariaDB 11.8.8 |
| Build | 337 classes · 30 migrations · 202 documents · 278 ADRs |
| Tests | 21 303 assertions / 0 failures |
| Diagnostics | 810 checks / **0 errors** / 5 warnings |

## Current milestone

### **M2 — SHADOW-READY** *(M1 complete; M2 reached 2026-09-03)*

All required domains and governance exist: stock, reservations, receiving,
replenishment, fulfilment, settlement, returns, coexistence, publication,
geography, the cooperative portal, eligibility, assignment and allocation
governance.

**The module is built and has not started.** That sentence is the orientation
point, and the operational measurement is why:

| | |
|---|---|
| cooperatives · offers | **1 · 1** |
| order-line assignments | **0** |
| allocation opportunities · candidates | 7 · **0** |
| dispatches · receptions · fulfilments | 0 · 0 · 0 |
| settlements · outcomes · shadow runs | 0 · 0 · 0 |
| PrestaShop orders | 1 635 (none routed through the module) |

All seven observed opportunities carry zero candidates, and not because of a
defect: the ordered products were 1242, 1255, 1258, 1267 and 2137 while the
only offer covers 1253.

## Module engineering status

### **ENGINEERING COMPLETE** *(P17-E5 closed 2026-09-04)*

The planned module engineering roadmap is finished. There is no P17-E6, no
M5 and no hardening phase. Everything still outstanding is an **operational
action**, a **business/data-maturity action**, or an **optional future
enhancement** — none of them a software blocker.

**Engineering complete is not global activation.** The allocator is off, the
rollout scope is empty, and natural calibration is insufficient. All three are
expected: the software can be finished before enough real-world observation
exists to justify switching it on.

## Operational modes — the allocator exists and is switched off

```
observation  = observe      (records; decides nothing)
shadow       = [0]          (off)
operational  = 0            (P17-E4 kill switch — OFF, the installed default)
pilot scope  = (empty)      (admits nobody, even if the switch were on)
exec modes   = twiza_stock  (P17-E5 — the only mode with governed scarcity)
coexistence  = observe
_PS_MODE_DEV_= false
```

**`ObservationMode` still has no operational mode, and `operationalModes()` is
still empty.** P17-E4 did not extend it. Authoritative allocation is a
different question with different consequences, so it has its own switch
(`TS_ALLOCATION_OPERATIONAL_ENABLED`) and its own scope
(`TS_ALLOCATION_OPERATIONAL_PILOT`). There is no path that promotes an
observing or shadowing module to an allocating one.

Both locks must be open. An empty pilot scope admits nobody, so enabling the
switch alone still allocates nothing.

## Milestones and remaining engineering

| | Milestone | Engineering phases |
|---|---|---|
| **M1** | Module foundation complete | ✅ achieved |
| **M2** | Shadow-ready | ✅ **ACHIEVED** — E2 and E3 complete |
| **M3** | Controlled pilot-ready — scoped real allocator with kill switch, audit, override | ✅ **ACHIEVED** — E4 complete |
| **M4** | Production-ready — progressive enablement with monitoring and rollback | ✅ **ACHIEVED** — E5 complete |

**Not counted as engineering:** owner decisions, real operations, natural data
accumulation, the backup cron registration.

## Next engineering phases

| Phase | Purpose |
|---|---|
| ~~**ENV-1**~~ | ~~Isolated Test Environment~~ — **waived as a separate phase by the owner**, 2026-09-04; the current environment is owner-declared DEVELOPMENT |
| ~~**P17-E4**~~ | ~~Governed Operational Allocator~~ — ✅ **COMPLETE**, see `P17E4_OPERATIONAL_ALLOCATOR.md` |
| ~~**P17-E5**~~ | ~~Progressive production rollout~~ — ✅ **COMPLETE**, see `P17E5_ROLLOUT_GOVERNANCE.md` |
| **— none —** | **No further engineering phase is planned.** |

## What remains, and what kind of thing it is

| | Item | Why it is not a software phase |
|---|---|---|
| **Operational** | Register the backup cron | The script exists and works (`/home/u811419378/bin-twiza-backup.sh`, 5 backups held). `crontab` is a restricted alias on this host; the schedule must be added from hPanel: `17 2 * * * /bin/bash /home/u811419378/bin-twiza-backup.sh` |
| **Operational** | Run the first `twiza_stock` pilot | Needs an owner decision and a narrow scope, not code |
| **Operational** | Review operational health, expand scope on evidence | `php cli/allocation-health.php` |
| **Business / data maturity** | **ONBOARD-1** — a second genuine cooperative with eligible offers | Onboarding a real vendor. Faking it would defeat the purpose |
| **Business / data maturity** | Collect natural 2+ candidate observations | Happens as real demand arrives |
| **Optional enhancement** | `direct_cooperative` capacity commitment ledger | Rollout limitation, recorded in ADR-281/283. Excluded from rollout by default; `twiza_stock` is unaffected |
| **Optional enhancement** | Richer dashboards, sophisticated locality, stochastic exploration, POS integration | Future product evolution (P17-F*), never prerequisites |

**Software blockers: 0.**

## Critical path

```
E1–E8 owner decisions ─┐
                       ├─► P17-E2 ─► P17-E3 ─► ⟨natural traffic⟩ ─► calibration
GEO-2A sourced ✅ ─────┘                                                │
                                    ⟨ENV-1⟩ ─────────────────► P17-E4 ─┘
                                                                   │
                                                             P17-E5
```

Two prerequisites sit **off** the numeric sequence and are load-bearing:
**ENV-1** before M3, and **ONBOARD-1** before P17-E3's output means anything.

**ONBOARD-1 does not gate P17-E2** (ADR-277). Candidate materialisation and
fact loading must be correct for **0, 1 and N candidates**, and all three are
testable today: zero is the state of all seven observed opportunities, one is
the current cooperative, and N is reachable with synthetic fixtures in the
existing offline harness. A shadow run over a single candidate records a
foregone conclusion, which is why the dependency belongs to E3.

## Most recently closed

| Phase | Result | Date |
|---|---|---|
| **P17-E0** | Allocation feature vocabulary governed; **7 of 17 features refused** for want of an evidence path, all of them performance or reputation | 2026-08-21 |
| **P17-E1** | V1 validated offline: 25 scenarios, 6 baselines, 18 mutations. Key finding — **on a uniform world V1 is identical to round robin** | 2026-08-21 |
| **GEO-2A / 2F** | "Nearest region" from **borders crossed, with no coordinates**; adjacency confirmed by the owner, grading live | 2026-08-23 |
| **GEO-2B** | Incomplete seller geography costs **precision, never eligibility**; two diagnostics | 2026-08-23 |
| **GEO-2C** | Nearby-offer read model — proximity **orders and never filters**. Read model COMPLETE; **no storefront surface exists** (owner decision, not an engineering gap) | 2026-08-23 |
| **BACKUP-1** | Verified nightly backup script; **cron not registered** | 2026-08-27 |
| **ADR-275** | Tax responsibility closed — PrestaShop's, not the marketplace's | 2026-08-27 |
| **P17-E2** | Read-only bridge: candidate materialisation + governed fact loading. 7 natural opportunities → all ZERO candidates; 1-candidate proven on real facts; N synthetic only | 2026-08-27 |
| **P17-E3** | Shadow runner + natural replay. 7 opportunities → 7 no-eligible-candidate, 0 competitive. Shadow rows 0 → 7, the only table changed | 2026-09-03 |
## Owner decisions

### P17-E1 — E1…E8: **APPROVED and frozen** (ADR-276, 2026-08-27)

| | Decision | Owner direction |
|---|---|---|
| E1 | stage ordering | **fairness-first** |
| E2 | cold-start exposure threshold | **1** |
| E3 | primary deficit formula | **expected_shortfall** |
| E3b | share_gap | **diagnostic/baseline only, not a V1 driver** |
| E4 | declared lead time | **excluded from V1** |
| E5 | capacity margin beyond hard eligibility | **excluded** |
| E6 | deterministic tie-break | **approved** |
| E7 | fairness window | **lifetime cumulative** |
| E8 | stochasticity | **deferred** |

**No longer pending.** Verified against the implementation before approval:
all nine already match the shipped defaults. The parameter set has a
fingerprint — **`solidarity-v1-offline-1/1743361d8a95`** — which `identity()`
folds the parameters into, so a later result claiming it provably ran under
these decisions.

**This switches nothing on:** `isOperational()` false, `mayAssignSeller()`
false, `hasWeights()` false, `TS_ALLOCATION_SHADOW_POLICIES` = 0.

### P17-E0 — E-A…E-G: **RESOLVED** during P17-E1

### P17-D5 / P17-D8 — reconciled 2026-08-27: **7 resolved, 13 still open**

**Resolved by later implementation:**

| | Answer | Resolved by |
|---|---|---|
| D-A | A sales-point operator is a PrestaShop **employee** | P17-D6 |
| D-B | A cooperative **may** fulfil directly (declarable) | P17-D6.1 |
| D-C | Mode declared on the **offer**, snapshotted on the assignment as `fulfilment_execution_mode_snapshot` | P17-D6.1 |
| D-F | A cooperative **may** initiate a dispatch | P17-D7 / D7.1 |
| D-H | Online sellable quantity is **derived**, never stored | P17-D8.1 |
| R10 | Proactive dispatch without a demand is **allowed** | P17-D7.1 |
| R11 | An **operator** may declare a dispatch (role AND capability) | P17-D8.3 / ADR-267 |

**Still open — and none of them blocks the allocation roadmap:**

| | Question | Domain |
|---|---|---|
| D-D | Stock split across several sales points? | multi-point *(1 point exists)* |
| D-E | Shortage → replenishment demand, direct fallback, or both? | replenishment |
| D-G | Must a sales point explicitly accept/reject a reception? | receiving |
| D-I | How are local POS sales attributed and settled? | settlement |
| R1–R9 | Who creates demand · manual or derived quantity · multiple cooperatives · who chooses the supplier · multiple shipments · satisfied on dispatch or receipt · stockout auto-create · online demand · per-point thresholds | replenishment *(0 demands, 0 policies)* |

**Explicitly: none of the thirteen blocks P17-E2, P17-E3, ENV-1, P17-E4,
P17-E5, M2, M3 or M4.** Every one concerns replenishment, multi-point stock,
reception acceptance or POS settlement. None concerns customer-order
allocation. They gate a future replenishment-automation phase and settlement
activation.

**R4 is not superseded by P17-E0/E1.** Those govern *customer-order*
allocation; `CooperativeInventoryView::selectsSupplier()` is explicitly false.
Choosing a supplier for a *replenishment demand* remains undecided.

**Note:** the P17-D8 table records R11 as "Owner-only today". That parenthetical
is **stale** — P17-D8.3 widened it to operators.

**The "P17-D7 A–J" register referenced in earlier reports does not exist** in
`P17D7_COOPERATIVE_DISPATCH.md`. It should not be carried forward.

## Tax — closed

**ADR-275.** Product taxation is governed entirely by native PrestaShop. This
module consumes the financial truth PrestaShop stores; it is not the authority
that creates it. Catalogue tax configuration is **merchant configuration and
blocks nothing** on the allocation roadmap.

Measured 2026-08-27: **887 of 910 active products carry no tax rule group** and
**23 use `US-DC Rate (6%)`**. The figure quoted in older documents — "16 of 16
active products" — predates a roughly thirteen-fold catalogue growth and is
superseded.

A genuinely invalid financial state on an *actual order* remains an operational
issue if found. The **catalogue** question is closed.

## Operational-evidence dependencies — all CODE COMPLETE

| Item | Needs |
|---|---|
| Cooperative portal authenticated smoke | a genuine login |
| Sales-point BO authenticated smoke | a genuine login |
| Real cooperative dispatch | a genuine dispatch |
| Real reception | goods genuinely arriving |

**None requires a development phase.** ADR-268 forbids a verifier from
exercising a write path whose permission a later phase can grant.

## Data-maturity dependencies

**ONBOARD-1** (a second cooperative, with offers on products people actually
order) · natural multi-candidate opportunities · settlement volume · outcome
volume.

**These gate P17-E3, not P17-E2** (ADR-277).

**P17-E1 measured the consequence:** on a uniform world the V1 policy is
metric-for-metric identical to round robin. Its machinery earns its place only
once cooperatives differ in exposure or history.

## Safety constraints in force

1. **No isolated test environment.** Every phase was verified against the live
   shop. This does not block M2 (shadow writes only to `ts_allocation_shadow`);
   it **does** block M3, where an allocator writes assignments.
2. **Backup:** verified script at `/home/u811419378/bin-twiza-backup.sh`,
   status at `~/backups/auto/LAST_RUN.txt`. **The cron is NOT registered** —
   `crontab` is a restricted alias here; it must be added from hPanel.
   An **operational safety action to complete as soon as possible**, and
   explicitly **not** part of P17-E2's business logic (ADR-277).
3. **No test orders on the live shop.** Real orders trigger live WhatsApp
   notifiers.
4. **Never delete append-only ledger history**, including rows a test created.
5. **Mutation runs are never piped**, and every mutation restores the tree
   byte-for-byte.
6. **Verification tooling lives in `/tmp`** and has been lost twice. Rebuild
   before relying on it.
7. **`_PS_MODE_DEV_` must remain false.**
8. **No push** — the repository has no remote.

## References

- History: [ROADMAP.md](ROADMAP.md) — 77 phase entries
- Reasoning: [DECISIONS.md](DECISIONS.md) — 278 ADRs, gapless 1…275
- Architecture: [PROJECT_CONTEXT.md](PROJECT_CONTEXT.md)
- Pilot: [P19_5_PILOT_ACCEPTANCE.md](P19_5_PILOT_ACCEPTANCE.md) ·
  [P19_5_PILOT_BLOCKERS.md](P19_5_PILOT_BLOCKERS.md)
- Key recent ADRs: **278** (namespace-neutral snapshot) · **269–271** (feature governance) · **272–274** (fairness
  simulation) · **275** (tax responsibility) · **276** (V1 parameters approved
  and frozen) · **277** (ONBOARD-1 gates E3, not E2)
