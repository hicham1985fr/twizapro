# SSP-3A — Canonical product/offer supply eligibility

**Phase.** SSP-3A. **Date.** 2026-08-11. **Status.** done.
**Closes** the ADR-208 gate that stood in front of SSP-3.
**Schema.** unchanged (18). **Module version.** unchanged (1.8.0). **No migration.**

---

## 1. The question this phase answers

> Is this cooperative offer an operational supply candidate **right now**?

Not "did TWIZA approve it" — that is `OfferStatus`, and it is written down.
Not "are there units" — that is `AvailabilityEligibilityPolicy`, and it counts
rows. This is the third question, the one that combines a recorded governance
decision with a catalogue fact nobody in this module owns.

## 2. What was actually wrong, measured before anything was written

ADR-208 recorded the gap in SSP-0 as an architectural finding. SSP-3A began by
reproducing it, using catalogue product **#1137, which was already inactive** —
no catalogue product was modified to produce the defect.

| Consumer | Joined `ps_product`? | Checked `product.active`? |
|---|---|---|
| `AvailabilityRepository::supplyOffers()` | **no join at all** | no |
| `ReplenishmentOfferSelectionService::eligibleOffers()` | no | no |
| `ReplenishmentOfferSelectionService::validateSelection()` | no | no |
| `OfferRepository::search()` (back office) | for display only | no |
| `CooperativeSpaceReadModel` (SSP-2) | via the space repository | **yes, privately** |

Four of the five treated an offer on a withdrawn product as a live supply
source. The fifth had the right answer and kept it to itself, in a private
expression inside a read model — which is how the two answers were free to
drift apart in the first place.

**`validateSelection()` is the one the governance review nearly missed.** It
re-checks eligibility at **approval** time, so a replenishment request could be
approved against an offer that selection had already begun refusing. A phase
that fixed only the four "obvious" readers would have shipped that hole.

## 3. The rule

`src/Domain/Offer/OfferSupplyEligibility.php` — pure. No database, no clock, no
session, no `Context`. It takes a row of facts and returns a verdict and a
reason.

```
STORED GOVERNANCE STATE + CURRENT CATALOGUE FACTS = EFFECTIVE ELIGIBILITY
```

### The eight facts every reader must supply

`offer_active` · `offer_status` · `offer_eligibility_status` ·
`cooperative_active` · `cooperative_status` · `cooperative_verification_status`
· `product_found` · `product_active`

`requiredFields()` is the contract. A row that is missing any of them is
**refused**, with the reason `eligibility_row_incomplete` — it is never
defaulted. A query that fetches fewer columns than the rule needs cannot answer
the question, and saying so out loud is the only thing that stops the drift
returning by omission.

### The nine reasons, in evaluation order

1. `eligibility_row_incomplete` — a reader forgot a fact
2. `cooperative_inactive`
3. `cooperative_not_approved`
4. `cooperative_not_verified`
5. `offer_inactive`
6. `offer_not_approved`
7. `offer_not_eligible`
8. `product_missing` — the catalogue row is gone
9. `product_inactive` — **the reason this class exists**

The cooperative is evaluated before the offer because an offer under an
ineligible cooperative is not a candidate however good the offer looks (P7A §3).
The catalogue is evaluated last because it is the only input this module does
not own.

**The reason is returned, not just a boolean.** "Not eligible" is useless to the
person who has to act on it. A cooperative needs to read that TWIZA withdrew the
product; an operator needs to read that a verification lapsed.

## 4. Derived, never stored

A deactivated product makes the offer ineffective **immediately** and changes
**no record**: not `OfferStatus`, not `eligibility_status`, not `active`.
Reactivating the product restores effectiveness **by itself**, provided every
other condition still holds.

That is ADR-208's decision and SSP-3A did not reopen it. A deactivation is
usually temporary, happens in PrestaShop outside this module's transaction, and
mutating the offer would destroy a commercial state that nothing then restores.

## 5. The five call sites after the change

| Where | Method | Call |
|---|---|---|
| Availability | `AvailabilityRepository::supplyOffers()` | `filter()` |
| Replenishment — selection | `ReplenishmentOfferSelectionService::eligibleOffers()` | `filter()` |
| Replenishment — approval | `ReplenishmentOfferSelectionService::validateSelection()` | `decide()` |
| Back office | `OfferRepository::search()` | `decide()` |
| Cooperative space | `CooperativeSpaceReadModel::offerView()` | `decide()` |

`CooperativeSpaceRepository::offers()` decides nothing; it supplies the eight
facts for the read model. Its obligation is the row shape.

### The two that filter, and the three that annotate

Availability and replenishment **selection** must not return an ineligible
offer, so they filter. The other three must still **show** it — visibility is
not eligibility:

- the **back office** lists every offer as before and adds
  `supply_eligible` + `supply_blocked_reason` per row. An operator who could no
  longer see a blocked offer could not unblock it.
- the **cooperative space** still shows the offer as approved, and marks it
  `supply_ready = false` with `product_withdrawn = true`. A cooperative whose
  offer silently disappeared would file a support ticket.
- `validateSelection()` refuses at approval time and **names** the reason.

### Historical reason codes are preserved

`validateSelection()` already reported `offer_not_eligible` and
`cooperative_not_eligible` to its callers. Those codes are mapped from the new
reasons rather than replaced, so no existing caller or test had to be weakened.
`product_inactive` and `product_missing` surface under their own names, because
nothing was previously reporting them at all.

## 6. Behaviour that intentionally changed

Authorised explicitly by the product owner as SSP-3A OWNER DECISION #8:

**An inactive PrestaShop catalogue product is no longer treated as an
operationally eligible supply source.**

Concretely, for an approved and eligible offer whose product TWIZA has switched
off:

- availability returns **zero supply options** — while still reporting the
  physical units that exist, because stock is a fact and eligibility is a
  judgement;
- replenishment selection returns `no_eligible_offer`;
- replenishment approval refuses with `product_inactive`;
- the back office shows the offer with `supply_eligible = false`;
- the cooperative sees the offer, marked not ready, reason `product_withdrawn`.

Nothing is written in any of those paths.

## 7. What SSP-3A did **not** do

No offer transition. No seller write. No `approved → pending_review`. No product
proposal. No inventory write. No new front-office surface. No schema change, no
version bump, no migration — a code-only phase does not manufacture one
(consistent with P17/P18/P19).

## 8. Diagnostics

Two checks, both in `OfferIntegrityRepository` — **615 checks / 3 known
warnings** on this installation.

`offer_approved_product_inactive` — **WARNING.** An approved, eligible, active
offer whose catalogue product is inactive. Not an error: since SSP-3A this is
handled correctly everywhere. It is reported because a cooperative sitting on
approved terms it cannot supply is something an operator should know about, and
because a product is sometimes switched off and forgotten.

`offer_eligibility_rule_duplicated` — **ERROR.** A second implementation of the
rule. The signature of a duplicate is one file that tests **both** an offer's
eligibility state **and** a cooperative's verification — that combination *is*
the rule, and nothing else has a reason to write it.

It walks the source through `ModuleSourceIndex` (ADR-199 — exactly one class
walks the tree) and strips comments first. A scanner that reads its own prose
reports itself, and this module has paid for that five times (ADR-165). The
first draft of this very check violated ADR-199 by instantiating
`RecursiveDirectoryIterator` directly; topic 561 caught it.

## 9. Verification

**Live, on the production installation, with TEST fixtures and full cleanup** —
38 checks, 0 failures, **residue: none**. Scenarios A–F across all five
consumers, with before/after fingerprints proving no offer state, no ledger
movement and no `stock_available` row changed.

**Live state afterwards, read-only** — 41 checks, 0 failures, **0 writes**. The
"before" side of every comparison is the pre-SSP-3A dump, not this session's
memory: every offer row and all 77 `stock_available` rows are byte-identical;
Pilot 1's offer #289, batch #677 and its single `+3` movement are unchanged;
product #1253 is still active and still 66; the publication is still `reverted`;
the SSP-2 membership is still valid; the cooperative page still builds in French
and Arabic.

**Suite** — 10 228 assertions / 0. **Lint** — 256 module PHP files, 0 errors.

**Mutation testing** — eleven mutations, each injected alone and restored:

| # | Mutation | Caught by |
|---|---|---|
| 1 | `product.active` dropped from the predicate | 606 |
| 2 | `product_active` removed from `requiredFields()` | 606, 608 |
| 3 | an inactive product reported as eligible | 606 |
| 4 | availability bypasses the policy | 607 |
| 5 | replenishment selection bypasses the policy | 607 |
| 6 | replenishment revalidation bypasses the policy | 607 |
| 7 | the cooperative space reintroduces its private rule | 599, 607 |
| 8 | the back office stops exposing effective eligibility | 607 |
| 9 | a consumer stops supplying the catalogue facts | 608 |
| 10 | the catalogue join becomes `INNER`, hiding a deleted product | 608 |
| 11 | the duplicate-rule diagnostic walks the tree itself | 561 |

**Five of those eleven survived the first run**, and the survival was the useful
result. Topic 607 had asked whether the string `OfferSupplyEligibility` appeared
anywhere in the file — so deleting the call while leaving the `use` statement
passed. Topic 608 had asked whether a `LEFT JOIN product` appeared anywhere in
the file — and `AvailabilityRepository` has a second query that also joins the
catalogue, which vouched for `supplyOffers()` after its join turned `INNER`.

Both were **strengthened, not the mutations weakened**: assertions now read a
named method's body (`php_method_body()`), and the call-site assertion pins the
exact expression. Topic 597 was refactored onto the same helper so one slicing
rule exists rather than two.

## 10. Three existing topics were restated, and why

None was weakened; each was pinning an accident rather than an invariant.

- **561** — failed on SSP-3A's own new diagnostic. It was right: the check
  violated ADR-199. The *code* was fixed.
- **597** — sliced each method with a fixed 1600-character window. SSP-3A
  widened `offers()` past it, so a correct tenant predicate fell outside the
  window. A fixed window is a guess about how long a method is allowed to be.
- **599** — pinned the literal private expression
  `$ready = $productActive && …`, which SSP-3A deleted on purpose. Restated to
  pin the new invariant: `decide()` is used, and the private rule is gone.

## 11. Open, and deliberately not decided here

SSP-3A closes an eligibility gap. It opens no write path. Everything SSP-3B and
later need — offer transitions, seller writes, `approved → pending_review`,
product proposals — remains unbuilt and ungoverned by this document.

---

See also: [DECISIONS.md](DECISIONS.md) ADR-208 and ADR-212 ·
[P7A_AVAILABILITY_POLICY.md](P7A_AVAILABILITY_POLICY.md) ·
[P11_OFFER_SELECTION.md](P11_OFFER_SELECTION.md) ·
[SSP2_ARCHITECTURE.md](SSP2_ARCHITECTURE.md) ·
[SSP_STATE_MACHINES.md](SSP_STATE_MACHINES.md) · [DIAGNOSTICS.md](DIAGNOSTICS.md)

## A revision cannot reach any of this (SSP-3B, 2026-08-12)

SSP-3B added the first cooperative-facing write and changed **nothing** here.
`OfferSupplyEligibility` is still `OFFER_SUPPLY_ELIGIBILITY_V1`, still requires
the same eight facts, and still has no idea that a proposal can exist.

A pending revision supplies none of those facts, and none of the five consumers
names the revision table or its repository. An offer approved at 60 with a
submitted proposal of 80 is read as **60** by availability, replenishment
selection, replenishment revalidation, the back office and the cooperative
space — measured live, not assumed.

Two things enforce it beyond the tests: a source diagnostic
(`revision_read_by_supply_consumer`, ERROR) and the fact that the rule is a pure
function of a row it is handed. See [SSP3B_REVISIONS.md](SSP3B_REVISIONS.md).
