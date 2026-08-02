# P19.5 — Pilot readiness decision

# READY FOR MANAGED INVENTORY PILOT

Conditional on the procedural mitigations below. No pilot data was created by
this phase.

---

## What is being declared ready

Exactly this, and nothing else:

- one **real cooperative**, approved and verified by a TWIZA employee;
- one **real sales point** with one storage location;
- one **real offer** against an existing PrestaShop product;
- one **small real batch** with an opening balance;
- **canonical availability** computed from it;
- **one attended advisory publication** — plan, approve, apply;
- **verification** by independent measurement, and **revert**.

## What is explicitly NOT included

cooperative login · kiosk · a real TWIZA-linked customer order · reservation ·
fulfillment · settlement · authoritative publication.

---

## Why READY, on evidence

| Requirement | Evidence |
| --- | --- |
| Every runbook step has a real screen and a real action | 11 active tabs; forms verified: cooperatives 4, sales points 9, offers 3, stock ledger 10, receiving 11 |
| The publication path works end to end | EXEC-P15: applied on a real product, 199 → 10, verified, reverted to 199, `stock_available` byte-identical |
| Interruption is recoverable | EXEC-P16: a stranded write adopted without re-writing, then reverted; `stock_available` byte-identical |
| The installation is addressable | 1 shop — ADR-200 satisfied |
| Nothing writes unattended | mode `observe`; ADR-201 enforced by check and 4 test topics |
| The system is healthy | 602 diagnostics / 0 problems · 575 topics / 9214 assertions / 0 failures |
| No blocker intersects the scope | all ten assessed; each blocks something outside it |

## Conditions of acceptance

1. **Pick the product deliberately.** Active, no recent sales velocity. All 16
   active products are on the US tax group — acceptable **only because this
   pilot computes no money**. If the scope ever grows to include settlement,
   this condition becomes a hard blocker.
2. **Keep the batch small.** Everything downstream is proportional.
3. **Keep the applied window short** — minutes, not days. Run step 14
   immediately before step 15.
4. **Return the mode to `observe`** the moment the pilot ends.
5. **Do not enable the contract entry point.** With it off, a real purchase
   cannot half-create TWIZA records.
6. **If revert refuses a line, stop and report.** It means a real sale
   intervened. Do not correct it by hand — the refusal is correct behaviour
   (ADR-193).
7. **Record the operator's time.** V1's limit is staffing, not architecture
   (ADR-202), and this is the first chance to measure it.

## What the pilot proves if it succeeds

- **Precondition 1 of ADR-201** — that the ledger holds real stock — moves from
  unmet to met.
- **Precondition 2** — that the attended path has run in production — begins to
  accumulate the history it requires.

Neither makes `authoritative_twiza` acceptable. They make the question
answerable, which today it is not.

## What would make this NOT READY

Any one of:

- a second shop created (ADR-200 refuses publication outright);
- the coexistence mode found in anything but `observe` at the start;
- diagnostics not at 0 problems;
- a product chosen with active sales velocity;
- the scope widened to include settlement, reservation or fulfillment.

## Rollback of the whole pilot

| Step | Reversal |
| --- | --- |
| 13 apply | step 15 revert — restores `previous_quantity` per line |
| 11 plan | `submitTsCancelPublication` — nothing was written |
| 8 opening balance | compensating movement (`submitTsCorrection`) — **never a delete** |
| 7 batch | close it |
| 6 offer / 4 location / 3 sales point / 1 cooperative | deactivate, then archive |
| Publications, snapshots, movements | **retained** — they are the evidence the pilot happened |

Database backup taken before this phase:
`twiza-db-p195-20260802-224732.sql.gz` (6 272 242 bytes, gzip verified, 428
tables, completion marker present).
