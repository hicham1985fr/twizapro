# SSP-3B — Cooperative offer revision model — GOVERNANCE REVIEW

**Phase.** SSP-3B (review only). **Date.** 2026-08-11.
**Status.** review complete — **owner decisions required**.
**Nothing was implemented.** No schema, no migration, no version change, no
controller, no service, no template, no configuration, no business-data write.

This document is evidence and design. It establishes no decision that the owner
has not already taken; where a question is the owner's, it is returned as such
rather than answered here.

---

## 1. What an offer is today, reconstructed from the repository

One table, `ts_cooperative_product_offer`, one row per
(cooperative × product × combination) enforced by
`uq_ts_offer_coop_product_attr`. One live row on this installation: **#289**.

| Column | Class | Notes |
|---|---|---|
| `id_…_offer`, `code` | **A — identity** | `code` unique; referenced by batches |
| `id_ts_cooperative` | **A — identity** | the tenant; snapshotted into every batch |
| `id_product`, `id_product_attribute` | **A — identity** | snapshotted into every batch |
| `purchase_price`, `currency_iso` | **B — cooperative-proposed term** | journalled to `ts_offer_price_history`; snapshotted at receiving |
| `minimum_quantity`, `maximum_quantity` | **B** | validated, not snapshotted anywhere |
| `preparation_days_min` / `_max` | **B** | read by availability's preparation answer |
| `production_capacity_quantity` / `_period` | **B** | displayed; not yet an operational limit |
| `default_supply_mode` | **B** | snapshotted into the batch **and** the settlement line |
| `status` | **D — governance state** | `OfferStatus`; employee-controlled except `draft → pending_review` |
| `eligibility_status` | **D — governance state** | `OfferEligibility`; never derived, always recorded |
| `active` | **D — governance state** | only `approved` may be active; `CooperativeStateCascade` clears it |
| `notes_internal` | **C — TWIZA-controlled** | the cascade appends to it; the name says who it is for |
| `created_at`, `updated_at` | **G — operational metadata** | `updated_at` is the only change marker that exists |

Two classes have **no column at all** and that is deliberate:

- **E — derived eligibility.** `OfferSupplyEligibility` (SSP-3A, ADR-208/212).
  Effective supply eligibility is computed on every read and stored nowhere.
- **F — historical value.** Held downstream, never on the offer. See §3.

**H — unclear, governance decision required:** `notes_internal` (is a
cooperative ever allowed to write to it?) and `currency_iso` (fixed at MAD by
`OfferValidator` and by an integrity check, so a "revision" of it is a
different conversation).

### Consumers of the offer's commercial terms

| Consumer | Reads | Which value |
|---|---|---|
| `AvailabilityRepository::supplyOffers()` | terms + eligibility facts | **current** |
| `ReplenishmentOfferSelectionService::eligibleOffers()` | terms, sorts by price | **current** |
| `ReplenishmentOfferSelectionService::validateSelection()` | eligibility facts | **current** |
| `OfferRepository::search()` (BO) | everything | **current** |
| `CooperativeSpaceRepository::offers()` → read model | terms + eligibility facts | **current** |
| `ReceivingCommitService::createBatch()` | price, currency, supply mode | **current → frozen** |
| `ShipmentRepository` | price, product identity | **current** at draft |
| `ReplenishmentOfferSelectionService::quote()` | price | **current → copied** to `quoted_purchase_price` |
| `SettlementCalculationService` | — | **batch snapshot only** |
| `OfferSelectionPolicy` | price, for cheapest-first | **current** |

---

## 2. The current state machine, and the one transition that does not exist

```
draft ⇄ pending_review → approved ⇄ suspended → archived → draft
```

`OfferStatus::transitions()` returns, verbatim:

| From | To |
|---|---|
| `draft` | `pending_review`, `archived` |
| `pending_review` | `draft`, `approved`, `archived` |
| `approved` | **`suspended`, `archived`** |
| `suspended` | `approved`, `archived` |
| `archived` | `draft` |

**There is no `approved → pending_review`.** This is not an oversight —
SSP-0 §2 states the machine explicitly and rejects a sixth state, and SSP-3A's
authorisation excluded that transition by name.

---

## 3. Historical safety — the mandatory question, answered from source

**Where the price freezes.** `ReceivingCommitService` reads the offer's
**current** `purchase_price` and writes it into the batch as
`purchase_price_snapshot`, together with `currency_iso_snapshot`,
`supply_mode_snapshot`, `id_ts_cooperative_snapshot`, `id_product_snapshot` and
`id_product_attribute_snapshot`. That is the moment commercial truth stops
being a reference and becomes a value.

**The snapshot is write-once.** `StockRepository::updateBatch()` writes an
explicit whitelist — lot reference, production date, expiry date, block reason,
internal notes, `updated_at`. **No `*_snapshot` column appears in it**, and no
other statement in the module writes `purchase_price_snapshot` outside
`createBatch()`.

**Money reads the snapshot, never the offer.** `SettlementRepository` joins the
batch and selects `b.purchase_price_snapshot`;
`SettlementCalculationService` sets the settlement line's
`unit_purchase_price` from that value. A diagnostic,
`settlement_line_price_not_batch_snapshot` (**ERROR**), fails if a line's price
is anything other than its batch's snapshot (ADR-156). Reversals recompute from
the settlement line, not from the offer.

**Reservations and fulfilment carry no price at all** — `ts_stock_reservation`,
`ts_stock_reservation_item`, `ts_fulfillment_allocation` and
`ts_order_fulfillment` hold quantities and statuses only. They are structurally
incapable of being affected by a price change.

### Answers

| Question | Answer | Evidence |
|---|---|---|
| Is `purchase_price` snapshotted into a batch? | **Yes**, at receiving commit | `ReceivingCommitService` |
| Can changing the offer price affect an existing batch? | **No** | `updateBatch()` whitelist excludes snapshots |
| …an existing reservation? | **No** | no price column exists |
| …an existing fulfilment? | **No** | no price column exists |
| …settlement calculation? | **No** | lines price from the batch snapshot; ERROR check enforces it |
| Which rows retain historical commercial truth? | batch snapshots, settlement lines, reversal lines, `ts_offer_price_history`, `quoted_purchase_price` | — |
| Which consumers read CURRENT offer values? | availability, replenishment selection + revalidation, BO search, cooperative space, receiving-at-commit, shipment draft, offer selection sort | §1 table |
| Could approving a revision retroactively change money? | **No** | every financial row is a snapshot; the only ERROR-level tie is line↔batch |

**There is already a precedent for exactly this problem.**
`ts_replenishment_request_item.quoted_purchase_price` freezes an offer's price
at quote time, and `ReplenishmentReconciliationService` reports
`snapshot_without_explanation` when the quote and the current offer differ —
explicitly **not** as an error, because "a price can legitimately change after
approval, and the frozen snapshot is the point" (ADR-147). SSP-3B is the same
shape, one level up.

---

## 4. Architecture comparison

### Model A — mutate the offer and return it to review

**Not expressible in the accepted state machine.** It requires
`approved → pending_review`, which `OfferStatus::transitions()` does not
contain. Adding it has a cascade that defeats the owner's invariant outright:

- leaving `approved` makes `OfferStatus::canBeActive()` false;
- `active` must therefore go to 0;
- `OfferSupplyEligibility` then returns `offer_inactive`;
- **all five SSP-3A consumers drop the offer** the moment a cooperative
  proposes a price change.

That is precisely "the approved offer becomes unusable merely because a
revision exists". It also destroys the approved terms before anyone has agreed
to the new ones. **Rejected on evidence, not on preference.**

### Model B — pending revision beside an untouched approved offer

The base row is not written while a revision is pending, so:

- **the five SSP-3A consumers need zero change** — a revision is simply not an
  offer, and contributes no facts to `OfferSupplyEligibility`;
- historical safety is already guaranteed by §3 and needs nothing new;
- `uq_ts_offer_coop_product_attr` is untouched;
- ADR-212's "one rule, five call sites" contract is not reopened.

Cost: one additive table, one promotion path, one staleness rule (§5).

### Model C — immutable approved versions with a pointer

Theoretically the strongest, and it buys **nothing this module does not
already have**: §3 proves historical truth is preserved by snapshotting at the
batch, not by versioning the offer. In exchange it would require every one of
the five SSP-3A consumers to resolve "the current approved version" — reopening
the contract SSP-3A just closed — plus a migration that invents a version row
for every existing offer, which is fabricated history.

**Keep C in reserve.** It becomes the right answer if terms ever need
*effective dating* — "this price applies from the 1st" — which no requirement
states today.

### Recommendation

**Model B**, with Model C named as the documented escape hatch.

---

## 5. Persistence options

| | A — full proposed snapshot | B — header + changed-field rows | C — version table + pointer | D — reuse the offer table |
|---|---|---|---|---|
| Migration | one additive table | two tables | table + column + backfill | none |
| Historical safety | inherited from §3 | inherited | strongest, unneeded | **breaks the invariant** |
| Query complexity | trivial | decoder per field type | join on every read | trivial |
| Concurrency | one row to lock | N rows | version chain | contended |
| Auditability | the row *is* the before/after | reconstruct to read | excellent | none |
| SSP-3A integration | **zero change** | zero change | **all five consumers change** | zero change |
| Compatibility with #289 | no backfill | no backfill | invents history | — |

**Recommended: A — one `ts_cooperative_product_offer_revision` table holding the
full proposed term set.** It matches how this module stores every other
proposed-or-frozen fact (batch snapshots, settlement lines, publication lines,
`quoted_purchase_price`): a full value, not a delta. A field-delta table would
need a type decoder per field and would make the stale-base problem harder
rather than easier, because a partial revision cannot be compared to a base as
one fingerprint.

The diff shown to an employee is **computed** from base vs revision, not stored.

---

## 6. The stale-revision problem

```
T0  approved: price 60, capacity 100
T1  cooperative creates R1: price 80, capacity 100
T2  TWIZA changes capacity to 50 on the base offer
T3  employee approves R1
```

With a full-snapshot revision and a naive promotion, **R1 restores capacity 100**
— a value nobody currently intends. This must be refused, not merged.

**Recommended rule, following repository convention:** the revision stores a
`base_fingerprint` — a hash over the base offer's commercial terms taken at
revision creation. Approval recomputes it under `FOR UPDATE` and **refuses on
mismatch** with a named outcome (`revision_conflict`), returning the revision to
the cooperative rather than guessing.

Why a fingerprint rather than `expected_updated_at`: the module already uses
`payload_fingerprint` this way in the ledger, and `updated_at` moves for reasons
that are not term changes — `CooperativeStateCascade` touches it when it clears
`active`, which is a governance act, not a change to the terms under review.

Why refuse rather than merge: merging is choosing on the cooperative's behalf,
which is the exact reasoning ADR-210 used when it refused to pick a cooperative
for an ambiguous customer.

### Concurrency, from the module's existing idioms

- **Locking.** `SELECT … FOR UPDATE` on the base offer *and* the revision, in
  one transaction, ascending by id (ADR-059), using `executeS()` not
  `getValue()` (ADR-118).
- **Two reviewers racing.** The loser finds the revision no longer `submitted`
  and is refused; the lock serialises them.
- **One pending revision per offer** would be enforced the way ADR-211 enforced
  one live membership: a generated STORED column holding the offer id only
  while the revision is pending, plus a UNIQUE index over it. MySQL has no
  partial unique index and this is the smallest equivalent.
- **Duplicate submission / idempotency.** `ts_ssp_audit_event.operation_key` is
  already UNIQUE and derived by `sha1()` in `SspAuditService`. The same derivation
  gives submission idempotency without a new mechanism.

---

## 7. Price-history attribution — the known gate, verified

**Verified from source.** `ts_offer_price_history` has exactly one actor
column: `changed_by_employee INT UNSIGNED NOT NULL DEFAULT 0`. There is no
actor type and no customer column. `OfferRepository::save()` writes
`max(0, $employeeId)`, so an SSP-originated call would record **0** — which
reads as "unknown", not as "a cooperative".

The live row for offer #289 is `changed_by_employee = 1`, `old_price = NULL`,
`new_price = 60.000000` — an employee creating the opening price, correctly
attributed.

**Model B resolves the gate by construction.** A cooperative never writes a
price; it writes a *revision*. `ts_offer_price_history` records the price
becoming **operational**, and that only ever happens because a TWIZA employee
approved it — so the employee is the truthful actor for that row. Nothing false
is recorded, and `OFFER_PRICE_HISTORY` stays in
`CooperativeAccessPolicy::neverWritableResources()` where it already is.

**Two different facts, deliberately kept apart:**

| | `ts_offer_price_history` | `ts_ssp_audit_event` |
|---|---|---|
| Question | what did this offer cost, and when | who did what, through which policy, and was it allowed |
| Actor | the employee who made it operational | the customer, role and cooperative — or the employee |
| Mutability | append-only commercial evidence | append-only security evidence |

**Minimum safe design, and it is small:** add nothing to the actor model. If
provenance linkage is wanted, the one additive, non-breaking option is a
nullable `id_ts_offer_revision` column on the price history, so a row can point
at the proposal it came from. `ActorType` is **not** widened — ADR-204 holds.

**What must never happen:** SSP calling `OfferRepository::save()`. That method
writes the whole row including `status`, `eligibility_status` and `active` from
its `$data` array. It is an employee-facing writer and is a mass-assignment
hazard the moment a customer-facing path reaches it.

---

## 8. Interaction with SSP-3A

**The canonical rule is not touched, extended, wrapped or duplicated.**

A pending revision is **not an offer**. It supplies none of the eight facts in
`OfferSupplyEligibility::requiredFields()` and must never be joined by any of
the five consumers. The base offer's own facts decide, exactly as today.

| Edge case | Effect |
|---|---|
| product becomes inactive while a revision is pending | offer refused `product_inactive`; the revision is unaffected and still reviewable |
| cooperative suspended | `CooperativeStateCascade` clears `active` → `offer_inactive`; the revision is unaffected |
| offer suspended | `offer_not_approved`; whether a revision may still be submitted is **an owner decision** |
| product missing | `product_missing`; approving a revision on a deleted product should be refused at approval |
| revision proposes capacity 0 | **no operational effect while pending**; whether it may be proposed at all is an owner decision (§11 Q12) |
| revision proposes made-to-order | no operational effect while pending |
| revision min/max inconsistent | rejected by validation at submission, not at approval |

**A pending revision must never become a second supply offer.** The evidence
for this is `uq_ts_offer_coop_product_attr`: one offer per
cooperative × product × combination is an accepted invariant, and a revision
that could supply would be a second one.

---

## 9. Tenant isolation for the first write surface

**The invariant.** The authenticated Customer session determines the
cooperative. A cooperative identifier arriving in GET, POST, REQUEST, a hidden
field, a route parameter or an AJAX payload is **never** read. A *resource*
identifier may arrive from the request; ownership is then verified against the
resolved context before the row is read or written.

`CooperativeAccessPolicy::describe()` already states this: *"A client-supplied
identifier may name a row. It can never establish the context that judges it."*

### What already exists

- `CooperativeContextService::resolve()` reads PrestaShop's own session and
  checks `isLogged()`, never an id alone.
- `mayWrite()` exists and fails closed: anything not in `writableResources()` is
  refused as `read_only_from_ssp`.
- `writableResources()` already returns `OFFER` and `PRODUCT_PROPOSAL` —
  written in SSP-1 for exactly this phase.
- `neverWritableResources()` already blocks the ledger, receiving, reservation,
  fulfilment, settlement, return, publication, parity, catalogue product,
  replenishment, price history, membership and the audit log itself.
- The front controller sets `$auth = true` and `$ssl = true` and builds its own
  `authRedirection` from the module link, so a crafted `back` cannot ride along.

### Three gaps SSP-3B must close

1. **`OwnedResource` has no revision type.** An unknown type is refused today,
   which is correct — but it means a revision resource must be added
   deliberately, with a class and an owner column, not improvised.
2. **The role model has no action dimension.** `CooperativeRole::mayReach()`
   answers *role × resource*. It cannot express "operator may edit a draft but
   may not submit it", which is the policy §10 proposes. This needs an explicit
   decision: extend the policy with an action, or express submission as an
   owner-only resource. **This is the single largest structural finding of the
   review.**
3. **No write-side threat coverage exists yet**, because no write exists.

| Threat | Mitigation to design |
|---|---|
| IDOR | resource id from the request → `mayWrite(context, revision, ownerOf(row))` before anything else |
| Mass assignment | an explicit field whitelist per state; never `save()`; `status`/`eligibility_status`/`active` never accepted from a request |
| CSRF | PrestaShop's front token on every POST; no state change on GET |
| Replay / duplicate submit | derived `operation_key`, UNIQUE, as `SspAuditService` already does |
| Stale form | `base_fingerprint` (§6) refuses rather than merges |
| Cross-tenant resource id | ownership re-checked from the row, never from the form |
| Role escalation | approval is employee-only and lives in the BO, not behind a front-office flag |

---

## 10. Roles — the proposed policy, checked against the code

| Action | operator | owner | employee |
|---|---|---|---|
| create a draft revision | proposed **yes** | yes | n/a |
| edit its own draft | proposed **yes** | yes | n/a |
| submit / resubmit | proposed **no** | proposed **yes** | n/a |
| withdraw before review | — | proposed **yes** (owner decision) | n/a |
| approve / reject | **never** | **never** | yes |
| suspend operational supply | **never** | **never** | yes, today |
| touch another cooperative | **never** | **never** | n/a |
| publish inventory, catalogue, sale price | **never** | **never** | outside SSP |

Compatible with the code **except** the operator/owner split on submission,
which the current policy cannot express (§9 gap 2). `ownerOnlyResources()`
today contains only `COOPERATIVE_DOCUMENT` and `SETTLEMENT`.

**The cooperative must not approve its own revision.** Structurally guaranteed
today: approval is a BO action and `mayWrite()` refuses every employee-class
resource from a customer context.

---

## 11. Reapproval matrix — proposed, for owner confirmation

| Field | Current owner | Coop may propose | Editable while draft | Editable after submission | Requires TWIZA reapproval | May change on the approved record | Historical impact | Rationale |
|---|---|---|---|---|---|---|---|---|
| `purchase_price` | TWIZA approves | **yes** | yes | no | **yes** | only via approval | none — batches keep their snapshot | it is money |
| `currency_iso` | TWIZA | no | no | no | n/a | no | — | fixed MAD by validator + integrity check |
| `preparation_days_min/_max` | TWIZA approves | **yes** | yes | no | **yes** | only via approval | none | a customer-facing promise |
| `production_capacity_*` | TWIZA approves | **yes** | yes | no | **yes** | only via approval | none | drives planning |
| `minimum_quantity` | TWIZA approves | **yes** | yes | no | **yes** | only via approval | none | a commercial term |
| `maximum_quantity` | TWIZA approves | **yes** | yes | no | **yes** | only via approval | none | a commercial term |
| `default_supply_mode` | TWIZA approves | **yes** | yes | no | **yes** | only via approval | **snapshotted into batch and settlement line** | changes who owns the goods |
| `id_product` | TWIZA | **no** | no | no | n/a | **no** | would orphan batches | see below |
| `id_product_attribute` | TWIZA | **no** | no | no | n/a | **no** | would orphan batches | see below |
| `id_ts_cooperative` | TWIZA | **no** | no | no | n/a | **no** | would orphan batches | see below |
| `status`, `eligibility_status`, `active` | TWIZA | **no** | no | no | n/a | employee only | — | governance state, not terms |
| `code` | TWIZA | **no** | no | no | n/a | no | unique, referenced | identity |
| `notes_internal` | TWIZA | **unclear** | — | — | — | — | — | **owner decision** |

**Identity is not revisable — proven, not preferred.** Changing product,
combination or cooperative on an existing offer would contradict
`uq_ts_offer_coop_product_attr` and would silently reinterpret every batch,
settlement line and reversal that snapshotted the old identity. A cooperative
wanting to supply a different product creates a **different offer**; the unique
key already models that correctly.

---

## 12. Revision state machine — proposed minimum

```
draft ──→ submitted ──┬──→ approved (terminal, promotes)
  ↑                   ├──→ rejected  (terminal, evidence)
  │                   └──→ conflict  (terminal, base moved)
  └── withdrawn (terminal, cooperative's only exit)
```

Five states. Deliberately **not** six: there is no `changes_requested`. On the
*product proposal* machine SSP-0 justified that state because a proposal
carries prose and media and asking for a correction is the ordinary case. A
revision carries seven numbers. Rejection with a reason, followed by a new
revision, says the same thing without a state.

| Question | Proposed answer | Category |
|---|---|---|
| operator creates a draft? | yes | owner decision |
| operator edits a draft? | yes | owner decision |
| owner submits? | yes | owner decision |
| owner withdraws before review? | yes | owner decision |
| cooperative edits after submission? | **no** — a submitted revision is what the employee is reading | recommendation |
| what does rejection mean? | terminal evidence; never deleted | follows SSP-0's `rejected` |
| rejected → edit and resubmit? | **no** — create a new revision | owner decision |
| what happens on approval? | terms promoted onto the base offer in one transaction; price journalled if it moved; revision becomes immutable | recommendation |
| what happens to the old terms? | they are already preserved — in the price journal and in every batch snapshot | **proven**, §3 |
| immutable after approval? | yes | recommendation |
| two pending revisions? | **no** — DB-enforced | owner decision, recommendation is no |
| two reviewers racing? | `FOR UPDATE` serialises; loser refused | recommendation |
| approval when the base moved? | **refused** as `conflict` | recommendation |
| duplicate submission? | derived UNIQUE `operation_key` | recommendation |

**The base offer's `status` never changes because a revision exists.** It stays
`approved` and `active`, and keeps supplying under its approved terms — which
is the owner's stated invariant, and is achievable precisely because Model B
does not touch the base row.

---

## 13. Audit — reuse, do not rebuild

`ts_ssp_audit_event` already carries everything this needs: `operation_key`
(UNIQUE, idempotent), `action`, `id_customer`, `id_ts_cooperative`, `role`,
`id_employee`, `resource_type`, `resource_id`, `outcome`, `reason`,
`policy_version`, `occurred_at`, `created_at`. **No second audit framework.**

| Event | Actor | Resource | Outcome recorded |
|---|---|---|---|
| `offer_revision.created` | customer | revision | recorded |
| `offer_revision.updated` | customer | revision | recorded |
| `offer_revision.submitted` | customer (owner) | revision | recorded |
| `offer_revision.submission_denied` | customer | revision | **refused, with reason** |
| `offer_revision.withdrawn` | customer (owner) | revision | recorded |
| `offer_revision.approved` | **employee** | revision | recorded |
| `offer_revision.rejected` | **employee** | revision | recorded |
| `offer_revision.conflict` | employee | revision | **refused, with reason** |

**Refusals are recorded, not only successes** — SSP-1 built the `outcome` and
`reason` columns for exactly that, and a refusal is the row an incident is read
through.

**No old/new values in the audit table.** The revision row *is* the proposed
value and the base offer *is* the current one; the event points at the revision
by `resource_id`. Copying values into the audit log would duplicate commercial
data into a security table and drag PII rules across a boundary ADR-109 drew.
No customer name, email, address or IP — the table already forbids them.

---

## 14. UI — design only, nothing built

**Cooperative side.** Approved terms and proposed terms shown **separately and
labelled**, never merged into one form that implies the new numbers are live. An
explicit status line, and a sentence saying why a proposal is not operational
yet. Actions rendered only when the role and the state permit — and **no
disabled placeholder buttons for capabilities that do not exist**, which is the
rule SSP-2 already follows by shipping sentences instead of greyed controls. No
sale price. No inventory. No approval control.

**TWIZA back office.** Current terms, proposed terms, and a **computed
field-by-field diff**; who submitted it and when; the offer's price history for
context; approve and reject; and a conflict banner when `base_fingerprint` no
longer matches, which must block approval rather than warn beside it.

---

## 15. Future schema — design only, NOT implemented

Stated precisely so the eventual migration is reviewed, not improvised. **No
migration file exists and none was created.**

```
ts_cooperative_product_offer_revision
  id_ts_offer_revision            INT UNSIGNED AUTO_INCREMENT
  code                            VARCHAR(32)  NOT NULL      -- UNIQUE, module convention
  id_ts_cooperative_product_offer INT UNSIGNED NOT NULL
  id_ts_cooperative               INT UNSIGNED NOT NULL      -- denormalised owner column, for the tenant scope
  revision_status                 VARCHAR(16)  NOT NULL DEFAULT 'draft'
  -- the full proposed term set, same types as the offer
  purchase_price                  DECIMAL(20,6) NOT NULL
  currency_iso                    CHAR(3)       NOT NULL DEFAULT 'MAD'
  minimum_quantity                INT UNSIGNED  NOT NULL DEFAULT 1
  maximum_quantity                INT UNSIGNED  NULL
  preparation_days_min            INT UNSIGNED  NOT NULL DEFAULT 0
  preparation_days_max            INT UNSIGNED  NOT NULL DEFAULT 0
  production_capacity_quantity    INT UNSIGNED  NULL
  production_capacity_period      VARCHAR(8)    NULL
  default_supply_mode             VARCHAR(16)   NOT NULL
  -- provenance and staleness
  base_fingerprint                CHAR(64)      NOT NULL     -- over the base terms at creation
  created_by_customer             INT UNSIGNED  NOT NULL
  submitted_by_customer           INT UNSIGNED  NULL
  submitted_at                    DATETIME      NULL
  decided_by_employee             INT UNSIGNED  NULL
  decided_at                      DATETIME      NULL
  decision_reason                 VARCHAR(255)  NOT NULL DEFAULT ''
  created_at, updated_at          DATETIME      NOT NULL
  -- one pending revision per offer, the ADR-211 pattern
  pending_offer_key INT UNSIGNED GENERATED ALWAYS AS
      (IF(`revision_status` IN ('draft','submitted'), `id_ts_cooperative_product_offer`, NULL)) STORED
  UNIQUE uq_…_code (code)
  UNIQUE uq_…_pending (pending_offer_key)
  KEY idx_…_offer (id_ts_cooperative_product_offer)
  KEY idx_…_coop (id_ts_cooperative, revision_status)
```

**No foreign keys**, matching module convention: ids are held across boundaries
and integrity is asserted by diagnostics, so a PrestaShop-side deletion reports
rather than cascades (the reasoning `ts_cooperative_user` records for
`id_customer`).

**Migration properties.** Additive only — one `CREATE TABLE IF NOT EXISTS`,
idempotent, schema 19, no column added to any existing table (unless the owner
takes the price-history provenance option in §7, which would be one nullable
column). **No backfill.** Existing offers, #289 included, remain valid with zero
revisions, because "no revision has ever been proposed" is the truth. Fabricating
a historical revision for every existing offer would be inventing history.
Uninstall follows the existing policy for `ts_` tables and the revision table is
evidence, so it is retained on the same terms as the rest.

**Whether the generated `pending_offer_key` column ships depends on owner
decision 7** — it is the enforcement of "one pending revision", not a
free-standing choice.

---

## 16. Test and mutation plan, written before the implementation

**Authorization.** anonymous denied · customer without membership denied ·
revoked membership denied · operator cannot submit · owner can submit · neither
can approve · cooperative A cannot read or write B's revision · a forged
cooperative id in GET, POST and REQUEST is ignored and the context still comes
from the session.

**State machine.** draft editable · submitted not editable · duplicate submit
refused or idempotent · approval explicit · rejection explicit and terminal ·
stale approval refused as `conflict` · at most one pending revision.

**Historical safety** — the scenario that must be pinned literally:
approved 60 → propose 80 → **before approval, availability, replenishment, the
back office and the cooperative space all still see 60** and the existing batch
still holds 60 → approve → new operational terms are 80 → **the existing batch
still holds 60**, its settlement line still prices at 60.

**SSP-3A.** a pending revision does not bypass the canonical rule · an inactive
product stays ineligible · a missing product stays ineligible · a suspended
cooperative stays ineligible · **no consumer's SQL references the revision
table**.

**Attribution.** a customer-originated proposal never writes
`ts_offer_price_history` · the row written at approval names the approving
employee · every revision event names the customer, role and cooperative.

**Mutations** — semantic, following the lesson topics 607/608 paid for: assert a
named **method body**, never that a string appears somewhere in a file.
At minimum: delete the ownership re-check → must fail · accept the cooperative
id from POST → must fail · drop `base_fingerprint` verification → must fail ·
let operator submit → must fail · promote terms without a transaction → must
fail · let approval write `purchase_price_snapshot` → must fail · join the
revision table into a supply consumer → must fail.

## 17. Diagnostics the implementation should add

`revision_pending_on_missing_offer` (ERROR) · `revision_two_pending_for_offer`
(ERROR, redundant with the index and therefore worth having) ·
`revision_approved_without_employee` (ERROR) ·
`revision_submitted_by_operator` (ERROR) ·
`revision_stale_base_fingerprint` (WARNING — a fact about a pending review, not
a defect) · `revision_referenced_by_supply_consumer` (ERROR, source scan,
through `ModuleSourceIndex` with comments stripped — ADR-199, ADR-165) ·
`revision_price_history_without_employee` (ERROR).

---

## 18. Roadmap — one genuine collision

The accepted roadmap reads: `SSP-3` Flow A draft offers on existing products ·
**`SSP-4` TWIZA offer review** · `SSP-5` Flow B product proposals and manual
materialisation · `SSP-6` assigned-order visibility · `SSP-7` financial
visibility.

**SSP-3B as briefed contains TWIZA's review and approval of revisions, which the
accepted roadmap placed in SSP-4.** No phase is renamed here. The options are
returned to the owner in §19 as decision 13.

Gates that remain, unchanged by this review: `quickorder` contract proof and a
real downstream order-chain proof before SSP-6 · correct tax configuration and
explicit settlement governance before SSP-7 (ADR-209) · PRODUCT-P17 fair
allocation, explicitly outside SSP · ADR-201 authoritative publication ·
PRODUCT-P18 release and hardening.

---

## 19. Classification of every question

### A — proven by existing architecture

1. **Model A is not expressible** — `approved → pending_review` is absent, and
   adding it makes the offer ineligible the moment a change is proposed.
2. **Approving a revision cannot retroactively change money** — every financial
   row is a snapshot; `updateBatch()` cannot touch one; an ERROR-level
   diagnostic ties the settlement line to the batch.
3. **Product, combination and cooperative identity are not revisable** — the
   unique key and every downstream snapshot forbid it.
4. **The cooperative cannot approve its own revision** — approval is an
   employee act and `mayWrite()` refuses employee-class resources from a
   customer context.
5. **A cooperative-originated proposal never falsely writes price history** —
   under Model B it writes a revision; price history records the employee's
   approval, which is what actually happened.
6. **Reservations and fulfilment cannot be affected by terms** — they carry no
   price column.
7. **Immutable approved versions are not required for historical safety** — the
   batch snapshot already provides it.

### B — technical recommendations

1. Model **B**, with Model C documented as the escape hatch for effective dating.
2. Persistence **A** — one revision table holding the full proposed term set.
3. `base_fingerprint` + `FOR UPDATE`, refusing on mismatch rather than merging.
4. One pending revision per offer, enforced by a generated column + UNIQUE index.
5. Five revision states; no `changes_requested`.
6. Reuse `ts_ssp_audit_event`; record refusals; store no values in it.
7. A submitted revision is not editable by the cooperative.
8. Add `OwnedResource::OFFER_REVISION` deliberately, with its owner column.
9. SSP must never call `OfferRepository::save()`.
10. Additive schema only; no backfill; no fabricated history.

### C — OWNER DECISIONS REQUIRED

1. **Model B confirmed?** Evidence rules out A and defers C; the choice is still yours.
2. **May an operator create and edit a draft revision?**
3. **Is submission owner-only?** This one has an architectural cost: the policy
   has no action dimension today (§9 gap 2), so answering "yes" means extending
   `CooperativeAccessPolicy` with an action, or expressing submission as an
   owner-only resource. Please decide the policy, not the mechanism.
4. **May a cooperative withdraw a submitted revision before review?**
5. **May an approved offer be suspended at cooperative request, or TWIZA only?**
   Today `approved → suspended` is employee-only.
6. **Is the reapproval set exactly** price, lead time, capacity, supply mode,
   min and max — and is `notes_internal` off-limits to cooperatives?
7. **One pending revision maximum?**
8. **Rejected revision: edit and resubmit, or always create a new one?**
9. **Conflict handling: refuse (recommended) or show a merge screen?**
10. **Price-history provenance:** leave as is, or add the nullable
    `id_ts_offer_revision` column?
11. **Must approved term sets become immutable versions now, or is the batch
    snapshot sufficient** (evidence says sufficient)?
12. **May a cooperative propose capacity 0**, or must it request suspension?
    Capacity 0 is arguably a suspension wearing a revision's clothes.
13. **Roadmap:** does SSP-3B absorb the TWIZA offer review that the accepted
    roadmap placed in SSP-4, or does SSP-3B ship only the cooperative-side
    revision and SSP-4 keep the review? Shipping the cooperative side without
    the review would leave revisions that nobody can approve.

---

## 20. Scope this review proposes for SSP-3B, once the decisions land

**In:** the revision table; the domain state machine and its validator;
`OwnedResource::OFFER_REVISION` and the policy change decision 3 requires; a
cooperative-side create/edit/submit/withdraw surface; a BO review screen with a
computed diff and conflict blocking; the promotion transaction; audit events for
every outcome including refusals; the diagnostics in §17; the test and mutation
plan in §16; schema 19, additive, no backfill.

**Out — and stated so it is not assumed:** product proposals (accepted roadmap
keeps them separate — a proposal is a product that does not exist yet, and
`ts_product_proposal` is not in the schema at all); any inventory or
`stock_available` write; publication; public sale price; fair allocation
(PRODUCT-P17); settlement visibility; `quickorder`; the catalogue; and any
change to `OfferSupplyEligibility`, which stays exactly as ADR-212 left it.

---

**No ADR was written by this review.** The latest accepted ADR is **212**; the
next free number is **213**. Every conclusion here is either evidence about code
that already exists, or a recommendation awaiting an owner decision — and this
project does not write an ADR for a question the owner has not yet answered.
ADR-208 and ADR-212 are untouched.
