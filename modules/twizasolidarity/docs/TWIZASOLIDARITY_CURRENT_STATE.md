# twizasolidarity — CURRENT STATE

**This file is the canonical answer to "where does the project stand".**
It is current state, not history. ROADMAP.md holds the history; DECISIONS.md
holds the reasoning. Nothing here is duplicated from those files beyond the
minimum needed to be useful on its own.

**Last reconciled:** 2026-09-08, by audit against git, source, migrations, tests,
diagnostics and live measurement — and, for the first time, by **walking every
Back Office screen in a browser as an employee**. That last method is why this
reconciliation is not a formality: see *Defects found by use* below.

---

## Module

| | |
|---|---|
| Version / schema | **1.22.0 / 32** |
| Enabled | yes (1 shop) |
| Platform | PrestaShop 8.2.0 · PHP 8.1.34 · MariaDB 11.8.8 |
| Build | 352 classes · 31 migrations · 207 documents · 288 ADRs |
| Tests | 22 099 assertions / 0 failures |
| Diagnostics | 816 checks / **0 errors** / 9 findings |

## Current milestone

### **M4 — PRODUCTION-READY** *(M1–M4 all achieved; M4 reached 2026-09-04)*

This heading said **M2 — SHADOW-READY** until 2026-09-08 while the milestone
table below already recorded M3 and M4 as achieved. The table was right; the
heading had simply not been carried forward when E4 and E5 closed.

All required domains and governance exist: stock, reservations, receiving,
replenishment, fulfilment, settlement, returns, coexistence, publication,
geography, the cooperative portal, eligibility, assignment and allocation
governance.

**The module has started, by one line.** Until 2026-09-08 the sentence here read
"built and has not started", and the operational tables were read as proof of
that. They were proof of something else — see *Defects found by use*.

| | 2026-09-04 | today |
|---|---|---|
| cooperatives · accounts | 1 · 1 | **196 · 196** |
| offers (of which active) | 1 · 1 | **909 · 3** |
| **order-line assignments** | 0 | **1** |
| allocation opportunities · candidates | 7 · 0 | 8 · **1** |
| dispatches · receptions · fulfilments | 0 · 0 · 0 | 0 · 0 · 0 |
| settlements · outcomes · shadow runs | 0 · 0 · 0 | 0 · 0 · 7 |
| offer revisions · product proposals | 0 · 0 | 0 · 0 |
| PrestaShop orders | 1 635 | 1 636 |

The jump in cooperatives and offers is the `cooperativemaker` migration (195
cooperatives, 908 product links, 2026-09-04), not new business. Of the 909
offers, **three are active**: 906 arrived with purchase price 0 — the marker
for "never negotiated" — and cannot be activated until a price is agreed.

The first assignment: order 5778 line 7051, *Bracelet en Cuivre* × 1, to
CM-0008 Soufiane Bronze, recorded by employee 1 on 2026-09-08 through
`OrderLineAssignmentService::assign()`. Terms frozen at assignment: 45.00 MAD,
2–5 days, `consignment` supply, `twiza_stock` execution. The chain stops there
and for a physical reason: **the goods have not arrived**, so there is nothing
to receive, nothing to fulfil and nothing to settle.

## Module engineering status

### **ENGINEERING COMPLETE** *(P17-E5 closed 2026-09-04)*

The planned module engineering roadmap is finished. There is no P17-E6, no
M5 and no hardening phase, and none is needed: what follows is defect repair
and interface work, not a phase.

**Engineering complete is not global activation.** The allocator is off, the
rollout scope is empty, and natural calibration is insufficient. All three are
expected: the software can be finished before enough real-world observation
exists to justify switching it on.

### Defects found by use — 2026-09-08

The 2026-09-04 reconciliation recorded **software blockers: 0**. That was
wrong, and the way it was wrong is worth keeping. A walk through the Back
Office as an employee — clicking, filtering, saving — found five defects. The
suite was green through all of them, because a suite tests what the code says
and not what a person meets.

| Defect | Effect | Fixed |
|---|---|---|
| `$this->tabAccess['edit']` read directly, 17 places, 8 controllers | PrestaShop 8.2 never fills that array — `access()` does, lazily, one key at a time. **Every write in this module's Back Office was refused**, for every employee including a super admin, and every `ts_can_edit` was false so the controls were not even drawn. The empty operational tables were the symptom, not the cause. | `access('edit')`; guard 894 sweeps for the idiom and asserts against PrestaShop's own file that the property is still only touched inside `access()` |
| 47 strings through `Module::l()` | `l()` reads the LEGACY translation table; this module has only ever shipped XLIFF. Banners, the eight cancellation types, the sale-out and replenishment policy tables all rendered in English on French screens. 34 were already translated and unused. | `t()` |
| `fulfilment_execution_mode` had no input anywhere | The allocator refuses an offer that has not declared it (`EXECUTION_MODE_OUTSIDE_ROLLOUT.undeclared`), and no form — Back Office or portal — could set it. It was being written by hand in SQL. | a field on the offer form, no default, blank first |
| Geography region filter | A GET form whose action carried the controller and token in its query string; a browser replaces that string, so both were dropped and PrestaShop redirected to the dashboard. The only filter on a screen listing 1 803 cities, and it had never worked. | hidden fields |
| Absent filter read as `active = 0` | `Tools::getValue()` answers FALSE for a parameter never sent, and false survives a `!== ''` test. The offers list showed 906 of 909 and looked complete — the three it hid were **every active offer**. | `!== false` in three repositories |

Two more, found the same way and fixed: the dispatch privacy scan read a
section that was not dispatch (its window ended at a marker in the next
panel), and `ts-warn` / `ts-row-warn` were written on the order-outcome row
awaiting a decision but never defined in any stylesheet.

**The method, recorded so it is repeated:** open the screen, use it, and
compare what happens to what the code claims. Every one of these was
invisible to 22 071 assertions and obvious within a minute of use.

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
| **Software — open** | The four **front-office** templates are unreviewed: `list`, `detail`, `cooperativespace`, `_revision-form` | These are the surfaces a customer and a cooperative see. The thirteen Back Office screens have been walked; these have not |
| **Software — open** | **Translation debt**: 443 of the 847 integrity labels the health page can print, and the 31 governance notes behind "Motif" on the outcome screen (5 231 characters) | Real debt, visible to a French reader, but folded away rather than in the path of work |
| **Data quality** | 962 of 972 catalogue products carry no `reference`; 13 offers use a flagged tax rules group | The second **blocks settlements**; the first is what 899 offer diagnostics are counting |
| **Data quality** | The 1 803 cities hold their Latin name in **both** languages | The Arabic place-name catalogue was never imported. An Arabic-reading operator, and the Arabic storefront, read Latin city names |
| **Data quality** | 906 of 909 offers carry purchase price 0 | The migration marker for "never negotiated". Each needs a price, a delay and an execution mode before it can be activated |

**Software blockers: 0** — again, and this time measured by use rather than
by reading. The open software items above are interface work and translation
debt; none of them stops an order from being served.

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
| **P17-E5** | Rollout governance: enable/scope/mode controls, health repository, recovery. Module engineering declared complete | 2026-09-04 |
| **MIGRATE-CM** | `cooperativemaker` retired: 195 cooperatives, 195 accounts and 908 product links migrated to draft offers; its public "Artisans" page moved into this module | 2026-09-04 |
| **SSP-ORDERS** | The cooperative space shows what TWIZA has asked it to supply — product, quantity, terms agreed at assignment, state. No buyer field and no order identifier; the decision is recorded in `SSP2_PRIVACY.md` §7 | 2026-09-07 |
| **BO-WALK** | Thirteen Back Office screens walked in a browser. Five defects found, all invisible to the suite; the Back Office could not write at all. See *Defects found by use* | 2026-09-08 |
| **ASSIGN-1** | **First order-line assignment.** Order 5778 line 7051 → CM-0008 Soufiane Bronze, employee 1, terms frozen. The first row in `ts_order_line_assignment` | 2026-09-08 |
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
| Cooperative portal read-through | ✅ **done 2026-09-07** — rendered as customer 4531 (CM-0008) in both languages, session minted from the customer row rather than a password. Read only |
| Back Office write-through | ✅ **done 2026-09-08** — an offer saved and an assignment recorded as employee 1. This is what exposed the permission defect |
| Real cooperative dispatch | a genuine dispatch |
| Real reception | **goods genuinely arriving** — the one thing the chain now waits on |

**None requires a development phase.** ADR-268 forbids a verifier from
exercising a write path whose permission a later phase can grant.

## Data-maturity dependencies

**ONBOARD-1** (a second cooperative, with offers on products people actually
order) · natural multi-candidate opportunities · settlement volume · outcome
volume.

**ONBOARD-1 is still open, and the register hides that.** There are 196
cooperatives and 909 offers on record, but 906 of those offers carry purchase
price 0 — the migration marker for "never negotiated" — and cannot be
activated. **Three offers are active, and one cooperative can supply.** Every
competitive decision the allocator could make is still hypothetical: the one
opportunity with a candidate has exactly one.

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
6. **Verification tooling lives in `../twiza-tools/`** — 202 Playwright probes,
   outside the module so no structural guard sees them. Scratch scripts still
   go to the session scratchpad and are still disposable; the probes are not.
   The Back Office ones authenticate by minting a `psAdmin` cookie from the
   employee row — no password is ever handled — and the front-office ones do
   the same with `ps-s1`. They read; they do not order.
7. **`_PS_MODE_DEV_` must remain false.**
8. **No push** — the repository has no remote.

## References

- History: [ROADMAP.md](ROADMAP.md) — 82 phase entries
- Reasoning: [DECISIONS.md](DECISIONS.md) — 288 ADRs, latest ADR-285
- Architecture: [PROJECT_CONTEXT.md](PROJECT_CONTEXT.md)
- Pilot: [P19_5_PILOT_ACCEPTANCE.md](P19_5_PILOT_ACCEPTANCE.md) ·
  [P19_5_PILOT_BLOCKERS.md](P19_5_PILOT_BLOCKERS.md)
- Key recent ADRs: **278** (namespace-neutral snapshot) · **269–271** (feature governance) · **272–274** (fairness
  simulation) · **275** (tax responsibility) · **276** (V1 parameters approved
  and frozen) · **277** (ONBOARD-1 gates E3, not E2)
