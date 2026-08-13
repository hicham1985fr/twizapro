# SSP-4 — TWIZA reviews, decides and promotes

**Phase.** SSP-4. **Date.** 2026-08-13. **Status.** done.
**Schema.** 19 → **20**. **Module version.** 1.9.0 → **1.10.0**. **Migration:** `upgrade-1.10.0.php`.

SSP-3B established *"these are the terms the cooperative proposes."*
SSP-4 establishes *"these are the terms TWIZA has explicitly accepted."*

---

## 1. What it does

A TWIZA employee opens a submitted proposal on the **Cooperative offers** tab,
sees the approved terms and the proposed terms side by side, and either
approves — promoting the proposed terms onto the offer in one transaction — or
rejects with a reason. A proposal whose offer moved underneath it is closed as
a **conflict** and promotes nothing.

No new tab. No new hook. The review lives on the tab that has administered
offers since P4, because a proposal is a thing that happens to an offer.

## 2. The six outcomes

| Outcome | Writes | Meaning |
|---|---|---|
| `approved` | offer + revision (+ price journal if the price moved) | promoted |
| `rejected` | revision only | refused, with a reason the cooperative reads |
| `conflict` | revision only | the offer changed after the proposal was based on it |
| `already_decided` | **nothing** | somebody decided first; their decision stands |
| `invalid_state` | **nothing** | a draft, or withdrawn — not open for review |
| `failed` | **nothing** | no employee, invalid terms, missing row, write refused |

Three decide; three explain why nothing happened. Telling them apart is the
whole of replay safety.

## 3. The approval transaction

```
BEGIN
  lock the REVISION      FOR UPDATE      ← what the reviewer named
  lock the OFFER         FOR UPDATE      ← what the revision points at
  re-read both under the locks
  recompute the fingerprint FROM THE LOCKED OFFER
  mismatch → close as conflict, promote nothing, COMMIT
  re-validate the proposed terms
  write EIGHT columns onto the offer
  journal the price ONLY if it actually moved
  close the revision, guarded by `revision_status = 'submitted'`
COMMIT — or ROLLBACK everything
```

**Lock order is revision-then-offer, everywhere.** Two reviewers taking them in
opposite orders would deadlock at best. `executeS()`, never `getRow()`:
PrestaShop appends `LIMIT 1` after `FOR UPDATE` (ADR-118).

**The fingerprint is recomputed inside the lock.** A comparison made before it
proves the offer was unchanged at a moment that has already passed. A diagnostic
asserts the ordering *within the method* — a first version compared file
positions across methods and reported correct code as broken.

## 4. What a promotion may write

`purchase_price` · `minimum_quantity` · `maximum_quantity` ·
`preparation_days_min` · `preparation_days_max` ·
`production_capacity_quantity` · `production_capacity_period` ·
`default_supply_mode` — plus `updated_at`.

**Never:** `status`, `eligibility_status`, `active`, `id_product`,
`id_product_attribute`, `id_ts_cooperative`, `code`, `currency_iso`,
`notes_internal`, `created_at`.

The promotable set **is** the fingerprinted set, held against it by a test: a
column that could be promoted but not fingerprinted could be overwritten by a
stale proposal without the staleness ever being noticed.

`OfferPromotionRepository` is a separate, employee-side class. `OfferRepository::save()`
— which writes the whole row from its argument — is unreachable from the review
path (ADR-215, ADR-220).

## 5. Conflict, never merge

`base_fingerprint` is recomputed from the locked offer and compared. On
mismatch the revision is closed as `conflict` with a reason naming the fields
that moved, the offer keeps its newer terms, and **no** price row is written.
There is no merge screen and no partial approval. If TWIZA wants different
numbers the answer is a rejection and a new proposal (ADR-216, ADR-218).

## 6. Price history

One row, and only when the price actually moved. A capacity-only approval
promotes the capacity and journals nothing — a journal entry for an unchanged
price would be a fabricated commercial event.

`changed_by_employee` = the reviewer. That is truthful: the cooperative
proposed a number and the price became operational because a named employee
approved it. **`ActorType` is not widened.**

`id_ts_offer_revision` (schema 20, nullable) records **which proposal** the
transition came from. Historical rows and back-office edits keep NULL, and
nothing is backfilled (ADR-219).

## 7. Yesterday is not rewritten

Verified live: a batch snapshotted at 60.00 still says 60.00 after the offer
was promoted to 80.00. Settlement continues to price from batch snapshots and
never from the current offer — the chain SSP-3B's governance review proved and
this phase does not touch.

## 8. Eligibility is still SSP-3A's

`OfferSupplyEligibility` is unchanged, still `OFFER_SUPPLY_ELIGIBILITY_V1`, and
still has no idea revisions exist. An approval agrees a price and a lead time;
whether the offer can supply is decided from the same eight facts as before.
Verified live: an inactive product remains `product_inactive` after an approval.

## 9. Authorization

Employee-only, and inherited rather than reinvented. PrestaShop requires an
authenticated employee and a valid admin token before a `ModuleAdminController`
action runs; the offers tab additionally requires `tabAccess['edit']` and a
**POST** for every write, and the two review actions are members of that guarded
list. No review is reachable by GET.

The controller reads **an id and two sentences** — the revision id, an optional
journal note, and the rejection reason. The reviewer comes from
`$this->context->employee`. Everything else — the proposed values, the
cooperative, the state, the fingerprint — is read from the database inside the
transaction. A crafted form cannot approve numbers TWIZA never saw.

The cooperative side gained nothing: `approve` and `reject` are not
`CooperativeAction` verbs and appear nowhere on the front controller.

## 10. What the cooperative sees afterwards

The pending block disappears when a decision lands, so it is replaced by the
outcome: approved (with the promoted terms now shown as current), rejected
(with TWIZA's reason), superseded (with an explanation that the offer changed
and a new proposal is needed), or withdrawn. The decision **reason** is shown;
**which employee** decided is not — that is TWIZA's internal record.

No new cooperative write privilege. Creating the next proposal is SSP-3B's
path, unchanged.

## 11. Diagnostics — 636 checks / 3 known warnings

Nine added. Five read rows: an approved revision whose offer does not reflect
it; a decision with no employee or no timestamp; an open revision that already
carries a decision; an approved price change with no journal row; a provenance
link that crosses offers.

Four read source: the promotion skipping or mis-ordering the fingerprint check;
the promotion writing a protected column; a review action outside the guarded
write list; a customer-facing file naming the promotion writer or the review
service.

The three warnings are the same three as before the phase.

## 12. Evidence

**Suite** — 11 013 assertions / 0. **Lint** — 267 module PHP files, clean.

**Migration** — run three times: **zero drift** after the first. One nullable
column, one index, **no row read, written or moved**; the migration refuses if
the price-history row count changes at all.

**Mutations — 20 injected, 20 caught**, every file restored byte-identical
across 288 files. Including: remove the fingerprint comparison; compare it
against the revision instead of the offer; promote before comparing; drop the
transaction; close the revision before writing the offer; journal a price that
did not change; name the cooperative as the price actor; let rejection write
the offer; accept a blank rejection reason; approve from any state; let a
replay overwrite the first decision; write `active`; write
`eligibility_status`; unlock the offer read; take the locks offer-first; drop
the employee requirement; remove a review action from the guarded list; read
the reviewer from the request; make the provenance column NOT NULL; join the
revision table into a supply consumer.

**One mutation survived the first pass** — removing both review actions from
the guarded write list. Topic 626 was finding the action names in the dispatch
block below the list, so the strings were present while the guard was gone. It
now asserts membership of the `$writeActions` array specifically.

**Live** — 70 checks, 0 failures, **residue: none**. Four TEST cooperatives,
approval, capacity-only approval, rejection, conflict, replay, and the
historical batch. All 12 business counters returned; Pilot 1 offer #289, batch
#677 and `stock_available` byte-identical; **no revision was ever created for
Pilot 1**.

## 13. Not implemented

Product proposals · catalogue materialisation · order visibility ·
`quickorder` proof · settlements · fair allocation · bulk approval · partial
approval · edit-before-approve · `changes_requested` · reopening a decided
revision · any cooperative-initiated suspension.

---

See also: [DECISIONS.md](DECISIONS.md) ADR-218 … ADR-220 ·
[SSP3B_REVISIONS.md](SSP3B_REVISIONS.md) ·
[SSP3A_ELIGIBILITY.md](SSP3A_ELIGIBILITY.md) ·
[SSP_STATE_MACHINES.md](SSP_STATE_MACHINES.md) · [DIAGNOSTICS.md](DIAGNOSTICS.md)
