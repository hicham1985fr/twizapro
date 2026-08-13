# SSP-3B — Cooperative offer revisions

**Phase.** SSP-3B. **Date.** 2026-08-12. **Status.** done.
**Schema.** 18 → **19**. **Module version.** 1.8.0 → **1.9.0**. **Migration:** `upgrade-1.9.0.php`.
**The first cooperative-facing write this module has ever had.**

---

## 1. What it does, in one sentence

A cooperative may propose different commercial terms for one of its own
approved offers. The offer keeps supplying under the terms TWIZA approved, and
the proposal waits.

## 2. The eight proposable terms (D6)

`purchase_price` · `minimum_quantity` · `maximum_quantity` ·
`preparation_days_min` · `preparation_days_max` ·
`production_capacity_quantity` · `production_capacity_period` ·
`default_supply_mode`

Never proposable: `id_ts_cooperative`, `id_product`, `id_product_attribute`,
`code`, `status`, `eligibility_status`, `active`, `currency_iso`,
`notes_internal`, and every column SSP-4 will write.

**Identity is not revisable, and that is proven rather than preferred.**
Changing the product, combination or cooperative would contradict
`uq_ts_offer_coop_product_attr` and silently reinterpret every batch and
settlement line that snapshotted the old identity. A different product is a
different offer.

## 3. The state machine

```
draft ──→ submitted ──┬──→ approved   (SSP-4, promotes onto the offer)
  ↑                   ├──→ rejected   (SSP-4, evidence)
  │                   └──→ conflict   (SSP-4, the base moved underneath it)
  └── withdrawn (the cooperative's only exit, terminal)
```

Cooperative-reachable: `draft → submitted` and `submitted → withdrawn`.
Everything else is SSP-4's and **is reached by nothing in this phase**.

**No `changes_requested`.** SSP-0 justified that state on the product-proposal
machine because a proposal carries prose and media. A revision carries eight
numbers; rejection with a reason followed by a new revision says the same thing
without a state, and D8 requires each attempt to keep its own identity anyway.

**The offer's own machine is untouched.** `approved` still leads only to
`suspended` or `archived`. A revision exists precisely so that
`approved → pending_review` never has to (ADR-213).

## 4. Roles (D2 / D3)

| Action | operator | owner | employee |
|---|---|---|---|
| view, create draft, edit draft | **yes** | yes | — |
| submit, withdraw | **no** | **yes** | — |
| approve, reject | **never** | **never** | SSP-4 |

Expressed as *role × resource × action* in `CooperativeAction`, not as
conditionals in a controller (ADR-214). The controller compares no role, and a
test asserts that it does not.

## 5. One pending revision per offer (D7)

Enforced by MariaDB, using the pattern ADR-211 proved on this installation:

```sql
pending_offer_key INT UNSIGNED GENERATED ALWAYS AS
    (IF(revision_status IN ('draft','submitted'), id_ts_cooperative_product_offer, NULL)) STORED
UNIQUE KEY uq_ts_offer_revision_pending (pending_offer_key)
```

The state list in the column must equal `OfferRevisionStatus::nonTerminal()`; a
test holds the two against each other, because if they drift the database stops
enforcing what the domain believes.

**Verified live:** the service refuses with `pending_revision_exists`, and a
hand-written `INSERT` that bypasses the service entirely is refused by the
engine with **1062**.

## 6. The base fingerprint (D9)

`base_fingerprint CHAR(64)` — a SHA-256 over the eight terms as they stood when
the revision was created. SSP-4 recomputes it under lock and **refuses on
mismatch**; there is no merge (ADR-216).

Not `updated_at`: the cooperative cascade writes it when it clears `active`,
which changes no term under review.

**NULL is not zero.** An unstated capacity and a capacity of zero hash
differently, in both directions.

## 7. What a proposal cannot touch

Nothing operational. Verified live, with an offer approved at 60 and a
submitted proposal of 80:

- the offer row is unchanged, still `approved` and `active`;
- `OfferSupplyEligibility` still says it supplies;
- a supply read sees **60**, never 80;
- the batch snapshot is untouched;
- `stock_available` is byte-identical.

**No SSP-3A consumer can see a revision.** None joins the table, none names the
repository, and the canonical policy has never heard of the word. A source
diagnostic watches for it.

## 8. Security

| Threat | What stops it |
|---|---|
| Tenant forgery | The cooperative comes from the session. No `getValue('id_ts_cooperative')` exists on the path; a test asserts the absence |
| IDOR | The service re-scopes every lookup by the context's cooperative, and reports a foreign row as **not found** |
| Mass assignment | Three independent narrowings — controller, validator, repository — each a closed list (ADR-215) |
| Privilege escalation | `mayPerform()` is strictly narrower than `mayWrite()`; the controller decides nothing |
| CSRF | PrestaShop's own front token, checked before anything else |
| Replay / double submit | Expected status in the `WHERE` clause of every transition; the loser is refused once and audited once |
| Reaching the broad offer writer | `OfferRepository` is unreachable from the customer path; asserted by test and diagnostic |

## 9. Audit

One framework, `ts_ssp_audit_event`, extended with five actions:
`offer_revision.created` · `.updated` · `.submitted` · `.withdrawn` ·
`.refused`.

**Refusals are recorded, not only successes** — SSP-1 built `outcome` and
`reason` for exactly that. **No commercial values are copied in**: the revision
row holds the proposed terms and the offer holds the current ones; the event
points at the revision. No PII beyond the ids SSP-1 already accepted.

## 10. Diagnostics

Twelve, in `OfferIntegrityRepository`: the cardinality guard's existence, two
pending revisions for one offer, a revision without an offer, a cooperative
mismatch, a malformed fingerprint, a moved base, a customer path reaching the
offer writer, a supply consumer reading revisions, a write surface trusting a
request tenant, a widened action matrix, a decision with no employee, and
leftover TEST fixtures.

Source scans go through `ModuleSourceIndex` with comments stripped — ADR-199
and ADR-165, both learned the expensive way.

## 11. Evidence

**Suite** — 10 774 assertions / 0 failed. **Lint** — 263 module PHP files, clean.

**Migration** — run, then run twice more: **zero drift** on every column, index,
generated expression, schema-history row and configuration key. No revision row
created; no existing offer term touched.

**Mutations — 18 injected, 18 caught, every file restored byte-identical.**
Including: remove the ownership re-check; scope on a caller-supplied
cooperative; read the tenant from the request; let an operator submit; let an
operator withdraw; drop the database pending guard; stop verifying it in the
migration; make a submitted revision editable; let the repository write any
column; join the revision table into a supply consumer; collapse an empty
capacity to zero; stop refusing a capacity of zero; skip auditing a refusal;
remove the CSRF check; drop the price from the fingerprint; treat NULL and zero
alike; drop the expected status from `transition()`; decide the role in the
controller.

**Five mutations survived the first pass**, and every one of them was invisible
to a source scan: they left the code *looking* right. Topic 620 was written in
response — it drives the repository and service against an in-memory double and
measures the SQL that is issued and the row that would reach MySQL.

**Live** — 69 checks, 0 failures, **residue: none**. Two TEST cooperatives with
deliberately different terms, both isolation directions, mass assignment, NULL
semantics, the fingerprint going stale and back, withdrawal freeing the slot,
and the full audit trail. All 14 business counters returned to their starting
values; Pilot 1 offer #289, batch #677 and `stock_available` byte-identical.

## 12. Not implemented, deliberately

Approve · reject · conflict execution · promotion onto the offer · the
operational price-history transition · the TWIZA review screen · the
current-vs-proposed diff interface · immutable offer versions · a
price-history provenance column · any cooperative-initiated suspension.

All of it is SSP-4, except immutable versions (Model C, documented escape
hatch) and suspension (TWIZA's act, D5).

---

See also: [DECISIONS.md](DECISIONS.md) ADR-213 … ADR-217 ·
[SSP3B_GOVERNANCE_REVIEW.md](SSP3B_GOVERNANCE_REVIEW.md) ·
[SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md) ·
[SSP_STATE_MACHINES.md](SSP_STATE_MACHINES.md) ·
[SSP_BOUNDARIES.md](SSP_BOUNDARIES.md) · [DIAGNOSTICS.md](DIAGNOSTICS.md)

## SSP-4 has taken the other half (2026-08-13)

§12 above listed approve, reject, conflict execution, promotion and the
operational price-history transition as SSP-4's. They are built — see
[SSP4_REVIEW.md](SSP4_REVIEW.md) and ADR-218 … ADR-220.

Two things SSP-3B left open are now closed:

- **the D10 provenance column** was deferred here for want of a consumer, and
  SSP-4 is that consumer. `ts_offer_price_history.id_ts_offer_revision` exists,
  nullable, never backfilled. `ActorType` is still not widened (ADR-219).
- **the three declared-but-unreached review states** are reachable, by exactly
  one employee-side service and by nothing else.

Everything else in this document stands unchanged. In particular the
cooperative's side gained no new privilege: creating the next proposal after a
decision is still the SSP-3B path described above.
