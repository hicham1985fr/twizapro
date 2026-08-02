# P19.5 — The product model, decided

**TWIZA V1 is a centrally managed marketplace.**

Cooperatives are **business entities** operated by authorized TWIZA employees.
They do not receive self-service accounts and they do not receive Back Office
access in V1.

This is not a rejection of a cooperative portal. It is a **deferral**, and the
conditions for revisiting it are written down rather than left to memory.

---

## Why this was already the implemented model

The decision does not change the system. It names what P2 through EXEC-P19
already built, and the naming matters because a system nobody has named can be
extended in a direction it cannot support.

Five structural facts, each sufficient on its own:

| # | Evidence | What it means |
| --- | --- | --- |
| 1 | `ActorType` admits exactly four values: `employee`, `system`, `migration`, `fixture` | **There is no cooperative actor.** The ledger cannot record a cooperative as the author of a movement. |
| 2 | **24 of 56** owned tables carry a human identity, and every human column is `*_by_employee` | Every act with stock or money consequence is attributed to a PrestaShop employee. |
| 3 | `ts_settlement_statement` carries `reviewed_by_employee` and `approved_by_employee`, and **no cooperative acceptance column** | TWIZA decides unilaterally what it owes. The counterparty does not counter-sign. |
| 4 | **Zero** queries scope results by the user's cooperative | There is no data isolation to build a tenant on. |
| 5 | `status` and `verification_status` are set from the employee's form | A cooperative cannot declare or verify itself. |

`SalesChannel` declares `KIOSK`, `ASSISTED_KIOSK` and `POS_COUNTER` — channels
anticipated, no interface built. That is consistent with the same model: the
selling surface was always going to be operated, not delegated.

---

## What the decision commits to

1. **TWIZA V1 is a managed marketplace.**
2. **Cooperatives are business entities, not authenticated tenants.**
3. **Authorized TWIZA employees operate cooperative records and workflows.**
4. **No cooperative may verify itself, approve its own settlement, or publish
   stock outside the accepted TWIZA governance path** (EXEC-P15 … EXEC-P19).
5. **Self-service is deferred, not prohibited forever.**
6. **Introducing cooperative identity later requires its own governance phase**
   — it is not a feature that can be added inside another phase.

---

## What a future portal would cost, recorded now so it is not rediscovered

Measured against the current implementation:

| Area | Impact |
| --- | --- |
| Ledger and accounting invariants (P5 … EXEC-P13) | **Low.** The constraints are correct whoever presses the button. This is the most valuable layer and it is portable. |
| Identity and authorization | **Built from nothing.** No linkage, no filtering, no profile exists to extend. |
| `ActorType` | Adding `cooperative` **touches the 24 tables** that record an actor. |
| Settlement | **Deepest change.** Unilateral approval becomes bilateral agreement, which changes the statement lifecycle itself. |
| Publication (EXEC-P15 … EXEC-P19) | Mechanism sound; **who approves** breaks. "A named employee" becomes "a named user with an interest in the outcome" — the guarantee changes meaning, not wording. |
| Multi-shop (ADR-200) | Becomes **critical**: self-service implies multi-tenancy. |

ADRs that a portal would require superseding — not now, and not by that phase
alone: **ADR-190, ADR-192, ADR-193, ADR-201, ADR-155.**

ADRs that remain correct and gain weight: **ADR-020, ADR-027, ADR-029,
ADR-200.**

---

## The operational consequence of choosing managed

The limit on V1 is **not architectural, it is staffing**. Every additional
cooperative is additional manual work for a TWIZA employee. The system will not
break; the operators will saturate.

That is the number to watch during a pilot, and it is the evidence that would
eventually justify revisiting self-service — not an aesthetic preference for
portals.
