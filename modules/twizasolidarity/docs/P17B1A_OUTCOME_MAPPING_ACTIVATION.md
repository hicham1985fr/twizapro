# P17-B.1A — Approved outcome mapping activation

**What this phase did:** activated seven owner-approved outcome semantics,
refused the eighth, and separated two things that had been sharing one field.

**What it did not do:** name a party, score a seller, rank anything, capture a
cancellation reason, or rewrite one row of history.

---

## 1. The owner's decisions, as activated

| State | Name | Outcome | Attribution | Outcome confidence | Attribution evidence |
|---|---|---|---|---|---|
| 6 | Annulé | `CANCELLED` | `UNDETERMINED` | SAFE | INSUFFICIENT |
| 7 | Remboursé | `REFUNDED` | `UNDETERMINED` | SAFE | INSUFFICIENT |
| 8 | 1 Annulé - Numéro non valide | `CANCELLED` | `UNDETERMINED` | SAFE | INSUFFICIENT |
| **16** | 1 Annulée – Doublon | `CANCELLED` | **`NOT_APPLICABLE`** | SAFE | **MEDIUM** |
| 17 | 1 Annulée - Raison Valable | `CANCELLED` | `UNDETERMINED` | SAFE | INSUFFICIENT |
| 22 | 3 Annulée – Raison valable | `CANCELLED` | `UNDETERMINED` | SAFE | INSUFFICIENT |
| 23 | 3 Annulée – Raison non valable | `CANCELLED` | `UNDETERMINED` | SAFE | INSUFFICIENT |
| **30** | **Payée** | **`NOT_OBSERVABLE`** | `UNDETERMINED` | **REVIEW_REQUIRED** | INSUFFICIENT |

**Map version:** `p17b1-outcome-map-1.0.0` → **`p17b1a-outcome-map-1.1.0`**.
The superseded version stays named in code as `VERSION_P17B1` so a persisted
`map_version` can be placed in sequence without consulting git.

**Effect on the store:** orders touching a state the owner has not settled fell
from **248 (41.2%)** to **58 (9.6%)** — exactly the state-30 orders. Outcome
confidence across all 31 states is now **24 SAFE / 1 REVIEW_REQUIRED / 6
UNKNOWN**.

---

## 2. Why this phase had to change an architecture before it could change a map

Until now a single `MappingConfidence` answered two questions: how settled the
**outcome** was, and whether the entry could **name a party**. That worked only
while the two answers agreed.

The owner then approved seven outcomes as settled while approving **no party**
for six of them. Promoting those entries to SAFE under the old model would have
silently granted them permission to name a party — the precise thing the
approval withheld. The doubt would have been lost in the act of recording the
certainty, and on **24 of 31 states**.

So `AttributionEvidence` now grades the evidence about the **party**:

- **HIGH** — the only level that may name CUSTOMER, SELLER, PLATFORM or CARRIER.
  Two states reach it: 15 "Blacklist" (only the platform can blacklist) and 21
  "Pas de réponse" (the name states the customer was unreachable).
- **MEDIUM** — may assert that **nobody** is answerable, which is a weaker claim
  than accusing somebody, and is where state 16 sits.
- **LOW / INSUFFICIENT** — act on nothing.

The four levels are not invented: they are the vocabulary the P17-B.1G review
graded its findings in, and the owner's approval was written in them.

`MappingConfidence::mayNameAParty()` was **removed**, not deprecated, so the old
conflation cannot quietly return.

---

## 3. State 16 — why NONE and not UNKNOWN

`NOT_APPLICABLE` closes the question. `UNDETERMINED` leaves it open for someone
to answer later — and the obvious later answer for a duplicate order is "the
customer", which would turn a piece of shop housekeeping into a customer
penalty. A duplicate is **void**, not anybody's failure.

MEDIUM evidence licenses the "nobody" claim and refuses to license a named one.
Mutations `NONE → UNKNOWN` and `NONE → CUSTOMER` are both caught.

---

## 4. State 30 — the negative control

**Refused, and its outcome withdrawn** from `PAYMENT_COLLECTED` to
`NOT_OBSERVABLE`. It is now the only state awaiting an owner decision.

The evidence, unchanged since P17-B.1G:

- 58 events, **one operator**, **one day**, over nine hours — beginning **43
  minutes** after that operator's profile gained closure-phase permission;
- all 58 orders **already held money** before it;
- **190** money-carrying orders never reached it;
- of 94 orders delivered before that day, 57 got it; of 50 delivered after,
  **one** — while deliveries continued for two more months.

It is a discontinued administrative batch, not a payment record.

**Six independent protections**, each mutation-tested:

| | |
|---|---|
| the map | `NOT_OBSERVABLE`, `REVIEW_REQUIRED` |
| `outcome_unresolved_state_promoted` | ERROR if it is ever marked settled |
| `outcome_unresolved_state_claims_payment` | ERROR if it claims payment, delivery **or** closure |
| test 692 | pins all four forbidden outcomes plus `statesAwaitingOwner() === [30]` |
| test 695 | the outcome layer reads neither `total_paid_real` nor `->paid` nor `Db::` |
| observer suite | production shows **0** events read as payment and **58** as unreadable |

The `paid` flag says 0 while the name says "Payée"; 58 of its orders carry
money. **Neither promoted it.**

---

## 5. Why no seller can be penalised

Unchanged and re-verified. The map **never proposes SELLER** at any confidence.
`AttributionPolicy` additionally requires an identified seller, recorded
involvement, and an outcome at or after collection — three conditions, each
necessary alone.

Seven of the eight activated states end **before goods leave**, so no seller
could answer for them even in principle. **State 7 is the honest exception**: a
refund happens after delivery, so a genuinely involved seller could answer for
one. Nothing is weakened — production holds zero seller involvement, the map
proposes nobody, and the refusal stands whenever involvement or identity is
absent. The tests say so explicitly rather than making a blanket claim that
would have been false.

`outcome_reachable_from_seller_scoring` guards the direction that matters: the
outcome layer must not become an input to anything that ranks. The only ranking
code in the module is the pure, isolated `src/Simulation` experiment, which has
**zero** database references and is already guarded by
`simulation_reachable_from_production`.

---

## 6. Provenance, and no backfill

Schema **25 is unchanged** and already records everything §10 asks for: which
order, which state, which history event, what outcome, what attribution, which
map version, and when. **No migration was added** — an empty one would invent a
version to describe a change that is entirely in code.

**Nothing was backfilled.** Sweeping 602 orders through a brand-new mapping
version would manufacture exactly the confident history this work exists to
avoid. The log still holds **0 rows**.

The mapping version is part of the idempotency fingerprint, so the same event
observed under 1.0.0 and 1.1.0 yields **two facts, not one overwritten one** —
which is how a re-reading of history stays legible beside the original.

---

## 7. State 8 — the translation defect

French reads "1 Annulé - Numéro non valide". Arabic reads **"خطأ في الدفع"** —
payment error. The state is `PS_OS_ERROR`. Operators reading different languages
are told different things about the same order.

This phase **documents and diagnoses** it and rewrites nothing. The mapping is
`CANCELLED` / `UNDETERMINED` either way, so the defect does not block
activation, and the Arabic label is never read as attribution evidence.

`order_state_semantic_translation_conflict` reports **7 states** where the
Arabic label calls the order a payment matter and the French one does not: 1, 2,
8, 9, 11, 12, 13. One direction only — flagging the reverse would report
"Payée", untranslated and identical in both languages, as a contradiction it is
not. **WARNING**, and it clears itself when somebody fixes a label.

---

## 8. Diagnostics

**21 outcome checks** (13 from P17-B.1 + 8 new), **692 total, 0 errors.**

Four warnings: the three known pre-existing ones, plus the new translation
conflict. No existing warning was promoted to an error.

`outcome_mapping_logic_duplicated` first fired on three files that switch on a
`$status` of their own — batch status, availability type, stock status. It now
requires the file to mention order states at all. **Those were my false
positives, not findings.**

---

## 9. Tests and mutations

**21 new tests, 445 assertions. 14 727 total, 0 failing.**

Each activated state is pinned **by id**, because the decision was taken per id.

Two existing tests pinned the superseded single-gate invariant and were
**restated, not weakened**. Test 681 is now strictly stronger: it proves a
settled outcome cannot license a party at *any* of the three confidence levels.

**16 of 16 mutations caught.** Two needed work:

- **#12** — the observer deciding state 30 for itself — survived the unit suite,
  which runs against `test_` stubs and cannot drive an observer that needs real
  order history. It is caught by a live observer suite that asks production
  directly. Not a false pass: the guarantee was held, and no DB-free test could
  reach the code holding it.
- **#15** — the repository trusting caller-supplied evidence — survived because
  every other layer was covered and the **last** one was not. A caller bypassing
  `AttributionPolicy` reaches it directly. The repository now reads the evidence
  back out of the governed map, and a test proves it refuses a caller asserting
  HIGH on state 17 while still admitting state 21's genuinely HIGH evidence.

Mutations 11 and 12 also had **two call sites each** (`analyse()` and
`observeOrder()`); the harness refused the partial mutation rather than
reporting a false catch — the GEO-DATA-1C lesson holding.

---

## 10. Live verification

Every check passed, on production, with **zero fingerprint drift** across
`orders`, `order_history`, `order_state`, `order_state_lang`, `address`,
`stock_available`, offers, batches, movements, cooperative geography,
allocation, reservations, fulfilments, settlements, returns and shipments.

One real historical order (#237, which passed through state 17) was observed:
3 facts written, re-observation wrote **0** and skipped 3, every row carrying
`p17b1a-outcome-map-1.1.0`, state 17 persisted as `cancelled / undetermined /
safe`. **Fixtures removed; residue zero.** No order created, none rewritten.
Observation mode still `observe`.

---

## 11. Remaining governance gap — documented, not built

**Cancellation reasons do not exist as structured data.** The workflow module's
transition screen has no reason field; its 1060 log notes reduce to sixteen
machine-generated strings; no `reason` column anywhere in the database applies
to an order cancellation.

Until that changes, 142 orders across states 17 and 22 keep an
`UNDETERMINED` party **for ever** — no amount of analysis recovers a reason
nobody wrote down.

A future phase should first inspect the real operational workflow and define the
**smallest** governed taxonomy that fits it. It must not adopt a list proposed
in advance. Critically, future cancellation data should separate:

**OUTCOME · REASON · RESPONSIBLE PARTY · EVIDENCE · ACTOR WHO RECORDED IT ·
TIMESTAMP**

Those are six different facts. This phase has three of them; the missing three
are why attribution stops here.
