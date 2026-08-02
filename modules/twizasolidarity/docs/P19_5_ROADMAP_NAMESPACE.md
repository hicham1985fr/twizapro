# P19.5 — `PRODUCT-Px` and `EXEC-Px`: the numbering rule

## The problem this fixes

`ROADMAP.md` carries two numbering schemes that collide from P12 onward. Both
are accurate about themselves; neither is wrong. But **an unprefixed "P17" is
ambiguous** — it means *fair allocation* in one and *the source index* in the
other, and the two have nothing in common.

## The rule

| Prefix | Meaning |
| --- | --- |
| **`PRODUCT-Px`** | the original product roadmap written in P0 — what the product was planned to become |
| **`EXEC-Px`** | the governance and implementation phases actually executed — what was built, reviewed and accepted |

**Future documents must use the prefix whenever an unprefixed number would be
ambiguous.** Where no ambiguity exists (P0 … P11 are the same in both), the bare
number remains acceptable.

## What was deliberately NOT done

- **No renumbering.** Renumbering would invalidate 200+ ADR references, every
  commit message, and every accepted phase report.
- **No commit was renamed.** History is not rewritten.
- **No historical report was renamed.**
- **No ADR reference was rewritten.** An ADR that says "P15" keeps saying it;
  the mapping below resolves it.

The prefixes are a **reading convention applied going forward**, not a
retroactive edit.

---

## Canonical mapping

### Identical in both schemes — no prefix needed

`P0` discovery · `P1` skeleton · `P2` cooperatives · `P3` sales points ·
`P4` offers · `P5` ledger · `P6` receiving · `P7`/`P7A` availability ·
`P7A.5` · `P8`/`P8.5` cart context · `P9` reservations · `P10` fulfillment ·
`P11` replenishment · `P11.5` expected inbound

### Divergent — the prefix is mandatory

| Number | `PRODUCT-Px` (planned) | `EXEC-Px` (executed, accepted) |
| --- | --- | --- |
| **P12** | Cooperative settlements | Cooperative settlements ✅ *same subject* |
| **P12.5** | — | Settlement operational and assurance closure |
| **P13** | Kiosk foundation ❌ not built | Order cancellation, returns, financial reversal ✅ |
| **P14** | Kiosk catalogue and mixed-availability cart ❌ not built | Stock coexistence and divergence measurement ✅ |
| **P15** | In-store workflow ❌ not built | Governed publication of the sellable figure ✅ |
| **P16** | Badges and certification evidence ❌ not built | Recovery of an interrupted publication ✅ |
| **P17** | Fair allocation ❌ not built | The module reads its own source once ✅ |
| **P18** | Reporting, hardening, release preparation ❌ not built | Shop scope: multi-shop refused ✅ |
| **P19** | — | Governance: `authoritative_twiza` refused ✅ |
| **P19.5** | — | Product model, roadmap normalization, pilot readiness ✅ |

**`PRODUCT-P13` … `PRODUCT-P18` have not been built.** The phases carrying those
numbers in execution did entirely different work.

`PRODUCT-P12` (cooperative settlements) **was** delivered, through `EXEC-P12`
and `EXEC-P12.5`.

---

## `PRODUCT-P7B` — how it was delivered

`PRODUCT-P7B` — *StockAvailable derived synchronisation* — is labelled
**"not started"** in the roadmap body.

**The capability it describes was built**, in `EXEC-P15`, under a contract
stricter than P7B imagined:

| P7B as planned | What EXEC-P15 delivered |
| --- | --- |
| "publish what P7A computes" | the same figure, through `AvailabilityService::sellableTotals()` |
| blocked on reservation and allocation | that blocker was cleared by `P9` |
| — | `advisory` mode only, never automatic (ADR-190) |
| — | a plan an operator reads before anything moves (ADR-192) |
| — | reversible per line (ADR-193) |
| — | refused entirely on multi-shop (ADR-200) |

### The chosen status, and why

**The label stays "not started", with a cross-reference.**

The alternatives and why they were rejected:

1. **Mark it "done"** — rejected. P7B as written assumed a *derived
   synchronisation*: TWIZA computes, the shop follows. EXEC-P15 built something
   deliberately weaker — a proposal a human approves. Calling P7B done would
   record that TWIZA synchronises, which ADR-190 and ADR-201 explicitly refuse.
2. **Mark it "superseded"** — rejected as premature. Superseded implies nothing
   remains. Whether an *automatic* derived synchronisation is still wanted is
   exactly the `authoritative_twiza` question, refused in ADR-201 with six
   preconditions. P7B is the product-side name for that open question.
3. **Delete it** — rejected. It records what was planned and why it was blocked.

**Evidence for the chosen status:** ADR-190 (the write is permitted only by
approval), ADR-201 (unattended writing refused, with preconditions), and the
live ledger being empty — there is nothing to synchronise from yet.

So: the *capability* exists; the *phase as specified* does not, and closing it
formally is a roadmap decision this phase does not take.
