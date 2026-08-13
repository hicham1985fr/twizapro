# SSP-0 — State machines

Module `twizasolidarity` 1.6.0 · schema 16 · 2026-08-08

Two lifecycles matter to the self-service workstream. **One already exists and
is not changed. One does not exist and is specified here.** Nothing below is
implemented.

---

## 1. Three machines already exist and are reused unchanged

The SSP-0 audit found working, tested state machines for three of the concepts
a seller platform normally has to invent. They are reused **as they are**.

| Concept | Owner | States |
| --- | --- | --- |
| Cooperative account | `CooperativeStatus` | `draft` `pending_review` `approved` `suspended` `archived` |
| Cooperative verification | `VerificationStatus` | `unverified` `pending` `verified` `rejected` `expired` |
| Cooperative product offer | `OfferStatus` | `draft` `pending_review` `approved` `suspended` `archived` |

Inventing parallel vocabularies for these — `active`/`blocked`/`closed`, or a
nine-state product lifecycle — was considered and rejected. Each would have
duplicated a tested transition table, and duplication is how two systems come
to disagree about the same fact.

---

## 2. `CooperativeProductOffer` — unchanged, stated explicitly

```
draft  ⇄  pending_review  →  approved  ⇄  suspended  →  archived  →  draft
```

Transitions, exactly as `OfferStatus::transitions()` already returns them:

| From | To |
| --- | --- |
| `draft` | `pending_review`, `archived` |
| `pending_review` | `draft`, `approved`, `archived` |
| `approved` | `suspended`, `archived` |
| `suspended` | `approved`, `archived` |
| `archived` | `draft` |

### Who may do what

| Actor | May |
| --- | --- |
| **Cooperative** | edit its own offer while `draft`; `draft → pending_review` |
| **TWIZA employee** | `pending_review → approved`; `pending_review → draft` (changes requested); `approved ⇄ suspended`; anything `→ archived`; `archived → draft` |
| **System** | nothing — no transition is automatic |

**Every transition except `draft → pending_review` requires an employee.**

### Answers to the questions SSP-0 was asked

- **Irreversible transitions:** none. `archived → draft` exists deliberately, so
  an archival is never a trap.
- **May an approved offer be suspended?** Yes — `approved → suspended` is in the
  table today, and `CooperativeStateCascade` already exercises the same idea
  when a cooperative is suspended.
- **"Changes requested" is not a sixth state.** It is `pending_review → draft`
  carrying a stored reason. Adding a state would have rewritten accepted P4
  semantics to express something the existing transition already expresses.
- **What happens when the underlying catalogue product goes inactive?** Today,
  **nothing** — the eligibility read never checks `product.active`. Under D6 /
  ADR-208 the offer becomes **operationally ineligible by derivation**, and
  `OfferStatus` is left alone. The cooperative's commercial state survives a
  merchandising decision it did not make.

**Two additive fields are proposed and not implemented:** `review_reason` and
`submitted_at`. No existing column changes meaning.

---

## 3. `ts_product_proposal` — the one new machine

Nothing in the repository can represent a product that does not yet exist. Every
existing entity keys on an `id_product` that is already there. That is why this
machine is new, and it is kept as small as the operation allows.

```
draft ──→ submitted ──→ under_review ──┬──→ approved ──→ materialized
  ↑                          │         │
  │                          ├──→ changes_requested ──┐
  │                          │                        │
  │                          └──→ rejected            │
  └──────────────────────────────────────────────────┘
                    withdrawn  ←── draft | submitted
```

| Transition | Actor | Irreversible |
| --- | --- | --- |
| `draft → submitted` | cooperative | no |
| `draft → withdrawn` · `submitted → withdrawn` | cooperative | yes |
| `submitted → under_review` | **employee** | no |
| `under_review → changes_requested` | **employee** | no |
| `changes_requested → submitted` | cooperative | no |
| `under_review → approved` | **employee** | **yes** |
| `under_review → rejected` | **employee** | **yes** |
| `approved → materialized` | **employee** | **yes** |

### Why each state earns its place

- **`changes_requested`** — a proposal carries prose and media. Asking for a
  correction is the ordinary case, not the exception, and folding it into
  `draft` would lose the fact that TWIZA had already looked.
- **`approved` and `materialized` are separate** because a human act in a
  different system stands between them (D1 / ADR-207). Collapsing them would
  record that a catalogue product exists at a moment when it does not.
- **`rejected` is terminal** because it is evidence of a decision. A rejected
  proposal is never deleted.
- **`withdrawn` is terminal** and is the cooperative's only exit.

### What `materialized` requires

`resulting_id_product` is set, non-null, and names a product that exists. Only
then may an accepted proposal seed a `CooperativeProductOffer(status = draft)`
— which is then subject to §2 in full, with no shortcut (ADR-205).

---

## 4. What is deliberately absent

- **No seller-account machine.** `CooperativeStatus` is it.
- **No store machine.** `SalesPointStatus` is it; "incomplete" is computed from
  a completeness rule, never stored.
- **No withdrawal machine.** There is no balance and no commission in this
  model, so there is nothing to withdraw (ADR-155, D8).
- **No publication machine.** `StockPublicationStatus` exists, is governed by
  EXEC-P15 … EXEC-P19, and no self-service path reaches it.

## Effective supply eligibility is not a machine (SSP-3A, 2026-08-11)

It looks like a state and it is not one. `OfferSupplyEligibility` has no
transitions, no stored column and no events: it is a **function of** the offer
machine, the cooperative machine and one catalogue fact this module does not own.

A deactivated product therefore causes **no transition**. `OfferStatus`,
`eligibility_status` and `active` are untouched, and reactivating the product
restores effectiveness by itself. That is ADR-208's reasoning and SSP-3A did not
reopen it: mutating an offer on an event owned by PrestaShop would destroy a
commercial state nothing then restores.

The contrast is `CooperativeStateCascade`, which **does** mutate offers — because
a cooperative's state is owned by this module and the change is an act of
governance. Product activity is owned by PrestaShop and is an act of
merchandising. Different owner, different mechanism. See
[SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md) and ADR-212.

## A revision is a second machine, not a sixth state (SSP-3B review, 2026-08-11)

§2 above stays exactly as accepted. The offer machine gains no state and no
transition, and in particular **no `approved → pending_review`** — which is
precisely why the revision model was reached for. Leaving `approved` would clear
`active`, and `OfferSupplyEligibility` would then refuse the offer as
`offer_inactive` merely because somebody proposed a new price.

The proposed revision machine, five states, design only:

```
draft ──→ submitted ──┬──→ approved (terminal, promotes onto the base offer)
  ↑                   ├──→ rejected  (terminal, evidence)
  │                   └──→ conflict  (terminal, the base moved underneath it)
  └── withdrawn (terminal, the cooperative's only exit)
```

**No `changes_requested`.** §3 justified that state on the *product proposal*
machine because a proposal carries prose and media and asking for a correction
is the ordinary case. A revision carries seven numbers; rejection with a reason
followed by a new revision says the same thing without a state.

`conflict` is not workflow decoration. It is the refusal that stops a stale
full-snapshot revision from restoring a value TWIZA has since changed —
refusing rather than merging, for the reason ADR-210 refused to pick a
cooperative for an ambiguous customer.

See [SSP3B_GOVERNANCE_REVIEW.md](SSP3B_GOVERNANCE_REVIEW.md) §12. Not
implemented, and several of its questions are still the owner's.

## The revision machine, as built (SSP-3B, 2026-08-12)

§2 above is unchanged: the offer still has no road back from `approved`, and
that is why a second machine exists rather than a sixth state.

```
draft ──→ submitted ──┬──→ approved   (SSP-4)
  ↑                   ├──→ rejected   (SSP-4)
  │                   └──→ conflict   (SSP-4)
  └── withdrawn (terminal, the cooperative's only exit)
```

**Two of the five transitions are the cooperative's**; the other three are
declared and reached by nothing in this phase. Terminality is a persistence
fact — the unique index that allows one pending revision per offer has to know
which states are pending — so declaring them is not implementing them
(ADR-217). A test asserts that no SSP-3B path produces one, and that the
repository's `transition()` writes a closed column list excluding
`decided_by_employee`, `decided_at` and `decision_reason`.

**Only a draft is mutable.** A submitted revision is what TWIZA is reading; a
terminal one is evidence. Trying again means a new revision with its own
identity and its own audit trail (D8).

**Withdrawal frees the pending slot immediately**, because the generated column
resolves to NULL the moment the status becomes terminal — the state machine and
the index agree by construction rather than by being kept in step.

## The revision machine, as built (SSP-3B, 2026-08-12)

Five states, exactly as the review proposed, and §2 above is unchanged: the
offer machine gained no state and no transition.

```
draft ──→ submitted ──┬──→ approved (SSP-4, promotes onto the offer)
  ↑                   ├──→ rejected  (SSP-4, evidence)
  │                   └──→ conflict  (SSP-4, the base moved underneath it)
  └── withdrawn (the cooperative's only exit, terminal)
```

**`draft → withdrawn` is deliberately absent.** A draft nobody has seen is
abandoned by being replaced, and a second disposal path would mean two ways to
free the pending slot with different audit trails.

**Three of the six states are declared and reached by nothing.** Terminality is
a persistence fact — the unique index that allows one pending revision per offer
has to know which states are pending, and a state the domain has never heard of
cannot be classified. `OfferRevisionStatus::nonTerminal()` and the generated
column in the schema name the same two states, and a test holds them against
each other rather than trusting them to stay in step. No SSP-3B path produces
`approved`, `rejected` or `conflict` (ADR-217).

**Only a draft is mutable.** A submitted revision is what TWIZA is reading, and
a terminal one is evidence (D8). A cooperative wanting another attempt creates a
new revision with its own identity and its own trail.

See [SSP3B_REVISIONS.md](SSP3B_REVISIONS.md) and ADR-213.

## The three review states are reachable now (SSP-4, 2026-08-13)

SSP-3B declared `approved`, `rejected` and `conflict` and reached none of them.
SSP-4 is the only thing that reaches them, and only through one employee-side
service.

```
submitted ──┬──→ approved   promotes eight columns onto the offer
            ├──→ rejected   offer untouched, reason required
            └──→ conflict   base moved; offer untouched, nothing merged
```

All three are terminal, as they always were, and all three record
`decided_by_employee`, `decided_at` and `decision_reason`. `withdrawn` remains
the cooperative's exit and records no employee — the one terminal state that is
not TWIZA's act.

**The transition is guarded by its own expected status.** The close carries
`revision_status = 'submitted'` in its WHERE clause, so a second reviewer
writes zero rows and reads back the first decision unchanged. The state machine
and the concurrency guarantee are the same statement.

**The offer machine is still untouched.** `approved` still leads only to
`suspended` or `archived`. A promotion changes commercial terms; it moves no
offer status, which is precisely why the revision machine exists (ADR-213).

## The product-proposal machine is built (SSP-5, 2026-08-13)

§3 above is implemented unchanged — all eight states, the same transition table,
the same actors. `ProductProposalStatus` is the code and a test holds it against
the specification above, transition by transition.

Two things §3 described that are now enforced by the database rather than by
intention:

- **one open proposal per cooperative per name**, via a generated column over
  the non-terminal states and a UNIQUE index — the ADR-211 pattern, keyed on the
  cooperative and the normalised name because the product does not exist yet;
- **one proposal per materialised product**, so a catalogue row's provenance
  cannot be ambiguous.

`approved → materialized` is the only transition that touches anything outside
this table, and what it touches is a **draft** offer. It never creates a
catalogue product: that is an employee's act in PrestaShop's own screens, and
ADR-221 made the absence of a catalogue writer something a diagnostic checks.
